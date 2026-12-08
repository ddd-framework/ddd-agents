<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;

/** A chat that records every post and answers it as sent */
class RecordingChatPostsAgentConnectionAdapter extends FakeAgentConnectionAdapter
{
    /** @var string[] the texts posted, in order */
    public array $postedTexts = [];

    public function __construct()
    {
    }

    public function postChatMessage(AgentConnectionChatPost $chatPost): AgentConnectionSendResult
    {
        $this->postedTexts[] = $chatPost->text;
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = 'M' . count($this->postedTexts);
        $sendResult->channelId = $chatPost->channelId;
        $sendResult->threadId = $chatPost->threadId;
        return $sendResult;
    }
}
