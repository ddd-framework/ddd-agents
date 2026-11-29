<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDraft;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDrafts;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The record of a tool call's file changes: what a draft becomes on its row (the ids of the call, the diff state for
 * every kind of draft, the preview and the stored whole diff), which calls are recorded at all, and that no failure
 * of the record reaches the tool.
 */
class AIConversationFileChangesServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AIConversationFileChangesServiceKeepingRowsDouble::forgetMissingTable();
    }

    public function testADraftBecomesARowWithTheIdsOfTheCallAndAnInlineDiff(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangeDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_SANDBOX, AIConversationFileChange::CHANGE_MODIFIED, 'notes/plan.md', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $fileChangeDraft->textBefore = "one\ntwo\n";
        $fileChangeDraft->textAfter = "one\nTWO\nthree\n";
        $fileChangeDraft->sha256Before = str_repeat('a', 64);
        $fileChangeDraft->sha256After = str_repeat('b', 64);
        $fileChangeDraft->driveNodeId = 11;

        $fileChange = $fileChangesService->recordFileChange($this->buildProvenance(), $fileChangeDraft);

        self::assertNotNull($fileChange);
        self::assertSame([1, 812, 800, 'call_7', 'shell', 42, 9], [$fileChange->id, $fileChange->aiConversationId, $fileChange->rootConversationId, $fileChange->toolCallId, $fileChange->toolName, $fileChange->accountId, $fileChange->agentSpaceId]);
        self::assertNull($fileChange->aiConversationMessageId, 'no tool-call row is known for this call');
        self::assertSame([AIConversationFileChange::SOURCE_SANDBOX, AIConversationFileChange::MOUNT_KIND_OWN_DRIVE, 'notes/plan.md', 11], [$fileChange->source, $fileChange->mountKind, $fileChange->path, $fileChange->driveNodeId]);
        self::assertSame([AIConversationFileChange::DIFF_STATE_INLINE, 2, 1, false], [$fileChange->diffState, $fileChange->linesAdded, $fileChange->linesRemoved, $fileChange->isBinary]);
        self::assertSame("--- notes/plan.md\n+++ notes/plan.md\n@@ -1,2 +1,3 @@\n one\n-two\n+TWO\n+three\n", $fileChange->diffPreview);
        self::assertNull($fileChange->diffStorageKey);
        self::assertSame($fileChange->diffPreview, $fileChangesService->readFullDiff($fileChange));
        self::assertCount(1, $fileChangesService->insertStatements);
    }

    public function testTheDiffStateOfEveryKindOfDraft(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $callProvenance = $this->buildProvenance();

        $added = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "alpha\n");
        $deleted = $this->buildDraft(AIConversationFileChange::CHANGE_DELETED, "alpha\nbeta\n", null);
        $modifiedWithoutTexts = $this->buildDraft(AIConversationFileChange::CHANGE_MODIFIED, null, null);
        $deletedWithoutTexts = $this->buildDraft(AIConversationFileChange::CHANGE_DELETED, null, null);
        $binaryWithoutTexts = $this->buildDraft(AIConversationFileChange::CHANGE_MODIFIED, null, null);
        $binaryWithoutTexts->isBinary = true;
        $binaryBytes = $this->buildDraft(AIConversationFileChange::CHANGE_MODIFIED, "plain\n", "PK\x03\x04\x00\x00binary");
        $unchanged = $this->buildDraft(AIConversationFileChange::CHANGE_MODIFIED, "same\n", "same\n");
        $decidedByTheRecorder = $this->buildDraft(AIConversationFileChange::CHANGE_MODIFIED, "one\n", "two\n");
        $decidedByTheRecorder->diffState = AIConversationFileChange::DIFF_STATE_TOO_LARGE;
        $directory = $this->buildDraft(AIConversationFileChange::CHANGE_DIRECTORY_CREATED, null, null);
        $renamed = $this->buildDraft(AIConversationFileChange::CHANGE_RENAMED, null, null);
        $renamed->previousPath = 'old.txt';

        $addedRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $added);
        self::assertSame([AIConversationFileChange::DIFF_STATE_INLINE, 1, 0], [$addedRow?->diffState, $addedRow?->linesAdded, $addedRow?->linesRemoved], 'a new file compares against nothing');
        self::assertStringStartsWith("--- /dev/null\n+++ file.txt\n", (string)$addedRow?->diffPreview);
        $deletedRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $deleted);
        self::assertSame([AIConversationFileChange::DIFF_STATE_INLINE, 0, 2], [$deletedRow?->diffState, $deletedRow?->linesAdded, $deletedRow?->linesRemoved], 'a deleted file leaves nothing');
        self::assertSame(AIConversationFileChange::DIFF_STATE_UNAVAILABLE, $fileChangesService->buildFileChangeFromDraft($callProvenance, $modifiedWithoutTexts)?->diffState);
        self::assertSame(AIConversationFileChange::DIFF_STATE_NONE, $fileChangesService->buildFileChangeFromDraft($callProvenance, $deletedWithoutTexts)?->diffState);
        self::assertSame(AIConversationFileChange::DIFF_STATE_BINARY, $fileChangesService->buildFileChangeFromDraft($callProvenance, $binaryWithoutTexts)?->diffState);
        $binaryRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $binaryBytes);
        self::assertSame([AIConversationFileChange::DIFF_STATE_BINARY, true, null], [$binaryRow?->diffState, $binaryRow?->isBinary, $binaryRow?->diffPreview], 'bytes that are no text');
        $unchangedRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $unchanged);
        self::assertSame([AIConversationFileChange::DIFF_STATE_NONE, 0, 0, null], [$unchangedRow?->diffState, $unchangedRow?->linesAdded, $unchangedRow?->linesRemoved, $unchangedRow?->diffPreview]);
        $decidedRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $decidedByTheRecorder);
        self::assertSame([AIConversationFileChange::DIFF_STATE_TOO_LARGE, null], [$decidedRow?->diffState, $decidedRow?->diffPreview], 'a state the recorder decided is kept and nothing is compared');
        self::assertSame(AIConversationFileChange::DIFF_STATE_NONE, $fileChangesService->buildFileChangeFromDraft($callProvenance, $directory)?->diffState);
        $renamedRow = $fileChangesService->buildFileChangeFromDraft($callProvenance, $renamed);
        self::assertSame([AIConversationFileChange::DIFF_STATE_NONE, 'old.txt'], [$renamedRow?->diffState, $renamedRow?->previousPath]);
    }

    public function testADiffLongerThanThePreviewIsStoredWholeAndTheRowKeepsItsStart(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangesService->settings->previewMaxBytes = 60;
        $fileChangesService->settings->objectStorageName = 'diffs';
        $fileChangesService->objectStorage = new InMemoryDiffObjectStorage();
        $fileChangeDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "first line\nsecond line\nthird line\nfourth line\nfifth line\n");

        $fileChange = $fileChangesService->recordFileChange($this->buildProvenance(), $fileChangeDraft);

        self::assertNotNull($fileChange);
        self::assertSame(AIConversationFileChange::DIFF_STATE_STORED, $fileChange->diffState);
        self::assertSame('agent-file-diffs/812/1.diff', $fileChange->diffStorageKey);
        self::assertSame([1 => 'agent-file-diffs/812/1.diff'], $fileChangesService->diffStorageKeysByFileChangeId);
        self::assertLessThanOrEqual(60, strlen((string)$fileChange->diffPreview));
        self::assertStringEndsWith("\n", (string)$fileChange->diffPreview, 'the preview ends with a whole line');
        $storedDiff = $fileChangesService->objectStorage->objects['agent-file-diffs/812/1.diff'];
        self::assertStringStartsWith((string)$fileChange->diffPreview, $storedDiff);
        self::assertStringEndsWith("+fifth line\n", $storedDiff);
        self::assertSame('text/x-diff', $fileChangesService->objectStorage->contentTypes['agent-file-diffs/812/1.diff']);
        self::assertSame($storedDiff, $fileChangesService->readFullDiff($fileChange));
    }

    public function testWithoutAStoreOrWithAFailingOneTheRowKeepsOnlyThePreview(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangesService->settings->previewMaxBytes = 60;
        $longText = "first line\nsecond line\nthird line\nfourth line\nfifth line\n";

        $withoutAStore = $fileChangesService->recordFileChange($this->buildProvenance(), $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, $longText));
        self::assertSame([AIConversationFileChange::DIFF_STATE_STORED, null], [$withoutAStore?->diffState, $withoutAStore?->diffStorageKey], 'STORED without a key: the preview is all there is');
        self::assertSame($withoutAStore?->diffPreview, $fileChangesService->readFullDiff($withoutAStore));

        $fileChangesService->settings->objectStorageName = 'diffs';
        $fileChangesService->objectStorage = new InMemoryDiffObjectStorage();
        $fileChangesService->objectStorage->refusesWrites = true;
        $withAFailingStore = $fileChangesService->recordFileChange($this->buildProvenance(), $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, $longText));
        self::assertSame([2, AIConversationFileChange::DIFF_STATE_STORED, null], [$withAFailingStore?->id, $withAFailingStore?->diffState, $withAFailingStore?->diffStorageKey], 'the row is written, the failure is logged');
        self::assertSame(['store:write'], $fileChangesService->loggedFailures);
        self::assertSame([], $fileChangesService->diffStorageKeysByFileChangeId);
    }

    public function testThePreviewIsCutAtALineEndAndNeverInsideACharacter(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();

        self::assertSame("abc\n", $fileChangesService->buildDiffPreview("abc\n", 100));
        self::assertSame("abc\ndef\n", $fileChangesService->buildDiffPreview("abc\ndef\nghi\n", 10));
        self::assertSame('ää', $fileChangesService->buildDiffPreview('äääää without a line end', 5), 'a first line longer than the limit is cut at a character border');
    }

    public function testCredentialsInADiffAreShortened(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangeDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "OPENAI_API_KEY=sk-proj-abcdefghijklmnopqrstuvwxyz0123456789\nname=demo\n");

        $fileChange = $fileChangesService->buildFileChangeFromDraft($this->buildProvenance(), $fileChangeDraft);

        self::assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz0123456789', (string)$fileChange?->diffPreview);
        self::assertStringContainsString('+OPENAI_API_KEY=sk-proj-a…6789', (string)$fileChange?->diffPreview);
        self::assertStringContainsString('+name=demo', (string)$fileChange?->diffPreview);
    }

    public function testOnlyACallOfAConversationIsRecorded(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangeDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "alpha\n");
        $evalHarnessCall = $this->buildProvenance();
        $evalHarnessCall->isEvalHarnessCall = true;
        $directCall = $this->buildProvenance();
        $directCall->isDirectCallWithoutAgent = true;

        self::assertTrue($fileChangesService->isRecordedForCall($this->buildProvenance()));
        self::assertFalse($fileChangesService->isRecordedForCall(null));
        self::assertFalse($fileChangesService->isRecordedForCall(new AgentToolCallProvenance(toolName: 'shell')), 'a call without a conversation');
        self::assertFalse($fileChangesService->isRecordedForCall($evalHarnessCall));
        self::assertFalse($fileChangesService->isRecordedForCall($directCall));
        self::assertNull($fileChangesService->recordFileChange($evalHarnessCall, $fileChangeDraft));
        $fileChangesService->settings->enabled = false;
        self::assertFalse($fileChangesService->isRecordedForCall($this->buildProvenance()));
        self::assertNull($fileChangesService->recordFileChange($this->buildProvenance(), $fileChangeDraft));
        self::assertSame([], $fileChangesService->insertStatements);
    }

    public function testAFailedInsertNeverReachesTheTool(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangesService->failsNextInsert = true;

        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        $alphaDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "alpha\n");
        $betaDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "beta\n");
        $draftWithoutPath = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_SANDBOX, AIConversationFileChange::CHANGE_ADDED, '');
        $fileChangeDrafts->add($alphaDraft, $betaDraft, $draftWithoutPath);
        $recordedFileChanges = $fileChangesService->recordFileChanges($this->buildProvenance(), $fileChangeDrafts);

        self::assertSame(1, $recordedFileChanges->count(), 'the first row failed, the second is written, a draft without a path is no row');
        self::assertSame(['insert'], $fileChangesService->loggedFailures);
    }

    public function testACallWithManyChangesWritesTheRowsWithoutAStoredDiffInOneStatement(): void
    {
        $fileChangesService = new AIConversationFileChangesServiceKeepingRowsDouble();
        $fileChangesService->settings->previewMaxBytes = 60;
        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        for ($fileNumber = 1; $fileNumber <= AIConversationFileChangesServiceKeepingRowsDouble::MAX_SINGLE_ROW_WRITES_PER_CALL + 10; $fileNumber++) {
            $deletedFileDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_SANDBOX, AIConversationFileChange::CHANGE_DELETED, 'old/' . $fileNumber . '.txt');
            $fileChangeDrafts->add($deletedFileDraft);
        }
        $longDraft = $this->buildDraft(AIConversationFileChange::CHANGE_ADDED, null, "first line\nsecond line\nthird line\nfourth line\nfifth line\n");
        $fileChangeDrafts->add($longDraft);

        $recordedFileChanges = $fileChangesService->recordFileChanges($this->buildProvenance(), $fileChangeDrafts);

        self::assertSame(61, $recordedFileChanges->count());
        self::assertSame([1, 60], array_map('count', $fileChangesService->insertStatements), 'the row with a diff longer than the preview is written by itself and carries its id');
        $rowsWithAnId = 0;
        foreach ($recordedFileChanges->getElements() as $recordedFileChange) {
            $rowsWithAnId += ($recordedFileChange->id ?? null) !== null ? 1 : 0;
        }
        self::assertSame(1, $rowsWithAnId, 'rows of a multi-row statement answer without an id');
    }

    protected function buildDraft(string $changeType, ?string $textBefore, ?string $textAfter): AIConversationFileChangeDraft
    {
        $fileChangeDraft = AIConversationFileChangeDraft::forChange(AIConversationFileChange::SOURCE_SANDBOX, $changeType, 'file.txt', AIConversationFileChange::MOUNT_KIND_OWN_DRIVE);
        $fileChangeDraft->textBefore = $textBefore;
        $fileChangeDraft->textAfter = $textAfter;
        return $fileChangeDraft;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 812;
        $conversation->accountId = 42;
        $conversation->agentSpaceId = 9;
        $callProvenance = new AgentToolCallProvenance(conversationId: 812, rootConversationId: 800, toolName: 'shell', conversation: $conversation);
        $callProvenance->toolCallId = 'call_7';
        return $callProvenance;
    }
}
