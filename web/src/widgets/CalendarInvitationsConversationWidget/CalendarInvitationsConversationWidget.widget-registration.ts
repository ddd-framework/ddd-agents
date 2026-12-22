import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { CalendarInvitationsConversationWidget } from "./CalendarInvitationsConversationWidget";
import { CALENDAR_INVITATIONS_WIDGET_TYPE } from "./shared/calendar-invitations-payload";

/**
 * The open invitations to answer — ungated: the backend writes it only into the conversation that read the calendar.
 * A host replaces it with its own entry of the same name and `replacesPackageWidget: true`.
 */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CALENDAR_INVITATIONS_WIDGET_TYPE,
  component: CalendarInvitationsConversationWidget,
};
