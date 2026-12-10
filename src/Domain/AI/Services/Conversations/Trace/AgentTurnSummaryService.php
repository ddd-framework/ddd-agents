<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReference;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceAttemptGroup;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceAttemptGroups;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceNotableIssue;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceNotableIssues;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSteps;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnSummary;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Infrastructure\Services\Service;

/**
 * The round summary and the "Auffällig" rules of the conversation view: derived from the turn's steps and the calls' outcomes, never stored and never written by
 * a model. One place for every rule, so a host changes a rule by a same-path subclass:
 *
 * - attempt groups: tool calls of the round with the same attempt key (two or more), each step numbered "n/m";
 * - ATTEMPTS_WITHOUT_SUCCESS: a group none of whose calls reached DONE (the round still running excepted);
 * - OVER_DETACH_WINDOW: a call of a background-job tool that held the turn longer than the detach window;
 * - FILES_NOT_RELEASED: files the round's calls stored that the drive has not released (pending scan, blocked,
 *   quarantined) for the reader, one issue per round;
 * - STEP_FAILED: a tool call that failed, or whose outcome says FAILED, and which is no attempt of a group (the group
 *   reports it).
 *
 * The same derivation feeds the inspection and the owner's own chat.
 */
class AgentTurnSummaryService extends Service
{
    /**
     * Numbers the attempts of the turn and builds its summary (without the file-state rule: {@see applyFileStates()}).
     * Call before the turn is reduced to RESULT.
     */
    public function applySummary(AgentTurnTrace $agentTurnTrace, ?string $originAuthorName = null, ?string $originPlace = null, ?string $originProvider = null): void
    {
        $agentTurnSummary = new AgentTurnSummary();
        $agentTurnSummary->originAuthorKind = $agentTurnTrace->initiatorAuthor;
        $agentTurnSummary->originAuthorName = $originAuthorName;
        $agentTurnSummary->originPlace = $originPlace;
        $agentTurnSummary->originProvider = $originProvider;
        $agentTurnSummary->outcomeState = $this->resolveOutcomeState($agentTurnTrace);
        $agentTurnSummary->answerExcerpt = $this->buildAnswerExcerpt($agentTurnTrace);
        $agentTurnSummary->durationMs = $agentTurnTrace->durationMs ?? $this->measureDurationMs($agentTurnTrace);
        $agentTurnSummary->costInUSD = $agentTurnTrace->costInUSD;
        $agentTurnSummary->requestCount = $agentTurnTrace->modelCallCount;
        $toolCallSteps = $this->findToolCallSteps($agentTurnTrace);
        $agentTurnSummary->stepCount = $toolCallSteps->count();
        foreach ($toolCallSteps->getElements() as $toolCallStep) {
            $agentTurnSummary->fileCount += $this->countFilesOfStep($toolCallStep);
            // a run: a call of a background-job tool, a call that announced a job, or a call that started a job of its
            // own (a site download); it counts only by the rule of the counted runs (a short read does not)
            if (($toolCallStep->runsAsBackgroundJobTool || ($toolCallStep->backgroundJob ?? null) !== null) && $toolCallStep->resultOfBackgroundJobId === null) {
                $toolCallStep->isCountedRun = AgentInspectRun::countsAsRun(
                    ($toolCallStep->backgroundJob ?? null) !== null,
                    $this->countFilesOfStep($toolCallStep),
                    $toolCallStep->outcome,
                    $this->isFailedStep($toolCallStep),
                    $toolCallStep->exceedsDetachWindow()
                );
                if ($toolCallStep->isCountedRun) {
                    $agentTurnSummary->runCount++;
                }
            }
        }
        $agentTurnSummary->attemptGroups = $this->applyAttemptGroups($toolCallSteps);
        $agentTurnSummary->notableIssues = $this->deriveNotableIssues($agentTurnTrace, $toolCallSteps, $agentTurnSummary->attemptGroups);
        $agentTurnTrace->summary = $agentTurnSummary;
    }

