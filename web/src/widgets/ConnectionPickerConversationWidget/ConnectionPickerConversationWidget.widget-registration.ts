import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ConnectionPickerConversationWidget } from "./ConnectionPickerConversationWidget";
import { CONNECTION_PICKER_WIDGET_TYPE } from "./shared/connection-picker-payload";

/** "Which account should I use?" — ungated: the backend writes it only for the conversation's owner, with the options they reach. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONNECTION_PICKER_WIDGET_TYPE,
  component: ConnectionPickerConversationWidget,
};
