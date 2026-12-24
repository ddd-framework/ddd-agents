<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * On both engines: an admin stamp a working state stored before 3.28.0 is never read and leaves the column with the
 * next working-state write; a write never stores one.
 */
class AdminStampLeavesTheStoredWorkingStateDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 120;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheCleanupRemovesOnlyTheRetiredKeysWindowByWindowAndCanRunAgain(): void
    {
        $environment = AIConversationsService::currentEnvironment();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 201, 'agentWorkingState' => json_encode([
            'environment' => $environment, 'platformWrittenOwnerMessageIndexes' => [1], 'adminOperatedOwnerMessages' => ['1' => ['messageId' => 11, 'adminAccountId' => 9]],
        ])]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 202, 'agentWorkingState' => json_encode([
            'environment' => $environment, 'otherAccountWrittenOwnerMessageIndexes' => [3],
        ])]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 203, 'agentWorkingState' => json_encode(['environment' => $environment])]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 204, 'agentWorkingState' => null]);
        // a conversation created by a full entity write carries the retired keys as JSON null: no value, not counted
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 205, 'agentWorkingState' => json_encode([
            'environment' => $environment, 'adminOperatedOwnerMessages' => null, 'otherAccountWrittenOwnerMessageIndexes' => null,
        ])]);
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();

        self::assertSame(2, $aIConversationsService->countConversationsHoldingRetiredWorkingStateKeys(1, 300));
        self::assertSame(1, $aIConversationsService->removeRetiredWorkingStateKeysInIdWindow(201, 201), 'one window');
        self::assertSame(1, $aIConversationsService->countConversationsHoldingRetiredWorkingStateKeys(1, 300));
        self::assertSame(1, $aIConversationsService->removeRetiredWorkingStateKeysInIdWindow(202, 300));
        self::assertSame(0, $aIConversationsService->removeRetiredWorkingStateKeysInIdWindow(1, 300), 'a second run changes nothing');
        self::assertSame(0, $aIConversationsService->countConversationsHoldingRetiredWorkingStateKeys(1, 300));

        $firstState = $this->readStoredWorkingState(201);
        self::assertSame(['environment' => $environment, 'platformWrittenOwnerMessageIndexes' => [1]], $firstState, 'every other key is kept');
        self::assertSame(['environment' => $environment], $this->readStoredWorkingState(202));
        self::assertSame(['environment' => $environment], $this->readStoredWorkingState(203));
    }

    public function testAStoredStampIsIgnoredAndDeletedByTheNextWrite(): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::CONVERSATION_ID,
            'agentWorkingState' => json_encode([
                'environment' => AIConversationsService::currentEnvironment(),
                'platformWrittenOwnerMessageIndexes' => [2],
                'adminOperatedOwnerMessages' => ['3' => ['messageId' => 103, 'adminAccountId' => 9]],
            ]),
        ]);
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = AIConversation::getService();
        $conversation = $aIConversationsService->find(self::CONVERSATION_ID, false);
        self::assertInstanceOf(AIConversation::class, $conversation);
        self::assertNull($conversation->getAgentWorkingState()?->findAdminAccountIdOfOwnerMessage(3, 103), 'never read');

        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, 9);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageWrittenByPlatform(5);
        $aIConversationsService->persistAgentWorkingStateSlice($conversation, 'platformWrittenOwnerMessageIndexes');

        $storedWorkingState = $this->readStoredWorkingState(self::CONVERSATION_ID);
        self::assertSame([2, 5], $storedWorkingState['platformWrittenOwnerMessageIndexes']);
        self::assertArrayNotHasKey('adminOperatedOwnerMessages', $storedWorkingState, 'the old stamp left the column, the new one never came in');
    }

    /** @return array<string, mixed> */
    protected function readStoredWorkingState(int $conversationId): array
    {
        $sqlDialect = $this->getSqlDialect();
        $storedJson = (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $sqlDialect->quote('agentWorkingState') . ' FROM ' . $sqlDialect->quote(DBAIConversationModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$conversationId]
        );
        $storedWorkingState = json_decode($storedJson, true);
        ksort($storedWorkingState);
        return $storedWorkingState;
    }
}
