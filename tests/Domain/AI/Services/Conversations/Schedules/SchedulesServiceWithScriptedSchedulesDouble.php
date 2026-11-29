<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Infrastructure\Exceptions\BadRequestException;

/** The schedules service answering from the schedules the test stores, and recording what was asked of it. */
class SchedulesServiceWithScriptedSchedulesDouble extends AIConversationSchedulesService
{
    /** @var AIConversationSchedule[] by id */
    public array $storedSchedulesById = [];

    /** @var array<string, mixed>|null the arguments of the list read */
    public ?array $listReadArguments = null;

    /** @var bool whether the run-now rule refuses */
    public bool $doesRunNowRuleRefuse = false;

    /** @var int[] the ids of the schedules fired */
    public array $firedScheduleIds = [];

    public ?AIConversation $runConversationOfAFiring = null;

    public function __construct()
    {
    }

    public function find(string|int|null $entityId, bool $useEntityRegistrCache = true): ?Entity
    {
        return $this->storedSchedulesById[$entityId ?? 0] ?? null;
    }

    public function findSchedulesForAdmin(
        ?string $status = null,
        ?string $initiatorType = null,
        ?int $accountId = null,
        ?int $agentSpaceId = null,
        int $limit = 50,
        int $offset = 0
    ): AIConversationSchedules {
        $this->listReadArguments = ['accountId' => $accountId, 'limit' => $limit, 'status' => $status, 'agentSpaceId' => $agentSpaceId];
        $schedules = AIConversationSchedules::newInstance();
        foreach ($this->storedSchedulesById as $schedule) {
            $schedules->add($schedule);
        }
        return $schedules;
    }

    public function assertScheduleMayRunNow(AIConversationSchedule $schedule): void
    {
        if ($this->doesRunNowRuleRefuse) {
            throw new BadRequestException('The task ran less than an hour ago.');
        }
    }

    public function fireScheduleNow(AIConversationSchedule $schedule): ?AIConversation
    {
        $this->firedScheduleIds[] = $schedule->id;
        return $this->runConversationOfAFiring;
    }
}
