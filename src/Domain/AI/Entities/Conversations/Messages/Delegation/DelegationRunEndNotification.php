<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The ONE notification of one sub-agent run's end: rendered from the records only — number, label,
 * status, verdict or reason, the parent's other unfinished sub-agents, and the requesting tool's next step once its last
 * sub-agent ended (rendered once: in the notification of its LAST run end). Facts only, no instruction to answer. The `[SIGNAL:…]` prefix is the wire mapper's; this text is the
 * signal row's message.
 *
 * @phpstan-consistent-constructor
 */
class DelegationRunEndNotification extends ValueObject
{
    /** The longest verdict a notification carries; a longer one is cut with a pointer to the drill-down. */
    public const int VERDICT_MAX_LENGTH = 8000;

    /** The other unfinished sub-agents named in the "Still running" line; the rest are counted. */
    public const int STILL_RUNNING_NAMED_MAX = 8;

    /** The longest failure text of one item's line of a set ({@see buildSetItemLine()}). */
    public const int SET_ITEM_FAILURE_MAX_LENGTH = 200;

    /** The failed items a set's summary names; the rest are counted. */
    public const int SET_SUMMARY_FAILED_NAMED_MAX = 8;

    /** The number of the sub-agent whose run ended; null for a legacy record. */
    public ?int $subAgentNumber = null;

    /** The run that ended. */
    public int $runNumber = 1;

    /** Whether the notification resumes an idle parent (false: it rides the parent's next genuine turn). */
    public bool $resumesParent = true;

    /** The signal row's message. */
    public string $text = '';

    /** Whether the text carries the summary of a set ({@see buildSetSummary()}): the last end of a set whose summary was not dropped. */
    public bool $carriesSetSummary = false;

    /**
     * @param DelegationSubAgentRecord $delegationSubAgentRecord the record AFTER the run end was written
     * @param DelegationSubAgentRecords $otherUnfinishedRecords the parent's OTHER records with an unfinished run
     * @param DelegationSubAgentRecords $requesterSiblingRecords every record of the same requesting tool call, this one included
     * @param AgentBackgroundJobs $otherUnreportedBackgroundJobs the root's unreported background jobs (named in "Still running")
     * @param int|null $setGalleryPictureCount for the last end of a set ({@see DelegationSubAgentRecord::$reportsRunEndInOneLine}):
     *        the set's pictures a gallery of the parent shows, written BEFORE this notification; 0 = none could be shown;
     *        null = not known (no gallery sentence)
     */
    public static function buildFor(
        DelegationSubAgentRecord $delegationSubAgentRecord,
        int $runNumber,
        DelegationSubAgentRecords $otherUnfinishedRecords,
        DelegationSubAgentRecords $requesterSiblingRecords,
        AgentBackgroundJobs $otherUnreportedBackgroundJobs,
        DateTime $now,
        ?int $setGalleryPictureCount = null
    ): static {
        $delegationRunEndNotification = new static();
        $delegationRunEndNotification->subAgentNumber = $delegationSubAgentRecord->number;
        $delegationRunEndNotification->runNumber = $runNumber;
        $endedRun = $delegationSubAgentRecord->runs->getRun($runNumber) ?? $delegationSubAgentRecord->getCurrentRun();
        // a run the platform cancelled because newer work replaced it (a superseded edit) never resumes the
        // parent for the replaced work — its end rides the parent's next genuine turn. A request that resumes only when
        // all its runs ended (a picture set) does not resume for an end while another of its runs is unfinished: the
        // last end resumes and the turn it opens reads every end at once; two picture sets wake once, when both ended
        $delegationRunEndNotification->resumesParent = !$delegationSubAgentRecord->notifiesParentWithoutResuming
            && $endedRun?->failureReason !== DelegationSubAgentRun::FAILURE_REASON_SUPERSEDED
            && !($delegationSubAgentRecord->resumesParentOnlyWhenRequestEnded && $delegationSubAgentRecord->holdsItsWakeForUnfinishedWork($requesterSiblingRecords));
        if ($delegationSubAgentRecord->reportsRunEndInOneLine) {
            // an item of a set: one line, and on the set's last end its summary — no verdict, no "Still running" list
            $notificationLines = [self::buildSetItemLine($delegationSubAgentRecord, $endedRun, $now)];
            if (self::isLastEndOfSet($delegationSubAgentRecord, $requesterSiblingRecords)) {
                $notificationLines[] = self::buildSetSummary($delegationSubAgentRecord, $requesterSiblingRecords, $setGalleryPictureCount);
                $delegationRunEndNotification->carriesSetSummary = true;
            }
            $requestEndedLine = self::buildRequestEndedLine($delegationSubAgentRecord, $requesterSiblingRecords);
            if ($requestEndedLine !== null) {
                $notificationLines[] = $requestEndedLine;
            }
            $delegationRunEndNotification->text = implode("\n", $notificationLines);
            return $delegationRunEndNotification;
        }
        $notificationLines = [self::buildRunEndText($delegationSubAgentRecord, $endedRun, $now)];
        $stillRunningLine = self::buildStillRunningLine($otherUnfinishedRecords, $otherUnreportedBackgroundJobs, $now);
        if ($stillRunningLine !== null) {
            $notificationLines[] = $stillRunningLine;
        }
        $requestEndedLine = self::buildRequestEndedLine($delegationSubAgentRecord, $requesterSiblingRecords);
        if ($requestEndedLine !== null) {
            $notificationLines[] = $requestEndedLine;
        }
        $delegationRunEndNotification->text = implode("\n", $notificationLines);
        return $delegationRunEndNotification;
    }

