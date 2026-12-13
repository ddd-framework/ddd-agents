<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkerJobReceipt;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSet;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentToolRunSetItem;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\UsageLogs\AIBudgetBypassGrant;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\MessageHandlers\AIConversationResumeMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\AIUsageEnvelopesService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\AI\Traits\Conversations\AITraceLogTrait;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The set run: ONE worker message runs the model-less items of a set side by side, instead of one turn-worker message
 * per item. A set is the tool runs one call of the parent started that report their ends in one line each (the
 * pictures of `generateImageSet`, {@see AgentToolRunSet}); only items whose provider call can be started ahead
 * ({@see AgentImageGenerationService::canStartToolRunAhead()}) form a set.
 *
 * How it runs ({@see runToolRunSet()}):
 * 1. it claims every admitted item of the set ({@see AIConversationRunClaimsService::claimRun()}: the claim is the
 *    item's lease) and starts the item's provider call at once
 *    ({@see AgentImageGenerationService::startImageCallAheadOfToolRun()}); how many run at once is the tool-run pool of
 *    the tree (`AI.concurrency.maxConcurrentToolRuns`): only an admitted item can be claimed;
 * 2. it lets the calls progress on one connection pool and, as each call settles, drives that item's turn under the
 *    held claim ({@see AIConversationAgentService::resumeConversationUnderHeldClaim()}): the item's own bookkeeping as
 *    before — the record's end, its one line, the file through the agent file sink, the gallery, the summary and the
 *    one wake at the set's end; the turn takes the settled call instead of calling the provider;
 * 3. an item's end frees a slot of the pool, the admission admits the next queued item and, while this run works in
 *    the process, dispatches no message for it ({@see isToolRunSetRunInThisProcess()}): the run claims it at its next
 *    step;
 * 4. a failed provider call is tried once more after the pause the tool declares, without holding the other items
 *    (the item's turn never pauses for a retry in a set run: {@see isRetryOfToolRunSpentBySetRun()});
 * 5. once no item is left it drives the parent's turn in the same message when the set ended
 *    ({@see resumeParentAfterTheSetEnded()}), so the parent's wake never waits in the queue behind other work.
 *
 * Crash safety: a worker that dies mid-set leaves its items RUNNING with a heartbeat that ages; the reaper's stale
 * claim pass resumes one of them, and that resume is a set run again: it claims every stale or admitted item of the
 * set. A set run that ends by a throw hands every item it still holds back (claim released, resume dispatched).
 * The owner's stop ends the items' runs: their claims are lost, their settled calls are completed for their cost and
 * their pictures dropped.
 *
 * Override points: {@see driveItemTurn()}, {@see resumeParentAfterTheSetEnded()}, {@see findClaimableItemIdsOfSet()}.
 */
class AgentToolRunSetsService extends Service
{
    use AITraceLogTrait;

    /** @var float Seconds the run lets the calls progress at most per step while no item is ready */
    public const float CALLS_WAIT_STEP_SECONDS = 2.0;

    /** @var int Seconds between two heartbeats of the held claims (below {@see AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS}) */
    public const int HEARTBEAT_EVERY_SECONDS = 60;

    /**
     * @var array<string, true> The sets a run works on in this process, by {@see AgentToolRunSet::buildKey()}: state of
     *      the process (the run removes its key when it ends), never serialized or returned
     */
    protected array $toolRunSetKeysRunInThisProcess = [];

    /**
     * @var array<int, true> The tool runs whose turn a set run drives, by conversation id: their one more try is the set
     *      run's; state of the process, never serialized or returned
     */
    protected array $retrySpentConversationIds = [];

    /**
     * The set a tool run belongs to; null when it is no item of a set this service runs (not a tool run, no one-line
     * record, a legacy record, a tool whose call cannot be started ahead). One read of the tool run's `delegate` row.
     */
    public function findToolRunSetOfChild(AIConversation $conversation): ?AgentToolRunSet
    {
        if (!$conversation->isToolRunDelegationChild() || ($conversation->delegatedFromMessageId ?? null) === null) {
            return null;
        }
        try {
            $delegateCallRow = $this->messagesService()->findStoredDelegateCallRow((int)$conversation->delegatedFromMessageId);
        } catch (Throwable) {
            return null;
        }
        return $this->findToolRunSetOfDelegateCallRow($delegateCallRow);
    }

    /** The set of a stored `delegate` row's sub-agent record ({@see findToolRunSetOfChild()}) */
    public function findToolRunSetOfDelegateCallRow(?AIConversationMessage $delegateCallRow): ?AgentToolRunSet
    {
        $delegateCallTask = $this->findToolRunTaskOfSetItem($delegateCallRow);
        if ($delegateCallTask === null) {
            return null;
        }
        $delegationSubAgentRecord = $delegateCallRow->delegationResults->subAgent;
        return new AgentToolRunSet((int)$delegateCallRow->aiConversationId, (string)$delegationSubAgentRecord->requestedByToolCallId, $delegateCallTask->toolName);
    }

    /** Whether a set run works on the set in this process */
    public function isToolRunSetRunInThisProcess(AgentToolRunSet $agentToolRunSet): bool
    {
        return isset($this->toolRunSetKeysRunInThisProcess[$agentToolRunSet->buildKey()]);
    }

    /**
     * Whether the one more try of a failed tool run is the set run's: true while a set run drives that tool run's turn
     * (the set run retried a failed provider call before, without pausing the other items)
     */
    public function isRetryOfToolRunSpentBySetRun(int $conversationId): bool
    {
        return isset($this->retrySpentConversationIds[$conversationId]);
    }

    /**
     * Runs the set's items side by side in this process until none is left to claim (see the class), then resumes the
     * parent when the set ended. A second run of the same set in this process returns at once.
     */
    public function runToolRunSet(AgentToolRunSet $agentToolRunSet, ?AgentWorkerJobReceipt $agentWorkerJobReceipt = null): void
    {
        $toolRunSetKey = $agentToolRunSet->buildKey();
        if (isset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey])) {
            return;
        }
        $this->toolRunSetKeysRunInThisProcess[$toolRunSetKey] = true;
        /** @var array<int, AgentToolRunSetItem> $heldItems the items this run holds, by conversation id (method-local) */
        $heldItems = [];
        $drivenItemCount = 0;
        $setRunStartedAt = microtime(true);
        $lastHeartbeatAt = $setRunStartedAt;
        $this->aiTrace('toolRunSet.started', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'producingToolCallId' => $agentToolRunSet->producingToolCallId]);
        try {
            while (true) {
                foreach ($this->claimClaimableItemsOfSet($agentToolRunSet, array_keys($heldItems)) as $claimedItem) {
                    $heldItems[$claimedItem->getConversationId()] = $claimedItem;
                }
                if ($heldItems === []) {
                    break;
                }
                $now = microtime(true);
                foreach ($heldItems as $heldItem) {
                    if ($heldItem->isCallDueToStart($now)) {
                        $this->startCallOfItem($heldItem);
                    }
                }
                if ($now - $lastHeartbeatAt >= static::HEARTBEAT_EVERY_SECONDS) {
                    $this->heartbeatHeldItems($heldItems);
                    $lastHeartbeatAt = $now;
                }
                $readyItem = $this->findOldestReadyItem($heldItems);
                if ($readyItem === null) {
                    $this->waitForCallsOrTheNextStart($heldItems);
                    continue;
                }
                if ($this->scheduleOneMoreTryWhenTheCallFailed($readyItem)) {
                    continue;
                }
                unset($heldItems[$readyItem->getConversationId()]);
                $this->driveItemTurn($readyItem, $agentWorkerJobReceipt);
                $drivenItemCount++;
            }
        } finally {
            foreach ($heldItems as $heldItem) {
                $this->handBackItemNotDriven($heldItem);
            }
            unset($this->toolRunSetKeysRunInThisProcess[$toolRunSetKey]);
        }
        $this->aiTrace('toolRunSet.ended', [
            'parentConversationId' => $agentToolRunSet->parentConversationId,
            'producingToolCallId' => $agentToolRunSet->producingToolCallId,
            'drivenItems' => $drivenItemCount,
            'seconds' => round(microtime(true) - $setRunStartedAt, 1),
        ]);
        if ($drivenItemCount > 0) {
            $this->resumeParentAfterTheSetEnded($agentToolRunSet);
        }
    }

    /**
     * Claims the set's items no run holds (admitted, or RUNNING with a stale heartbeat), oldest first; each claimed
     * item's tool call is read from its record
     *
     * @param int[] $heldConversationIds
     * @return AgentToolRunSetItem[]
     */
    protected function claimClaimableItemsOfSet(AgentToolRunSet $agentToolRunSet, array $heldConversationIds): array
    {
        $claimedItems = [];
        $aIConversationRunClaimsService = $this->runClaimsService();
        foreach ($this->findClaimableItemIdsOfSet($agentToolRunSet) as $itemConversationId) {
            if (in_array($itemConversationId, $heldConversationIds, true)) {
                continue;
            }
            try {
                $itemConversation = $this->conversationsService()->find($itemConversationId, useEntityRegistrCache: false);
                if (!$itemConversation instanceof AIConversation || ($itemConversation->delegatedFromMessageId ?? null) === null) {
                    continue;
                }
                $toolRunTask = $this->findToolRunTaskOfSetItem($this->messagesService()->findStoredDelegateCallRow((int)$itemConversation->delegatedFromMessageId));
                if ($toolRunTask === null) {
                    continue;
                }
                $runToken = $aIConversationRunClaimsService->mintRunToken();
                if (!$aIConversationRunClaimsService->claimRun($itemConversation, $runToken)) {
                    continue;
                }
            } catch (Throwable $claimFailure) {
                $this->aiTrace('toolRunSet.claimFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($claimFailure->getMessage(), 0, 300)]);
                continue;
            }
            $claimedItems[] = new AgentToolRunSetItem($itemConversation, $runToken, $toolRunTask->toolName, $toolRunTask->toolArguments);
            $this->aiTrace('toolRunSet.itemClaimed', ['conversationId' => $itemConversationId]);
        }
        return $claimedItems;
    }

    /**
     * The ids of the set's items another run does not hold: tool runs whose `delegate` row the parent's producing call
     * started (the parent a root or a sub-agent), admitted (IDLE) or RUNNING with a heartbeat older than
     * {@see AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS}; oldest first. Raw, rights-agnostic (worker context).
     *
     * @return int[]
     */
    protected function findClaimableItemIdsOfSet(AgentToolRunSet $agentToolRunSet): array
    {
        $requestedByToolCallIdSql = EntityManagerFactory::getDialect()->jsonText(
            '`delegateCall`.`delegationResults`',
            JsonPath::fromKeys(DelegationResults::SUB_AGENT_KEY, 'requestedByToolCallId')
        );
        $itemIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' INNER JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' WHERE `child`.`id` <> :parentConversationId'
            . ' AND `delegateCall`.`aiConversationId` = :parentConversationId'
            . " AND {$requestedByToolCallIdSql} = :producingToolCallId"
            . ' AND (`child`.`runState` = :idle OR (`child`.`runState` = :running AND (`child`.`runHeartbeatAt` IS NULL OR `child`.`runHeartbeatAt` < :hungBefore)))'
            . ' ORDER BY `child`.`id` ASC',
            [
                'parentConversationId' => $agentToolRunSet->parentConversationId,
                'producingToolCallId' => $agentToolRunSet->producingToolCallId,
                'idle' => AIConversationRunState::IDLE,
                'running' => AIConversationRunState::RUNNING,
                'hungBefore' => (new DateTime())->modify('-' . AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS . ' seconds')->format('Y-m-d H:i:s'),
            ]
        );
        return array_map('intval', $itemIds);
    }

    /** Whether an item of the set has a run that has not ended (QUEUED, admitted, RUNNING) */
    public function hasUnfinishedItemOfSet(AgentToolRunSet $agentToolRunSet): bool
    {
        $requestedByToolCallIdSql = EntityManagerFactory::getDialect()->jsonText(
            '`delegateCall`.`delegationResults`',
            JsonPath::fromKeys(DelegationResults::SUB_AGENT_KEY, 'requestedByToolCallId')
        );
        return EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `child`.`id` FROM `' . DBAIConversationModel::getTableName() . '` `child`'
            . ' INNER JOIN `' . DBAIConversationMessageModel::getTableName() . '` `delegateCall` ON `delegateCall`.`id` = `child`.`delegatedFromMessageId`'
            . ' WHERE `child`.`id` <> :parentConversationId'
            . ' AND `delegateCall`.`aiConversationId` = :parentConversationId'
            . " AND {$requestedByToolCallIdSql} = :producingToolCallId"
            . ' AND `child`.`runState` IN (:unfinishedRunStates) LIMIT 1',
            [
                'parentConversationId' => $agentToolRunSet->parentConversationId,
                'producingToolCallId' => $agentToolRunSet->producingToolCallId,
                'unfinishedRunStates' => [AIConversationRunState::QUEUED, AIConversationRunState::IDLE, AIConversationRunState::RUNNING],
            ],
            ['unfinishedRunStates' => \Doctrine\DBAL\ArrayParameterType::STRING]
        ) !== false;
    }

    /** The tool call of a set item's stored `delegate` row; null when the row is no item of a set this service runs */
    protected function findToolRunTaskOfSetItem(?AIConversationMessage $delegateCallRow): ?AgentDelegationToolRunTask
    {
        if ($delegateCallRow === null || ($delegateCallRow->aiConversationId ?? null) === null || !isset($delegateCallRow->delegationResults) || $delegateCallRow->delegationResults->isLegacyMap()) {
            return null;
        }
        $delegationSubAgentRecord = $delegateCallRow->delegationResults->subAgent ?? null;
        if (!$delegationSubAgentRecord instanceof DelegationSubAgentRecord || !$delegationSubAgentRecord->reportsRunEndInOneLine
            || !$delegationSubAgentRecord->task instanceof AgentDelegationToolRunTask || trim((string)$delegationSubAgentRecord->requestedByToolCallId) === '') {
            return null;
        }
        $toolRunTask = $delegationSubAgentRecord->task;
        return $this->imageGenerationService()->canStartToolRunAhead($toolRunTask->toolName, $toolRunTask->toolArguments) ? $toolRunTask : null;
    }

    /** Starts the item's provider call; the conversation's budget bypass holds for the call's gates */
    protected function startCallOfItem(AgentToolRunSetItem $agentToolRunSetItem): void
    {
        $aIUsageEnvelopesService = $this->envelopesService();
        $budgetBypassGrantRestore = ($agentToolRunSetItem->conversation->budgetBypass ?? false)
            ? $aIUsageEnvelopesService->grantBudgetBypassUntilRestored(AIBudgetBypassGrant::forReason(AIBudgetBypassGrant::REASON_CONVERSATION_BYPASS))
            : null;
        try {
            $agentToolRunSetItem->agentImageCallAhead = $this->imageGenerationService()->startImageCallAheadOfToolRun(
                $agentToolRunSetItem->conversation,
                $agentToolRunSetItem->toolName,
                $agentToolRunSetItem->toolArguments
            );
        } finally {
            $aIUsageEnvelopesService->restoreBudgetBypassGrant($budgetBypassGrantRestore);
        }
        $this->aiTrace('toolRunSet.callStarted', [
            'conversationId' => $agentToolRunSetItem->getConversationId(),
            'refused' => $agentToolRunSetItem->agentImageCallAhead?->startRefusal !== null,
        ]);
    }

    /**
     * The item whose turn can run, claimed first
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function findOldestReadyItem(array $heldItems): ?AgentToolRunSetItem
    {
        foreach ($heldItems as $heldItem) {
            if ($heldItem->isReadyForItsTurn()) {
                return $heldItem;
            }
        }
        return null;
    }

    /**
     * Lets the started calls progress for one step, or waits for the next start after a pause when no call runs
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function waitForCallsOrTheNextStart(array $heldItems): void
    {
        $now = microtime(true);
        $hasCallInFlight = false;
        $nextStartAt = null;
        foreach ($heldItems as $heldItem) {
            if ($heldItem->agentImageCallAhead !== null) {
                $hasCallInFlight = true;
            } elseif ($heldItem->startNotBefore > $now) {
                $nextStartAt = $nextStartAt === null ? $heldItem->startNotBefore : min($nextStartAt, $heldItem->startNotBefore);
            }
        }
        $waitSeconds = static::CALLS_WAIT_STEP_SECONDS;
        if ($nextStartAt !== null) {
            $waitSeconds = max(0.05, min($waitSeconds, $nextStartAt - $now));
        }
        if ($hasCallInFlight) {
            $this->imageGenerationService()->waitForImageCallsStartedAhead($waitSeconds);
            return;
        }
        $this->pauseSetRun($waitSeconds);
    }

    /** Waits while no call runs (the pause before a one more try); a test double skips it */
    protected function pauseSetRun(float $seconds): void
    {
        usleep((int)max(0.0, $seconds) * 1_000_000 + (int)(fmod(max(0.0, $seconds), 1.0) * 1_000_000));
    }

    /**
     * A call the provider failed is tried once more after the pause the tool declares, while the tool run's time limit
     * has room ({@see AIConversationDelegationToolRunService::findRetryPauseSecondsOfFailedToolRun()}); the other items
     * go on meanwhile. True when the one more try was scheduled (the failed call is forgotten: it charged nothing).
     */
    protected function scheduleOneMoreTryWhenTheCallFailed(AgentToolRunSetItem $agentToolRunSetItem): bool
    {
        if ($agentToolRunSetItem->isRetrySpent || $agentToolRunSetItem->agentImageCallAhead === null || !$agentToolRunSetItem->agentImageCallAhead->hasProviderFailure()) {
            return false;
        }
        $retryPauseSeconds = $this->toolRunService()->findRetryPauseSecondsOfFailedToolRun($agentToolRunSetItem->toolName, microtime(true) - $agentToolRunSetItem->claimedAt);
        if ($retryPauseSeconds === null) {
            return false;
        }
        $agentToolRunSetItem->isRetrySpent = true;
        $this->imageGenerationService()->takeImageCallStartedAhead($agentToolRunSetItem->getConversationId());
        $agentToolRunSetItem->agentImageCallAhead = null;
        $agentToolRunSetItem->startNotBefore = microtime(true) + $retryPauseSeconds;
        $this->aiTrace('toolRunSet.retryScheduled', ['conversationId' => $agentToolRunSetItem->getConversationId(), 'pauseSeconds' => $retryPauseSeconds]);
        return true;
    }

    /**
     * Drives the item's turn under the held claim: the turn takes the settled call, stores the files, writes the
     * record's end, the one line, the gallery and the wake as before. A call the turn did not take (the claim was lost)
     * is completed for its cost.
     */
    protected function driveItemTurn(AgentToolRunSetItem $agentToolRunSetItem, ?AgentWorkerJobReceipt $agentWorkerJobReceipt): void
    {
        $itemConversationId = $agentToolRunSetItem->getConversationId();
        $this->retrySpentConversationIds[$itemConversationId] = true;
        try {
            $this->agentService()->resumeConversationUnderHeldClaim($agentToolRunSetItem->conversation, $agentToolRunSetItem->runToken, $agentWorkerJobReceipt);
        } catch (Throwable $itemTurnFailure) {
            $this->aiTrace('toolRunSet.itemTurnFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($itemTurnFailure->getMessage(), 0, 300)]);
            DDDService::instance()->getLogger()->warning('[AgentToolRunSets] the turn of a set item failed', ['conversationId' => $itemConversationId, 'reason' => $itemTurnFailure->getMessage()]);
        } finally {
            unset($this->retrySpentConversationIds[$itemConversationId]);
            $this->imageGenerationService()->forgetImageCallStartedAhead($itemConversationId);
        }
    }

    /**
     * An item the run still held when it ended by a throw: its call is completed for its cost, its claim released and
     * its resume dispatched, so another worker runs it (a resume of a set item is a set run again)
     */
    protected function handBackItemNotDriven(AgentToolRunSetItem $agentToolRunSetItem): void
    {
        $itemConversationId = $agentToolRunSetItem->getConversationId();
        try {
            $this->imageGenerationService()->forgetImageCallStartedAhead($itemConversationId);
            if ($this->runClaimsService()->releaseRun($agentToolRunSetItem->conversation, $agentToolRunSetItem->runToken, AIConversationRunState::IDLE)) {
                (new AIConversationResumeMessage($itemConversationId))->dispatch();
            }
        } catch (Throwable $handBackFailure) {
            // the claim ages and the reaper's stale-claim pass resumes the item
            $this->aiTrace('toolRunSet.handBackFailed', ['conversationId' => $itemConversationId, 'error' => mb_substr($handBackFailure->getMessage(), 0, 300)]);
        }
    }

    /**
     * Refreshes the heartbeat of every held claim: an item whose call waits behind the turns of others must not read as
     * hung; an item whose claim is gone (the owner stopped the tree) keeps its call until it settles, then its turn
     * finds the claim lost and drives nothing
     *
     * @param array<int, AgentToolRunSetItem> $heldItems
     */
    protected function heartbeatHeldItems(array $heldItems): void
    {
        foreach ($heldItems as $heldItem) {
            try {
                $this->runClaimsService()->heartbeat($heldItem->conversation, $heldItem->runToken);
            } catch (AgentRunClaimLostException) {
                // the turn finds it lost
            } catch (Throwable $heartbeatFailure) {
                $this->aiTrace('toolRunSet.heartbeatFailed', ['conversationId' => $heldItem->getConversationId(), 'error' => mb_substr($heartbeatFailure->getMessage(), 0, 300)]);
            }
        }
    }

    /**
     * The parent's wake in the same message: when no item of the set is left unfinished, the parent's turn (which reads
     * the set's end) is driven here instead of waiting in the queue behind other work; the resume the set's end
     * dispatched then finds the turn taken or done. A parent another worker drives already is left alone (its claim).
     */
    protected function resumeParentAfterTheSetEnded(AgentToolRunSet $agentToolRunSet): void
    {
        try {
            if ($this->hasUnfinishedItemOfSet($agentToolRunSet)) {
                return;
            }
            $parentConversation = $this->conversationsService()->find($agentToolRunSet->parentConversationId, useEntityRegistrCache: false);
            if (!$parentConversation instanceof AIConversation || $this->runClaimsService()->hasLiveRunClaim($parentConversation)) {
                return;
            }
            $this->aiTrace('toolRunSet.parentResumedInTheSameMessage', ['parentConversationId' => $agentToolRunSet->parentConversationId]);
            $this->agentService()->resumeConversationIfReady($parentConversation, async: false);
        } catch (Throwable $parentResumeFailure) {
            // the dispatched resume of the set's end still wakes the parent
            $this->aiTrace('toolRunSet.parentResumeFailed', ['parentConversationId' => $agentToolRunSet->parentConversationId, 'error' => mb_substr($parentResumeFailure->getMessage(), 0, 300)]);
        }
    }

    protected function agentService(): AIConversationAgentService
    {
        /** @var AIConversationAgentService $aIConversationAgentService */
        $aIConversationAgentService = DDDService::instance()->getService(AIConversationAgentService::class);
        return $aIConversationAgentService;
    }

    protected function conversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        return $aIConversationsService;
    }

    protected function messagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }

    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    protected function toolRunService(): AIConversationDelegationToolRunService
    {
        /** @var AIConversationDelegationToolRunService $aIConversationDelegationToolRunService */
        $aIConversationDelegationToolRunService = DDDService::instance()->getService(AIConversationDelegationToolRunService::class);
        return $aIConversationDelegationToolRunService;
    }

    protected function imageGenerationService(): AgentImageGenerationService
    {
        /** @var AgentImageGenerationService $agentImageGenerationService */
        $agentImageGenerationService = DDDService::instance()->getService(AgentImageGenerationService::class);
        return $agentImageGenerationService;
    }

    protected function envelopesService(): AIUsageEnvelopesService
    {
        /** @var AIUsageEnvelopesService $aIUsageEnvelopesService */
        $aIUsageEnvelopesService = DDDService::instance()->getService(AIUsageEnvelopesService::class);
        return $aIUsageEnvelopesService;
    }
}
