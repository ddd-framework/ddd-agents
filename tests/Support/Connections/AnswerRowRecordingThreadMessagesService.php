<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;

/** Records the rows instead of writing them. */
class AnswerRowRecordingThreadMessagesService extends AgentConnectionThreadMessagesService
{
    /** @var AgentConnectionThreadMessage[] */
    public array $persisted = [];

    public function __construct()
    {
    }

    public function persistMessage(AgentConnectionThreadMessage $agentConnectionThreadMessage): AgentConnectionThreadMessage
    {
        $this->persisted[] = $agentConnectionThreadMessage;
        return $agentConnectionThreadMessage;
    }
}
