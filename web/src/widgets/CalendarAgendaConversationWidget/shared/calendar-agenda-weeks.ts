import type { CalendarAgendaEvent } from "./calendar-agenda-payload";
import { addDaysToDayKey, type CalendarTimeFormat, readCalendarDayKey, readWeekdayOfDayKey } from "../../_shared/calendar/calendar-times";

/** One day column of a week: its key (`Y-m-d`) and the events that start on it, in the block's order (by start). */
export interface CalendarAgendaWeekDay {
  dayKey: string;
  events: CalendarAgendaEvent[];
}

/** One week of the canvas (Monday to Sunday): its Monday and its seven days. */
export interface CalendarAgendaWeek {
  mondayKey: string;
  days: CalendarAgendaWeekDay[];
}

/**
 * The weeks of the canvas in the owner's zone: every week (Monday first) with at least one event, its seven days in
 * order. An event stands on the day it starts (an all-day event over several days too: its line names the days).
 */
export const buildCalendarAgendaWeeks = (events: CalendarAgendaEvent[], format: CalendarTimeFormat): CalendarAgendaWeek[] => {
  const weeksByMonday = new Map<string, CalendarAgendaWeek>();
  for (const event of events) {
    const dayKey = readCalendarDayKey(event.startsAt, format);
    const weekday = dayKey === null ? null : readWeekdayOfDayKey(dayKey);
    if (dayKey === null || weekday === null) continue;
    const mondayKey = addDaysToDayKey(dayKey, -weekday);
    let week = weeksByMonday.get(mondayKey);
    if (week === undefined) {
      week = { mondayKey, days: Array.from({ length: 7 }, (_, dayIndex) => ({ dayKey: addDaysToDayKey(mondayKey, dayIndex), events: [] })) };
      weeksByMonday.set(mondayKey, week);
    }
    week.days[weekday]?.events.push(event);
  }
  return [...weeksByMonday.values()].sort((first, second) => (first.mondayKey < second.mondayKey ? -1 : 1));
};
