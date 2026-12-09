import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { MailSignatureDesignConversationWidget } from "./MailSignatureDesignConversationWidget";
import { MAIL_SIGNATURE_DESIGN_WIDGET_TYPE } from "./mail-signature-design-payload";

/** The signature variants, light, dark and as text — ungated: the mail tool writes it only for the connection's owner. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: MAIL_SIGNATURE_DESIGN_WIDGET_TYPE,
  component: MailSignatureDesignConversationWidget,
};
