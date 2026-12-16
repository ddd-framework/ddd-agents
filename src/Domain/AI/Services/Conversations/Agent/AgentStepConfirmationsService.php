<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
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
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Listeners\Conversations\AIConversationTurnStartListener;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use Psr\Log\LogLevel;
use RuntimeException;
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
 * Bundles: a step whose consent request carries a `bundleKey` joins the open step of the same key asked in the same
 * turn (the head) as one more step of ONE card ({@see openForStep()}, at most {@see MAXIMUM_STEPS_PER_BUNDLE}); it
 * writes no widget of its own. The owner reads the list ({@see findStepsOfBundle()}, {@see AgentStepConfirmation::computeBundleHash()}),
 * and the click on the head runs every step of the list ({@see execute()} with the list's hash: a step that joined after
 * the owner read it answers 409) after one all-or-nothing claim ({@see claimAllOpenSteps()}); each step runs through
 * {@see runStoredStep()} with its own outcome; one signal lists all outcomes. A discard of the head discards the list.
 *
 * Steps that end without running while nobody clicks them (EXPIRED: the reaper's sweep, the owner's read of a step past
 * its expiry, or the turn start itself) are told to the agent at the start of the next turn of their conversation
 * ({@see beforeTurnStarts()}, a turn-start listener): one `STEP_CONFIRMATIONS_ENDED` signal that owes no work and wakes
 * nothing, so the model no longer acts only on the step's old result ("do not call this tool again"). A told step
 * carries {@see EXPIRED_AND_TOLD_TEXT} as its outcome; an EXPIRED row without an outcome (also one written before this
 * notice existed) is told once, when its tool call is in the turn's context.
 *
 * @method AgentStepConfirmation|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentStepConfirmations findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 */
class AgentStepConfirmationsService extends EntitiesService implements AIConversationTurnStartListener
{
    public const string DEFAULT_ENTITY_CLASS = AgentStepConfirmation::class;

    /** @var int Characters of a step's result kept on the row and handed to the agent */
    public const int RESULT_EXCERPT_CHARS = 1500;

    public const string SIGNAL_EXECUTED = 'The owner (account %d) clicked "Run" on step #%d (%s). It was carried out exactly as stored. Its result: %s — Continue the task; do not repeat the step.';
    public const string SIGNAL_FAILED = 'The owner (account %d) clicked "Run" on step #%d (%s), but carrying it out failed: %s — Tell the owner briefly; do not retry on your own.';
    public const string SIGNAL_DISCARDED = 'The owner (account %d) DISCARDED step #%d (%s). It was NOT carried out. Continue without it, or ask the owner what to do instead.';
    public const string SIGNAL_CHANGED = 'The owner (account %d) clicked "Run" on step #%d (%s), but the step now reads differently (%s — %s), so it was NOT carried out. Call the tool again with the same arguments: the owner gets the step as it reads now.';

    /**
     * @var string The signals of a step the owner's typed message confirmed (`typedAgreementAlsoConfirms`): the same
     *     placeholders as {@see SIGNAL_EXECUTED}, {@see SIGNAL_FAILED} and {@see SIGNAL_CHANGED}
     */
    public const string SIGNAL_EXECUTED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat. It was carried out exactly as stored. Its result: %s — Continue the task; do not repeat the step.';
    public const string SIGNAL_FAILED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat, but carrying it out failed: %s — Tell the owner briefly; do not retry on your own.';
    public const string SIGNAL_CHANGED_BY_MESSAGE = 'The owner (account %d) confirmed step #%d (%s) by their message in the chat, but the step now reads differently (%s — %s), so it was NOT carried out. Call the tool again with the same arguments: the owner gets the step as it reads now.';

    /**
     * @var string The signal when the owner's message was not taken as confirming the one waiting step (`%d` = its id,
     *     `%s` = its target line)
     */
    public const string SIGNAL_NOT_CONFIRMED_BY_MESSAGE = 'The owner\'s last message was NOT taken as confirming step #%d (%s): nothing was carried out, and the step still waits for the click on its widget. If the owner asked for a change, call the tool again with the changed arguments (the owner then gets the changed step); if the owner asked something, answer it. Never say that the step ran.';

    /**
     * @var string The signal when the owner wrote while several steps wait (`%d` = their number, `%s` = one
     *     {@see WAITING_STEP_LINE} each): a message never runs one of them
     */
    public const string SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE = 'The owner\'s last message confirmed none of the %d steps that wait for a click (%s): with more than one step waiting, a message never runs one; each runs only by the click on its widget. Nothing was carried out. Never say that a step ran; tell the owner which steps wait when it helps.';

    /** @var string The line of one waiting step in {@see SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE}: id, tool, target */
    public const string WAITING_STEP_LINE = '#%d %s (%s)';

    /**
     * @var int The longest owner message (characters) read as a typed agreement: an agreement is short; a longer message
     *     (pasted mail or ticket text, a quote) never confirms a step
     */
    public const int MAXIMUM_TYPED_AGREEMENT_CHARACTERS = 300;

    /**
     * @var int|null The owner's message row that confirms the step the running {@see execute()} answers (a typed
     *     agreement, {@see executeConfirmedByTypedAgreement()}); null for a click. Set for that one call only.
     */
    protected ?int $confirmingOwnerMessageIndexOfRunningAnswer = null;

    /** @var int The most steps one bundle holds; one more starts a new bundle (a new card) */
    public const int MAXIMUM_STEPS_PER_BUNDLE = 25;

    /** @var int Characters of each step's result in the signal of a bundle (the row keeps {@see RESULT_EXCERPT_CHARS}) */
    public const int BUNDLE_SIGNAL_RESULT_CHARS = 300;

    public const string SIGNAL_BUNDLE_EXECUTED = 'The owner (account %d) clicked "Run" on step #%d, a list of %d steps. Each step was carried out as stored, in order, with its own outcome: %s — Continue the task; do not repeat a step that ran. Tell the owner briefly about every step that failed or was not carried out; do not retry those on your own.';
    public const string SIGNAL_BUNDLE_DISCARDED = 'The owner (account %d) DISCARDED step #%d, a list of %d steps: %s. None of them was carried out. Continue without them, or ask the owner what to do instead.';

    /** @var string The outcome line of a step that joined a list after the owner read it: it never runs with that click */
    public const string JOINED_AFTER_REVIEW_TEXT = 'It joined the list after the owner read it, so it was NOT carried out; call the tool again for it if it is still needed.';

    /**
     * @var string The outcome of an OPEN step of a list that a newer step for the same tool and target replaced (`%d` =
     *     the newer step's id): it never runs and leaves the list ({@see findStepsOfBundle()})
     */
    public const string REPLACED_IN_BUNDLE_TEXT = 'NOT carried out: replaced in its list by step #%d, a newer step for the same target.';

    /** @var string 409 of a click whose list differs from the one the owner read */
    public const string BUNDLE_CHANGED_TEXT = 'The list of steps changed since it was shown; review it again before running it.';

    /** @var string 409 of a click without the list's hash on a list of several steps (a client that shows one step only) */
    public const string BUNDLE_HASH_MISSING_TEXT = 'This step runs as a list of several steps, and this client did not show the list; update the client to review and run it.';

    /** @var string What the owner and the agent read when carrying out a step failed in our code (the error itself is logged) */
    public const string INTERNAL_FAILURE_TEXT = 'Carrying out the step failed with an internal error; it was reported.';

    /** @var string The outcome of a step whose run stopped without a result (the worker or the request died during it) */
    public const string RUN_INTERRUPTED_TEXT = 'The run of this step stopped without a result; check whether it took effect before running it again.';

    /**
     * @var string The outcome of an EXPIRED step once the agent was told ({@see beforeTurnStarts()}); an EXPIRED row
     *     without an outcome was not told yet
     */
    public const string EXPIRED_AND_TOLD_TEXT = 'NOT carried out: the step expired before the owner clicked it.';

    /**
     * @var string The signal of the steps that no longer wait (`%s` = one line per step): what the model reads at the
     *     start of the next turn instead of only the step's old result
     */
    public const string SIGNAL_STEPS_ENDED = 'These stored steps no longer wait for the owner\'s click, and their widgets can no longer be clicked: %s. Nothing of them was done. Never tell the owner that they wait in the chat or that they cannot be asked again. If the owner still wants one of them, call its tool again with the arguments it needs now: under the current settings it either runs directly or shows a new widget to click.';

