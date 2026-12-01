<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\DB\Conversations\RecordChanges;

use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallFieldChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChanges;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\RecordChanges\AgentToolCallRecordChangeCapture;
use DDD\Domain\Base\Repo\DB\Dialect\PostgresDialect;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The record-change capture of a writing tool call: which statements it reads, which fields it keeps with their
 * values before and after, how it shortens secrets and long values, and how the changes survive the tool call's JSON
 * column. The stored rows come from a fixture instead of a database.
 */
class AgentToolCallRecordChangeCaptureTest extends UnitTestCase
{
    /**
     * @param array<string, array<string, mixed>> $storedRowsByRecordKey `Table#id` → the stored row
     * @return AgentToolCallRecordChangeCapture
     */
    protected function buildCapture(array $storedRowsByRecordKey): AgentToolCallRecordChangeCapture
    {
        return new class ($storedRowsByRecordKey) extends AgentToolCallRecordChangeCapture {
            /** @param array<string, array<string, mixed>> $storedRowsByRecordKey */
            public function __construct(protected array $storedRowsByRecordKey)
            {
                $this->sqlDialect = new PostgresDialect();
                $this->toolCallRecordChanges = new ToolCallRecordChanges();
                $this->bookkeepingTableNames = ['aiconversationmessages' => true];
            }

            protected function readStoredRow(string $tableName, ?array $columnNames, int $recordId): ?array
            {
                $storedRow = $this->storedRowsByRecordKey[$tableName . '#' . $recordId] ?? null;
                if ($storedRow === null || $columnNames === null) {
                    return $storedRow;
                }
                return array_intersect_key($storedRow, array_flip($columnNames));
            }
        };
    }

    public function testABookkeepingModelThatDoesNotExistIsSkipped(): void
    {
        $capture = new class extends AgentToolCallRecordChangeCapture {
            public const array BOOKKEEPING_MODEL_CLASSES = ['DDD\\Domain\\AI\\Repo\\DB\\Missing\\DBMissingModel', DBAIConversationModel::class];

            public function __construct()
            {
                $this->toolCallRecordChanges = new ToolCallRecordChanges();
                $this->collectBookkeepingTableNames();
            }

            /** @return string[] */
            public function getBookkeepingTableNames(): array
            {
                return array_keys($this->bookkeepingTableNames);
            }
        };
        $this->assertContains(strtolower((string)DBAIConversationModel::getTableName()), $capture->getBookkeepingTableNames());
    }

    public function testUpsertOfAStoredRowKeepsOnlyTheChangedFields(): void
    {
        $capture = $this->buildCapture(['SupportDirectives#41' => [
            'id' => 41, 'title' => 'Old title', 'isActive' => true, 'payload' => '{"b": 2, "a": 1}', 'updated' => '2026-11-28 10:00:00',
        ]]);
        $capture->captureStatement(
            'INSERT INTO "SupportDirectives" AS t ("id", "title", "isActive", "payload", "updated") VALUES (?, ?, ?, ?, ?) ON CONFLICT ("id") DO UPDATE SET "title" = EXCLUDED."title" RETURNING "id"',
            [41, 'New title', 0, '{"a":1,"b":2}', '2026-11-29 09:00:00']
        );
        $recordChanges = $capture->toolCallRecordChanges->withoutUnchangedRecords();
        $this->assertNotNull($recordChanges);
        $this->assertCount(1, $recordChanges);
        $recordChange = $recordChanges->getElements()[0];
        $this->assertSame(ToolCallRecordChange::OPERATION_CHANGED, $recordChange->operation);
        $this->assertSame('SupportDirectives', $recordChange->tableName);
        $this->assertSame(41, $recordChange->recordId);
        $fieldNames = array_map(static fn (ToolCallFieldChange $fieldChange): string => $fieldChange->fieldName, $recordChange->fieldChanges->getElements());
        // the JSON document only changed its key order and spacing; the change history is never listed
        $this->assertSame(['title', 'isActive'], $fieldNames);
        $this->assertSame('Old title', $recordChange->fieldChanges->getElements()[0]->before);
        $this->assertSame('New title', $recordChange->fieldChanges->getElements()[0]->after);
        $this->assertSame('true', $recordChange->fieldChanges->getElements()[1]->before);
        $this->assertSame('false', $recordChange->fieldChanges->getElements()[1]->after);
    }

    public function testInsertWithoutIdIsACreatedRecordWithTheWrittenFields(): void
    {
        $capture = $this->buildCapture([]);
        $capture->captureStatement(
            'INSERT INTO "SupportDirectives" ("title", "note", "created") VALUES (?, ?, ?) RETURNING "id"',
            ['A rule', null, '2026-11-29 09:00:00']
        );
        $recordChange = $capture->toolCallRecordChanges->getElements()[0];
        $this->assertSame(ToolCallRecordChange::OPERATION_CREATED, $recordChange->operation);
        $this->assertNull($recordChange->recordId);
        $this->assertCount(1, $recordChange->fieldChanges);
        $this->assertSame('title', $recordChange->fieldChanges->getElements()[0]->fieldName);
        $this->assertNull($recordChange->fieldChanges->getElements()[0]->before);
        $this->assertSame('A rule', $recordChange->fieldChanges->getElements()[0]->after);
    }

