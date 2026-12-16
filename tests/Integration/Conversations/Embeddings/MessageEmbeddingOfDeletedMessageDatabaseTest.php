<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Embeddings;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Services\Conversations\AIConversationMessageEmbeddingsService;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * A queued embedding whose message was deleted before it ran ({@see AIConversationMessageEmbeddingsService::createEmbeddingForMessage()}):
 * the row's foreign key refuses the write on both engines; the service skips the message quietly (false, no row, no
 * exception), while a message that still exists gets its row.
 */
class MessageEmbeddingOfDeletedMessageDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 10;
    protected const int CONVERSATION_ID = 1;
    protected const int MESSAGE_ID = 101;

    protected TextEmbeddingsServiceWithFixedVector $textEmbeddingsService;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->textEmbeddingsService = new TextEmbeddingsServiceWithFixedVector();
        $this->replaceService(AITextEmbeddingsService::class, $this->textEmbeddingsService);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'accountId' => self::ACCOUNT_ID]);
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => self::MESSAGE_ID,
            'aiConversationId' => self::CONVERSATION_ID,
            'indexInConversation' => 0,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => 'what the owner asked for',
        ]);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAMessageDeletedBeforeItsEmbeddingIsWrittenIsSkippedWithoutAnError(): void
    {
        $loadedMessage = $this->buildLoadedMessage();
        // the delete lands while the queued embedding waits for its vector
        $this->getDatabaseConnection()->executeStatement(
            'DELETE FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE id = ?',
            [self::MESSAGE_ID]
        );

        $rowWritten = $this->getMessageEmbeddingsService()->createEmbeddingForMessage($loadedMessage);

        self::assertFalse($rowWritten);
        self::assertSame(1, $this->textEmbeddingsService->embeddedTextCount, 'the vector was generated before the write failed');
        self::assertSame(0, $this->countMessageEmbeddingRows());
    }

    public function testAMessageThatStillExistsGetsItsRow(): void
    {
        self::assertTrue($this->getMessageEmbeddingsService()->createEmbeddingForMessage($this->buildLoadedMessage()));
        self::assertSame(1, $this->countMessageEmbeddingRows());
    }

    /** The message as the handler loaded it before the delete. */
    protected function buildLoadedMessage(): AIConversationMessage
    {
        $loadedMessage = new AIConversationMessage();
        $loadedMessage->id = self::MESSAGE_ID;
        $loadedMessage->aiConversationId = self::CONVERSATION_ID;
        $loadedMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $loadedMessage->role = AIConversationMessage::ROLE_USER;
        $loadedMessage->message = 'what the owner asked for';
        return $loadedMessage;
    }

    protected function getMessageEmbeddingsService(): AIConversationMessageEmbeddingsService
    {
        /** @var AIConversationMessageEmbeddingsService $messageEmbeddingsService */
        $messageEmbeddingsService = DDDService::instance()->getService(AIConversationMessageEmbeddingsService::class);
        return $messageEmbeddingsService;
    }

    protected function countMessageEmbeddingRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageEmbeddingModel::getTableName())
        );
    }
}
