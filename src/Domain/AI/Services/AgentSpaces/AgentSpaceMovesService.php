<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLine;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpaceMoveLineSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionException;
use Throwable;

/**
 * Switches a conversation between the spaces of its owner: its anchored spaces ({@see AgentSpaceAnchorsService}) and,
 * with a kind beside the application's own spaces, the application's spaces.
 *
 * - ONLY THE OWNER'S OWN ROOT CONVERSATION moves: its account is the moving account, it is no delegation child, no
 *   external agent started it. Another account's conversation is never read here (the caller reads it under the
 *   caller's read rights; a member of a shared space reads a colleague's conversation, but never moves it).
 * - ONLY BETWEEN SPACES THE OWNER MAY USE (each checked fresh): a shared space of one of its audience keys, its own
 *   personal space, and an application space (a space without an anchor) the application's space-access hook
 *   ({@see AgentSpacesService::requireAgentSpaceUsableByAccount()}) lets it use. A record space (reserved) never moves.
 * - THE DIRECTIONS, nothing moves silently:
 *   - shared → personal: allowed (the conversation becomes private);
 *   - personal → shared, shared → another shared space, application space → shared (`shared.besideApplicationSpaces`):
 *     the members of the target's audience read the whole conversation from then on — only with the owner's
 *     confirmation (`confirmSharing`), and {@see self::isMoveIntoSharedSpaceAllowed()} (HOST HOOK, default yes) may
 *     refuse it;
 *   - application space → personal (`personal.besideApplicationSpaces`): allowed while the owner may still use the
 *     application space;
 *   - personal or shared → application space ({@see self::moveConversationToApplicationAgentSpace()}; the source kind
 *     beside the application's spaces): only with `confirmSharing` (the application decides who reads its space), and
 *     {@see self::isMoveIntoApplicationAgentSpaceAllowed()} (HOST HOOK, default yes) may refuse it.
 *   A move from an application space makes that space the working context of the moved conversation
 *   ({@see AgentWorkingContextsService}); a move into an application space clears the working context. Memories never
 *   move: the memories of the source space stay there, the owner's own memories hold everywhere they held.
 * - BEFORE A MOVE the client may show what stays behind: {@see AgentSpaceMovePreviewsService}.
 * - NO MOVE WHILE WORK RUNS: a running or queued turn, sub-agents still working, a background job whose end wakes the
 *   conversation, a step waiting for the owner's click: 409 with the reason. The move takes the conversation's run
 *   claim first, so no turn starts while it writes; children, jobs and steps are read again under the claim.
 * - THE WRITE: `agentSpaceId` is write-once for every entity write ({@see AIConversation::$agentSpaceId}), so the move
 *   writes that column alone, with one guarded statement (`… WHERE id = ? AND agentSpaceId = <old space>`); the entity
 *   registry forgets the row; the claim is released. Then the conversation gets a TIMELINE LINE the person reads
 *   (who reads the conversation sees that it was moved, from which space into which; {@see self::appendMovedTimelineLine()}:
 *   a row the model never reads, kept on reload; its text carries kind, id and key of both spaces as a data block,
 *   {@see AgentSpaceMoveLine}, so a client names them in its reader's language) and — with `$driveTurn` — one SIGNAL and one turn: the model
 *   learns which space it works in now ({@see self::buildMovedSignalText()}). A step admitted before the move and run
 *   after it is refused (its space differs from the stored one: {@see AgentSpaceAnchorsService::findReasonAgainstToolCall()}).
 *
 * Override points: {@see self::isMoveIntoSharedSpaceAllowed()}, {@see self::isMoveIntoApplicationAgentSpaceAllowed()},
 * {@see self::buildMovedSignalText()}, {@see self::buildMovedTimelineLineText()}, {@see self::buildMovedTimelineLine()},
 * {@see self::findReasonAgainstMove()},
 * {@see self::findReasonAgainstMoveToApplicationAgentSpace()}.
 */
class AgentSpaceMovesService extends Service
{
    public const string NOT_OWN_ROOT_CONVERSATION_MESSAGE = 'Only a root conversation of your own moves between your spaces; start a new conversation instead.';

    public const string NOT_IN_OWN_ANCHORED_SPACE_MESSAGE = 'Only a conversation of your personal space or of the shared space of your audience moves.';

    public const string ALREADY_IN_TARGET_SPACE_MESSAGE = 'The conversation already works in this space.';

    public const string SHARING_NOT_CONFIRMED_MESSAGE = 'Moving a conversation of your personal space into the shared space lets every member of its audience read the whole conversation; confirm the sharing to move it.';

