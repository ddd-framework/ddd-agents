<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;

/**
 * The outward gate with every check before the decision passed: the level is `$fixtureLevel` (SEND_BY_RULE by
 * default), the rule covers the step, the schedule gate answers `$fixtureScheduleStepDecision`. The provider call and
 * the approval request are recorded, not made.
 */
class ScheduleGateAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public string $fixtureLevel = AgentConnectionPermission::LEVEL_SEND_BY_RULE;

    public ?AgentMandateStepDecision $fixtureScheduleStepDecision = null;

    /** @var string[] `provider` or `approvalRequest`, in order */
    public array $recordedOutcomes = [];

    public function __construct()
    {
    }

    protected function requireUsableConnection(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    protected function requireLevel(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        return $this->fixtureLevel;
    }

    protected function requireStageGuard(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    protected function requireLimits(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function addFileTargetLine(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function decideScheduleStepOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentMandateStepDecision
    {
        return $this->fixtureScheduleStepDecision ?? AgentMandateStepDecision::notApplicable('no scheduled run');
    }

    /** No drive is read: a file step names the folder of its arguments only. */
    protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        return null;
    }

    protected function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return true;
    }

    protected function showMailPreview(AgentConnectionOperation $agentConnectionOperation, string $status): bool
    {
        return false;
    }

    protected function callProvider(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target, ?int $approvalRequestId = null): mixed
    {
        $this->recordedOutcomes[] = 'provider';
        return new AgentConnectionSendResult();
    }

    protected function openApprovalRequestAndWait(AgentConnectionOperation $agentConnectionOperation, string $target): never
    {
        $this->recordedOutcomes[] = 'approvalRequest';
        throw new AgentConnectionApprovalPendingException('Waiting for an approval.');
    }
}
