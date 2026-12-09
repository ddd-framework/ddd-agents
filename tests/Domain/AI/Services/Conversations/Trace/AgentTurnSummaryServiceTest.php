<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReference;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeFileReference;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceNotableIssue;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnSummary;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTurnSummaryService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The round summary and the "Auffällig" rules: attempts of one key are numbered and
 * grouped, a group without success is notable once, a call over the detach window is notable, a failed call outside a
 * group is notable; files and runs are counted.
 */
class AgentTurnSummaryServiceTest extends UnitTestCase
{
    public function testAttemptsOfOneKeyAreNumberedAndAGroupWithoutSuccessIsNotable(): void
    {
        $agentTurnTrace = $this->buildTurn(3);
        $step1 = $this->buildStep('m1.call', ToolCallOutcome::STATUS_NOTHING, 'logo@example.org');
        $step2 = $this->buildStep('m2.call', ToolCallOutcome::STATUS_FAILED, 'logo@example.org');
        $step3 = $this->buildStep('m3.call', ToolCallOutcome::STATUS_NOTHING, 'logo@example.org');
        $step4 = $this->buildStep('m4.call', ToolCallOutcome::STATUS_DONE, 'page@example.org');
        $agentTurnTrace->steps->add($step1, $step2, $step3, $step4);

        (new AgentTurnSummaryService())->applySummary($agentTurnTrace);

        $agentTurnSummary = $agentTurnTrace->summary;
        self::assertInstanceOf(AgentTurnSummary::class, $agentTurnSummary);
        self::assertSame(4, $agentTurnSummary->stepCount);
        self::assertSame(1, $agentTurnSummary->attemptGroups?->count(), 'a key of one call forms no group');
        $attemptGroup = $agentTurnSummary->attemptGroups->first();
        self::assertSame(['m1.call', 'm2.call', 'm3.call'], $attemptGroup->stepIds);
        self::assertFalse($attemptGroup->hasDone);
        $steps = array_values($agentTurnTrace->steps->getElements());
        self::assertSame([1, 2, 3, null], array_map(static fn (AgentTraceStep $step): ?int => $step->attemptNumber, $steps));
        self::assertSame(3, $steps[0]->attemptCount);

        $notableKinds = array_map(static fn (AgentTraceNotableIssue $issue): string => $issue->kind, $agentTurnSummary->notableIssues?->getElements() ?? []);
        self::assertSame([AgentTraceNotableIssue::KIND_ATTEMPTS_WITHOUT_SUCCESS], array_values($notableKinds), 'the failed member of a group is no separate finding');
        $notableIssue = $agentTurnSummary->notableIssues->first();
        self::assertSame(3, $notableIssue->count);
        self::assertSame(3, $notableIssue->turnNumber);
        self::assertSame('m1.call', $notableIssue->stepId);
        self::assertSame('NOT_FOUND', $notableIssue->reasonCode);
    }

    public function testAGroupWithADoneAttemptIsNotNotableAndARunningRoundWaits(): void
    {
        $agentTurnTrace = $this->buildTurn(1);
        $step1 = $this->buildStep('m1.call', ToolCallOutcome::STATUS_NOTHING, 'logo@example.org');
        $step2 = $this->buildStep('m2.call', ToolCallOutcome::STATUS_DONE, 'logo@example.org');
        $agentTurnTrace->steps->add($step1, $step2);
        (new AgentTurnSummaryService())->applySummary($agentTurnTrace);
        self::assertNull($agentTurnTrace->summary->notableIssues);
        self::assertTrue($agentTurnTrace->summary->attemptGroups->first()->hasDone);

        $runningTurnTrace = $this->buildTurn(2);
        $runningTurnTrace->isRunning = true;
        $step1 = $this->buildStep('m5.call', ToolCallOutcome::STATUS_NOTHING, 'logo@example.org');
        $step2 = $this->buildStep('m6.call', ToolCallOutcome::STATUS_NOTHING, 'logo@example.org');
        $runningTurnTrace->steps->add($step1, $step2);
        (new AgentTurnSummaryService())->applySummary($runningTurnTrace);
        self::assertNull($runningTurnTrace->summary->notableIssues, 'a running round may still succeed');
        self::assertSame(AgentTurnSummary::OUTCOME_RUNNING, $runningTurnTrace->summary->outcomeState);
    }

