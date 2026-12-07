<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * What the owner picked on a {@see MailMessagesConversationWidget}: one thread of the list, to have it read. Read by the
 * widget's own reader; reads nothing.
 */
class MailMessagesPick extends ConversationWidgetAnswer
{
    /** @var string The picked thread (one of the list's `threadId`s) */
    public string $threadId = '';

    /** @var int|null The connection the list was read through: the agent reads the thread through the same one */
    public ?int $connectionId = null;
}
