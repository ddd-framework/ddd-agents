import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { CalendarEventProposalConversationWidget } from "./CalendarEventProposalConversationWidget";
import { CALENDAR_EVENT_PROPOSAL_WIDGET_TYPE } from "./shared/calendar-event-proposal-payload";

/** An event to create, change or cancel with Run / Discard — ungated: the gate writes it only for the step's owner. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CALENDAR_EVENT_PROPOSAL_WIDGET_TYPE,
  component: CalendarEventProposalConversationWidget,
};
