import type { ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import { traceViewModesOfPolicy } from "../trace/trace-view-policy";

/**
 * Whether the reader may see the agent's debug parts of the chat (the context fill ring, what the model saw, the
 * context tab of the side pane): the same rule as the Verbose view of the trace, the conversation's `traceViewPolicy`
 * allows the DEBUG level (`AgentTraceViewPolicyService` on the server). No policy: no debug parts.
 */
export const canSeeAgentDebugPartsOfPolicy = (policy: ConversationTraceViewPolicy | null | undefined): boolean =>
  policy != null && traceViewModesOfPolicy(policy).includes("verbose");

/**
 * The gate of a debug part: the host's answer when it gives one (`canSeeAgentDebugParts`), else the rule of the
 * conversation's trace view policy. Neither: refused.
 */
export const resolveCanSeeAgentDebugParts = (
  canSeeAgentDebugParts: boolean | undefined,
  traceViewPolicy: ConversationTraceViewPolicy | null | undefined,
): boolean => canSeeAgentDebugParts ?? canSeeAgentDebugPartsOfPolicy(traceViewPolicy);
