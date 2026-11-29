<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;

/** The quality service handing out the FROM and WHERE of its read over the newest terminal record of each turn. */
class QualityServiceExposingTheTurnReadSqlDouble extends AgentQualityService
{
    public function __construct()
    {
    }

    public function readNewestTurnEndFromAndWhereSql(AgentConversationPopulationScope $populationScope): string
    {
        return $this->buildNewestTurnEndFromAndWhereSql($populationScope);
    }
}
