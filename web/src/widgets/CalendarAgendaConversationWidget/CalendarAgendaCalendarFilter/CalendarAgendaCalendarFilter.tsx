import type { CSSProperties } from "react";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import type { CalendarAgendaCalendar } from "../shared/calendar-agenda-payload";
import styles from "./CalendarAgendaCalendarFilter.module.scss";

export interface CalendarAgendaCalendarFilterProps {
  calendars: CalendarAgendaCalendar[];
  /** The calendars the owner switched off. */
  hiddenCalendarIds: ReadonlySet<string>;
  onToggle: (calendarId: string) => void;
  /** No clicks (an email, a stored list whose connection must be connected again): the chips only name the calendars. */
  isReadOnly: boolean;
  testId: string;
}

/**
 * The agenda's calendars as chips in their colour (board CWG-04): a click hides or shows a calendar's events, in the
 * browser only (nothing is read again, the agent is not told).
 */
export const CalendarAgendaCalendarFilter = (props: CalendarAgendaCalendarFilterProps) => {
  const { calendars, hiddenCalendarIds, onToggle, isReadOnly, testId } = props;
  return (
    <div className={styles.root} role="group" data-testid={testId}>
      {calendars.map((calendar, index) => {
        const isShown = !hiddenCalendarIds.has(calendar.calendarId);
        const colorStyle = calendar.color !== null ? ({ "--calendar-filter-color": calendar.color } as CSSProperties) : undefined;
        const label = (
          <>
            <span className={styles.dot} style={colorStyle} aria-hidden />
            <Text role="caption" weight="medium" translate={false}>
              {escapePlainTextForText(calendar.name)}
            </Text>
          </>
        );
        return isReadOnly ? (
          <span key={calendar.calendarId} className={styles.chip} data-shown={isShown} data-testid={`${testId}-${index}`}>
            {label}
          </span>
        ) : (
          <button
            key={calendar.calendarId}
            type="button"
            className={styles.chip}
            data-shown={isShown}
            aria-pressed={isShown}
            onClick={() => onToggle(calendar.calendarId)}
            data-testid={`${testId}-${index}`}
          >
            {label}
          </button>
        );
      })}
    </div>
  );
};
