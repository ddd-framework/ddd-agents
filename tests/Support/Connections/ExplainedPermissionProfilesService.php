<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProfilesService;

/** The explainer of a test: answers `$explanation` and records the viewer it was asked for */
class ExplainedPermissionProfilesService extends AgentConnectionPermissionProfilesService
{
    /** @var int[] */
    public array $explainedForAccountIds = [];

    public function __construct(public AgentConnectionPermissionExplanation $explanation)
    {
    }

    public function explain(AgentConnection $agentConnection, string $capability, string $placeKey, int $viewerAccountId, ?string $neededLevel, bool $viewerMayChange): AgentConnectionPermissionExplanation
    {
        $this->explainedForAccountIds[] = $viewerAccountId;
        return $this->explanation;
    }
}
