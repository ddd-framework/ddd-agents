---
name: CalendarEventProposal
emitter: tool
summary: An event to create, change or cancel in a connected calendar, shown as the step writes it, with Run and Discard.
description: Written by the connection gate (never by the model) for createCalendarEvent, updateCalendarEvent and cancelCalendarEvent when the step needs the owner's yes. Shows the kind of change, the connection, the title, the day and time, the place, the calendar, the description, what the time overlaps in the calendar (by title in the account's own calendar, else "Busy"), the attendees (never the connected account itself; new invitees of a change and people outside the account's domain marked) and whether they are told; a change also shows the old title, time or place; a cancel shows the event struck through and its run button as the destructive step. Bound to the stored step it runs exactly that step ("Create the event", "Save the change", "Cancel the event") or discards it; bound to an approval request (an unattended run) it only says that it waits for a person's approval.
---

# CalendarEventProposalConversationWidget

## Description
A `StepProposalShell` (state chip, "changed meanwhile", outcome, Run / Discard through the step-confirmation port) around
the event. The head (the shell's `header` slot, beside the state chip): the date tile (`-day-tile`, month and day), the
product mark (`-capability`), the kind and the account chip, the title (struck for a cancel) and the moment. Test ids
below `calendar-event-proposal-widget`: `-day-tile`, `-capability`, `-kind`, `-connection`, `-title`, `-time`, `-location`,
`-calendar`, `-description`, `-before` (`-before-title`, `-before-time`, `-before-location`), `-attendees`,
`-conflicts` (`-conflict-<index>`), `-attendee-<address>` (`…-new`, `…-external`), `-notify`; the shell's parts: `-status`, `-run`, `-discard`, `-awaiting-approval`,
`-as-of`. Times are formatted in the owner's time zone (`useAgentsOwnerSettings()`, else the block's `timeZone`). Event
texts are data and shown as plain text.

## Data structure
```ts
interface CalendarEventProposalPayload {
  stepConfirmationId?: number;      // bound to a stored step (attended) …
  contentHash?: string;
  approvalRequestId?: number;       // … or to an approval request (unattended)
  changeKind: "CREATE" | "UPDATE" | "DELETE";
  readAt?: string;                  // when the event was read (UPDATE, DELETE)
  connection?: string;
  provider?: string;
  calendarId: string;
  calendarName?: string;
  eventId?: string;                 // UPDATE, DELETE
  title: string;
  startsAt: string;                 // ISO 8601 with offset, or Y-m-d for an all-day event
  endsAt: string;                   // for an all-day event the day after the last day
  isAllDay: boolean;
  timeZone?: string;
  location?: string;
  description?: string;             // at most 1000 characters
  attendees: Array<{ address: string; name?: string; isNew: boolean; isExternal?: boolean }>;  // at most 50
  notifyAttendees: boolean;
  conflicts?: Array<{ title?: string; startsAt: string; endsAt: string }>;  // at most 5; no title = busy
  before?: { title?: string; startsAt?: string; endsAt?: string; isAllDay: boolean; location?: string };  // UPDATE, DELETE
  changedFields?: string[];         // UPDATE: title, startsAt, endsAt, isAllDay, location, description, attendees
}
```

## App duty
The step-confirmation port of the conversation client (`AgentsConversationClient`), as for every proposal widget.
