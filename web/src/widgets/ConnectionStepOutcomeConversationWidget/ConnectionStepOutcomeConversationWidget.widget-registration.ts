import type { ConversationWidgetEntry } from "../../renderer/conversationWidgetRegistry";
import { ConnectionStepOutcomeConversationWidget } from "./ConnectionStepOutcomeConversationWidget";
import { CONNECTION_STEP_OUTCOME_WIDGET_TYPE } from "./connection-step-outcome-payload";

/** The outcome line of a step on the owner's own request — ungated, read-only. */
export const conversationWidgetRegistration: ConversationWidgetEntry = {
  name: CONNECTION_STEP_OUTCOME_WIDGET_TYPE,
  component: ConnectionStepOutcomeConversationWidget,
};
