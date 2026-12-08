<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;

/** No message waits; records the rows whose waiting messages were asked for (a turn that got past its checks) */
class SlackColleagueWaitingMessagesService extends AgentConnectionThreadMessagesService
{
    /** @var int[] */
    public array $askedThreadIds = [];

    public function findWaitingTurnMessages(AgentConnectionThread $agentConnectionThread, int $authorAccountId): AgentConnectionThreadMessages
    {
        $this->askedThreadIds[] = (int)$agentConnectionThread->id;
        return AgentConnectionThreadMessages::newInstance();
    }
}