    /**
     * The files of the window's tool-call steps as references for one state read (their file changes and the files
     * their outcomes name).
     */
    public function collectFileReferencesOfTurns(AgentTurnTraces $agentTurnTraces): AgentConversationFileReferences
    {
        $agentConversationFileReferences = new AgentConversationFileReferences();
        foreach ($agentTurnTraces->getElements() as $agentTurnTrace) {
            foreach ($this->findToolCallSteps($agentTurnTrace)->getElements() as $toolCallStep) {
                foreach ($this->collectFileReferencesOfStep($toolCallStep)->getElements() as $agentConversationFileReference) {
                    $agentConversationFileReferences->add($agentConversationFileReference);
                }
            }
        }
        return $agentConversationFileReferences;
    }

    /**
     * The file-state rule: one FILES_NOT_RELEASED issue per round whose files the drive has not released for the
     * reader; added to the round's summary and to the union of the window.
     */
    public function applyFileStates(AgentTurnTraces $agentTurnTraces, AgentConversationFileStates $agentConversationFileStates): void
    {
        if ($agentConversationFileStates->count() === 0) {
            return;
        }
        foreach ($agentTurnTraces->getElements() as $agentTurnTrace) {
            $toolCallSteps = $this->findToolCallSteps($agentTurnTrace);
            foreach ($toolCallSteps->getElements() as $toolCallStep) {
                $this->removeDriveFactsOfFilesNotVisibleToReader($toolCallStep, $agentConversationFileStates);
            }
            if ($agentTurnTrace->summary === null) {
                continue;
            }
            $notReleasedCount = 0;
            $firstStepId = null;
            foreach ($toolCallSteps->getElements() as $toolCallStep) {
                foreach ($this->collectFileReferencesOfStep($toolCallStep)->getElements() as $agentConversationFileReference) {
                    $agentConversationFileState = $agentConversationFileStates->findOfReferenceKey($agentConversationFileReference->referenceKey);
                    if ($agentConversationFileState?->isNotReleased()) {
                        $notReleasedCount++;
                        $firstStepId ??= $toolCallStep->stepId;
                    }
                    // the step's chip "N in Prüfung"
                    if ($agentConversationFileState?->state === AgentConversationFileState::STATE_PENDING_SCAN) {
                        $toolCallStep->pendingScanFileCount = ($toolCallStep->pendingScanFileCount ?? 0) + 1;
                    }
                }
            }
            if ($notReleasedCount === 0) {
                continue;
            }
            $agentTraceNotableIssue = AgentTraceNotableIssue::of(AgentTraceNotableIssue::KIND_FILES_NOT_RELEASED, $agentTurnTrace->turnNumber, $firstStepId);
            $agentTraceNotableIssue->count = $notReleasedCount;
            $agentTurnTrace->summary->notableIssues ??= new AgentTraceNotableIssues();
            $agentTurnTrace->summary->notableIssues->add($agentTraceNotableIssue);
        }
    }

    /**
     * Removes node, space, versions and diff preview of the step's files the reader may not see in the drive (state
     * answered with `isVisibleToReader` false): they open preview and download. Path, name and counts stay.
     */
    protected function removeDriveFactsOfFilesNotVisibleToReader(AgentTraceStep $agentTraceStep, AgentConversationFileStates $agentConversationFileStates): void
    {
        foreach (isset($agentTraceStep->fileChanges) ? $agentTraceStep->fileChanges->getElements() : [] as $agentTraceFileChange) {
            $agentConversationFileState = $agentConversationFileStates->findOfReferenceKey(AgentConversationFileReference::buildReferenceKey($agentTraceFileChange->mountName, (string)($agentTraceFileChange->path ?? '')));
            if ($agentConversationFileState !== null && !$agentConversationFileState->isVisibleToReader) {
                $agentTraceFileChange->removeDriveFactsBeyondReaderRights();
            }
        }
        foreach ($agentTraceStep->outcome?->fileReferences?->getElements() ?? [] as $toolCallOutcomeFileReference) {
            $agentConversationFileState = $agentConversationFileStates->findOfReferenceKey(AgentConversationFileReference::buildReferenceKey($toolCallOutcomeFileReference->mountName, $toolCallOutcomeFileReference->path));
            if ($agentConversationFileState !== null && !$agentConversationFileState->isVisibleToReader) {
                $toolCallOutcomeFileReference->removeDriveFactsBeyondReaderRights();
            }
        }
    }

