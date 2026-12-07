<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationConnectionsTrait;

/** A consuming application's chat controller that mounts the live connections read of the ConnectionStatus widget. */
class AgentConversationConnectionsFixtureController
{
    use AgentConversationConnectionsTrait;
}