    /** @var string The line of one step in {@see SIGNAL_STEPS_ENDED}: id, tool, target, status */
    public const string ENDED_STEP_LINE = '#%d %s (%s): %s';

    /** @var int The most steps one signal of {@see SIGNAL_STEPS_ENDED} names; further ones are told at the next turn */
    public const int MAXIMUM_STEPS_PER_ENDED_SIGNAL = 25;

    /**
     * Stores the step of a call that needs the owner's click and writes its widget into the chat. The same step (same
     * hash) still open in the conversation is reused; an older open step of the same tool for the same target (the
     * request's `targetKey`) there is SUPERSEDED (only the newest version of a step can run), unless it belongs to a
     * bundle (its card may list other steps); open steps of the same tool for other targets stay open.
     *
     * A request with a `bundleKey` joins the open head of the same key asked in the same turn (the owner message that
     * started it) while that bundle holds fewer than {@see MAXIMUM_STEPS_PER_BUNDLE} steps: the new row is a member
     * ({@see AgentStepConfirmation::$bundleStepConfirmationId}) and expires with the head. Otherwise the new row heads a
     * new bundle. A call without a turn (no owner message) is not bundled. Inside the list the same rule holds: an OPEN
     * step of the list for the same tool and target is replaced by the new one ({@see replaceOpenStepsOfTheSameTargetInBundle()}).
     *
     * The returned step is the one the caller shows: a member, or a head (also a member that took over the list of the
     * head it replaced).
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
        if ($request->confirmsInDirectMessage) {
            $agentStepConfirmation->chatCard = AgentStepChatCard::pendingDirectMessage();
        }
        $this->applyBundle($agentStepConfirmation, $callProvenance, $request);
        $this->persist($agentStepConfirmation);
        $this->replaceOpenStepsOfTheSameTargetInBundle($agentStepConfirmation);
        return $agentStepConfirmation;
    }

    /**
     * A new member of a list replaces every OPEN step of the same list for the same tool and target (the target key
     * compared by the database under the column's collation, as {@see supersedeOpenOfTarget()} compares it): the older
     * step is SUPERSEDED with {@see REPLACED_IN_BUNDLE_TEXT} and leaves the list, so the list's hash changes and a click
     * with the hash read before answers 409. A replaced head hands its list to the new step
     * ({@see takeOverListOfReplacedHead()}).
     */
    protected function replaceOpenStepsOfTheSameTargetInBundle(AgentStepConfirmation $newStepConfirmation): void
    {
        if (!$newStepConfirmation->isBundleMember() || !isset($newStepConfirmation->id)) {
            return;
        }
        $headId = (int)$newStepConfirmation->bundleStepConfirmationId;
        $replacedHead = null;
        $openStepsOfTarget = $this->findOpenStepsOfTarget(
            (int)$newStepConfirmation->aiConversationId,
            (string)$newStepConfirmation->toolName,
            (string)$newStepConfirmation->targetKey
        );
        foreach ($openStepsOfTarget->getElements() as $openStepConfirmation) {
            if ((int)$openStepConfirmation->id === (int)$newStepConfirmation->id || ($openStepConfirmation->bundleKey ?? null) === null
                || $openStepConfirmation->getBundleHeadStepConfirmationId() !== $headId
            ) {
                continue;
            }
            if ($openStepConfirmation->isBundleHead()) {
                $replacedHead = $openStepConfirmation;
                continue;
            }
            $this->markReplacedInBundle($openStepConfirmation, $newStepConfirmation);
        }
        if ($replacedHead !== null) {
            $this->takeOverListOfReplacedHead($replacedHead, $newStepConfirmation);
        }
    }

    /** The OPEN step leaves its list for a newer one; false when it was answered meanwhile (it stays as it is) */
    protected function markReplacedInBundle(AgentStepConfirmation $replacedStepConfirmation, AgentStepConfirmation $newStepConfirmation): bool
    {
        if (!$this->claimOpen($replacedStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, null)) {
            return false;
        }
        $this->markOutcome($replacedStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, sprintf(static::REPLACED_IN_BUNDLE_TEXT, (int)$newStepConfirmation->id));
        return true;
    }

    /**
     * The head itself was replaced: the new step becomes the head of the list (its card is written by the caller), keeps
     * the list's expiry, and every OPEN member of the old head moves to it. The old head's card lists only the old head,
     * SUPERSEDED; a click on it answers 409. When the owner answered the old list meanwhile the new step stays a member
     * of it, and the click supersedes it as joined after review.
     */
    protected function takeOverListOfReplacedHead(AgentStepConfirmation $replacedHead, AgentStepConfirmation $newStepConfirmation): void
    {
        if (!$this->markReplacedInBundle($replacedHead, $newStepConfirmation)) {
            return;
        }
        $newStepConfirmation->bundleStepConfirmationId = null;
        $newStepConfirmation->expiresAt = $replacedHead->expiresAt ?? $newStepConfirmation->expiresAt;
        $newStepConfirmation->updatePartialIgnoringRights('bundleStepConfirmationId', 'expiresAt');
        foreach ($this->findOpenStepsOfConversation((int)$newStepConfirmation->aiConversationId)->getElements() as $openStepConfirmation) {
            if (($openStepConfirmation->bundleStepConfirmationId ?? null) === (int)$replacedHead->id) {
                $openStepConfirmation->bundleStepConfirmationId = (int)$newStepConfirmation->id;
                $openStepConfirmation->updatePartialIgnoringRights('bundleStepConfirmationId');
            }
        }
    }

    /** Whether the step left its list for a newer step of the same target ({@see REPLACED_IN_BUNDLE_TEXT}) */
    public static function isReplacedInBundle(AgentStepConfirmation $agentStepConfirmation): bool
    {
        return ($agentStepConfirmation->status ?? null) === AgentStepConfirmation::STATUS_SUPERSEDED
            && str_starts_with((string)($agentStepConfirmation->resultExcerpt ?? ''), strstr(static::REPLACED_IN_BUNDLE_TEXT, '%d', true));
    }

    /**
     * The step's bundle: a member of the open head of the same key and turn that still has room, else the head of a new
     * bundle; no bundle without a key or a turn.
     */
    protected function applyBundle(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): void
    {
        $bundleKey = $request->bundleKey;
        $turnKey = static::findTurnKeyOfCall($callProvenance);
        if ($bundleKey === null || $bundleKey === '' || $turnKey === null) {
            return;
        }
        $agentStepConfirmation->bundleKey = $bundleKey;
        $agentStepConfirmation->bundleTurnKey = $turnKey;
        $bundleHead = $this->findOpenBundleHeadToJoin((int)$agentStepConfirmation->aiConversationId, $bundleKey, $turnKey);
        if ($bundleHead === null) {
            return;
        }
        $agentStepConfirmation->bundleStepConfirmationId = (int)$bundleHead->id;
        // the bundle expires as a whole: the member keeps the head's expiry
        $agentStepConfirmation->expiresAt = $bundleHead->expiresAt ?? $agentStepConfirmation->expiresAt;
    }

    /** The turn of a call: the owner message that started it; null without one (no bundle then) */
    public static function findTurnKeyOfCall(AgentToolCallProvenance $callProvenance): ?string
    {
        $sourceUserMessageId = $callProvenance->getSourceUserMessageId();
        return $sourceUserMessageId !== null ? 'message:' . $sourceUserMessageId : null;
    }

    /**
     * The newest open head of `$bundleKey` asked in `$turnKey` whose bundle holds fewer than
     * {@see MAXIMUM_STEPS_PER_BUNDLE} steps; null when none (a new bundle starts).
     */
    protected function findOpenBundleHeadToJoin(int $aiConversationId, string $bundleKey, string $turnKey): ?AgentStepConfirmation
    {
        $openStepConfirmations = $this->findOpenStepsOfConversation($aiConversationId);
        $openStepCountsByHeadId = [];
        foreach ($openStepConfirmations->getElements() as $openStepConfirmation) {
            $headId = $openStepConfirmation->getBundleHeadStepConfirmationId();
            if ($headId !== null && ($openStepConfirmation->bundleKey ?? null) !== null) {
                $openStepCountsByHeadId[$headId] = ($openStepCountsByHeadId[$headId] ?? 0) + 1;
            }
        }
        $bundleHead = null;
        foreach ($openStepConfirmations->getElements() as $openStepConfirmation) {
            if (!$openStepConfirmation->isBundleHead() || $openStepConfirmation->isExpired()
                || $openStepConfirmation->bundleKey !== $bundleKey || ($openStepConfirmation->bundleTurnKey ?? null) !== $turnKey
                || ($openStepCountsByHeadId[(int)$openStepConfirmation->id] ?? 1) >= static::MAXIMUM_STEPS_PER_BUNDLE
            ) {
                continue;
            }
            if ($bundleHead === null || (int)$openStepConfirmation->id > (int)$bundleHead->id) {
                $bundleHead = $openStepConfirmation;
            }
        }
        return $bundleHead;
    }

