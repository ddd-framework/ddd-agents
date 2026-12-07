import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ConnectionStatusConversationWidget } from "./ConnectionStatusConversationWidget";
import { CONNECTION_STATUS_WIDGET_TYPE } from "./shared/connection-status-payload";

/** The live state of agent connections — ungated: the read answers only what the viewer reaches in the conversation's space. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONNECTION_STATUS_WIDGET_TYPE,
  component: ConnectionStatusConversationWidget,
};
