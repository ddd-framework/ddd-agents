import { useState } from "react";
import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Button, Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { textKey } from "../../../provider/text-key";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";
import { WidgetSurface } from "../../_shared/modern";
import { CapabilityMark } from "../../_shared/connections/CapabilityMark";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { ConnectionWidgetMessage } from "../../_shared/connections/ConnectionWidgetMessage";
import { SnapshotAsOf } from "../../_shared/connections/SnapshotAsOf";
import { SnapshotBody, SnapshotReconnectNotice } from "../../_shared/connections/SnapshotReconnectNotice";
import { useSnapshotConnection } from "../../_shared/connections/use-snapshot-connection";
import { CalendarAgendaCalendarFilter } from "../CalendarAgendaCalendarFilter/CalendarAgendaCalendarFilter";
import { CalendarAgendaEventRow } from "../CalendarAgendaEventRow/CalendarAgendaEventRow";
import { CalendarAgendaTitle } from "../CalendarAgendaTitle/CalendarAgendaTitle";
import { calendarAgendaEventKey, findOverlappingCalendarEvents } from "../shared/calendar-agenda-overlaps";
import type { CalendarAgendaOmissionReason, CalendarAgendaPayload } from "../shared/calendar-agenda-payload";
import { CALENDAR_AGENDA_INLINE_LIMIT } from "../shared/calendar-agenda-canvas";
import { groupCalendarAgendaDays } from "../shared/calendar-agenda-days";
import { type CalendarTimeFormat, formatCalendarDay, readCalendarDayKey } from "../../_shared/calendar/calendar-times";
import styles from "./CalendarAgendaList.module.scss";

export interface CalendarAgendaListProps {
  agenda: CalendarAgendaPayload;
  /**
   * The list is the narrow viewport's preview above "Open in canvas" (the canvas holds the full agenda): a long one
   * folds behind "Show N more". Inline and in an email the list is the whole widget and never folds.
   */
  isWidgetPreview: boolean;
  testId: string;
}

/** The note per reason a calendar is left out (one sentence per reason; the names joined). */
const OMISSION_NOTES: Readonly<Record<CalendarAgendaOmissionReason, string>> = {
  NOT_RELEASED: textKey("The calendar %names% is not released for this space and is missing here."),
  NO_EVENT_ACCESS: textKey("The calendar %names% shows only busy times and is missing here."),
};

/** Today's heading takes the accent colour. */
const TODAY_COLOR = "var(--agents-fg-cta, var(--agents-fg))";

const OMISSION_REASONS: readonly CalendarAgendaOmissionReason[] = ["NOT_RELEASED", "NO_EVENT_ACCESS"];


/**
 * The agenda as a list grouped by day in the owner's time zone (board CWG-04): the headline in the owner's words, the
 * calendars as chips that hide or show their events, per day the time column, the calendar's colour, the title, place
 * and attendees; today is marked, days without events in a short range say so, an event that starts before an earlier
 * one ended is marked as an overlap. Calendars the agenda had to leave out are named in a note ("partly released"); a
 * connection that must be connected again dims the stored list and offers the reconnect. Titles, places and calendar
 * names are written by others and shown as plain text.
 */
