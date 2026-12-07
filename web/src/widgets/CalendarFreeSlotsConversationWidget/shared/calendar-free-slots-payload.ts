import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`CalendarFreeSlotsConversationWidget::WIDGET_TYPE`). */
export const CALENDAR_FREE_SLOTS_WIDGET_TYPE = "CalendarFreeSlots";

/** The most slots one widget offers (`CalendarFreeSlotsConversationWidget::MAX_SLOTS`). */
export const CALENDAR_FREE_SLOTS_MAX_SLOTS = 12;

/** The most busy periods one widget draws (`CalendarFreeSlotsConversationWidget::MAX_BUSY_PERIODS`). */
export const CALENDAR_FREE_SLOTS_MAX_BUSY_PERIODS = 60;

/** One free slot (ISO 8601 with offset). */
export interface CalendarFreeSlot {
  startsAt: string;
  endsAt: string;
}

/** A slot the widget offers: the tool marks the one it recommends (the earliest). */
export interface CalendarOfferedSlot extends CalendarFreeSlot {
  isRecommended: boolean;
}

/** A busy time of the timeline: the owner's own calendars (`isOwn`) or colleagues'. */
export interface CalendarBusyPeriod {
  startsAt: string;
  endsAt: string;
  isOwn: boolean;
}

/** The fields of a `CalendarFreeSlots` block. */
export interface CalendarFreeSlotsPayload {
  /** The connection the free/busy was read through (its live state: the reconnect notice); null when the block names none. */
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  durationMinutes: number | null;
  /** The range searched (ISO 8601 with offset). */
  fromTime: string | null;
  toTime: string | null;
  timeZone: string | null;
  dayStartTime: string | null;
  dayEndTime: string | null;
  /** The calendars whose busy times count (names, or addresses of colleagues). */
  calendarsConsidered: string[];
  /** Of the calendars considered, the colleagues' (not the account's own). */
  otherCalendars: string[];
  /** The calendars whose free/busy could not be read: the slots do not consider them. */
  unreadableCalendars: string[];
  busyPeriods: CalendarBusyPeriod[];
  slots: CalendarOfferedSlot[];
  readAt: string | null;
}

const readString = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readSlot = (value: unknown): CalendarFreeSlot | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const startsAt = readString(fields.startsAt);
  const endsAt = readString(fields.endsAt);
  return startsAt !== null && endsAt !== null ? { startsAt, endsAt } : null;
};

const readOfferedSlot = (value: unknown): CalendarOfferedSlot | null => {
  const slot = readSlot(value);
  if (slot === null) return null;
  return { ...slot, isRecommended: (value as Record<string, unknown>).isRecommended === true };
};

const readBusyPeriod = (value: unknown): CalendarBusyPeriod | null => {
  const slot = readSlot(value);
  if (slot === null) return null;
  return { ...slot, isOwn: (value as Record<string, unknown>).isOwn !== false };
};

const readNames = (value: unknown): string[] => (Array.isArray(value) ? value : []).map(readString).filter((name): name is string => name !== null);

/** The payload of a block, or null when it does not decode to an object. A block without slots is a valid empty one. */
export const parseCalendarFreeSlotsPayload = (payload: string | undefined): CalendarFreeSlotsPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const durationMinutes = typeof fields.durationMinutes === "number" && Number.isInteger(fields.durationMinutes) && fields.durationMinutes > 0 ? fields.durationMinutes : null;
  return {
    connectionId: typeof fields.connectionId === "number" && Number.isInteger(fields.connectionId) && fields.connectionId > 0 ? fields.connectionId : null,
    connection: readString(fields.connection),
    connectionAddress: readString(fields.connectionAddress),
    provider: readString(fields.provider),
    durationMinutes,
    fromTime: readString(fields.fromTime),
    toTime: readString(fields.toTime),
    timeZone: readString(fields.timeZone),
    dayStartTime: readString(fields.dayStartTime),
    dayEndTime: readString(fields.dayEndTime),
    calendarsConsidered: readNames(fields.calendarsConsidered),
    otherCalendars: readNames(fields.otherCalendars),
    unreadableCalendars: readNames(fields.unreadableCalendars),
    busyPeriods: (Array.isArray(fields.busyPeriods) ? fields.busyPeriods : [])
      .map(readBusyPeriod)
      .filter((busyPeriod): busyPeriod is CalendarBusyPeriod => busyPeriod !== null)
      .slice(0, CALENDAR_FREE_SLOTS_MAX_BUSY_PERIODS),
    slots: (Array.isArray(fields.slots) ? fields.slots : [])
      .map(readOfferedSlot)
      .filter((slot): slot is CalendarOfferedSlot => slot !== null)
      .slice(0, CALENDAR_FREE_SLOTS_MAX_SLOTS),
    readAt: readString(fields.readAt),
  };
};

/**
 * The sentence the widget posts for a pick (`CalendarFreeSlotsConversationWidget::PICKED_SENTENCE`): a stored contract
 * (`calendar-free-slots-widget-contract.json`), never reworded. The start is the slot's own `startsAt`, byte for byte.
 */
export const buildCalendarSlotPickSentence = (slotStartsAt: string): string => `User picked the free slot ${slotStartsAt} on the CalendarFreeSlots widget.`;
