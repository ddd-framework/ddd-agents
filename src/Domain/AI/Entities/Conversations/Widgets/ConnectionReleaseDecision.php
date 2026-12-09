<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * What the owner answered on a {@see ConnectionReleaseApprovalConversationWidget}: the release approved as shown, or
 * declined. Read by the widget's own reader; reads nothing.
 */
class ConnectionReleaseDecision extends ConversationWidgetAnswer
{
    /** @var bool The owner approved the release as shown */
    public bool $isApproved = false;

    public int $connectionId = 0;

    public string $capability = '';

    /** @var string The level the place gets (a level, or FOLLOWS_CONNECTION) */
    public string $level = '';

    public int $agentSpaceId = 0;
}
