<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use Throwable;

/**
 * The limits a schedule is created and edited under: the active cap per
 * agent space, the cron frequency floor, the daily creation cap of agent-made recurring schedules, the `maxRuns` range,
 * the title length, the report-channel normalisation and the IANA zone check. Pure rules — the callers count the rows
 * and keep their own refusal texts where those differ; the texts every caller shares live here.
 *
 * The caps are host settings (`config/app/AI/agentTasks.php`, `schedules.*`, read per key): the constants below are
 * their defaults, the getters ({@see getMaxActiveSchedulesPerAgentSpace()}, {@see getMaxRecurringSchedulesCreatedPerDay()},
 * {@see getDefaultMaxCronFiringsPerDay()}, {@see getDefaultMinSecondsBetweenFirings()},
 * {@see areScheduleToolsAllowedInScheduledRuns()}) read the settings.
 */
class AIConversationScheduleCreationLimits extends ValueObject
{
    /** @var int Active-schedule cap per agent space — a runaway agent must not fill the fire queue. */
    public const int MAX_ACTIVE_SCHEDULES_PER_AGENT_SPACE = 20;

    /**
     * @var int Cron frequency floor: a recurring schedule fires at most this often per
     * day — every firing is a full agent run that costs real budget. The default of every account; an application
     * answers another cap per account ({@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findMaxCronFiringsPerDayForAccount()}).
     */
    public const int MAX_CRON_FIRINGS_PER_DAY = 4;

    /** @var int Daily creation cap for AGENT-created recurring schedules per agent space. */
    public const int MAX_RECURRING_SCHEDULES_CREATED_PER_DAY = 5;

    /** @var int The smallest `maxRuns` cap a recurring schedule takes. */
    public const int MAX_RUNS_LOWEST = 1;

    /** @var int The largest `maxRuns` cap a recurring schedule takes. */
    public const int MAX_RUNS_HIGHEST = 365;

    /** @var int The owner-facing title is cut to the label length the surfaces show. */
    public const int TITLE_MAX_CHARS = AIConversationSchedule::OWNER_FACING_LABEL_MAX_CHARS;

    /** @var int How many occurrences the frequency floor counts at most within one day. */
    public const int CRON_FIRINGS_COUNT_CAP = 50;

    /**
     * @var int How many occurrences the frequency floor counts at most within one day when the account's cap is
     * {@see CRON_FIRINGS_COUNT_CAP} or more: every minute of a day, so the count is exact (a cron fires at most once a minute).
     */
    public const int CRON_FIRINGS_COUNT_CAP_OF_HIGH_CAPS = 1440;

    /** @var int The default least time in seconds between two firings: none (the cap per day is the only floor) */
    public const int MIN_SECONDS_BETWEEN_FIRINGS = 0;

    /** @var int The days whose firings show the shortest gap of a cron ({@see findShortestSecondsBetweenCronFirings()}) */
    public const int MIN_GAP_WINDOW_DAYS = 8;