    /**
     * Whether an owner step of the conversation still waits for its click (OPEN and not expired), read without rights
     * (a platform check of the loop, never shown).
     */
    public function hasOpenStepsOfConversation(int $aiConversationId): bool
    {
        foreach ($this->findOpenStepsOfConversation($aiConversationId)->getElements() as $openStepConfirmation) {
            if ($openStepConfirmation->isOpen()) {
                return true;
            }
        }
        return false;
    }

    /** The OPEN steps of a conversation, read without rights (the service checked the owner) */
    protected function findOpenStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->orderBy("$alias.id", 'ASC');
            $openStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmations instanceof AgentStepConfirmations ? $openStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * The steps of the bundle a step belongs to, in order, the head first: the head and every row that joined it,
     * whatever their state, except a step a newer one of the same target replaced ({@see isReplacedInBundle()}). A
     * step without a bundle is a list of itself (also a replaced step, whose list is gone).
     */
    public function findStepsOfBundle(AgentStepConfirmation $agentStepConfirmation): AgentStepConfirmations
    {
        $bundleSteps = AgentStepConfirmations::newInstance();
        $headId = $agentStepConfirmation->getBundleHeadStepConfirmationId();
        if (($agentStepConfirmation->bundleKey ?? null) === null || $headId === null || !isset($agentStepConfirmation->aiConversationId)) {
            $bundleSteps->add($agentStepConfirmation);
            return $bundleSteps;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            // no lower id bound: a member that moved to the step that replaced its head has a lower id than its head
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', (int)$agentStepConfirmation->aiConversationId)
                ->orderBy("$alias.id", 'ASC');
            $candidateSteps = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $memberSteps = [];
        foreach ($candidateSteps?->getElements() ?? [] as $candidateStep) {
            if (static::isReplacedInBundle($candidateStep)) {
                continue;
            }
            if ((int)$candidateStep->id === $headId) {
                $bundleSteps->add($candidateStep);
            } elseif (($candidateStep->bundleStepConfirmationId ?? null) === $headId) {
                $memberSteps[] = $candidateStep;
            }
        }
        foreach ($memberSteps as $memberStep) {
            $bundleSteps->add($memberStep);
        }
        if ($bundleSteps->count() === 0) {
            $bundleSteps->add($agentStepConfirmation);
        }
        return $bundleSteps;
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
     * The head of a bundle runs its whole list ({@see executeBundle()}). `$bundleHash` is the hash of the list as the
     * owner read it ({@see AgentStepConfirmation::computeBundleHash()}); the click is refused with 409 when it differs
     * from the list as stored now (a step joined since), and — fail-closed — when a list of several steps is clicked
     * without it (a client that shows one step only: it would run steps the owner never saw). A single step runs
     * without it, as before. A member of a bundle is never clicked on its own (400).
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException|ConflictException
     */
    public function execute(int $aiConversationId, int $stepConfirmationId, string $contentHash, int $clickingAccountId, bool $resumesConversation = true, ?string $bundleHash = null): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if ($agentStepConfirmation->isBundleMember()) {
            throw new BadRequestException('This step belongs to the list of step #' . $agentStepConfirmation->bundleStepConfirmationId . '; it runs only with that list.');
        }
        if (static::isReplacedInBundle($agentStepConfirmation)) {
            // the owner read a list whose step was replaced since: the list changed
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
        if ($agentStepConfirmation->contentHash !== $contentHash) {
            throw new BadRequestException('This step changed meanwhile; only the step shown in the chat can run.');
        }
        if (!$agentStepConfirmation->isOpen()) {
            throw new ForbiddenException('This step is no longer open (' . $agentStepConfirmation->status . ').');
        }
        $bundleSteps = $agentStepConfirmation->isBundleHead() ? $this->findStepsOfBundle($agentStepConfirmation) : null;
        if ($bundleSteps !== null) {
            $this->requireBundleHashOfClick($bundleSteps, $bundleHash);
            if ($bundleSteps->count() > 1) {
                return $this->executeBundle($agentStepConfirmation, $bundleSteps, $clickingAccountId, $resumesConversation);
            }
        }
        $label = $agentStepConfirmation->targetLine ?? '';
        // one click wins: a conditional UPDATE … WHERE status = OPEN; a double click or a retry changes no row
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_RUNNING, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $this->recordConfirmationChannelOfRunningAnswer($agentStepConfirmation);
        if ($bundleSteps !== null) {
            // a step that joined between the owner's read and the claim never runs with this click
            $this->supersedeStepsJoinedAfterReview($agentStepConfirmation, $bundleSteps);
        }
        $toolArguments = $agentStepConfirmation->getToolArguments();
        if (AgentStepConfirmation::computeContentHash($agentStepConfirmation->toolName ?? '', $toolArguments) !== $agentStepConfirmation->contentHash) {
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, 'the stored step does not match its hash');
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, 'the stored step does not match its hash'), $resumesConversation);
            return $agentStepConfirmation;
        }
        $callProvenance = $this->buildStoredStepProvenance($agentStepConfirmation, $toolArguments);
        try {
            $toolResult = $this->runStoredStep($agentStepConfirmation, $toolArguments, $callProvenance);
        } catch (Throwable $executionFailure) {
            // a failure in our code, not the tool's answer: the owner and the agent read a plain sentence, the error
            // itself goes on to the application's error handling (logged there, the click answers with an error)
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_FAILED, static::INTERNAL_FAILURE_TEXT);
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, static::INTERNAL_FAILURE_TEXT), $resumesConversation);
            throw $executionFailure;
        }
        $changedStepConsentRequest = $callProvenance->changedStepConsentRequest;
        if ($changedStepConsentRequest !== null) {
            // the tool describes the step differently now (the record changed since the owner saw it): nothing ran,
            // the agent calls the tool again and the owner gets the step as it reads now
            $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_SUPERSEDED, $changedStepConsentRequest->targetLine . ' — ' . $changedStepConsentRequest->consequenceLine);
            $this->signalConversation($agentStepConfirmation, sprintf(
                $this->findAnswerSignalTemplate(static::SIGNAL_CHANGED),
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
            $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_FAILED), $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
            return $agentStepConfirmation;
        }
        $this->markOutcome($agentStepConfirmation, AgentStepConfirmation::STATUS_EXECUTED, $toolResult->content);
        $this->signalConversation($agentStepConfirmation, sprintf($this->findAnswerSignalTemplate(static::SIGNAL_EXECUTED), $clickingAccountId, $agentStepConfirmation->id, $label, $agentStepConfirmation->resultExcerpt ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The running answer of {@see execute()} is the owner's typed agreement ({@see executeConfirmedByTypedAgreement()}):
     * right after this call claimed the step, the step records it ({@see AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED}
     * and the owner's message row), so the card shows it as confirmed in the chat. A click records nothing (no channel).
     */
    protected function recordConfirmationChannelOfRunningAnswer(AgentStepConfirmation $agentStepConfirmation): void
    {
        if ($this->confirmingOwnerMessageIndexOfRunningAnswer === null) {
            return;
        }
        $agentStepConfirmation->confirmationChannel = AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED;
        $agentStepConfirmation->confirmingOwnerMessageIndex = $this->confirmingOwnerMessageIndexOfRunningAnswer;
        $agentStepConfirmation->updatePartialIgnoringRights('confirmationChannel', 'confirmingOwnerMessageIndex');
    }

    /** The signal template of the running answer: the click's, or its counterpart for the owner's typed agreement */
    protected function findAnswerSignalTemplate(string $clickSignalTemplate): string
    {
        if ($this->confirmingOwnerMessageIndexOfRunningAnswer === null) {
            return $clickSignalTemplate;
        }
        return match ($clickSignalTemplate) {
            static::SIGNAL_EXECUTED => static::SIGNAL_EXECUTED_BY_MESSAGE,
            static::SIGNAL_FAILED => static::SIGNAL_FAILED_BY_MESSAGE,
            static::SIGNAL_CHANGED => static::SIGNAL_CHANGED_BY_MESSAGE,
            default => $clickSignalTemplate,
        };
    }

    /**
     * Runs a stored step the owner's typed message confirmed, exactly as the owner's click would: {@see execute()} with
     * the step's own hash and its list's hash, as the conversation's owner, without a resume (the turn of that message
     * is starting). The same checks hold (the owner, OPEN and not expired, the hash, the compare-and-set, the lines the
     * tool builds now); the step records {@see AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED} and the message row.
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException|ConflictException
     */
    public function executeConfirmedByTypedAgreement(AgentStepConfirmation $agentStepConfirmation, int $ownerMessageIndex): AgentStepConfirmation
    {
        $this->confirmingOwnerMessageIndexOfRunningAnswer = $ownerMessageIndex;
        try {
            return $this->execute(
                (int)($agentStepConfirmation->aiConversationId ?? 0),
                (int)$agentStepConfirmation->id,
                (string)($agentStepConfirmation->contentHash ?? ''),
                (int)($agentStepConfirmation->accountId ?? 0),
                false,
                AgentStepConfirmation::computeBundleHash($this->findStepsOfBundle($agentStepConfirmation))
            );
        } finally {
            $this->confirmingOwnerMessageIndexOfRunningAnswer = null;
        }
    }

    /**
     * The list's hash of a click: required for a list of several steps (fail-closed for a client that shows one step
     * only), checked whenever it is sent.
     *
     * @throws ConflictException
     */
    protected function requireBundleHashOfClick(AgentStepConfirmations $bundleSteps, ?string $bundleHash): void
    {
        if ($bundleHash === null || $bundleHash === '') {
            if ($bundleSteps->count() > 1) {
                throw new ConflictException(static::BUNDLE_HASH_MISSING_TEXT);
            }
            return;
        }
        if (!hash_equals(AgentStepConfirmation::computeBundleHash($bundleSteps), $bundleHash)) {
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
    }

    /**
     * Runs every step of a bundle after one all-or-nothing claim: every step moves from OPEN to RUNNING in one
     * conditional UPDATE, or none does and the click is refused (no partial claim). Each step then runs through
     * {@see runStoredStep()} — its own call, its own record changes and worked records, its own outcome on its row; a
     * step that fails (in the tool or in our code) does not stop the others. One signal lists every outcome.
     *
     * @throws ForbiddenException
     */
    protected function executeBundle(AgentStepConfirmation $bundleHead, AgentStepConfirmations $bundleSteps, int $clickingAccountId, bool $resumesConversation): AgentStepConfirmation
    {
        if (!$this->claimAllOpenSteps($bundleSteps, AgentStepConfirmation::STATUS_RUNNING, $clickingAccountId)) {
            throw new ForbiddenException('This list of steps was answered meanwhile.');
        }
        $outcomeLines = [];
        foreach ($bundleSteps->getElements() as $bundleStep) {
            $this->runClaimedBundleStep($bundleStep);
            $outcomeLines[] = static::buildBundleOutcomeLine($bundleStep);
        }
        foreach ($this->supersedeStepsJoinedAfterReview($bundleHead, $bundleSteps)->getElements() as $lateStep) {
            $outcomeLines[] = static::buildBundleOutcomeLine($lateStep);
        }
        $this->signalConversation($bundleHead, sprintf(
            static::SIGNAL_BUNDLE_EXECUTED,
            $clickingAccountId,
            $bundleHead->id,
            $bundleSteps->count(),
            implode(' · ', $outcomeLines)
        ), $resumesConversation);
        return $bundleHead;
    }

    /** One claimed step of a bundle: run as stored, its outcome on its row; never throws */
    protected function runClaimedBundleStep(AgentStepConfirmation $bundleStep): void
    {
        $toolArguments = $bundleStep->getToolArguments();
        if (AgentStepConfirmation::computeContentHash($bundleStep->toolName ?? '', $toolArguments) !== $bundleStep->contentHash) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_FAILED, 'the stored step does not match its hash');
            return;
        }
        $callProvenance = $this->buildStoredStepProvenance($bundleStep, $toolArguments);
        try {
            $toolResult = $this->runStoredStep($bundleStep, $toolArguments, $callProvenance);
        } catch (Throwable $executionFailure) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_FAILED, static::INTERNAL_FAILURE_TEXT);
            $this->logBundleStepFailure($bundleStep, $executionFailure);
            return;
        }
        $changedStepConsentRequest = $callProvenance->changedStepConsentRequest;
        if ($changedStepConsentRequest !== null) {
            $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, 'NOT carried out: the step now reads differently ('
                . $changedStepConsentRequest->targetLine . ' — ' . $changedStepConsentRequest->consequenceLine . '); call the tool again for it.');
            return;
        }
        $this->markOutcome($bundleStep, $toolResult->isError ? AgentStepConfirmation::STATUS_FAILED : AgentStepConfirmation::STATUS_EXECUTED, $toolResult->content);
    }

    /** A step of a bundle that failed in our code: into the issues log (the other steps go on) */
    protected function logBundleStepFailure(AgentStepConfirmation $bundleStep, Throwable $executionFailure): void
    {
        $context = ['stepConfirmationId' => $bundleStep->id ?? null, 'conversationId' => $bundleStep->aiConversationId ?? null, 'toolName' => $bundleStep->toolName ?? null];
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(new RuntimeException('A step of a confirmed list failed: ' . $executionFailure->getMessage(), 0, $executionFailure), LogLevel::ERROR, $context);
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->error('[StepConfirmation] a step of a confirmed list failed', $context + [
                'reason' => $executionFailure::class . ': ' . mb_substr($executionFailure->getMessage(), 0, 200),
                'issuesLogFailure' => mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        }
    }

    /** The line of one step in the signal of a bundle: id, target, status, the start of its result */
    public static function buildBundleOutcomeLine(AgentStepConfirmation $bundleStep): string
    {
        $resultExcerpt = trim((string)($bundleStep->resultExcerpt ?? ''));
        if (mb_strlen($resultExcerpt) > static::BUNDLE_SIGNAL_RESULT_CHARS) {
            $resultExcerpt = mb_substr($resultExcerpt, 0, static::BUNDLE_SIGNAL_RESULT_CHARS) . '…';
        }
        return '#' . ($bundleStep->id ?? 0) . ' (' . ($bundleStep->targetLine ?? '') . '): ' . $bundleStep->status
            . ($resultExcerpt !== '' ? ' — ' . $resultExcerpt : '');
    }

    /**
     * The steps that joined the bundle after the owner read it and are still open once the list was claimed: they
     * never run with this click; SUPERSEDED with {@see JOINED_AFTER_REVIEW_TEXT}.
     */
    protected function supersedeStepsJoinedAfterReview(AgentStepConfirmation $bundleHead, AgentStepConfirmations $reviewedSteps): AgentStepConfirmations
    {
        $reviewedIds = [];
        foreach ($reviewedSteps->getElements() as $reviewedStep) {
            $reviewedIds[(int)$reviewedStep->id] = true;
        }
        $lateSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findStepsOfBundle($bundleHead)->getElements() as $bundleStep) {
            if (!isset($reviewedIds[(int)$bundleStep->id]) && $bundleStep->status === AgentStepConfirmation::STATUS_OPEN
                && $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, null)
            ) {
                $this->markOutcome($bundleStep, AgentStepConfirmation::STATUS_SUPERSEDED, static::JOINED_AFTER_REVIEW_TEXT);
                $lateSteps->add($bundleStep);
            }
        }
        return $lateSteps;
    }

    /**
     * The owner discards the step: it never runs. The head of a bundle discards every open step of its list, with one
     * signal. `$resumesConversation` as for {@see execute()}. A member of a bundle is never discarded on its own (400).
     *
     * @throws ForbiddenException|NotFoundException|BadRequestException
     */
    public function discard(int $aiConversationId, int $stepConfirmationId, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        $agentStepConfirmation = $this->requireStepOfOwner($aiConversationId, $stepConfirmationId, $clickingAccountId);
        if ($agentStepConfirmation->isBundleMember()) {
            throw new BadRequestException('This step belongs to the list of step #' . $agentStepConfirmation->bundleStepConfirmationId . '; it is discarded only with that list.');
        }
        if (static::isReplacedInBundle($agentStepConfirmation)) {
            throw new ConflictException(static::BUNDLE_CHANGED_TEXT);
        }
        if (!$this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_DISCARDED, $clickingAccountId)) {
            throw new ForbiddenException('This step was answered meanwhile.');
        }
        $discardedSteps = AgentStepConfirmations::newInstance();
        $discardedSteps->add($agentStepConfirmation);
        if ($agentStepConfirmation->isBundleHead()) {
            foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
                if ((int)$bundleStep->id !== (int)$agentStepConfirmation->id && $bundleStep->status === AgentStepConfirmation::STATUS_OPEN
                    && $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_DISCARDED, $clickingAccountId)
                ) {
                    $discardedSteps->add($bundleStep);
                }
            }
        }
        if ($discardedSteps->count() > 1) {
            $discardedLines = [];
            foreach ($discardedSteps->getElements() as $discardedStep) {
                $discardedLines[] = '#' . $discardedStep->id . ' (' . ($discardedStep->targetLine ?? '') . ')';
            }
            $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_BUNDLE_DISCARDED, $clickingAccountId, $agentStepConfirmation->id, $discardedSteps->count(), implode(' · ', $discardedLines)), $resumesConversation);
            return $agentStepConfirmation;
        }
        $this->signalConversation($agentStepConfirmation, sprintf(static::SIGNAL_DISCARDED, $clickingAccountId, $agentStepConfirmation->id, $agentStepConfirmation->targetLine ?? ''), $resumesConversation);
        return $agentStepConfirmation;
    }

    /**
     * The step as the owner reads it. An expired head expires its whole list.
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
        if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()
            && $this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_EXPIRED, null) && $agentStepConfirmation->isBundleHead()
        ) {
            foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
                if ($bundleStep->status === AgentStepConfirmation::STATUS_OPEN) {
                    $this->claimOpen($bundleStep, AgentStepConfirmation::STATUS_EXPIRED, null);
                }
            }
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
     * Moves every step of `$agentStepConfirmations` from OPEN to `$newStatus` in ONE conditional UPDATE inside a
     * transaction: when the UPDATE does not move every one of them (a step was answered, expired or superseded
     * meanwhile) it is rolled back and nothing moved. Mirrors the new state on the entities.
     *
     * @return bool true when this call moved every step
     */
    public function claimAllOpenSteps(AgentStepConfirmations $agentStepConfirmations, string $newStatus, ?int $answeringAccountId): bool
    {
        $stepIds = [];
        foreach ($agentStepConfirmations->getElements() as $agentStepConfirmation) {
            $stepIds[] = (int)$agentStepConfirmation->id;
        }
        if ($stepIds === []) {
            return false;
        }
        $answeredAt = new DateTime();
        $entityManager = EntityManagerFactory::getInstance();
        $connection = $entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $updateQuery = $entityManager->createQuery(
                'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
                . ' SET stepConfirmation.status = :newStatus, stepConfirmation.answeredByAccountId = :answeredByAccountId,'
                . ' stepConfirmation.answeredAt = :answeredAt'
                . ' WHERE stepConfirmation.id IN (:stepConfirmationIds) AND stepConfirmation.status = :openStatus'
            );
            $updateQuery->setParameters([
                'newStatus' => $newStatus, 'answeredByAccountId' => $answeringAccountId, 'answeredAt' => $answeredAt,
                'stepConfirmationIds' => $stepIds, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
            ]);
            if ((int)$updateQuery->execute() !== count(array_unique($stepIds))) {
                $connection->rollBack();
                return false;
            }
            $connection->commit();
        } catch (Throwable $claimFailure) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $claimFailure;
        }
        foreach ($agentStepConfirmations->getElements() as $agentStepConfirmation) {
            $agentStepConfirmation->status = $newStatus;
            $agentStepConfirmation->answeredByAccountId = $answeringAccountId;
            $agentStepConfirmation->answeredAt = $answeredAt;
        }
        return true;
    }

    /**
     * The sweep (the reaper, `app:agent:reap`): OPEN steps past their expiry become EXPIRED, RUNNING steps past
     * {@see AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES} become FAILED. A bundle expires as a whole: its members
     * carry the head's expiry ({@see applyBundle()}).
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
     * the same tool for other targets (two tickets closed in one conversation) stay open, and so does a step of a bundle
     * (its card may list other steps; inside the list {@see replaceOpenStepsOfTheSameTargetInBundle()} applies the rule).
     * The target key is compared by the database ({@see findOpenStepsOfTarget()}).
     */
    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
        $supersededIds = [];
        foreach ($this->findOpenStepsOfTarget($aiConversationId, $toolName, $targetKey)->getElements() as $openStepConfirmation) {
            if (($openStepConfirmation->bundleKey ?? null) === null) {
                $supersededIds[] = (int)$openStepConfirmation->id;
            }
        }
        if ($supersededIds === []) {
            return;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.status = :supersededStatus'
            . ' WHERE stepConfirmation.id IN (:stepConfirmationIds) AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'supersededStatus' => AgentStepConfirmation::STATUS_SUPERSEDED, 'stepConfirmationIds' => $supersededIds,
            'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        $updateQuery->execute();
    }

    /**
     * The OPEN steps of a conversation for one tool and target, read without rights. The target key (cut to the
     * column's 255 characters) is compared in SQL, so two keys the column's collation treats as equal (case, accents
     * under a case- and accent-insensitive collation) are the same target, as before bundling.
     */
    protected function findOpenStepsOfTarget(int $aiConversationId, string $toolName, string $targetKey): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.toolName = :toolName")->setParameter('toolName', $toolName)
                ->andWhere("$alias.targetKey = :targetKey")->setParameter('targetKey', mb_substr($targetKey, 0, 255))
                ->andWhere("$alias.status = :openStatus")->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)
                ->orderBy("$alias.id", 'ASC');
            $openStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $openStepConfirmations instanceof AgentStepConfirmations ? $openStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * One stored step of a conversation as it is stored, for a reader that only looks (an admin's inspection, the
     * transcript of a chat connection): read with the rights lifted, nothing claimed, expired or failed on the way (the
     * owner's read does that). Null when the step does not exist or belongs to another conversation.
     */
    public function findStepOfConversation(int $aiConversationId, int $stepConfirmationId): ?AgentStepConfirmation
    {
        $agentStepConfirmation = $this->findIgnoringRights($stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation || ($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
            return null;
        }
        return $agentStepConfirmation;
    }

    /** @var int How many of a conversation's newest steps a chat transcript reads to join its approval cards */
    public const int MAXIMUM_CHAT_CARD_STEPS = 200;

    /**
     * The newest steps of a conversation ({@see self::MAXIMUM_CHAT_CARD_STEPS}, newest first), read with the rights
     * lifted for a reader that only looks: the chat transcript reads them once and joins every approval card with its
     * step ({@see self::findStepOfChatCard()}).
     */
    public function findNewestStepsOfConversationIgnoringRights(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->orderBy("$alias.id", 'DESC')
                ->setMaxResults(static::MAXIMUM_CHAT_CARD_STEPS);
            $agentStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmations instanceof AgentStepConfirmations ? $agentStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /**
     * The step of a conversation whose approval card was posted as `$cardMessageId` on the connection (the chat
     * transcript joins a card row with its step), among `$newestStepsOfConversation` when the caller read them already
     * ({@see self::findNewestStepsOfConversationIgnoringRights()}), else read here; null when none.
     */
    public function findStepOfChatCard(
        int $aiConversationId,
        int $agentConnectionId,
        string $cardMessageId,
        ?AgentStepConfirmations $newestStepsOfConversation = null
    ): ?AgentStepConfirmation {
        if ($cardMessageId === '') {
            return null;
        }
        $newestStepsOfConversation ??= $this->findNewestStepsOfConversationIgnoringRights($aiConversationId);
        foreach ($newestStepsOfConversation->getElements() as $agentStepConfirmation) {
            if (($agentStepConfirmation->aiConversationId ?? null) !== $aiConversationId) {
                continue;
            }
            $chatCard = $agentStepConfirmation->chatCard ?? null;
            if ($chatCard !== null && $chatCard->agentConnectionId === $agentConnectionId && $chatCard->messageId === $cardMessageId) {
                return $agentStepConfirmation;
            }
        }
        return null;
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

    /**
     * Whether `$agentStepConfirmation` — the OPEN step {@see openForStep()} returned for this call — was stored by an
     * EARLIER call of the same owner turn with the same tool and arguments: then the call is a repeat, stores nothing and
     * writes no second widget (the first one is still shown and clickable). Not a repeat: a step this call stored, the
     * same tool call retried, and the same step asked again in a later owner turn (its widget is written again there).
     * The turn is read from the step's stored turn key (a step of a bundle), else from the row of the step's tool call
     * in the loaded rows (at or after the newest owner turn start), else from the creation times of the step and of the
     * owner message that started this call.
     */
    public function isOpenStepAskedEarlierInTheSameOwnerTurn(
        AgentStepConfirmation $agentStepConfirmation,
        AgentToolCallProvenance $callProvenance,
        ?AIConversationMessages $messages = null
    ): bool {
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        $callToolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        if (!$agentStepConfirmation->isOpen() || $stepToolCallId === null || $stepToolCallId === $callToolCallId) {
            return false;
        }
        $turnKeyOfCall = static::findTurnKeyOfCall($callProvenance);
        if (($agentStepConfirmation->bundleTurnKey ?? null) !== null && $turnKeyOfCall !== null) {
            return $agentStepConfirmation->bundleTurnKey === $turnKeyOfCall;
        }
        $messages ??= $callProvenance->conversationMessages;
        $stepCallMessageIndex = $messages instanceof AIConversationMessages ? static::findMessageIndexOfToolCallId($messages, $stepToolCallId) : null;
        if ($stepCallMessageIndex !== null) {
            return $stepCallMessageIndex >= $messages->getNewestOwnerTurnStartIndex();
        }
        $stepCreatedTime = $agentStepConfirmation->getCreatedTime();
        $turnStartTime = $callProvenance->sourceUserMessage?->getCreatedTime();
        return $stepCreatedTime !== null && $turnStartTime !== null && $stepCreatedTime >= $turnStartTime;
    }

    /**
     * Whether `$agentStepConfirmation` — the OPEN step {@see openForStep()} returned for this call — was stored, or last
     * shown again, by an EARLIER tool call (another call id): the step waited already when this call asked for it. False
     * for a step this call stored, for the same tool call retried, and when either side has no call id.
     */
    public function isOpenStepOfAnEarlierCall(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance): bool
    {
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        $callToolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 120) : null;
        return $agentStepConfirmation->isOpen() && $stepToolCallId !== null && $callToolCallId !== null && $stepToolCallId !== $callToolCallId;
    }

    /**
     * Whether the widget of a waiting step asked in an EARLIER owner turn was already written again in THIS owner turn
     * ({@see showOpenStepAgain()}): for a step of a list, whether any open step of its list was (they share one card).
     * Read from the call id the re-show stored on the step (its row in the loaded rows at or after the newest owner turn
     * start), else from the step's modification time against the owner message that started this call. A repeat of the
     * re-show in the same turn then stores nothing and writes no further widget.
     */
    public function isWaitingStepShownAgainInTheSameOwnerTurn(
        AgentStepConfirmation $agentStepConfirmation,
        AgentToolCallProvenance $callProvenance,
        ?AIConversationMessages $messages = null
    ): bool {
        $messages ??= $callProvenance->conversationMessages;
        $turnStartTime = $callProvenance->sourceUserMessage?->getCreatedTime();
        foreach ($this->findStepsOfBundle($agentStepConfirmation)->getElements() as $bundleStep) {
            if (!$this->isOpenStepOfAnEarlierCall($bundleStep, $callProvenance)) {
                continue;
            }
            $shownCallMessageIndex = $messages instanceof AIConversationMessages
                ? static::findMessageIndexOfToolCallId($messages, (string)$bundleStep->toolCallId)
                : null;
            if ($shownCallMessageIndex !== null) {
                if ($shownCallMessageIndex >= $messages->getNewestOwnerTurnStartIndex()) {
                    return true;
                }
                continue;
            }
            $stepModifiedTime = $bundleStep->getModifiedTime();
            if ($stepModifiedTime !== null && $turnStartTime !== null && $stepModifiedTime >= $turnStartTime) {
                return true;
            }
        }
        return false;
    }

    /**
     * Writes the widget of a step that still waits (OPEN, not expired) into the chat again, for a call of a LATER owner
     * turn with the same tool and arguments: the SAME step — same id, same hash, nothing new stored, nothing superseded
     * — so the owner can click it in the newest reply. A single step or the head of a list gets its own widget again
     * ({@see showStepInChat()}); a member of a list gets the card of its head ({@see showBundleHeadInChat()}), which lists
     * it. The step then carries this call's id and the time of the re-show ({@see markShownAgain()}): a repeat in the same
     * turn is recognised, and the typed agreement and the turn start read the newest card. False when nothing was
     * written (the head of the list no longer waits, the widget did not reach the chat).
     */
    public function showOpenStepAgain(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        if ($agentStepConfirmation->isBundleMember()) {
            $bundleHead = $this->findIgnoringRights((int)$agentStepConfirmation->bundleStepConfirmationId);
            if (!$bundleHead instanceof AgentStepConfirmation || !$bundleHead->isOpen() || $bundleHead->isExpired()) {
                return false;
            }
            $isShownInChat = $this->showBundleHeadInChat($callProvenance, $bundleHead);
        } else {
            $isShownInChat = $this->showStepInChat($callProvenance, $agentStepConfirmation, $request);
        }
        if ($isShownInChat) {
            $this->markShownAgain($agentStepConfirmation, $callProvenance);
        }
        return $isShownInChat;
    }

    /**
     * Writes the generic card of the head of a list ({@see OwnerStepConfirmationConversationWidget}, which reads and lists
     * every step of the list) as the tool's row: a member of the list shown again in a later turn.
     *
     * @return bool whether the widget reached the chat
     */
    public function showBundleHeadInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $bundleHead): bool
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversationWidgetDelivery = $aIConversationMessagesService->appendWidget(
            $callProvenance,
            OwnerStepConfirmationConversationWidget::forStep((int)$bundleHead->id, (string)$bundleHead->contentHash)
        );
        return $conversationWidgetDelivery->type === ConversationWidgetDelivery::TYPE_WRITTEN;
    }

    /**
     * Stores on a still OPEN step the call that showed it again and the time (`toolCallId`, `updated`) with one
     * conditional UPDATE, mirrors both on the entity and forgets the row's cached reads. Nothing else of the step
     * changes: its hash, lines, expiry and list stay.
     */
    protected function markShownAgain(AgentStepConfirmation $agentStepConfirmation, AgentToolCallProvenance $callProvenance): void
    {
        if ($callProvenance->toolCallId === null || !isset($agentStepConfirmation->id)) {
            return;
        }
        $shownAgainAt = new DateTime();
        $toolCallId = mb_substr($callProvenance->toolCallId, 0, 120);
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation'
            . ' SET stepConfirmation.toolCallId = :toolCallId, stepConfirmation.updated = :shownAgainAt'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :openStatus'
        );
        $updateQuery->setParameters([
            'toolCallId' => $toolCallId, 'shownAgainAt' => $shownAgainAt,
            'stepConfirmationId' => (int)$agentStepConfirmation->id, 'openStatus' => AgentStepConfirmation::STATUS_OPEN,
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return;
        }
        DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentStepConfirmation::class, (int)$agentStepConfirmation->id);
        $agentStepConfirmation->toolCallId = $toolCallId;
        if (isset($agentStepConfirmation->changeHistory)) {
            $agentStepConfirmation->changeHistory->modifiedTime = $shownAgainAt;
        }
    }

    /** The index of the row that carries the tool call `$toolCallId` in the loaded rows; null when none does */
    protected static function findMessageIndexOfToolCallId(AIConversationMessages $messages, string $toolCallId): ?int
    {
        foreach ($messages->getElements() as $message) {
            $toolCall = $message->toolCall ?? null;
            if ($toolCall instanceof ToolCall && ($toolCall->toolCallId ?? null) === $toolCallId && isset($message->indexInConversation)) {
                return (int)$message->indexInConversation;
            }
        }
        return null;
    }

    /**
     * The turn start of a conversation ({@see AIConversationTurnStartListener}): its OPEN steps past their expiry become
     * EXPIRED, and the EXPIRED steps the agent was not told about yet are told in ONE signal
     * ({@see SIGNAL_STEPS_ENDED}, source `STEP_CONFIRMATIONS_ENDED`, owes no work), so this turn's model reads that the
     * widgets can no longer be clicked and that it may call the tools again. Only steps whose tool call is in the
     * turn's loaded rows (the model still reads their old result); without loaded rows every untold step. A transient
     * conversation and a sub-agent's conversation have no steps. True when the signal was written.
     */
    public function beforeTurnStarts(AIConversation $conversation): bool
    {
        if (!isset($conversation->id) || $conversation->isDelegation()) {
            return false;
        }
        $toldSteps = $this->claimUntoldExpiredStepsOfConversation($conversation);
        if ($toldSteps->count() > 0) {
            try {
                $this->signalEndedSteps($conversation, $toldSteps);
            } catch (Throwable $signalFailure) {
                // not told after all: the next turn start tells them
                $this->unmarkToldSteps($toldSteps);
                throw $signalFailure;
            }
        }
        return $this->answerOpenStepByTypedAgreementFailingSoftly($conversation) || $toldSteps->count() > 0;
    }

    /**
     * {@see answerOpenStepByTypedAgreement()} for the turn start: a failure in our code is logged and runs nothing (the
     * step keeps waiting for its click); a lost run claim still stops the turn.
     *
     * @throws AgentRunClaimLostException
     */
    protected function answerOpenStepByTypedAgreementFailingSoftly(AIConversation $conversation): bool
    {
        try {
            return $this->answerOpenStepByTypedAgreement($conversation);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $typedAgreementFailure) {
            DDDService::instance()->getLogger()->warning('[StepConfirmation] the typed agreement could not be checked', [
                'conversationId' => $conversation->id ?? null,
                'reason' => $typedAgreementFailure::class . ': ' . mb_substr($typedAgreementFailure->getMessage(), 0, 200),
            ]);
            return false;
        }
    }

    /**
     * The owner's typed agreement (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`, default off): at the
     * start of the turn of the owner's new message, while steps of the conversation wait for their click, the PLATFORM
     * (never the chat model, which has no tool for it) decides whether that message confirms the waiting step.
     *
     * - Only the owner's own typed message that starts this turn counts ({@see findTypedAgreementOwnerRow()}); only in an
     *   attended chat the owner writes in ({@see isConversationOpenToTypedAgreement()}).
     * - Exactly ONE step waits: when it can be confirmed by a message ({@see isStepConfirmableByTypedAgreement()}: shown
     *   before the message, a list of one step, not a click-only step) the owner-consent decision judges the message
     *   ({@see OwnerConsentsService::decideTypedAgreementToStoredStep()}); above its threshold the stored step runs exactly
     *   as the click runs it ({@see executeConfirmedByTypedAgreement()}), below it nothing runs and the model is told
     *   ({@see SIGNAL_NOT_CONFIRMED_BY_MESSAGE}).
     * - Two or more steps wait: nothing runs, the model is told ({@see SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE}).
     *
     * True when a row was written into the conversation (the step's outcome or the notice).
     *
     * @throws AgentRunClaimLostException
     */
    public function answerOpenStepByTypedAgreement(AIConversation $conversation): bool
    {
        if (!OwnerConsentSettings::current()->typedAgreementAlsoConfirms || !isset($conversation->id)) {
            return false;
        }
        $ownerRow = static::findTypedAgreementOwnerRow($conversation);
        if ($ownerRow === null || !$this->isConversationOpenToTypedAgreement($conversation)) {
            return false;
        }
        $ownerMessageIndex = (int)$ownerRow->indexInConversation;
        $waitingSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findOpenStepsOfConversation((int)$conversation->id)->getElements() as $openStepConfirmation) {
            if ($openStepConfirmation->isOpen()) {
                $waitingSteps->add($openStepConfirmation);
            }
        }
        if ($waitingSteps->count() === 0) {
            return false;
        }
        if ($waitingSteps->count() > 1) {
            $this->signalStepsNotConfirmedByMessage($conversation, $waitingSteps);
            return true;
        }
        $waitingStep = $waitingSteps->first();
        $stepMessageIndex = static::findStepMessageIndex($waitingStep, $conversation->messages);
        if ($stepMessageIndex === null || $stepMessageIndex >= $ownerMessageIndex || !$this->isStepConfirmableByTypedAgreement($waitingStep)) {
            // a step this message cannot confirm (a click-only step, a list, a step the owner had not seen): unchanged
            return false;
        }
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        $ownerConsentVerdict = $ownerConsentsService->decideTypedAgreementToStoredStep($conversation, $waitingStep, $stepMessageIndex, $ownerMessageIndex);
        if (!$ownerConsentVerdict->consented) {
            $this->signalStepsNotConfirmedByMessage($conversation, $waitingSteps);
            return true;
        }
        try {
            $this->executeConfirmedByTypedAgreement($waitingStep, $ownerMessageIndex);
        } catch (ForbiddenException|ConflictException|BadRequestException|NotFoundException) {
            // answered meanwhile (a click, the expiry): that answer wrote its own outcome
            return false;
        }
        return true;
    }

    /**
     * The owner's message a typed agreement may come from: the row that starts this turn (the conversation's newest turn
     * initiator) when it is the owner's own TEXT — not a signal, a delegation's task, a row the platform wrote in the
     * owner's name, a phone transcript or a row the injection screen filtered — non-empty, at most
     * {@see MAXIMUM_TYPED_AGREEMENT_CHARACTERS} long, and not answered yet (no row of the agent after it: a resumed turn
     * never reads the same message twice). Null otherwise. Pure.
     */
    public static function findTypedAgreementOwnerRow(AIConversation $conversation): ?AIConversationMessage
    {
        $messages = $conversation->messages ?? null;
        if (!$messages instanceof AIConversationMessages || $messages->count() === 0) {
            return null;
        }
        $initiatorIndex = $messages->getNewestInitiatorMessageIndex();
        if ($initiatorIndex === null) {
            return null;
        }
        $ownerRow = null;
        foreach ($messages->getRowsSortedByIndex() as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex === null) {
                continue;
            }
            if ((int)$rowIndex === (int)$initiatorIndex) {
                $ownerRow = $row;
            } elseif ($ownerRow !== null && (int)$rowIndex > (int)$initiatorIndex && ($row->messageType ?? null) !== AIConversationMessage::MESSAGE_SIGNAL) {
                // the agent already answered this message (a resumed or repeated turn start)
                return null;
            }
        }
        if ($ownerRow === null || !$ownerRow->isOwnerText()) {
            return null;
        }
        $ownerText = trim((string)($ownerRow->message ?? ''));
        if ($ownerText === '' || mb_strlen($ownerText) > static::MAXIMUM_TYPED_AGREEMENT_CHARACTERS) {
            return null;
        }
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState !== null
            && (in_array((int)$initiatorIndex, $agentWorkingState->platformWrittenOwnerMessageIndexes, true)
                || in_array((int)$initiatorIndex, $agentWorkingState->voiceTranscriptOwnerMessageIndexes, true)
                || $agentWorkingState->isOwnerMessageSecurityFiltered((int)$initiatorIndex))
        ) {
            return null;
        }
        return $ownerRow;
    }

    /**
     * Hook: whether the owner's typed message may confirm a stored step in this conversation. Default: the root
     * conversation of a live owner's chat (a dialog, not a phone call or a run without the owner), not a purpose that
     * writes the owner's text itself, the owner not on the phone line, and not a conversation that answers in a chat
     * thread of a connection (there the approval card and its strict text answer decide, and other people write).
     */
    protected function isConversationOpenToTypedAgreement(AIConversation $conversation): bool
    {
        if ($conversation->isDelegation() || !$conversation->isUserPresentRun()
            || ($conversation->initiatorType ?? null) === AIConversation::INITIATOR_TYPE_PHONE_CALL
            || $conversation->findPurpose()?->usesSynthesizedOwnerText === true
        ) {
            return false;
        }
        $messages = $conversation->messages ?? null;
        if ($messages instanceof AIConversationMessages && $conversation->isOwnerOnThePhoneLine($messages->getElements())) {
            return false;
        }
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return !$agentConnectionChatStepCardsService->isConversationAnsweredInChatThread((int)$conversation->id);
    }

    /**
     * Hook: whether a typed message may confirm this waiting step. Never a step only the click on its card confirms (a
     * card in a chat thread or a direct message: {@see AgentStepConfirmation::$chatCard}, the request's
     * `confirmsInDirectMessage`), never a member of a list or the head of a list of several steps (one message, one step).
     */
    protected function isStepConfirmableByTypedAgreement(AgentStepConfirmation $agentStepConfirmation): bool
    {
        if (($agentStepConfirmation->chatCard ?? null) !== null || $agentStepConfirmation->isBundleMember()) {
            return false;
        }
        return !$agentStepConfirmation->isBundleHead() || $this->findStepsOfBundle($agentStepConfirmation)->count() === 1;
    }

    /** The row of the step's tool call in the loaded rows (where its card stands); null when it is not loaded */
    protected static function findStepMessageIndex(AgentStepConfirmation $agentStepConfirmation, mixed $messages): ?int
    {
        $stepToolCallId = $agentStepConfirmation->toolCallId ?? null;
        if (!$messages instanceof AIConversationMessages || $stepToolCallId === null || $stepToolCallId === '') {
            return null;
        }
        return static::findMessageIndexOfToolCallId($messages, $stepToolCallId);
    }

    /**
     * The notice that the owner's message confirmed no waiting step; written into the turn of that message, it wakes
     * nothing ({@see StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE}).
     */
    protected function signalStepsNotConfirmedByMessage(AIConversation $conversation, AgentStepConfirmations $waitingSteps): void
    {
        if ($waitingSteps->count() === 1) {
            $waitingStep = $waitingSteps->first();
            $signalText = sprintf(static::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, (int)$waitingStep->id, $waitingStep->targetLine ?? '');
        } else {
            $stepLines = [];
            foreach ($waitingSteps->getElements() as $waitingStep) {
                $stepLines[] = sprintf(static::WAITING_STEP_LINE, (int)$waitingStep->id, $waitingStep->toolName ?? '', $waitingStep->targetLine ?? '');
            }
            $signalText = sprintf(static::SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE, $waitingSteps->count(), implode(' · ', $stepLines));
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal(
                $conversation,
                $signalText,
                StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value,
                resumesConversation: false
            );
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The steps of the conversation to tell about now: every OPEN step past its expiry is expired first (one
     * compare-and-set each), then every EXPIRED step without an outcome whose tool call is in the loaded rows is marked
     * told ({@see EXPIRED_AND_TOLD_TEXT}, a compare-and-set, so two turn starts never tell one step twice), at most
     * {@see MAXIMUM_STEPS_PER_ENDED_SIGNAL}.
     */
    protected function claimUntoldExpiredStepsOfConversation(AIConversation $conversation): AgentStepConfirmations
    {
        $toolCallIdsInContext = static::findToolCallIdsOfLoadedMessages($conversation);
        $toldSteps = AgentStepConfirmations::newInstance();
        foreach ($this->findOpenOrExpiredStepsOfConversation((int)$conversation->id)->getElements() as $agentStepConfirmation) {
            if ($toldSteps->count() >= static::MAXIMUM_STEPS_PER_ENDED_SIGNAL) {
                break;
            }
            if ($agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN && $agentStepConfirmation->isExpired()) {
                $this->claimOpen($agentStepConfirmation, AgentStepConfirmation::STATUS_EXPIRED, null);
            }
            if ($agentStepConfirmation->status !== AgentStepConfirmation::STATUS_EXPIRED || trim((string)($agentStepConfirmation->resultExcerpt ?? '')) !== ''
                || ($toolCallIdsInContext !== null && !isset($toolCallIdsInContext[(string)($agentStepConfirmation->toolCallId ?? '')]))
            ) {
                continue;
            }
            if ($this->markExpiredStepTold($agentStepConfirmation)) {
                $toldSteps->add($agentStepConfirmation);
            }
        }
        return $toldSteps;
    }

    /**
     * The tool call ids of the conversation's loaded rows, as keys; null when no rows are loaded (every untold step is
     * told then).
     *
     * @return array<string, true>|null
     */
    protected static function findToolCallIdsOfLoadedMessages(AIConversation $conversation): ?array
    {
        $messages = $conversation->messages ?? null;
        if (!$messages instanceof AIConversationMessages || $messages->count() === 0) {
            return null;
        }
        $toolCallIds = [];
        foreach ($messages->getElements() as $message) {
            $toolCall = $message->toolCall ?? null;
            if ($toolCall instanceof ToolCall && ($toolCall->toolCallId ?? '') !== '') {
                $toolCallIds[(string)$toolCall->toolCallId] = true;
            }
        }
        return $toolCallIds;
    }

    /**
     * The OPEN steps and the EXPIRED steps not told yet (no outcome) of a conversation, oldest first, read without rights
     * (one indexed read). A told step is never read again, so the read does not grow with the conversation's history.
     */
    protected function findOpenOrExpiredStepsOfConversation(int $aiConversationId): AgentStepConfirmations
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentStepConfirmations::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->andWhere("$alias.status IN (:statuses)")->setParameter('statuses', [AgentStepConfirmation::STATUS_OPEN, AgentStepConfirmation::STATUS_EXPIRED])
                ->andWhere("($alias.status = :openStatus OR $alias.resultExcerpt IS NULL OR $alias.resultExcerpt = :emptyText)")
                ->setParameter('openStatus', AgentStepConfirmation::STATUS_OPEN)->setParameter('emptyText', '')
                ->orderBy("$alias.id", 'ASC');
            $agentStepConfirmations = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentStepConfirmations instanceof AgentStepConfirmations ? $agentStepConfirmations : AgentStepConfirmations::newInstance();
    }

    /** An EXPIRED step without an outcome gets {@see EXPIRED_AND_TOLD_TEXT}; false when another process told it first */
    protected function markExpiredStepTold(AgentStepConfirmation $agentStepConfirmation): bool
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentStepConfirmationModel::class . ' stepConfirmation SET stepConfirmation.resultExcerpt = :resultExcerpt'
            . ' WHERE stepConfirmation.id = :stepConfirmationId AND stepConfirmation.status = :expiredStatus'
            . ' AND (stepConfirmation.resultExcerpt IS NULL OR stepConfirmation.resultExcerpt = :emptyText)'
        );
        $updateQuery->setParameters([
            'resultExcerpt' => static::EXPIRED_AND_TOLD_TEXT, 'stepConfirmationId' => (int)$agentStepConfirmation->id,
            'expiredStatus' => AgentStepConfirmation::STATUS_EXPIRED, 'emptyText' => '',
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return false;
        }
        $agentStepConfirmation->resultExcerpt = static::EXPIRED_AND_TOLD_TEXT;
        return true;
    }

    /** The told steps become untold again (the signal could not be written) */
    protected function unmarkToldSteps(AgentStepConfirmations $toldSteps): void
    {
        foreach ($toldSteps->getElements() as $toldStep) {
            $toldStep->resultExcerpt = null;
            $toldStep->updatePartialIgnoringRights('resultExcerpt');
        }
    }

    /** The one signal that tells the agent which steps no longer wait; written into the turn, it wakes nothing */
    protected function signalEndedSteps(AIConversation $conversation, AgentStepConfirmations $endedSteps): void
    {
        $stepLines = [];
        foreach ($endedSteps->getElements() as $endedStep) {
            $stepLines[] = sprintf(static::ENDED_STEP_LINE, (int)$endedStep->id, $endedStep->toolName ?? '', $endedStep->targetLine ?? '', $endedStep->status);
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $aIConversationTurnSignalsService->injectSignal(
                $conversation,
                sprintf(static::SIGNAL_STEPS_ENDED, implode(' · ', $stepLines)),
                static::getEndedStepsSignalSource(),
                resumesConversation: false
            );
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The source of the signal of {@see beforeTurnStarts()}: owes no work, never wakes the conversation */
    public static function getEndedStepsSignalSource(): string
    {
        return StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED->value;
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
