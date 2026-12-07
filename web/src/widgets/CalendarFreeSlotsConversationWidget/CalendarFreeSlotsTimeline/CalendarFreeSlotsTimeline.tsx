import type { CSSProperties } from "react";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { formatCalendarDay, type CalendarTimeFormat } from "../../_shared/calendar/calendar-times";
import type { CalendarTimeline, CalendarTimelineSegment } from "../shared/calendar-free-slots-timeline";
import styles from "./CalendarFreeSlotsTimeline.module.scss";

export interface CalendarFreeSlotsTimelineProps {
  timeline: CalendarTimeline;
  format: CalendarTimeFormat;
  /** The colleagues' calendars (names): the legend names one by name, several as "others". */
  otherCalendars: string[];
  /** The index of the picked slot (filled), or null. */
  pickedSlotIndex: number | null;
  testId: string;
}

const placeSegment = (segment: CalendarTimelineSegment): CSSProperties => ({
  left: `${segment.startPercent}%`,
  width: `${segment.widthPercent}%`,
});

/**
 * The day timeline of the free slots: per day a bar over the day window with the owner's busy times (filled), the
 * colleagues' (hatched) and the free slots (outlined; the picked one filled), an hour axis under the last day and a
 * legend. A picture of the pills below it: the pills are the controls, so the bars are hidden from assistive technology.
 */
export const CalendarFreeSlotsTimeline = (props: CalendarFreeSlotsTimelineProps) => {
  const { timeline, format, otherCalendars, pickedSlotIndex, testId } = props;
  if (timeline.days.length === 0) return null;
  const hasOthersBusy = timeline.days.some((day) => day.busy.some((segment) => !segment.isOwn));
  const hasOthers = otherCalendars.length > 0 || hasOthersBusy;
  return (
    <div className={styles.root} data-testid={testId}>
      <ol className={styles.days}>
        {timeline.days.map((day) => (
          <li key={day.dayKey} className={styles.day} data-testid={`${testId}-day-${day.dayKey}`}>
            <Text role="caption" weight="medium" color="var(--agents-fg-light)" translate={false}>
              {formatCalendarDay(day.dayKey, format)}
            </Text>
            <div className={styles.bar} aria-hidden="true">
              {day.busy.map((segment, segmentIndex) => (
                <span
                  key={`busy-${segmentIndex}`}
                  className={segment.isOwn ? styles.ownBusy : styles.othersBusy}
                  style={placeSegment(segment)}
                  data-testid={`${testId}-day-${day.dayKey}-busy-${segmentIndex}`}
                  data-own={segment.isOwn}
                />
              ))}
              {day.slots.map((segment) => (
                <span
                  key={`slot-${segment.slotIndex}`}
                  className={styles.slot}
                  style={placeSegment(segment)}
                  data-picked={pickedSlotIndex === segment.slotIndex}
                  data-testid={`${testId}-slot-${segment.slotIndex}`}
                />
              ))}
            </div>
          </li>
        ))}
      </ol>
      <div className={styles.axis} aria-hidden="true">
        <span />
        <div className={styles.ticks}>
          {timeline.ticks.map((tick) => (
            <span key={tick.hour} className={styles.tick} style={{ left: `${tick.percent}%` }}>
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {String(tick.hour)}
              </Text>
            </span>
          ))}
        </div>
      </div>
      <ul className={styles.legend} data-testid={`${testId}-legend`}>
        <li className={styles.legendItem}>
          <span className={styles.ownBusySwatch} aria-hidden="true" />
          <Text role="caption" color="var(--agents-fg-light)">
            {hasOthers ? "You are busy" : "Busy"}
          </Text>
        </li>
        {hasOthers ? (
          <li className={styles.legendItem}>
            <span className={styles.othersBusySwatch} aria-hidden="true" />
            {otherCalendars.length === 1 ? (
              <Text role="caption" color="var(--agents-fg-light)" replacements={{ name: escapePlainTextForText(otherCalendars[0] ?? "") }}>
                {"%name% is busy"}
              </Text>
            ) : (
              <Text role="caption" color="var(--agents-fg-light)">
                Others are busy
              </Text>
            )}
          </li>
        ) : null}
        <li className={styles.legendItem}>
          <span className={styles.slotSwatch} aria-hidden="true" />
          <Text role="caption" color="var(--agents-fg-light)">
            {hasOthers ? "Free for everyone" : "Free"}
          </Text>
        </li>
      </ul>
    </div>
  );
};