    /** Active (and pending) schedules per agent space or account: `AI.agentTasks.schedules.maxActivePerAgentSpace` */
    public static function getMaxActiveSchedulesPerAgentSpace(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SCHEDULES_MAX_ACTIVE_PER_AGENT_SPACE, self::MAX_ACTIVE_SCHEDULES_PER_AGENT_SPACE);
    }

    /** Recurring schedules the agent creates per day: `AI.agentTasks.schedules.maxRecurringCreatedPerDay` */
    public static function getMaxRecurringSchedulesCreatedPerDay(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SCHEDULES_MAX_RECURRING_CREATED_PER_DAY, self::MAX_RECURRING_SCHEDULES_CREATED_PER_DAY);
    }

    /**
     * Firings per day of a recurring schedule for every account the application answers nothing else for:
     * `AI.agentTasks.schedules.maxCronFiringsPerDay` (the default of
     * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findMaxCronFiringsPerDayForAccount()})
     */
    public static function getDefaultMaxCronFiringsPerDay(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SCHEDULES_MAX_CRON_FIRINGS_PER_DAY, self::MAX_CRON_FIRINGS_PER_DAY);
    }

    /**
     * The least seconds between two firings for every account the application answers nothing else for:
     * `AI.agentTasks.schedules.minSecondsBetweenFirings` (0 = none)
     */
    public static function getDefaultMinSecondsBetweenFirings(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SCHEDULES_MIN_SECONDS_BETWEEN_FIRINGS, self::MIN_SECONDS_BETWEEN_FIRINGS, 0);
    }

    /**
     * Whether a scheduled run may administer schedules (create, change, pause, resume, delete):
     * `AI.agentTasks.schedules.scheduleToolsInScheduledRuns`, false by default (a run re-created its own schedule
     * instead of executing it)
     */
    public static function areScheduleToolsAllowedInScheduledRuns(): bool
    {
        return AgentLimitSettings::readBool(AgentLimitSettings::SCHEDULES_TOOLS_IN_SCHEDULED_RUNS, false);
    }

    /** The title as stored: an already trimmed title cut to {@see TITLE_MAX_CHARS}. */
    public static function cutTitle(string $trimmedTitle): string
    {
        return mb_substr($trimmedTitle, 0, self::TITLE_MAX_CHARS);
    }

    /**
     * The report channel as stored (trimmed, upper case) — CHAT or EMAIL.
     *
     * @throws BadRequestException for any other channel
     */
    public static function normalizeReportChannel(string $reportChannel): string
    {
        $normalizedReportChannel = strtoupper(trim($reportChannel));
        if (!in_array($normalizedReportChannel, [AIConversationSchedule::REPORT_CHANNEL_CHAT, AIConversationSchedule::REPORT_CHANNEL_EMAIL], true)) {
            throw new BadRequestException("Unknown reportChannel '{$normalizedReportChannel}' — use EMAIL or CHAT.");
        }
        return $normalizedReportChannel;
    }

    /** Whether `$timezoneIdentifier` is an IANA identifier PHP knows. */
    public static function isKnownTimezoneIdentifier(string $timezoneIdentifier): bool
    {
        return in_array($timezoneIdentifier, \DateTimeZone::listIdentifiers(), true);
    }

    /**
     * @throws BadRequestException for an identifier PHP does not know
     */
    public static function assertKnownTimezoneIdentifier(string $timezoneIdentifier): void
    {
        if (!self::isKnownTimezoneIdentifier($timezoneIdentifier)) {
            throw new BadRequestException("Unknown time zone '{$timezoneIdentifier}' — use an IANA identifier such as Europe/Berlin.");
        }
    }

    /**
     * How often the schedule's cron fires within the day after `$now`: from `$now` to the same local time the next day
     * in the schedule's zone (24 wall-clock hours, {@see AIConversationSchedule::computeWallClockWindowEnd()}), so a
     * cron with N fixed times of day counts N on the two days of a summer-time change as on any other day. An
     * unparseable expression counts 0 — the cron validation of the create / edit answers it with its own message.
     * Counted up to {@see CRON_FIRINGS_COUNT_CAP}; for an account whose cap (`$maxCronFiringsPerDay`) reaches that,
     * up to {@see CRON_FIRINGS_COUNT_CAP_OF_HIGH_CAPS} — a count that stops below the cap would let any cron pass.
     * The count is the one of a day the cron fires on ({@see buildEveryDayCronExpression()}): counting the next 24 hours
     * as they come let a weekday cron pass on a weekend (0 firings on Saturday) and a monthly one on every other day.
     */
    public static function countCronFiringsPerDay(AIConversationSchedule $schedule, DateTime $now, int $maxCronFiringsPerDay = self::MAX_CRON_FIRINGS_PER_DAY): int
    {
        $countCap = $maxCronFiringsPerDay < self::CRON_FIRINGS_COUNT_CAP ? self::CRON_FIRINGS_COUNT_CAP : self::CRON_FIRINGS_COUNT_CAP_OF_HIGH_CAPS;
        $everyDaySchedule = clone $schedule;
        $everyDaySchedule->schedule = self::buildEveryDayCronExpression((string)$schedule->schedule);
        try {
            return $everyDaySchedule->countCronFiringsWithinDays($now, 1, countCap: $countCap);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * The cron with its day-of-month, month and day-of-week fields set to `*`: it fires on every day exactly as the
     * original fires on each day it fires at all (minute and hour fields decide the firings within a day). A string that
     * is not a five-field expression (`@daily`, unparseable) is returned as is.
     */
    public static function buildEveryDayCronExpression(string $cronExpression): string
    {
        $fields = preg_split('/\s+/', trim($cronExpression));
        if ($fields === false || count($fields) !== 5) {
            return $cronExpression;
        }
        return $fields[0] . ' ' . $fields[1] . ' * * *';
    }

    /**
     * Whether `$cronFiringsPerDay` is above the cap: `$maxCronFiringsPerDay` (the account's,
     * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findMaxCronFiringsPerDayForAccount()}),
     * {@see MAX_CRON_FIRINGS_PER_DAY} when none is named.
     */
    public static function exceedsCronFiringsPerDay(int $cronFiringsPerDay, int $maxCronFiringsPerDay = self::MAX_CRON_FIRINGS_PER_DAY): bool
    {
        return $cronFiringsPerDay > $maxCronFiringsPerDay;
    }

    /**
     * The shortest time in seconds between two firings of the schedule's cron, read over its firings within the next
     * {@see MIN_GAP_WINDOW_DAYS} days from `$now` (at most {@see CRON_FIRINGS_COUNT_CAP_OF_HIGH_CAPS} of them, enough for
     * any rhythm of a day to show its shortest gap). Null for a one-time task, a cron with fewer than two firings in
     * the window, or an unparseable expression (the create / edit answers that with its own message).
     *
     * @param AIConversationSchedule $schedule
     * @param DateTime $now
     * @return int|null
     */
    public static function findShortestSecondsBetweenCronFirings(AIConversationSchedule $schedule, DateTime $now): ?int
    {
        try {
            $firings = $schedule->computeCronOccurrencesWithinDays($now, self::MIN_GAP_WINDOW_DAYS, self::CRON_FIRINGS_COUNT_CAP_OF_HIGH_CAPS);
        } catch (Throwable) {
            return null;
        }
        $shortestSeconds = null;
        $previousTimestamp = null;
        foreach ($firings as $firing) {
            $timestamp = $firing->getTimestamp();
            if ($previousTimestamp !== null) {
                $gapSeconds = $timestamp - $previousTimestamp;
                $shortestSeconds = $shortestSeconds === null ? $gapSeconds : min($shortestSeconds, $gapSeconds);
            }
            $previousTimestamp = $timestamp;
        }
        return $shortestSeconds;
    }

    /**
     * Whether firings `$shortestSecondsBetweenFirings` apart come closer than `$minSecondsBetweenFirings` (the account's,
     * {@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findMinSecondsBetweenFiringsForAccount()};
     * 0 = no minimum).
     */
    public static function isBelowMinSecondsBetweenFirings(?int $shortestSecondsBetweenFirings, int $minSecondsBetweenFirings = self::MIN_SECONDS_BETWEEN_FIRINGS): bool
    {
        return $minSecondsBetweenFirings > 0 && $shortestSecondsBetweenFirings !== null && $shortestSecondsBetweenFirings < $minSecondsBetweenFirings;
    }

    public static function isActiveScheduleCapReached(int $activeScheduleCount): bool
    {
        return $activeScheduleCount >= self::getMaxActiveSchedulesPerAgentSpace();
    }

    public static function isDailyRecurringCreationCapReached(int $recurringSchedulesCreatedToday): bool
    {
        return $recurringSchedulesCreatedToday >= self::getMaxRecurringSchedulesCreatedPerDay();
    }

    /**
     * Where the daily creation count starts: midnight of `$now`'s day on the application clock (the PHP default zone),
     * not the midnight of the agent space's time zone.
     */
    public static function getStartOfCreationDay(DateTime $now): DateTime
    {
        return DateTime::fromTimestamp((int)strtotime('today', $now->getTimestamp()));
    }

    public static function isMaxRunsWithinRange(int $maxRuns): bool
    {
        return $maxRuns >= self::MAX_RUNS_LOWEST && $maxRuns <= self::MAX_RUNS_HIGHEST;
    }
}