    /** The union of the rounds' notable issues (the conversation head: "Auffällig im Gespräch"), oldest round first */
    public function collectNotableIssuesOfTurns(AgentTurnTraces $agentTurnTraces): AgentTraceNotableIssues
    {
        $agentTraceNotableIssues = new AgentTraceNotableIssues();
        foreach ($agentTurnTraces->getElements() as $agentTurnTrace) {
            foreach ($agentTurnTrace->summary?->notableIssues?->getElements() ?? [] as $agentTraceNotableIssue) {
                $agentTraceNotableIssues->add($agentTraceNotableIssue);
            }
        }
        return $agentTraceNotableIssues;
    }

    public function resolveOutcomeState(AgentTurnTrace $agentTurnTrace): string
    {
        if ($agentTurnTrace->isRunning) {
            return AgentTurnSummary::OUTCOME_RUNNING;
        }
        if ($agentTurnTrace->isStoppedByOwner) {
            return AgentTurnSummary::OUTCOME_STOPPED;
        }
        foreach ($agentTurnTrace->steps->getElements() as $agentTraceStep) {
            if ($agentTraceStep->isAwaitingOwnerClick || $agentTraceStep->wasHeldForOwnerConsent) {
                return AgentTurnSummary::OUTCOME_AWAITING_APPROVAL;
            }
        }
        return match ($agentTurnTrace->outcome) {
            AIConversationTurnEvent::OUTCOME_CANCELLED, AIConversationTurnEvent::OUTCOME_SUPERSEDED => AgentTurnSummary::OUTCOME_CANCELLED,
            AIConversationTurnEvent::OUTCOME_FAILED, AIConversationTurnEvent::OUTCOME_GAVE_UP, AIConversationTurnEvent::OUTCOME_EXPIRED => AgentTurnSummary::OUTCOME_FAILED,
            default => AgentTurnSummary::OUTCOME_ANSWERED,
        };
    }

    /** The tool-call steps of the turn that ran a tool (no load, plan or widget steps), in order */
    public function findToolCallSteps(AgentTurnTrace $agentTurnTrace): AgentTraceSteps
    {
        $toolCallSteps = new AgentTraceSteps();
        foreach ($agentTurnTrace->steps->getElements() as $agentTraceStep) {
            if ($agentTraceStep->kind === AgentTraceStep::KIND_TOOL_CALL) {
                $toolCallSteps->add($agentTraceStep);
            }
        }
        return $toolCallSteps;
    }

    /**
     * Groups the steps by attempt key and numbers them; a key of one call forms no group.
     */
    protected function applyAttemptGroups(AgentTraceSteps $toolCallSteps): ?AgentTraceAttemptGroups
    {
        $stepsByAttemptKey = [];
        foreach ($toolCallSteps->getElements() as $toolCallStep) {
            $attemptKey = $toolCallStep->outcome?->attemptKey;
            if ($attemptKey !== null && $attemptKey !== '' && $toolCallStep->resultOfBackgroundJobId === null) {
                $stepsByAttemptKey[$attemptKey][] = $toolCallStep;
            }
        }
        $agentTraceAttemptGroups = new AgentTraceAttemptGroups();
        foreach ($stepsByAttemptKey as $attemptKey => $stepsOfKey) {
            if (count($stepsOfKey) < 2) {
                continue;
            }
            $agentTraceAttemptGroup = new AgentTraceAttemptGroup();
            $agentTraceAttemptGroup->attemptKey = (string)$attemptKey;
            $agentTraceAttemptGroup->attemptCount = count($stepsOfKey);
            foreach ($stepsOfKey as $attemptPosition => $stepOfKey) {
                $stepOfKey->attemptNumber = $attemptPosition + 1;
                $stepOfKey->attemptCount = count($stepsOfKey);
                $agentTraceAttemptGroup->stepIds[] = (string)$stepOfKey->stepId;
                $stepOutcome = $stepOfKey->outcome;
                if ($stepOutcome?->status === ToolCallOutcome::STATUS_DONE && $stepOfKey->status !== AIConversationMessage::STATUS_FAILED) {
                    $agentTraceAttemptGroup->hasDone = true;
                }
                $firstIssue = $stepOutcome?->issues?->first();
                if ($firstIssue !== null) {
                    $agentTraceAttemptGroup->subjectKey = $firstIssue->subjectKey;
                    $agentTraceAttemptGroup->subjectLabel = $firstIssue->subjectLabel ?? $agentTraceAttemptGroup->subjectLabel;
                    $agentTraceAttemptGroup->lastReasonCode = $firstIssue->reasonCode;
                }
                $agentTraceAttemptGroup->subjectLabel ??= $stepOutcome?->target?->label;
            }
            $agentTraceAttemptGroups->add($agentTraceAttemptGroup);
        }
        return $agentTraceAttemptGroups->count() > 0 ? $agentTraceAttemptGroups : null;
    }

