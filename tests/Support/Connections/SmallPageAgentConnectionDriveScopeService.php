<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionDriveScopeService;

/** The roots walk with small provider pages and a low page limit per call, so a test crosses both with few items */
class SmallPageAgentConnectionDriveScopeService extends AgentConnectionDriveScopeService
{
    public const int SEARCH_PAGE_SIZE = 4;

    public const int MAXIMUM_SEARCH_PAGES = 2;
}
