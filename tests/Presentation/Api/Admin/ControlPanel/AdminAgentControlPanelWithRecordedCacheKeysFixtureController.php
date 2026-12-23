<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Presentation\Api\Admin\ControlPanel\AdminAgentControlPanelTrait;

/**
 * A controller that mounts the control panel trait, lets every account through and records the cache keys the
 * statistics read asks for; every read is a hit, so no table is read.
 */
class AdminAgentControlPanelWithRecordedCacheKeysFixtureController
{
    use AdminAgentControlPanelTrait;

    /** @var string[] the cache keys read, in order */
    public array $readCacheKeys = [];

    protected function throwForbiddenUnlessAgentControlPanelAllowed(): void
    {
    }

    protected function readAgentControlPanelCache(string $cacheKey): mixed
    {
        $this->readCacheKeys[] = $cacheKey;
        return new AgentControlPanelStatistics();
    }
}
