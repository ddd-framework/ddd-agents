import type { CalendarAgendaEvent } from "./calendar-agenda-payload";
import { readCalendarMoment } from "../../_shared/calendar/calendar-times";

/** The key of an event across the agenda's calendars (an event id is unique only within its calendar). */
export const calendarAgendaEventKey = (event: Pick<CalendarAgendaEvent, "calendarId" | "eventId">): string => `${event.calendarId}:${event.eventId}`;

/** Whether the event holds the owner's time: timed, not cancelled, not declined. */
const blocksTime = (event: CalendarAgendaEvent): boolean =>
  !event.isAllDay && event.status !== "cancelled" && event.selfResponseStatus !== "declined";

/**
 * The events that start before an earlier event of the agenda has ended (board CWG-04: "overlap", marked on the later
 * one), computed from the times alone — no field of the block. All-day, cancelled and declined events hold no time
 * and neither overlap nor are overlapped. Keys by {@link calendarAgendaEventKey}.
 */
export const findOverlappingCalendarEvents = (events: readonly CalendarAgendaEvent[]): Set<string> => {
  const timedEvents = events
    .filter(blocksTime)
    .map((event) => ({ event, startsAt: readCalendarMoment(event.startsAt), endsAt: readCalendarMoment(event.endsAt) }))
    .filter((timedEvent): timedEvent is { event: CalendarAgendaEvent; startsAt: number; endsAt: number } =>
      timedEvent.startsAt !== null && timedEvent.endsAt !== null && timedEvent.endsAt > timedEvent.startsAt,
    )
    .sort((first, second) => first.startsAt - second.startsAt || first.endsAt - second.endsAt);
  const overlappingKeys = new Set<string>();
  let latestEnd = Number.NEGATIVE_INFINITY;
  for (const timedEvent of timedEvents) {
    if (timedEvent.startsAt < latestEnd) overlappingKeys.add(calendarAgendaEventKey(timedEvent.event));
    latestEnd = Math.max(latestEnd, timedEvent.endsAt);
  }
  return overlappingKeys;
};
