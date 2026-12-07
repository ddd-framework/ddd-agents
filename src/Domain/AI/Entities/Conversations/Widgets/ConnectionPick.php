<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * What the owner picked on a {@see ConnectionPickerConversationWidget}: the connection, and whether it is remembered as
 * the default of its capabilities. Read by the widget's own reader; reads nothing.
 */
class ConnectionPick extends ConversationWidgetAnswer
{
    /** @var int The picked connection */
    public int $connectionId = 0;

    /** @var bool The owner ticked "always use this one": the connection becomes the default of its capabilities */
    public bool $rememberAsDefault = false;

    /** @var string|null The capability the default is remembered for (as the sentence names it); null without remember */
    public ?string $capability = null;
}
