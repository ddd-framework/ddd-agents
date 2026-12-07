import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ContactCardConversationWidget } from "./ContactCardConversationWidget";
import { CONTACT_CARD_WIDGET_TYPE } from "./shared/contact-card-payload";

/** One person as `getContact` read it — ungated: the tool writes it only where its reader may see the person. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONTACT_CARD_WIDGET_TYPE,
  component: ContactCardConversationWidget,
};