    public const string SHARING_NOT_ALLOWED_MESSAGE = 'A conversation of your personal space does not move into the shared space here; start a new shared conversation instead.';

    public const string TARGET_KIND_NOT_MOVABLE_MESSAGE = 'A conversation moves only between your personal space and the shared space.';

    public const string SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE = 'Moving this conversation into that shared space lets every member of its audience read the whole conversation; confirm the sharing to move it.';

    public const string SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE = 'Moving this conversation into that space lets everyone who works in it read the whole conversation; confirm the sharing to move it.';

    public const string APPLICATION_SPACE_NOT_USABLE_MESSAGE = 'The target space is not one you may use.';

    public const string MOVE_INTO_APPLICATION_SPACE_NOT_ALLOWED_MESSAGE = 'This conversation does not move into that space here; start a new conversation there instead.';

    public const string WORK_STILL_RUNNING_MESSAGE = 'The conversation is still working (a turn, a sub-agent, a background job or a step waiting for your click); move it once that is done.';

    /** @var string The signal the model reads after a move (English: the model's wire); %1$s = the old space, %2$s = the new one */
    public const string MOVED_SIGNAL_TEXT = '[SIGNAL: space changed] The owner moved this conversation from the %1$s into the %2$s. From now on it works there: what the %2$s allows applies, what only the %1$s allowed no longer does. If a step was refused earlier because of the space, do that step again now with the same arguments the owner agreed to — do not repeat the refusal and do not ask again. Otherwise confirm the switch in one short sentence.';

    /** @var string The platform reason of the timeline line a move writes; its row label is `platform:AGENT_SPACE_MOVED` */
    public const string MOVED_TIMELINE_LINE_REASON = 'AGENT_SPACE_MOVED';

    /**
     * @var string The timeline line a move writes (English, for every reader of the stored row: the audit, the trace);
     * %1$s = the old space's name, %2$s = the new one's, each a JSON string, so a client reads the two names back
     * unambiguously and renders the line in the person's language
     */
    public const string MOVED_TIMELINE_LINE_TEXT = 'Conversation moved from %1$s to %2$s.';

