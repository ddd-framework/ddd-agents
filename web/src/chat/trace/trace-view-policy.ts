import { CONVERSATION_TRACE_LEVELS, type ConversationTraceLevel, type ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import type { TraceViewMode } from "./trace-types";

/** The view mode that shows a trace level: Short ↔ RESULT, Normal ↔ STEPS, Verbose ↔ DEBUG. */
export const TRACE_VIEW_MODE_OF_LEVEL: Readonly<Record<ConversationTraceLevel, TraceViewMode>> = {
  RESULT: "summary",
  STEPS: "normal",
  DEBUG: "verbose",
};

/** The trace level a view mode reads. */
export const traceLevelOfViewMode = (viewMode: TraceViewMode): ConversationTraceLevel =>
  viewMode === "verbose" ? "DEBUG" : viewMode === "summary" ? "RESULT" : "STEPS";

/** The view modes a policy allows, Short first: every mode up to its maximum level. */
export const traceViewModesOfPolicy = (policy: ConversationTraceViewPolicy): TraceViewMode[] =>
  CONVERSATION_TRACE_LEVELS.slice(0, CONVERSATION_TRACE_LEVELS.indexOf(policy.maxDetailLevel) + 1).map(
    (level) => TRACE_VIEW_MODE_OF_LEVEL[level],
  );

/**
 * The view modes on offer: the policy's when the conversation carries one, else the former rule (Short and Normal, and
 * Verbose for a reader who may: `isVerboseAllowed`).
 */
export const resolveAllowedTraceViewModes = (
  policy: ConversationTraceViewPolicy | null | undefined,
  isVerboseAllowed = false,
): TraceViewMode[] =>
  policy ? traceViewModesOfPolicy(policy) : isVerboseAllowed ? ["summary", "normal", "verbose"] : ["summary", "normal"];

/** The mode shown: the chosen one while it is allowed, else the most detailed allowed one below it (never above). */
export const clampTraceViewMode = (viewMode: TraceViewMode, allowedViewModes: readonly TraceViewMode[]): TraceViewMode => {
  if (allowedViewModes.includes(viewMode)) return viewMode;
  const order: TraceViewMode[] = ["summary", "normal", "verbose"];
  const below = order.slice(0, order.indexOf(viewMode)).reverse().find((mode) => allowedViewModes.includes(mode));
  return below ?? allowedViewModes[0] ?? "summary";
};

/** The mode a reader starts in when they chose none: the policy's default level. */
export const defaultTraceViewModeOfPolicy = (policy: ConversationTraceViewPolicy): TraceViewMode =>
  TRACE_VIEW_MODE_OF_LEVEL[policy.defaultDetailLevel];
