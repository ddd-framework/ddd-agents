<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReference;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeFileReference;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRound;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRounds;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesPage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesQuery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMissingFile;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationWorkspaceService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The tab "Arbeitsbereich": one file per recorded change plus the files only an outcome names,
 * each in its round and step; downloads with source and job; posted when a chat post carried the file, shown when a
 * widget names it; the filters; the files a call looked for and did not store.
 */
class AgentConversationWorkspaceServiceTest extends UnitTestCase
{
    public function testFilesOfRowsAndOfOutcomesStandInTheirRoundAndStep(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $toolCallMessages = $this->buildToolCallMessages();

        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $toolCallMessages, $this->buildRounds());

        $paths = array_map(static fn (AgentInspectConversationFile $file): string => (string)$file->file->path, $conversationFiles);
        self::assertSame(['downloads/example.org/page.html', 'downloads/example.org/style.css'], $paths, 'the file the row recorded is listed once');
        self::assertSame(AgentInspectConversationFile::ORIGIN_FILE_CHANGE, $conversationFiles[0]->origin);
        self::assertSame(AgentInspectConversationFile::ORIGIN_OUTCOME, $conversationFiles[1]->origin);
        self::assertSame(2, $conversationFiles[0]->turnNumber);
        self::assertSame('downloads/example.org', $conversationFiles[0]->folder);
        self::assertSame(44, $conversationFiles[0]->file->agentBackgroundJobId);
        self::assertSame('example.org', $conversationFiles[1]->file->sourceUrl, 'an outcome-only file takes the call\'s address');
        self::assertSame('stylesheet', $conversationFiles[1]->file->fileRole);
        self::assertNotNull($conversationFiles[1]->stepId);
    }

    public function testThePageCarriesTheOutcomeOfEachStepOfItsFilesOnceWithoutTheFileList(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $toolCallMessages = $this->buildToolCallMessages();
        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $toolCallMessages, $this->buildRounds());
        $agentInspectConversationFilesPage = new AgentInspectConversationFilesPage();
        foreach ($conversationFiles as $conversationFile) {
            $agentInspectConversationFilesPage->files->add($conversationFile);
        }

        $workspaceService->applyStepOutcomes($agentInspectConversationFilesPage, $toolCallMessages);

        $stepIds = array_values(array_unique(array_filter(array_map(static fn (AgentInspectConversationFile $file): ?string => $file->stepId, $conversationFiles))));
        self::assertCount(count($stepIds), $agentInspectConversationFilesPage->stepOutcomes->getElements(), 'one outcome per step');
        $stepOutcome = $agentInspectConversationFilesPage->stepOutcomes->first();
        self::assertNotNull($stepOutcome?->outcome?->actionKey);
        self::assertNull($stepOutcome?->outcome?->fileReferences, 'the files are the rows of the page');
    }

    public function testAFileTheReaderMayNotSeeInTheDriveCarriesItsScanStateButNoNodeSpaceOrDiff(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $this->buildToolCallMessages(), $this->buildRounds());
        $conversationFiles[0]->file->driveNodeId = 812;
        $conversationFiles[0]->file->driveSpaceId = 4;
        $conversationFiles[0]->file->driveFileVersionId = 3;
        $conversationFiles[0]->file->diffPreview = '+ <html>';
        $conversationFiles[0]->file->hasStoredDiff = true;
        $conversationFiles[1]->file->driveNodeId = 813;
        $agentConversationFileStates = new AgentConversationFileStates();
        $hiddenState = AgentConversationFileState::of(AgentConversationFileReference::buildReferenceKey('own', 'downloads/example.org/page.html'), AgentConversationFileState::STATE_PENDING_SCAN, false);
        $visibleState = AgentConversationFileState::of(AgentConversationFileReference::buildReferenceKey('own', 'downloads/example.org/style.css'), AgentConversationFileState::STATE_RELEASED, true);
        $visibleState->driveSpaceId = 4;
        $agentConversationFileStates->add($hiddenState, $visibleState);
        $workspaceService->fileStatesService = new AgentConversationFileStatesServiceAnsweringStates($agentConversationFileStates);

        $workspaceService->applyFileStatesForTest(new AIConversation(), $conversationFiles);

        self::assertSame(AgentConversationFileState::STATE_PENDING_SCAN, $conversationFiles[0]->state, 'the scan state is shown');
        self::assertFalse($conversationFiles[0]->isVisibleToReader);
        self::assertNull($conversationFiles[0]->file->driveNodeId, 'no node: it would open preview and download');
        self::assertNull($conversationFiles[0]->file->driveSpaceId);
        self::assertNull($conversationFiles[0]->file->driveFileVersionId);
        self::assertNull($conversationFiles[0]->file->diffPreview);
        self::assertFalse($conversationFiles[0]->file->hasStoredDiff);
        self::assertSame('downloads/example.org/page.html', $conversationFiles[0]->file->path, 'name and path stay');
        self::assertSame(813, $conversationFiles[1]->file->driveNodeId, 'a file the reader may see keeps its node');
        self::assertSame(4, $conversationFiles[1]->file->driveSpaceId);
    }

    public function testAStatusCheckThatRepeatsTheJobsIssueNamesNoSecondMissingFile(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $saveOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_STOPPED, ToolCallOutcomeTarget::url('https://example.com/wiki/Bike'));
        $saveOutcome->addIssue('logo', null, 'NOT_SAVED');
        $checkOutcome = ToolCallOutcome::of('web.downloadChecked', ToolCallOutcome::STATUS_PARTIAL, ToolCallOutcomeTarget::url('https://example.com/wiki/Bike'));
        $checkOutcome->addIssue('logo', null, 'NOT_SAVED');
        $otherSiteOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_PARTIAL, ToolCallOutcomeTarget::url('https://example.org/'));
        $otherSiteOutcome->addIssue('logo', null, 'NOT_SAVED');
        $saveMessage = $this->buildToolCallMessage(10, 'Browser.saveWebPage', $saveOutcome);
        $checkMessage = $this->buildToolCallMessage(11, 'Browser.getWebDownload', $checkOutcome);
        $otherSiteMessage = $this->buildToolCallMessage(5, 'Browser.saveWebPage', $otherSiteOutcome);
        $toolCallMessages = new AIConversationMessages();
        $toolCallMessages->add($otherSiteMessage, $saveMessage, $checkMessage);

        $missingFiles = $workspaceService->buildMissingFilesForTest($toolCallMessages, $this->buildRounds());

        self::assertSame(2, $missingFiles->count(), 'one per target, subject and reason');
        $missingFilesOfBike = array_values(array_filter($missingFiles->getElements(), static fn (AgentInspectMissingFile $missingFile): bool => $missingFile->targetLabel === 'example.com/wiki/Bike'));
        self::assertCount(1, $missingFilesOfBike);
        self::assertSame('Browser.saveWebPage', $missingFilesOfBike[0]->toolName, 'the call that missed it keeps the entry');
    }

    public function testPostedAndShownAreDerivedOnRead(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $workspaceService->shownWidgetsText = '{"type":"files","paths":["downloads/example.org/style.css"]}';
        $toolCallMessages = $this->buildToolCallMessages();
        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $toolCallMessages, $this->buildRounds());
        $conversationFiles[0]->file->driveNodeId = 812;

        $workspaceService->applyShownAndPostedForTest(new AIConversation(), $conversationFiles, $toolCallMessages);

        self::assertTrue($conversationFiles[0]->isPosted, 'the chat post named the drive node');
        self::assertFalse($conversationFiles[0]->isShown);
        self::assertTrue($conversationFiles[1]->isShown);
        self::assertFalse($conversationFiles[1]->isPosted);
    }

    public function testFiltersAndMissingFiles(): void
    {
        $workspaceService = new AgentConversationWorkspaceServiceProbe();
        $toolCallMessages = $this->buildToolCallMessages();
        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $toolCallMessages, $this->buildRounds());
        $conversationFiles[0]->state = 'RELEASED';

        $query = new AgentInspectConversationFilesQuery();
        $query->states = AgentInspectConversationFilesQuery::splitCodes('unknown');
        self::assertFalse($workspaceService->matchesFiltersForTest($conversationFiles[0], $query));
        self::assertTrue($workspaceService->matchesFiltersForTest($conversationFiles[1], $query));
        $query = new AgentInspectConversationFilesQuery();
        $query->turnNumber = 1;
        self::assertFalse($workspaceService->matchesFiltersForTest($conversationFiles[0], $query));
        self::assertTrue($workspaceService->matchesFiltersForTest($conversationFiles[0], $query, false), 'the round counts ignore the round filter');
        $query = new AgentInspectConversationFilesQuery();
        $query->agentBackgroundJobId = 44;
        self::assertTrue($workspaceService->matchesFiltersForTest($conversationFiles[0], $query));
        self::assertFalse($workspaceService->matchesFiltersForTest($conversationFiles[1], $query));

        $missingFiles = $workspaceService->buildMissingFilesForTest($toolCallMessages, $this->buildRounds());
        self::assertSame(1, $missingFiles->count(), 'the issue of the chat post is no missing file');
        self::assertSame('Logo', $missingFiles->first()?->subjectLabel);
        self::assertSame('NOT_FOUND', $missingFiles->first()?->reasonCode);
        self::assertSame(2, $missingFiles->first()?->turnNumber);
    }

    protected function buildRounds(): AgentConversationRounds
    {
        $agentConversationRounds = new AgentConversationRounds();
        $firstRound = new AgentConversationRound();
        $firstRound->turnNumber = 1;
        $firstRound->toolCallMessageIds = [5];
        $secondRound = new AgentConversationRound();
        $secondRound->turnNumber = 2;
        $secondRound->toolCallMessageIds = [10, 11];
        $agentConversationRounds->add($firstRound, $secondRound);
        return $agentConversationRounds;
    }

    protected function buildFileChanges(): AIConversationFileChanges
    {
        $fileChange = new AIConversationFileChange();
        $fileChange->id = 900;
        $fileChange->aiConversationMessageId = 10;
        $fileChange->mountName = 'own';
        $fileChange->path = 'downloads/example.org/page.html';
        $fileChange->changeType = AIConversationFileChange::CHANGE_DOWNLOADED;
        $fileChange->agentBackgroundJobId = 44;
        $fileChange->sourceUrl = 'example.org/about';
        $fileChanges = new AIConversationFileChanges();
        $fileChanges->add($fileChange);
        return $fileChanges;
    }

    /** The two tool-call rows of the second round, keyed by id */
    protected function buildToolCallMessages(): AIConversationMessages
    {
        $saveOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_PARTIAL, ToolCallOutcomeTarget::url('https://example.org/'));
        $saveOutcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/example.org/page.html', 'pageText', null, null, null, 'own'));
        $saveOutcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/example.org/style.css', 'stylesheet', null, null, null, 'own'));
        $saveOutcome->addIssue('logo', 'Logo', 'NOT_FOUND');
        $postOutcome = ToolCallOutcome::of('chat.posted', ToolCallOutcome::STATUS_DONE, ToolCallOutcomeTarget::of(ToolCallOutcomeTarget::KIND_CHANNEL, '#int-support'));
        $postOutcome->addFileReference(ToolCallOutcomeFileReference::of('page.html', 'posted', null, null, 812));
        $postOutcome->addIssue('preview', 'Preview', 'TOO_LARGE');
        $toolCallMessages = new AIConversationMessages();
        $saveMessage = $this->buildToolCallMessage(10, 'Browser.saveWebPage', $saveOutcome);
        $postMessage = $this->buildToolCallMessage(11, 'Agent.Connections.postChatMessage', $postOutcome);
        $toolCallMessages->add($saveMessage, $postMessage);
        return $toolCallMessages;
    }

    protected function buildToolCallMessage(int $messageId, string $toolName, ToolCallOutcome $toolCallOutcome): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $messageId;
        $message->aiConversationId = 3;
        $message->indexInConversation = $messageId;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $toolCall = new ToolCall();
        $toolCall->name = $toolName;
        $toolCall->toolCallId = 'call-' . $messageId;
        $toolCall->outcome = $toolCallOutcome;
        $message->toolCall = $toolCall;
        return $message;
    }
}
