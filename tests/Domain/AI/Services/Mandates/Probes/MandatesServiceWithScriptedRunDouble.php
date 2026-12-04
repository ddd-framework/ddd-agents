<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;

/**
 * The mandates service of a scheduled run held in memory: the schedule, the run's root conversation, the owner rows
 * the run holds up to the turn, the approvals service, the fixture rows of an eval run and whether work whose end wakes
 * the run still runs.
 */
class MandatesServiceWithScriptedRunDouble extends AgentMandatesService
{
    public ?AIConversationSchedule $fixtureSchedule = null;

    public ?AIConversation $fixtureRootConversation = null;

    /** @var int The owner rows up to the turn (1 = only the seed) */
    public int $fixtureOwnerRowsUpToTheTurn = 1;

    public ?AgentMandates $fixtureEvalOrderRows = null;

    /** @var bool Work whose end wakes the run still runs (a background job, a sub-agent) */
    public bool $fixtureRunHasWorkThatWakesIt = false;

    public function __construct(public AgentScheduleApprovalsService $scheduleApprovalsService)
    {
    }

    protected function findScheduleOfStep(int $scheduleId): ?AIConversationSchedule
    {
        return $this->fixtureSchedule;
    }

    protected function findRootConversationOfStep(AgentToolCallProvenance $callProvenance): ?AIConversation
    {
        return $this->fixtureRootConversation;
    }

    protected function countOwnerRowsUpToIndex(int $conversationId, int $boundIndex): int
    {
        return $this->fixtureOwnerRowsUpToTheTurn;
    }

    protected function getScheduleApprovalsService(): AgentScheduleApprovalsService
    {
        return $this->scheduleApprovalsService;
    }

    protected function findEvalFixtureOrderRowsForStep(AgentToolCallProvenance $callProvenance, AgentMandateStep $agentMandateStep): ?AgentMandates
    {
        return $this->fixtureEvalOrderRows;
    }

    protected function hasUnfinishedWorkThatWakesTheRun(AIConversation $rootConversation): bool
    {
        return $this->fixtureRunHasWorkThatWakesIt;
    }
}
