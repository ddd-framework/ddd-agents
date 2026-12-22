<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Purposes;

use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The schedule offer of a schedule-run purpose (frontmatter `scheduleOffer` of a {@see ScheduleRunPurpose} file): when
 * the agent picks the purpose for a new task without the owner naming it, and what such a task gets by default.
 *
 *     scheduleOffer:
 *       title: Daily stock check
 *       decisionCriteria: "The owner wants the stock levels of the warehouses checked and reordered on a rhythm."
 *       defaultTask: "Check the stock levels of every warehouse and reorder what is below its minimum …"
 *       defaultCron: "0 6 * * 1-5"
 *       singleActiveSchedule: true
 *       defaultPermissions:
 *         - { actionClass: STOCK_REORDER, scope: WAREHOUSES_OF_THE_ACCOUNT }
 *
 * - `decisionCriteria` (required): the situation in which the agent picks the purpose, in the words of a skill's
 *   `decisionCriteria`. The schedule tools list it per conversation for the purposes the account may give a task.
 * - `title`: the owner-facing name of the way the runs work (the tool answer, the form); empty = the purpose name.
 * - `defaultTask`: the task text a new task of the purpose gets; the agent's own text is added as a narrowing.
 * - `defaultCron`: the rhythm of a new recurring task when the request names none. The schedule tools show it to the
 *   model in the purpose's line (the cron and {@see describeDefaultCron()}) with the rule to leave out `cronSchedule`
 *   and never ask the owner for a time they did not give.
 * - `singleActiveSchedule`: a scope (a space, or the account level of an account) holds one active, paused or waiting
 *   task of the purpose at a time; a second one is refused with the existing task named (two would do the same work
 *   twice). A purpose class may leave a task out of the count
 *   ({@see ScheduleRunPurpose::countsTowardsSingleActiveSchedule()}, e.g. a test round on named records).
 * - `defaultPermissions`: the permissions proposed for the task's order, each `actionClass` with its `scope` (and an
 *   optional `scopeRecordId`) — kind ACTION_CLASS of {@see ScheduleOrderPermissionProposal}. Nothing counts before the
 *   owner approved the draft.
 *
 * @phpstan-consistent-constructor
 */
class ScheduleRunOffer extends ValueObject
{
    /** @var string[] The keys of the frontmatter block */
    public const array FRONTMATTER_KEYS = ['title', 'decisionCriteria', 'defaultTask', 'defaultCron', 'singleActiveSchedule', 'defaultPermissions'];

    /** @var string[] The keys of one entry of `defaultPermissions` */
    public const array PERMISSION_KEYS = ['actionClass', 'scope', 'scopeRecordId'];

    /** @var string[] The day names of a cron's day-of-week digits (0 and 7 are Sunday), for {@see describeDefaultCron()} */
    public const array DAY_OF_WEEK_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** @var string|null The owner-facing name of the way the runs work; null = the purpose name */
    public ?string $title = null;

    /** @var string When the agent picks the purpose for a task (required) */
    public string $decisionCriteria = '';

    /** @var string|null The task text of a new task of the purpose; null = the agent's own text */
    public ?string $defaultTask = null;

    /** @var string|null The rhythm of a new recurring task when the request names none */
    public ?string $defaultCron = null;

    /** @var bool Whether a scope holds one active, paused or waiting task of the purpose at a time */
    public bool $singleActiveSchedule = false;

    /** @var ScheduleOrderPermissionProposal[] The permissions proposed for the order of a new task (kind ACTION_CLASS) */
    public array $defaultPermissions = [];

    /**
     * The offer of a parsed frontmatter block; null without the block or without `decisionCriteria` (the lint names it).
     *
     * @param mixed $frontmatterValue the value of `scheduleOffer`
     * @return static|null
     */
    public static function fromFrontmatter(mixed $frontmatterValue): ?static
    {
        if (!is_array($frontmatterValue)) {
            return null;
        }
        $decisionCriteria = trim((string)($frontmatterValue['decisionCriteria'] ?? ''));
        if ($decisionCriteria === '') {
            return null;
        }
        $scheduleRunOffer = new static();
        $scheduleRunOffer->decisionCriteria = $decisionCriteria;
        $scheduleRunOffer->title = static::readOptionalText($frontmatterValue['title'] ?? null);
        $scheduleRunOffer->defaultTask = static::readOptionalText($frontmatterValue['defaultTask'] ?? null);
        $scheduleRunOffer->defaultCron = static::readOptionalText($frontmatterValue['defaultCron'] ?? null);
        $scheduleRunOffer->singleActiveSchedule = ($frontmatterValue['singleActiveSchedule'] ?? false) === true;
        foreach ((array)($frontmatterValue['defaultPermissions'] ?? []) as $permissionEntry) {
            if (!is_array($permissionEntry) || trim((string)($permissionEntry['actionClass'] ?? '')) === '') {
                continue;
            }
            $scheduleOrderPermissionProposal = new ScheduleOrderPermissionProposal();
            $scheduleOrderPermissionProposal->kind = ScheduleOrderPermissionProposal::KIND_ACTION_CLASS;
            $scheduleOrderPermissionProposal->actionClass = trim((string)$permissionEntry['actionClass']);
            $scheduleOrderPermissionProposal->scope = static::readOptionalText($permissionEntry['scope'] ?? null);
            $scopeRecordId = $permissionEntry['scopeRecordId'] ?? null;
            $scheduleOrderPermissionProposal->scopeRecordId = is_numeric($scopeRecordId) && (int)$scopeRecordId > 0 ? (int)$scopeRecordId : null;
            $scheduleRunOffer->defaultPermissions[] = $scheduleOrderPermissionProposal;
        }
        return $scheduleRunOffer;
    }