export const CalendarAgendaList = (props: CalendarAgendaListProps) => {
  const { agenda, isWidgetPreview, testId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const isEmailRender = useIsEmailWidgetRender();
  const snapshotConnection = useSnapshotConnection(agenda.connectionId);
  const [isExpanded, setIsExpanded] = useState(false);
  const [hiddenCalendarIds, setHiddenCalendarIds] = useState<ReadonlySet<string>>(new Set());
  const format: CalendarTimeFormat = {
    locale: dateLocale || locale || undefined,
    timeZone: timeZone || agenda.timeZone || undefined,
  };
  const filteredEvents = agenda.events.filter((event) => !hiddenCalendarIds.has(event.calendarId));
  const isFolded = isWidgetPreview && !isExpanded && !isEmailRender && filteredEvents.length > CALENDAR_AGENDA_INLINE_LIMIT;
  const shownEvents = isFolded ? filteredEvents.slice(0, CALENDAR_AGENDA_INLINE_LIMIT) : filteredEvents;
  const lastShownDayKey = isFolded ? readCalendarDayKey(shownEvents[shownEvents.length - 1]?.startsAt, format) : null;
  const todayKey = readCalendarDayKey(new Date().toISOString(), format);
  const days = groupCalendarAgendaDays(shownEvents, agenda.fromTime, agenda.toTime, format, lastShownDayKey, todayKey);
  const calendarsById = new Map(agenda.calendars.map((calendar) => [calendar.calendarId, calendar]));
  const namesCalendars = agenda.calendars.length > 1;
  const hiddenEventCount = filteredEvents.length - shownEvents.length;
  const overlappingEventKeys = findOverlappingCalendarEvents(filteredEvents);
  const toggleCalendar = (calendarId: string) => {
    setHiddenCalendarIds((earlier) => {
      const next = new Set(earlier);
      if (next.has(calendarId)) next.delete(calendarId);
      else next.add(calendarId);
      return next;
    });
  };
  const hasEventDays = days.some((day) => day.events.length > 0);
  return (
    <WidgetSurface testId={testId}>
      <div className={styles.root}>
        <div className={styles.head}>
          <div className={styles.headline}>
            <CapabilityMark provider={agenda.provider} capability="CALENDAR" testId={`${testId}-capability`} />
            <CalendarAgendaTitle agenda={agenda} format={format} weight="medium" testId={`${testId}-title`} />
          </div>
          {agenda.connection !== null ? (
            <ConnectionChip name={agenda.connection} provider={agenda.provider} address={agenda.connectionAddress} testId={`${testId}-connection`} />
          ) : null}
        </div>
        {namesCalendars ? (
          <CalendarAgendaCalendarFilter
            calendars={agenda.calendars}
            hiddenCalendarIds={hiddenCalendarIds}
            onToggle={toggleCalendar}
            isReadOnly={isEmailRender || snapshotConnection.needsReconnect}
            testId={`${testId}-calendar-filter`}
          />
        ) : null}
        {agenda.events.length === 0 || !hasEventDays ? (
          <ConnectionWidgetMessage kind="empty" testId={`${testId}-empty`}>
            <Text role="help">No events in this time range.</Text>
          </ConnectionWidgetMessage>
        ) : (
          <SnapshotBody isStale={snapshotConnection.needsReconnect} testId={`${testId}-body`}>
            <ol className={styles.days}>
              {days.map((day) => (
                <li key={day.dayKey} className={styles.day} data-today={day.dayKey === todayKey || undefined} data-testid={`${testId}-day-${day.dayKey}`}>
                  <div className={styles.dayHead}>
                    <Text role="caption" weight="medium" color={day.dayKey === todayKey ? TODAY_COLOR : "var(--agents-fg-light)"} translate={false} headingLevel={3}>
                      {day.lastDayKey !== day.dayKey
                        ? `${formatCalendarDay(day.dayKey, format)} – ${formatCalendarDay(day.lastDayKey, format)}`
                        : formatCalendarDay(day.dayKey, format)}
                    </Text>
                    {day.dayKey === todayKey ? (
                      <Text role="caption" weight="medium" color={TODAY_COLOR} testId={`${testId}-today`}>
                        today
                      </Text>
                    ) : null}
                  </div>
                  {day.events.length > 0 ? (
                    <ul className={styles.events}>
                      {day.events.map((event) => (
                        <CalendarAgendaEventRow
                          key={`${event.calendarId}:${event.eventId}`}
                          event={event}
                          calendar={calendarsById.get(event.calendarId) ?? null}
                          namesCalendar={namesCalendars}
                          overlaps={overlappingEventKeys.has(calendarAgendaEventKey(event))}
                          format={format}
                          testId={`${testId}-event-${event.eventId}`}
                        />
                      ))}
                    </ul>
                  ) : (
                    <div className={styles.noEvents} data-testid={`${testId}-no-events-${day.dayKey}`}>
                      <Text role="caption" color="var(--agents-fg-light)">
                        No events
                      </Text>
                    </div>
                  )}
                </li>
              ))}
            </ol>
          </SnapshotBody>
        )}
        {isFolded ? (
          <div className={styles.more}>
            <Button size="small" variant="muted" icon="chevronDown" onClick={() => setIsExpanded(true)} replacements={{ count: hiddenEventCount }} testId={`${testId}-show-all`}>
              {"Show %count% more"}
            </Button>
          </div>
        ) : null}
        <SnapshotReconnectNotice snapshotConnection={snapshotConnection} testId={testId} />
        {OMISSION_REASONS.map((reason) => {
          const omittedNames = agenda.omittedCalendars.filter((omittedCalendar) => omittedCalendar.reason === reason).map((omittedCalendar) => `“${omittedCalendar.name}”`);
          return omittedNames.length > 0 ? (
            <div key={reason} className={styles.omitted} data-testid={`${testId}-omitted-${reason === "NOT_RELEASED" ? "not-released" : "busy-only"}`}>
              <Icon name="lock" size="small" />
              <Text role="help" replacements={{ names: escapePlainTextForText(omittedNames.join(", ")) }} context={omittedNames.length === 1 ? "one" : "other"}>
                {OMISSION_NOTES[reason]}
              </Text>
            </div>
          ) : null;
        })}
        {agenda.hasMore ? (
          <Text role="help" color="var(--agents-fg-light)" replacements={{ count: agenda.events.length }} testId={`${testId}-has-more`}>
            {"Only the first %count% events of this range are shown."}
          </Text>
        ) : null}
        <div className={styles.footer}>
          {agenda.calendars.length > 0 ? (
            <Text
              role="caption"
              color="var(--agents-fg-light)"
              replacements={{ count: agenda.calendars.length }}
              context={agenda.calendars.length === 1 ? "one" : "other"}
              testId={`${testId}-calendar-count`}
            >
              {"%count% calendar"}
            </Text>
          ) : null}
          <SnapshotAsOf readAt={agenda.readAt} testId={`${testId}-as-of`} />
        </div>
      </div>
    </WidgetSurface>
  );
};
