<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectStepOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeText;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderActivity;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderLivePhase;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderLivePhases;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReference;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileReferences;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileStates;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRounds;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesPage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesQuery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMissingFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMissingFiles;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallLivePhases;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRoundCounts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRunsPage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallLivePhasesService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The reads behind the tabs "Arbeitsbereich" and "Hintergrund-Jobs" and the live strip of the conversation view
 *: every file of a conversation with its round, step, job, folder,
 * the drive's state for the reader and the marks shown and posted; every run of a background-job tool, detached or
 * not; what the running calls do now. Set-based: one read of the rows (rounds and outcomes), one of the file changes,
 * one of the jobs, one state read per page. The caller has decided that the reader may read the conversation; reads
 * run under the rights the caller set.
 */
class AgentConversationWorkspaceService extends Service
{
    /** The page size of the file list when the request names none */
    public const int DEFAULT_FILES_LIMIT = 200;

    /** The largest page of the file list */
    public const int MAX_FILES_LIMIT = 500;

    /** The action keys of a chat post: the files their outcomes name were posted (section 5) */
    public const array POST_ACTION_KEY_PREFIXES = ['chat.post', 'connections.chatPost'];

    // ---- the tab "Arbeitsbereich" ----

    public function findConversationFiles(AIConversation $conversation, AgentInspectConversationFilesQuery $agentInspectConversationFilesQuery): AgentInspectConversationFilesPage
    {
        $messages = $this->getTraceService()->findMessagesOfConversationInOrder($conversation);
        $agentConversationRounds = $this->getTraceService()->buildRoundsOfMessages($messages, $conversation);
        $toolCallMessages = $this->collectToolCallMessages($messages);
        $agentInspectConversationFilesPage = new AgentInspectConversationFilesPage();
        $agentInspectConversationFilesPage->isScanStateShownToEveryReader = $this->getFileStatesService()->isScanStateShownToEveryReader();

        $conversationFiles = $this->buildConversationFiles($this->findFileChangesOfConversation($conversation), $toolCallMessages, $agentConversationRounds);
        // the states first: they name the drive node of a file the row did not, which shown and posted match on
        $this->applyFileStates($conversation, $conversationFiles);
        $this->applyShownAndPosted($conversation, $conversationFiles, $toolCallMessages);
        $agentInspectConversationFilesPage->missingFiles = $this->buildMissingFiles($toolCallMessages, $agentConversationRounds);

        $countsByTurnNumber = [];
        $matchingFiles = [];
        foreach ($conversationFiles as $conversationFile) {
            $agentInspectConversationFilesPage->allFileCount++;
            $agentInspectConversationFilesPage->allByteCount += (int)($conversationFile->file->sizeAfter ?? 0);
            match (true) {
                $conversationFile->state === AgentConversationFileState::STATE_RELEASED => $agentInspectConversationFilesPage->releasedCount++,
                $conversationFile->state === AgentConversationFileState::STATE_PENDING_SCAN => $agentInspectConversationFilesPage->pendingScanCount++,
                in_array($conversationFile->state, [AgentConversationFileState::STATE_BLOCKED, AgentConversationFileState::STATE_QUARANTINED], true) => $agentInspectConversationFilesPage->blockedCount++,
                // a drive file whose state the reader may not see; a file the drive gave no answer on is no drive file
                !$conversationFile->isVisibleToReader => $agentInspectConversationFilesPage->withoutStateCount++,
                default => null,
            };
            if (!$this->matchesFilters($conversationFile, $agentInspectConversationFilesQuery, false)) {
                continue;
            }
            if ($conversationFile->turnNumber !== null) {
                $countsByTurnNumber[$conversationFile->turnNumber] = ($countsByTurnNumber[$conversationFile->turnNumber] ?? 0) + 1;
            }
            if ($this->matchesFilters($conversationFile, $agentInspectConversationFilesQuery, true)) {
                $matchingFiles[] = $conversationFile;
                $agentInspectConversationFilesPage->matchingByteCount += (int)($conversationFile->file->sizeAfter ?? 0);
                match (true) {
                    $conversationFile->state === AgentConversationFileState::STATE_RELEASED => $agentInspectConversationFilesPage->matchingReleasedCount++,
                    $conversationFile->state === AgentConversationFileState::STATE_PENDING_SCAN => $agentInspectConversationFilesPage->matchingPendingScanCount++,
                    in_array($conversationFile->state, [AgentConversationFileState::STATE_BLOCKED, AgentConversationFileState::STATE_QUARANTINED], true) => $agentInspectConversationFilesPage->matchingBlockedCount++,
                    default => null,
                };
            }
        }
        $agentInspectConversationFilesPage->roundCounts = AgentInspectRoundCounts::ofCounts($countsByTurnNumber);
        $agentInspectConversationFilesPage->totalCount = count($matchingFiles);
        $limit = $agentInspectConversationFilesQuery->limit !== null && $agentInspectConversationFilesQuery->limit > 0
            ? min($agentInspectConversationFilesQuery->limit, self::MAX_FILES_LIMIT)
            : self::DEFAULT_FILES_LIMIT;
        $offset = max(0, $agentInspectConversationFilesQuery->offset ?? 0);
        $agentInspectConversationFilesPage->limit = $limit;
        $agentInspectConversationFilesPage->offset = $offset;
        foreach (array_slice($matchingFiles, $offset, $limit) as $conversationFile) {
            $agentInspectConversationFilesPage->files->add($conversationFile);
        }
        $this->applyStepOutcomes($agentInspectConversationFilesPage, $toolCallMessages);
        return $agentInspectConversationFilesPage;
    }

