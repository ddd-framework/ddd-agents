<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionDrivePlaceLevel;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;

/**
 * The outward gate of {@see ScheduleGateAgentConnectionOperationsService} with the place of a connected drive as a
 * fixture (`$fixturePlaceLevel`, null = no place level), the run attended or not (`$isUnattended`), the untrusted
 * reads of the turn (`$fixtureUntrustedSignalLabels`), the rule's cover (`$isCoveredByRuleFixture`) and the owner's
 * consent as a recorded question that waits (`$ownerConsentsService`). A refusal is recorded, never audited.
 */
class DrivePlaceLevelGateAgentConnectionOperationsService extends ScheduleGateAgentConnectionOperationsService
{
    public ?AgentConnectionDrivePlaceLevel $fixturePlaceLevel = null;

    public bool $isUnattended = true;

    /** @var string[] */
    public array $fixtureUntrustedSignalLabels = [];

    public bool $isCoveredByRuleFixture = true;

    public ?OwnerConsentsService $ownerConsentsService = null;

    /** @var string[] the audited outcomes, in order */
    public array $auditedOutcomes = [];

    protected function findPlaceFilesLevelOfOperation(AgentConnectionOperation $agentConnectionOperation): ?AgentConnectionDrivePlaceLevel
    {
        return $this->fixturePlaceLevel;
    }

    public function isRunUnattended(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isUnattended;
    }

    protected function findUntrustedSignalLabelsOfOperation(AgentConnectionOperation $agentConnectionOperation): array
    {
        return $this->fixtureUntrustedSignalLabels;
    }

    protected function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isCoveredByRuleFixture;
    }

    public function findShownContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
    {
        return null;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        return $this->ownerConsentsService ?? new RecordingOwnerConsentsService();
    }

    protected function audit(AgentConnectionOperation $agentConnectionOperation, string $outcome, string $target, ?string $outcomeText, ?int $approvalRequestId = null): void
    {
        $this->auditedOutcomes[] = $outcome;
    }
}
