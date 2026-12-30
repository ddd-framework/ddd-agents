<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Memories;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * The undo of the memories learned from truncated messages on both engines: which memories are closed, which are
 * current again along a chain, and what stays as it is.
 *
 * The conversation: messages 0–9; the test truncates from 5 on.
 */
class MemoriesOfTruncatedMessagesDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 703;

    protected const int AGENT_SPACE_ID = 33;

    protected const int CONVERSATION_ID = 440;

    protected const int OTHER_CONVERSATION_ID = 441;

    protected const int CHILD_CONVERSATION_ID = 442;

    protected const int GRANDCHILD_CONVERSATION_ID = 443;

    protected const int KEPT_INDEX = 1;

    protected const int PRUNED_INDEX = 6;

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'memory@example.test']);
        $this->insertAgentSpaceRow(['id' => self::AGENT_SPACE_ID, 'accountId' => self::ACCOUNT_ID]);
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        AuthService::instance()->setAccount($account);
        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, true);
        foreach ([self::CONVERSATION_ID, self::OTHER_CONVERSATION_ID] as $conversationId) {
            $this->insertConversation($conversationId, null, 9);
        }
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AuthService::instance()->setAccount($this->accountBefore);
    }

    public function testTheTruncationAloneLeavesTheOlderMemoryClosedAndTheUndoOpensIt(): void
    {
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $newMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        $this->supersede($oldMemoryId, $newMemoryId);

        $this->truncate();
        self::assertSame([$newMemoryId], $this->findCurrentMemoryIds(), 'the truncation does not touch memories');

        $truncationUndoResult = $this->undo();

        self::assertSame([$newMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([$oldMemoryId], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([], $truncationUndoResult->duplicateMemoryIds);
        self::assertTrue($truncationUndoResult->hasChanges());
        self::assertSame([$oldMemoryId], $this->findCurrentMemoryIds());
        $oldMemoryRow = $this->findMemoryRow($oldMemoryId);
        self::assertNull($oldMemoryRow['validTo']);
        self::assertNull($oldMemoryRow['invalidatedAt']);
        self::assertNull($oldMemoryRow['supersededByMemoryId']);
        self::assertNull($this->findMemoryRow($newMemoryId)['supersededByMemoryId'], 'closed without a successor');
        self::assertSame(
            ['opens at 8'],
            array_map(static fn (AgentMemory $agentMemory): string => $agentMemory->content, array_values($this->getStore()->findCurrentMemoriesForScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID)->getElements()))
        );

        self::assertFalse($this->undo()->hasChanges(), 'a second call changes nothing');
        self::assertSame([$oldMemoryId], $this->findCurrentMemoryIds());
        self::assertFalse($this->getDatabaseConnection()->isTransactionActive());
    }

    public function testAChainIsFollowedToTheOldestMemoryWhenEveryLaterOneIsPruned(): void
    {
        [$firstMemoryId, $secondMemoryId, $thirdMemoryId] = $this->storeChain(self::KEPT_INDEX, self::PRUNED_INDEX, self::PRUNED_INDEX + 1);
        $this->truncate();

        $truncationUndoResult = $this->undo();

        self::assertSame([$thirdMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([$firstMemoryId], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([$firstMemoryId], $this->findCurrentMemoryIds());
        self::assertSame($thirdMemoryId, (int)$this->findMemoryRow($secondMemoryId)['supersededByMemoryId'], 'history stays');
    }

    public function testOnlyTheMemoryRightBeforeIsOpenWhenItsMessageIsKept(): void
    {
        [$firstMemoryId, $secondMemoryId] = $this->storeChain(self::KEPT_INDEX, self::KEPT_INDEX + 1, self::PRUNED_INDEX);
        $this->truncate();

        self::assertSame([$secondMemoryId], $this->undo()->reopenedMemoryIds);
        self::assertSame([$secondMemoryId], $this->findCurrentMemoryIds());
        self::assertSame($secondMemoryId, (int)$this->findMemoryRow($firstMemoryId)['supersededByMemoryId']);
    }

    public function testAPrunedMemoryAKeptOneReplacedSinceChangesNothing(): void
    {
        $firstMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $secondMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        $thirdMemoryId = $this->storeMemory('opens at 10', self::PRUNED_INDEX, self::OTHER_CONVERSATION_ID);
        $this->supersede($firstMemoryId, $secondMemoryId);
        $this->supersede($secondMemoryId, $thirdMemoryId);
        $this->truncate();

        self::assertFalse($this->undo()->hasChanges());
        self::assertSame([$thirdMemoryId], $this->findCurrentMemoryIds());

        // the message of the last one is pruned later, in its own conversation: the whole chain is undone then
        $this->truncate(self::OTHER_CONVERSATION_ID);
        $truncationUndoResult = $this->undo(self::OTHER_CONVERSATION_ID);
        self::assertSame([$thirdMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([$firstMemoryId], $truncationUndoResult->reopenedMemoryIds, 'never the one of the pruned message between them');
        self::assertSame([$firstMemoryId], $this->findCurrentMemoryIds());
    }

    public function testMemoriesClosedForAnotherReasonStayClosed(): void
    {
        $forgottenMemoryId = $this->storeMemory('has a terrace', self::KEPT_INDEX);
        self::assertNotNull($this->getStore()->invalidateMemory($forgottenMemoryId));
        $replacedByKeptMemoryId = $this->storeMemory('has 2 ovens', self::KEPT_INDEX);
        $keptMemoryId = $this->storeMemory('has 3 ovens', self::KEPT_INDEX + 1);
        $this->supersede($replacedByKeptMemoryId, $keptMemoryId);
        $prunedMemoryId = $this->storeMemory('closed on Mondays', self::PRUNED_INDEX);
        $this->truncate();

        $truncationUndoResult = $this->undo();

        self::assertSame([$prunedMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([$keptMemoryId], $this->findCurrentMemoryIds());

        // reopened, then closed again on purpose: a later call leaves it closed
        self::assertNotNull($this->getStore()->invalidateMemory($keptMemoryId));
        self::assertFalse($this->undo()->hasChanges());
        self::assertSame([], $this->findCurrentMemoryIds());
    }

    public function testAReopenedMemoryForgottenLaterStaysForgotten(): void
    {
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $this->supersede($oldMemoryId, $this->storeMemory('opens at 9', self::PRUNED_INDEX));
        $this->truncate();
        self::assertSame([$oldMemoryId], $this->undo()->reopenedMemoryIds);
        self::assertNotNull($this->getStore()->invalidateMemory($oldMemoryId));

        self::assertFalse($this->undo()->hasChanges());
        self::assertSame([], $this->findCurrentMemoryIds());
    }

    public function testACurrentMemoryWithTheSameContentStaysAndTheCallersTransactionStaysUsable(): void
    {
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $prunedMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        $this->supersede($oldMemoryId, $prunedMemoryId);
        $currentMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX, self::OTHER_CONVERSATION_ID);
        self::assertNotSame($oldMemoryId, $currentMemoryId);
        $this->truncate();
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();

        $truncationUndoResult = $this->undo();

        self::assertSame([$prunedMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([$oldMemoryId], $truncationUndoResult->duplicateMemoryIds);
        self::assertSame(1, $connection->getTransactionNestingLevel());
        self::assertFalse($connection->isRollbackOnly());
        $connection->commit();
        self::assertSame([$currentMemoryId], $this->findCurrentMemoryIds());
        self::assertSame($currentMemoryId, (int)$this->findMemoryRow($oldMemoryId)['supersededByMemoryId']);
        self::assertFalse($this->undo()->hasChanges());
    }

    public function testAMemoryStoredWithTheSameContentInBetweenNeverBreaksTheTransaction(): void
    {
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $this->supersede($oldMemoryId, $this->storeMemory('opens at 9', self::PRUNED_INDEX));
        $currentMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX, self::OTHER_CONVERSATION_ID);
        $this->truncate();
        $memoryStore = new MemoryStoreMissingTheFirstDedupHolder();
        $this->replaceService(AgentMemoryStoreService::class, $memoryStore);
        $connection = $this->getDatabaseConnection();
        $connection->beginTransaction();

        $truncationUndoResult = $this->undo();

        self::assertSame(2, $memoryStore->holderLookupCount, 'the first lookup missed the row, the violation asked again');
        self::assertSame([$oldMemoryId], $truncationUndoResult->duplicateMemoryIds);
        self::assertFalse($connection->isRollbackOnly());
        $connection->commit();
        self::assertSame([$currentMemoryId], $this->findCurrentMemoryIds());
    }

    public function testOfTwoSupersededMemoriesWithTheSameContentTheNewerOneIsOpened(): void
    {
        $prunedMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        $olderMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $this->supersede($olderMemoryId, $prunedMemoryId);
        $newerMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX + 1);
        $this->supersede($newerMemoryId, $prunedMemoryId);
        $this->truncate();

        $truncationUndoResult = $this->undo();

        self::assertSame([$newerMemoryId], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([$olderMemoryId], $truncationUndoResult->duplicateMemoryIds);
        self::assertSame([$newerMemoryId], $this->findCurrentMemoryIds());
        self::assertSame($newerMemoryId, (int)$this->findMemoryRow($olderMemoryId)['supersededByMemoryId']);
    }

    public function testAMemoryEditedByHandCountsAsKept(): void
    {
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $editedMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        $this->supersede($oldMemoryId, $editedMemoryId);
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE `' . DBAgentMemoryModel::getTableName() . '` SET `source` = ? WHERE `id` = ?',
            [AgentMemory::SOURCE_USER_MANUAL, $editedMemoryId]
        );
        $this->truncate();

        self::assertFalse($this->undo()->hasChanges());
        self::assertSame([$editedMemoryId], $this->findCurrentMemoryIds());
    }

    public function testMemoriesOfTheSubAgentsThePrunedMessagesStartedAreUndoneThoseOfOthersStay(): void
    {
        $this->insertConversation(self::CHILD_CONVERSATION_ID, $this->getMessageId(self::CONVERSATION_ID, self::PRUNED_INDEX), 1);
        $this->insertConversation(self::GRANDCHILD_CONVERSATION_ID, $this->getMessageId(self::CHILD_CONVERSATION_ID, 1), 1);
        $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
        $grandchildMemoryId = $this->storeMemory('opens at 9', 0, self::GRANDCHILD_CONVERSATION_ID);
        $this->supersede($oldMemoryId, $grandchildMemoryId);
        $childMemoryId = $this->storeMemory('has 2 ovens', 0, self::CHILD_CONVERSATION_ID);
        $otherMemoryId = $this->storeMemory('has a terrace', self::PRUNED_INDEX, self::OTHER_CONVERSATION_ID);
        $this->truncate();
        $this->truncate(self::OTHER_CONVERSATION_ID);

        $truncationUndoResult = $this->undo();

        self::assertSame([$grandchildMemoryId, $childMemoryId], $truncationUndoResult->retiredMemoryIds);
        self::assertSame([$oldMemoryId], $truncationUndoResult->reopenedMemoryIds);
        self::assertSame([$oldMemoryId, $otherMemoryId], $this->findCurrentMemoryIds(), 'the other conversation is undone by its own call');
    }

    public function testTheMemoriesOfALockedPrivateConversationAreUndoneWithoutTheirText(): void
    {
        $contentCodec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $contentCodec);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = AIConversation::getService()->find(self::CONVERSATION_ID, false);
            $conversation->setContentPrivate(true);
            $conversation->updatePartialIgnoringRights('contextRetentionSettings');
            $oldMemoryId = $this->storeMemory('opens at 8', self::KEPT_INDEX);
            $newMemoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
            $this->supersede($oldMemoryId, $newMemoryId);
            $storedContent = $this->findMemoryRow($oldMemoryId)['content'];
            self::assertStringNotContainsString('opens', (string)$storedContent, 'encoded');
            $contentCodec->lockedConversationIds = [self::CONVERSATION_ID];
            $this->truncate();

            $truncationUndoResult = $this->undo();

            self::assertSame([$newMemoryId], $truncationUndoResult->retiredMemoryIds);
            self::assertSame([$oldMemoryId], $truncationUndoResult->reopenedMemoryIds);
            self::assertSame($storedContent, $this->findMemoryRow($oldMemoryId)['content']);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function testWithoutTheStoreTheTableOrATruncationNothingHappens(): void
    {
        $memoryId = $this->storeMemory('opens at 9', self::PRUNED_INDEX);
        self::assertFalse($this->undo()->hasChanges(), 'nothing is truncated');
        self::assertFalse($this->getStore()->undoMemoriesOfTruncatedMessages(AIConversation::newInstance())->hasChanges(), 'unsaved');
        $this->truncate();

        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, false);
        self::assertFalse($this->undo()->hasChanges(), 'memory is off');
        Config::overrideSettingForTest(AgentMemoriesService::CONFIG_MEMORY_STORE_ENABLED, true);

        $connection = $this->getDatabaseConnection();
        $quotedTableName = $this->getSqlDialect()->quote(DBAgentMemoryModel::getTableName());
        $quotedOtherName = $this->getSqlDialect()->quote('MemoriesMovedAway');
        $connection->executeStatement("ALTER TABLE {$quotedTableName} RENAME TO {$quotedOtherName}");
        try {
            $connection->beginTransaction();
            self::assertFalse($this->undo()->hasChanges(), 'the host created no memory table');
            self::assertSame(1, (int)$connection->fetchOne('SELECT 1'), 'the caller\'s transaction works on');
            $connection->commit();
        } finally {
            $connection->executeStatement("ALTER TABLE {$quotedOtherName} RENAME TO {$quotedTableName}");
        }
        self::assertSame([$memoryId], $this->findCurrentMemoryIds());
    }

    /** @return int[] the ids of three memories, each superseded by the next */
    protected function storeChain(int $firstMessageIndex, int $secondMessageIndex, int $thirdMessageIndex): array
    {
        $firstMemoryId = $this->storeMemory('opens at 8', $firstMessageIndex);
        $secondMemoryId = $this->storeMemory('opens at 9', $secondMessageIndex);
        $this->supersede($firstMemoryId, $secondMemoryId);
        $thirdMemoryId = $this->storeMemory('opens at 10', $thirdMessageIndex);
        $this->supersede($secondMemoryId, $thirdMemoryId);
        return [$firstMemoryId, $secondMemoryId, $thirdMemoryId];
    }

    protected function storeMemory(string $content, int $messageIndex, int $conversationId = self::CONVERSATION_ID): int
    {
        $agentMemory = AgentMemory::buildStated($content, AgentMemory::MEMORY_TYPE_FACT, null);
        $agentMemory->anchorToScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID);
        $agentMemory->sourceMessageId = $this->getMessageId($conversationId, $messageIndex);
        return (int)$this->getStore()->persistMemory($agentMemory)->id;
    }

    protected function supersede(int $memoryId, int $successorId): void
    {
        self::assertSame(1, $this->getStore()->closeValidityWindow($memoryId, $successorId, new DateTime('now')));
    }

    protected function truncate(int $conversationId = self::CONVERSATION_ID): void
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        self::assertGreaterThan(0, $aIConversationMessagesService->truncateFrom($this->buildConversation($conversationId), 5));
    }

    protected function undo(int $conversationId = self::CONVERSATION_ID): \DDD\Domain\AI\Entities\Conversations\Memories\AgentMemoriesTruncationUndoResult
    {
        return $this->getStore()->undoMemoriesOfTruncatedMessages($this->buildConversation($conversationId));
    }

    protected function buildConversation(int $conversationId): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = $conversationId;
        return $conversation;
    }

    /** @return int[] */
    protected function findCurrentMemoryIds(): array
    {
        return array_map('intval', $this->getDatabaseConnection()->fetchFirstColumn(
            'SELECT `id` FROM `' . DBAgentMemoryModel::getTableName() . '` WHERE `validTo` IS NULL AND `invalidatedAt` IS NULL ORDER BY `id`'
        ));
    }

    /** @return array<string, mixed> */
    protected function findMemoryRow(int $memoryId): array
    {
        return $this->findStoredRow(DBAgentMemoryModel::getTableName(), $memoryId);
    }

    protected function insertConversation(int $conversationId, ?int $delegatedFromMessageId, int $lastMessageIndex): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'accountId' => self::ACCOUNT_ID,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'delegatedFromMessageId' => $delegatedFromMessageId,
        ]);
        for ($index = 0; $index <= $lastMessageIndex; $index++) {
            $this->insertRow(DBAIConversationMessageModel::getTableName(), [
                'id' => $this->getMessageId($conversationId, $index),
                'aiConversationId' => $conversationId,
                'indexInConversation' => $index,
                'role' => AIConversationMessage::ROLE_USER,
                'authorType' => AIConversationMessage::AUTHOR_USER,
                'messageType' => AIConversationMessage::MESSAGE_TEXT,
                'message' => 'text of message ' . $index,
                'costInUSD' => 0.0,
            ]);
        }
    }

    protected function getMessageId(int $conversationId, int $index): int
    {
        return $conversationId * 100 + $index;
    }

    protected function getStore(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }
}
