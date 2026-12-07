import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { CalendarAgendaConversationWidget } from "./CalendarAgendaConversationWidget";
import { CALENDAR_AGENDA_CANVAS_ID } from "./shared/calendar-agenda-canvas";
import { CALENDAR_AGENDA_WIDGET_TYPE } from "./shared/calendar-agenda-payload";

/**
 * The agenda a calendar read showed — ungated: the backend writes it only into the conversation that read it. A long
 * agenda opens the package canvas `calendarAgenda` (week columns).
 */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CALENDAR_AGENDA_WIDGET_TYPE,
  component: CalendarAgendaConversationWidget,
  opensCanvases: [CALENDAR_AGENDA_CANVAS_ID],
};
