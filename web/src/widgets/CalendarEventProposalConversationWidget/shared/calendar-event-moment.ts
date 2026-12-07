import { textKey } from "../../../provider/text-key";
import {
  type CalendarTimeFormat,
  formatCalendarDay,
  formatCalendarTimeRange,
  isPlainCalendarDate,
  readCalendarDayKey,
} from "../../_shared/calendar/calendar-times";
import type { CalendarEventChangeKind } from "./calendar-event-proposal-payload";

/** The head line per kind of change. */
export const CALENDAR_EVENT_CHANGE_LABEL: Readonly<Record<CalendarEventChangeKind, string>> = {
  CREATE: textKey("New event"),
  UPDATE: textKey("Change to an event"),
  DELETE: textKey("Cancel an event"),
};

/** The day and the time of an event as one line ("Thu 10 Dec, 10:00 – 11:00"; an all-day one by its dates). */
export const formatCalendarEventMoment = (startsAt: string | null, endsAt: string | null, isAllDay: boolean, format: CalendarTimeFormat): string => {
  if (startsAt === null) return "";
  const timeRange = formatCalendarTimeRange(startsAt, endsAt, isAllDay, format);
  if (isAllDay || isPlainCalendarDate(startsAt)) return timeRange;
  const dayKey = readCalendarDayKey(startsAt, format);
  const endDayKey = readCalendarDayKey(endsAt, format);
  // a range over several days already names both days
  return dayKey !== null && (endDayKey === null || endDayKey === dayKey) ? `${formatCalendarDay(dayKey, format)}, ${timeRange}` : timeRange;
};