    /**
     * Takes the set's end summary out of the text (the summary line built with
     * {@see buildSetSummary()}): the notifier that lost the claim of the summary writes the item's line alone
     */
    public function removeSetSummaryLine(string $setSummaryLine): void
    {
        $textLines = explode("\n", $this->text);
        $summaryLinePosition = array_search($setSummaryLine, $textLines, true);
        if ($summaryLinePosition === false) {
            return;
        }
        array_splice($textLines, (int)$summaryLinePosition, 1);
        $this->text = implode("\n", $textLines);
        $this->carriesSetSummary = false;
    }

    /** Adds a line under the text (a fact the platform adds to a set's summary, such as the turn's picture total). */
    public function appendLine(string $line): void
    {
        $this->text = $this->text === '' ? $line : $this->text . "\n" . $line;
    }

    /**
     * Whether the end of `$delegationSubAgentRecord` is the last of its set told to the parent: every other item of the
     * request ({@see DelegationSubAgentRecord::$requestedByToolCallId}) ended AND was told — the notifiers write one
     * after the other under the parent's lock, so of two ends close together only the later one carries the summary
     * (as with the request's next step).
     */
    public static function isLastEndOfSet(DelegationSubAgentRecord $delegationSubAgentRecord, DelegationSubAgentRecords $requesterSiblingRecords): bool
    {
        if ($delegationSubAgentRecord->hasUnfinishedRun() || $delegationSubAgentRecord->requestedByToolCallId === null) {
            return false;
        }
        foreach ($requesterSiblingRecords->getOfRequesterToolCallId($delegationSubAgentRecord->requestedByToolCallId)->getElements() as $siblingRecord) {
            if ($siblingRecord->number !== null && $siblingRecord->number === $delegationSubAgentRecord->number) {
                continue;
            }
            if (!$siblingRecord->hasCurrentRunEndedAndBeenReported()) {
                return false;
            }
        }
        return true;
    }

    /** What follows the id of an item's file that is still in the drive's scan */
    public const string IN_THE_SCAN_NOTE = '(in the scan, readable in a moment)';

    /**
     * The one line of a set item's run end: `#7 «lion» done (31 s): drive/812 · $0.042`, or
     * `#7 «lion» FAILED: <reason>. Nothing was saved by it.` — the item's files by reference, never the tool's whole result
     * (model, size, quality, folder and the gallery note are the same for every item; the summary names them once).
     */
    public static function buildSetItemLine(DelegationSubAgentRecord $delegationSubAgentRecord, ?DelegationSubAgentRun $endedRun, DateTime $now): string
    {
        $itemName = $delegationSubAgentRecord->buildName();
        if ($endedRun === null) {
            return $itemName . ' ended without a result.';
        }
        if ($endedRun->hasFailed()) {
            $failureText = trim((string)$endedRun->verdict) !== '' ? (string)$endedRun->verdict : (string)$endedRun->buildFailureText();
            $failureText = trim((string)preg_replace('/\s+/u', ' ', $failureText));
            if (mb_strlen($failureText) > self::SET_ITEM_FAILURE_MAX_LENGTH) {
                $failureText = mb_substr($failureText, 0, self::SET_ITEM_FAILURE_MAX_LENGTH) . ' …';
            }
            return $itemName . ' FAILED: ' . rtrim($failureText, '.') . '. Nothing was saved by it.';
        }
        $runSeconds = $endedRun->getRunSeconds($now);
        $itemHead = $itemName . ' done' . ($runSeconds === null ? '' : ' (' . DelegationSubAgentRun::formatDuration($runSeconds) . ')');
        $pictureReferences = $delegationSubAgentRecord->findPictureReferencesOfCurrentRun();
        // a file still in the drive's scan has its id already: named now, never "nothing to show yet"
        foreach ($delegationSubAgentRecord->findFilesInTheScanOfCurrentRun() as $scanningReference) {
            if (!in_array($scanningReference, $pictureReferences, true)) {
                $pictureReferences[] = $scanningReference . ' ' . self::IN_THE_SCAN_NOTE;
            }
        }
        $itemFacts = $pictureReferences === [] ? 'nothing to show yet' : implode(', ', $pictureReferences);
        if ($endedRun->costInUsd !== null && $endedRun->costInUsd > 0.0) {
            $itemFacts .= ' · $' . number_format($endedRun->costInUsd, 3, '.', '');
        }
        return $itemHead . ': ' . $itemFacts;
    }