    public function testUpdateByIdThenAgainKeepsTheFirstStoredValue(): void
    {
        $capture = $this->buildCapture(['Tickets#7' => ['id' => 7, 'status' => 'OPEN', 'assignee' => null]]);
        $capture->captureStatement('UPDATE "Tickets" SET "status" = ?, "assignee" = ? WHERE "id" = ?', ['PENDING', 'Alex', 7]);
        $capture->captureStatement('UPDATE "Tickets" SET "status" = ? WHERE "id" = ?', ['SOLVED', 7]);
        $recordChange = $capture->toolCallRecordChanges->getElements()[0];
        $this->assertCount(1, $capture->toolCallRecordChanges);
        $this->assertSame('status', $recordChange->fieldChanges->getElements()[0]->fieldName);
        $this->assertSame('OPEN', $recordChange->fieldChanges->getElements()[0]->before);
        $this->assertSame('SOLVED', $recordChange->fieldChanges->getElements()[0]->after);
        $this->assertNull($recordChange->fieldChanges->getElements()[1]->before);
        $this->assertSame('Alex', $recordChange->fieldChanges->getElements()[1]->after);
    }

    public function testDeleteByIdListsTheStoredFieldsAndBookkeepingAndBulkWritesAreLeftOut(): void
    {
        $capture = $this->buildCapture(['SupportDirectives#41' => ['id' => 41, 'title' => 'A rule', 'note' => null, 'created' => '2026-11-28 10:00:00']]);
        $capture->captureStatement('DELETE FROM "SupportDirectives" WHERE "id" = ?', [41]);
        $capture->captureStatement('UPDATE "AIConversationMessages" SET "status" = ? WHERE "id" = ?', ['COMPLETED', 9]);
        $capture->captureStatement('UPDATE "Tickets" SET "status" = ? WHERE "accountId" = ?', ['SOLVED', 3]);
        $capture->captureStatement('SELECT * FROM "Tickets" WHERE "id" = ?', [7]);
        $this->assertCount(1, $capture->toolCallRecordChanges);
        $recordChange = $capture->toolCallRecordChanges->getElements()[0];
        $this->assertSame(ToolCallRecordChange::OPERATION_DELETED, $recordChange->operation);
        $this->assertCount(1, $recordChange->fieldChanges);
        $this->assertSame('A rule', $recordChange->fieldChanges->getElements()[0]->before);
        $this->assertNull($recordChange->fieldChanges->getElements()[0]->after);
    }

    public function testSecretsAndLongValuesAreShortenedAndRecordsAreCapped(): void
    {
        $secretChange = ToolCallFieldChange::of('apiKey', 'sk-abcdefghijklmnop', 'sk-zyxwvutsrqponmlk');
        $this->assertSame('sk-a…', $secretChange->before);
        $this->assertSame('sk-z…', $secretChange->after);
        $this->assertTrue($secretChange->isCut);
        $longChange = ToolCallFieldChange::of('description', str_repeat('a', 400), 'short');
        $this->assertSame(ToolCallFieldChange::VALUE_MAX_CHARS + 1, mb_strlen((string)$longChange->before));
        $this->assertTrue($longChange->isCut);

        $capture = $this->buildCapture([]);
        for ($recordIndex = 1; $recordIndex <= ToolCallRecordChanges::MAX_RECORDS + 3; $recordIndex++) {
            $capture->captureStatement('INSERT INTO "Notes" ("text") VALUES (?)', ['note ' . $recordIndex]);
        }
        $this->assertCount(ToolCallRecordChanges::MAX_RECORDS, $capture->toolCallRecordChanges);
        $this->assertSame(3, $capture->toolCallRecordChanges->omittedRecordCount);
    }

    public function testAValueObjectColumnIsShownWithoutTheSerializersClassNames(): void
    {
        $capture = $this->buildCapture([]);
        $capture->captureStatement(
            'INSERT INTO "SupportDirectives" ("scope") VALUES (?)',
            ['{"worldIds":[3],"objectType":"App\\\\Scope","nested":{"objectType":"App\\\\Inner","a":1}}']
        );
        $this->assertSame('{"worldIds":[3],"nested":{"a":1}}', $capture->toolCallRecordChanges->getElements()[0]->fieldChanges->getElements()[0]->after);
    }

    public function testRecordChangesSurviveTheToolCallColumn(): void
    {
        $capture = $this->buildCapture(['Tickets#7' => ['id' => 7, 'status' => 'OPEN']]);
        $capture->captureStatement('UPDATE "Tickets" SET "status" = ? WHERE "id" = ?', ['SOLVED', 7]);
        $toolCall = new ToolCall();
        $toolCall->name = 'updateTicket';
        $toolCall->recordChanges = $capture->toolCallRecordChanges->withoutUnchangedRecords();
        $storedForm = json_decode(json_encode($toolCall->toObject()));
        $this->assertIsArray($storedForm->recordChanges->elements);
        $this->assertSame(0, $storedForm->recordChanges->omittedRecordCount);
        $this->assertIsArray($storedForm->recordChanges->elements[0]->fieldChanges->elements);
        $readToolCall = new ToolCall();
        $readToolCall->setPropertiesFromObject($storedForm);
        $this->assertInstanceOf(ToolCallRecordChanges::class, $readToolCall->recordChanges);
        $readRecordChange = $readToolCall->recordChanges->getElements()[0];
        $this->assertInstanceOf(ToolCallRecordChange::class, $readRecordChange);
        $this->assertSame(7, $readRecordChange->recordId);
        $this->assertInstanceOf(ToolCallFieldChange::class, $readRecordChange->fieldChanges->getElements()[0]);
        $this->assertSame('OPEN', $readRecordChange->fieldChanges->getElements()[0]->before);
        $this->assertSame('SOLVED', $readRecordChange->fieldChanges->getElements()[0]->after);
    }
}
