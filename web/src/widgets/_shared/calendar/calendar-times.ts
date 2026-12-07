import { readServerMoment } from "../step-proposal/step-confirmation-state";

/*
 * The times of the calendar widgets (CalendarAgenda, CalendarFreeSlots, CalendarEventProposal). The server sends
 * ISO 8601 with offset for a timed event and a plain date (`Y-m-d`, the end exclusive) for an all-day one; the web
 * formats them in the owner's locale and time zone (`useAgentsOwnerSettings()`), else the zone the block names.
 */

/** The locale and time zone a calendar widget formats in. */
export interface CalendarTimeFormat {
  locale: string | undefined;
  timeZone: string | undefined;
}

const PLAIN_DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;

/** The moment of a server time (ISO with offset), or of a plain date at its midnight UTC; null when unreadable. */
export const readCalendarMoment = (time: string | null | undefined): number | null => {
  if (typeof time !== "string") return null;
  const plainDate = PLAIN_DATE_PATTERN.exec(time.trim());
  if (plainDate !== null) return Date.UTC(Number(plainDate[1]), Number(plainDate[2]) - 1, Number(plainDate[3]));
  return readServerMoment(time);
};

/** Whether a server time is a plain date (an all-day event's day). */
export const isPlainCalendarDate = (time: string | null | undefined): boolean => typeof time === "string" && PLAIN_DATE_PATTERN.test(time.trim());

