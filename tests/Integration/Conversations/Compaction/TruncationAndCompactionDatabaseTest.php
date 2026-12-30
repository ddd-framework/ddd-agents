<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlans;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\CompactionSettings;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationCompactionService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * What a truncation leaves of the state built from the pruned rows, on both engines: no compaction node reaches into
 * them, the kept rows a dropped node covered are model-facing again (raw, or through the lower nodes below it), a
 * compaction or a display summary that runs meanwhile writes nothing about them, the stored display summary and the
 * task plans of the pruned rows are gone — for the conversation and for the sub-agents the pruned rows started.
 *
 * The conversation: rows 0–9, owner rows on even indexes and agent answers on odd ones.
 */
class TruncationAndCompactionDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 430;

    protected const int CHILD_CONVERSATION_ID = 431;

    protected const int KEPT_CHILD_CONVERSATION_ID = 432;

    protected const int GRANDCHILD_CONVERSATION_ID = 433;

    protected const int LAST_ROW_INDEX = 9;

    protected CompactionServiceTruncatingDuringTheSummaryCall $compactionService;

    protected ConversationsServiceTruncatingDuringTheSummaryCall $conversationsService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->compactionService = new CompactionServiceTruncatingDuringTheSummaryCall();
        $this->replaceService(AIConversationCompactionService::class, $this->compactionService);
        $this->conversationsService = new ConversationsServiceTruncatingDuringTheSummaryCall();
        $this->replaceService(AIConversationsService::class, $this->conversationsService);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        for ($index = 0; $index <= self::LAST_ROW_INDEX; $index++) {
            $this->insertMessageRow(self::CONVERSATION_ID, $index, str_repeat('text of row ' . $index . ' ', 50));
        }
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testANodeOverKeptAndTruncatedRowsIsDroppedAndTheKeptRowsReachTheModelRaw(): void
    {
        $this->storeNode(0, 0, 2, 'summary of rows 0-2');
        $this->storeNode(0, 3, 6, 'summary of rows 3-6');
        $this->storeNode(0, 7, 9, 'summary of rows 7-9');

        self::assertSame(5, $this->getMessagesService()->truncateFrom($this->loadConversation(), 5));

        self::assertSame(['0:0-2'], $this->collectStoredNodeRanges());
        $conversation = $this->loadConversation();
        self::assertSame([3, 4], $this->collectIndexes($this->loadContextTail($conversation)), 'the kept rows of the dropped node are raw again');
        self::assertSame('summary of rows 0-2', $conversation->buildCompactionCover()->getCoverNodes()[0]->summaryText);
        self::assertCount(1, $conversation->buildCompactionCover()->getCoverNodes());
    }

    public function testTheLowerNodesADroppedHigherNodeHadSwallowedAreTheCoverAgain(): void
    {
        $this->storeNode(0, 0, 2, 'leaf 0-2');
        $this->storeNode(0, 3, 5, 'leaf 3-5');
        $this->storeNode(0, 6, 8, 'leaf 6-8');
        $this->storeNode(1, 0, 5, 'roll-up 0-5');
        $this->storeNode(2, 0, 8, 'roll-up 0-8');

        $this->getMessagesService()->truncateFrom($this->loadConversation(), 7);

        self::assertSame(['0:0-2', '0:3-5', '1:0-5'], $this->collectStoredNodeRanges());
        $conversation = $this->loadConversation();
        self::assertSame([6], $this->collectIndexes($this->loadContextTail($conversation)));
        self::assertSame(['1:0-5'], $this->collectRanges($conversation->compactionNodes), 'the next lower roll-up covers the rows');

        $this->getMessagesService()->truncateFrom($this->loadConversation(), 4);

        self::assertSame(['0:0-2'], $this->collectStoredNodeRanges());
        $conversation = $this->loadConversation();
        self::assertSame([3], $this->collectIndexes($this->loadContextTail($conversation)));
        self::assertSame(['0:0-2'], $this->collectRanges($conversation->compactionNodes));
    }

    public function testAfterATruncationAndANewMessageTheContextHoldsTheKeptRowsAndTheNewOneOnly(): void
    {
        $this->storeNode(0, 0, 2, 'leaf 0-2');
        $this->storeNode(0, 3, 9, 'leaf 3-9 with pruned text');
        $conversation = $this->loadConversation();
        self::assertSame([], $this->collectIndexes($this->loadContextTail($conversation)), 'everything is covered before');
        $messagesService = $this->getMessagesService();

        $messagesService->truncateFrom($conversation, 5);
        // the object of the caller, which still carried the cover of before
        $conversation->messages = $messagesService->findContextTailMessages($conversation);
        self::assertSame([3, 4], $this->collectIndexes($conversation->messages));
        $newMessage = AIConversationMessage::newInstance();
        $newMessage->aiConversationId = self::CONVERSATION_ID;
        $newMessage->role = AIConversationMessage::ROLE_USER;
        $newMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $newMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $newMessage->message = 'the new branch';
        $newMessage->indexInConversation = $conversation->messages->getNextIndex();
        $messagesService->persistInboundRowIndexSafe($conversation, $newMessage);

        self::assertSame(10, $newMessage->indexInConversation, 'a new row is written above the pruned rows, never at one of their indexes');
        $conversation = $this->loadConversation();
        self::assertSame([3, 4, 10], $this->collectIndexes($this->loadContextTail($conversation)));
        self::assertSame(['0:0-2'], $this->collectRanges($conversation->compactionNodes));
        self::assertStringNotContainsString('pruned text', (string)$conversation->compactionNodes->buildSummaryText());

        $this->insertMessageRow(self::CONVERSATION_ID, 11, 'the answer');
        // the next completion pass covers the kept rows and the new one; the gap of the pruned indexes carries no text
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), 1);
        self::assertSame(11, AIConversationCompactionNodes::getService()->findCoverNodesForConversation($this->loadConversation())->getCoveredUpToIndex());
    }

    public function testTheNodesOfTheSubAgentsThePrunedRowsStartedAreDroppedTheOthersStay(): void
    {
        $this->insertChild(self::CHILD_CONVERSATION_ID, $this->getMessageId(self::CONVERSATION_ID, 7));
        $this->insertChild(self::KEPT_CHILD_CONVERSATION_ID, $this->getMessageId(self::CONVERSATION_ID, 1));
        $this->insertChild(self::GRANDCHILD_CONVERSATION_ID, $this->getMessageId(self::CHILD_CONVERSATION_ID, 1));
        foreach ([self::CHILD_CONVERSATION_ID, self::KEPT_CHILD_CONVERSATION_ID, self::GRANDCHILD_CONVERSATION_ID] as $childConversationId) {
            $this->storeNode(0, 0, 1, 'leaf of a sub-agent', $childConversationId);
        }

        self::assertSame(3 + 2 + 2, $this->getMessagesService()->truncateFrom($this->loadConversation(), 7));

        self::assertSame([], $this->collectStoredNodeRanges(self::CHILD_CONVERSATION_ID));
        self::assertSame([], $this->collectStoredNodeRanges(self::GRANDCHILD_CONVERSATION_ID));
        self::assertSame(['0:0-1'], $this->collectStoredNodeRanges(self::KEPT_CHILD_CONVERSATION_ID));
        self::assertNull($this->findStoredRow(DBAIConversationModel::getTableName(), self::CHILD_CONVERSATION_ID)['summary']);
        self::assertNotNull($this->findStoredRow(DBAIConversationModel::getTableName(), self::KEPT_CHILD_CONVERSATION_ID)['summary']);
    }

    public function testAThresholdRoundThatRunsDuringATruncationWritesNoNodeOverThePrunedRows(): void
    {
        $this->setSmallLeaves();
        $this->compactionService->truncateFromIndexDuringNextCall = 1;

        $this->compactionService->compactConversation($this->loadConversation());

        self::assertSame(1, $this->compactionService->summarizerCallCount, 'the round had read the rows and asked the summarizer');
        self::assertSame([], $this->collectStoredNodeRanges());
        self::assertSame([], $this->conversationsService->previousSummaryGivenPerCall, 'the round ends without a summary refresh');
        self::assertSame([0], $this->collectIndexes($this->loadContextTail($this->loadConversation())));
    }

    public function testAFinalizePassThatRunsDuringATruncationWritesNothingAndStaysOwed(): void
    {
        $this->compactionService->truncateFromIndexDuringNextCall = 4;

        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), 1);

        self::assertSame([], $this->collectStoredNodeRanges());
        $conversation = $this->loadConversation();
        self::assertFalse(isset($conversation->finalizeCompactedAt), 'the sweep runs the pass again');
        self::assertNull($conversation->getCompactionCoverMarker());

        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), 1);

        self::assertSame(3, AIConversationCompactionNodes::getService()->findCoverNodesForConversation($this->loadConversation())->getCoveredUpToIndex(), 'the kept rows only');
        self::assertTrue(isset($this->loadConversation()->finalizeCompactedAt));
    }

    public function testACompletionOnlyCoverCutByATruncationLeavesTheKeptRowsRaw(): void
    {
        $this->storeNode(0, 0, 3, 'the regular cover');
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), 1);
        self::assertSame(3, $this->loadConversation()->getCompletionOnlyCoverRegularEdgeIndex());

        $this->getMessagesService()->truncateFrom($this->loadConversation(), 2);
        self::assertSame([], $this->collectStoredNodeRanges());
        self::assertSame([0, 1], $this->collectIndexes($this->loadContextTail($this->loadConversation())));

        foreach ([10, 11, 12] as $index) {
            $this->insertMessageRow(self::CONVERSATION_ID, $index, 'new row ' . $index);
        }
        $this->compactionService->finalizeConversationCompaction($this->loadConversation(), 1);
        $conversation = $this->loadConversation();
        self::assertSame([0, 1, 10, 11, 12], $this->collectIndexes($this->loadContextTail($conversation)), 'the edge of before the cut hides no row');
    }

    public function testTheSecondTruncationAtTheSameIndexRepairsATruncationThatLeftNodesBehind(): void
    {
        $this->getMessagesService()->truncateFrom($this->loadConversation(), 5);
        $this->storeNode(0, 0, 9, 'a node an earlier release left over pruned rows');

        self::assertSame(0, $this->getMessagesService()->truncateFrom($this->loadConversation(), 5));

        self::assertSame([], $this->collectStoredNodeRanges());
        self::assertSame([0, 1, 2, 3, 4], $this->collectIndexes($this->loadContextTail($this->loadConversation())));
    }

    public function testATruncationInsideACallersTransactionIsRolledBackAsAWhole(): void
    {
        $this->storeNode(0, 0, 9, 'the whole conversation');
        $this->storeSummary(['title' => 'Stored', 'text' => 'Stored', 'coveredUpToMessageIndex' => 9]);
        $conversation = $this->loadConversation();
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();

        $this->getMessagesService()->truncateFrom($conversation, 5);
        self::assertSame([], $this->collectStoredNodeRanges());
        self::assertSame(1, $connection->getTransactionNestingLevel(), 'the caller\'s transaction is still open');
        $connection->rollBack();

        self::assertSame(['0:0-9'], $this->collectStoredNodeRanges());
        self::assertSame('Stored', $this->findStoredSummary()['title'] ?? null);
        self::assertNull($this->findStoredRow(DBAIConversationMessageModel::getTableName(), $this->getMessageId(self::CONVERSATION_ID, 9))['truncatedAt']);
    }

    public function testTheDisplaySummaryOfPrunedRowsIsReplacedByTheOpeningWordsAndTheNextRefreshStartsAnew(): void
    {
        $this->storeSummary(['title' => 'Pruned topic', 'text' => 'Pruned words', 'outcome' => 'Pruned outcome', 'importance' => 5, 'coveredUpToMessageIndex' => 9]);
        $conversation = $this->loadConversation();

        $this->getMessagesService()->truncateFrom($conversation, 5);

        $storedSummary = $this->findStoredSummary();
        self::assertStringStartsWith('text of row 0', $storedSummary['title'] ?? '');
        self::assertStringNotContainsString('Pruned', json_encode($storedSummary));
        self::assertStringStartsWith('text of row 0', (string)$conversation->summary->title, 'also on the object of the caller');

        $this->conversationsService->generateAndPersistSummary($this->loadConversation());
        self::assertSame('title of the model', $this->findStoredSummary()['title'] ?? null);
        self::assertSame(4, $this->findStoredSummary()['coveredUpToMessageIndex'] ?? null);
    }

    public function testASummaryOfKeptRowsStaysAndATitleEditedByHandStaysWithoutTheTextOfPrunedRows(): void
    {
        $this->storeSummary(['title' => 'Kept', 'text' => 'Kept', 'coveredUpToMessageIndex' => 4]);
        $this->getMessagesService()->truncateFrom($this->loadConversation(), 7);
        self::assertSame('Kept', $this->findStoredSummary()['text'] ?? null);

        $this->storeSummary(['title' => 'By hand', 'text' => 'Pruned words', 'outcome' => 'Pruned outcome', 'coveredUpToMessageIndex' => 6, 'manuallyEdited' => true]);
        $this->getMessagesService()->truncateFrom($this->loadConversation(), 5);
        $storedSummary = $this->findStoredSummary();
        self::assertSame('By hand', $storedSummary['title'] ?? null);
        self::assertTrue($storedSummary['manuallyEdited'] ?? null);
        self::assertStringNotContainsString('Pruned', json_encode($storedSummary));
    }

    public function testATruncationOfEveryRowLeavesNoSummary(): void
    {
        $this->storeSummary(['title' => 'Pruned topic', 'text' => 'Pruned words', 'coveredUpToMessageIndex' => 9]);
        $conversation = $this->loadConversation();

        $this->getMessagesService()->truncateFrom($conversation, 0);

        self::assertNull($this->findStoredSummary());
        self::assertFalse(isset($conversation->summary));
    }

    public function testADisplaySummaryGeneratedDuringATruncationIsNotStored(): void
    {
        $this->conversationsService->truncateFromIndexDuringNextCall = 5;

        $this->conversationsService->generateAndPersistSummary($this->loadConversation());

        self::assertSame([false], $this->conversationsService->previousSummaryGivenPerCall);
        self::assertNotSame('title of the model', $this->findStoredSummary()['title'] ?? null);
    }

    public function testTheTaskPlansOfPrunedTurnsAreClearedTheEarlierOnesStay(): void
    {
        $conversation = $this->loadConversation();
        $conversation->agentWorkingState = new AgentWorkingState();
        $conversation->agentWorkingState->taskPlan = $this->buildTaskPlan('active plan', 6);
        $keptPlan = $this->buildTaskPlan('kept plan', 0);
        $keptPlan->completedAtMessageIndex = 1;
        $prunedPlan = $this->buildTaskPlan('pruned plan', 4);
        $prunedPlan->completedAtMessageIndex = 5;
        $conversation->agentWorkingState->completedTaskPlans = new TaskPlans();
        $conversation->agentWorkingState->completedTaskPlans->addFinishedPlan($keptPlan);
        $conversation->agentWorkingState->completedTaskPlans->addFinishedPlan($prunedPlan);
        $this->conversationsService->persistAgentWorkingStateSlice($conversation, 'taskPlan', 'completedTaskPlans');

        $this->getMessagesService()->truncateFrom($this->loadConversation(), 7);
        self::assertNotNull($this->loadConversation()->getTaskPlan(), 'the turn of the plan stays');
        self::assertSame(2, $this->loadConversation()->getAgentWorkingState()?->countFinishedTaskPlans());

        $conversation = $this->loadConversation();
        $this->getMessagesService()->truncateFrom($conversation, 5);
        self::assertNull($conversation->getTaskPlan());
        $conversation = $this->loadConversation();
        self::assertNull($conversation->getTaskPlan());
        self::assertSame([1], array_map(
            static fn (TaskPlan $taskPlan): ?int => $taskPlan->completedAtMessageIndex,
            array_values($conversation->getAgentWorkingState()?->completedTaskPlans?->getElements() ?? [])
        ));
    }

    public function testAPrivateConversationIsTruncatedAlsoWhileItIsLocked(): void
    {
        $contentCodec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $contentCodec);
        $conversation = $this->loadConversation();
        $conversation->setContentPrivate(true);
        $conversation->updatePartialIgnoringRights('contextRetentionSettings');
        $this->storeNode(0, 0, 2, 'private leaf 0-2');
        $this->storeNode(0, 3, 9, 'private leaf 3-9');
        $conversation = $this->loadConversation();
        $summary = \DDD\Domain\AI\Entities\Conversations\AIConversationSummary::newInstance();
        $summary->title = 'Pruned topic';
        $summary->text = 'Pruned words';
        $summary->coveredUpToMessageIndex = 9;
        $conversation->summary = $summary;
        $conversation->updatePartialIgnoringRights('summary');

        // unlocked: the title is taken from the kept rows and stored encoded
        $this->getMessagesService()->truncateFrom($this->loadConversation(), 8);
        self::assertSame(['0:0-2'], $this->collectStoredNodeRanges());
        self::assertStringStartsWith('text of row 0', (string)$this->loadConversation()->summary->title);
        self::assertStringNotContainsString('text of row', json_encode($this->findStoredSummary()), 'encoded');

        // locked: nothing is read, the summary is dropped
        $this->storeNode(0, 3, 7, 'private leaf 3-7');
        $contentCodec->lockedConversationIds = [self::CONVERSATION_ID];
        self::assertSame(3, $this->getMessagesService()->truncateFrom($this->loadConversation(), 5));
        self::assertSame(['0:0-2'], $this->collectStoredNodeRanges());
        self::assertNull($this->findStoredSummary());
        self::assertFalse($this->getDatabaseConnection()->isTransactionActive());

        $contentCodec->lockedConversationIds = [];
        self::assertSame([3, 4], $this->collectIndexes($this->loadContextTail($this->loadConversation())));
    }

    protected function buildTaskPlan(string $title, int $turnInitiatorMessageIndex): TaskPlan
    {
        $taskPlan = new TaskPlan();
        $taskPlan->title = $title;
        $taskPlan->updatedAtTurnInitiatorMessageIndex = $turnInitiatorMessageIndex;
        return $taskPlan;
    }

    protected function insertChild(int $conversationId, int $delegatedFromMessageId): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'delegatedFromMessageId' => $delegatedFromMessageId,
            'rootConversationId' => self::CONVERSATION_ID,
            'summary' => json_encode(['title' => 'Sub-agent', 'text' => 'Sub-agent', 'coveredUpToMessageIndex' => 1]),
        ]);
        $this->insertMessageRow($conversationId, 0, 'the task');
        $this->insertMessageRow($conversationId, 1, 'the report');
    }

    protected function getMessageId(int $conversationId, int $index): int
    {
        return $conversationId * 100 + $index;
    }

    protected function insertMessageRow(int $conversationId, int $index, string $text): void
    {
        $isOwnerRow = $index % 2 === 0;
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $this->getMessageId($conversationId, $index),
            'aiConversationId' => $conversationId,
            'indexInConversation' => $index,
            'role' => $isOwnerRow ? AIConversationMessage::ROLE_USER : AIConversationMessage::ROLE_ASSISTANT,
            'authorType' => $isOwnerRow ? AIConversationMessage::AUTHOR_USER : AIConversationMessage::AUTHOR_ASSISTANT,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => $text,
            'costInUSD' => 0.0,
        ]);
    }

    protected function storeNode(int $level, int $fromIndex, int $toIndex, string $summaryText, int $conversationId = self::CONVERSATION_ID): void
    {
        $compactionNode = AIConversationCompactionNode::newInstance();
        $compactionNode->aiConversationId = $conversationId;
        $compactionNode->level = $level;
        $compactionNode->coveredFromMessageIndex = $fromIndex;
        $compactionNode->coveredToMessageIndex = $toIndex;
        $compactionNode->summaryText = $summaryText;
        $compactionNode->fromRawMessages = $level === 0;
        $compactionNode->update(0);
        DoctrineEntityRegistry::clear();
    }

    /** Leaves of about two rows, so a threshold round has something to close. */
    protected function setSmallLeaves(): void
    {
        $conversation = $this->loadConversation();
        $conversation->compactionSettings = new CompactionSettings();
        $conversation->compactionSettings->triggerTokens = 1000;
        $conversation->compactionSettings->debugLeafSegmentTokensOverride = 256;
        $conversation->updatePartialIgnoringRights('compactionSettings');
    }

    /** @param array<string, mixed> $summaryFields */
    protected function storeSummary(array $summaryFields): void
    {
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET `summary` = ? WHERE `id` = ?',
            [json_encode($summaryFields), self::CONVERSATION_ID]
        );
    }

    /** @return array<string, mixed>|null */
    protected function findStoredSummary(): ?array
    {
        $storedSummary = $this->findStoredRow(DBAIConversationModel::getTableName(), self::CONVERSATION_ID)['summary'];
        return $storedSummary === null ? null : json_decode($storedSummary, true);
    }

    /** The conversation as a fresh process reads it (no registry, no loaded tree). */
    protected function loadConversation(): AIConversation
    {
        DoctrineEntityRegistry::clear();
        EntityManagerFactory::clearAllInstanceCaches();
        $conversation = AIConversation::getService()->find(self::CONVERSATION_ID, false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        return $conversation;
    }

    /** The load of every live turn path: the model-facing cover nodes, then the rows above their edge. */
    protected function loadContextTail(AIConversation $conversation): AIConversationMessages
    {
        return $this->getMessagesService()->findContextTailMessages($conversation);
    }

    /** @return int[] */
    protected function collectIndexes(AIConversationMessages $messages): array
    {
        $indexes = array_map(static fn (AIConversationMessage $message): int => (int)$message->indexInConversation, $messages->getElements());
        sort($indexes);
        return $indexes;
    }

    /** @return string[] `<level>:<from>-<to>` of every stored node */
    protected function collectStoredNodeRanges(int $conversationId = self::CONVERSATION_ID): array
    {
        $nodeRanges = [];
        foreach ($this->getDatabaseConnection()->fetchAllAssociative(
            'SELECT `level`, `coveredFromMessageIndex`, `coveredToMessageIndex` FROM `' . DBAIConversationCompactionNodeModel::getTableName()
            . '` WHERE `aiConversationId` = ? ORDER BY `level`, `coveredFromMessageIndex`',
            [$conversationId]
        ) as $nodeRow) {
            $nodeRanges[] = $nodeRow['level'] . ':' . $nodeRow['coveredFromMessageIndex'] . '-' . $nodeRow['coveredToMessageIndex'];
        }
        return $nodeRanges;
    }

    /** @return string[] */
    protected function collectRanges(AIConversationCompactionNodes $compactionNodes): array
    {
        return array_values(array_map(
            static fn (AIConversationCompactionNode $node): string => $node->level . ':' . $node->coveredFromMessageIndex . '-' . $node->coveredToMessageIndex,
            $compactionNodes->getElements()
        ));
    }

    protected function getMessagesService(): AIConversationMessagesService
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService;
    }
}
