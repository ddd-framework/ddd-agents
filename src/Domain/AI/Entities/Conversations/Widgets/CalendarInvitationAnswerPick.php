<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

/**
 * What the owner clicked on a {@see CalendarInvitationsConversationWidget}: one of its invitations and one of the
 * three answers. Read by the widget's own reader; reads nothing. The click answers nothing by itself: the agent then
 * calls `answerCalendarInvitation`, whose step the owner confirms.
 */
class CalendarInvitationAnswerPick extends ConversationWidgetAnswer
{
    /** @var string The invitation's event, exactly as the widget carries it */
    public string $eventId = '';

    public string $calendarId = 'primary';

    /** @var string accepted, tentative or declined */
    public string $responseStatus = '';

    /** @var bool The event is one occurrence of a series (the agent asks whether the answer covers the series) */
    public bool $isRecurring = false;
}
