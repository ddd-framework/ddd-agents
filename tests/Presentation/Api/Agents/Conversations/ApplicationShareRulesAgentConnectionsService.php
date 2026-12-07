<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Connections\AgentConnectionStatusView;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStatusViews;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * An application's connections service at the same path as the package's, with share rules of its own: its status
 * views answer every named connection as reached by the viewer alone (reads nothing) and record what they were asked.
 */
class ApplicationShareRulesAgentConnectionsService extends AgentConnectionsService
{
    /** @var string[] one line per call: "<connection ids>|<account>|<space>|<conversation>" */
    public array $statusViewCalls = [];

    public function __construct()
    {
    }

    public function buildStatusViews(array $connectionIds, int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnectionStatusViews
    {
        $this->statusViewCalls[] = implode(',', $connectionIds) . '|' . $accountId . '|' . $agentConnectionReach->agentSpaceId . '|' . $agentConnectionReach->aIConversationId;
        $agentConnectionStatusViews = AgentConnectionStatusViews::newInstance();
        foreach ($connectionIds as $connectionId) {
            $agentConnectionStatusView = new AgentConnectionStatusView();
            $agentConnectionStatusView->connectionId = (int)$connectionId;
            $agentConnectionStatusView->visibility = self::VISIBILITY_OWNER_ONLY;
            $agentConnectionStatusView->mayManage = true;
            $agentConnectionStatusViews->add($agentConnectionStatusView);
        }
        return $agentConnectionStatusViews;
    }
}