    /**
     * The step-based rules (attempts, detach window, failed steps); the file-state rule follows in
     * {@see applyFileStates()}.
     */
    protected function deriveNotableIssues(AgentTurnTrace $agentTurnTrace, AgentTraceSteps $toolCallSteps, ?AgentTraceAttemptGroups $agentTraceAttemptGroups): ?AgentTraceNotableIssues
    {
        $agentTraceNotableIssues = new AgentTraceNotableIssues();
        $stepIdsOfGroups = [];
        foreach ($agentTraceAttemptGroups?->getElements() ?? [] as $agentTraceAttemptGroup) {
            foreach ($agentTraceAttemptGroup->stepIds as $stepIdOfGroup) {
                $stepIdsOfGroups[$stepIdOfGroup] = true;
            }
            if ($agentTraceAttemptGroup->hasDone || $agentTurnTrace->isRunning) {
                continue;
            }
            $agentTraceNotableIssue = AgentTraceNotableIssue::of(AgentTraceNotableIssue::KIND_ATTEMPTS_WITHOUT_SUCCESS, $agentTurnTrace->turnNumber, $agentTraceAttemptGroup->stepIds[0] ?? null);
            $agentTraceNotableIssue->attemptKey = $agentTraceAttemptGroup->attemptKey;
            $agentTraceNotableIssue->subjectKey = $agentTraceAttemptGroup->subjectKey;
            $agentTraceNotableIssue->subjectLabel = $agentTraceAttemptGroup->subjectLabel;
            $agentTraceNotableIssue->reasonCode = $agentTraceAttemptGroup->lastReasonCode;
            $agentTraceNotableIssue->count = $agentTraceAttemptGroup->attemptCount;
            $agentTraceNotableIssues->add($agentTraceNotableIssue);
        }
        foreach ($toolCallSteps->getElements() as $toolCallStep) {
            if ($toolCallStep->exceedsDetachWindow()) {
                $agentTraceNotableIssue = AgentTraceNotableIssue::of(AgentTraceNotableIssue::KIND_OVER_DETACH_WINDOW, $agentTurnTrace->turnNumber, $toolCallStep->stepId);
                $agentTraceNotableIssue->toolName = $toolCallStep->toolName;
                $agentTraceNotableIssue->subjectLabel = $toolCallStep->outcome?->target?->label;
                $agentTraceNotableIssue->valueMs = $toolCallStep->foregroundMs;
                $agentTraceNotableIssue->limitMs = $toolCallStep->detachWindowMs;
                $agentTraceNotableIssue->count = (int)round(($toolCallStep->foregroundMs ?? 0) / 1000);
                $agentTraceNotableIssues->add($agentTraceNotableIssue);
            }
            if (isset($stepIdsOfGroups[(string)$toolCallStep->stepId]) || !$this->isFailedStep($toolCallStep)) {
                continue;
            }
            $agentTraceNotableIssue = AgentTraceNotableIssue::of(AgentTraceNotableIssue::KIND_STEP_FAILED, $agentTurnTrace->turnNumber, $toolCallStep->stepId);
            $agentTraceNotableIssue->toolName = $toolCallStep->toolName;
            $agentTraceNotableIssue->subjectLabel = $toolCallStep->outcome?->target?->label;
            $firstIssue = $toolCallStep->outcome?->issues?->first();
            $agentTraceNotableIssue->subjectKey = $firstIssue?->subjectKey;
            $agentTraceNotableIssue->reasonCode = $firstIssue?->reasonCode;
            $agentTraceNotableIssue->count = 1;
            $agentTraceNotableIssues->add($agentTraceNotableIssue);
        }
        return $agentTraceNotableIssues->count() > 0 ? $agentTraceNotableIssues : null;
    }

