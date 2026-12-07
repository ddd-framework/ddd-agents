import type { CSSProperties } from "react";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { AgentsLink } from "../../../provider/link-navigation";
import { textKey } from "../../../provider/text-key";
import { WidgetStatusChip } from "../../_shared/modern";
import type { CalendarAgendaCalendar, CalendarAgendaEvent } from "../shared/calendar-agenda-payload";
import { type CalendarTimeFormat, formatCalendarTimeRange } from "../../_shared/calendar/calendar-times";
import styles from "./CalendarAgendaEventRow.module.scss";

export interface CalendarAgendaEventRowProps {
  event: CalendarAgendaEvent;
  /** The event's calendar (name, colour), or null when the block does not name it. */
  calendar: CalendarAgendaCalendar | null;
  /** The agenda spans several calendars: each row names its calendar. */
  namesCalendar: boolean;
  /** The event starts before an earlier event of the agenda ended (`findOverlappingCalendarEvents`). */
  overlaps: boolean;
  format: CalendarTimeFormat;
  testId: string;
}

/** The owner's own answer to an invitation, when it is not a plain yes. */
const RESPONSE_LABEL: Readonly<Record<string, string>> = {
  declined: textKey("You declined"),
  tentative: textKey("You answered maybe"),
  needsAction: textKey("Not answered yet"),
};

/**
 * One event of the agenda: the time column, the calendar's colour, the title and, below, the place, the calendar, the
 * attendees, the owner's answer and the links (video call, the event in the calendar). An event that starts before an
 * earlier one ended carries the overlap mark. A cancelled or declined event is drawn faded.
 */
export const CalendarAgendaEventRow = (props: CalendarAgendaEventRowProps) => {
  const { event, calendar, namesCalendar, overlaps, format, testId } = props;
  const timeLine = formatCalendarTimeRange(event.startsAt, event.endsAt, event.isAllDay, format);
  const responseLabel = event.selfResponseStatus !== null ? RESPONSE_LABEL[event.selfResponseStatus] : undefined;
  const isFaded = event.status === "cancelled" || event.selfResponseStatus === "declined";
  const colorStyle = calendar?.color ? ({ "--calendar-agenda-color": calendar.color } as CSSProperties) : undefined;
  return (
    <li className={styles.row} data-faded={isFaded} data-testid={testId}>
      <div className={styles.time}>
        {event.isAllDay ? (
          <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-time`}>
            All day
          </Text>
        ) : (
          <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-time`}>
            {timeLine}
          </Text>
        )}
      </div>
      <span className={styles.colorBar} style={colorStyle} aria-hidden />
      <div className={styles.main}>
        <div className={styles.line}>
          <Text role="help" weight="medium" translate={false} testId={`${testId}-title`}>
            {escapePlainTextForText(event.title.trim() !== "" ? event.title : "—")}
          </Text>
          {overlaps ? (
            <span className={styles.overlap} data-testid={`${testId}-overlap`}>
              <WidgetStatusChip tone="warning">Overlaps another event</WidgetStatusChip>
            </span>
          ) : null}
        </div>
        <div className={styles.facts}>
          {event.isAllDay && timeLine !== "" ? (
            <Text role="caption" color="var(--agents-fg-light)" translate={false}>
              {timeLine}
            </Text>
          ) : null}
          {event.location !== null ? (
            <span className={styles.fact} data-testid={`${testId}-location`}>
              <Icon name="location" size="small" />
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {escapePlainTextForText(event.location)}
              </Text>
            </span>
          ) : null}
          {namesCalendar && calendar !== null ? (
            <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-calendar`}>
              {escapePlainTextForText(calendar.name)}
            </Text>
          ) : null}
          {event.attendeeCount > 1 ? (
            <Text role="caption" color="var(--agents-fg-light)" replacements={{ count: event.attendeeCount }} context="other" testId={`${testId}-attendees`}>
              {"%count% attendee"}
            </Text>
          ) : null}
          {responseLabel !== undefined ? (
            <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-response`}>
              {responseLabel}
            </Text>
          ) : null}
          {event.status === "cancelled" ? (
            <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-cancelled`}>
              Cancelled
            </Text>
          ) : null}
          {event.conferenceLink !== null ? (
            <AgentsLink className={styles.link} href={event.conferenceLink} data-testid={`${testId}-conference`}>
              <Icon name="phone" size="small" />
              <Text role="caption">Join the call</Text>
            </AgentsLink>
          ) : null}
          {event.webLink !== null ? (
            <AgentsLink className={styles.link} href={event.webLink} data-testid={`${testId}-open`}>
              <Icon name="external" size="small" />
              <Text role="caption">Open in the calendar</Text>
            </AgentsLink>
          ) : null}
        </div>
      </div>
    </li>
  );
};
