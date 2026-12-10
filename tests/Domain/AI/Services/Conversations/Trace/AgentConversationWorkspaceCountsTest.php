<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeFileReference;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhase;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The one count of the conversation view: each file once, at the first step that stored or named it (so the steps add
 * up to the round and the rounds to the conversation); the runs of a conversation with the rule of the counted runs.
 */
class AgentConversationWorkspaceCountsTest extends UnitTestCase
{
    public function testAFileStoredByACallAndAgainByItsJobsCheckCountsOnceAtTheFirstStep(): void
    {
        $workspaceService = new AgentConversationWorkspaceCountsProbe();
        $workspaceService->fixtureFileChanges = $this->buildFileChanges();

        $fileCountsByStepId = $workspaceService->countFilesByStepIdOfFileChanges($workspaceService->fixtureFileChanges, $this->buildMessages());

        $saveStepId = AgentTraceStep::buildStepIdOfMessage(10, 2, AgentTraceStep::STEP_PART_CALL);
        $checkStepId = AgentTraceStep::buildStepIdOfMessage(11, 3, AgentTraceStep::STEP_PART_CALL);
        self::assertSame(2, $fileCountsByStepId[$saveStepId], 'page.html and logo.png of the save: the check stores page.html again, it stays at the save');
        self::assertSame(1, $fileCountsByStepId[$checkStepId], 'the check adds only the image it stored first');
        self::assertSame(3, array_sum($fileCountsByStepId), 'three files, each once');
    }

    public function testTheListedFileCarriesTheFactsOfItsNewestChange(): void
    {
        $workspaceService = new AgentConversationWorkspaceCountsProbe();
        $conversationFiles = $workspaceService->buildConversationFilesForTest($this->buildFileChanges(), $this->buildMessages(), null);

        $pageFiles = array_values(array_filter($conversationFiles, static fn ($conversationFile): bool => $conversationFile->file->path === 'web/example.org/page.html'));
        self::assertCount(1, $pageFiles);
        self::assertSame(AgentTraceStep::buildStepIdOfMessage(10, 2, AgentTraceStep::STEP_PART_CALL), $pageFiles[0]->stepId);
        self::assertSame(2048, $pageFiles[0]->file->sizeAfter, 'the size of the newer change');
    }

    public function testACallThatAnnouncesAJobIsARunAndAShortReadIsListedButNotCounted(): void
    {
        $workspaceService = new AgentConversationWorkspaceCountsProbe();
        $workspaceService->fixtureFileChanges = $this->buildFileChanges();
        $workspaceService->fixtureMessages = $this->buildMessages();
        $backgroundJob = new AgentBackgroundJob();
        $backgroundJob->id = 276;
        $backgroundJob->toolCallMessageId = 11;
        $backgroundJob->state = AgentBackgroundJob::STATE_SUCCEEDED;
        $backgroundJobs = new AgentBackgroundJobs();
        $backgroundJobs->add($backgroundJob);

        $agentInspectRunsPage = $workspaceService->findRuns($this->buildConversation(), $backgroundJobs, null);

        $runsByMessageId = [];
        foreach ($agentInspectRunsPage->runs->getElements() as $agentInspectRun) {
            $runsByMessageId[$agentInspectRun->toolCallMessageId] = $agentInspectRun;
        }
        self::assertArrayHasKey(10, $runsByMessageId, 'the page save announced a job by its phase: a run, though its tool carries no attribute');
        self::assertSame(AgentInspectRun::KIND_IN_STEP, $runsByMessageId[10]->kind);
        self::assertTrue($runsByMessageId[10]->isCounted, 'it stored files');
        self::assertSame(AgentInspectRun::KIND_JOB, $runsByMessageId[11]->kind, 'the job names the check as its start');
        self::assertSame(AgentTraceStep::buildStepIdOfMessage(11, 3, AgentTraceStep::STEP_PART_CALL), $runsByMessageId[11]->stepId, 'the job run links to its step');
        self::assertArrayHasKey(12, $runsByMessageId);
        self::assertFalse($runsByMessageId[12]->isCounted, 'a short read without files or a notice is listed, not counted');
        self::assertSame(2, $agentInspectRunsPage->countedRunCount);
        self::assertSame(2, $agentInspectRunsPage->roundCounts->first()?->count, 'the round chip counts the counted runs');
        self::assertFalse($agentInspectRunsPage->hasRunningRun);
    }

