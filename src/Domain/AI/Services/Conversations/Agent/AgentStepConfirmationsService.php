<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use Throwable;

/**
 * The owner's click on one step. When a tool needs the owner's
 * confirmation in an attended chat, the consent step stores exactly the call — tool, package, arguments, their hash —
 * and the tool writes an {@see OwnerStepConfirmationConversationWidget} into the chat; the call itself changes nothing.
 * The owner's click runs the STORED step once: a compare-and-set moves the row from OPEN to RUNNING, the hash is checked
 * against the stored arguments and the one the click sent, and the tool runs through its own package as a direct call
 * of the owner ({@see AgentToolCallProvenance::forDirectCallWithoutAgent()}, carrying the row's id). The outcome reaches
 * the conversation as a platform signal (`STEP_CONFIRMATION`) and the agent continues. The decision model no longer
 * reads a "yes" from the chat; it stays for the phone line, where no button can be shown.
 *
 * @method AgentStepConfirmation|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentStepConfirmations findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 */
class AgentStepConfirmationsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentStepConfirmation::class;

    /** @var int Characters of a step's result kept on the row and handed to the agent */
    public const int RESULT_EXCERPT_CHARS = 1500;

    public const string SIGNAL_EXECUTED = 'The owner (account %d) clicked "Run" on step #%d (%s). It was carried out exactly as stored. Its result: %s — Continue the task; do not repeat the step.';
    public const string SIGNAL_FAILED = 'The owner (account %d) clicked "Run" on step #%d (%s), but carrying it out failed: %s — Tell the owner briefly; do not retry on your own.';
    public const string SIGNAL_DISCARDED = 'The owner (account %d) DISCARDED step #%d (%s). It was NOT carried out. Continue without it, or ask the owner what to do instead.';
    public const string SIGNAL_CHANGED = 'The owner (account %d) clicked "Run" on step #%d (%s), but the step now reads differently (%s — %s), so it was NOT carried out. Call the tool again with the same arguments: the owner gets the step as it reads now.';

    /** @var string What the owner and the agent read when carrying out a step failed in our code (the error itself is logged) */
    public const string INTERNAL_FAILURE_TEXT = 'Carrying out the step failed with an internal error; it was reported.';

    /** @var string The outcome of a step whose run stopped without a result (the worker or the request died during it) */
    public const string RUN_INTERRUPTED_TEXT = 'The run of this step stopped without a result; check whether it took effect before running it again.';

    /**
     * Stores the step of a call that needs the owner's click and writes its widget into the chat. The same step (same
     * hash) still open in the conversation is reused; an older open step of the same tool for the same target (the
     * request's `targetKey`) there is SUPERSEDED (only the newest version of a step can run); open steps of the same
     * tool for other targets stay open.
     *
     * @return AgentStepConfirmation|null null when the call carries no tool call, package or stored conversation
     */
    public function openForStep(AgentToolCallProvenance $callProvenance, AIConversation $conversation, OwnerConsentRequest $request): ?AgentStepConfirmation
    {
        $toolName = $callProvenance->toolName ?? ($request->toolName !== '' ? $request->toolName : null);
        if ($toolName === null || $callProvenance->toolPackageClass === null || !isset($conversation->id)) {
            return null;
        }
        $toolArguments = $callProvenance->toolArguments ?? [];
        $contentHash = AgentStepConfirmation::computeContentHash($toolName, $toolArguments);
        $openStepConfirmation = $this->findOpenOfConversation((int)$conversation->id, $contentHash);
        if ($openStepConfirmation instanceof AgentStepConfirmation) {
            return $openStepConfirmation;
        }
        $this->supersedeOpenOfTarget((int)$conversation->id, $toolName, $request->targetKey);
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->accountId = isset($conversation->accountId) ? (int)$conversation->accountId : null;
        $agentStepConfirmation->aiConversationId = (int)$conversation->id;
        $agentStepConfirmation->toolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        $agentStepConfirmation->toolName = mb_substr($toolName, 0, 120);
        $agentStepConfirmation->toolPackageClass = $callProvenance->toolPackageClass;
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode($toolArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $agentStepConfirmation->contentHash = $contentHash;
        static::applyRequestLines($agentStepConfirmation, $request);
        $agentStepConfirmation->preview = $request->stepPreview;
        $agentStepConfirmation->targetKey = mb_substr($request->targetKey, 0, 255);
        $agentStepConfirmation->linesHash = AgentStepConfirmation::computeLinesHash($request);
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+' . max(1, OwnerConsentSettings::current()->stepConfirmationOpenHours) . ' hours');
        $this->persist($agentStepConfirmation);
        return $agentStepConfirmation;
    }

    /**
     * The step's two lines: the English lines the model and the log read, and their text keys for the owner's screen
     * (null when the tool passed free lines: the screen then shows the English line).
     */
    public static function applyRequestLines(AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): void
    {
        $agentStepConfirmation->targetLine = $request->targetLine;
        $agentStepConfirmation->consequenceLine = $request->consequenceLine;
        $agentStepConfirmation->targetText = $request->targetText;
        $agentStepConfirmation->consequenceText = $request->consequenceText;
    }

    /**
     * Writes the generic step widget into the chat as the tool's row.
     *
     * @return bool whether the widget reached the chat
     * @deprecated since the proposal widgets: the consent step calls {@see showStepInChat()}, which writes the request's
     *     typed proposal when it has one; an override of this method is no longer asked
     */
    public function showInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget(
            $callProvenance,
            OwnerStepConfirmationConversationWidget::forStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash)
        );
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * Writes the step's widget into the chat as the tool's row: the request's typed proposal bound to the stored step
     * (an event to create, a contact change: {@see StepProposalConversationWidget}) when the tool gave one, else the
     * generic {@see OwnerStepConfirmationConversationWidget}. Both run and discard through the same port.
     *
     * @return bool whether the widget reached the chat
     */
    public function showStepInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget($callProvenance, $this->buildStepWidget($agentStepConfirmation, $request));
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * The widget that shows a stored step: a copy of the request's typed proposal bound to the step and its hash, or
     * the generic step confirmation.
     */
    public function buildStepWidget(AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): ConversationWidget
    {
        $stepProposalWidget = $request->getStepProposalWidget();
        if ($stepProposalWidget === null) {
            return OwnerStepConfirmationConversationWidget::forStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash);
        }
        return (clone $stepProposalWidget)->bindToStep((int)$agentStepConfirmation->id, (string)$agentStepConfirmation->contentHash);
    }

    /**
     * The owner's click: runs the stored step once. Refused unless the clicking account owns the conversation, the
     * step is open and not expired, and the hash the click sent matches the stored step. The outcome reaches the chat as
     * a STEP_CONFIRMATION signal that resumes the conversation; with `$resumesConversation = false` the signal is
     * written and the caller drives the next turn itself (the evaluation runner's click).
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException
     */
    public function execute(int $aiConversationId, int $stepConfirmationId, string $contentHash, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if ($agentStepConfirmation->contentHash !== $contentHash) {
            throw new BadRequestException('This step changed meanwhile; only the step shown in the chat can run.');
        }
        if (!$agentStepConfirmation->isOpen()) {
            throw new ForbiddenException('This step is no longer open (' . $agentStepConfirmation->status . ').');
        }
        $label = $agentStepConfirmation->targetLine ?? '';
        // one click wins: a conditional UPDATE … WHERE status = OPEN; a double click or a retry changes no row
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_RUNNING, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $toolArguments = $agentStepConfirmation->getToolArguments();
        if (AgentStepConfirmation::computeContentHash($agentStepConfirmation->toolName ?? '', $toolArguments) !== $agentStepConfirmation->contentHash) {
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, 'the stored step does not match its hash');
            $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_FAILED, $clickingAccountId, $agentStepConfirmation->id, $label, 'the stored step does not match its hash'), $resumesConversation);
            return $agentStepConfirmation;
        }
        $callProvenance = $this->buildStoredStepProvenance($agentStepConfirmation, $toolArguments);
        try {
            $toolResult = $this->runStoredStep($agentStepConfirmation, $toolArguments, $callProvenance);
        } catch (Throwable $executionFailure) {
            // a failure in our code, not the tool's answer: the owner and the agent read a plain sentence, the error
            // itself goes on to the application's error handling (logged there, the click answers with an error)
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, static::INTERNAL_FAILURE_TEXT);
            $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_FAILED, $clickingAccountId, $agentStepConfirmation->id, $label, static::INTERNAL_FAILURE_TEXT), $resumesConversation);
            throw $executionFailure;
        }
        $changedStepConsentRequest = $callProvenance->changedStepConsentRequest;
        if ($changedStepConsentRequest !== null) {
            // the tool describes the step differently now (the record changed since the owner saw it): nothing ran,
            // the agent calls the tool again and the owner gets the step as it reads now
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, $changedStepConsentRequest->targetLine . ' — ' . $changedStepConsentRequest->consequenceLine);
            $this->signalConversation($agentStepConfirmation, sprintf(
                static::SIGNAL_CHANGED,
                $clickingAccountId,
                $agentStepConfirmation->id,
                $label,
                $changedStepConsentRequest->targetLine,
                $changedStepConsentRequest->consequenceLine
            ), $resumesConversation);
            return $agentStepConfirmation;
        }
        if ($toolResult->isError) {
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, $toolResult->content);
            $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_FAILED, $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
            return $agentStepConfirmation;
        }
        $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_EXECUTED, $toolResult->content);
        $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_EXECUTED, $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The owner discards the step: it never runs. `$resumesConversation` as for {@see execute()}.
     *
     * @throws ForbiddenException|NotFoundException
     */
    public function discard(int $aiConversationId, int $stepConfirmationId, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_DISCARDED, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_DISCARDED, $clickingAccountId, $agentStepConfirmation->id, $agentStepConfirmation->targetLine ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The step as the owner reads it.
     *
     * @throws ForbiddenException|NotFoundException
     */
    public function requireStepOfOwner(int $aiConversationId, int $stepConfirmationId, int $accountId): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->findIgnoringRights($stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation || ($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
            throw new NotFoundException('Step not found.');
        }
        $ownerAccountId = $agentStepConfirmation->accountId ?? null;
        if ($ownerAccountId === null || $ownerAccountId !== $accountId) {
            throw new ForbiddenException('Only the owner of the conversation runs its steps.');
        }
        if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()) {
            $this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_EXPIRED, null);
        }
        if ($agentStepConfirmation->isRunningPastTimeout()) {
            $this->failInterruptedRun($agentStepConfirmation);
        }
        return $agentStepConfirmation;
    }

    /**
     * The call of the stored step: the owner's direct call (the click is the consent), naming the step, the
     * conversation it was asked in and the model's tool call that asked for it. So the consent step and the mandate
     * gate see that the owner confirmed exactly this call, and what the tool records about the call (an application's
     * handling notes, file changes) belongs to that conversation and that call. The conversation object itself stays
     * unset: no dialogue is read for a yes.
     *
     * @param array<array-key, mixed> $toolArguments
     */
    public function buildStoredStepProvenance(AgentStepConfirmation $agentStepConfirmation, array $toolArguments): AgentToolCallProvenance
    {
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent($this->findAgentSpaceOfStep($agentStepConfirmation));
        $callProvenance->toolName = $agentStepConfirmation->toolName ?? null;
        $callProvenance->toolArguments = $toolArguments;
        $callProvenance->stepConfirmationId = (int)$agentStepConfirmation->id;
        $callProvenance->conversationId = $agentStepConfirmation->aiConversationId ?? null;
        // the run the step belongs to (a sub-agent's step belongs to its root) and the owner, without loading the
        // dialogue: the worked records of the click land on the same row as the held try
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        $callProvenance->rootConversationId = $conversation?->rootConversationId ?? ($agentStepConfirmation->aiConversationId ?? null);
        $callProvenance->conversationOwnerAccountId = $agentStepConfirmation->accountId ?? ($conversation?->accountId ?? null);
        $callProvenance->toolCallId = $agentStepConfirmation->toolCallId ?? null;
        return $callProvenance;
    }

    /**
     * Runs the stored step through its own package with the call of {@see buildStoredStepProvenance()}.
     *
     * @param array<array-key, mixed> $toolArguments
     */
    protected function runStoredStep(AgentStepConfirmation $agentStepConfirmation, array $toolArguments, AgentToolCallProvenance $callProvenance): ToolResult
    {
        /** @var MCPToolExecutorService $mCPToolExecutorService */
        $mCPToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        // the click is the owner's consent: the step's records are worked on by the conversation and the call that
        // asked for it (the row held before counts the change now); owned rows are read before the step runs
        $storedToolCall = new ToolCall();
        $storedToolCall->name = $agentStepConfirmation->toolName ?? '';
        $storedToolCall->toolCallId = $agentStepConfirmation->toolCallId ?? '';
        $storedToolCall->arguments = $toolArguments;
        if (($agentStepConfirmation->toolPackageClass ?? '') !== '') {
            $callProvenance->toolPackageClass ??= $agentStepConfirmation->toolPackageClass;
        }
        /** @var AIConversationWorkedSubjectsService $aIConversationWorkedSubjectsService */
        $aIConversationWorkedSubjectsService = DDDService::instance()->getService(AIConversationWorkedSubjectsService::class);
        $aIConversationWorkedSubjectsService->readOwningSubjectsBeforeCall($storedToolCall, $callProvenance);
        // the records the step's write statements change (a step that fails after it wrote still binds its records)
        $recordChangeCapture = AgentToolCallRecordChangeCapture::start();
        $toolResult = null;
        try {
            $toolResult = $mCPToolExecutorService->execute(
                $agentStepConfirmation->toolName ?? '',
                $toolArguments,
                [$agentStepConfirmation->toolPackageClass ?? ''],
                ['stepConfirmationId' => $agentStepConfirmation->id, 'conversationId' => $agentStepConfirmation->aiConversationId ?? null],
                $callProvenance
            );
        } finally {
            $storedToolCall->recordChanges = $recordChangeCapture->stop();
            $aIConversationWorkedSubjectsService->recordWorkedSubjectsOfToolCall($storedToolCall, $toolResult, $callProvenance);
        }
        return $toolResult;
    }

    protected function findAgentSpaceOfStep(AgentStepConfirmation $agentStepConfirmation): ?AgentSpace
    {
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        if (!$conversation instanceof AIConversation) {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $conversation->agentSpace ?? null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    /**
     * Moves an OPEN step to `$newStatus` with one conditional UPDATE and mirrors it on the entity.
     *
     * @return bool true when this call changed the row
     */
    public function claimOpen(AgentStepConfirmation $agentStepConfirmation, string $newStatus, ?int $answeringAccountId): bool
    {
        $answeredAt = new DateTime();
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
            . ' SET stepConfirmation.status = :newStatus, stepConfirmation.answeredByAccountId = :answeredByAccountId,'
            . ' stepConfirmation.answeredAt = :answeredAt'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'newStatus' => $newStatus, 'answeredByAccountId' => $answeringAccountId, 'answeredAt' => $answeredAt,
            'stepConfirmationId' => (int)$agentStepConfirmation->id, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return false;
        }
        $agentStepConfirmation->status = $newStatus;
        $agentStepConfirmation->answeredByAccountId = $answeringAccountId;
        $agentStepConfirmation->answeredAt = $answeredAt;
        return true;
    }

    /**
     * The sweep (the reaper, `app:agent:reap`): OPEN steps past their expiry become EXPIRED, RUNNING steps past
     * {@see AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES} become FAILED.
     *
     * @return int[] The number of expired and of failed steps
     */
    public function sweepSteps(): array
    {
        return [$this->expireOpenSteps(), $this->failInterruptedRuns()];
    }

    /** OPEN steps past their expiry become EXPIRED */
    public function expireOpenSteps(): int
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :expiredStatus'
            . ' WHERE stepConfirmation.status = :openStatus AND stepConfirmation.expiresAt IS NOT NULL AND stepConfirmation.expiresAt < :now'
        );
        $updateQuery->setParameters(['expiredStatus' => AgentStepConfirmation::STATUS_EXPIRED, 'openStatus' => AgentStepConfirmation::STATUS_OPEN, 'now' => new DateTime()]);
        return (int)$updateQuery->execute();
    }

    /** RUNNING steps whose claim is older than the timeout become FAILED: their run stopped without a result */
    public function failInterruptedRuns(): int
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
            . ' SET stepConfirmation.status = :failedStatus, stepConfirmation.resultExcerpt = :resultExcerpt'
            . ' WHERE stepConfirmation.status = :runningStatus AND stepConfirmation.answeredAt < :runningBefore'
        );
        $updateQuery->setParameters([
            'failedStatus' => AgentStepConfirmation::STATUS_FAILED, 'resultExcerpt' => static::RUN_INTERRUPTED_TEXT,
            'runningStatus' => AgentStepConfirmation::STATUS_RUNNING,
            'runningBefore' => (new DateTime())->modify('-' . AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES . ' minutes'),
        ]);
        return (int)$updateQuery->execute();
    }

    /** One RUNNING step past the timeout, as the owner reads it: FAILED with the interruption as its outcome */
    protected function failInterruptedRun(AgentStepConfirmation $agentStepConfirmation): void
    {
        $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, static::RUN_INTERRUPTED_TEXT);
    }

    protected function findOpenOfConversation(int $aiConversationId, string $contentHash): ?AgentStepConfirmation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->andWhere("$alias.contentHash = :contentHash")->setParameter('contentHash', $contentHash)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
            $openStepConfirmation = $repository->find($queryBuilder, false)?->first();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmation instanceof AgentStepConfirmation && !$openStepConfirmation->isExpired() ? $openStepConfirmation : null;
    }

    /**
     * The open steps of the same tool for the same target become SUPERSEDED (a newer version of that step); steps of
     * the same tool for other targets (two tickets closed in one conversation) stay open.
     */
    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :supersededStatus'
            . ' WHERE stepConfirmation.aiConversationId = :aiConversationId AND stepConfirmation.toolName = :toolName'
            . ' AND stepConfirmation.targetKey = :targetKey AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'supersededStatus' => AgentStepConfirmation::STATUS_SUPERSEDED, 'aiConversationId' => $aiConversationId,
            'toolName' => $toolName, 'targetKey' => mb_substr($targetKey, 0, 255), 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        $updateQuery->execute();
    }

    public function findIgnoringRights(int $stepConfirmationId): ?AgentStepConfirmation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentStepConfirmation = $this->find($stepConfirmationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmation instanceof AgentStepConfirmation ? $agentStepConfirmation : null;
    }

    /** The outcome of a run step on its row: the status and the first lines of the result */
    protected function markOutcome(AgentStepConfirmation $agentStepConfirmation, string $outcomeStatus, string $resultText): void
    {
        $agentStepConfirmation->status = $outcomeStatus;
        $agentStepConfirmation->resultExcerpt = mb_substr(trim(static::readResultText($resultText)), 0, static::RESULT_EXCERPT_CHARS);
        $agentStepConfirmation->updatePartialIgnoringRights('status', 'resultExcerpt');
    }

    /**
     * The text of a tool result as the owner reads it: the text items of an MCP response (`{"content":[{"type":"text",
     * "text":…}]}`) joined by blank lines; any other result (a plain text, an exception message) as it is.
     */
    public static function readResultText(string $resultText): string
    {
        $decodedResult = json_decode($resultText, true);
        if (!is_array($decodedResult) || !is_array($decodedResult['content'] ?? null)) {
            return $resultText;
        }
        $textItems = [];
        foreach ($decodedResult['content'] as $contentItem) {
            if (is_array($contentItem) && ($contentItem['type'] ?? null) === 'text' && is_string($contentItem['text'] ?? null)) {
                $textItems[] = $contentItem['text'];
            }
        }
        return $textItems === [] ? $resultText : implode("\n\n", $textItems);
    }

    /** The outcome reaches the conversation as a statement of the platform; the agent continues */
    protected function signalConversation(AgentStepConfirmation $agentStepConfirmation, string $signalText, bool $resumesConversation = true): void
    {
        $conversation = $this->findConversationIgnoringRights($agentStepConfirmation->aiConversationId ?? 0);
        if (!$conversation instanceof AIConversation) {
            return;
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal($conversation, $signalText, static::getSignalSource(), resumesConversation: $resumesConversation);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AIConversationsService $aIConversationsService */
            $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $conversation = $aIConversationsService->find($aiConversationId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    public static function getSignalSource(): string
    {
        return AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION;
    }

    protected function persist(AgentStepConfirmation $agentStepConfirmation): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentStepConfirmation->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }
}
