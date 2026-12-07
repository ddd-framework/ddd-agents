import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { MailMessagesConversationWidget } from "./MailMessagesConversationWidget";
import { MAIL_MESSAGES_WIDGET_TYPE } from "./shared/mail-messages-payload";

/** The mails of a mailbox search — ungated: the mail tool writes it only for the conversation's owner, from the gate's read. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: MAIL_MESSAGES_WIDGET_TYPE,
  component: MailMessagesConversationWidget,
};
