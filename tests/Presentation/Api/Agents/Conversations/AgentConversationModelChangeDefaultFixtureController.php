<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationModelChangeTrait;

/** A chat controller that mounts the model change and keeps the package's access hook. */
class AgentConversationModelChangeDefaultFixtureController
{
    use AgentConversationModelChangeTrait;
}
