import { parseStepProposalBinding, readBlockFields, type StepProposalBinding } from "../../_shared/step-proposal/step-proposal-payload";

/** The wire name the backend writes (`CalendarEventProposalConversationWidget::WIDGET_TYPE`). */
export const CALENDAR_EVENT_PROPOSAL_WIDGET_TYPE = "CalendarEventProposal";

/** The kinds of change (`CalendarEventProposalConversationWidget::CHANGE_KINDS`). */
export const CALENDAR_EVENT_CHANGE_KINDS = ["CREATE", "UPDATE", "DELETE"] as const;

export type CalendarEventChangeKind = (typeof CALENDAR_EVENT_CHANGE_KINDS)[number];

/** The most attendees a proposal lists (`CalendarEventProposalConversationWidget::MAX_ATTENDEES`). */
export const CALENDAR_EVENT_PROPOSAL_MAX_ATTENDEES = 50;

/** One attendee of the event (never the connected account itself). */
export interface CalendarEventProposalAttendee {
  address: string;
  name: string | null;
  /** Invited by this step (every attendee of a new event). */
  isNew: boolean;
  /** Outside the account's domain (everyone else for a personal account); false when the block does not say. */
  isExternal: boolean;
}

/** The most overlaps a proposal names (`CalendarEventProposalConversationWidget::MAX_CONFLICTS`). */
export const CALENDAR_EVENT_PROPOSAL_MAX_CONFLICTS = 5;

/** What the event's time overlaps in the calendar; no title = a busy time without a title to show. */
export interface CalendarEventProposalConflict {
  title: string | null;
  startsAt: string;
  endsAt: string | null;
}

/** The event as it was read, before a change or a cancel. */
export interface CalendarEventProposalBefore {
  title: string | null;
  startsAt: string | null;
  endsAt: string | null;
  isAllDay: boolean;
  location: string | null;
}

/** The fields of a `CalendarEventProposal` block. */
export interface CalendarEventProposalPayload {
  binding: StepProposalBinding;
  changeKind: CalendarEventChangeKind;
  connection: string | null;
  provider: string | null;
  calendarName: string | null;
  calendarId: string | null;
  title: string;
  startsAt: string | null;
  endsAt: string | null;
  isAllDay: boolean;
  timeZone: string | null;
  location: string | null;
  description: string | null;
  attendees: CalendarEventProposalAttendee[];
  notifyAttendees: boolean;
  conflicts: CalendarEventProposalConflict[];
  before: CalendarEventProposalBefore | null;
  changedFields: string[];
}

const readString = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);

const readAttendee = (value: unknown): CalendarEventProposalAttendee | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const address = readString(fields.address);
  return address === null ? null : { address, name: readString(fields.name), isNew: fields.isNew === true, isExternal: fields.isExternal === true };
};

const readConflict = (value: unknown): CalendarEventProposalConflict | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const startsAt = readString(fields.startsAt);
  return startsAt === null ? null : { title: readString(fields.title), startsAt, endsAt: readString(fields.endsAt) };
};

const readBefore = (value: unknown): CalendarEventProposalBefore | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  return {
    title: readString(fields.title),
    startsAt: readString(fields.startsAt),
    endsAt: readString(fields.endsAt),
    isAllDay: fields.isAllDay === true,
    location: readString(fields.location),
  };
};

const isChangeKind = (value: unknown): value is CalendarEventChangeKind =>
  typeof value === "string" && (CALENDAR_EVENT_CHANGE_KINDS as readonly string[]).includes(value);

/**
 * The payload of a block, or null when it is bound to nothing (no step with its hash, no approval request) or names
 * no known kind of change: a proposal is written only bound, so such a block is broken.
 */
export const parseCalendarEventProposalPayload = (payload: string | undefined): CalendarEventProposalPayload | null => {
  const fields = readBlockFields(payload);
  if (fields === null) return null;
  const binding = parseStepProposalBinding(fields);
  if (binding === null || !isChangeKind(binding.changeKind)) return null;
  return {
    binding,
    changeKind: binding.changeKind,
    connection: readString(fields.connection),
    provider: readString(fields.provider),
    calendarName: readString(fields.calendarName),
    calendarId: readString(fields.calendarId),
    title: typeof fields.title === "string" ? fields.title : "",
    startsAt: readString(fields.startsAt),
    endsAt: readString(fields.endsAt),
    isAllDay: fields.isAllDay === true,
    timeZone: readString(fields.timeZone),
    location: readString(fields.location),
    description: readString(fields.description),
    attendees: (Array.isArray(fields.attendees) ? fields.attendees : [])
      .map(readAttendee)
      .filter((attendee): attendee is CalendarEventProposalAttendee => attendee !== null)
      .slice(0, CALENDAR_EVENT_PROPOSAL_MAX_ATTENDEES),
    notifyAttendees: fields.notifyAttendees !== false,
    conflicts: (Array.isArray(fields.conflicts) ? fields.conflicts : [])
      .map(readConflict)
      .filter((conflict): conflict is CalendarEventProposalConflict => conflict !== null)
      .slice(0, CALENDAR_EVENT_PROPOSAL_MAX_CONFLICTS),
    before: readBefore(fields.before),
    changedFields: (Array.isArray(fields.changedFields) ? fields.changedFields : []).filter((fieldName): fieldName is string => typeof fieldName === "string"),
  };
};
