<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\AgentSpaces;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceKey;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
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
use DDD\Infrastructure\Services\Service;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * Switches a conversation between the anchored spaces of its owner ({@see AgentSpaceAnchorsService}).
 *
 * - ONLY THE OWNER'S OWN ROOT CONVERSATION moves: its account is the moving account, it is no delegation child, no
 *   external agent started it. Another account's conversation is never read here (the caller reads it under the
 *   caller's read rights; a member of a shared space reads a colleague's conversation, but never moves it).
 * - ONLY BETWEEN SPACES THE OWNER MAY USE: from the shared space of an audience it belongs to or its own personal space,
 *   into the other one. A record space (reserved) never moves, nor does any space without an anchor — except, with the
 *   personal space beside the application's own spaces (`personal.besideApplicationSpaces`), a conversation of an
 *   application space the owner may still use moves into the personal space, and that space becomes its working
 *   context ({@see AgentWorkingContextsService}). Nothing moves from the personal space into an application space.
 * - THE DIRECTION: shared → personal is allowed (the conversation becomes private). personal → shared publishes the
 *   whole conversation to the audience (they read it from then on) and needs the owner's explicit confirmation
 *   (`confirmSharing`) — and {@see self::isMoveIntoSharedSpaceAllowed()} (HOST HOOK, default yes) may refuse it.
 * - NO MOVE WHILE WORK RUNS: a running or queued turn, sub-agents still working, a background job whose end wakes the
 *   conversation, a step waiting for the owner's click: 409 with the reason. The move takes the conversation's run
 *   claim first, so no turn starts while it writes; children, jobs and steps are read again under the claim.
 * - THE WRITE: `agentSpaceId` is write-once for every entity write ({@see AIConversation::$agentSpaceId}), so the move
 *   writes that column alone, with one guarded statement (`… WHERE id = ? AND agentSpaceId = <old space>`); the entity
 *   registry forgets the row; the claim is released. Then the conversation gets one SIGNAL and one turn: the model
 *   learns which space it works in now ({@see self::buildMovedSignalText()}). A step admitted before the move and run
 *   after it is refused (its space differs from the stored one: {@see AgentSpaceAnchorsService::findReasonAgainstToolCall()}).
 *
 * Override points: {@see self::isMoveIntoSharedSpaceAllowed()}, {@see self::buildMovedSignalText()},
 * {@see self::findReasonAgainstMove()}.
 */
class AgentSpaceMovesService extends Service
{
    public const string NOT_OWN_ROOT_CONVERSATION_MESSAGE = 'Only a root conversation of your own moves between your spaces; start a new conversation instead.';

    public const string NOT_IN_OWN_ANCHORED_SPACE_MESSAGE = 'Only a conversation of your personal space or of the shared space of your audience moves.';

    public const string ALREADY_IN_TARGET_SPACE_MESSAGE = 'The conversation already works in this space.';

    public const string SHARING_NOT_CONFIRMED_MESSAGE = 'Moving a conversation of your personal space into the shared space lets every member of its audience read the whole conversation; confirm the sharing to move it.';

    public const string SHARING_NOT_ALLOWED_MESSAGE = 'A conversation of your personal space does not move into the shared space here; start a new shared conversation instead.';

    public const string TARGET_KIND_NOT_MOVABLE_MESSAGE = 'A conversation moves only between your personal space and the shared space.';

    public const string WORK_STILL_RUNNING_MESSAGE = 'The conversation is still working (a turn, a sub-agent, a background job or a step waiting for your click); move it once that is done.';

