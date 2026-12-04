import { registerConversationWidgets } from "../renderer/conversationWidgetRegistry";
import {
  createScheduleOrderApprovalConversationWidget,
  SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE,
  type ScheduleOrderApprovalWidgetOptions,
} from "./ScheduleOrderApprovalConversationWidget";

export type RegisterScheduleOrderApprovalWidgetOptions = ScheduleOrderApprovalWidgetOptions;

// the widget registry refuses a name twice: the widget is registered once and reads the options of the latest call
// (a hot reload calls again with a new api or new words)
let currentOptions: ScheduleOrderApprovalWidgetOptions | null = null;
let isWidgetRegistered = false;

const readCurrentOptions = (): ScheduleOrderApprovalWidgetOptions => {
  if (currentOptions === null) throw new Error("registerScheduleOrderApprovalWidget has not been called.");
  return currentOptions;
};

/**
 * Registers the chat widget of `ScheduleOrderApproval` — the approval of a scheduled task's order, which the task tools
 * write after they stored a draft. Without it the block renders nothing and every new task waits in
 * `PENDING_APPROVAL` with no way to approve it from the chat. Call it once, outside React, before the first chat, with
 * the host's `createAgentSchedulesApi(…)` and its words for the rhythm, the run purpose, the permissions and the
 * agent's name. A later call replaces the options; the widget itself is registered once. A host that registered its own
 * component under the name before removes that registration (two registrations of one name throw).
 */
export const registerScheduleOrderApprovalWidget = (options: RegisterScheduleOrderApprovalWidgetOptions): void => {
  currentOptions = options;
  if (isWidgetRegistered) return;
  registerConversationWidgets([{ name: SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE, component: createScheduleOrderApprovalConversationWidget(readCurrentOptions) }]);
  isWidgetRegistered = true;
};