    public function testTheRuleOfTheCountedRuns(): void
    {
        self::assertTrue(AgentInspectRun::countsAsRun(true, 0, null, false, false), 'detached');
        self::assertTrue(AgentInspectRun::countsAsRun(false, 2, null, false, false), 'files');
        self::assertTrue(AgentInspectRun::countsAsRun(false, 0, null, true, false), 'failed');
        self::assertTrue(AgentInspectRun::countsAsRun(false, 0, null, false, true), 'over the detach window');
        $partialOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_DONE);
        $partialOutcome->addIssue('logo', 'Logo', 'NOT_FOUND');
        self::assertTrue(AgentInspectRun::countsAsRun(false, 0, $partialOutcome, false, false), 'a notice of its outcome');
        self::assertFalse(AgentInspectRun::countsAsRun(false, 0, ToolCallOutcome::of('web.pageRead'), false, false), 'a short read');
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 3;
        $conversation->runState = 'IDLE';
        return $conversation;
    }

    protected function buildFileChanges(): AIConversationFileChanges
    {
        $fileChanges = new AIConversationFileChanges();
        $fileChanges->setAddAsChild(false);
        foreach ([[900, 10, 'web/example.org/page.html', 1024, null], [901, 10, 'web/example.org/logo.png', 300, null], [902, 11, 'web/example.org/page.html', 2048, 276], [903, 11, 'web/example.org/hero.webp', 900, 276]] as [$fileChangeId, $messageId, $path, $size, $jobId]) {
            $fileChange = new AIConversationFileChange();
            $fileChange->id = $fileChangeId;
            $fileChange->aiConversationMessageId = $messageId;
            $fileChange->mountName = 'own';
            $fileChange->path = $path;
            $fileChange->sizeAfter = $size;
            $fileChange->changeType = AIConversationFileChange::CHANGE_DOWNLOADED;
            $fileChange->agentBackgroundJobId = $jobId;
            $fileChanges->add($fileChange);
        }
        return $fileChanges;
    }

    /** One round: the owner's request, a page save that announced a job, its check (the job's start), a short read */
    protected function buildMessages(): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        $messages->setAddAsChild(false);
        $request = new AIConversationMessage();
        $request->id = 9;
        $request->aiConversationId = 3;
        $request->indexInConversation = 1;
        $request->role = AIConversationMessage::ROLE_USER;
        $request->authorType = AIConversationMessage::AUTHOR_USER;
        $request->messageType = AIConversationMessage::MESSAGE_TEXT;
        $request->message = 'save the page';
        $saveOutcome = ToolCallOutcome::of('web.pageSaved', ToolCallOutcome::STATUS_DONE, ToolCallOutcomeTarget::url('https://example.org/'));
        $saveOutcome->addFileReference(ToolCallOutcomeFileReference::of('web/example.org/page.html', 'pageText', null, null, null, 'own'));
        $capturePhase = ToolCallPhase::start('capture', 30, true, ToolCallPhase::FOLLOWED_BY_BACKGROUND_JOB);
        $capturePhase->end();
        $saveOutcome->addPhase($capturePhase);
        $checkOutcome = ToolCallOutcome::of('web.downloadChecked', ToolCallOutcome::STATUS_DONE, ToolCallOutcomeTarget::url('https://example.org/'));
        $readOutcome = ToolCallOutcome::of('web.pageRead', ToolCallOutcome::STATUS_DONE, ToolCallOutcomeTarget::url('https://example.org/'));
        $readPhase = ToolCallPhase::start('capture', 30, true, ToolCallPhase::FOLLOWED_BY_BACKGROUND_JOB);
        $readPhase->end();
        $readOutcome->addPhase($readPhase);
        $saveMessage = $this->buildToolCallMessage(10, 2, 'saveWebPage', $saveOutcome);
        $checkMessage = $this->buildToolCallMessage(11, 3, 'getWebDownload', $checkOutcome);
        $readMessage = $this->buildToolCallMessage(12, 4, 'readWebPage', $readOutcome);
        $messages->add($request, $saveMessage, $checkMessage, $readMessage);
        return $messages;
    }

    protected function buildToolCallMessage(int $messageId, int $index, string $toolName, ToolCallOutcome $toolCallOutcome): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $messageId;
        $message->aiConversationId = 3;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $toolCall = new ToolCall();
        $toolCall->name = $toolName;
        $toolCall->toolCallId = 'call-' . $messageId;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->durationSeconds = 2.0;
        $toolCall->outcome = $toolCallOutcome;
        $message->toolCall = $toolCall;
        return $message;
    }
}
