<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLastActivities;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionTargetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadsService;
use DDD\Infrastructure\Cache\Cache;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\InMemoryCacheGroupDouble;

/**
 * The workspace service on a scripted Slack adapter, an in-memory cache and fixed last activities (no database, no
 * network).
 */
class TestAgentConnectionSlackWorkspaceService extends AgentConnectionSlackWorkspaceService
{
    public ScriptedSlackAgentConnectionAdapter $slackAdapter;

    public InMemoryCacheGroupDouble $workspaceCache;

    /** The last message received per channel id */
    public AgentConnectionLastActivities $lastInboundByChannel;

    /** The last outward step per target */
    public AgentConnectionLastActivities $lastDoneByTarget;

    /** The last message per opening account id */
    public AgentConnectionLastActivities $lastInboundByAccount;

    public function __construct()
    {
        $this->slackAdapter = new ScriptedSlackAgentConnectionAdapter();
        $this->workspaceCache = new InMemoryCacheGroupDouble();
        $this->lastInboundByChannel = new AgentConnectionLastActivities();
        $this->lastDoneByTarget = new AgentConnectionLastActivities();
        $this->lastInboundByAccount = new AgentConnectionLastActivities();
    }

    protected function findSlackAdapter(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
    {
        return $this->slackAdapter;
    }

    protected function getWorkspaceCache(): Cache
    {
        return $this->workspaceCache;
    }

    protected function getAgentConnectionThreadsService(): AgentConnectionThreadsService
    {
        return new class ($this) extends AgentConnectionThreadsService {
            public function __construct(protected TestAgentConnectionSlackWorkspaceService $workspaceService)
            {
            }

            public function findLastInboundByChannelOfConnection(AgentConnection $agentConnection): AgentConnectionLastActivities
            {
                return $this->workspaceService->lastInboundByChannel;
            }

            public function findLastInboundByOpeningAccountOfConnection(AgentConnection $agentConnection): AgentConnectionLastActivities
            {
                return $this->workspaceService->lastInboundByAccount;
            }
        };
    }

    protected function getAgentConnectionActionTargetsService(): AgentConnectionActionTargetsService
    {
        return new class ($this) extends AgentConnectionActionTargetsService {
            public function __construct(protected TestAgentConnectionSlackWorkspaceService $workspaceService)
            {
            }

            public function findLastDoneByTargetOfConnection(AgentConnection $agentConnection, array $targets): AgentConnectionLastActivities
            {
                return $this->workspaceService->lastDoneByTarget;
            }
        };
    }
}
