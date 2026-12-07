import {
  addDaysToDayKey,
  type CalendarTimeFormat,
  readCalendarDayKey,
  readCalendarLastDayKey,
  readCalendarMinutesOfDay,
  readClockMinutes,
  readWeekdayOfDayKey,
} from "../../_shared/calendar/calendar-times";
import type { CalendarFreeSlotsPayload } from "./calendar-free-slots-payload";

/*
 * The day timeline of `CalendarFreeSlots`: per day of the range a bar over the day window (`dayStartTime` –
 * `dayEndTime`) with the busy times (the owner's own apart from colleagues') and the free slots placed by their clock
 * time in the owner's zone. Pure, so the placement is tested without a render.
 */

/** The window of a day the timeline draws when the block names none (`AgentConnectionCalendarFreeSlotQuery`'s default). */
const DEFAULT_WINDOW_START_MINUTES = 8 * 60;
const DEFAULT_WINDOW_END_MINUTES = 18 * 60;

/** The most days one timeline draws. */
export const CALENDAR_TIMELINE_MAX_DAYS = 14;

const MINUTES_OF_A_DAY = 24 * 60;

/** A part of the day window, in percent of it. */
export interface CalendarTimelineSegment {
  startPercent: number;
  widthPercent: number;
}

export interface CalendarTimelineBusySegment extends CalendarTimelineSegment {
  isOwn: boolean;
}

export interface CalendarTimelineSlotSegment extends CalendarTimelineSegment {
  /** The slot's index in the block (the pills' test id). */
  slotIndex: number;
}

export interface CalendarTimelineDay {
  dayKey: string;
  busy: CalendarTimelineBusySegment[];
  slots: CalendarTimelineSlotSegment[];
}

export interface CalendarTimeline {
  windowStartMinutes: number;
  windowEndMinutes: number;
  days: CalendarTimelineDay[];
  /** The full hours the axis names, each with its place in percent of the window. */
  ticks: Array<{ hour: number; percent: number }>;
}

/** The part of `[startsAt, endsAt)` on one day inside the window, or null when none of it lies there. */
const placeOnDay = (
  startsAt: string,
  endsAt: string,
  dayKey: string,
  format: CalendarTimeFormat,
  windowStartMinutes: number,
  windowEndMinutes: number,
): CalendarTimelineSegment | null => {
  const startDay = readCalendarDayKey(startsAt, format);
  const endDay = readCalendarDayKey(endsAt, format);
  if (startDay === null || endDay === null || startDay > dayKey || endDay < dayKey) return null;
  const startMinutes = startDay < dayKey ? 0 : readCalendarMinutesOfDay(startsAt, format);
  const endMinutes = endDay > dayKey ? MINUTES_OF_A_DAY : readCalendarMinutesOfDay(endsAt, format);
  if (startMinutes === null || endMinutes === null) return null;
  const from = Math.max(startMinutes, windowStartMinutes);
  const to = Math.min(endMinutes, windowEndMinutes);
  if (to <= from) return null;
  const windowLength = windowEndMinutes - windowStartMinutes;
  return { startPercent: ((from - windowStartMinutes) / windowLength) * 100, widthPercent: ((to - from) / windowLength) * 100 };
};

/** The days the timeline draws: the range's days (a weekend day only when something lies on it), else the days of the slots and busy times. */
const readTimelineDayKeys = (freeSlots: CalendarFreeSlotsPayload, format: CalendarTimeFormat): string[] => {
  const firstDay = readCalendarDayKey(freeSlots.fromTime, format);
  const lastDay = readCalendarLastDayKey(freeSlots.toTime, format);
  if (firstDay !== null && lastDay !== null && firstDay <= lastDay) {
    const dayKeys: string[] = [];
    for (let dayKey = firstDay; dayKey <= lastDay && dayKeys.length < CALENDAR_TIMELINE_MAX_DAYS * 2; dayKey = addDaysToDayKey(dayKey, 1)) dayKeys.push(dayKey);
    return dayKeys;
  }
  const dayKeys = new Set<string>();
  for (const time of [...freeSlots.slots, ...freeSlots.busyPeriods]) {
    const dayKey = readCalendarDayKey(time.startsAt, format);
    if (dayKey !== null) dayKeys.add(dayKey);
  }
  return [...dayKeys].sort();
};

/** The timeline of a block in the owner's zone. */
export const buildCalendarFreeSlotsTimeline = (freeSlots: CalendarFreeSlotsPayload, format: CalendarTimeFormat): CalendarTimeline => {
  const windowStart = readClockMinutes(freeSlots.dayStartTime);
  const windowEnd = readClockMinutes(freeSlots.dayEndTime);
  const isWindowValid = windowStart !== null && windowEnd !== null && windowEnd > windowStart;
  const windowStartMinutes = isWindowValid ? windowStart : DEFAULT_WINDOW_START_MINUTES;
  const windowEndMinutes = isWindowValid ? windowEnd : DEFAULT_WINDOW_END_MINUTES;
  const days: CalendarTimelineDay[] = [];
  for (const dayKey of readTimelineDayKeys(freeSlots, format)) {
    if (days.length >= CALENDAR_TIMELINE_MAX_DAYS) break;
    const busy: CalendarTimelineBusySegment[] = [];
    for (const busyPeriod of freeSlots.busyPeriods) {
      const segment = placeOnDay(busyPeriod.startsAt, busyPeriod.endsAt, dayKey, format, windowStartMinutes, windowEndMinutes);
      if (segment !== null) busy.push({ ...segment, isOwn: busyPeriod.isOwn });
    }
    const slots: CalendarTimelineSlotSegment[] = [];
    freeSlots.slots.forEach((slot, slotIndex) => {
      const segment = placeOnDay(slot.startsAt, slot.endsAt, dayKey, format, windowStartMinutes, windowEndMinutes);
      if (segment !== null) slots.push({ ...segment, slotIndex });
    });
    const weekday = readWeekdayOfDayKey(dayKey);
    const isWeekend = weekday !== null && weekday >= 5;
    if (isWeekend && busy.length === 0 && slots.length === 0) continue;
    days.push({ dayKey, busy, slots });
  }
  const windowLength = windowEndMinutes - windowStartMinutes;
  const hourStep = windowLength > 12 * 60 ? 4 : 2;
  const ticks: Array<{ hour: number; percent: number }> = [];
  for (let hour = Math.ceil(windowStartMinutes / 60 / hourStep) * hourStep; hour * 60 <= windowEndMinutes; hour += hourStep) {
    ticks.push({ hour, percent: ((hour * 60 - windowStartMinutes) / windowLength) * 100 });
  }
  return { windowStartMinutes, windowEndMinutes, days, ticks };
};
