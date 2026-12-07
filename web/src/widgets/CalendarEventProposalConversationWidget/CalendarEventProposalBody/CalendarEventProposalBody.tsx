import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText, translateText } from "../../../provider/environment";
import { type CalendarTimeFormat, formatCalendarTimeRange } from "../../_shared/calendar/calendar-times";
import { formatCalendarEventMoment } from "../shared/calendar-event-moment";
import type { CalendarEventProposalPayload } from "../shared/calendar-event-proposal-payload";
import styles from "./CalendarEventProposalBody.module.scss";

export interface CalendarEventProposalBodyProps {
  proposal: CalendarEventProposalPayload;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/** The time fields a change can touch: the "before" line names the old time when one of them changed. */
const TIME_FIELDS = ["startsAt", "endsAt", "isAllDay"];

/**
 * The event of a proposal as the step writes it, under its head (`CalendarEventProposalHead`): the place, the calendar,
 * the description, what the time overlaps in the calendar, the attendees
 * (new ones and people outside the account's domain marked) and whether they are told; for a change the old title,
 * time and place; a cancel shows the event struck through. Event texts are written
 * by others and shown as plain text.
 */
export const CalendarEventProposalBody = (props: CalendarEventProposalBodyProps) => {
  const { proposal, testId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const format: CalendarTimeFormat = { locale: dateLocale || locale || undefined, timeZone: timeZone || proposal.timeZone || undefined };
  const isCancel = proposal.changeKind === "DELETE";
  const changedFields = new Set(proposal.changedFields);
  const before = proposal.changeKind === "UPDATE" ? proposal.before : null;
  const beforeLines: Array<{ key: string; text: string }> = [];
  if (before !== null && changedFields.has("title") && before.title !== null) beforeLines.push({ key: "title", text: before.title });
  if (before !== null && TIME_FIELDS.some((fieldName) => changedFields.has(fieldName))) {
    const beforeMoment = formatCalendarEventMoment(before.startsAt, before.endsAt, before.isAllDay, format);
    if (beforeMoment !== "") beforeLines.push({ key: "time", text: beforeMoment });
  }
  if (before !== null && changedFields.has("location")) beforeLines.push({ key: "location", text: before.location ?? "—" });
  const hasAttendees = proposal.attendees.length > 0;
  return (
    <div className={styles.root} data-change-kind={proposal.changeKind}>
      <div className={styles.event}>
        {proposal.location !== null ? (
          <span className={styles.fact} data-changed={changedFields.has("location")} data-testid={`${testId}-location`}>
            <Icon name="location" size="small" />
            <Text role="help" translate={false}>
              {escapePlainTextForText(proposal.location)}
            </Text>
          </span>
        ) : null}
        {proposal.calendarName !== null ? (
          <span className={styles.fact} data-testid={`${testId}-calendar`}>
            <Icon name="calendar" size="small" />
            <Text role="caption" color="var(--agents-fg-light)" translate={false}>
              {escapePlainTextForText(proposal.calendarName)}
            </Text>
          </span>
        ) : null}
        {proposal.description !== null && !isCancel ? (
          <div className={styles.description} data-testid={`${testId}-description`}>
            <Text role="caption" color="var(--agents-fg-light)" translate={false} allowNewLines>
              {escapePlainTextForText(proposal.description)}
            </Text>
          </div>
        ) : null}
      </div>
      {proposal.conflicts.length > 0 && !isCancel ? (
        <div className={styles.conflicts} data-testid={`${testId}-conflicts`}>
          <Icon name="warning" size="small" />
          <div className={styles.conflictLines}>
            <Text role="caption" weight="medium">
              Overlaps with
            </Text>
            {proposal.conflicts.map((conflict, conflictIndex) => (
              <Text key={`${conflict.startsAt}-${conflictIndex}`} role="caption" translate={false} testId={`${testId}-conflict-${conflictIndex}`}>
                {escapePlainTextForText(`${conflict.title ?? translateText("Busy")} · ${formatCalendarTimeRange(conflict.startsAt, conflict.endsAt, false, format)}`)}
              </Text>
            ))}
          </div>
        </div>
      ) : null}
      {beforeLines.length > 0 ? (
        <div className={styles.before} data-testid={`${testId}-before`}>
          <Text role="caption" weight="medium" color="var(--agents-fg-light)">
            Before
          </Text>
          {beforeLines.map((beforeLine) => (
            <Text key={beforeLine.key} role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-before-${beforeLine.key}`}>
              {escapePlainTextForText(beforeLine.text)}
            </Text>
          ))}
        </div>
      ) : null}
      {hasAttendees ? (
        <ul className={styles.attendees} data-changed={changedFields.has("attendees")} data-testid={`${testId}-attendees`}>
          {proposal.attendees.map((attendee) => (
            <li key={attendee.address} className={styles.attendee} data-testid={`${testId}-attendee-${attendee.address}`}>
              <Icon name="user" size="small" />
              <Text role="caption" translate={false}>
                {escapePlainTextForText(attendee.name !== null ? `${attendee.name} <${attendee.address}>` : attendee.address)}
              </Text>
              {attendee.isExternal ? (
                <span className={styles.externalMark} data-testid={`${testId}-attendee-${attendee.address}-external`}>
                  <Text role="caption" weight="medium">
                    External
                  </Text>
                </span>
              ) : null}
              {attendee.isNew && proposal.changeKind === "UPDATE" ? (
                <Text role="caption" weight="medium" testId={`${testId}-attendee-${attendee.address}-new`}>
                  New
                </Text>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
      {hasAttendees ? (
        <span className={styles.fact} data-testid={`${testId}-notify`}>
          <Icon name={proposal.notifyAttendees ? "mail" : "info"} size="small" />
          <Text role="caption" color="var(--agents-fg-light)">
            {!proposal.notifyAttendees
              ? "The attendees are not told."
              : proposal.changeKind === "CREATE"
                ? "The attendees get an invitation."
                : proposal.changeKind === "DELETE"
                  ? "The attendees get the cancellation."
                  : "The attendees are told about the change."}
          </Text>
        </span>
      ) : null}
    </div>
  );
};
