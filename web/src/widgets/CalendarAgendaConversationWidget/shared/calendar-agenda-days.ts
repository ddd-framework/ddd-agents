import { addDaysToDayKey, type CalendarTimeFormat, readCalendarDayKey, readCalendarLastDayKey } from "../../_shared/calendar/calendar-times";
import type { CalendarAgendaEvent } from "./calendar-agenda-payload";

/** The longest range whose days without events are drawn ("Fri, 11 – Sun, 13 Dec · No events"); a longer one lists only its event days. */
export const CALENDAR_AGENDA_EMPTY_DAYS_MAX_RANGE_DAYS = 14;

/** One group of the agenda: a day with its events, or a run of days without any (`lastDayKey` past `dayKey` for several). */
export interface CalendarAgendaDay {
  dayKey: string;
  /** The last day of a run without events; equal to `dayKey` for a single day. */
  lastDayKey: string;
  /** The day's events in the block's order (by start); empty for a run without events. */
  events: CalendarAgendaEvent[];
}

/**
 * The days of the agenda in the owner's time zone: each day with events, and, for a range of at most
 * {@link CALENDAR_AGENDA_EMPTY_DAYS_MAX_RANGE_DAYS} days, the days between without events merged into runs (`todayKey`
 * stands alone, so "today" names one day). With `untilDayKey` (a folded list) no day after it is drawn.
 */
export const groupCalendarAgendaDays = (
  events: CalendarAgendaEvent[],
  fromTime: string | null,
  toTime: string | null,
  format: CalendarTimeFormat,
  untilDayKey: string | null = null,
  todayKey: string | null = null,
): CalendarAgendaDay[] => {
  const eventDays: CalendarAgendaDay[] = [];
  for (const event of events) {
    const dayKey = readCalendarDayKey(event.startsAt, format) ?? event.startsAt;
    const lastDay = eventDays[eventDays.length - 1];
    if (lastDay !== undefined && lastDay.dayKey === dayKey) lastDay.events.push(event);
    else eventDays.push({ dayKey, lastDayKey: dayKey, events: [event] });
  }
  const firstDayKey = readCalendarDayKey(fromTime, format);
  const lastRangeDayKey = readCalendarLastDayKey(toTime, format);
  if (firstDayKey === null || lastRangeDayKey === null || lastRangeDayKey < firstDayKey) return eventDays;
  const rangeDayKeys: string[] = [];
  for (let dayKey = firstDayKey; dayKey <= lastRangeDayKey && rangeDayKeys.length <= CALENDAR_AGENDA_EMPTY_DAYS_MAX_RANGE_DAYS; dayKey = addDaysToDayKey(dayKey, 1)) {
    rangeDayKeys.push(dayKey);
  }
  if (rangeDayKeys.length > CALENDAR_AGENDA_EMPTY_DAYS_MAX_RANGE_DAYS) return eventDays;
  const eventDaysByKey = new Map(eventDays.map((day) => [day.dayKey, day]));
  const days: CalendarAgendaDay[] = [];
  for (const dayKey of rangeDayKeys) {
    if (untilDayKey !== null && dayKey > untilDayKey) break;
    const eventDay = eventDaysByKey.get(dayKey);
    const lastDay = days[days.length - 1];
    if (eventDay !== undefined) days.push(eventDay);
    else if (lastDay !== undefined && lastDay.events.length === 0 && dayKey !== todayKey && lastDay.dayKey !== todayKey) lastDay.lastDayKey = dayKey;
    else days.push({ dayKey, lastDayKey: dayKey, events: [] });
  }
  // an event outside the range (an all-day event begun before it) keeps its own day
  for (const eventDay of eventDays) {
    if (!rangeDayKeys.includes(eventDay.dayKey)) days.push(eventDay);
  }
  return days.sort((first, second) => (first.dayKey < second.dayKey ? -1 : first.dayKey > second.dayKey ? 1 : 0));
};
