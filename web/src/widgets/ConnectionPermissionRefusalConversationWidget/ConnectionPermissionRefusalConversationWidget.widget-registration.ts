import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ConnectionPermissionRefusalConversationWidget } from "./ConnectionPermissionRefusalConversationWidget";
import { CONNECTION_PERMISSION_REFUSAL_WIDGET_TYPE } from "./connection-permission-refusal-payload";

/** Why a step through a connection was refused here, with its ways out — ungated: the connection gate writes it. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONNECTION_PERMISSION_REFUSAL_WIDGET_TYPE,
  component: ConnectionPermissionRefusalConversationWidget,
};
