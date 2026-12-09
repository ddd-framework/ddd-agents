<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One chat message (Slack). Text written by others: untrusted content.
 */
class AgentConnectionChatMessage extends ValueObject
{
    public string $channelId = '';
    public ?string $threadId = null;
    public string $messageId = '';
    public ?string $authorExternalUserId = null;
    public ?string $authorName = null;
    public string $text = '';
    public ?DateTime $postedAt = null;
    public bool $isFromAgent = false;
    /**
     * @var bool No person wrote it: a bot or integration post, or a post of a bot user (on Slack
     * `SlackAgentConnectionAdapter::isPureBotMessageOfEvent()`). A person's post through an app with their user token
     * is `isFromAgent` but no pure bot post: it is that person's message.
     */
    public bool $isFromPureBot = false;
    /** @var int The replies of a top-level message read from a channel's history (0: none, or read inside a thread); its thread is `threadId` */
    public int $replyCount = 0;
}
