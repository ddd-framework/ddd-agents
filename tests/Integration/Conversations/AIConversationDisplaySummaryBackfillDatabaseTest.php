<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Summaries\AIConversationSummaryBackfillScope;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The selection of the display-summary backfill on both engines: the visible root conversations with owner or
 * assistant text and without a summary, newest first; a rebuild adds the summarized ones but never a title edited by
 * hand; space, account, ids, creation window and limit narrow it. Legacy rows (null columns) are read as they are.
 */
class AIConversationDisplaySummaryBackfillDatabaseTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => 7, 'email' => 'first@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => 8, 'email' => 'second@example.test']);
        $this->insertAgentSpaceRow(['id' => 2, 'accountId' => 7]);
        $this->insertAgentSpaceRow(['id' => 3, 'accountId' => 8]);
        // 10: no summary, text — the candidate; 11: no summary, only a signal row — nothing to summarize
        // 12: summarized by the model; 13: title edited by hand; 14: deleted by the owner; 15: a sub-agent's conversation
        // 16: no summary, space 3, account 8, created long ago
        $this->insertConversationRow(10, 7, 2, null, '2026-12-07 10:00:00');
        $this->insertConversationRow(11, 7, 2, null, '2026-12-07 10:00:00');
        $this->insertConversationRow(12, 7, 2, json_encode(['title' => 'Offers', 'text' => 'About offers', 'coveredUpToMessageIndex' => 1, 'manuallyEdited' => false]), '2026-12-07 10:00:00');
        $this->insertConversationRow(13, 7, 2, json_encode(['title' => 'Mine', 'text' => 'x', 'manuallyEdited' => true]), '2026-12-07 10:00:00');
        $this->insertConversationRow(14, 7, 2, null, '2026-12-07 10:00:00', ['deletedAt' => '2026-12-07 11:00:00']);
        $this->insertConversationRow(15, 7, 2, null, '2026-12-07 10:00:00', ['rootConversationId' => 10]);
        $this->insertConversationRow(16, 8, 3, null, '2026-11-01 10:00:00');
        $this->insertMessageRow(1001, 10, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_USER);
        $this->insertMessageRow(1002, 11, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::ROLE_SYSTEM);
        foreach ([12, 13, 14, 15, 16] as $index => $conversationId) {
            $this->insertMessageRow(1003 + $index, $conversationId, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_ASSISTANT);
        }
    }

    public function testTheDefaultScopeSelectsTheVisibleRootConversationsWithTextAndWithoutASummaryNewestFirst(): void
    {
        self::assertSame([16, 10], $this->findIds(AIConversationSummaryBackfillScope::newInstance()));
    }

    public function testARebuildAddsTheSummarizedConversationsButNeverATitleEditedByHand(): void
    {
        $aIConversationSummaryBackfillScope = AIConversationSummaryBackfillScope::newInstance();
        $aIConversationSummaryBackfillScope->includeConversationsWithSummary = true;

        self::assertSame([16, 12, 10], $this->findIds($aIConversationSummaryBackfillScope));
    }

    public function testTheScopeNarrowsBySpaceAccountIdsWindowAndLimit(): void
    {
        $bySpace = AIConversationSummaryBackfillScope::newInstance();
        $bySpace->agentSpaceId = 2;
        self::assertSame([10], $this->findIds($bySpace));

        $byAccount = AIConversationSummaryBackfillScope::newInstance();
        $byAccount->accountId = 8;
        self::assertSame([16], $this->findIds($byAccount));

        $byIds = AIConversationSummaryBackfillScope::newInstance();
        $byIds->conversationIds = [10, 11, 12];
        self::assertSame([10], $this->findIds($byIds));

        $byWindow = AIConversationSummaryBackfillScope::newInstance();
        $byWindow->createdFrom = DateTime::fromString('2026-12-01 00:00:00');
        $byWindow->createdUntil = DateTime::fromString('2026-12-07 23:00:00');
        self::assertSame([10], $this->findIds($byWindow));

        $byLimit = AIConversationSummaryBackfillScope::newInstance();
        $byLimit->limit = 1;
        self::assertSame([16], $this->findIds($byLimit));
    }

    /** @return int[] */
    protected function findIds(AIConversationSummaryBackfillScope $aIConversationSummaryBackfillScope): array
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = self::getContainer()->get(AIConversationsService::class);
        return $aIConversationsService->findConversationIdsForDisplaySummaryBackfill($aIConversationSummaryBackfillScope);
    }

    /** @param array<string, mixed> $extraColumnValues */
    protected function insertConversationRow(int $conversationId, int $accountId, int $agentSpaceId, ?string $summaryJson, string $created, array $extraColumnValues = []): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'accountId' => $accountId,
            'agentSpaceId' => $agentSpaceId,
            'summary' => $summaryJson,
            'created' => $created,
        ] + $extraColumnValues);
    }

    protected function insertMessageRow(int $messageId, int $conversationId, string $messageType, string $role): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'messageType' => $messageType,
            'role' => $role,
            'message' => 'a row',
        ]);
    }
}
