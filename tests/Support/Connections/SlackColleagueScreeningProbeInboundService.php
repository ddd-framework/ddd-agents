<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;

/** The inbound service's screening of a read-along text under a given site mode */
class SlackColleagueScreeningProbeInboundService extends AgentConnectionInboundService
{
    public string $siteMode = AgentDecisionModelSettings::MODE_OFF;

    public function screen(string $signalText, AIConversation $conversation): string
    {
        return $this->screenReadAlongSignalText($signalText, $conversation);
    }

    protected function findReadAlongScreeningSiteMode(AIConversation $conversation): string
    {
        return $this->siteMode;
    }
}
