<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AgentTurnUntrustedReadsService;

/** The untrusted reads of a call with the root conversation's messages given by the test (null = not readable) */
class SlackColleagueRootMessagesUntrustedReadsService extends AgentTurnUntrustedReadsService
{
    public ?AIConversationMessages $rootMessages = null;

    /** @var int[] the root conversations read */
    public array $readRootConversationIds = [];

    protected function findMessagesOfRootConversation(int $rootConversationId): ?AIConversationMessages
    {
        $this->readRootConversationIds[] = $rootConversationId;
        return $this->rootMessages;
    }
}
