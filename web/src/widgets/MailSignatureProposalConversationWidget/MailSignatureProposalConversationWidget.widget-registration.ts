import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { MailSignatureProposalConversationWidget } from "./MailSignatureProposalConversationWidget";
import { MAIL_SIGNATURE_PROPOSAL_WIDGET_TYPE } from "./mail-signature-proposal-payload";

/** The signature found in the sent mails — ungated: the mail tool writes it only for the connection's owner. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: MAIL_SIGNATURE_PROPOSAL_WIDGET_TYPE,
  component: MailSignatureProposalConversationWidget,
};