    /**
     * What is wrong with a frontmatter block (the lint of the purpose files); empty = fine.
     *
     * @param mixed $frontmatterValue the value of `scheduleOffer`
     * @return string[]
     */
    public static function findProblemsOfFrontmatter(mixed $frontmatterValue): array
    {
        if (!is_array($frontmatterValue)) {
            return ['scheduleOffer is no map'];
        }
        $problems = [];
        foreach (array_keys($frontmatterValue) as $key) {
            if (!in_array($key, self::FRONTMATTER_KEYS, true)) {
                $problems[] = "scheduleOffer: unknown key '$key' (known: " . implode(', ', self::FRONTMATTER_KEYS) . ')';
            }
        }
        if (!is_string($frontmatterValue['decisionCriteria'] ?? null) || trim($frontmatterValue['decisionCriteria']) === '') {
            $problems[] = 'scheduleOffer: decisionCriteria is required (a text: when the agent picks the purpose)';
        }
        foreach (['title', 'defaultTask', 'defaultCron'] as $textKey) {
            if (array_key_exists($textKey, $frontmatterValue) && !is_string($frontmatterValue[$textKey]) && $frontmatterValue[$textKey] !== null) {
                $problems[] = "scheduleOffer: $textKey is no text";
            }
        }
        if (array_key_exists('singleActiveSchedule', $frontmatterValue) && !is_bool($frontmatterValue['singleActiveSchedule'])) {
            $problems[] = 'scheduleOffer: singleActiveSchedule is no boolean (true or false, unquoted)';
        }
        $defaultPermissions = $frontmatterValue['defaultPermissions'] ?? [];
        if (!is_array($defaultPermissions) || !array_is_list($defaultPermissions)) {
            $problems[] = 'scheduleOffer: defaultPermissions is no list';
            return $problems;
        }
        foreach ($defaultPermissions as $index => $permissionEntry) {
            if (!is_array($permissionEntry) || trim((string)($permissionEntry['actionClass'] ?? '')) === '') {
                $problems[] = "scheduleOffer: defaultPermissions[$index] names no actionClass";
                continue;
            }
            foreach (array_keys($permissionEntry) as $permissionKey) {
                if (!in_array($permissionKey, self::PERMISSION_KEYS, true)) {
                    $problems[] = "scheduleOffer: defaultPermissions[$index] has the unknown key '$permissionKey' (known: " . implode(', ', self::PERMISSION_KEYS) . ')';
                }
            }
        }
        return $problems;
    }

    /**
     * Copies of the default permissions (a caller may narrow them without changing the offer).
     *
     * @return ScheduleOrderPermissionProposal[]
     */
    public function copyDefaultPermissions(): array
    {
        $copies = [];
        foreach ($this->defaultPermissions as $scheduleOrderPermissionProposal) {
            $copies[] = clone $scheduleOrderPermissionProposal;
        }
        return $copies;
    }

    /**
     * The default rhythm in words for the model ("every day 07:00", "Monday to Friday 06:00", "every Monday 08:30",
     * "on day 1 of every month 08:00"); null without a default rhythm or for a cron of another shape (the model then
     * reads the cron itself). The times are local times of the task's own time zone, like the cron digits.
     *
     * @return string|null
     */
    public function describeDefaultCron(): ?string
    {
        $cronFields = preg_split('/\s+/', trim((string)$this->defaultCron));
        if (!is_array($cronFields) || count($cronFields) !== 5) {
            return null;
        }
        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $cronFields;
        if (!ctype_digit($minute) || !ctype_digit($hour) || (int)$minute > 59 || (int)$hour > 23 || $month !== '*') {
            return null;
        }
        $timeOfDay = sprintf('%02d:%02d', (int)$hour, (int)$minute);
        if ($dayOfMonth === '*' && $dayOfWeek === '*') {
            return 'every day ' . $timeOfDay;
        }
        if ($dayOfMonth === '*' && $dayOfWeek === '1-5') {
            return 'Monday to Friday ' . $timeOfDay;
        }
        if ($dayOfMonth === '*' && preg_match('/^[0-7](,[0-7])*$/', $dayOfWeek) === 1) {
            $dayNames = [];
            foreach (explode(',', $dayOfWeek) as $dayOfWeekDigit) {
                $dayNames[] = static::DAY_OF_WEEK_NAMES[(int)$dayOfWeekDigit];
            }
            return 'every ' . implode(', ', $dayNames) . ' ' . $timeOfDay;
        }
        if ($dayOfWeek === '*' && ctype_digit($dayOfMonth) && (int)$dayOfMonth >= 1 && (int)$dayOfMonth <= 31) {
            return 'on day ' . (int)$dayOfMonth . ' of every month ' . $timeOfDay;
        }
        return null;
    }

    protected static function readOptionalText(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string)$value) : '';
        return $text !== '' ? $text : null;
    }
}
