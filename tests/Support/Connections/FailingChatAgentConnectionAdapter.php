<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use Throwable;

/** A chat whose every post throws the failure a test set */
class FailingChatAgentConnectionAdapter extends FakeAgentConnectionAdapter
{
    public function __construct(public Throwable $postFailure)
    {
    }

    public function postChatMessage(AgentConnectionChatPost $chatPost): AgentConnectionSendResult
    {
        throw $this->postFailure;
    }
}
