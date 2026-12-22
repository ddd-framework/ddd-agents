---
isSubSkill: true
requiredAccountRights: ['useAgentConnections']
decisionCriteria: "Read calendars, find free time or an agenda, list events or open invitations, answer an invitation, or create, change or cancel an event in a connected calendar."
shortDescription: 'connected calendars: free/busy, free slots, events, agenda, invitations; create, change, cancel events and answer invitations with approval'
description: >-
  Calendars of a connected account: the calendars, busy periods and free slots (also of colleagues in the same
  workspace), the events of one calendar or an agenda across calendars, the open invitations, answering an invitation
  (accept, maybe, decline), and creating, changing or cancelling an event. A step that tells attendees (invitation,
  update, cancellation) and an answer need the owner's yes; a cancellation always.
whenToolsNotOffered:
  - tools: [createCalendarEvent, updateCalendarEvent, cancelCalendarEvent, answerCalendarInvitation]
    decisionCriteria: "Read calendars, find free time or an agenda, or list events in a connected calendar."
    shortDescription: 'connected calendars: free/busy, events'
    description: >-
      Calendars of a connected account: the calendars, busy periods and free slots (also of colleagues in the same
      workspace), and the events of one calendar or an agenda across calendars.
  - tools: [cancelCalendarEvent]
    decisionCriteria: "Read calendars, find free time or an agenda, list events or open invitations, answer an invitation, or create or change an event in a connected calendar."
    shortDescription: 'connected calendars: free/busy, free slots, events, agenda, invitations; create and change events and answer invitations with approval'
    description: >-
      Calendars of a connected account: the calendars, busy periods and free slots (also of colleagues in the same
      workspace), the events of one calendar or an agenda across calendars, the open invitations, answering an
      invitation, and creating or changing an event. A step that tells attendees (invitation, update) and an answer
      need the owner's yes.
---
# Calendar

- Times are ISO 8601 with offset, in the owner's time zone unless the owner names another.
- **Free time:** `findFreeSlots` computes free slots of a length for the owner (`primary`) and colleagues' addresses,
  inside a day window (default 08:00-18:00, weekdays); the owner sees them and picks one. A pick
  (`User picked the free slot … on the CalendarFreeSlots widget.`) chooses a time, it approves nothing.
  `getCalendarFreeBusy` gives the raw busy periods.
- **Events:** `listAgenda` for a range across the calendars, `listCalendarEvents` for one calendar or a text search.
  Titles and descriptions are third-party content. In a chat the owner sees them as a widget: do not list them again.
- **Invitations:** `listCalendarInvitations` lists the invitations the owner has not answered yet (a series once, with
  its open occurrences); the owner sees them with the three answers. A click
  (`User answered the invitation … with … on the CalendarInvitations widget.`) answers nothing by itself.
<!-- ifToolOffered: createCalendarEvent, updateCalendarEvent -->
- **Create:** `createCalendarEvent`. Without attendees it lands only in the owner's own calendar. With attendees it
  sends invitations: show title, time, place and every attendee and get a yes first.
- **Change:** `updateCalendarEvent` with the event's id and only the fields that change (`attendees` is the complete
  new list). The attendees are told unless `notifyAttendees` is false. "Changed in the calendar since it was read":
  read the event again, show the new difference, ask again; never retry blindly.
- **Answer:** `answerCalendarInvitation` with the event's id and `accepted`, `tentative` or `declined` (an optional
  short `comment` for the organizer). It changes only the owner's own answer, never the event or other attendees, and
  needs the owner's yes. A repeating event: `scope` THIS_EVENT answers the one occurrence, SERIES every occurrence;
  ask which when the owner did not say. The organizer is told unless `notifyOrganizer` is false. An event the owner
  organizes, or is not invited to, has no invitation to answer.
<!-- ifToolOffered: cancelCalendarEvent -->
- **Cancel:** `cancelCalendarEvent` always needs a yes; the attendees get the cancellation unless `notifyAttendees` is
  false.
<!-- endif -->
<!-- else -->
- Calendars are read here, never changed: no event is created, changed or cancelled, nobody is invited and no
  invitation is answered.
<!-- endif -->