    /**
     * The summary of a set on its last end: how many items made and failed (the failed ones named), the total cost, the
     * folder of the results with the `copyFiles` call that brings them into the workspace ({@see buildCopyIntoWorkspaceLine()};
     * for a folder the model named, {@see NAMED_FOLDER_PATHS_LINE}: they are at the paths the start named), and whether the set's gallery is ALREADY shown to the owner (it is written before this
     * notification) — the last words the model reads about the set, so it never promises a gallery that is on screen.
     */
    public static function buildSetSummary(DelegationSubAgentRecord $delegationSubAgentRecord, DelegationSubAgentRecords $requesterSiblingRecords, ?int $setGalleryPictureCount): string
    {
        $recordsOfSet = $delegationSubAgentRecord->requestedByToolCallId !== null
            ? $requesterSiblingRecords->getOfRequesterToolCallId($delegationSubAgentRecord->requestedByToolCallId)
            : new DelegationSubAgentRecords();
        if ($recordsOfSet->getByNumber((int)$delegationSubAgentRecord->number) === null) {
            $recordsOfSet->add($delegationSubAgentRecord);
        }
        $itemCount = 0;
        $madeCount = 0;
        $failedNames = [];
        $failedCount = 0;
        $totalCostInUsd = 0.0;
        $folderReference = null;
        $isInNamedFolder = false;
        foreach ($recordsOfSet->getElements() as $itemRecord) {
            if ($itemRecord->task instanceof AgentDelegationToolRunTask && trim((string)($itemRecord->task->toolArguments['folder'] ?? '')) !== '') {
                $isInNamedFolder = true;
            }
            $itemRun = $itemRecord->number === $delegationSubAgentRecord->number ? $delegationSubAgentRecord->getCurrentRun() : $itemRecord->getCurrentRun();
            $itemCount++;
            $totalCostInUsd += (float)($itemRun?->costInUsd ?? 0.0);
            if ($itemRun === null || $itemRun->hasFailed()) {
                $failedCount++;
                if (count($failedNames) < self::SET_SUMMARY_FAILED_NAMED_MAX) {
                    $failedNames[] = $itemRecord->buildName();
                }
                continue;
            }
            $madeCount++;
            if ($folderReference === null && preg_match('/\(folder ([^)\s]+)\)/', (string)$itemRun->verdict, $folderMatch) === 1) {
                $folderReference = $folderMatch[1];
            }
        }
        $summary = 'Set of `' . ($delegationSubAgentRecord->requestedByToolName ?? 'the tool') . '` ended: '
            . $madeCount . ' of ' . $itemCount . ' made';
        if ($failedCount > 0) {
            $summary .= ', ' . $failedCount . ' failed (' . implode(', ', $failedNames) . ($failedCount > count($failedNames) ? ' and ' . ($failedCount - count($failedNames)) . ' more' : '') . ')';
        }
        if ($totalCostInUsd > 0.0) {
            $summary .= ', total $' . number_format($totalCostInUsd, 2, '.', '');
        }
        if ($folderReference !== null) {
            $summary .= ', in the folder ' . $folderReference;
        }
        $summary .= '.';
        if ($folderReference !== null && $madeCount > 0) {
            // a set in a folder the model named landed at the paths its start text listed, in the own drive: the
            // copy line contradicted that start text ("no copy needed") and cost a copy and a read step
            $summary .= ' ' . ($isInNamedFolder ? static::NAMED_FOLDER_PATHS_LINE : static::buildCopyIntoWorkspaceLine($folderReference));
        }
        if ($setGalleryPictureCount !== null && $setGalleryPictureCount > 0) {
            return $summary . ' The gallery with ' . $setGalleryPictureCount . ' picture' . ($setGalleryPictureCount === 1 ? '' : 's')
                . ' is ALREADY shown to the owner: do not promise it. Go on with the task; when you report, one short line on what was made is enough.';
        }
        if ($setGalleryPictureCount === 0 && $madeCount > 0) {
            return $summary . ' No gallery could be shown here: name the folder if the owner asks where they are.';
        }
        return $summary;
    }

