---
name: CalendarFreeSlots
emitter: tool
summary: Free times of one length across the owner's and colleagues' calendars as pills with their day, the earliest recommended; the owner picks one.
description: Written by findFreeSlots (never by the model) in an attended run, once per owner message, range and length. Shows the length, the day window, the calendars whose busy times count, a day timeline (the owner's busy times filled, colleagues' hatched, the free slots outlined, an hour axis and a legend), a note naming a calendar whose free/busy could not be read, and up to 12 free slots as pills with their day and time in the owner's time zone, the tool's recommended one (the earliest) outlined. The owner picks one slot (the pill fills, the others fade, "You picked …"); the pick is posted as the owner's widget click with a stored sentence, and the agent then proposes the event for that time (CalendarEventProposal) — the pick itself books nothing and approves nothing. Without a free slot it says so. The footer says when the calendars were read. A connection found expired or revoked at the live read dims the stored slots, takes away the pick and offers its owner "Connect again".
---

# CalendarFreeSlotsConversationWidget

## Description
The owner's answer to "when?": the pills `calendar-free-slots-widget-slots`, each `calendar-free-slots-widget-slot-<index>`
(the index in the block, "Tue, 8 Dec · 13:00 – 14:00", a pill button `…-button`; `data-recommended` on the tool's
suggestion, `data-picked` and `data-faded` once picked), once sent the picked slot (`calendar-free-slots-widget-picked`,
"You picked …"), a connection that must be connected again `-body` (`data-stale`), `-reconnect-needed`, `-reconnect`, no
slot `calendar-free-slots-widget-empty`, the "as of" line `calendar-free-slots-widget-as-of`. The timeline
`calendar-free-slots-widget-timeline`: days `…-day-<Y-m-d>` with busy blocks `…-day-<Y-m-d>-busy-<index>`
(`data-own`), slots `…-slot-<index>` (`data-picked`), the legend `…-legend`; hidden from assistive technology (the
slot buttons are the controls). Calendars not read: `calendar-free-slots-widget-unreadable`. Times are formatted in the
owner's time zone (`useAgentsOwnerSettings()`, else the block's `timeZone`). Calendar names are data, never translated.

## Data structure
```ts
interface CalendarFreeSlotsPayload {
  connectionId?: number;
  connection?: string;
  connectionAddress?: string;
  provider?: string;
  fromTime: string;                 // the range, ISO 8601 with offset
  toTime: string;
  durationMinutes: number;
  timeZone: string;                 // the zone of the day window
  dayStartTime: string;             // HH:MM
  dayEndTime: string;
  calendarsConsidered: string[];    // names, or colleagues' addresses; at most 20
  otherCalendars?: string[];        // of those, the colleagues' (not the account's own)
  unreadableCalendars?: string[];   // free/busy not answered: the slots do not consider them
  busyPeriods: Array<{ startsAt: string; endsAt: string; isOwn?: boolean }>;  // merged per side, at most 60
  slots: Array<{ startsAt: string; endsAt: string; isRecommended?: true }>;   // at most 12, by start; the earliest recommended
  readAt?: string;
}
```

## The pick (a stored contract)
`User picked the free slot <startsAt> on the CalendarFreeSlots widget.` — `<startsAt>` is the slot's `startsAt` exactly
as the block carries it. Pinned by `calendar-free-slots-widget-contract.json`, read by
`CalendarFreeSlotsConversationWidget::readAnswer()` (a `CalendarSlotPick`). A sentence naming no slot of the block, or
the same words typed, is no answer.

## App duty
None: the widget posts through the chat's `injectSignal`.
