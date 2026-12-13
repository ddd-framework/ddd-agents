<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkerJobReceipt;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolRunSetsService;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The turn of a set item as the set run drives it, reduced to what the set run relies on: the claim must still be
 * held, the item's turn takes its call (the call started ahead) and ends the item's run (COMPLETED or FAILED, the claim
 * released). Records each driven turn and each resume of a conversation; optionally admits a queued item when the first
 * item ended (what the admission does after an item's end frees a slot).
 */
class RecordingSetRunAgentService extends AIConversationAgentService
{
    public SetRunAgentImageGenerationService $setRunAgentImageGenerationService;

    /** @var array<int, array{conversationId: int, heldClaim: bool, failed: bool, error: ?string}> */
    public array $drivenItemTurns = [];

    /** @var int[] */
    public array $resumedConversationIds = [];

    public ?int $conversationIdAdmittedAfterTheFirstEnd = null;

    /** Whether each item's end admits the oldest QUEUED item of the delegation tree (what the tool-run pool's admission does) */
    public bool $admitsNextQueuedItemAfterEachEnd = false;

    /** The set run whose ended sets the parent's turn opened by a resume shows (null: a resume opens no turn here) */
    public ?AgentToolRunSetsService $toolRunSetsServiceOfTheOpenedTurn = null;

    /** @var int[] The contact sheets each turn opened by a resume wrote at its head */
    public array $contactSheetsWrittenByOpenedTurns = [];

    /**
     * The file every driven turn appends one JSON line to (conversation id, process id, start and end, the bookings of
     * its conversation in this process): the turns of several runner processes in one log; null = no log
     */
    public ?string $turnLogFilePath = null;

    public function resumeConversationUnderHeldClaim(AIConversation $conversation, string $runToken, ?AgentWorkerJobReceipt $agentWorkerJobReceipt = null): void
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        $heldClaim = $aIConversationRunClaimsService->holdsRunClaim($conversation, $runToken);
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $toolArguments = $aIConversationMessagesService->findStoredDelegateCallRow((int)$conversation->delegatedFromMessageId)->delegationResults->subAgent->task->toolArguments;
        $failure = null;
        $turnStartedAt = microtime(true);
        try {
            $this->setRunAgentImageGenerationService->runToolRunTurnCall((int)$conversation->id, $toolArguments);
        } catch (Throwable $turnFailure) {
            $failure = $turnFailure->getMessage();
        }
        if ($this->turnLogFilePath !== null) {
            file_put_contents($this->turnLogFilePath, json_encode([
                'conversationId' => (int)$conversation->id,
                'pid' => getmypid(),
                'startedAt' => $turnStartedAt,
                'endedAt' => microtime(true),
                'bookings' => $this->setRunAgentImageGenerationService->fakeProviderImageGenerationService->recordingLedger->bookingCountByConversationId[(int)$conversation->id] ?? 0,
                'failed' => $failure !== null,
            ]) . "\n", FILE_APPEND | LOCK_EX);
        }
        $this->drivenItemTurns[] = ['conversationId' => (int)$conversation->id, 'heldClaim' => $heldClaim, 'failed' => $failure !== null, 'error' => $failure];
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = ?, `runToken` = NULL WHERE `id` = ? AND `runToken` = ?',
            [$failure === null ? AIConversationRunState::COMPLETED : AIConversationRunState::FAILED, (int)$conversation->id, $runToken]
        );
        if ($this->admitsNextQueuedItemAfterEachEnd) {
            $this->admitOldestQueuedItemOfTree($conversation);
        }
        if ($this->conversationIdAdmittedAfterTheFirstEnd !== null && count($this->drivenItemTurns) === 1) {
            $connection->executeStatement(
                'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = ? WHERE `id` = ?',
                [AIConversationRunState::IDLE, $this->conversationIdAdmittedAfterTheFirstEnd]
            );
        }
    }

    /** Admits the oldest QUEUED tool run of the item's tree (compare-and-set: two runners never admit the same one) */
    protected function admitOldestQueuedItemOfTree(AIConversation $conversation): void
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $queuedItemIds = $connection->fetchFirstColumn(
            'SELECT `id` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `rootConversationId` = ? AND `runState` = ? ORDER BY `id` ASC',
            [(int)$conversation->rootConversationId, AIConversationRunState::QUEUED]
        );
        foreach ($queuedItemIds as $queuedItemId) {
            if ($connection->executeStatement(
                'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `runState` = ? WHERE `id` = ? AND `runState` = ?',
                [AIConversationRunState::IDLE, (int)$queuedItemId, AIConversationRunState::QUEUED]
            ) === 1) {
                return;
            }
        }
    }

    public function resumeConversationIfReady(AIConversation $conversation, bool $async = false, ?AgentWorkerJobReceipt $agentWorkerJobReceipt = null, ?float $ownerRowSavedWallUs = null): void
    {
        $this->resumedConversationIds[] = (int)$conversation->id;
        if ($this->toolRunSetsServiceOfTheOpenedTurn !== null) {
            // the head of the turn the resume opens (AIConversationAgentService's turn entry)
            $conversation->messages = AIConversationMessages::newInstance();
            $this->contactSheetsWrittenByOpenedTurns[] = $this->toolRunSetsServiceOfTheOpenedTurn->appendContactSheetOfEndedSets(AgentRun::forTurnEntry(), $conversation);
        }
    }
}
