---
name: CalendarAgenda
emitter: tool
canvas: calendarAgenda
summary: The events of a time range across the calendars of one connected account, grouped by day, as read.
description: Written by listAgenda and listCalendarEvents (never by the model) in an attended run, once per owner message and range. Shows the headline in the owner's words with the dates (the tool's `title`, "This week · Mon, 7 Dec – Sun, 13 Dec"; else "Events" with the dates) and the connection, the calendars as chips that hide or show their events (in the browser only), then the events grouped by day in the owner's time zone (today marked; in a range of at most 14 days the days without events say so); each event with the calendar's colour, its time (or "All day"), title, place, calendar, attendee count, the owner's own answer when it is not a yes, a link to join the video call and a link to the event in the calendar. Titles and places are written by others and shown as plain text. More than 12 events open the canvas calendarAgenda (the agenda in week columns beside the chat) through the canvas launcher; on a phone the list stays in the chat folded after 12 events ("Show N more") with "Open in canvas". An event that starts before an earlier one ended is marked as an overlap; calendars of the connection the agenda left out (not released for the space, or busy times only) are named in a note under the list. A range with more than 100 events says only the first 100 are shown. The footer counts the calendars and says when the calendar was read. A connection found expired or revoked at the live read dims the stored list and offers its owner "Connect again".
---

# CalendarAgendaConversationWidget

## Description
A read-only snapshot of a calendar read. The head: `calendar-agenda-widget-capability`, `-title` (the owner's words and
the dates, else "Events <range>"), `-connection`; the calendar chips `-calendar-filter-<index>` (buttons with
`aria-pressed`; a hidden calendar's events leave the list, nothing is read again); the footer `-calendar-count` and
`-as-of`. A connection that must be connected again: `-body` dimmed (`data-stale`), `-reconnect-needed`, `-reconnect`
(see `SnapshotReconnectNotice`). Days are `calendar-agenda-widget-day-<Y-m-d>` in the owner's time zone
(`useAgentsOwnerSettings()`, else the block's `timeZone`); events are `calendar-agenda-widget-event-<eventId>` with the
parts `-time`, `-title`, `-location`, `-calendar` (only when the agenda spans several calendars), `-attendees`,
`-response`, `-cancelled`, `-conference` and `-open`; the time stands in its own column. Today's heading carries
`-today`. In a range of at most 14 days the days without events are drawn as runs (`-day-<first Y-m-d>` with
`-no-events-<first Y-m-d>`, "Fri 11 Dec – Sun 13 Dec · No events"). No events at all: `calendar-agenda-widget-empty`. The "as of" line:
`calendar-agenda-widget-as-of`. Links go through `AgentsLink` (the host's `onNavigate`, else a new tab without opener or referrer), only `https`.

An event that starts before an earlier event of the agenda ended carries the overlap mark ("Overlaps another event",
`…-event-<eventId>-overlap`), computed from the times alone; all-day, cancelled and declined events hold no time and
are never marked. Calendars the agenda of every calendar left out are named under the list ("partly released"): one
sentence for those not released for the conversation's space (`calendar-agenda-widget-omitted-not-released`), one for
those with busy times only (`calendar-agenda-widget-omitted-busy-only`).

More than 12 events: the widget is the canvas launcher (`CanvasWidgetSwitch`; root `calendar-agenda-widget`, open
control `calendar-agenda-widget-open-canvas`, title the owner's words with the dates or "Events <range>", subtitle the count of events and calendars). The
canvas `calendarAgenda` (`CalendarAgendaCanvasBody`, re-read from the anchor message) shows the weeks with an event
as seven day columns: `calendar-agenda-widget-canvas-week-<Monday>`, `…-day-<Y-m-d>`, `…-event-<eventId>` (start or
"All day", the overlap icon `…-event-<eventId>-overlap`, the title, linked by `…-event-<eventId>-open`). On a narrow viewport the list stays in the chat, folded
after 12 events (`calendar-agenda-widget-show-all`).

## Data structure
```ts
interface CalendarAgendaPayload {
  connectionId?: number;
  connection?: string;            // the connection's name (the head's chip)
  connectionAddress?: string;
  provider?: string;              // GOOGLE, …
  title?: string;                 // the headline in the owner's words (the tool's `title`), at most 120 characters
  fromTime: string;               // ISO 8601 with offset
  toTime: string;
  timeZone?: string;              // the zone the tool read in (the web prefers the owner's)
  calendars: Array<{ calendarId: string; name: string; color?: string }>;   // at most 20
  events: Array<{                 // at most 100, by start
    eventId: string;
    calendarId: string;
    title: string;
    startsAt: string;             // ISO 8601 with offset, or Y-m-d for an all-day event
    endsAt?: string;              // the end; for an all-day event the day after the last day
    isAllDay: boolean;
    location?: string;
    attendeeCount: number;
    selfResponseStatus?: string;  // accepted, tentative, declined, needsAction
    conferenceLink?: string;
    webLink?: string;
    status?: string;              // confirmed, tentative, cancelled
  }>;
  hasMore: boolean;               // the range held more events than the block carries
  omittedCalendars?: Array<{      // listAgenda without calendarIds: the calendars of the connection left out
    name: string;
    reason: "NOT_RELEASED" | "NO_EVENT_ACCESS";   // outside the space's release, or busy times only
  }>;
  readAt?: string;
}
```

## App duty
None.