    /**
     * Why `$aIConversation` may not move into `$targetAgentSpaceKey` for `$account`; null = it may (the work check is
     * repeated under the run claim by {@see self::moveConversationToAgentSpace()}).
     *
     * @throws ForbiddenException `feature_not_available`
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findReasonAgainstMove(AIConversation $aIConversation, Account $account, AgentSpaceKey $targetAgentSpaceKey, bool $confirmSharing = false): ?string
    {
        $agentSpaceAnchorsService = $this->getAgentSpaceAnchorsService();
        if ($targetAgentSpaceKey->kind === AgentSpaceAnchor::KIND_RECORD) {
            throw new ForbiddenException(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE);
        }
        $agentSpaceAnchorsService->requireKindUsable($targetAgentSpaceKey->kind);
        if (!$this->isOwnRootConversation($aIConversation, $account)) {
            return static::NOT_OWN_ROOT_CONVERSATION_MESSAGE;
        }
        $agentSpaceAnchorsConfiguration = $agentSpaceAnchorsService->getConfiguration();
        $currentAgentSpaceId = $aIConversation->agentSpaceId ?? null;
        $currentAnchor = $currentAgentSpaceId !== null ? $agentSpaceAnchorsService->findAnchorOfAgentSpaceId((int)$currentAgentSpaceId) : null;
        if ($currentAnchor === null && $currentAgentSpaceId !== null
            && $agentSpaceAnchorsConfiguration->isKindBesideApplicationSpaces($targetAgentSpaceKey->kind)
        ) {
            // beside the application's own spaces: a conversation of such a space moves into the owner's personal space
            // or (confirmed) into one of its shared spaces, while the owner may still use the space it comes from
            if (!$this->isApplicationAgentSpaceUsableByAccount((int)$currentAgentSpaceId, $account)) {
                return static::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE;
            }
            if ($targetAgentSpaceKey->kind === AgentSpaceAnchor::KIND_PERSONAL) {
                return $agentSpaceAnchorsService->isAllowedToUsePersonalSpaceOrDenied($account) ? null : AgentSpaceAnchorsService::NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE;
            }
            return $this->findReasonAgainstMoveIntoSharedSpace($aIConversation, $account, $targetAgentSpaceKey, $confirmSharing, static::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE);
        }
        if ($currentAnchor === null || !($currentAnchor->isShared() || $currentAnchor->isPersonal()) || !$agentSpaceAnchorsService->isAnchorUsableByAccount($currentAnchor, $account)) {
            return static::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE;
        }
        if ($currentAnchor->findAgentSpaceKey()?->toString() === $targetAgentSpaceKey->toString()) {
            return static::ALREADY_IN_TARGET_SPACE_MESSAGE;
        }
        if ($targetAgentSpaceKey->kind === AgentSpaceAnchor::KIND_PERSONAL) {
            if (!$currentAnchor->isShared()) {
                return static::TARGET_KIND_NOT_MOVABLE_MESSAGE;
            }
            return $agentSpaceAnchorsService->isAllowedToUsePersonalSpaceOrDenied($account) ? null : AgentSpaceAnchorsService::NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE;
        }
        // into a shared space: from the personal space or from another shared space, confirmed, allowed, and the target
        // one of the owner's audience keys
        return $this->findReasonAgainstMoveIntoSharedSpace(
            $aIConversation,
            $account,
            $targetAgentSpaceKey,
            $confirmSharing,
            $currentAnchor->isPersonal() ? static::SHARING_NOT_CONFIRMED_MESSAGE : static::SHARING_INTO_SHARED_SPACE_NOT_CONFIRMED_MESSAGE
        );
    }

    /**
     * Why `$aIConversation` may not move into the APPLICATION space `$targetAgentSpaceId` (a space without an anchor)
     * for `$account`; null = it may. Only the owner's own root conversation of its personal space or of one of its
     * shared spaces, while that kind runs beside the application's spaces; the target must exist, carry no anchor and
     * pass the application's space-access hook for the owner; the owner confirms the sharing (`$confirmSharing`); and
     * {@see self::isMoveIntoApplicationAgentSpaceAllowed()} may refuse it.
     *
     * @throws ForbiddenException `feature_not_available` (no kind beside the application's spaces, or the anchors unusable)
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findReasonAgainstMoveToApplicationAgentSpace(AIConversation $aIConversation, Account $account, int $targetAgentSpaceId, bool $confirmSharing = false): ?string
    {
        $agentSpaceAnchorsService = $this->getAgentSpaceAnchorsService();
        $agentSpaceAnchorsConfiguration = $agentSpaceAnchorsService->getConfiguration();
        if (!$agentSpaceAnchorsConfiguration->isAnyKindBesideApplicationSpaces() || !$agentSpaceAnchorsService->areAnchorsUsable()) {
            throw new ForbiddenException(AgentSpaceAnchorsService::FEATURE_NOT_AVAILABLE_MESSAGE);
        }
        if (!$this->isOwnRootConversation($aIConversation, $account)) {
            return static::NOT_OWN_ROOT_CONVERSATION_MESSAGE;
        }
        $currentAgentSpaceId = $aIConversation->agentSpaceId ?? null;
        $currentAnchor = $currentAgentSpaceId !== null ? $agentSpaceAnchorsService->findAnchorOfAgentSpaceId((int)$currentAgentSpaceId) : null;
        $currentKind = $currentAnchor?->findKind();
        if ($currentAnchor === null || $currentKind === null || !$agentSpaceAnchorsConfiguration->isKindBesideApplicationSpaces($currentKind)
            || !$agentSpaceAnchorsService->isAnchorUsableByAccount($currentAnchor, $account)) {
            return static::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE;
        }
        if ($targetAgentSpaceId === (int)$currentAgentSpaceId) {
            return static::ALREADY_IN_TARGET_SPACE_MESSAGE;
        }
        if ($targetAgentSpaceId < 1 || $agentSpaceAnchorsService->findAnchorOfAgentSpaceId($targetAgentSpaceId) !== null
            || !$this->isApplicationAgentSpaceUsableByAccount($targetAgentSpaceId, $account)) {
            return static::APPLICATION_SPACE_NOT_USABLE_MESSAGE;
        }
        $targetAgentSpace = $this->findAgentSpacePastRights($targetAgentSpaceId);
        if ($targetAgentSpace === null || !$this->isMoveIntoApplicationAgentSpaceAllowedOrDenied($aIConversation, $account, $targetAgentSpace)) {
            return static::MOVE_INTO_APPLICATION_SPACE_NOT_ALLOWED_MESSAGE;
        }
        return $confirmSharing ? null : static::SHARING_INTO_APPLICATION_SPACE_NOT_CONFIRMED_MESSAGE;
    }

    /**
     * The checks of a move into the shared space `$targetAgentSpaceKey`: one of the account's audience keys, allowed by
     * {@see self::isMoveIntoSharedSpaceAllowed()}, confirmed (else `$notConfirmedMessage`).
     */
    protected function findReasonAgainstMoveIntoSharedSpace(
        AIConversation $aIConversation,
        Account $account,
        AgentSpaceKey $targetAgentSpaceKey,
        bool $confirmSharing,
        string $notConfirmedMessage
    ): ?string {
        if ($targetAgentSpaceKey->kind !== AgentSpaceAnchor::KIND_SHARED) {
            return static::TARGET_KIND_NOT_MOVABLE_MESSAGE;
        }
        if (!$this->getAgentSpaceAnchorsService()->isMemberOfSharedAudienceOrDenied($account, (string)$targetAgentSpaceKey->sharedAudienceKey)) {
            return AgentSpaceAnchorsService::NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE;
        }
        if (!$this->isMoveIntoSharedSpaceAllowed($aIConversation, $account)) {
            return static::SHARING_NOT_ALLOWED_MESSAGE;
        }
        return $confirmSharing ? null : $notConfirmedMessage;
    }