    /** @var string The signal the model reads after a move (English: the model's wire); %1$s = the old space, %2$s = the new one */
    public const string MOVED_SIGNAL_TEXT = '[SIGNAL: space changed] The owner moved this conversation from the %1$s into the %2$s. From now on it works there: what the %2$s allows applies, what only the %1$s allowed no longer does. If a step was refused earlier because of the space, do that step again now with the same arguments the owner agreed to — do not repeat the refusal and do not ask again. Otherwise confirm the switch in one short sentence.';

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
        $isOwnRootConversation = isset($account->id) && isset($aIConversation->id)
            && (int)($aIConversation->accountId ?? 0) === (int)$account->id
            && (($aIConversation->rootConversationId ?? null) === null || (int)$aIConversation->rootConversationId === (int)$aIConversation->id)
            && ($aIConversation->initiatorType ?? null) !== AIConversation::INITIATOR_TYPE_EXTERNAL_AGENT;
        if (!$isOwnRootConversation) {
            return static::NOT_OWN_ROOT_CONVERSATION_MESSAGE;
        }
        $currentAgentSpaceId = $aIConversation->agentSpaceId ?? null;
        $currentAnchor = $currentAgentSpaceId !== null ? $agentSpaceAnchorsService->findAnchorOfAgentSpaceId((int)$currentAgentSpaceId) : null;
        if ($currentAnchor === null && $currentAgentSpaceId !== null && $targetAgentSpaceKey->kind === AgentSpaceAnchor::KIND_PERSONAL
            && $agentSpaceAnchorsService->getConfiguration()->isPersonalBesideApplicationSpaces()
        ) {
            // beside the application's own spaces: a conversation of such a space moves into the owner's personal space
            // (never back), while the owner may still use the space it comes from
            if (!$this->isApplicationAgentSpaceUsableByAccount((int)$currentAgentSpaceId, $account)) {
                return static::NOT_IN_OWN_ANCHORED_SPACE_MESSAGE;
            }
            return $agentSpaceAnchorsService->isAllowedToUsePersonalSpaceOrDenied($account) ? null : AgentSpaceAnchorsService::NO_PERSONAL_SPACE_FOR_THE_ACCOUNT_MESSAGE;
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
        // into the shared space: only from the personal space, confirmed, allowed, and the target must be the configured audience
        if (!$currentAnchor->isPersonal() || $targetAgentSpaceKey->sharedAudienceKey !== $agentSpaceAnchorsService->getSharedAudienceKey()) {
            return static::TARGET_KIND_NOT_MOVABLE_MESSAGE;
        }
        if (!$agentSpaceAnchorsService->isMemberOfSharedAudienceOrDenied($account, (string)$targetAgentSpaceKey->sharedAudienceKey)) {
            return AgentSpaceAnchorsService::NOT_A_MEMBER_OF_THE_SHARED_AUDIENCE_MESSAGE;
        }
        if (!$this->isMoveIntoSharedSpaceAllowed($aIConversation, $account)) {
            return static::SHARING_NOT_ALLOWED_MESSAGE;
        }
        return $confirmSharing ? null : static::SHARING_NOT_CONFIRMED_MESSAGE;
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
        $this->keepApplicationAgentSpaceAsWorkingContext($aIConversation, $account, $fromAgentSpaceId);
        if ($driveTurn) {
            /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
            $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
            $aIConversationTurnSignalsService->injectSignal(
                $aIConversation,
                $this->buildMovedSignalText($fromAgentSpaceId, $targetAgentSpaceId),
                AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK
            );
        }
        return $aIConversation;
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
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentSpace = $agentSpacesService->find($agentSpaceId, false);
        } catch (Throwable) {
            $agentSpace = null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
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

    /**
     * After a move from an application space (no anchor) into the personal space: that space becomes the moved
     * conversation's working context ({@see AgentWorkingContextsService}), checked like a start's. Nothing when the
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
     * HOST HOOK: whether a conversation of the owner's personal space may move into the shared space once the owner
     * confirmed the sharing. Default: yes. An application that never publishes a private conversation answers false.
     */
    protected function isMoveIntoSharedSpaceAllowed(AIConversation $aIConversation, Account $account): bool
    {
        return true;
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
        $agentSpaceAnchorsService = $this->getAgentSpaceAnchorsService();
        return sprintf(
            static::MOVED_SIGNAL_TEXT,
            $agentSpaceAnchorsService->findAnchoredAgentSpaceName($fromAgentSpaceId)
                ?? ($agentSpaceAnchorsService->findAnchorOfAgentSpaceId($fromAgentSpaceId) === null ? AgentApplicationWording::current()->agentSpaceName : 'previous space'),
            $agentSpaceAnchorsService->findAnchoredAgentSpaceName($toAgentSpaceId) ?? 'new space'
        );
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
