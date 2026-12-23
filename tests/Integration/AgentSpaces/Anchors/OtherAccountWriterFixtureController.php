<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\AuthService;

/**
 * A consuming application's chat controller whose write rule lets the accounts of `$writerAccountIds` write into a
 * conversation they read (a parent account, a reseller): the hook {@see findWritableConversation()} an application
 * overrides.
 */
class OtherAccountWriterFixtureController extends SharedConversationWritesFixtureController
{
    /** @var int[] The accounts that may write into every conversation they read */
    public array $writerAccountIds = [];

    protected function findWritableConversation(AIConversationsService $aIConversationsService, int $aiConversationId): AIConversation
    {
        if (in_array((int)AuthService::instance()->getAccount()?->id, $this->writerAccountIds, true)) {
            return $this->findVisibleConversation($aIConversationsService, $aiConversationId);
        }
        return parent::findWritableConversation($aIConversationsService, $aiConversationId);
    }

    /**
     * The statement of a client that sends into the conversation (a message: the signed-in account starts the next
     * turn); a null client id for a send without one (the API, a mobile app)
     */
    public function callStampUIClientOfSend(AIConversation $conversation, ?string $clientId): void
    {
        $this->stampUIClientOfConversation($conversation, $clientId, null, true);
    }
}
