import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ConnectionReleaseApprovalConversationWidget } from "./ConnectionReleaseApprovalConversationWidget";
import { CONNECTION_RELEASE_APPROVAL_WIDGET_TYPE } from "./connection-release-approval-payload";

/** The proposal to release a capability to a place — ungated: written for the connection's owner only. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONNECTION_RELEASE_APPROVAL_WIDGET_TYPE,
  component: ConnectionReleaseApprovalConversationWidget,
};
