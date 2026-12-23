<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The keyword leg of the search across conversations reads through its scope, not through every row of the table
 * that holds a word of the query ({@see DBAIConversationMessages::buildKeywordSearchMessageIdsQueryBuilder()},
 * {@see DBAIConversationMessages::switchKeywordSearchToFulltextIndexWhenScopeIsLarge()}).
 *
 * Another account owns many messages that hold the frequent words of the query. Through the scope the search finds
 * the same messages in the same order as through the full-text index (the form it falls back to for a scope larger
 * than the setting), the message holding every word first, and never a message outside the scope: another account's,
 * an eval run's, a sub-agent's, a deleted conversation's.
 *
 * The rows read are counted on MariaDB (`Rows_read` of the session), a number that does not depend on the speed
 * of the machine. PostgreSQL's planner chooses between the word index and the scope by its statistics; the package
 * does not steer it, so there the results are checked, not the rows read.
 */
class KeywordSearchReadsThroughItsScopeDatabaseTest extends DatabaseTestCase
{
    protected const int SEARCHING_ACCOUNT_ID = 10;
    protected const int OTHER_ACCOUNT_ID = 20;

    protected const int OWN_CONVERSATION_ID = 1;
    protected const int OTHER_ACCOUNT_CONVERSATION_ID = 2;
    protected const int EVAL_RUN_CONVERSATION_ID = 3;
    protected const int DELETED_CONVERSATION_ID = 4;
    protected const int SUB_AGENT_CONVERSATION_ID = 5;

    /** Messages of the other account that hold the frequent words of the query */
    protected const int OTHER_ACCOUNT_MATCHING_MESSAGES = 1500;

    protected const int EVERY_WORD_MESSAGE_ID = 101;
    protected const int TWO_WORDS_MESSAGE_ID = 102;
    protected const int ONE_WORD_MESSAGE_ID = 103;
    protected const int OTHER_WORD_MESSAGE_ID = 104;