    /** The end of a set in a folder the model named: the pictures are where its start said, nothing to copy. */
    public const string NAMED_FOLDER_PATHS_LINE = 'They are at the paths the set\'s start named, in your own drive: build with those paths, no copy needed.';

    /**
     * How the results of a set reach the sandbox or a document tool: the exact `copyFiles` call over the set's folder into
     * the work folder (`work/<task>/`) — the results live in the drive, a search of the file system does not find them,
     * and only the finished document goes to `out/` (every file there is delivered to the owner).
     */
    public static function buildCopyIntoWorkspaceLine(string $folderReference): string
    {
        return sprintf(
            'To use them in the sandbox or a document, copy them into the work folder first: copyFiles {"paths": [%s], "to": "work/<task>/"} — they are not in the workspace, do not search for them there; only the finished document goes to out/.',
            (string)json_encode($folderReference, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    protected static function buildRunEndText(DelegationSubAgentRecord $delegationSubAgentRecord, ?DelegationSubAgentRun $endedRun, DateTime $now): string
    {
        $subAgentName = 'Sub-agent ' . $delegationSubAgentRecord->buildName();
        if ($endedRun === null) {
            return $subAgentName . ' ended. No result.';
        }
        $verdict = trim((string)$endedRun->verdict);
        if ($endedRun->hasFailed()) {
            if ($delegationSubAgentRecord->task instanceof AgentDelegationToolRunTask) {
                $failureVerdict = $verdict !== '' ? $verdict : (string)$endedRun->buildFailureText();
                // a legacy background operation that is no plain tool call names its operation (the CMS detection)
                $failedToolName = $delegationSubAgentRecord->task->toolName !== ''
                    ? $delegationSubAgentRecord->task->toolName
                    : (string)$delegationSubAgentRecord->task->legacyBackgroundOperationName;
                return $subAgentName . ' FAILED: `' . $failedToolName . '` — '
                    . rtrim(self::cutVerdict($failureVerdict, $delegationSubAgentRecord), '.') . '. Nothing was saved by it.';
            }
            return $subAgentName . ' ' . $endedRun->getModelFacingStatus() . ' (' . $endedRun->buildFailureText() . '). No result.';
        }
        $runSeconds = $endedRun->getRunSeconds($now);
        $runFacts = 'run ' . $endedRun->runNumber . ($runSeconds === null ? '' : ', ' . DelegationSubAgentRun::formatDuration($runSeconds));
        $runEndHead = $subAgentName . ' ' . $endedRun->getModelFacingStatus() . ' (' . $runFacts . ').';
        if ($verdict === '') {
            return $runEndHead . ' It returned no result.';
        }
        return $runEndHead . " Result:\n" . self::cutVerdict($verdict, $delegationSubAgentRecord);
    }

    protected static function cutVerdict(string $verdict, DelegationSubAgentRecord $delegationSubAgentRecord): string
    {
        if (mb_strlen($verdict) <= self::VERDICT_MAX_LENGTH) {
            return $verdict;
        }
        $drillDownPointer = $delegationSubAgentRecord->number === null
            ? ''
            : ' — check_delegations({subAgent: ' . $delegationSubAgentRecord->number . '}) shows the whole result';
        $keptVerdict = mb_substr($verdict, 0, self::VERDICT_MAX_LENGTH);
        // a line the platform wrote about what it STORED (for example the links it verified on a page and saved)
        // is never cut away: the skill reads it from the notification
        $platformStoredLinesBeyondTheCut = [];
        foreach (preg_split('/\R/u', mb_substr($verdict, self::VERDICT_MAX_LENGTH)) ?: [] as $verdictLine) {
            if (str_contains($verdictLine, ToolCall::RESULT_MARKER_PLATFORM_STORED)) {
                $platformStoredLinesBeyondTheCut[] = trim($verdictLine);
            }
        }
        $cutLine = "\n… (cut" . $drillDownPointer . ')';
        if ($platformStoredLinesBeyondTheCut !== [] && !str_contains($keptVerdict, ToolCall::RESULT_MARKER_PLATFORM_STORED)) {
            return $keptVerdict . $cutLine . "\n" . implode("\n", $platformStoredLinesBeyondTheCut);
        }
        return $keptVerdict . $cutLine;
    }

    /**
     * The "Still running:" line of a run-end or job-end notification: the other unfinished sub-agents, then the other
     * unreported background jobs by their label without their number (`background job «label» (95 s)`), at most
     * {@see STILL_RUNNING_NAMED_MAX} names in all, the rest counted; null when nothing else runs.
     */
    public static function buildStillRunningLine(DelegationSubAgentRecords $otherUnfinishedRecords, AgentBackgroundJobs $otherUnreportedBackgroundJobs, DateTime $now): ?string
    {
        $stillRunningNames = [];
        $unnamedCount = 0;
        foreach ($otherUnfinishedRecords->getElements() as $unfinishedRecord) {
            if (!$unfinishedRecord->hasUnfinishedRun()) {
                continue;
            }
            if (count($stillRunningNames) >= self::STILL_RUNNING_NAMED_MAX) {
                $unnamedCount++;
                continue;
            }
            $currentRun = $unfinishedRecord->getCurrentRun();
            $runSeconds = $currentRun?->getRunSeconds($now);
            $runAge = $currentRun === null || $currentRun->isQueued() || $runSeconds === null
                ? 'queued'
                : DelegationSubAgentRun::formatDuration($runSeconds);
            $stillRunningNames[] = $unfinishedRecord->buildName() . ' (' . $runAge . ')';
        }
        foreach ($otherUnreportedBackgroundJobs->getElements() as $unreportedBackgroundJob) {
            if (count($stillRunningNames) >= self::STILL_RUNNING_NAMED_MAX) {
                $unnamedCount++;
                continue;
            }
            $stillRunningNames[] = 'background job ' . $unreportedBackgroundJob->buildStillRunningName($now);
        }
        if ($stillRunningNames === []) {
            return null;
        }
        return 'Still running: ' . implode(', ', $stillRunningNames) . ($unnamedCount > 0 ? ' and ' . $unnamedCount . ' more' : '') . '.';
    }

    protected static function buildRequestEndedLine(DelegationSubAgentRecord $delegationSubAgentRecord, DelegationSubAgentRecords $requesterSiblingRecords): ?string
    {
        $nextStep = trim((string)$delegationSubAgentRecord->nextStepWhenAllSubAgentsOfRequestEnded);
        if ($delegationSubAgentRecord->requestedByToolCallId === null || $nextStep === '') {
            return null;
        }
        if ($delegationSubAgentRecord->hasUnfinishedRun()) {
            return null;
        }
        $recordsOfRequest = $requesterSiblingRecords->getOfRequesterToolCallId($delegationSubAgentRecord->requestedByToolCallId);
        // shown ONCE: in the notification of the request's last run end — every OTHER sub-agent of the request ended and
        // was told already (two run ends close together both see "all ended"; the notifiers write one after the other
        // under the parent's lock, so only the later one finds the earlier one reported)
        // a request whose work newer work replaced (a superseded edit) owes no next step any more
        if ($delegationSubAgentRecord->getCurrentRun()?->failureReason === DelegationSubAgentRun::FAILURE_REASON_SUPERSEDED) {
            return null;
        }
        foreach ($recordsOfRequest->getElements() as $siblingRecord) {
            if ($siblingRecord->getCurrentRun()?->failureReason === DelegationSubAgentRun::FAILURE_REASON_SUPERSEDED) {
                return null;
            }
            if ($siblingRecord->number !== null && $siblingRecord->number === $delegationSubAgentRecord->number) {
                continue;
            }
            if (!$siblingRecord->hasCurrentRunEndedAndBeenReported()) {
                return null;
            }
        }
        $requestSize = max(1, $recordsOfRequest->count());
        $requesterName = '`' . ($delegationSubAgentRecord->requestedByToolName ?? 'the tool') . '`';
        $requestEnded = $requestSize === 1
            ? 'The sub-agent started by ' . $requesterName . ' has ended.'
            : 'All ' . $requestSize . ' sub-agents started by ' . $requesterName . ' have ended.';
        return $requestEnded . ' NEXT: ' . $nextStep;
    }
}
