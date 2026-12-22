<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\Replacing\HostReplacingInvitations;

use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;

/** An application's own invitations widget under the package's wire name, not extending the package class. */
class CalendarInvitationsConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'CalendarInvitations';

    public const bool REPLACES_PACKAGE_WIDGET = true;

    protected function getWidgetFields(): array
    {
        return [];
    }
}