    protected const string QUERY = 'Website Farben ändern';

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::SEARCHING_ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::OTHER_ACCOUNT_ID, 'email' => 'other-owner@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::OWN_CONVERSATION_ID, 'accountId' => self::SEARCHING_ACCOUNT_ID]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::OTHER_ACCOUNT_CONVERSATION_ID, 'accountId' => self::OTHER_ACCOUNT_ID]);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::EVAL_RUN_CONVERSATION_ID,
            'accountId' => self::SEARCHING_ACCOUNT_ID,
            'runSettings' => '{"evalRun": true}',
        ]);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::DELETED_CONVERSATION_ID,
            'accountId' => self::SEARCHING_ACCOUNT_ID,
            'deletedAt' => '2026-01-01 00:00:00',
        ]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::SUB_AGENT_CONVERSATION_ID, 'accountId' => self::SEARCHING_ACCOUNT_ID]);

        $this->insertMessage(self::EVERY_WORD_MESSAGE_ID, self::OWN_CONVERSATION_ID, 0, 'Can we change the colours of the website? Farben der Website ändern');
        $this->insertMessage(self::TWO_WORDS_MESSAGE_ID, self::OWN_CONVERSATION_ID, 1, 'Die Farben der Website gefallen mir');
        $this->insertMessage(self::ONE_WORD_MESSAGE_ID, self::OWN_CONVERSATION_ID, 2, 'The website loads quickly now');
        $this->insertMessage(self::OTHER_WORD_MESSAGE_ID, self::OWN_CONVERSATION_ID, 3, 'Bitte die Öffnungszeiten ändern');
        for ($index = 4; $index < 40; $index++) {
            $this->insertMessage(100 + $index + 1, self::OWN_CONVERSATION_ID, $index, "Plain message number $index about the newsletter");
        }
        $this->insertMessage(301, self::EVAL_RUN_CONVERSATION_ID, 0, 'Website Farben ändern in an eval run');
        $this->insertMessage(401, self::DELETED_CONVERSATION_ID, 0, 'Website Farben ändern in a deleted conversation');
        $this->insertMessage(501, self::SUB_AGENT_CONVERSATION_ID, 0, 'Website Farben ändern found by a sub-agent');
        // the sub-agent's conversation was started from a message of the own conversation
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $this->getSqlDialect()->quote(DBAIConversationModel::getTableName())
            . ' SET ' . $this->getSqlDialect()->quote('delegatedFromMessageId') . ' = ? WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [self::ONE_WORD_MESSAGE_ID, self::SUB_AGENT_CONVERSATION_ID]
        );
        $this->insertMessagesOfOtherAccount();
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheMessageHoldingEveryWordComesFirstAndNothingOutsideTheScopeIsFound(): void
    {
        $foundMessageIds = $this->getMessageIdsInOrder($this->findByKeywordAcrossConversationsOfSearchingAccount());

        self::assertSame(self::EVERY_WORD_MESSAGE_ID, $foundMessageIds[0] ?? null, 'the message holding every word of the query first');
        self::assertSame(
            [self::EVERY_WORD_MESSAGE_ID, self::TWO_WORDS_MESSAGE_ID, self::ONE_WORD_MESSAGE_ID, self::OTHER_WORD_MESSAGE_ID],
            $this->getSortedMessageIds($foundMessageIds),
            'the own dialogue only: no message of another account, an eval run, a deleted or a sub-agent conversation'
        );
    }

    public function testTheScopeAndTheFulltextIndexFindTheSameMessagesInTheSameOrder(): void
    {
        $foundThroughTheScope = $this->getMessageIdsInOrder($this->findByKeywordAcrossConversationsOfSearchingAccount());
        Config::overrideSettingForTest(DBAIConversationMessages::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING, 1);
        $foundThroughTheFulltextIndex = $this->getMessageIdsInOrder($this->findByKeywordAcrossConversationsOfSearchingAccount());

        self::assertSame($foundThroughTheFulltextIndex, $foundThroughTheScope);
        self::assertCount(4, $foundThroughTheScope);
    }

    public function testAScopeLargerThanTheSettingReadsThroughTheFulltextIndex(): void
    {
        $messagesRepo = new DBAIConversationMessages();

        self::assertFalse(
            $messagesRepo->switchKeywordSearchToFulltextIndexWhenScopeIsLarge($this->buildKeywordSearchOfSearchingAccount()),
            'a scope of a few messages is read through the scope'
        );
        Config::overrideSettingForTest(DBAIConversationMessages::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING, 10);
        self::assertSame(
            !$this->isPostgres(),
            $messagesRepo->switchKeywordSearchToFulltextIndexWhenScopeIsLarge($this->buildKeywordSearchOfSearchingAccount()),
            'MariaDB: forty messages are more than ten; PostgreSQL: its planner chooses, nothing is switched'
        );
        self::assertSame(10, $messagesRepo->getKeywordSearchScopeScanMaxMessages());
    }

    public function testTheSearchReadsTheRowsOfItsScopeNotEveryMatchOfTheTable(): void
    {
        if ($this->isPostgres()) {
            self::assertCount(4, $this->getMessageIdsInOrder($this->findByKeywordAcrossConversationsOfSearchingAccount()));
            return;
        }
        $rowsReadThroughTheScope = $this->countRowsReadBy(function (): void {
            $this->findByKeywordAcrossConversationsOfSearchingAccount();
        });
        Config::overrideSettingForTest(DBAIConversationMessages::KEYWORD_SEARCH_SCOPE_SCAN_MAX_MESSAGES_SETTING, 1);
        $rowsReadThroughTheFulltextIndex = $this->countRowsReadBy(function (): void {
            $this->findByKeywordAcrossConversationsOfSearchingAccount();
        });

        self::assertGreaterThanOrEqual(
            self::OTHER_ACCOUNT_MATCHING_MESSAGES,
            $rowsReadThroughTheFulltextIndex,
            'through the full-text index every matching row of the table is read, the other account\'s too'
        );
        self::assertLessThan(
            self::OTHER_ACCOUNT_MATCHING_MESSAGES / 3,
            $rowsReadThroughTheScope,
            'through the scope the rows of the own conversations are read (and the conversations themselves)'
        );
    }

    public function testTheSearchWithinOneConversationReadsThroughTheConversation(): void
    {
        $foundMessages = (new DBAIConversationMessages())->findByKeyword(self::QUERY, self::OWN_CONVERSATION_ID, 10);

        self::assertSame(self::EVERY_WORD_MESSAGE_ID, $this->getMessageIdsInOrder($foundMessages)[0] ?? null);
        self::assertCount(4, $this->getMessageIdsInOrder($foundMessages));
    }

    protected function findByKeywordAcrossConversationsOfSearchingAccount(): ?AIConversationMessages
    {
        return (new DBAIConversationMessages())->findByKeywordAcrossConversations($this->buildSearchingAccount(), self::QUERY, 80);
    }

    protected function buildKeywordSearchOfSearchingAccount(): \DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder
    {
        return (new DBAIConversationMessages())->buildKeywordSearchMessageIdsQueryBuilderForConversationsOfAccount($this->buildSearchingAccount(), self::QUERY, 80);
    }

    protected function buildSearchingAccount(): Account
    {
        $searchingAccount = new Account();
        $searchingAccount->id = self::SEARCHING_ACCOUNT_ID;
        return $searchingAccount;
    }

    /** MariaDB: the rows the storage engine read for `$search` in this session (`Rows_read` of the session) */
    protected function countRowsReadBy(callable $search): int
    {
        $rowsReadBefore = $this->readRowsReadOfSession();
        $search();
        return $this->readRowsReadOfSession() - $rowsReadBefore;
    }

    protected function readRowsReadOfSession(): int
    {
        $rowsRead = 0;
        foreach ($this->getDatabaseConnection()->fetchAllNumeric("SHOW SESSION STATUS LIKE 'Rows_read'") as $statusRow) {
            $rowsRead += (int)$statusRow[1];
        }
        return $rowsRead;
    }

    protected function insertMessagesOfOtherAccount(): void
    {
        $sqlDialect = $this->getSqlDialect();
        $columnNames = ['id', 'aiConversationId', 'indexInConversation', 'role', 'authorType', 'messageType', 'message'];
        $quotedColumnNames = [];
        foreach ($columnNames as $columnName) {
            $quotedColumnNames[] = $sqlDialect->quote($columnName);
        }
        $rowPlaceholders = '(' . implode(', ', array_fill(0, count($columnNames), '?')) . ')';
        $rowsPerStatement = 500;
        for ($firstIndex = 0; $firstIndex < self::OTHER_ACCOUNT_MATCHING_MESSAGES; $firstIndex += $rowsPerStatement) {
            $values = [];
            $rowCount = min($rowsPerStatement, self::OTHER_ACCOUNT_MATCHING_MESSAGES - $firstIndex);
            for ($index = $firstIndex; $index < $firstIndex + $rowCount; $index++) {
                array_push(
                    $values,
                    10000 + $index,
                    self::OTHER_ACCOUNT_CONVERSATION_ID,
                    $index,
                    AIConversationMessage::ROLE_USER,
                    AIConversationMessage::AUTHOR_USER,
                    AIConversationMessage::MESSAGE_TEXT,
                    "The website of shop $index needs new Farben, please ändern the header"
                );
            }
            $this->getDatabaseConnection()->executeStatement(
                'INSERT INTO ' . $sqlDialect->quote(DBAIConversationMessageModel::getTableName()) . ' (' . implode(', ', $quotedColumnNames)
                . ') VALUES ' . implode(', ', array_fill(0, $rowCount, $rowPlaceholders)),
                $values
            );
        }
    }

    protected function insertMessage(int $messageId, int $conversationId, int $indexInConversation, string $messageText): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => $messageText,
        ]);
    }

    /** @return int[] The ids of the found messages in the order the search returned them */
    protected function getMessageIdsInOrder(?AIConversationMessages $foundMessages): array
    {
        $messageIds = [];
        foreach ($foundMessages?->getElements() ?? [] as $foundMessage) {
            $messageIds[] = (int)$foundMessage->id;
        }
        return $messageIds;
    }

    /**
     * @param int[] $messageIds
     * @return int[] smallest first
     */
    protected function getSortedMessageIds(array $messageIds): array
    {
        sort($messageIds);
        return $messageIds;
    }
}
