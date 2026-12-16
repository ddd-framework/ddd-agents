<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\MessageHandlers;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\MessageHandlers\AIConversationCompactionHandler;
use DDD\Domain\AI\MessageHandlers\AIConversationCompactionMessage;
use DDD\Domain\AI\MessageHandlers\AIConversationFinalizeHandler;
use DDD\Domain\AI\MessageHandlers\AIConversationFinalizeMessage;
use DDD\Domain\AI\MessageHandlers\AIConversationMessageEmbeddingHandler;
use DDD\Domain\AI\MessageHandlers\AIConversationMessageEmbeddingMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Services\Texts\Embeddings\AITextEmbeddingsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\Embeddings\TextEmbeddingsServiceWithFixedVector;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\Ring\RecordingLoggerDouble;
use Psr\Log\LogLevel;

/**
 * A queued job whose row was deleted after it was queued is no error: the embedding, compaction and finalize workers
 * skip a row they cannot load, and the embedding worker skips a message deleted while its vector was generated (the
 * write the foreign key refuses), on both engines. Nothing is logged at error level.
 */
class HandlersSkipDeletedRowsDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 10;
    protected const int CONVERSATION_ID = 1;
    protected const int MESSAGE_ID = 101;
    protected const int MISSING_ID = 999;

    protected TextEmbeddingsServiceWithFixedVector $textEmbeddingsService;

    protected RecordingLoggerDouble $recordingLogger;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->textEmbeddingsService = new TextEmbeddingsServiceWithFixedVector();
        $this->replaceService(AITextEmbeddingsService::class, $this->textEmbeddingsService);
        $this->recordingLogger = new RecordingLoggerDouble();
        static::getContainer()->set('logger', $this->recordingLogger);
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

    public function testTheEmbeddingWorkerSkipsAMessageDeletedBeforeTheJobRan(): void
    {
        (new AIConversationMessageEmbeddingHandler(null, $this->recordingLogger))(new AIConversationMessageEmbeddingMessage(self::MISSING_ID));

        self::assertSame(0, $this->textEmbeddingsService->embeddedTextCount);
        self::assertSame([], $this->findErrorRecords());
    }

    public function testTheEmbeddingWorkerSkipsAMessageDeletedWhileItsVectorWasGenerated(): void
    {
        $this->textEmbeddingsService->messageIdDeletedWhileEmbedding = self::MESSAGE_ID;

        (new AIConversationMessageEmbeddingHandler(null, $this->recordingLogger))(new AIConversationMessageEmbeddingMessage(self::MESSAGE_ID));

        self::assertSame(1, $this->textEmbeddingsService->embeddedTextCount, 'the vector was generated, the write was refused');
        self::assertSame(0, $this->countMessageEmbeddingRows());
        self::assertSame([], $this->findErrorRecords());
    }

    public function testTheEmbeddingWorkerWritesTheRowOfAMessageThatStillExists(): void
    {
        (new AIConversationMessageEmbeddingHandler(null, $this->recordingLogger))(new AIConversationMessageEmbeddingMessage(self::MESSAGE_ID));

        self::assertSame(1, $this->countMessageEmbeddingRows());
        self::assertSame([], $this->findErrorRecords());
    }

    public function testTheCompactionAndFinalizeWorkersSkipAConversationDeletedBeforeTheJobRan(): void
    {
        (new AIConversationCompactionHandler(null, $this->recordingLogger))(new AIConversationCompactionMessage(self::MISSING_ID));
        (new AIConversationFinalizeHandler(null, $this->recordingLogger))(new AIConversationFinalizeMessage(self::MISSING_ID));

        self::assertSame([], $this->findErrorRecords());
    }

    /** @return string[] The messages logged at error level or above */
    protected function findErrorRecords(): array
    {
        $errorMessages = [];
        foreach ($this->recordingLogger->records as $record) {
            if (in_array($record['level'], [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY], true)) {
                $errorMessages[] = $record['message'];
            }
        }
        return $errorMessages;
    }

    protected function countMessageEmbeddingRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageEmbeddingModel::getTableName())
        );
    }
}