    /**
     * The outcome of each step the page's files belong to, once per step (the head of a group "by step and job" names
     * the outcome sentence), without its file list.
     * @param AIConversationMessages $toolCallMessages the tool-call rows, keyed by id
     */
    public function applyStepOutcomes(AgentInspectConversationFilesPage $agentInspectConversationFilesPage, AIConversationMessages $toolCallMessages): void
    {
        $outcomesByStepId = [];
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            $toolCallOutcome = $toolCallMessage->toolCall->outcome ?? null;
            if ($toolCallOutcome instanceof ToolCallOutcome) {
                $stepId = AgentTraceStep::buildStepIdOfMessage($toolCallMessage->id ?? null, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL);
                $outcomesByStepId[$stepId] = [$toolCallMessage->toolCall->name ?? null, $toolCallOutcome];
            }
        }
        foreach ($agentInspectConversationFilesPage->files->getElements() as $conversationFile) {
            $stepId = $conversationFile->stepId;
            if ($stepId === null || !isset($outcomesByStepId[$stepId]) || $agentInspectConversationFilesPage->stepOutcomes->getByUniqueKey(AgentInspectStepOutcome::uniqueKeyStatic($stepId)) !== null) {
                continue;
            }
            [$toolName, $toolCallOutcome] = $outcomesByStepId[$stepId];
            $agentInspectStepOutcome = AgentInspectStepOutcome::of($stepId, $toolName, $toolCallOutcome);
            $agentInspectConversationFilesPage->stepOutcomes->add($agentInspectStepOutcome);
        }
    }

    /**
     * The files of the conversation: one per recorded change, plus one per file a call's outcome names without a row of
     * its own; ordered by round, step and path.
     *
     * @param AIConversationMessages $toolCallMessages the tool-call rows, keyed by id
     * @return AgentInspectConversationFile[]
     */
    protected function buildConversationFiles(AIConversationFileChanges $fileChanges, AIConversationMessages $toolCallMessages, ?AgentConversationRounds $agentConversationRounds): array
    {
        $conversationFiles = [];
        // one entry per file: a file changed twice (written, then edited; stored by a call, then by its job's check)
        // stays at the first step that stored it and carries the facts of its newest change
        $conversationFilesByReferenceKey = [];
        foreach ($this->sortFileChangesOldestFirst($fileChanges) as $fileChange) {
            // a created folder is no file of the list: the folders show as groups ("by folder")
            if (($fileChange->changeType ?? null) === AIConversationFileChange::CHANGE_DIRECTORY_CREATED) {
                continue;
            }
            $referenceKey = AgentConversationFileReference::buildReferenceKey($fileChange->mountName ?? null, (string)($fileChange->path ?? ''));
            $knownConversationFile = $conversationFilesByReferenceKey[$referenceKey] ?? null;
            if ($knownConversationFile !== null) {
                $knownConversationFile->file = AgentTraceFileChange::fromFileChange($fileChange);
                continue;
            }
            $conversationFile = new AgentInspectConversationFile();
            $conversationFile->origin = AgentInspectConversationFile::ORIGIN_FILE_CHANGE;
            $conversationFile->file = AgentTraceFileChange::fromFileChange($fileChange);
            $toolCallMessageId = $fileChange->aiConversationMessageId ?? null;
            $conversationFile->turnNumber = $agentConversationRounds?->findTurnNumberOfToolCallMessageId($toolCallMessageId);
            $toolCallMessage = $toolCallMessageId !== null ? $toolCallMessages->getByUniqueKey(AIConversationMessage::uniqueKeyStatic($toolCallMessageId)) : null;
            $conversationFile->stepId = $toolCallMessage !== null ? AgentTraceStep::buildStepIdOfMessage($toolCallMessage->id ?? null, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL) : null;
            $conversationFile->folder = $this->buildFolder((string)($fileChange->path ?? ''));
            $conversationFilesByReferenceKey[$referenceKey] = $conversationFile;
            $conversationFiles[] = $conversationFile;
        }
        $recordedReferenceKeys = array_fill_keys(array_keys($conversationFilesByReferenceKey), true);
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            $toolCallOutcome = $toolCallMessage->toolCall->outcome ?? null;
            if (!$toolCallOutcome instanceof ToolCallOutcome || $this->isPostOutcome($toolCallOutcome)) {
                continue;
            }
            foreach ($toolCallOutcome->fileReferences?->getElements() ?? [] as $toolCallOutcomeFileReference) {
                $referenceKey = AgentConversationFileReference::buildReferenceKey($toolCallOutcomeFileReference->mountName, $toolCallOutcomeFileReference->path);
                if (isset($recordedReferenceKeys[$referenceKey]) || $toolCallOutcomeFileReference->path === '') {
                    continue;
                }
                $recordedReferenceKeys[$referenceKey] = true;
                $conversationFile = new AgentInspectConversationFile();
                $conversationFile->origin = AgentInspectConversationFile::ORIGIN_OUTCOME;
                $conversationFile->file->aiConversationId = $toolCallMessage->aiConversationId ?? null;
                $conversationFile->file->aiConversationMessageId = $toolCallMessage->id ?? null;
                $conversationFile->file->toolCallId = $toolCallMessage->toolCall->toolCallId ?? null;
                $conversationFile->file->toolName = $toolCallMessage->toolCall->name ?? null;
                $conversationFile->file->path = $toolCallOutcomeFileReference->path;
                $conversationFile->file->mountName = $toolCallOutcomeFileReference->mountName;
                $conversationFile->file->driveNodeId = $toolCallOutcomeFileReference->driveNodeId;
                $conversationFile->file->sizeAfter = $toolCallOutcomeFileReference->sizeBytes;
                $conversationFile->file->contentType = $toolCallOutcomeFileReference->contentType;
                $conversationFile->file->fileRole = $toolCallOutcomeFileReference->role;
                $conversationFile->file->changedAt = $toolCallMessage->getCreatedTime();
                if ($toolCallOutcome->target?->kind === ToolCallOutcomeTarget::KIND_URL) {
                    $conversationFile->file->sourceUrl = $toolCallOutcome->target->label;
                }
                $conversationFile->turnNumber = $agentConversationRounds?->findTurnNumberOfToolCallMessageId(isset($toolCallMessage->id) ? (int)$toolCallMessage->id : null);
                $conversationFile->stepId = AgentTraceStep::buildStepIdOfMessage($toolCallMessage->id ?? null, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL);
                $conversationFile->folder = $this->buildFolder($toolCallOutcomeFileReference->path);
                $conversationFiles[] = $conversationFile;
            }
        }
        usort($conversationFiles, static fn (AgentInspectConversationFile $leftFile, AgentInspectConversationFile $rightFile): int
            => [$leftFile->turnNumber ?? PHP_INT_MAX, (int)($leftFile->file->aiConversationMessageId ?? 0), (string)$leftFile->file->path]
            <=> [$rightFile->turnNumber ?? PHP_INT_MAX, (int)($rightFile->file->aiConversationMessageId ?? 0), (string)$rightFile->file->path]);
        return $conversationFiles;
    }

    /**
     * The file changes oldest first (by their call's row, then by id): the first step that stored a file keeps it.
     *
     * @return AIConversationFileChange[]
     */
    protected function sortFileChangesOldestFirst(AIConversationFileChanges $fileChanges): array
    {
        $sortedFileChanges = $fileChanges->getElements();
        usort($sortedFileChanges, static fn (AIConversationFileChange $leftFileChange, AIConversationFileChange $rightFileChange): int
            => [(int)($leftFileChange->aiConversationMessageId ?? PHP_INT_MAX), (int)($leftFileChange->id ?? 0)]
            <=> [(int)($rightFileChange->aiConversationMessageId ?? PHP_INT_MAX), (int)($rightFileChange->id ?? 0)]);
        return $sortedFileChanges;
    }

    /**
     * The one count of a conversation's files, by step: how many files each step stored or named first (each file
     * once, at its first step, as the tab lists it). The round summary, the line of a steps block, the head tile and the
     * tab's counter all read it, so the steps add up to the round and the rounds to the conversation.
     *
     * @param AIConversationMessages $messages the conversation's rows (the trace's read); its tool-call rows are used
     * @return array<string, int> the file count by step id; a step without files is absent
     */
    public function countFilesByStepId(AIConversation $conversation, AIConversationMessages $messages): array
    {
        return $this->countFilesByStepIdOfFileChanges($this->findFileChangesOfConversation($conversation), $messages);
    }

    /**
     * {@see countFilesByStepId()} over file changes already read. Pure.
     *
     * @return array<string, int>
     */
    public function countFilesByStepIdOfFileChanges(AIConversationFileChanges $fileChanges, AIConversationMessages $messages): array
    {
        $fileCountsByStepId = [];
        foreach ($this->buildConversationFiles($fileChanges, $this->collectToolCallMessages($messages), null) as $conversationFile) {
            if ($conversationFile->stepId !== null) {
                $fileCountsByStepId[$conversationFile->stepId] = ($fileCountsByStepId[$conversationFile->stepId] ?? 0) + 1;
            }
        }
        return $fileCountsByStepId;
    }

    /**
     * "Shown" and "posted" are derived on read: shown when a widget block of the conversation
     * names the file (its path or its node), posted when a chat post's outcome carries it.
     *
     * @param AgentInspectConversationFile[] $conversationFiles
     * @param AIConversationMessages $toolCallMessages the tool-call rows, keyed by id
     */
    protected function applyShownAndPosted(AIConversation $conversation, array $conversationFiles, AIConversationMessages $toolCallMessages): void
    {
        if ($conversationFiles === []) {
            return;
        }
        $postedReferenceKeys = [];
        $postedDriveNodeIds = [];
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            $toolCallOutcome = $toolCallMessage->toolCall->outcome ?? null;
            if ($toolCallOutcome instanceof ToolCallOutcome && $this->isPostOutcome($toolCallOutcome) && $toolCallOutcome->status !== ToolCallOutcome::STATUS_FAILED) {
                foreach ($toolCallOutcome->fileReferences?->getElements() ?? [] as $toolCallOutcomeFileReference) {
                    $postedReferenceKeys[AgentConversationFileReference::buildReferenceKey($toolCallOutcomeFileReference->mountName, $toolCallOutcomeFileReference->path)] = true;
                    $postedReferenceKeys[AgentConversationFileReference::buildReferenceKey(null, $toolCallOutcomeFileReference->path)] = true;
                    if ($toolCallOutcomeFileReference->driveNodeId !== null) {
                        $postedDriveNodeIds[$toolCallOutcomeFileReference->driveNodeId] = true;
                    }
                }
            }
        }
        $shownWidgetsText = $this->readShownWidgetsText($conversation);
        foreach ($conversationFiles as $conversationFile) {
            $path = (string)$conversationFile->file->path;
            $conversationFile->isPosted = isset($postedReferenceKeys[AgentConversationFileReference::buildReferenceKey($conversationFile->file->mountName, $path)])
                || isset($postedReferenceKeys[AgentConversationFileReference::buildReferenceKey(null, $path)])
                || ($conversationFile->file->driveNodeId !== null && isset($postedDriveNodeIds[$conversationFile->file->driveNodeId]));
            if ($shownWidgetsText === '') {
                continue;
            }
            $driveNodeId = $conversationFile->file->driveNodeId;
            $conversationFile->isShown = ($path !== '' && str_contains($shownWidgetsText, (string)json_encode(ltrim($path, '/'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) )
                || ($path !== '' && str_contains($shownWidgetsText, (string)json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                || ($driveNodeId !== null && preg_match('/"(?:driveNodeId|nodeId)":' . (int)$driveNodeId . '\b/', $shownWidgetsText) === 1);
        }
    }

    /** The widget blocks of the conversation as one JSON text (the shown-file search); empty without any */
    protected function readShownWidgetsText(AIConversation $conversation): string
    {
        try {
            $shownWidgetTexts = [];
            foreach ($conversation->findShownWidgets()->getElements() as $shownConversationWidget) {
                if ($shownConversationWidget->widgetBlock !== null) {
                    $shownWidgetTexts[] = (string)json_encode($shownConversationWidget->widgetBlock, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }
            return implode("\n", $shownWidgetTexts);
        } catch (Throwable $widgetReadFailure) {
            DDDService::instance()->getLogger()->warning('[AgentConversationWorkspace] shown widgets not read', [
                'aiConversationId' => $conversation->id ?? null,
                'reason' => $widgetReadFailure::class . ': ' . mb_substr($widgetReadFailure->getMessage(), 0, 200),
            ]);
            return '';
        }
    }

    /** @param AgentInspectConversationFile[] $conversationFiles */
    protected function applyFileStates(AIConversation $conversation, array $conversationFiles): void
    {
        $agentConversationFileReferences = new AgentConversationFileReferences();
        foreach ($conversationFiles as $conversationFile) {
            $agentConversationFileReference = AgentConversationFileReference::ofPath($conversationFile->file->mountName, (string)$conversationFile->file->path, $conversationFile->file->driveNodeId);
            $agentConversationFileReference->fileChangeId = $conversationFile->file->fileChangeId;
            $agentConversationFileReference->mountKind = $conversationFile->file->mountKind;
            $agentConversationFileReference->driveSpaceId = $conversationFile->file->driveSpaceId;
            // a deleted file, a scratch file and a file of a connected drive have no state in the drive
            if (!in_array($conversationFile->file->changeType, [AIConversationFileChange::CHANGE_DELETED, AIConversationFileChange::CHANGE_DIRECTORY_CREATED], true)
                && !in_array($conversationFile->file->mountKind, [AIConversationFileChange::MOUNT_KIND_SCRATCH, AIConversationFileChange::MOUNT_KIND_EXTERNAL_DRIVE], true)) {
                $agentConversationFileReferences->add($agentConversationFileReference);
            }
        }
        $agentConversationFileStates = $this->getFileStatesService()->findFileStates($conversation, $agentConversationFileReferences);
        foreach ($conversationFiles as $conversationFile) {
            $agentConversationFileState = $agentConversationFileStates->findOfReferenceKey(AgentConversationFileReference::buildReferenceKey($conversationFile->file->mountName, (string)$conversationFile->file->path));
            if ($agentConversationFileState === null) {
                continue;
            }
            $conversationFile->state = $agentConversationFileState->state;
            $conversationFile->isVisibleToReader = $agentConversationFileState->isVisibleToReader;
            $conversationFile->refusalReason = $agentConversationFileState->refusalReason;
            if (!$agentConversationFileState->isVisibleToReader) {
                // node, space and diff open preview and download: never sent to a reader without drive rights
                $conversationFile->file->removeDriveFactsBeyondReaderRights();
                continue;
            }
            $conversationFile->file->driveNodeId ??= $agentConversationFileState->driveNodeId;
            $conversationFile->file->driveSpaceId ??= $agentConversationFileState->driveSpaceId;
        }
    }

    protected function matchesFilters(AgentInspectConversationFile $conversationFile, AgentInspectConversationFilesQuery $agentInspectConversationFilesQuery, bool $withRound): bool
    {
        if ($withRound && $agentInspectConversationFilesQuery->turnNumber !== null && $conversationFile->turnNumber !== $agentInspectConversationFilesQuery->turnNumber) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->changeTypes !== [] && !in_array((string)($conversationFile->file->changeType ?? AIConversationFileChange::CHANGE_DOWNLOADED), $agentInspectConversationFilesQuery->changeTypes, true)) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->states !== [] && !in_array((string)($conversationFile->state ?? AgentInspectConversationFilesQuery::STATE_UNKNOWN), $agentInspectConversationFilesQuery->states, true)) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->onlyPosted && !$conversationFile->isPosted) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->onlyShown && !$conversationFile->isShown) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->agentBackgroundJobId !== null && $conversationFile->file->agentBackgroundJobId !== $agentInspectConversationFilesQuery->agentBackgroundJobId) {
            return false;
        }
        if ($agentInspectConversationFilesQuery->stepId !== null && $conversationFile->stepId !== $agentInspectConversationFilesQuery->stepId) {
            return false;
        }
        return true;
    }

    /**
     * The files the calls looked for and did not store: the issues of the outcomes of calls that store files (they
     * count files or name stored ones), each with its round and step; once per target, subject and reason (a status
     * check of a download repeats its job's issues), the first call that reported it keeps the entry.
     *
     * @param AIConversationMessages $toolCallMessages the tool-call rows, keyed by id
     */
    protected function buildMissingFiles(AIConversationMessages $toolCallMessages, AgentConversationRounds $agentConversationRounds): AgentInspectMissingFiles
    {
        $agentInspectMissingFiles = new AgentInspectMissingFiles();
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            $toolCallOutcome = $toolCallMessage->toolCall->outcome ?? null;
            if (!$toolCallOutcome instanceof ToolCallOutcome || $this->isPostOutcome($toolCallOutcome)) {
                continue;
            }
            $storesFiles = ($toolCallOutcome->fileReferences?->count() ?? 0) > 0 || $toolCallOutcome->findCountOfUnit('files') > 0 || str_starts_with($toolCallOutcome->actionKey, 'web.');
            if (!$storesFiles) {
                continue;
            }
            foreach ($toolCallOutcome->issues?->getElements() ?? [] as $toolCallOutcomeIssue) {
                $agentInspectMissingFile = new AgentInspectMissingFile();
                $agentInspectMissingFile->turnNumber = $agentConversationRounds->findTurnNumberOfToolCallMessageId(isset($toolCallMessage->id) ? (int)$toolCallMessage->id : null);
                $agentInspectMissingFile->stepId = AgentTraceStep::buildStepIdOfMessage($toolCallMessage->id ?? null, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL);
                $agentInspectMissingFile->toolName = $toolCallMessage->toolCall->name ?? null;
                $agentInspectMissingFile->subjectKey = $toolCallOutcomeIssue->subjectKey;
                $agentInspectMissingFile->subjectLabel = $toolCallOutcomeIssue->subjectLabel;
                $agentInspectMissingFile->reasonCode = $toolCallOutcomeIssue->reasonCode;
                $agentInspectMissingFile->targetLabel = $toolCallOutcome->target?->label;
                $agentInspectMissingFiles->add($agentInspectMissingFile);
            }
        }
        return $agentInspectMissingFiles;
    }

    // ---- the tab "Hintergrund-Jobs" ----

    /**
     * Every run of the conversation, newest first: a call of a background-job tool or a call that announced a job
     * ({@see ToolCallOutcome::announcesBackgroundJob()}), detached with its job or ended in its step ("lief im Schritt"),
     * a call a job of the tree names as its start, and a job of the tree without a row in this conversation (a
     * sub-agent's). Each run says whether it counts ({@see AgentInspectRun::countsAsRun()}); the counts per round and
     * the conversation's count are those of the counted runs. `$turnNumber` filters the list, not the counts.
     */
    public function findRuns(AIConversation $conversation, AgentBackgroundJobs $backgroundJobsOfRoot, ?int $turnNumber): AgentInspectRunsPage
    {
        $messages = $this->getTraceService()->findMessagesOfConversationInOrder($conversation);
        $agentConversationRounds = $this->getTraceService()->buildRoundsOfMessages($messages, $conversation);
        $toolCallMessages = $this->collectToolCallMessages($messages);
        $jobsById = [];
        $jobsByToolCallMessageId = [];
        foreach ($backgroundJobsOfRoot->getElements() as $agentBackgroundJob) {
            if (!isset($agentBackgroundJob->id)) {
                continue;
            }
            $jobsById[(int)$agentBackgroundJob->id] = $agentBackgroundJob;
            if (($agentBackgroundJob->toolCallMessageId ?? null) !== null) {
                $jobsByToolCallMessageId[(int)$agentBackgroundJob->toolCallMessageId] ??= $agentBackgroundJob;
            }
        }
        $fileCountsByStepId = [];
        $fileCountsByJobId = [];
        foreach ($this->buildConversationFiles($this->findFileChangesOfConversation($conversation), $toolCallMessages, null) as $conversationFile) {
            if ($conversationFile->stepId !== null) {
                $fileCountsByStepId[$conversationFile->stepId] = ($fileCountsByStepId[$conversationFile->stepId] ?? 0) + 1;
            }
            if (($conversationFile->file->agentBackgroundJobId ?? null) !== null) {
                $fileCountsByJobId[(int)$conversationFile->file->agentBackgroundJobId] = ($fileCountsByJobId[(int)$conversationFile->file->agentBackgroundJobId] ?? 0) + 1;
            }
        }
        $detachWindowMs = $this->getDetachWindowMs();
        $runs = [];
        $listedJobIds = [];
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            $toolCallMessageId = (int)$toolCallMessage->id;
            $toolCall = $toolCallMessage->toolCall;
            $toolName = (string)($toolCall->name ?? '');
            if ($toolName === '' || ($toolCall->isBackgroundJobResult ?? false)) {
                continue;
            }
            $agentBackgroundJob = ($toolCall->backgroundJobId ?? null) !== null ? ($jobsById[(int)$toolCall->backgroundJobId] ?? null) : null;
            $agentBackgroundJob ??= $jobsByToolCallMessageId[$toolCallMessageId] ?? null;
            $toolCallOutcome = $toolCall->outcome ?? null;
            $isRun = $agentBackgroundJob !== null
                || ($toolCallOutcome instanceof ToolCallOutcome && $toolCallOutcome->announcesBackgroundJob())
                || MCPToolAttributeCatalog::hasAttributeOnToolName($toolName, MCPToolRunsAsBackgroundJob::class);
            if (!$isRun) {
                continue;
            }
            $agentInspectRun = new AgentInspectRun();
            $agentInspectRun->toolCallMessageId = $toolCallMessageId;
            $agentInspectRun->toolName = $toolName;
            $agentInspectRun->turnNumber = $agentConversationRounds->findTurnNumberOfToolCallMessageId($toolCallMessageId);
            $agentInspectRun->stepId = AgentTraceStep::buildStepIdOfMessage($toolCallMessageId, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL);
            $agentInspectRun->outcome = $toolCallOutcome instanceof ToolCallOutcome ? $toolCallOutcome : null;
            $agentInspectRun->startedAt = $toolCallMessage->getCreatedTime();
            $durationMs = ($toolCall->durationSeconds ?? null) !== null ? (int)round((float)$toolCall->durationSeconds * 1000) : null;
            $phaseForegroundMs = $agentInspectRun->outcome?->findForegroundMs();
            $agentInspectRun->foregroundMs = $durationMs !== null || $phaseForegroundMs !== null ? max($durationMs ?? 0, $phaseForegroundMs ?? 0) : null;
            $agentInspectRun->detachWindowMs = $detachWindowMs;
            $agentInspectRun->fileCount = $fileCountsByStepId[$agentInspectRun->stepId] ?? 0;
            if ($agentBackgroundJob !== null) {
                $agentInspectRun->kind = AgentInspectRun::KIND_JOB;
                $this->applyJob($agentInspectRun, $agentBackgroundJob);
                $listedJobIds[(int)$agentBackgroundJob->id] = true;
            } else {
                $agentInspectRun->kind = AgentInspectRun::KIND_IN_STEP;
                $agentInspectRun->state = $toolCall->status ?? null;
                $agentInspectRun->durationMs = $durationMs;
                $agentInspectRun->endedAt = $agentInspectRun->startedAt !== null && $agentInspectRun->durationMs !== null
                    ? (clone $agentInspectRun->startedAt)->modify('+' . (int)round($agentInspectRun->durationMs / 1000) . ' seconds')
                    : null;
            }
            $runs[] = $agentInspectRun;
        }
        foreach ($jobsById as $jobId => $agentBackgroundJob) {
            if (isset($listedJobIds[$jobId])) {
                continue;
            }
            $agentInspectRun = new AgentInspectRun();
            $agentInspectRun->kind = AgentInspectRun::KIND_JOB;
            $agentInspectRun->toolName = $agentBackgroundJob->toolName ?? null;
            $agentInspectRun->toolCallMessageId = $agentBackgroundJob->toolCallMessageId ?? null;
            $agentInspectRun->turnNumber = $agentConversationRounds->findTurnNumberOfToolCallMessageId($agentInspectRun->toolCallMessageId);
            $this->applyJob($agentInspectRun, $agentBackgroundJob);
            $agentInspectRun->fileCount = $fileCountsByJobId[$jobId] ?? 0;
            $runs[] = $agentInspectRun;
        }
        usort($runs, static fn (AgentInspectRun $leftRun, AgentInspectRun $rightRun): int
            => ($rightRun->startedAt?->getTimestamp() ?? 0) <=> ($leftRun->startedAt?->getTimestamp() ?? 0));
        $countsByTurnNumber = [];
        $agentInspectRunsPage = new AgentInspectRunsPage();
        foreach ($runs as $agentInspectRun) {
            $agentInspectRun->isCounted = AgentInspectRun::countsAsRun(
                $agentInspectRun->kind === AgentInspectRun::KIND_JOB,
                $agentInspectRun->fileCount,
                $agentInspectRun->outcome,
                in_array($agentInspectRun->state, [AIConversationMessage::STATUS_FAILED, AgentBackgroundJob::STATE_FAILED], true),
                $agentInspectRun->foregroundMs !== null && $agentInspectRun->foregroundMs > $detachWindowMs
            );
            if ($agentInspectRun->isCounted) {
                $agentInspectRunsPage->countedRunCount++;
                if ($agentInspectRun->turnNumber !== null) {
                    $countsByTurnNumber[$agentInspectRun->turnNumber] = ($countsByTurnNumber[$agentInspectRun->turnNumber] ?? 0) + 1;
                }
            }
            if ($this->isRunRunning($agentInspectRun)) {
                $agentInspectRunsPage->hasRunningRun = true;
            }
            if ($turnNumber === null || $agentInspectRun->turnNumber === $turnNumber) {
                $agentInspectRunsPage->runs->add($agentInspectRun);
            }
        }
        $agentInspectRunsPage->roundCounts = AgentInspectRoundCounts::ofCounts($countsByTurnNumber);
        return $agentInspectRunsPage;
    }

    /** A run still runs: its job runs, or its call has not ended */
    protected function isRunRunning(AgentInspectRun $agentInspectRun): bool
    {
        if ($agentInspectRun->backgroundJob !== null) {
            return ($agentInspectRun->backgroundJob->state ?? null) === AgentBackgroundJob::STATE_RUNNING;
        }
        return in_array($agentInspectRun->state, [AIConversationMessage::STATUS_RUNNING, AIConversationMessage::STATUS_PENDING], true);
    }

    protected function applyJob(AgentInspectRun $agentInspectRun, AgentBackgroundJob $agentBackgroundJob): void
    {
        $agentInspectRun->backgroundJob = $agentBackgroundJob;
        $agentInspectRun->state = $agentBackgroundJob->state ?? null;
        $agentInspectRun->startedAt = $agentInspectRun->startedAt ?? ($agentBackgroundJob->startedAt ?? null);
        $agentInspectRun->endedAt = $agentBackgroundJob->endedAt ?? null;
        $startedAt = $agentBackgroundJob->startedAt ?? null;
        $endedAt = $agentBackgroundJob->endedAt ?? null;
        $agentInspectRun->durationMs = $startedAt !== null ? max(0, (($endedAt?->getTimestamp() ?? time()) - $startedAt->getTimestamp()) * 1000) : null;
    }

    // ---- the live strip ----

    /**
     * Adds to a reader's view of the running turn what the live strip needs: the phase each running call reported (from
     * the cache), when the turn started and how many calls it made, the turn's files the drive has not released for the
     * reader, and the task plan's progress. The activity's messages are the turn's rows.
     */
    public function applyLiveStripFacts(AIConversation $conversation, AgentReaderActivity $agentReaderActivity, AIConversationMessages $turnMessages, ?int $taskPlanItemCount, ?int $taskPlanDoneItemCount, ?string $taskPlanCurrentItemTitle): void
    {
        $agentReaderActivity->taskPlanItemCount = $taskPlanItemCount;
        $agentReaderActivity->taskPlanDoneItemCount = $taskPlanDoneItemCount;
        $agentReaderActivity->taskPlanCurrentItemTitle = $taskPlanCurrentItemTitle;
        $agentReaderActivity->turnStartedAt = $turnMessages->first()?->getCreatedTime();
        $toolCallMessages = [];
        foreach ($turnMessages->getElements() as $turnMessage) {
            if (($turnMessage->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL && isset($turnMessage->toolCall) && !($turnMessage->toolCall->isBackgroundJobResult ?? false)) {
                $toolCallMessages[] = $turnMessage;
            }
        }
        $agentReaderActivity->stepCount = count($toolCallMessages);
        if (!isset($conversation->id)) {
            return;
        }
        $toolCallLivePhases = $agentReaderActivity->turnRunning ? $this->getLivePhasesService()->findLivePhases((int)$conversation->id) : new ToolCallLivePhases();
        $detachWindowMs = $this->getDetachWindowMs();
        $agentReaderLivePhases = new AgentReaderLivePhases();
        $fileReferences = new AgentConversationFileReferences();
        foreach ($toolCallMessages as $toolCallMessage) {
            $toolCall = $toolCallMessage->toolCall;
            $toolName = (string)($toolCall->name ?? '');
            $isRunning = in_array($toolCall->status ?? null, [AIConversationMessage::STATUS_RUNNING, AIConversationMessage::STATUS_PENDING], true);
            $livePhase = $toolCallLivePhases->findPhaseOfCall((string)($toolCall->toolCallId ?? ''));
            if ($isRunning && ($livePhase !== null || ($toolName !== '' && MCPToolAttributeCatalog::hasAttributeOnToolName($toolName, MCPToolRunsAsBackgroundJob::class)))) {
                $agentReaderLivePhase = new AgentReaderLivePhase();
                $agentReaderLivePhase->toolCallMessageId = (int)($toolCallMessage->id ?? 0);
                $agentReaderLivePhase->toolName = $toolName !== '' ? $toolName : null;
                $agentReaderLivePhase->stepId = AgentTraceStep::buildStepIdOfMessage($toolCallMessage->id ?? null, $toolCallMessage->indexInConversation ?? null, AgentTraceStep::STEP_PART_CALL);
                $agentReaderLivePhase->phase = $livePhase;
                $agentReaderLivePhase->callStartedAt = $toolCall->executionStartedAt ?? null;
                $agentReaderLivePhase->targetLabel = $this->buildTargetLabelOfArguments($toolCall->arguments ?? []);
                $agentReaderLivePhase->detachWindowMs = $toolName !== '' && MCPToolAttributeCatalog::hasAttributeOnToolName($toolName, MCPToolRunsAsBackgroundJob::class) ? $detachWindowMs : null;
                $agentReaderLivePhases->add($agentReaderLivePhase);
            }
            foreach ($toolCall->outcome?->fileReferences?->getElements() ?? [] as $toolCallOutcomeFileReference) {
                $agentConversationFileReference = AgentConversationFileReference::ofPath($toolCallOutcomeFileReference->mountName, $toolCallOutcomeFileReference->path, $toolCallOutcomeFileReference->driveNodeId);
                $fileReferences->add($agentConversationFileReference);
            }
        }
        $agentReaderActivity->livePhases = $agentReaderLivePhases->count() > 0 ? $agentReaderLivePhases : null;
        $turnToolCallMessageIds = array_values(array_filter(array_map(static fn (AIConversationMessage $toolCallMessage): ?int => isset($toolCallMessage->id) ? (int)$toolCallMessage->id : null, $toolCallMessages)));
        if ($turnToolCallMessageIds !== []) {
            foreach ($this->getFileChangesService()->findOfToolCallMessageIds($turnToolCallMessageIds)->getElements() as $fileChange) {
                $agentConversationFileReference = AgentConversationFileReference::ofFileChange($fileChange);
                $fileReferences->add($agentConversationFileReference);
            }
        }
        if ($fileReferences->count() > 0) {
            $agentConversationFileStates = $this->getFileStatesService()->findFileStates($conversation, $fileReferences);
            $agentReaderActivity->pendingScanFileCount = $this->countPendingScan($agentConversationFileStates);
        }
    }

    protected function countPendingScan(AgentConversationFileStates $agentConversationFileStates): int
    {
        $pendingScanCount = 0;
        foreach ($agentConversationFileStates->getElements() as $agentConversationFileState) {
            if ($agentConversationFileState->state === AgentConversationFileState::STATE_PENDING_SCAN) {
                $pendingScanCount++;
            }
        }
        return $pendingScanCount;
    }

    // ---- shared ----

    /** The argument names that name what a call works on, in order of preference */
    public const array TARGET_ARGUMENT_NAMES = ['url', 'address', 'path', 'to', 'channelId', 'query'];

    /** What a running call works on, from its arguments (an address as host and path); null without one */
    protected function buildTargetLabelOfArguments(array $arguments): ?string
    {
        foreach (self::TARGET_ARGUMENT_NAMES as $targetArgumentName) {
            $argumentValue = $arguments[$targetArgumentName] ?? null;
            if (!is_string($argumentValue) || trim($argumentValue) === '') {
                continue;
            }
            return in_array($targetArgumentName, ['url', 'address'], true)
                ? ToolCallOutcomeText::shortenAddress($argumentValue)
                : ToolCallOutcomeText::shorten($argumentValue);
        }
        return null;
    }

    /** @return array<int, AIConversationMessage> the tool-call rows by id, in conversation order */
    protected function collectToolCallMessages(AIConversationMessages $messages): AIConversationMessages
    {
        $toolCallMessages = AIConversationMessages::newInstance();
        foreach ($messages->getElements() as $message) {
            if (($message->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL && isset($message->id, $message->toolCall)) {
                $toolCallMessages->add($message);
            }
        }
        return $toolCallMessages;
    }

    protected function isPostOutcome(ToolCallOutcome $toolCallOutcome): bool
    {
        foreach (self::POST_ACTION_KEY_PREFIXES as $postActionKeyPrefix) {
            if (str_starts_with($toolCallOutcome->actionKey, $postActionKeyPrefix)) {
                return true;
            }
        }
        return false;
    }

    protected function buildFolder(string $path): ?string
    {
        $trimmedPath = trim($path, '/');
        $lastSlashPosition = strrpos($trimmedPath, '/');
        return $lastSlashPosition === false ? null : substr($trimmedPath, 0, $lastSlashPosition);
    }

    protected function findFileChangesOfConversation(AIConversation $conversation): AIConversationFileChanges
    {
        return $this->getFileChangesService()->findOfConversation($conversation);
    }

    protected function getDetachWindowMs(): int
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return max(1, $agentBackgroundJobsService->getDetachWindowSeconds()) * 1000;
    }

    protected function getTraceService(): AgentConversationTraceService
    {
        /** @var AgentConversationTraceService $agentConversationTraceService */
        $agentConversationTraceService = DDDService::instance()->getService(AgentConversationTraceService::class);
        return $agentConversationTraceService;
    }

    protected function getFileChangesService(): AIConversationFileChangesService
    {
        /** @var AIConversationFileChangesService $aIConversationFileChangesService */
        $aIConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        return $aIConversationFileChangesService;
    }

    protected function getFileStatesService(): AgentConversationFileStatesService
    {
        /** @var AgentConversationFileStatesService $agentConversationFileStatesService */
        $agentConversationFileStatesService = DDDService::instance()->getService(AgentConversationFileStatesService::class);
        return $agentConversationFileStatesService;
    }

    protected function getLivePhasesService(): AgentToolCallLivePhasesService
    {
        /** @var AgentToolCallLivePhasesService $agentToolCallLivePhasesService */
        $agentToolCallLivePhasesService = DDDService::instance()->getService(AgentToolCallLivePhasesService::class);
        return $agentToolCallLivePhasesService;
    }
}