    /** Whether `$aIConversation` is a root conversation of `$account` itself that no external agent started */
    protected function isOwnRootConversation(AIConversation $aIConversation, Account $account): bool
    {
        return isset($account->id) && isset($aIConversation->id)
            && (int)($aIConversation->accountId ?? 0) === (int)$account->id
            && (($aIConversation->rootConversationId ?? null) === null || (int)$aIConversation->rootConversationId === (int)$aIConversation->id)
            && ($aIConversation->initiatorType ?? null) !== AIConversation::INITIATOR_TYPE_EXTERNAL_AGENT;
    }

    /**
     * Whether work of `$aIConversation` still runs (see the class comment); read without rights.
     *
     * @throws Throwable
     */
    public function isWorkStillRunning(AIConversation $aIConversation): bool
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        $runState = $aIConversationRunClaimsService->findRunStateById((int)$aIConversation->id);
        if ($runState !== null && !in_array($runState, [AIConversationRunState::IDLE, ...AIConversationRunState::TERMINAL], true)) {
            return true;
        }
        if ($this->isTurnOwed((int)$aIConversation->id)) {
            return true;
        }
        if ($aIConversationRunClaimsService->hasUnfinishedSubAgentRunOfParent($aIConversation)) {
            return true;
        }
        /** @var AgentWakingWorkService $agentWakingWorkService */
        $agentWakingWorkService = DDDService::instance()->getService(AgentWakingWorkService::class);
        if ($agentWakingWorkService->hasUnfinishedWorkThatWakes($aIConversation)) {
            return true;
        }
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService->hasOpenStepsOfConversation((int)$aIConversation->id);
    }

    /**
     * Moves `$aIConversation` into the space `$targetAgentSpaceKey` of `$account` and drives one turn with the move's
     * signal (`$driveTurn` false: the column is written and nothing else happens).
     *
     * @return AIConversation the moved conversation, with its new space
     * @throws BadRequestException when the conversation may not move (the reason)
     * @throws ConflictException while its work still runs
     * @throws ForbiddenException `feature_not_available`
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws Throwable
     */
    public function moveConversationToAgentSpace(
        AIConversation $aIConversation,
        Account $account,
        AgentSpaceKey $targetAgentSpaceKey,
        bool $confirmSharing = false,
        bool $driveTurn = true
    ): AIConversation {
        $reasonAgainstMove = $this->findReasonAgainstMove($aIConversation, $account, $targetAgentSpaceKey, $confirmSharing);
        if ($reasonAgainstMove !== null) {
            throw new BadRequestException($reasonAgainstMove);
        }
        if ($this->isWorkStillRunning($aIConversation)) {
            throw new ConflictException(static::WORK_STILL_RUNNING_MESSAGE);
        }
        $targetAgentSpace = $this->getAgentSpaceAnchorsService()->findOrCreateAgentSpaceOfKey($account, $targetAgentSpaceKey);
        $fromAgentSpaceId = (int)$aIConversation->agentSpaceId;
        $movedConversation = $this->moveConversationIntoAgentSpace($aIConversation, $targetAgentSpace, false);
        $this->keepApplicationAgentSpaceAsWorkingContext($movedConversation, $account, $fromAgentSpaceId);
        if ($driveTurn) {
            $this->driveTurnWithMovedSignal($movedConversation, $fromAgentSpaceId);
        }
        return $movedConversation;
    }

    /**
     * Moves `$aIConversation` into the APPLICATION space `$targetAgentSpaceId` (see
     * {@see self::findReasonAgainstMoveToApplicationAgentSpace()}), clears its working context and drives one turn with
     * the move's signal (`$driveTurn` false: the columns are written and nothing else happens).
     *
     * @return AIConversation the moved conversation, with its new space
     * @throws BadRequestException when the conversation may not move (the reason)
     * @throws ConflictException while its work still runs
     * @throws ForbiddenException `feature_not_available`
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     * @throws Throwable
     */
    public function moveConversationToApplicationAgentSpace(
        AIConversation $aIConversation,
        Account $account,
        int $targetAgentSpaceId,
        bool $confirmSharing = false,
        bool $driveTurn = true
    ): AIConversation {
        $reasonAgainstMove = $this->findReasonAgainstMoveToApplicationAgentSpace($aIConversation, $account, $targetAgentSpaceId, $confirmSharing);
        if ($reasonAgainstMove !== null) {
            throw new BadRequestException($reasonAgainstMove);
        }
        if ($this->isWorkStillRunning($aIConversation)) {
            throw new ConflictException(static::WORK_STILL_RUNNING_MESSAGE);
        }
        $targetAgentSpace = $this->findAgentSpacePastRights($targetAgentSpaceId)
            ?? throw new BadRequestException(static::APPLICATION_SPACE_NOT_USABLE_MESSAGE);
        return $this->moveConversationIntoAgentSpace($aIConversation, $targetAgentSpace, $driveTurn, true);
    }

    /**
     * The move itself, after its checks: the run claim, the work check under it, the guarded write of the space column
     * (and, into an application space, the clearing of the working context), the claim released, then one turn with the
     * move's signal (`$driveTurn`).
     *
     * @throws ConflictException
     * @throws Throwable
     */
    protected function moveConversationIntoAgentSpace(AIConversation $aIConversation, AgentSpace $targetAgentSpace, bool $driveTurn, bool $clearsWorkingContext = false): AIConversation
    {
        $targetAgentSpaceId = (int)AgentSpace::getIdOfStoredAgentSpace($targetAgentSpace);
        $fromAgentSpaceId = (int)$aIConversation->agentSpaceId;
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        $moveRunToken = $aIConversationRunClaimsService->mintRunToken();
        if (!$aIConversationRunClaimsService->claimRun($aIConversation, $moveRunToken)) {
            throw new ConflictException(static::WORK_STILL_RUNNING_MESSAGE);
        }
        try {
            // under the claim no turn starts: what a turn spawned before it is read again
            if ($this->isWorkStillRunningUnderOwnClaim($aIConversation)) {
                throw new ConflictException(static::WORK_STILL_RUNNING_MESSAGE);
            }
            if (!$this->writeAgentSpaceIdOfConversation((int)$aIConversation->id, $fromAgentSpaceId, $targetAgentSpaceId)) {
                throw new ConflictException(static::WORK_STILL_RUNNING_MESSAGE);
            }
        } finally {
            $aIConversationRunClaimsService->releaseRun($aIConversation, $moveRunToken, AIConversationRunState::IDLE);
        }
        $aIConversation->agentSpaceId = $targetAgentSpaceId;
        $aIConversation->agentSpace = $targetAgentSpace;
        if ($clearsWorkingContext) {
            $this->clearWorkingContextOfMovedConversation($aIConversation);
        }
        $this->appendMovedTimelineLine($aIConversation, $fromAgentSpaceId);
        if ($driveTurn) {
            $this->driveTurnWithMovedSignal($aIConversation, $fromAgentSpaceId);
        }
        return $aIConversation;
    }

    /**
     * One turn of the moved conversation with the move's signal ({@see self::buildMovedSignalText()})
     *
     * @throws Throwable
     */
    protected function driveTurnWithMovedSignal(AIConversation $aIConversation, int $fromAgentSpaceId): void
    {
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        $aIConversationTurnSignalsService->injectSignal(
            $aIConversation,
            $this->buildMovedSignalText($fromAgentSpaceId, (int)$aIConversation->agentSpaceId),
            AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK
        );
    }

    /**
     * The timeline line of a move ({@see self::buildMovedTimelineLineText()}), before the move's signal: a TOOL_MESSAGE
     * row labelled `platform:AGENT_SPACE_MOVED` ({@see AIConversationMessagesService::appendPlatformTimelineLineAsInboundWriter()})
     * — the person reads it in the chat and after a reload, the model never reads it (its signal tells it). The text
     * carries the spaces as a data block after the readable line ({@see self::buildMovedTimelineLineTextWithSpaces()}).
     * A failure is logged and never undoes or stops the move.
     */
    protected function appendMovedTimelineLine(AIConversation $aIConversation, int $fromAgentSpaceId): void
    {
        try {
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            $aIConversationMessagesService->appendPlatformTimelineLineAsInboundWriter(
                $aIConversation,
                $this->buildMovedTimelineLineTextWithSpaces($fromAgentSpaceId, (int)$aIConversation->agentSpaceId),
                static::MOVED_TIMELINE_LINE_REASON
            );
        } catch (Throwable $throwable) {
            try {
                /** @var IssuesLogService $issuesLogService */
                $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
                $issuesLogService->logThrowable($throwable, LogLevel::WARNING, ['conversationId' => $aIConversation->id ?? null]);
            } catch (Throwable) {
                // the warning never stops the move
            }
        }
    }

    /**
     * After a move into an application space: the conversation carries no working context there (the column is cleared
     * while it exists; a failure leaves the stored id, which reads as unavailable).
     */
    protected function clearWorkingContextOfMovedConversation(AIConversation $aIConversation): void
    {
        /** @var AgentWorkingContextSchemaService $agentWorkingContextSchemaService */
        $agentWorkingContextSchemaService = DDDService::instance()->getService(AgentWorkingContextSchemaService::class);
        if (!$agentWorkingContextSchemaService->isWorkingContextColumnAvailable()) {
            return;
        }
        try {
            $sqlDialect = EntityManagerFactory::getDialect();
            $conversationModelClass = AgentWorkingContextSchemaService::findConversationModelClass();
            EntityManagerFactory::getInstance()->getConnection()->executeStatement(
                'UPDATE ' . $sqlDialect->quote($conversationModelClass::getTableName())
                . ' SET ' . $sqlDialect->quote('workingContextAgentSpaceId') . ' = NULL WHERE ' . $sqlDialect->quote('id') . ' = ? AND '
                . $sqlDialect->quote('agentSpaceId') . ' = ?',
                [(int)$aIConversation->id, (int)$aIConversation->agentSpaceId]
            );
            DoctrineEntityRegistry::getInstance()->forgetEntity(AIConversation::getRepoClassInstance()::class, (int)$aIConversation->id);
            $aIConversation->workingContextAgentSpaceId = null;
        } catch (Throwable) {
            // the stored context stays and reads as unavailable outside a personal or shared space
        }
    }

    /**
     * Whether `$account` may still use the application's space `$agentSpaceId` (a space without an anchor), by the
     * application's own space-access hook ({@see AgentSpacesService::requireAgentSpaceUsableByAccount()}); read past the
     * rights, every exception is a "no".
     */
    protected function isApplicationAgentSpaceUsableByAccount(int $agentSpaceId, Account $account): bool
    {
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        $agentSpace = $this->findAgentSpacePastRights($agentSpaceId);
        if (!$agentSpace instanceof AgentSpace) {
            return false;
        }
        try {
            $agentSpacesService->requireAgentSpaceUsableByAccount($agentSpace, $account);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** The space `$agentSpaceId`, read past the rights; null when it is gone or the read fails */
    protected function findAgentSpacePastRights(int $agentSpaceId): ?AgentSpace
    {
        if ($agentSpaceId < 1) {
            return null;
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $agentSpacesService->find($agentSpaceId, false);
        } catch (Throwable) {
            $agentSpace = null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentSpace instanceof AgentSpace ? $agentSpace : null;
    }

    /**
     * After a move from an application space (no anchor) into the personal space or a shared space: that space becomes
     * the moved conversation's working context ({@see AgentWorkingContextsService}), checked like a start's. Nothing when the
     * feature or its column is missing or the check says no: the move itself stands.
     */
    protected function keepApplicationAgentSpaceAsWorkingContext(AIConversation $aIConversation, Account $account, int $fromAgentSpaceId): void
    {
        if ($fromAgentSpaceId < 1 || $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($fromAgentSpaceId) !== null) {
            return;
        }
        /** @var AgentWorkingContextsService $agentWorkingContextsService */
        $agentWorkingContextsService = DDDService::instance()->getService(AgentWorkingContextsService::class);
        if (!$agentWorkingContextsService->isWorkingContextFeatureUsable()) {
            return;
        }
        try {
            $agentWorkingContextsService->requireWorkingContextAgentSpaceForConversationSpace($aIConversation->agentSpace ?? null, $account, $fromAgentSpaceId);
            $agentWorkingContextsService->writeWorkingContextOfConversation($aIConversation, $fromAgentSpaceId);
        } catch (Throwable) {
            // no working context: the conversation works in the personal space alone
        }
    }

    /**
     * HOST HOOK: whether a conversation may move into a shared space once the owner confirmed the sharing (from the
     * personal space, another shared space or an application space). Default: yes. An application that never
     * publishes a private conversation answers false.
     */
    protected function isMoveIntoSharedSpaceAllowed(AIConversation $aIConversation, Account $account): bool
    {
        return true;
    }

    /**
     * HOST HOOK: whether a conversation of the owner's personal or shared space may move into the application space
     * `$targetAgentSpace` once the owner confirmed the sharing. Default: yes. An exception denies (logged by nobody: a
     * refusal names its reason).
     */
    protected function isMoveIntoApplicationAgentSpaceAllowed(AIConversation $aIConversation, Account $account, AgentSpace $targetAgentSpace): bool
    {
        return true;
    }

    /** {@see self::isMoveIntoApplicationAgentSpaceAllowed()}; an exception denies */
    protected function isMoveIntoApplicationAgentSpaceAllowedOrDenied(AIConversation $aIConversation, Account $account, AgentSpace $targetAgentSpace): bool
    {
        try {
            return $this->isMoveIntoApplicationAgentSpaceAllowed($aIConversation, $account, $targetAgentSpace);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * OVERRIDE POINT: the signal the model reads after a move, with the configured names of the two spaces.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function buildMovedSignalText(int $fromAgentSpaceId, int $toAgentSpaceId): string
    {
        return sprintf(
            static::MOVED_SIGNAL_TEXT,
            $this->findNameOfAgentSpaceForMove($fromAgentSpaceId, 'previous space'),
            $this->findNameOfAgentSpaceForMove($toAgentSpaceId, 'new space')
        );
    }

    /**
     * OVERRIDE POINT: the timeline line a move writes ({@see self::MOVED_TIMELINE_LINE_TEXT}) with the names of the two
     * spaces as the signal names them, each as a JSON string with `<`, `>` and `&` escaped (`\u003C` …), so no name
     * writes a comment or a data block ({@see AgentSpaceMoveLine::DATA_BLOCK_PATTERN}) into the line; a JSON reader
     * decodes the name unchanged.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function buildMovedTimelineLineText(int $fromAgentSpaceId, int $toAgentSpaceId): string
    {
        $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        return sprintf(
            static::MOVED_TIMELINE_LINE_TEXT,
            json_encode($this->findNameOfAgentSpaceForMove($fromAgentSpaceId, 'previous space'), $jsonFlags),
            json_encode($this->findNameOfAgentSpaceForMove($toAgentSpaceId, 'new space'), $jsonFlags)
        );
    }

    /**
     * The stored text of a move's timeline line: the readable line ({@see self::buildMovedTimelineLineText()}), then on
     * a line of its own the data block of both spaces ({@see self::buildMovedTimelineLine()},
     * {@see AgentSpaceMoveLine::buildDataBlock()}), from which a client names the spaces in its reader's language. A
     * failure to build the block leaves the readable line alone.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function buildMovedTimelineLineTextWithSpaces(int $fromAgentSpaceId, int $toAgentSpaceId): string
    {
        $timelineLineText = $this->buildMovedTimelineLineText($fromAgentSpaceId, $toAgentSpaceId);
        try {
            return $this->buildMovedTimelineLine($fromAgentSpaceId, $toAgentSpaceId)->appendDataBlockToTimelineLineText($timelineLineText);
        } catch (Throwable $throwable) {
            try {
                /** @var IssuesLogService $issuesLogService */
                $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
                $issuesLogService->logThrowable($throwable, LogLevel::WARNING, ['fromAgentSpaceId' => $fromAgentSpaceId, 'toAgentSpaceId' => $toAgentSpaceId]);
            } catch (Throwable) {
                // the warning never stops the line
            }
            return $timelineLineText;
        }
    }

    /**
     * OVERRIDE POINT: the spaces a move's timeline line names in its data block — kind, id, key
     * ({@see AgentSpace::getWidgetSelfHydrationKey()}) and the name as the readable line gives it.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function buildMovedTimelineLine(int $fromAgentSpaceId, int $toAgentSpaceId): AgentSpaceMoveLine
    {
        return AgentSpaceMoveLine::ofSpaces(
            $this->buildMovedTimelineLineSpace($fromAgentSpaceId, 'previous space'),
            $this->buildMovedTimelineLineSpace($toAgentSpaceId, 'new space')
        );
    }

    /**
     * One side of a move's timeline line: the anchor's kind ({@see AgentSpaceMoveLineSpace::KIND_APPLICATION} without
     * an anchor), the id, the key and the name ({@see self::findNameOfAgentSpaceForMove()}); kind, id and key null for
     * a conversation that had no space.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function buildMovedTimelineLineSpace(int $agentSpaceId, string $fallbackName): AgentSpaceMoveLineSpace
    {
        $agentSpaceMoveLineSpace = new AgentSpaceMoveLineSpace();
        $agentSpaceMoveLineSpace->name = $this->findNameOfAgentSpaceForMove($agentSpaceId, $fallbackName);
        if ($agentSpaceId < 1) {
            return $agentSpaceMoveLineSpace;
        }
        $agentSpaceMoveLineSpace->agentSpaceId = $agentSpaceId;
        $agentSpaceMoveLineSpace->kind = $this->getAgentSpaceAnchorsService()->findAnchorOfAgentSpaceId($agentSpaceId)?->kind
            ?? AgentSpaceMoveLineSpace::KIND_APPLICATION;
        $agentSpaceMoveLineSpace->agentSpaceKey = $this->findAgentSpacePastRights($agentSpaceId)?->getWidgetSelfHydrationKey();
        return $agentSpaceMoveLineSpace;
    }

    /**
     * The name of `$agentSpaceId` in a move's signal and timeline line: the configured name of an anchored space, the
     * application's word for a space without an anchor, else `$fallbackName`.
     *
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findNameOfAgentSpaceForMove(int $agentSpaceId, string $fallbackName): string
    {
        $agentSpaceAnchorsService = $this->getAgentSpaceAnchorsService();
        return $agentSpaceAnchorsService->findAnchoredAgentSpaceName($agentSpaceId)
            ?? ($agentSpaceAnchorsService->findAnchorOfAgentSpaceId($agentSpaceId) === null ? AgentApplicationWording::current()->agentSpaceName : $fallbackName);
    }

    /**
     * {@see self::isWorkStillRunning()} while this process holds the run claim (the run state is its own RUNNING).
     *
     * @throws Throwable
     */
    protected function isWorkStillRunningUnderOwnClaim(AIConversation $aIConversation): bool
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        if ($aIConversationRunClaimsService->hasUnfinishedSubAgentRunOfParent($aIConversation)) {
            return true;
        }
        /** @var AgentWakingWorkService $agentWakingWorkService */
        $agentWakingWorkService = DDDService::instance()->getService(AgentWakingWorkService::class);
        if ($agentWakingWorkService->hasUnfinishedWorkThatWakes($aIConversation)) {
            return true;
        }
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService->hasOpenStepsOfConversation((int)$aIConversation->id);
    }

    /** Whether an inbound of the conversation still waits for a worker to drive it (its claim would clear the marker) */
    protected function isTurnOwed(int $aIConversationId): bool
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        /** @var DBAIConversationModel $conversationModelClass */
        $conversationModelClass = AIConversation::getRepoClassInstance()::BASE_ORM_MODEL;
        $agentTurnOwedAt = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT ' . $sqlDialect->quote('agentTurnOwedAt') . ' FROM ' . $sqlDialect->quote($conversationModelClass::getTableName())
            . ' WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$aIConversationId]
        );
        return $agentTurnOwedAt !== false && $agentTurnOwedAt !== null;
    }

    /**
     * The one write of a conversation's space after its start: that column alone, guarded on the space it had (MariaDB
     * and PostgreSQL); the entity registry forgets the row. False = the row no longer had `$fromAgentSpaceId`.
     */
    protected function writeAgentSpaceIdOfConversation(int $aIConversationId, int $fromAgentSpaceId, int $toAgentSpaceId): bool
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $conversationRepository = AIConversation::getRepoClassInstance();
        /** @var DBAIConversationModel $conversationModelClass the application's model of the table, when it derived one */
        $conversationModelClass = $conversationRepository::BASE_ORM_MODEL;
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote($conversationModelClass::getTableName())
            . ' SET ' . $sqlDialect->quote('agentSpaceId') . ' = ? WHERE ' . $sqlDialect->quote('id') . ' = ? AND ' . $sqlDialect->quote('agentSpaceId') . ' = ?',
            [$toAgentSpaceId, $aIConversationId, $fromAgentSpaceId]
        );
        DoctrineEntityRegistry::getInstance()->forgetEntity($conversationRepository::class, $aIConversationId);
        return $affectedRows === 1;
    }

    protected function getAgentSpaceAnchorsService(): AgentSpaceAnchorsService
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService;
    }
}
