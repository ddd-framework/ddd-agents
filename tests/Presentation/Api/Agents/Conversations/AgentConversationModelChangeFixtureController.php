<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationModelChangeTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationReadsTrait;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentSelectableModelsTrait;

/** A consuming application's chat controller that mounts the picker list and the model change, and lets every caller pick. */
class AgentConversationModelChangeFixtureController
{
    use AgentConversationReadsTrait, AgentSelectableModelsTrait, AgentConversationModelChangeTrait;

    /** @var bool Whether the application's gate refuses the caller */
    public bool $refusesAccess = false;

    protected function authorizeConversationAccess(): void
    {
        if ($this->refusesAccess) {
            throw new ForbiddenException('The application refuses this caller.');
        }
    }

    protected function throwForbiddenUnlessConversationModelChangeAllowed(): void
    {
    }
}
