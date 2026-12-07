<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/**
 * The outward gate of the eval write block tests: the connection is usable and fits the audience, the level is
 * `$fixtureLevel`, a rule covers the step when `$isCoveredByRule`, and the limits pass. The stage guard, the eval block, the owner's consent
 * step (a double), the adapter call (mapped adapters) and the audit (in memory) are the real gate's.
 */
class EvalWriteGateAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public string $fixtureLevel = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;

    public bool $isCoveredByRule = false;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public OwnerClickAgentConnectionOwnerConsentsService $ownerConsentsService;

    public function __construct(public AgentConnectionAdaptersService $agentConnectionAdaptersService)
    {
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
        $this->ownerConsentsService = new OwnerClickAgentConnectionOwnerConsentsService();
    }

    protected function requireUsableConnection(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function requireAudienceFits(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    protected function requireLevel(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        return $this->fixtureLevel;
    }

    protected function requireLimits(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function addFileTargetLine(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function decideScheduleStepOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentMandateStepDecision
    {
        return AgentMandateStepDecision::notApplicable('no scheduled run');
    }

    protected function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isCoveredByRule;
    }

    protected function showMailPreview(AgentConnectionOperation $agentConnectionOperation, string $status): bool
    {
        return false;
    }

    public function findShownContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
    {
        return null;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        return $this->ownerConsentsService;
    }

    protected function getAdaptersService(): AgentConnectionAdaptersService
    {
        return $this->agentConnectionAdaptersService;
    }
}
