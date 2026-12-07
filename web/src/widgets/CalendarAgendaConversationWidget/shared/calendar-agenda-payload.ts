import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";
import { readCalendarColor, readSafeWebLink } from "../../_shared/calendar/calendar-times";

/** The wire name the backend writes (`CalendarAgendaConversationWidget::WIDGET_TYPE`). */
export const CALENDAR_AGENDA_WIDGET_TYPE = "CalendarAgenda";

/** The most events one agenda carries (`CalendarAgendaConversationWidget::MAX_EVENTS`). */
export const CALENDAR_AGENDA_MAX_EVENTS = 100;

/** One calendar of the agenda. */
export interface CalendarAgendaCalendar {
  calendarId: string;
  name: string;
  /** `#rrggbb`, or null. */
  color: string | null;
}

/** One event of the agenda. */
export interface CalendarAgendaEvent {
  eventId: string;
  calendarId: string;
  title: string;
  /** ISO 8601 with offset, or `Y-m-d` for an all-day event. */
  startsAt: string;
  endsAt: string | null;
  isAllDay: boolean;
  location: string | null;
  attendeeCount: number;
  /** The connected account's own answer: accepted, tentative, declined, needsAction; null when it is no attendee. */
  selfResponseStatus: string | null;
  /** An http(s) video call link, or null. */
  conferenceLink: string | null;
  /** An http(s) link to the event in the provider's calendar, or null. */
  webLink: string | null;
  /** confirmed, tentative, cancelled; null when not stated. */
  status: string | null;
}

/** Why an agenda of every calendar left a calendar out (`CalendarAgendaConversationWidget::OMITTED_*`). */
export type CalendarAgendaOmissionReason = "NOT_RELEASED" | "NO_EVENT_ACCESS";

/** A calendar of the connection the agenda leaves out ("partly released"). */
export interface CalendarAgendaOmittedCalendar {
  name: string;
  reason: CalendarAgendaOmissionReason;
}

/** The fields of a `CalendarAgenda` block. */
export interface CalendarAgendaPayload {
  /** The connection the agenda was read through (its live state: the reconnect notice); null when the block names none. */
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  /** The headline in the owner's words the read was named with ("This week"); null = the dates alone. */
  title: string | null;
  fromTime: string | null;
  toTime: string | null;
  timeZone: string | null;
  calendars: CalendarAgendaCalendar[];
  events: CalendarAgendaEvent[];
  hasMore: boolean;
  /** The calendars left out and why; empty when the agenda names its calendars or leaves none out. */
  omittedCalendars: CalendarAgendaOmittedCalendar[];
  readAt: string | null;
}

const readString = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readCalendar = (value: unknown): CalendarAgendaCalendar | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const calendarId = readString(fields.calendarId);
  if (calendarId === null) return null;
  return { calendarId, name: readString(fields.name) ?? calendarId, color: readCalendarColor(fields.color) };
};

const readEvent = (value: unknown): CalendarAgendaEvent | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const eventId = readString(fields.eventId);
  const startsAt = readString(fields.startsAt);
  if (eventId === null || startsAt === null) return null;
  const attendeeCount = typeof fields.attendeeCount === "number" && Number.isInteger(fields.attendeeCount) && fields.attendeeCount > 0 ? fields.attendeeCount : 0;
  return {
    eventId,
    calendarId: readString(fields.calendarId) ?? "primary",
    title: typeof fields.title === "string" ? fields.title : "",
    startsAt,
    endsAt: readString(fields.endsAt),
    isAllDay: fields.isAllDay === true,
    location: readString(fields.location),
    attendeeCount,
    selfResponseStatus: readString(fields.selfResponseStatus),
    conferenceLink: readSafeWebLink(fields.conferenceLink),
    webLink: readSafeWebLink(fields.webLink),
    status: readString(fields.status),
  };
};

const readOmittedCalendar = (value: unknown): CalendarAgendaOmittedCalendar | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const name = readString(fields.name);
  if (name === null || (fields.reason !== "NOT_RELEASED" && fields.reason !== "NO_EVENT_ACCESS")) return null;
  return { name, reason: fields.reason };
};

/** The payload of a block, or null when it does not decode to an object. An agenda without events is a valid empty one. */
export const parseCalendarAgendaPayload = (payload: string | undefined): CalendarAgendaPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const calendars = (Array.isArray(fields.calendars) ? fields.calendars : []).map(readCalendar).filter((calendar): calendar is CalendarAgendaCalendar => calendar !== null);
  const events = (Array.isArray(fields.events) ? fields.events : [])
    .map(readEvent)
    .filter((event): event is CalendarAgendaEvent => event !== null)
    .slice(0, CALENDAR_AGENDA_MAX_EVENTS);
  return {
    connectionId: typeof fields.connectionId === "number" && Number.isInteger(fields.connectionId) && fields.connectionId > 0 ? fields.connectionId : null,
    connection: readString(fields.connection),
    connectionAddress: readString(fields.connectionAddress),
    provider: readString(fields.provider),
    title: readString(fields.title),
    fromTime: readString(fields.fromTime),
    toTime: readString(fields.toTime),
    timeZone: readString(fields.timeZone),
    calendars,
    events,
    hasMore: fields.hasMore === true,
    omittedCalendars: (Array.isArray(fields.omittedCalendars) ? fields.omittedCalendars : [])
      .map(readOmittedCalendar)
      .filter((omittedCalendar): omittedCalendar is CalendarAgendaOmittedCalendar => omittedCalendar !== null),
    readAt: readString(fields.readAt),
  };
};