const buildFormatter = (format: CalendarTimeFormat, options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat => {
  try {
    return new Intl.DateTimeFormat(format.locale, { ...options, timeZone: options.timeZone ?? format.timeZone });
  } catch {
    return new Intl.DateTimeFormat(format.locale, { ...options, timeZone: options.timeZone === "UTC" ? "UTC" : undefined });
  }
};

/**
 * The day a time falls on (`Y-m-d`) in the owner's zone; a plain date is its own day. The grouping key of the agenda
 * and of the free slots, and the test id suffix of a day.
 */
export const readCalendarDayKey = (time: string | null | undefined, format: CalendarTimeFormat): string | null => {
  if (typeof time !== "string") return null;
  if (isPlainCalendarDate(time)) return time.trim();
  const moment = readServerMoment(time);
  if (moment === null) return null;
  const parts = buildFormatter(format, { year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(moment);
  const partOf = (type: Intl.DateTimeFormatPartTypes): string => parts.find((part) => part.type === type)?.value ?? "";
  return `${partOf("year")}-${partOf("month")}-${partOf("day")}`;
};

/** A day as a heading ("Thu, 10 Dec"); `dayKey` is `Y-m-d`. */
export const formatCalendarDay = (dayKey: string, format: CalendarTimeFormat): string => {
  const moment = readCalendarMoment(dayKey);
  if (moment === null) return dayKey;
  return buildFormatter(format, { weekday: "short", day: "numeric", month: "short", timeZone: "UTC" }).format(moment);
};

/** A day as a date tile: the month short and upper case ("DEC"), the day of the month ("15"); `dayKey` is `Y-m-d`. */
export const formatCalendarDayTile = (dayKey: string, format: CalendarTimeFormat): { month: string; day: string } | null => {
  const moment = readCalendarMoment(dayKey);
  if (moment === null) return null;
  const month = buildFormatter(format, { month: "short", timeZone: "UTC" }).format(moment).replace(/\.$/u, "");
  const day = buildFormatter(format, { day: "numeric", timeZone: "UTC" }).format(moment).replace(/\.$/u, "");
  return { month: month.toLocaleUpperCase(format.locale), day };
};

/** A wall-clock time ("10:00") of a server time in the owner's zone; "" when unreadable. */
export const formatCalendarClock = (time: string | null | undefined, format: CalendarTimeFormat): string => {
  const moment = isPlainCalendarDate(time) ? null : readServerMoment(time);
  return moment === null ? "" : buildFormatter(format, { timeStyle: "short" }).format(moment);
};

/**
 * The time of an event or a slot as one line: "10:00 – 11:00" for a timed one on one day, the dates for an all-day
 * one ("10 Dec" or "10 Dec – 12 Dec", the end exclusive), the day and both times when a timed one spans days. "" when
 * the start is unreadable.
 */
export const formatCalendarTimeRange = (startsAt: string | null | undefined, endsAt: string | null | undefined, isAllDay: boolean, format: CalendarTimeFormat): string => {
  if (isAllDay || isPlainCalendarDate(startsAt)) {
    const startMoment = readCalendarMoment(startsAt);
    if (startMoment === null) return "";
    const dayFormatter = buildFormatter(format, { weekday: "short", day: "numeric", month: "short", timeZone: "UTC" });
    const endMoment = readCalendarMoment(endsAt);
    const lastDayMoment = endMoment !== null ? endMoment - 24 * 60 * 60 * 1000 : null;
    return lastDayMoment !== null && lastDayMoment > startMoment
      ? `${dayFormatter.format(startMoment)} – ${dayFormatter.format(lastDayMoment)}`
      : dayFormatter.format(startMoment);
  }
  const startClock = formatCalendarClock(startsAt, format);
  if (startClock === "") return "";
  const endClock = formatCalendarClock(endsAt, format);
  const startDay = readCalendarDayKey(startsAt, format);
  const endDay = readCalendarDayKey(endsAt, format);
  if (endClock === "") return startClock;
  if (startDay !== null && endDay !== null && startDay !== endDay) {
    return `${formatCalendarDay(startDay, format)} ${startClock} – ${formatCalendarDay(endDay, format)} ${endClock}`;
  }
  return `${startClock} – ${endClock}`;
};

/** An https link a block carries, or null: any other scheme (`http:`, `javascript:`, `data:`) is never a link, as in mail, contacts and drive. */
export const readSafeWebLink = (link: unknown): string | null => {
  if (typeof link !== "string" || link.trim() === "") return null;
  try {
    const url = new URL(link.trim());
    return url.protocol === "https:" ? url.toString() : null;
  } catch {
    return null;
  }
};

/** A calendar colour as the block carries it (`#rgb`, `#rrggbb`), or null: nothing else reaches a style. */
export const readCalendarColor = (color: unknown): string | null =>
  typeof color === "string" && /^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/.test(color.trim()) ? color.trim() : null;

/** The minutes since midnight a server time shows on the owner's clock (0–1439); null for a plain date or an unreadable time. */
export const readCalendarMinutesOfDay = (time: string | null | undefined, format: CalendarTimeFormat): number | null => {
  const moment = isPlainCalendarDate(time) ? null : readServerMoment(time);
  if (moment === null) return null;
  const parts = buildFormatter(format, { hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(moment);
  const hour = Number(parts.find((part) => part.type === "hour")?.value);
  const minute = Number(parts.find((part) => part.type === "minute")?.value);
  return Number.isFinite(hour) && Number.isFinite(minute) ? (hour % 24) * 60 + minute : null;
};

/** The minutes since midnight of a wall-clock time `HH:MM`; null when it is none. */
export const readClockMinutes = (clock: string | null | undefined): number | null => {
  const match = typeof clock === "string" ? /^(\d{1,2}):(\d{2})$/.exec(clock.trim()) : null;
  if (match === null) return null;
  const minutes = Number(match[1]) * 60 + Number(match[2]);
  return minutes >= 0 && minutes <= 24 * 60 ? minutes : null;
};

/** The day `days` after a day (`Y-m-d`). */
export const addDaysToDayKey = (dayKey: string, days: number): string => {
  const moment = readCalendarMoment(dayKey);
  return moment === null ? dayKey : new Date(moment + days * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);
};

/** The weekday of a day (`Y-m-d`): 0 Monday … 6 Sunday; null when it is none. */
export const readWeekdayOfDayKey = (dayKey: string): number | null => {
  const moment = readCalendarMoment(dayKey);
  return moment === null ? null : (new Date(moment).getUTCDay() + 6) % 7;
};

/** The last day of a range whose end is exclusive (the day of the minute before `toTime`), in the owner's zone; null when unreadable. */
export const readCalendarLastDayKey = (toTime: string | null | undefined, format: CalendarTimeFormat): string | null => {
  if (isPlainCalendarDate(toTime)) return addDaysToDayKey((toTime as string).trim(), -1);
  const toMoment = readServerMoment(toTime);
  return toMoment === null ? null : readCalendarDayKey(new Date(toMoment - 60 * 1000).toISOString(), format);
};

/** A range of days as one line ("Mon, 7 Dec – Sun, 13 Dec", one day alone); "" when the start is unreadable. */
export const formatCalendarDayRange = (fromTime: string | null | undefined, toTime: string | null | undefined, format: CalendarTimeFormat): string => {
  const firstDay = readCalendarDayKey(fromTime, format);
  if (firstDay === null) return "";
  const lastDay = readCalendarLastDayKey(toTime, format);
  return lastDay === null || lastDay <= firstDay ? formatCalendarDay(firstDay, format) : `${formatCalendarDay(firstDay, format)} – ${formatCalendarDay(lastDay, format)}`;
};
