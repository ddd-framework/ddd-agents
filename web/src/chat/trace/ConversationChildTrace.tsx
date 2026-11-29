import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import type { ConversationTraceClient } from "./conversation-trace-loader";
import { selectVisibleTraceSteps, TraceStepRow } from "./ToolStepGroup";
import type { TraceHostBindings, TraceViewMode } from "./trace-types";
import { useConversationTraces } from "./use-conversation-trace";
import agentStyles from "./trace-agents.module.scss";
import stepStyles from "./trace-steps.module.scss";

export interface ConversationChildTraceProps {
  /** The conversation client; the server lets a reader of a conversation read the traces of its sub-agents. */
  client: ConversationTraceClient;
  /** The conversation of the sub-agent. */
  conversationId: number;
  /** `verbose` reads the debug level and shows tool names and details. Default `normal`. */
  viewMode?: TraceViewMode;
  host?: TraceHostBindings;
  isCompact?: boolean;
  pollIntervalMs?: number;
}

/**
 * The steps of a sub-agent's conversation, shown inside its open row: read when the row opens (through the shared
 * loader of that conversation), followed while the sub-agent runs. A failed read shows nothing.
 */
export const ConversationChildTrace = (props: ConversationChildTraceProps) => {
  const { client, conversationId, viewMode = "normal", host, isCompact = false, pollIntervalMs } = props;
  const state = useConversationTraces({
    client,
    conversationId,
    level: viewMode === "verbose" ? "DEBUG" : "STEPS",
    followsWhileLive: true,
    pollIntervalMs,
  });
  if (state.status === "idle" || state.status === "loading") {
    return <div className={agentStyles.quiet}>{translateText("Loading the steps…")}</div>;
  }
  if (state.status === "failed") return null;
  const rows = state.turns.flatMap((turn) =>
    selectVisibleTraceSteps(turn.steps, viewMode === "summary" ? "normal" : viewMode).map((step) => ({ key: `${turn.turnNumber}:${step.key}`, step })),
  );
  // A run that has ended without a step to show (a job that only ran one tool) says so; a live one may still get some.
  if (rows.length === 0) {
    return <div className={agentStyles.quiet}>{state.isRunLive ? translateText("No steps so far.") : translateText("This run recorded no steps.")}</div>;
  }
  return (
    <div className={classNames(stepStyles.steps, isCompact && stepStyles.compact)} data-testid="trace-child-steps">
      {rows.map((row) => (
        <TraceStepRow
          key={row.key}
          step={row.step}
          viewMode={viewMode === "summary" ? "normal" : viewMode}
          host={host}
          conversationId={conversationId}
          isCompact={isCompact}
        />
      ))}
    </div>
  );
};
