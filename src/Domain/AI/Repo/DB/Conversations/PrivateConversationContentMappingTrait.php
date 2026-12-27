<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\DB\Conversations;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentField;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The content columns of a DB repository of the package pass the content codec of private conversations on every write
 * and read through the entity mapping ({@see AIConversationContentFields}): after the mapping wrote the model, every
 * content column of a private conversation is encoded on it; before the model is read into the entity, every encoded
 * value is decoded for the read and put back afterwards (the model itself keeps the stored form). A value of a locked
 * conversation is read in its stored form (never in plain text) and cannot be written.
 *
 * A repository without its own `mapToRepository()` / `mapToEntity()` uses
 * {@see PrivateConversationContentMappingOverridesTrait}; one with its own calls
 * {@see encodePrivateContentOfOrmInstance()} after its `parent::mapToRepository()` and wraps its `parent::mapToEntity()`
 * in {@see decodePrivateContentOfOrmInstanceForRead()} / {@see restoreStoredContentOfOrmInstance()}.
 */
trait PrivateConversationContentMappingTrait
{
    /**
     * Encodes the content columns of the model just mapped from `$entity` when its conversation is private.
     *
     * @throws AIConversationContentLockedException the conversation is private and locked
     */
    protected function encodePrivateContentOfOrmInstance(?DefaultObject $entity = null): void
    {
        $contentFields = $this->findContentFieldsOfOrmInstance();
        if ($contentFields === []) {
            return;
        }
        $conversation = $this->findConversationOfOrmInstance($entity);
        if ($conversation === null) {
            return;
        }
        $aiConversationContentCodecService = $this->getContentCodecServiceOfMapping();
        try {
            $isContentPrivate = $aiConversationContentCodecService->isConversationContentPrivate($conversation);
        } catch (Throwable) {
            // the setting could not be read: without the database the row is not written either
            return;
        }
        if (!$isContentPrivate) {
            return;
        }
        foreach ($contentFields as $aiConversationContentField) {
            $columnName = $aiConversationContentField->columnName;
            if (!isset($this->ormInstance->$columnName)) {
                continue;
            }
            $this->ormInstance->$columnName = $this->encodeContentValueOfColumn($aiConversationContentCodecService, $conversation, $this->ormInstance->$columnName, $aiConversationContentField);
        }
    }

    /**
     * Decodes the encoded values of the model's content columns for the read into the entity; returns the stored
     * values to put back with {@see restoreStoredContentOfOrmInstance()}. A locked conversation keeps the stored form.
     *
     * @return array<string, mixed> the stored value of every column that was decoded, by column
     */
    protected function decodePrivateContentOfOrmInstanceForRead(): array
    {
        $storedValuesByColumn = [];
        $contentFields = $this->findContentFieldsOfOrmInstance();
        if ($contentFields === []) {
            return $storedValuesByColumn;
        }
        $aiConversationContentCodecService = null;
        foreach ($contentFields as $aiConversationContentField) {
            $columnName = $aiConversationContentField->columnName;
            $storedValue = $this->ormInstance->$columnName ?? null;
            if ($storedValue === null || !str_contains((string)json_encode($storedValue), AIConversationContentCodecService::STORED_FORM_PREFIX)) {
                continue;
            }
            $conversationId = $this->findConversationIdOfOrmInstance();
            if ($conversationId === null) {
                continue;
            }
            $aiConversationContentCodecService ??= $this->getContentCodecServiceOfMapping();
            try {
                $decodedValue = is_string($storedValue)
                    ? ($aiConversationContentField->isJsonDocument
                        ? $aiConversationContentCodecService->decodeJsonDocument($conversationId, $storedValue, $aiConversationContentField->name)
                        : $aiConversationContentCodecService->decodeText($conversationId, $storedValue, $aiConversationContentField->name))
                    : $aiConversationContentCodecService->decodeJsonContent($conversationId, json_decode((string)json_encode($storedValue), true), $aiConversationContentField->name);
            } catch (AIConversationContentLockedException) {
                // locked: the entity carries the stored form, never a plain text
                continue;
            }
            $storedValuesByColumn[$columnName] = $storedValue;
            $this->ormInstance->$columnName = $decodedValue;
        }
        return $storedValuesByColumn;
    }

    /**
     * Puts the stored values back on the model after the read ({@see decodePrivateContentOfOrmInstanceForRead()}).
     *
     * @param array<string, mixed> $storedValuesByColumn
     */
    protected function restoreStoredContentOfOrmInstance(array $storedValuesByColumn): void
    {
        foreach ($storedValuesByColumn as $columnName => $storedValue) {
            $this->ormInstance->$columnName = $storedValue;
        }
    }

    /** @return AIConversationContentField[] The content columns of this repository's model */
    protected function findContentFieldsOfOrmInstance(): array
    {
        if (!isset($this->ormInstance)) {
            return [];
        }
        $contentFields = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            if (is_a($this->ormInstance, $aiConversationContentField->modelClassName)) {
                $contentFields[] = $aiConversationContentField;
            }
        }
        return $contentFields;
    }

    /**
     * The conversation of the model's row: the entity itself for a conversation (its setting is loaded), else the id
     * in the row's conversation column, for a memory the conversation of its source message.
     */
    protected function findConversationOfOrmInstance(?DefaultObject $entity): AIConversation|int|null
    {
        if ($entity instanceof AIConversation) {
            return $entity;
        }
        return $this->findConversationIdOfOrmInstance();
    }

    protected function findConversationIdOfOrmInstance(): ?int
    {
        foreach ($this->findContentFieldsOfOrmInstance() as $aiConversationContentField) {
            $conversationIdColumnName = $aiConversationContentField->conversationIdColumnName;
            if ($conversationIdColumnName !== null) {
                $conversationId = $this->ormInstance->$conversationIdColumnName ?? null;
                return $conversationId !== null ? (int)$conversationId : null;
            }
        }
        // a memory names its source message
        $sourceMessageId = $this->ormInstance->sourceMessageId ?? null;
        if ($sourceMessageId === null) {
            return null;
        }
        $conversationId = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `aiConversationId` FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `id` = :sourceMessageId',
            ['sourceMessageId' => (int)$sourceMessageId]
        );
        return $conversationId !== false && $conversationId !== null ? (int)$conversationId : null;
    }

    /**
     * @throws AIConversationContentLockedException
     */
    protected function encodeContentValueOfColumn(
        AIConversationContentCodecService $aiConversationContentCodecService,
        AIConversation|int $conversation,
        mixed $value,
        AIConversationContentField $aiConversationContentField
    ): mixed {
        if (is_string($value)) {
            return $aiConversationContentField->isJsonDocument
                ? $aiConversationContentCodecService->encodeJsonDocument($conversation, $value, $aiConversationContentField->name)
                : $aiConversationContentCodecService->encodeText($conversation, $value, $aiConversationContentField->name);
        }
        if (is_array($value) || is_object($value)) {
            return $aiConversationContentCodecService->encodeJsonContent($conversation, json_decode((string)json_encode($value), true), $aiConversationContentField->name);
        }
        return $value;
    }

    protected function getContentCodecServiceOfMapping(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }
}
