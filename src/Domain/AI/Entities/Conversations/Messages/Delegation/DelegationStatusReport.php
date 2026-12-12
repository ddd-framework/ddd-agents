<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The `check_delegations` answer: every sub-agent record of the conversation — the newest
 * {@see RECORDS_IN_FULL_MAX} in a line each with the live look of a running child, older ones counted, the records of old
 * multi-task rows summed up — then the root's newest background jobs, a line each with the provider's live line of a
 * running one; or ONE sub-agent record in full with the child's last steps (`subAgent` given). Pure over the passed
 * records, live activities, jobs and live lines; the dispatch gathers them.
 *
 * @phpstan-consistent-constructor
 */
class DelegationStatusReport extends ValueObject
{
    /** The newest records listed in a line each. */
    public const int RECORDS_IN_FULL_MAX = 20;

    /** The newest steps of a child the drill-down lists. */
    public const int DRILL_DOWN_STEPS_MAX = 5;

    /** The newest background jobs of the root the report lists (the dispatch reads no more). */
    public const int BACKGROUND_JOBS_LISTED_MAX = 20;

    /** The report's closing line: facts only, no polling. */
    public const string CLOSING_LINE = "Each sub-agent's end arrives as a notification by itself — no need to poll.";

    /** The closing line of a report that lists background jobs. */
    public const string CLOSING_LINE_WITH_BACKGROUND_JOBS = "Each sub-agent's and each background job's end arrives as a notification by itself — no need to poll.";

    /** The answer when there is nothing to report. */
    public const string NOTHING_TO_REPORT_TEXT = 'No sub-agents and no background jobs in this conversation yet.';

    /** The report text. */
    public string $text = '';

    /**
     * A sub-agent of the report has an unfinished run, or a background job of it has not ended: the work the report
     * names is still going (a check without news since the previous one is refused, {@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool::isRepeatWithoutNews()}).
     */
    public bool $hasWorkStillRunning = false;

    /**
     * @param AgentBackgroundJobs $backgroundJobs the root's newest background jobs, newest first (at most {@see BACKGROUND_JOBS_LISTED_MAX} are listed)
     * @param array<int, string> $liveLineByBackgroundJobId the provider's live line of each running job, by job id
     */
    public static function buildFor(
        DelegationSubAgentRecords $delegationSubAgentRecords,
        AgentSubAgentLiveActivities $agentSubAgentLiveActivities,
        DateTime $now,
        ?int $subAgentNumber,
        AgentBackgroundJobs $backgroundJobs,
        array $liveLineByBackgroundJobId
    ): static {
        $delegationStatusReport = new static();
        $delegationStatusReport->text = $subAgentNumber === null
            ? self::buildOverviewText($delegationSubAgentRecords, $agentSubAgentLiveActivities, $now, $backgroundJobs, $liveLineByBackgroundJobId)
            : self::buildDrillDownText($delegationSubAgentRecords, $agentSubAgentLiveActivities, $now, $subAgentNumber);
        foreach ($delegationSubAgentRecords->getElements() as $delegationSubAgentRecord) {
            if ($delegationSubAgentRecord->hasUnfinishedRun()) {
                $delegationStatusReport->hasWorkStillRunning = true;
            }
        }
        foreach ($backgroundJobs->getElements() as $agentBackgroundJob) {
            if (!$agentBackgroundJob->hasEnded()) {
                $delegationStatusReport->hasWorkStillRunning = true;
            }
        }
        return $delegationStatusReport;
    }

    public function toModelText(): string
    {
        return $this->text;
    }

