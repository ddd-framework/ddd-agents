import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ContactChangeProposalConversationWidget } from "./ContactChangeProposalConversationWidget";
import { CONTACT_CHANGE_PROPOSAL_WIDGET_TYPE } from "./shared/contact-change-proposal-payload";

/** A contact write as it will run, with Run / Discard — ungated: the gate writes it only for the owner of the step. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONTACT_CHANGE_PROPOSAL_WIDGET_TYPE,
  component: ContactChangeProposalConversationWidget,
};