    /** A call that failed, or whose outcome says FAILED; a refusal by design and a refused repeat are no failure */
    protected function isFailedStep(AgentTraceStep $agentTraceStep): bool
    {
        if ($agentTraceStep->wasRefusedAsDuplicate || $agentTraceStep->status === AgentTraceStep::STATUS_REFUSED) {
            return false;
        }
        return $agentTraceStep->status === AIConversationMessage::STATUS_FAILED
            || $agentTraceStep->status === AgentTraceStep::STATUS_ERROR
            || $agentTraceStep->outcome?->status === ToolCallOutcome::STATUS_FAILED;
    }

    /**
     * The files of a step: the one count of the conversation ({@see AgentTraceStep::$fileCount}, each file once at its
     * first step); without it (a trace built without the conversation's files) its recorded file changes, else the
     * files its outcome names
     */
    protected function countFilesOfStep(AgentTraceStep $agentTraceStep): int
    {
        if ($agentTraceStep->fileCount !== null) {
            return $agentTraceStep->fileCount;
        }
        $fileChangeCount = isset($agentTraceStep->fileChanges) ? $agentTraceStep->fileChanges->count() : 0;
        $outcomeFileCount = ($agentTraceStep->outcome?->fileReferences?->count() ?? 0) + ($agentTraceStep->outcome?->omittedFileReferenceCount ?? 0);
        return max($fileChangeCount, $outcomeFileCount);
    }

    /** The files of a step as references, each once: its recorded file changes first, then the files its outcome names */
    protected function collectFileReferencesOfStep(AgentTraceStep $agentTraceStep): AgentConversationFileReferences
    {
        $agentConversationFileReferences = new AgentConversationFileReferences();
        foreach (isset($agentTraceStep->fileChanges) ? $agentTraceStep->fileChanges->getElements() : [] as $agentTraceFileChange) {
            if (($agentTraceFileChange->path ?? '') === '') {
                continue;
            }
            $agentConversationFileReference = AgentConversationFileReference::ofPath($agentTraceFileChange->mountName, (string)$agentTraceFileChange->path, $agentTraceFileChange->driveNodeId);
            $agentConversationFileReference->fileChangeId = $agentTraceFileChange->fileChangeId;
            $agentConversationFileReference->mountKind = $agentTraceFileChange->mountKind;
            $agentConversationFileReference->driveSpaceId = $agentTraceFileChange->driveSpaceId;
            $agentConversationFileReferences->add($agentConversationFileReference);
        }
        foreach ($agentTraceStep->outcome?->fileReferences?->getElements() ?? [] as $toolCallOutcomeFileReference) {
            $agentConversationFileReference = AgentConversationFileReference::ofPath($toolCallOutcomeFileReference->mountName, $toolCallOutcomeFileReference->path, $toolCallOutcomeFileReference->driveNodeId);
            $agentConversationFileReferences->add($agentConversationFileReference);
        }
        return $agentConversationFileReferences;
    }

    protected function buildAnswerExcerpt(AgentTurnTrace $agentTurnTrace): ?string
    {
        $finalAnswer = null;
        foreach ($agentTurnTrace->answerMessages->getElements() as $agentTraceMessage) {
            if ($agentTraceMessage->isInterim !== true && trim($agentTraceMessage->text) !== '') {
                $finalAnswer = $agentTraceMessage;
            }
        }
        if ($finalAnswer === null) {
            return null;
        }
        $collapsedText = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/\{\{widget[^}]*\}\}|<widget[^>]*>.*?<\/widget>/su', ' ', $finalAnswer->text)));
        return mb_strlen($collapsedText) > AgentTurnSummary::ANSWER_EXCERPT_CHARS
            ? mb_substr($collapsedText, 0, AgentTurnSummary::ANSWER_EXCERPT_CHARS - 1) . '…'
            : ($collapsedText !== '' ? $collapsedText : null);
    }

    protected function measureDurationMs(AgentTurnTrace $agentTurnTrace): ?int
    {
        if ($agentTurnTrace->startedAt === null || $agentTurnTrace->endedAt === null) {
            return null;
        }
        return max(0, ($agentTurnTrace->endedAt->getTimestamp() - $agentTurnTrace->startedAt->getTimestamp()) * 1000);
    }
}
