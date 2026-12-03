<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;
use DDD\Domain\Base\Entities\DefaultObject;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;

/**
 * The mandates service whose writes are recorded instead of stored: the status written and whether the entity rights
 * were on during the write; the approvals service is the given one.
 */
class MandatesServiceRecordingWritesDouble extends AgentMandatesService
{
    /** @var array<int, array{id: int, status: string|null, rightsOn: bool}> */
    public array $recordedWrites = [];

    public function __construct(public AgentScheduleApprovalsService $scheduleApprovalsService)
    {
    }

    public function update(DefaultObject $entity, int $depth = DatabaseRepoEntity::UPDATE_DEFAULT_RECURSIVE_DEPTH): DefaultObject
    {
        if ($entity instanceof AgentMandate) {
            $this->recordedWrites[] = ['id' => (int)$entity->id, 'status' => $entity->status, 'rightsOn' => DatabaseRepoEntity::getApplyRightsRestrictions()];
        }
        return $entity;
    }

    protected function getScheduleApprovalsService(): AgentScheduleApprovalsService
    {
        return $this->scheduleApprovalsService;
    }
}