    /**
     * @param array<int, string> $liveLineByBackgroundJobId
     */
    protected static function buildOverviewText(
        DelegationSubAgentRecords $delegationSubAgentRecords,
        AgentSubAgentLiveActivities $agentSubAgentLiveActivities,
        DateTime $now,
        AgentBackgroundJobs $backgroundJobs,
        array $liveLineByBackgroundJobId
    ): string {
        $numberedRecords = $delegationSubAgentRecords->getNumbered()->getElements();
        $legacyRecords = $delegationSubAgentRecords->getLegacy()->getElements();
        $listedBackgroundJobs = array_slice($backgroundJobs->getElements(), 0, self::BACKGROUND_JOBS_LISTED_MAX);
        if ($numberedRecords === [] && $legacyRecords === [] && $listedBackgroundJobs === []) {
            return self::NOTHING_TO_REPORT_TEXT;
        }
        $reportLines = [];
        if ($numberedRecords !== []) {
            $reportLines[] = 'Sub-agents of this conversation (' . count($numberedRecords) . '):';
            $olderRecords = array_slice($numberedRecords, 0, max(0, count($numberedRecords) - self::RECORDS_IN_FULL_MAX));
            if ($olderRecords !== []) {
                $olderUnfinishedCount = count(array_filter(
                    $olderRecords,
                    static fn (DelegationSubAgentRecord $olderRecord): bool => $olderRecord->hasUnfinishedRun()
                ));
                $reportLines[] = '  (' . count($olderRecords) . ' older sub-agents not listed'
                    . ($olderUnfinishedCount > 0 ? ', ' . $olderUnfinishedCount . ' of them still running' : ', all ended') . ')';
            }
            foreach (array_slice($numberedRecords, -self::RECORDS_IN_FULL_MAX) as $listedRecord) {
                $reportLines[] = '  ' . self::buildRecordLine($listedRecord, $agentSubAgentLiveActivities, $now);
            }
        }
        if ($legacyRecords !== []) {
            $legacyWithResultCount = count(array_filter(
                $legacyRecords,
                static fn (DelegationSubAgentRecord $legacyRecord): bool => $legacyRecord->getCurrentRun()?->status === DelegationSubAgentRun::STATUS_COMPLETED
            ));
            $reportLines[] = 'Earlier delegations (before sub-agent numbers): ' . count($legacyRecords) . ' sub-agents, '
                . ($legacyWithResultCount === count($legacyRecords) ? 'all with a result' : $legacyWithResultCount . ' with a result') . '.';
        }
        if ($listedBackgroundJobs !== []) {
            $reportLines[] = 'Background jobs of this conversation (' . count($listedBackgroundJobs) . '):';
            foreach ($listedBackgroundJobs as $listedBackgroundJob) {
                $reportLines[] = '  ' . self::buildBackgroundJobLine($listedBackgroundJob, $liveLineByBackgroundJobId[(int)($listedBackgroundJob->id ?? 0)] ?? null, $now);
            }
        }
        $reportLines[] = $listedBackgroundJobs !== [] ? self::CLOSING_LINE_WITH_BACKGROUND_JOBS : self::CLOSING_LINE;
        return implode("\n", $reportLines);
    }

    /**
     * One job of the report: `#12 «npm run build» RUNNING 95 s (limit 600 s) · <live line>`; a wake-up that has not rung
     * `#14 «check the import» WAKE-UP rings in 240 s`; an ended job `#11 «import» SUCCEEDED (ended 10 min ago, reported)`.
     */
    public static function buildBackgroundJobLine(AgentBackgroundJob $agentBackgroundJob, ?string $liveLine, DateTime $now): string
    {
        $jobName = $agentBackgroundJob->buildName();
        $startedBySubAgentSuffix = $agentBackgroundJob->wasStartedBySubAgent() ? ' · started by a sub-agent' : '';
        if (!$agentBackgroundJob->hasEnded()) {
            $dueAt = $agentBackgroundJob->dueAt ?? null;
            if (($agentBackgroundJob->kind ?? null) === AgentTimerBackgroundJobProviderService::KIND && $dueAt !== null) {
                $ringsInSeconds = max(0, $dueAt->getTimestamp() - $now->getTimestamp());
                return $jobName . ' WAKE-UP ' . ($ringsInSeconds > 0 ? 'rings in ' . $ringsInSeconds . ' s' : 'rings now') . $startedBySubAgentSuffix;
            }
            $runningFacts = $jobName . ' RUNNING ' . $agentBackgroundJob->getRunSeconds($now) . ' s';
            $startedAt = $agentBackgroundJob->startedAt ?? null;
            $deadlineAt = $agentBackgroundJob->deadlineAt ?? null;
            if ($startedAt !== null && $deadlineAt !== null) {
                $runningFacts .= ' (limit ' . max(0, $deadlineAt->getTimestamp() - $startedAt->getTimestamp()) . ' s)';
            }
            if (($agentBackgroundJob->liveStatus ?? null) === AgentBackgroundJob::LIVE_STATUS_WAITING_FOR_HOST) {
                $liveNote = trim((string)($agentBackgroundJob->liveNote ?? ''));
                $runningFacts .= ' · waiting for the host' . ($liveNote !== '' ? ': ' . $liveNote : '');
            }
            $trimmedLiveLine = trim((string)$liveLine);
            return $runningFacts . ($trimmedLiveLine !== '' ? ' · ' . $trimmedLiveLine : '') . $startedBySubAgentSuffix;
        }
        $endedAt = $agentBackgroundJob->endedAt ?? null;
        $endFacts = [];
        if ($endedAt !== null) {
            $endFacts[] = 'ended ' . DelegationSubAgentRun::formatDuration(max(0, $now->getTimestamp() - $endedAt->getTimestamp())) . ' ago';
        }
        $endFacts[] = match ($agentBackgroundJob->reportKind ?? null) {
            null => 'its notification follows',
            AgentBackgroundJob::REPORT_KIND_AGENT_STOP => 'stopped by you',
            AgentBackgroundJob::REPORT_KIND_OWNER_STOP => 'stopped by the owner',
            AgentBackgroundJob::REPORT_KIND_TURN_STOP, AgentBackgroundJob::REPORT_KIND_RUN_CANCEL => 'stopped with the turn',
            default => 'reported',
        };
        return $jobName . ' ' . ($agentBackgroundJob->state ?? '?') . ' (' . implode(', ', $endFacts) . ')' . $startedBySubAgentSuffix;
    }

