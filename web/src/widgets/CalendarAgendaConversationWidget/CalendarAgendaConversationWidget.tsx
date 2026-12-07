import { useMemo } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { textKey } from "../../provider/text-key";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { CanvasWidgetSwitch } from "../CanvasLauncherWidget/CanvasWidgetSwitch";
import { canvasForMessageWidget } from "../CanvasLauncherWidget/canvas-for-message-widget";
import { CalendarAgendaList } from "./CalendarAgendaList/CalendarAgendaList";
import { formatCalendarAgendaTitle } from "./CalendarAgendaTitle/CalendarAgendaTitle";
import { CALENDAR_AGENDA_CANVAS_ID, CALENDAR_AGENDA_INLINE_LIMIT } from "./shared/calendar-agenda-canvas";
import { parseCalendarAgendaPayload } from "./shared/calendar-agenda-payload";
import { formatCalendarDayRange } from "../_shared/calendar/calendar-times";

const TEST_ID = "calendar-agenda-widget";

/**
 * `CalendarAgenda` (written by `listAgenda` and `listCalendarEvents`, never by the model): the events of a range
 * across the calendars of one connection. Up to {@link CALENDAR_AGENDA_INLINE_LIMIT} events it is a list grouped by
 * day in the message; more open the canvas `calendarAgenda` (the agenda in week columns) through the package's canvas
 * launcher — on a narrow viewport the folded list stays in the chat with "Open in canvas". A snapshot: the "as of"
 * line says when it was read. The headline is the owner's words for the range with its dates (`title`, "This week ·
 * Mon, 7 Dec – Sun, 13 Dec"), else "Events" with the dates.
 */
export const CalendarAgendaConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, justDelivered = false, messageId } = props;
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const parsedPayload = useMemo(() => parseCalendarAgendaPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block does not decode to an agenda" : undefined,
  );
  if (parsedPayload === null) return null;
  const format = { locale: dateLocale || locale || undefined, timeZone: timeZone || parsedPayload.timeZone || undefined };
  const ownerTitle = formatCalendarAgendaTitle(parsedPayload, format);
  const shownCalendarIds = new Set(parsedPayload.events.map((event) => event.calendarId));
  return (
    <CanvasWidgetSwitch
      exceedsInlineLimit={parsedPayload.events.length > CALENDAR_AGENDA_INLINE_LIMIT}
      title={ownerTitle ?? textKey("Events %range%")}
      titleReplacements={{ range: formatCalendarDayRange(parsedPayload.fromTime, parsedPayload.toTime, format) }}
      translateTitle={ownerTitle === null}
      subtitle={shownCalendarIds.size > 1 ? textKey("%count% events in %calendars% calendars") : textKey("%count% events")}
      subtitleReplacements={{ count: parsedPayload.events.length, calendars: shownCalendarIds.size }}
      icon="calendar"
      justDelivered={justDelivered}
      canvas={canvasForMessageWidget(CALENDAR_AGENDA_CANVAS_ID, messageId, payload)}
      testId={TEST_ID}
      renderInline={({ isWidgetPreview }) => <CalendarAgendaList agenda={parsedPayload} isWidgetPreview={isWidgetPreview} testId={TEST_ID} />}
    />
  );
};
