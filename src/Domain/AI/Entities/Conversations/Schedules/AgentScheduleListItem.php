<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One schedule as an admin list shows it: the schedule, where it lives, its label, its newest run and the actions
 * the schedule allows at the moment of the read (so a screen shows only buttons that will work).
 *
 * @phpstan-consistent-constructor
 */
class AgentScheduleListItem extends ValueObject
{
    /** @var AIConversationSchedule The schedule */
    public AIConversationSchedule $schedule;

    /** @var AgentSchedulePlace Where the schedule lives */
    public AgentSchedulePlace $place;

    /** @var int|null The account the schedule belongs to */
    public ?int $ownerAccountId = null;

    /**
     * @var string|null How the application names the owner of the schedule; set in the list of every account's
     * schedules, null in the list of the signed-in account's own
     */
    public ?string $ownerAccountLabel = null;

    /** @var string The label of the schedule for its owner (its title, else the start of its task) */
    public string $label = '';

    /** @var bool True = a one-time task; false = a recurring schedule */
    public bool $isOneTime = false;

    /** @var string The IANA time zone the schedule fires in */
    public string $timezone = 'UTC';

    /** @var bool Whether the schedule can be paused now */
    public bool $canBePaused = false;

    /** @var bool Whether the schedule can be resumed now */
    public bool $canBeResumed = false;

    /** @var bool Whether the schedule can be run now (a recurring schedule, within its manual-run limit) */
    public bool $canRunNow = false;

    /** @var bool Whether title, task and timing can be changed now */
    public bool $canBeEdited = false;

    /** @var AIConversationScheduleNewestRun|null The newest run; null = the schedule has not run */
    public ?AIConversationScheduleNewestRun $newestRun = null;

    /**
     * The list item of a schedule.
     *
     * @param AIConversationSchedule $schedule
     * @param AgentSchedulePlace $place
     * @param AIConversationScheduleNewestRun|null $newestRun
     * @param DateTime $now the moment the allowed actions are read at
     * @return static
     */
    public static function forSchedule(AIConversationSchedule $schedule, AgentSchedulePlace $place, ?AIConversationScheduleNewestRun $newestRun, DateTime $now): static
    {
        $agentScheduleListItem = new static();
        $agentScheduleListItem->schedule = $schedule;
        $agentScheduleListItem->place = $place;
        $agentScheduleListItem->ownerAccountId = $schedule->accountId ?? null;
        $agentScheduleListItem->label = $schedule->getOwnerFacingLabel();
        $agentScheduleListItem->isOneTime = $schedule->isOneTime();
        $agentScheduleListItem->timezone = $schedule->getCronTimezoneIdentifier();
        $agentScheduleListItem->canBePaused = $schedule->canBePaused();
        $agentScheduleListItem->canBeResumed = $schedule->canBeResumed();
        $agentScheduleListItem->canRunNow = !$schedule->isOneTime()
            && $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_RUN_NOW, $now)->isAllowed;
        $agentScheduleListItem->canBeEdited = $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_EDIT, $now)->isAllowed;
        $agentScheduleListItem->newestRun = $newestRun;
        return $agentScheduleListItem;
    }
}
