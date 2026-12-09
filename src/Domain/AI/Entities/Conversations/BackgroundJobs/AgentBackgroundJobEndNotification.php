<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The ONE notification of one background job's end, written into the root as a signal row
 * (`BACKGROUND_JOB_ENDED` or `BACKGROUND_JOB_ENDED_WITHOUT_RESUME`): head line by state, "Started by …" for a job a
 * sub-agent started, the outcome cut at {@see AgentBackgroundJobOutcome::TEXT_MAX_LENGTH}, and the "Still running:"
 * line ({@see \DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationRunEndNotification::buildStillRunningLine()}).
 * Facts only, no instruction to answer.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundJobEndNotification extends ValueObject
{
    /** @var string The signal row's message */
    public string $text = '';

    /**
     * @param AgentBackgroundJob $agentBackgroundJob The job AFTER its end (and its outcome) was written
     * @param string|null $startedBySubAgentName The name of the sub-agent that started it; null for the root itself
     * @param DelegationSubAgentRecords $otherUnfinishedSubAgentRecords The root's sub-agents with an unfinished run
     * @param AgentBackgroundJobs $otherUnreportedBackgroundJobs The root's OTHER unreported jobs
     */
    public static function buildFor(
        AgentBackgroundJob $agentBackgroundJob,
        ?string $startedBySubAgentName,
        DelegationSubAgentRecords $otherUnfinishedSubAgentRecords,
        AgentBackgroundJobs $otherUnreportedBackgroundJobs,
        DateTime $now
    ): static {
        $agentBackgroundJobEndNotification = new static();
        $lines = [static::buildHeadLine($agentBackgroundJob, $startedBySubAgentName, $now)];
        if (!static::isWakeUpThatRang($agentBackgroundJob)) {
            array_push($lines, ...static::buildResultLines($agentBackgroundJob));
        }
        $stillRunningLine = DelegationRunEndNotification::buildStillRunningLine($otherUnfinishedSubAgentRecords, $otherUnreportedBackgroundJobs, $now);
        if ($stillRunningLine !== null) {
            $lines[] = $stillRunningLine;
        }
        // marked third-party text (a command's output) carries the reading rule of the marks, even when the cut took
        // the provider's own copy of it
        $agentBackgroundJobEndNotification->text = ToolResultUntrustedSegments::appendReadingRuleWhenMarked(implode("\n", $lines));
        return $agentBackgroundJobEndNotification;
    }

    /**
     * `Background job «label» SUCCEEDED (ran 4 min 12 s). Started by sub-agent #3 «Build».`; a wake-up that rang:
     * `Wake-up (set 10 min ago): <note>`. The job is named by its label (the provider's reference inside it, e.g.
     * `«site download dl-38 of example.com»`), never by its internal number
     * ({@see AgentBackgroundJob::buildNameWithoutNumber()}): the model passes this line on to the owner.
     */
    protected static function buildHeadLine(AgentBackgroundJob $agentBackgroundJob, ?string $startedBySubAgentName, DateTime $now): string
    {
        if (static::isWakeUpThatRang($agentBackgroundJob)) {
            $startedAt = $agentBackgroundJob->startedAt ?? null;
            $setAgo = $startedAt !== null ? static::formatDuration(max(0, $now->getTimestamp() - $startedAt->getTimestamp())) . ' ago' : 'earlier';
            $headLine = 'Wake-up (set ' . $setAgo . '): ' . ($agentBackgroundJob->label ?? '');
        } else {
            $headLine = 'Background job ' . $agentBackgroundJob->buildNameWithoutNumber() . ' ' . static::buildEndPhrase($agentBackgroundJob, $now) . '.';
        }
        if ($agentBackgroundJob->wasStartedBySubAgent()) {
            $headLine .= ' Started by ' . ($startedBySubAgentName !== null && $startedBySubAgentName !== '' ? 'sub-agent ' . $startedBySubAgentName : 'a sub-agent') . '.';
        }
        return $headLine;
    }

    /** The phrase of the end state: `SUCCEEDED (ran …)`, `TIMED OUT after …`, `was LOST (…): …`, `was stopped by the owner after …`. */
    protected static function buildEndPhrase(AgentBackgroundJob $agentBackgroundJob, DateTime $now): string
    {
        // the provider's own measure when it has one: a detached command started its window before the row was written
        // (from the row alone a 45 s command detached after 30 s read "ran 17 s")
        $agentBackgroundJobOutcome = $agentBackgroundJob->outcome ?? null;
        $runSeconds = $agentBackgroundJobOutcome instanceof AgentBackgroundJobOutcome && ($agentBackgroundJobOutcome->runSeconds ?? null) !== null
            ? (int)round($agentBackgroundJobOutcome->runSeconds)
            : $agentBackgroundJob->getRunSeconds($now);
        $ranFor = static::formatDuration($runSeconds);
        return match ($agentBackgroundJob->state ?? null) {
            AgentBackgroundJob::STATE_SUCCEEDED => 'SUCCEEDED (ran ' . $ranFor . ')',
            AgentBackgroundJob::STATE_FAILED => 'FAILED (ran ' . $ranFor . ')',
            // the provider's measure is the command's own limit; the row's deadline adds the window and a margin (from
            // the row a 600 s command read "its limit of 655 s")
            AgentBackgroundJob::STATE_TIMED_OUT => 'TIMED OUT after its limit of '
                . ($agentBackgroundJobOutcome instanceof AgentBackgroundJobOutcome && ($agentBackgroundJobOutcome->runSeconds ?? null) !== null ? $runSeconds : static::getLimitSeconds($agentBackgroundJob))
                . ' s and was stopped',
            AgentBackgroundJob::STATE_LOST => 'was LOST' . (($agentBackgroundJob->liveNote ?? null) !== null && $agentBackgroundJob->liveNote !== '' ? ' (' . $agentBackgroundJob->liveNote . ')' : '')
                . ': its result is not available; what it changed before may persist',
            AgentBackgroundJob::STATE_CANCELLED => ($agentBackgroundJob->reportKind ?? null) === AgentBackgroundJob::REPORT_KIND_OWNER_STOP
                ? 'was stopped by the owner after ' . $ranFor
                : 'was cancelled after ' . $ranFor,
            default => 'ended (' . ($agentBackgroundJob->state ?? 'unknown') . ')',
        };
    }

    /**
     * `Result:`, then `exit 0 · 252 s` (when the outcome names either), then the text cut at
     * {@see AgentBackgroundJobOutcome::TEXT_MAX_LENGTH}; nothing without an outcome.
     *
     * @return string[]
     */
    protected static function buildResultLines(AgentBackgroundJob $agentBackgroundJob): array
    {
        $agentBackgroundJobOutcome = $agentBackgroundJob->outcome ?? null;
        if (!$agentBackgroundJobOutcome instanceof AgentBackgroundJobOutcome) {
            return [];
        }
        $factParts = [];
        if (($agentBackgroundJobOutcome->exitCode ?? null) !== null) {
            $factParts[] = 'exit ' . $agentBackgroundJobOutcome->exitCode;
        }
        if (($agentBackgroundJobOutcome->runSeconds ?? null) !== null) {
            $factParts[] = (int)round($agentBackgroundJobOutcome->runSeconds) . ' s';
        }
        $resultText = static::cutResultText((string)($agentBackgroundJobOutcome->text ?? ''), $agentBackgroundJobOutcome->fullResultLocation ?? null);
        if ($factParts === [] && trim($resultText) === '') {
            return [];
        }
        $resultLines = ['Result:'];
        if ($factParts !== []) {
            $resultLines[] = implode(' · ', $factParts);
        }
        if (trim($resultText) !== '') {
            $resultLines[] = $resultText;
        }
        return $resultLines;
    }

    /**
     * The result text, cut at {@see AgentBackgroundJobOutcome::TEXT_MAX_LENGTH} with `… (cut — the whole result: <location>)`.
     * A cut inside a marked passage closes the passage after the cut, so the text after it is never read as the
     * platform's.
     */
    public static function cutResultText(string $resultText, ?string $fullResultLocation): string
    {
        if (mb_strlen($resultText) <= AgentBackgroundJobOutcome::TEXT_MAX_LENGTH) {
            return $resultText;
        }
        $cutText = mb_substr($resultText, 0, AgentBackgroundJobOutcome::TEXT_MAX_LENGTH);
        $cutMark = $fullResultLocation !== null && $fullResultLocation !== '' ? '… (cut — the whole result: ' . $fullResultLocation . ')' : '… (cut)';
        if (substr_count($cutText, ToolResultUntrustedSegments::OPENING_TAG) > substr_count($cutText, ToolResultUntrustedSegments::CLOSING_TAG)) {
            return $cutText . "…\n" . ToolResultUntrustedSegments::CLOSING_TAG . "\n" . ltrim($cutMark, '…');
        }
        return $cutText . $cutMark;
    }

    /** `95 s`, `4 min 12 s`, `2 h 5 min`. */
    public static function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' s';
        }
        if ($seconds < 3600) {
            $remainingSeconds = $seconds % 60;
            return intdiv($seconds, 60) . ' min' . ($remainingSeconds > 0 ? ' ' . $remainingSeconds . ' s' : '');
        }
        $remainingMinutes = intdiv($seconds % 3600, 60);
        return intdiv($seconds, 3600) . ' h' . ($remainingMinutes > 0 ? ' ' . $remainingMinutes . ' min' : '');
    }

    /** The job's limit: from its start to its deadline. */
    protected static function getLimitSeconds(AgentBackgroundJob $agentBackgroundJob): int
    {
        $startedAt = $agentBackgroundJob->startedAt ?? null;
        $deadlineAt = $agentBackgroundJob->deadlineAt ?? null;
        return $startedAt !== null && $deadlineAt !== null ? max(0, $deadlineAt->getTimestamp() - $startedAt->getTimestamp()) : 0;
    }

    /** A wake-up (`timer`) that rang: its note is the whole message. */
    protected static function isWakeUpThatRang(AgentBackgroundJob $agentBackgroundJob): bool
    {
        return ($agentBackgroundJob->kind ?? null) === AgentTimerBackgroundJobProviderService::KIND
            && ($agentBackgroundJob->state ?? null) === AgentBackgroundJob::STATE_SUCCEEDED;
    }
}
