import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { MailSignatureChangeConversationWidget } from "./MailSignatureChangeConversationWidget";
import { MAIL_SIGNATURE_CHANGE_WIDGET_TYPE } from "./mail-signature-change-payload";

/** The signature step bound to the stored step (Run / Discard) — ungated: the mail tool writes it only for the connection's owner. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: MAIL_SIGNATURE_CHANGE_WIDGET_TYPE,
  component: MailSignatureChangeConversationWidget,
};