    protected static function buildRecordLine(
        DelegationSubAgentRecord $delegationSubAgentRecord,
        AgentSubAgentLiveActivities $agentSubAgentLiveActivities,
        DateTime $now
    ): string {
        $recordLine = $delegationSubAgentRecord->buildStatusLine($now);
        if ($delegationSubAgentRecord->getCurrentRun()?->status !== DelegationSubAgentRun::STATUS_RUNNING) {
            return $recordLine;
        }
        $agentSubAgentLiveActivity = $agentSubAgentLiveActivities->getForChildConversationId($delegationSubAgentRecord->childConversationId);
        return $agentSubAgentLiveActivity === null ? $recordLine : $recordLine . $agentSubAgentLiveActivity->buildActivitySuffix($now);
    }

    protected static function buildDrillDownText(
        DelegationSubAgentRecords $delegationSubAgentRecords,
        AgentSubAgentLiveActivities $agentSubAgentLiveActivities,
        DateTime $now,
        int $subAgentNumber
    ): string {
        $delegationSubAgentRecord = $delegationSubAgentRecords->getByNumber($subAgentNumber);
        if ($delegationSubAgentRecord === null) {
            return 'No sub-agent #' . $subAgentNumber . ' in this conversation — check_delegations lists them.';
        }
        $drillDownLines = ['Sub-agent ' . $delegationSubAgentRecord->buildName() . ' — ' . $delegationSubAgentRecord->runs->countRuns() . ' run(s):'];
        foreach ($delegationSubAgentRecord->runs->getRunsInOrder() as $delegationSubAgentRun) {
            $drillDownLines[] = self::buildDrillDownRunText($delegationSubAgentRun, $now);
        }
        $agentSubAgentLiveActivity = $delegationSubAgentRecord->hasUnfinishedRun()
            ? $agentSubAgentLiveActivities->getForChildConversationId($delegationSubAgentRecord->childConversationId)
            : null;
        if ($agentSubAgentLiveActivity !== null && $agentSubAgentLiveActivity->newestSteps !== []) {
            $drillDownLines[] = 'Last steps (newest first, ' . $agentSubAgentLiveActivity->stepCount . ' in this run):';
            foreach (array_slice($agentSubAgentLiveActivity->newestSteps, 0, self::DRILL_DOWN_STEPS_MAX) as $agentSubAgentLiveStep) {
                $drillDownLines[] = '  - ' . $agentSubAgentLiveStep->buildStepLine($now);
            }
        }
        $drillDownLines[] = self::CLOSING_LINE;
        return implode("\n", $drillDownLines);
    }

    protected static function buildDrillDownRunText(DelegationSubAgentRun $delegationSubAgentRun, DateTime $now): string
    {
        $runFacts = [$delegationSubAgentRun->hasEnded() ? $delegationSubAgentRun->getModelFacingStatus() : $delegationSubAgentRun->status];
        $runSeconds = $delegationSubAgentRun->getRunSeconds($now);
        if ($runSeconds !== null && $delegationSubAgentRun->status !== DelegationSubAgentRun::STATUS_NOT_RUN) {
            $runFacts[] = ($delegationSubAgentRun->hasEnded() ? 'ran ' : 'for ') . DelegationSubAgentRun::formatDuration($runSeconds);
        }
        $continuedByText = $delegationSubAgentRun->buildContinuedByText();
        if ($continuedByText !== null) {
            $runFacts[] = $continuedByText . ($delegationSubAgentRun->openingMessage !== null ? ': "' . $delegationSubAgentRun->openingMessage . '"' : '');
        }
        $runText = '  run ' . $delegationSubAgentRun->runNumber . ': ' . implode(', ', $runFacts);
        $failureText = $delegationSubAgentRun->buildFailureText();
        if ($failureText !== null) {
            return $runText . ' — ' . $failureText;
        }
        $verdict = trim((string)$delegationSubAgentRun->verdict);
        return $verdict === '' ? $runText : $runText . " — Result:\n" . $verdict;
    }
}
