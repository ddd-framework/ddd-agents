<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunPurpose;
use DDD\Domain\AI\Entities\Mandates\Constraints\AgentMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * One way the runs of a scheduled task may work, as the owner's form offers it: a run purpose the signed-in account may
 * give a schedule ({@see \DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService::findPurposesAllowedForScheduleRuns()})
 * and the permissions it proposes for the task's order ({@see ScheduleRunPurpose::proposeOrderConstraints()}); for a
 * purpose with a schedule offer ({@see \DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunOffer}) also its
 * title, when to pick it, its task text and its rhythm. The form fills these in when the owner picks the purpose, and
 * the owner may change every one of them; nothing counts before the owner approved the draft.
 *
 * @phpstan-consistent-constructor
 */
class AgentScheduleRunPurposeOption extends ValueObject
{
    /** @var string The name of the run purpose (e.g. `Schedule.Run`), what `purposeName` of create and update takes */
    public string $name = AIConversationPurpose::SCHEDULE_RUN;

    /** @var bool Whether it is the default run of a task (`Schedule.Run`): a schedule without a purpose of its own */
    public bool $isDefault = true;

    /**
     * @var ScheduleOrderPermissionProposal[] The permissions the purpose proposes for the order of a task that runs
     * with it, in the form create and update take them; empty = none (the runs only report)
     */
    public array $proposedPermissions = [];

    /** @var string|null The owner-facing name of the way the runs work (the offer's title); null = none, show the name */
    public ?string $title = null;

    /** @var string|null When the purpose fits a task (the offer's decisionCriteria); null = no offer */
    public ?string $decisionCriteria = null;

    /** @var string|null The task text a new task of the purpose starts with; null = none */
    public ?string $defaultTask = null;

    /** @var string|null The rhythm (cron) a new recurring task of the purpose starts with; null = none */
    public ?string $defaultCron = null;

    /**
     * @var int|null For a purpose of one task at a time ({@see \DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunOffer::$singleActiveSchedule}):
     * the task that already does its work, which the form names instead of letting the owner set up a second one;
     * null = none
     */
    public ?int $existingScheduleId = null;

    /** @var string|null The label of {@see $existingScheduleId} */
    public ?string $existingScheduleLabel = null;

    /**
     * The option of `$aIConversationPurpose` for `$schedule` (a stored one, or an unsaved one for a new task).
     *
     * @param AIConversationPurpose $aIConversationPurpose
     * @param AIConversationSchedule $schedule
     * @return static
     */
    public static function forPurpose(AIConversationPurpose $aIConversationPurpose, AIConversationSchedule $schedule): static
    {
        $agentScheduleRunPurposeOption = new static();
        $agentScheduleRunPurposeOption->name = (string)$aIConversationPurpose->name;
        $agentScheduleRunPurposeOption->isDefault = $aIConversationPurpose->name === AIConversationPurpose::SCHEDULE_RUN;
        if (!$aIConversationPurpose instanceof ScheduleRunPurpose) {
            return $agentScheduleRunPurposeOption;
        }
        if ($aIConversationPurpose->scheduleOffer !== null) {
            $agentScheduleRunPurposeOption->title = $aIConversationPurpose->getScheduleOfferTitle();
            $agentScheduleRunPurposeOption->decisionCriteria = $aIConversationPurpose->scheduleOffer->decisionCriteria;
            $agentScheduleRunPurposeOption->defaultTask = $aIConversationPurpose->buildScheduleOfferDefaultTask();
            $agentScheduleRunPurposeOption->defaultCron = $aIConversationPurpose->scheduleOffer->defaultCron;
        }
        foreach ($aIConversationPurpose->proposeOrderConstraints($schedule) as $agentMandateConstraints) {
            if (!$agentMandateConstraints instanceof AgentMandateConstraints || $agentMandateConstraints::ACTION_CLASS === null) {
                continue;
            }
            $scheduleOrderPermissionProposal = ScheduleOrderPermissionProposal::fromConstraints($agentMandateConstraints);
            if ($scheduleOrderPermissionProposal !== null) {
                $agentScheduleRunPurposeOption->proposedPermissions[] = $scheduleOrderPermissionProposal;
            }
        }
        return $agentScheduleRunPurposeOption;
    }
}
