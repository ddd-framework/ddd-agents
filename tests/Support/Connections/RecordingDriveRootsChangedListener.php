<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionDriveRootsChangedListener;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/** A listener of changed drive roots that keeps what it was told: the folder lines of the connection at each call */
#[Exclude]
class RecordingDriveRootsChangedListener implements AgentConnectionDriveRootsChangedListener
{
    /** @var string[] per call the folder lines of the connection, joined with a comma */
    public array $folderLinesPerCall = [];

    public function afterDriveRootsChanged(AgentConnection $agentConnection): void
    {
        $this->folderLinesPerCall[] = implode(',', $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER));
    }
}
