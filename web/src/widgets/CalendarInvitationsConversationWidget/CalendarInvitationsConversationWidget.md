---
name: CalendarInvitations
emitter: tool
summary: The owner's open calendar invitations with title, time, place and who invites; the owner answers one with Accept, Maybe or Decline.
description: Written by listCalendarInvitations (never by the model) in an attended run, once per owner message and range. Lists up to 25 invitations the connected account has not answered yet, earliest first; each row shows the title, the day and time in the owner's time zone (a day for an all-day event), the place, who invites, a series once with its open dates, the number of attendees, a link to the event in the calendar, and the three answers Accept, Maybe and Decline. Titles, places and names are written by others and shown as plain text. A click posts the owner's widget click with a stored sentence; the agent then proposes the answer with answerCalendarInvitation, which the owner confirms — the click itself answers nothing. Once sent, the row says the answer; the other rows stay answerable. Without an open invitation it says so. The footer says when the calendar was read. A connection found expired or revoked at the live read dims the stored rows, takes away the answers and offers its owner "Connect again".
---

# CalendarInvitationsConversationWidget

## Description
The owner's open invitations: the list `calendar-invitations-widget-invitations`, each row
`calendar-invitations-widget-invitation-<index>` (the index in the block; `data-answered` once answered) with its title
`…-title`, time `…-time`, place `…-location`, organizer `…-organizer` ("Invited by …"), series `…-series` ("Series · 3
open dates"), attendees `…-attendees`, link `…-open`, and the answer buttons `…-accepted`, `…-tentative`, `…-declined`;
once sent the row's answer `…-answered`. No invitation: `calendar-invitations-widget-empty`; more than listed:
`calendar-invitations-widget-more`; a send that failed: `calendar-invitations-widget-problem`; a connection that must be
connected again `-body` (`data-stale`), `-reconnect-needed`, `-reconnect`; the "as of" line
`calendar-invitations-widget-as-of`. Times are formatted in the owner's time zone (`useAgentsOwnerSettings()`, else
the block's `timeZone`). Titles, places and names are data, never translated, shown as plain text.

## Data structure
```ts
interface CalendarInvitationsPayload {
  connectionId?: number;
  connection?: string;
  connectionAddress?: string;
  provider?: string;
  title?: string;                   // a headline in the owner's words
  fromTime: string;                 // the range, ISO 8601 with offset
  toTime: string;
  timeZone?: string;
  invitations: Array<{
    eventId: string;                // the occurrence of a series
    calendarId: string;
    title: string;                  // written by others, unsafe characters escaped as <U+XXXX>
    startsAt: string;               // ISO 8601 with offset; a date for an all-day event
    endsAt: string;
    isAllDay: boolean;
    location?: string;
    organizer?: string;             // address
    organizerName?: string;
    isRecurring: boolean;
    occurrenceCount?: number;       // open dates of the series in the range (more than 1)
    attendeeCount: number;
    webLink?: string;
  }>;                               // at most 25, earliest first
  hasMore: boolean;
  readAt?: string;
}
```

## The answer (a stored contract)
`User answered the invitation <eventId> with <accepted|tentative|declined> on the CalendarInvitations widget.` —
`<eventId>` is the invitation's `eventId` exactly as the block carries it. Pinned by
`calendar-invitations-widget-contract.json`, read by `CalendarInvitationsConversationWidget::readAnswer()` (a
`CalendarInvitationAnswerPick`). A sentence naming no invitation of the block, or the same words typed, is no answer.

## App duty
None: the widget posts through the chat's `injectSignal`. A host with its own component registers it under the same
name with `replacesPackageWidget: true`.
