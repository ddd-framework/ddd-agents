import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { MailThreadConversationWidget } from "./MailThreadConversationWidget";
import { MAIL_THREAD_CANVAS_ID } from "./shared/mail-thread-canvas";
import { MAIL_THREAD_WIDGET_TYPE } from "./shared/mail-thread-payload";

/**
 * One mail thread — ungated: the mail tool writes it only for the conversation's owner, from the gate's read. A long
 * thread opens the package canvas `mailThread`.
 */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: MAIL_THREAD_WIDGET_TYPE,
  component: MailThreadConversationWidget,
  opensCanvases: [MAIL_THREAD_CANVAS_ID],
};
