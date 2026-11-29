<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentEdit;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentEdits;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDocumentRead;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Libs\Connections\Documents\GoogleDocumentEditResolver;
use DDD\Domain\AI\Libs\Connections\Google\GoogleDriveWorkspaceClient;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsDocumentsMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The file change of an edit of a native document: the revision the provider answers to an edit, and what the record
 * of the edit holds (the revisions, the two texts only when the read after the edit is at the answered revision).
 */
class DriveDocumentFileChangesTest extends UnitTestCase
{
    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => [
            'items' => [
                ['id' => 'doc-1', 'name' => 'Plan', 'mimeType' => 'application/vnd.google-apps.document', 'parents' => ['root-a'], 'headRevisionId' => '7'],
            ],
            'documents' => ['doc-1' => [
                'documentId' => 'doc-1', 'title' => 'Plan', 'revisionId' => '7',
                'body' => ['content' => [
                    ['startIndex' => 1, 'endIndex' => 8, 'paragraph' => ['elements' => [['textRun' => ['content' => "Intro\n"]]]]],
                    ['startIndex' => 8, 'endIndex' => 20, 'paragraph' => ['elements' => [['textRun' => ['content' => "Hello world\n"]]]]],
                ]],
            ]],
        ]]);
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    public function testAnEditAnswersTheRevisionItLeft(): void
    {
        $sendResult = GoogleDriveWorkspaceClient::editResult('doc-1', ['documentId' => 'doc-1', 'replies' => [], 'writeControl' => ['requiredRevisionId' => 'ALm-8']]);
        self::assertSame(['doc-1', 'ALm-8'], [$sendResult->externalId, $sendResult->revisionId]);
        self::assertNull(GoogleDriveWorkspaceClient::editResult('doc-1', ['documentId' => 'doc-1'])->revisionId, 'an answer without a write control names no revision');
        self::assertNull(GoogleDriveWorkspaceClient::editResult('doc-1', ['writeControl' => ['requiredRevisionId' => '']])->revisionId);
        self::assertNull(AgentConnectionSendResult::newInstance()->revisionId, 'a send or a post names none');

        $fakeAdapter = new FakeAgentConnectionAdapter();
        $documentEdits = AgentConnectionDocumentEdits::newInstance();
        $documentEdit = AgentConnectionDocumentEdit::newInstance();
        $documentEdit->action = AgentConnectionDocumentEdit::ACTION_REPLACE;
        $documentEdit->anchor = 'p:2';
        $documentEdit->text = 'Hi';
        $documentEdits->add($documentEdit);
        $editResult = $fakeAdapter->editGoogleDoc(GoogleDocumentEditResolver::resolve($fakeAdapter->readGoogleDoc('doc-1', 10000), $documentEdits));
        self::assertSame('8', $editResult->revisionId);
        self::assertSame('8', $fakeAdapter->readGoogleDoc('doc-1', 10000)->revisionId, 'the next read is at the answered revision');
    }

    public function testTheRecordOfAnEditHoldsBothTextsWhenTheReadAfterIsAtTheAnsweredRevision(): void
    {
        $fileChangeDraft = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft(
            'Team drive',
            'doc-1',
            AgentConnectionDriveItem::KIND_GOOGLE_DOC,
            $this->buildSendResult('8'),
            $this->buildRead('7', "[p:1] # Intro\n[p:2] Hello world\n[tbl:1]\n| A | B |"),
            $this->buildRead('8', "[p:1] # Intro\n[p:2] New paragraph\n[p:3] Hello world\n[tbl:1]\n| A | B |"),
            true
        );
        self::assertSame(
            [AIConversationFileChange::SOURCE_EXTERNAL_DRIVE, AIConversationFileChange::MOUNT_KIND_EXTERNAL_DRIVE, AIConversationFileChange::CHANGE_MODIFIED],
            [$fileChangeDraft->source, $fileChangeDraft->mountKind, $fileChangeDraft->changeType]
        );
        self::assertSame(['Team drive', 'Plan', 'doc-1', '7', '8'], [$fileChangeDraft->mountName, $fileChangeDraft->path, $fileChangeDraft->externalItemId, $fileChangeDraft->previousExternalRevisionId, $fileChangeDraft->externalRevisionId]);
        self::assertSame('application/vnd.google-apps.document', $fileChangeDraft->contentType);
        self::assertNull($fileChangeDraft->diffState, 'the recorder derives the state from the texts');
        self::assertSame("# Intro\nHello world\n[tbl:1]\n| A | B |", $fileChangeDraft->textBefore, 'paragraph anchors count the paragraphs and are left out of the comparison');
        self::assertSame("# Intro\nNew paragraph\nHello world\n[tbl:1]\n| A | B |", $fileChangeDraft->textAfter);
    }

    public function testAnEditSomeoneElseFollowedKeepsTheRevisionAndHasNoDiff(): void
    {
        $readBefore = $this->buildRead('7', '[p:1] Hello');
        $readByOthers = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('Team drive', 'doc-1', AgentConnectionDriveItem::KIND_GOOGLE_DOC, $this->buildSendResult('8'), $readBefore, $this->buildRead('9', '[p:1] Hello there, edited twice'), true);
        self::assertSame([AIConversationFileChange::DIFF_STATE_UNAVAILABLE, '7', '8'], [$readByOthers->diffState, $readByOthers->previousExternalRevisionId, $readByOthers->externalRevisionId]);
        self::assertSame([null, null], [$readByOthers->textBefore, $readByOthers->textAfter]);

        $noReadAfter = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('Team drive', 'doc-1', AgentConnectionDriveItem::KIND_GOOGLE_DOC, $this->buildSendResult('8'), $readBefore, null, true);
        self::assertSame(AIConversationFileChange::DIFF_STATE_UNAVAILABLE, $noReadAfter->diffState, 'the read after the edit failed');

        $noRevision = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('Team drive', 'doc-1', AgentConnectionDriveItem::KIND_GOOGLE_DOC, $this->buildSendResult(null), $readBefore, $this->buildRead('8', '[p:1] Hi'), true);
        self::assertSame([AIConversationFileChange::DIFF_STATE_UNAVAILABLE, null], [$noRevision->diffState, $noRevision->externalRevisionId], 'the provider named no revision: nothing proves the read shows only this edit');

        $cutRead = $this->buildRead('8', '[p:1] Hi');
        $cutRead->isTruncated = true;
        $tooLarge = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('Team drive', 'doc-1', AgentConnectionDriveItem::KIND_GOOGLE_DOC, $this->buildSendResult('8'), $readBefore, $cutRead, true);
        self::assertSame([AIConversationFileChange::DIFF_STATE_TOO_LARGE, null], [$tooLarge->diffState, $tooLarge->textAfter]);
    }

    public function testPresentationsAndSpreadsheetsAreRecordedWithoutADiff(): void
    {
        $slidesRead = $this->buildRead('3', '## Slide 1 [s:1]');
        $slidesRead->kind = AgentConnectionDriveItem::KIND_GOOGLE_SLIDES;
        $slidesRead->title = 'Deck';
        $slidesChange = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('Team drive', 'deck-1', AgentConnectionDriveItem::KIND_GOOGLE_SLIDES, $this->buildSendResult('4'), $slidesRead, null, false);
        self::assertSame([AIConversationFileChange::DIFF_STATE_NONE, 'Deck', '3', '4'], [$slidesChange->diffState, $slidesChange->path, $slidesChange->previousExternalRevisionId, $slidesChange->externalRevisionId]);
        self::assertSame('application/vnd.google-apps.presentation', $slidesChange->contentType);

        $sheetChange = AgentConnectionsDocumentsMCPPackage::buildDocumentChangeDraft('', 'sheet-1', AgentConnectionDriveItem::KIND_GOOGLE_SHEET, $this->buildSendResult(null), null, null, false);
        self::assertSame([AIConversationFileChange::DIFF_STATE_NONE, 'sheet-1', 'sheet-1', null, null, null], [$sheetChange->diffState, $sheetChange->path, $sheetChange->externalItemId, $sheetChange->previousExternalRevisionId, $sheetChange->externalRevisionId, $sheetChange->mountName], 'no read, no title: the id names the document');
        self::assertSame('application/vnd.google-apps.spreadsheet', $sheetChange->contentType);
    }

    protected function buildSendResult(?string $revisionId): AgentConnectionSendResult
    {
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = 'doc-1';
        $sendResult->revisionId = $revisionId;
        return $sendResult;
    }

    protected function buildRead(string $revisionId, string $markdown): AgentConnectionDocumentRead
    {
        $documentRead = AgentConnectionDocumentRead::newInstance();
        $documentRead->itemId = 'doc-1';
        $documentRead->title = 'Plan';
        $documentRead->revisionId = $revisionId;
        $documentRead->markdown = $markdown;
        return $documentRead;
    }
}
