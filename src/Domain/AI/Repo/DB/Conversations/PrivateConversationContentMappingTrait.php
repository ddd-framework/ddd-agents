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
use DDD\Infrastructure\Exceptions\InternalErrorException;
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
        // only a column the write carries is encoded; a write without one needs no conversation
        $writtenContentFields = array_filter(
            $contentFields,
            [$this, 'isContentFieldWrittenByOrmInstance']
        );
        if ($writtenContentFields === []) {
            return;
        }
        $aiConversationContentCodecService = $this->getContentCodecServiceOfMapping();
        if (!$aiConversationContentCodecService->isPrivateContentInUse() && !($entity instanceof AIConversation && $entity->isContentPrivate())) {
            // no application codec: nothing can be stored privately, no setting is read
            return;
        }
        $conversation = $this->findConversationOfOrmInstance($entity);
        if ($conversation === null) {
            // a row that belongs to no conversation (no conversation column value, a memory without source message)
            return;
        }
        try {
            // a content privacy change that runs for the conversation decides, not the application's answer
            $isContentPrivate = $aiConversationContentCodecService->resolveContentPrivacyOfConversation($conversation);
        } catch (Throwable $throwable) {
            // fail closed: a text whose conversation's setting cannot be read is not written
            throw new InternalErrorException('The privacy setting of the conversation of a ' . static::class . ' row could not be read; the content is not written: ' . $throwable::class);
        }
        if (!$isContentPrivate) {
            return;
        }
        // a locked conversation is never written (an empty value read while locked would replace its stored text)
        $aiConversationContentCodecService->assertConversationContentUnlocked($conversation);
        $contentFields = $writtenContentFields;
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
                    : $aiConversationContentCodecService->decodeJsonContent($conversationId, static::copyJsonValueExactly($storedValue, true), $aiConversationContentField->name);
            } catch (AIConversationContentLockedException) {
                // locked: the entity reads no content (empty), never the stored form as if it were the text; a write of
                // the conversation is refused while it is locked, so the empty value is never written back
                $storedValuesByColumn[$columnName] = $storedValue;
                $this->ormInstance->$columnName = is_string($storedValue) && !$aiConversationContentField->isJsonDocument ? '' : null;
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
            // by the entity: an application's generated model of the same entity (its own table prefix, a subclass of
            // the entity) is no subclass of the package's model
            if (is_a($this->ormInstance, $aiConversationContentField->modelClassName)
                || is_a(($this->ormInstance)::ENTITY_CLASS, ($aiConversationContentField->modelClassName)::ENTITY_CLASS, true)
            ) {
                $contentFields[] = $aiConversationContentField;
            }
        }
        return $contentFields;
    }

    /**
     * Whether the write carries the column (a partial write names only some columns): also a column written as null —
     * a value read empty while the conversation was locked must not replace its stored text, so such a write is refused
     * like any other of a locked private conversation.
     */
    protected function isContentFieldWrittenByOrmInstance(AIConversationContentField $aiConversationContentField): bool
    {
        return array_key_exists($aiConversationContentField->columnName, get_object_vars($this->ormInstance));
    }

    /**
     * The conversation of the row being written: for a conversation the entity when it says it is private (a new
     * conversation has no id yet), else its id; for any other row the conversation column of the entity, else of the
     * model, else of the stored row (a partial write maps only the named columns); for a memory the conversation of
     * its source message. Null only for a row that belongs to no conversation.
     *
     * @throws InternalErrorException the conversation cannot be determined
     */
    protected function findConversationOfOrmInstance(?DefaultObject $entity): AIConversation|int|null
    {
        if ($entity instanceof AIConversation) {
            if ($entity->isContentPrivate() || !isset($entity->id)) {
                return $entity;
            }
            return (int)$entity->id;
        }
        return $this->findConversationIdOfOrmInstance($entity);
    }

    /**
     * @throws InternalErrorException
     */
    protected function findConversationIdOfOrmInstance(?DefaultObject $entity = null): ?int
    {
        $conversationIdColumnName = null;
        foreach ($this->findContentFieldsOfOrmInstance() as $aiConversationContentField) {
            if ($aiConversationContentField->conversationIdColumnName !== null) {
                $conversationIdColumnName = $aiConversationContentField->conversationIdColumnName;
                break;
            }
        }
        // a memory names its source message instead of a conversation
        $referenceColumnName = $conversationIdColumnName ?? 'sourceMessageId';
        $referenceValue = ($entity !== null && isset($entity->$referenceColumnName)) ? $entity->$referenceColumnName : ($this->ormInstance->$referenceColumnName ?? null);
        if ($referenceValue === null && isset($this->ormInstance->id)) {
            // a partial write: the stored row names it
            try {
                $storedReferenceValue = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                    'SELECT `' . $referenceColumnName . '` FROM `' . ($this->ormInstance)::getTableName() . '` WHERE `id` = :rowId',
                    ['rowId' => $this->ormInstance->id]
                );
            } catch (Throwable $throwable) {
                throw new InternalErrorException('The conversation of a ' . static::class . ' row could not be read; the content is not written: ' . $throwable::class);
            }
            $referenceValue = $storedReferenceValue !== false ? $storedReferenceValue : null;
        }
        if ($referenceValue === null) {
            return null;
        }
        if ($conversationIdColumnName !== null) {
            return (int)$referenceValue;
        }
        try {
            $conversationId = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                'SELECT `aiConversationId` FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `id` = :sourceMessageId',
                ['sourceMessageId' => (int)$referenceValue]
            );
        } catch (Throwable $throwable) {
            throw new InternalErrorException('The conversation of a memory could not be read; the content is not written: ' . $throwable::class);
        }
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
            return $aiConversationContentCodecService->encodeJsonContent($conversation, static::copyJsonValueExactly($value), $aiConversationContentField->name);
        }
        return $value;
    }

    /**
     * A JSON value (arrays, objects, VOs) as decoded JSON: `1.0` stays a float, a large integer stays exact. For a
     * write objects stay objects (also an empty one, so the stored JSON is the one an open row gets); for a read the
     * shape Doctrine gives an open row (associative arrays).
     */
    protected static function copyJsonValueExactly(mixed $value, bool $asAssociativeArrays = false): mixed
    {
        return json_decode((string)json_encode($value, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $asAssociativeArrays);
    }

    protected function getContentCodecServiceOfMapping(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }
}
