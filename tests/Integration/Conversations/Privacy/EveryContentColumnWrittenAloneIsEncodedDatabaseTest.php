<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Privacy;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentField;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\ReversibleAIConversationContentCodecService;

/**
 * On both engines, for EVERY content column of every table the package lists ({@see AIConversationContentFields}): a
 * partial write of that column alone (`updatePartialIgnoringRights()`, the model then holds only the id and the column)
 * of a row of a private conversation stores no plain text. A new content column that forgets the codec fails here.
 */
class EveryContentColumnWrittenAloneIsEncodedDatabaseTest extends DatabaseTestCase
{
    protected const int PRIVATE_CONVERSATION_ID = 410;

    protected const int SOURCE_MESSAGE_ID = 4100;

    protected const int ACCOUNT_ID = 41;

    protected const int ROW_ID = 4200;

    protected const string MARKER_TEXT = 'Secret world of Ms Example';

    protected ReversibleAIConversationContentCodecService $codec;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->codec = new ReversibleAIConversationContentCodecService();
        $this->replaceService(AIConversationContentCodecService::class, $this->codec);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'owner41@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::PRIVATE_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'runState' => AIConversationRunState::IDLE,
            'contextRetentionSettings' => json_encode(['isContentPrivate' => true]),
        ]);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testEveryContentColumnWrittenAloneIsStoredEncoded(): void
    {
        $checkedFieldNames = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $rowId = $this->insertRowOfContentField($aiConversationContentField);
            $entityClassName = ($aiConversationContentField->modelClassName)::ENTITY_CLASS;
            $entity = $entityClassName::newInstance();
            $entity->id = $rowId;
            $propertyName = $aiConversationContentField->columnName;
            $entity->$propertyName = $this->buildContentValueOfProperty($entityClassName, $propertyName, $aiConversationContentField->name);

            $entity->updatePartialIgnoringRights($propertyName);

            $storedValue = (string)$this->getDatabaseConnection()->fetchOne(
                'SELECT ' . $this->getSqlDialect()->quote($aiConversationContentField->columnName) . ' FROM '
                . $this->getSqlDialect()->quote($aiConversationContentField->getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
                [$rowId]
            );
            self::assertNotSame('', $storedValue, $aiConversationContentField->name . ' was written');
            self::assertStringNotContainsString('Secret world', $storedValue, $aiConversationContentField->name . ' written alone holds no plain text');
            $checkedFieldNames[] = $aiConversationContentField->name;
        }
        self::assertCount(AIConversationContentFields::getContentFieldDefinitions()->count(), $checkedFieldNames);
    }

    public function testAContentColumnWrittenAloneWhileTheKeyIsLockedIsRefused(): void
    {
        $refusedFieldNames = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $rowId = $this->insertRowOfContentField($aiConversationContentField);
            $entityClassName = ($aiConversationContentField->modelClassName)::ENTITY_CLASS;
            $entity = $entityClassName::newInstance();
            $entity->id = $rowId;
            $propertyName = $aiConversationContentField->columnName;
            $entity->$propertyName = $this->buildContentValueOfProperty($entityClassName, $propertyName, $aiConversationContentField->name);
            $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
            try {
                $entity->updatePartialIgnoringRights($propertyName);
            } catch (\DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException) {
                $refusedFieldNames[] = $aiConversationContentField->name;
            } finally {
                $this->codec->lockedConversationIds = [];
            }
        }
        self::assertCount(AIConversationContentFields::getContentFieldDefinitions()->count(), $refusedFieldNames, 'every content column of a locked private conversation is refused');
    }

    public function testAContentColumnReadEmptyWhileLockedIsNeverWrittenBack(): void
    {
        $keptFieldNames = [];
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            $rowId = $this->insertRowOfContentField($aiConversationContentField);
            $entityClassName = ($aiConversationContentField->modelClassName)::ENTITY_CLASS;
            $entity = $entityClassName::newInstance();
            $entity->id = $rowId;
            $propertyName = $aiConversationContentField->columnName;
            $entity->$propertyName = $this->buildContentValueOfProperty($entityClassName, $propertyName, $aiConversationContentField->name);
            $entity->updatePartialIgnoringRights($propertyName);
            $storedValueBefore = $this->readStoredValueOfContentField($aiConversationContentField, $rowId);

            // the value read while locked is empty (null for a document); written back, it must not replace the text
            $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
            $entityReadWhileLocked = $entityClassName::newInstance();
            $entityReadWhileLocked->id = $rowId;
            $propertyType = (new \ReflectionProperty($entityClassName, $propertyName))->getType();
            $columnType = (new \ReflectionProperty($aiConversationContentField->modelClassName, $propertyName))->getType();
            $takesNull = ($propertyType === null || $propertyType->allowsNull()) && ($columnType === null || $columnType->allowsNull());
            $entityReadWhileLocked->$propertyName = $takesNull ? null : '';
            try {
                $entityReadWhileLocked->updatePartialIgnoringRights($propertyName);
            } catch (\DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException) {
            } finally {
                $this->codec->lockedConversationIds = [];
            }
            self::assertSame($storedValueBefore, $this->readStoredValueOfContentField($aiConversationContentField, $rowId), $aiConversationContentField->name . ' keeps its stored text');
            $keptFieldNames[] = $aiConversationContentField->name;
        }
        self::assertCount(AIConversationContentFields::getContentFieldDefinitions()->count(), $keptFieldNames);
    }

    protected function readStoredValueOfContentField(AIConversationContentField $aiConversationContentField, int $rowId): string
    {
        return (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote($aiConversationContentField->columnName) . ' FROM '
            . $this->getSqlDialect()->quote($aiConversationContentField->getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$rowId]
        );
    }

    public function testAPrivateDocumentReadsBackExactlyAndALockedOneReadsNoText(): void
    {
        $payloadField = AIConversationContentFields::getContentFieldDefinitions()->findByName(AIConversationContentFields::TURN_EVENT_PAYLOAD);
        $rowId = $this->insertRowOfContentField($payloadField);
        $plainPayload = '{"ratio":1.0,"options":{},"list":[],"none":null,"nested":{"deeper":{}},"text":"' . self::MARKER_TEXT . '"}';
        $turnEventClassName = ($payloadField->modelClassName)::ENTITY_CLASS;
        $turnEvent = $turnEventClassName::newInstance();
        $turnEvent->id = $rowId;
        $turnEvent->payload = $plainPayload;
        $turnEvent->updatePartialIgnoringRights('payload');
        $storedPayload = (string)$this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote('payload') . ' FROM ' . $this->getSqlDialect()->quote($payloadField->getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$rowId]
        );
        self::assertStringNotContainsString('Secret world', $storedPayload);

        $loadedTurnEvent = $turnEventClassName::getService()->find($rowId, false);
        self::assertSame($plainPayload, $loadedTurnEvent->payload, 'a private document reads back as it was written');

        $this->codec->lockedConversationIds = [self::PRIVATE_CONVERSATION_ID];
        \DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry::getInstance()->forgetEntity(($payloadField->modelClassName)::ENTITY_CLASS::getRepoClassInstance()::class, $rowId);
        $lockedTurnEvent = $turnEventClassName::getService()->find($rowId, false);
        self::assertNull($lockedTurnEvent->payload ?? null, 'a locked document reads no content, never its stored form');
        $this->codec->lockedConversationIds = [];
    }

    /**
     * A row of the field's table that belongs to the private conversation: the id, the conversation column (for a
     * memory a source message of the conversation), and a value for every NOT NULL column without default.
     */
    protected function insertRowOfContentField(AIConversationContentField $aiConversationContentField): int
    {
        $tableName = $aiConversationContentField->getTableName();
        if ($tableName === DBAIConversationModel::getTableName()) {
            return self::PRIVATE_CONVERSATION_ID;
        }
        // one row per table: every content column of it is written alone on the same row
        $rowId = self::ROW_ID + crc32($tableName) % 1000;
        $existingRowId = $this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $this->getSqlDialect()->quote('id') . ' FROM ' . $this->getSqlDialect()->quote($tableName) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?',
            [$rowId]
        );
        if ($existingRowId !== false) {
            return (int)$existingRowId;
        }
        $columnValues = ['id' => $rowId];
        if ($aiConversationContentField->conversationIdColumnName !== null) {
            $columnValues[$aiConversationContentField->conversationIdColumnName] = self::PRIVATE_CONVERSATION_ID;
        } else {
            $this->insertSourceMessageOnce();
            $columnValues['sourceMessageId'] = self::SOURCE_MESSAGE_ID;
        }
        $this->insertRowWithRequiredColumns($tableName, $columnValues);
        return $rowId;
    }

    /**
     * Inserts a row with a value for every NOT NULL column without default; a NOT NULL foreign key gets a row of its
     * table first (the conversation and the account are there already).
     *
     * @param array<string, mixed> $columnValues
     */
    protected function insertRowWithRequiredColumns(string $tableName, array $columnValues): void
    {
        $schemaManager = $this->getDatabaseConnection()->createSchemaManager();
        $foreignTableByColumn = [];
        foreach ($schemaManager->listTableForeignKeys($tableName) as $foreignKey) {
            foreach ($foreignKey->getLocalColumns() as $localColumnName) {
                $foreignTableByColumn[strtolower(trim($localColumnName, '"`'))] = trim($foreignKey->getForeignTableName(), '"`');
            }
        }
        foreach ($schemaManager->listTableColumns($tableName) as $column) {
            $columnName = $column->getName();
            if (array_key_exists($columnName, $columnValues) || !$column->getNotnull() || $column->getDefault() !== null || $column->getAutoincrement()) {
                continue;
            }
            $foreignTableName = $foreignTableByColumn[strtolower(trim($columnName, '"`'))] ?? null;
            if ($foreignTableName !== null && !in_array($columnName, ['accountId'], true) && !str_ends_with($columnName, 'ConversationId')) {
                $columnValues[$columnName] = $this->ensureRowOfTable($foreignTableName);
                continue;
            }
            $columnValues[$columnName] = $this->buildRequiredColumnValue($columnName, $column->getType()::class);
        }
        $this->insertRow($tableName, $columnValues);
    }

    /** A row of a referenced table (created once), filled like the others */
    protected function ensureRowOfTable(string $tableName): int
    {
        $rowId = self::ROW_ID + crc32($tableName) % 1000;
        if ($this->getDatabaseConnection()->fetchOne('SELECT 1 FROM ' . $this->getSqlDialect()->quote($tableName) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?', [$rowId]) === false) {
            $columnValues = ['id' => $rowId];
            foreach ($this->getDatabaseConnection()->createSchemaManager()->listTableColumns($tableName) as $column) {
                if (str_ends_with($column->getName(), 'ConversationId') || $column->getName() === 'aiConversationId') {
                    $columnValues[$column->getName()] = self::PRIVATE_CONVERSATION_ID;
                }
            }
            $this->insertRowWithRequiredColumns($tableName, $columnValues);
        }
        return $rowId;
    }

    protected function buildRequiredColumnValue(string $columnName, string $columnTypeClassName): mixed
    {
        if ($columnName === 'accountId') {
            return self::ACCOUNT_ID;
        }
        if (str_ends_with($columnName, 'ConversationId')) {
            return self::PRIVATE_CONVERSATION_ID;
        }
        return match (true) {
            str_contains($columnTypeClassName, 'Integer'), str_contains($columnTypeClassName, 'BigInt'), str_contains($columnTypeClassName, 'SmallInt') => 0,
            str_contains($columnTypeClassName, 'Boolean') => 0,
            str_contains($columnTypeClassName, 'Float'), str_contains($columnTypeClassName, 'Decimal') => 0,
            str_contains($columnTypeClassName, 'Json') => '{}',
            str_contains($columnTypeClassName, 'Date') => '2026-12-27 10:00:00',
            default => 'x',
        };
    }

    protected function insertSourceMessageOnce(): void
    {
        if ($this->getDatabaseConnection()->fetchOne('SELECT 1 FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('id') . ' = ?', [self::SOURCE_MESSAGE_ID]) !== false) {
            return;
        }
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => self::SOURCE_MESSAGE_ID,
            'aiConversationId' => self::PRIVATE_CONVERSATION_ID,
            'indexInConversation' => 1,
            'role' => 'user',
            'authorType' => 'OWNER',
            'messageType' => 'MESSAGE',
            'message' => 'source',
        ]);
    }

    /** A value of the property's type that carries the marker text (a string, or a JSON document holding it) */
    protected function buildContentValueOfProperty(string $entityClassName, string $propertyName, string $contentFieldName): mixed
    {
        $reflectionType = (new \ReflectionProperty($entityClassName, $propertyName))->getType();
        $typeName = $reflectionType instanceof \ReflectionNamedType ? $reflectionType->getName() : 'string';
        if ($typeName === 'string' || $typeName === 'mixed') {
            return self::MARKER_TEXT;
        }
        if ($typeName === 'array') {
            return ['text' => self::MARKER_TEXT];
        }
        if (class_exists($typeName)) {
            $value = new $typeName();
            $markerObject = (object)$this->buildMarkerObjectForClass($typeName, $contentFieldName);
            $value->setPropertiesFromObject($markerObject);
            return $value;
        }
        return self::MARKER_TEXT;
    }

    /** @return array<string, mixed> every public string property of the class that is content (not a control key) set to the marker */
    protected function buildMarkerObjectForClass(string $className, string $contentFieldName): array
    {
        $markerObject = [];
        foreach ((new \ReflectionClass($className))->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
            $reflectionType = $reflectionProperty->getType();
            if ($reflectionProperty->isStatic() || !$reflectionType instanceof \ReflectionNamedType) {
                continue;
            }
            if ($reflectionType->getName() === 'string'
                && AIConversationContentFields::findRoleOfKey($contentFieldName, $reflectionProperty->getName()) === AIConversationContentFields::KEY_ROLE_CONTENT
            ) {
                $markerObject[$reflectionProperty->getName()] = self::MARKER_TEXT;
            }
        }
        return $markerObject;
    }
}
