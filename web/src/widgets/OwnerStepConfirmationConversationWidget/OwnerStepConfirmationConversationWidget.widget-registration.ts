import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { OwnerStepConfirmationConversationWidget } from "./OwnerStepConfirmationConversationWidget";
import { OWNER_STEP_CONFIRMATION_WIDGET_TYPE } from "./owner-step-confirmation-payload";

/** The owner's click on one stored step — ungated: the consent step of a tool writes it only into the owner's chat. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: OWNER_STEP_CONFIRMATION_WIDGET_TYPE,
  component: OwnerStepConfirmationConversationWidget,
};
