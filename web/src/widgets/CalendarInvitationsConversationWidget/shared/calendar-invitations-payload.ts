import { readBlockFields } from "../../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`CalendarInvitationsConversationWidget::WIDGET_TYPE`). */
export const CALENDAR_INVITATIONS_WIDGET_TYPE = "CalendarInvitations";

/** The most invitations one widget lists (`CalendarInvitationsConversationWidget::MAX_INVITATIONS`). */
export const CALENDAR_INVITATIONS_MAX_INVITATIONS = 25;

/** The three answers an invitation takes, in the order the widget offers them. */
export const CALENDAR_INVITATION_ANSWERS = ["accepted", "tentative", "declined"] as const;

export type CalendarInvitationAnswer = (typeof CALENDAR_INVITATION_ANSWERS)[number];

/** One open invitation. Title, place and organizer name are written by others (escaped by the server, shown as text). */
export interface CalendarInvitation {
  eventId: string;
  calendarId: string;
  title: string;
  /** ISO 8601 with offset; a date for an all-day event. */
  startsAt: string | null;
  endsAt: string | null;
  isAllDay: boolean;
  location: string | null;
  organizer: string | null;
  organizerName: string | null;
  /** One occurrence of a series. */
  isRecurring: boolean;
  /** The open occurrences of the series in the range (1 for a single event). */
  occurrenceCount: number;
  attendeeCount: number;
  webLink: string | null;
}

/** The fields of a `CalendarInvitations` block. */
export interface CalendarInvitationsPayload {
  /** The connection the calendar was read through (its live state: the reconnect notice); null when the block names none. */
  connectionId: number | null;
  connection: string | null;
  connectionAddress: string | null;
  provider: string | null;
  title: string | null;
  fromTime: string | null;
  toTime: string | null;
  timeZone: string | null;
  invitations: CalendarInvitation[];
  hasMore: boolean;
  readAt: string | null;
}

const readString = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readCount = (value: unknown, fallback: number): number => (typeof value === "number" && Number.isInteger(value) && value >= 0 ? value : fallback);

const readInvitation = (value: unknown): CalendarInvitation | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const eventId = readString(fields.eventId);
  if (eventId === null) return null;
  return {
    eventId,
    calendarId: readString(fields.calendarId) ?? "primary",
    title: typeof fields.title === "string" ? fields.title : "",
    startsAt: readString(fields.startsAt),
    endsAt: readString(fields.endsAt),
    isAllDay: fields.isAllDay === true,
    location: readString(fields.location),
    organizer: readString(fields.organizer),
    organizerName: readString(fields.organizerName),
    isRecurring: fields.isRecurring === true,
    occurrenceCount: Math.max(1, readCount(fields.occurrenceCount, 1)),
    attendeeCount: readCount(fields.attendeeCount, 0),
    webLink: readString(fields.webLink),
  };
};

/** The payload of a block, or null when it does not decode to an object. A block without invitations is a valid empty one. */
export const parseCalendarInvitationsPayload = (payload: string | undefined): CalendarInvitationsPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  return {
    connectionId: typeof fields.connectionId === "number" && Number.isInteger(fields.connectionId) && fields.connectionId > 0 ? fields.connectionId : null,
    connection: readString(fields.connection),
    connectionAddress: readString(fields.connectionAddress),
    provider: readString(fields.provider),
    title: readString(fields.title),
    fromTime: readString(fields.fromTime),
    toTime: readString(fields.toTime),
    timeZone: readString(fields.timeZone),
    invitations: (Array.isArray(fields.invitations) ? fields.invitations : [])
      .map(readInvitation)
      .filter((invitation): invitation is CalendarInvitation => invitation !== null)
      .slice(0, CALENDAR_INVITATIONS_MAX_INVITATIONS),
    hasMore: fields.hasMore === true,
    readAt: readString(fields.readAt),
  };
};

/**
 * The sentence the widget posts for an answer (`CalendarInvitationsConversationWidget::ANSWERED_SENTENCE`): a stored
 * contract (`calendar-invitations-widget-contract.json`), never reworded. The event id is the invitation's own
 * `eventId`, byte for byte. The click answers nothing by itself: the agent then proposes the answer, which the owner
 * confirms.
 */
export const buildCalendarInvitationAnswerSentence = (eventId: string, responseStatus: CalendarInvitationAnswer): string =>
  `User answered the invitation ${eventId} with ${responseStatus} on the CalendarInvitations widget.`;
