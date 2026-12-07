import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { CalendarFreeSlotsConversationWidget } from "./CalendarFreeSlotsConversationWidget";
import { CALENDAR_FREE_SLOTS_WIDGET_TYPE } from "./shared/calendar-free-slots-payload";

/** "Free times" to pick one — ungated: the backend writes it only into the conversation that read the calendars. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CALENDAR_FREE_SLOTS_WIDGET_TYPE,
  component: CalendarFreeSlotsConversationWidget,
};
