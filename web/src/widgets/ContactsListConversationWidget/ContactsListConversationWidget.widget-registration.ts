import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ContactsListConversationWidget } from "./ContactsListConversationWidget";
import { CONTACTS_LIST_WIDGET_TYPE } from "./shared/contacts-list-payload";

/** The people a contacts search or a label holds — ungated: the tools write it only where its reader may see them. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONTACTS_LIST_WIDGET_TYPE,
  component: ContactsListConversationWidget,
};