    public function testACallOverTheDetachWindowAndAFailedCallAreNotableAndFilesAndRunsAreCounted(): void
    {
        $agentTurnTrace = $this->buildTurn(2);
        $longStep = $this->buildStep('m7.call', ToolCallOutcome::STATUS_DONE, null);
        $longStep->runsAsBackgroundJobTool = true;
        $longStep->foregroundMs = 187_000;
        $longStep->detachWindowMs = 30_000;
        $longStep->outcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/a.png', 'image'));
        $longStep->outcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/b.png', 'image'));
        $failedStep = $this->buildStep('m8.call', ToolCallOutcome::STATUS_FAILED, null);
        $agentTurnTrace->steps->add($longStep, $failedStep);

        (new AgentTurnSummaryService())->applySummary($agentTurnTrace);

        $agentTurnSummary = $agentTurnTrace->summary;
        self::assertSame(2, $agentTurnSummary->fileCount);
        self::assertSame(1, $agentTurnSummary->runCount);
        $notableIssues = array_values($agentTurnSummary->notableIssues->getElements());
        self::assertSame(AgentTraceNotableIssue::KIND_OVER_DETACH_WINDOW, $notableIssues[0]->kind);
        self::assertSame(187_000, $notableIssues[0]->valueMs);
        self::assertSame(30_000, $notableIssues[0]->limitMs);
        self::assertSame(AgentTraceNotableIssue::KIND_STEP_FAILED, $notableIssues[1]->kind);
        self::assertSame('m8.call', $notableIssues[1]->stepId);
    }

    public function testFilesTheReaderMayNotSeeLoseNodeSpaceAndDiffButKeepTheirScanCount(): void
    {
        $agentTurnTrace = $this->buildTurn(1);
        $agentTraceStep = $this->buildStep('m3.call', ToolCallOutcome::STATUS_DONE, null);
        $hiddenFileChange = new AgentTraceFileChange();
        $hiddenFileChange->mountName = 'own';
        $hiddenFileChange->path = 'downloads/a.png';
        $hiddenFileChange->driveNodeId = 5;
        $hiddenFileChange->driveSpaceId = 6;
        $hiddenFileChange->diffPreview = '+ a';
        $agentTraceStep->fileChanges->add($hiddenFileChange);
        $agentTraceStep->outcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/b.png', 'image', null, null, 7, 'own'));
        $agentTraceStep->outcome->addFileReference(ToolCallOutcomeFileReference::of('downloads/c.png', 'image', null, null, 8, 'own'));
        $agentTurnTrace->steps->add($agentTraceStep);
        $agentTurnSummaryService = new AgentTurnSummaryService();
        $agentTurnSummaryService->applySummary($agentTurnTrace);
        $agentTurnTraces = new AgentTurnTraces();
        $agentTurnTraces->add($agentTurnTrace);
        $agentConversationFileStates = new AgentConversationFileStates();
        $hiddenChangeState = AgentConversationFileState::of(AgentConversationFileReference::buildReferenceKey('own', 'downloads/a.png'), AgentConversationFileState::STATE_PENDING_SCAN, false);
        $hiddenOutcomeState = AgentConversationFileState::of(AgentConversationFileReference::buildReferenceKey('own', 'downloads/b.png'), AgentConversationFileState::STATE_PENDING_SCAN, false);
        $visibleState = AgentConversationFileState::of(AgentConversationFileReference::buildReferenceKey('own', 'downloads/c.png'), AgentConversationFileState::STATE_RELEASED, true);
        $agentConversationFileStates->add($hiddenChangeState, $hiddenOutcomeState, $visibleState);

        $agentTurnSummaryService->applyFileStates($agentTurnTraces, $agentConversationFileStates);

        self::assertNull($hiddenFileChange->driveNodeId, 'no node: it would open preview and download');
        self::assertNull($hiddenFileChange->driveSpaceId);
        self::assertNull($hiddenFileChange->diffPreview);
        self::assertSame('downloads/a.png', $hiddenFileChange->path);
        $outcomeFileReferences = array_values($agentTraceStep->outcome->fileReferences->getElements());
        self::assertNull($outcomeFileReferences[0]->driveNodeId);
        self::assertSame(8, $outcomeFileReferences[1]->driveNodeId, 'a file the reader may see keeps its node');
        self::assertSame(2, $agentTraceStep->pendingScanFileCount, 'the scan state still counts for the step');
    }

    protected function buildTurn(int $turnNumber): AgentTurnTrace
    {
        $agentTurnTrace = new AgentTurnTrace();
        $agentTurnTrace->turnNumber = $turnNumber;
        return $agentTurnTrace;
    }

    protected function buildStep(string $stepId, string $outcomeStatus, ?string $attemptKey): AgentTraceStep
    {
        $agentTraceStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_TOOL_CALL);
        $agentTraceStep->stepId = $stepId;
        $agentTraceStep->toolName = 'Browser.browserExportAssets';
        $agentTraceStep->status = 'COMPLETED';
        $toolCallOutcome = ToolCallOutcome::of('web.assetsExported', $outcomeStatus, ToolCallOutcomeTarget::url('https://example.org/'));
        if ($outcomeStatus !== ToolCallOutcome::STATUS_DONE) {
            $toolCallOutcome->addIssue('logo', 'Logo', 'NOT_FOUND');
        }
        $toolCallOutcome->setAttemptKey($attemptKey);
        $agentTraceStep->outcome = $toolCallOutcome;
        return $agentTraceStep;
    }
}
