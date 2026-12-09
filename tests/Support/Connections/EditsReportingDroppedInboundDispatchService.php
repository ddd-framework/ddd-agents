<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;

/** A host that wants the edits of a person reported too: its own decision through the dispatch's hook */
class EditsReportingDroppedInboundDispatchService extends RecordingDroppedInboundDispatchService
{
    protected function isDroppedInboundReportedAsWarning(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): bool
    {
        if ($agentConnectionDroppedInbound->getEventSubtype() === 'message_changed' && !$agentConnectionDroppedInbound->isAuthoredByBotOrAgent) {
            return true;
        }
        return parent::isDroppedInboundReportedAsWarning($agentConnectionDroppedInbound);
    }
}
