import type { CSSProperties } from "react";
import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { AgentsLink } from "../../../provider/link-navigation";
import { calendarAgendaEventKey, findOverlappingCalendarEvents } from "../shared/calendar-agenda-overlaps";
import type { CalendarAgendaPayload } from "../shared/calendar-agenda-payload";
import { buildCalendarAgendaWeeks } from "../shared/calendar-agenda-weeks";
import { type CalendarTimeFormat, formatCalendarClock, formatCalendarDay, formatCalendarTimeRange } from "../../_shared/calendar/calendar-times";
import styles from "./CalendarAgendaWeeks.module.scss";

export interface CalendarAgendaWeeksProps {
  agenda: CalendarAgendaPayload;
  format: CalendarTimeFormat;
  /** The canvas body's test id; the parts are `<testId>-week-<Monday>`, `-day-<day>`, `-event-<eventId>`. */
  testId: string;
}

/**
 * The agenda in week columns (the canvas of a long agenda): per week a row of seven day columns, each with its events
 * as compact entries — the calendar's colour, the start (or "All day") and the title, linked to the event in the
 * calendar when the block carries the link; an event that starts before an earlier one ended carries the warning
 * mark (its tooltip says so). Titles are written by others and shown as plain text.
 */
export const CalendarAgendaWeeks = (props: CalendarAgendaWeeksProps) => {
  const { agenda, format, testId } = props;
  const texts = useAgentsTexts();
  const overlappingEventKeys = findOverlappingCalendarEvents(agenda.events);
  const weeks = buildCalendarAgendaWeeks(agenda.events, format);
  const calendarsById = new Map(agenda.calendars.map((calendar) => [calendar.calendarId, calendar]));
  return (
    <ol className={styles.weeks}>
      {weeks.map((week) => (
        <li key={week.mondayKey} className={styles.week} data-testid={`${testId}-week-${week.mondayKey}`}>
          <ol className={styles.days}>
            {week.days.map((day) => (
              <li key={day.dayKey} className={styles.day} data-empty={day.events.length === 0} data-testid={`${testId}-day-${day.dayKey}`}>
                <Text role="caption" weight="medium" color="var(--agents-fg-light)" translate={false}>
                  {formatCalendarDay(day.dayKey, format)}
                </Text>
                <ul className={styles.events}>
                  {day.events.map((event) => {
                    const calendar = calendarsById.get(event.calendarId);
                    const colorStyle = calendar?.color ? ({ "--calendar-agenda-color": calendar.color } as CSSProperties) : undefined;
                    const title = escapePlainTextForText(event.title.trim() !== "" ? event.title : "—");
                    const isFaded = event.status === "cancelled" || event.selfResponseStatus === "declined";
                    const overlaps = overlappingEventKeys.has(calendarAgendaEventKey(event));
                    const timeRange = formatCalendarTimeRange(event.startsAt, event.endsAt, event.isAllDay, format);
                    return (
                      <li
                        key={`${event.calendarId}:${event.eventId}`}
                        className={styles.event}
                        style={colorStyle}
                        data-faded={isFaded}
                        title={overlaps ? `${timeRange} · ${texts.translate("Overlaps another event")}` : timeRange}
                        data-overlaps={overlaps}
                        data-testid={`${testId}-event-${event.eventId}`}
                      >
                        {event.isAllDay ? (
                          <Text role="caption" color="var(--agents-fg-light)">
                            All day
                          </Text>
                        ) : (
                          <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                            {formatCalendarClock(event.startsAt, format)}
                          </Text>
                        )}
                        {overlaps ? (
                          <span className={styles.overlap} data-testid={`${testId}-event-${event.eventId}-overlap`}>
                            <Icon name="warning" size="small" color="var(--agents-warning-900)" />
                          </span>
                        ) : null}
                        {event.webLink !== null ? (
                          <AgentsLink className={styles.link} href={event.webLink} data-testid={`${testId}-event-${event.eventId}-open`}>
                            <Text role="caption" weight="medium" translate={false}>
                              {title}
                            </Text>
                            <Icon name="external" size="small" />
                          </AgentsLink>
                        ) : (
                          <Text role="caption" weight="medium" translate={false}>
                            {title}
                          </Text>
                        )}
                      </li>
                    );
                  })}
                </ul>
              </li>
            ))}
          </ol>
        </li>
      ))}
    </ol>
  );
};
