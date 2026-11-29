import type { ReactNode } from "react";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { ToolStepRow } from "./ToolStepRow";
import { describeSubAgentCount } from "./trace-counts";
import { describeTraceModelName, readTraceMoment, readTraceRunResultText, readTraceSubAgentState, formatTraceClock, useTraceFormat, type TraceFormat } from "./trace-format";
import { describeTraceBackgroundJob, isTraceBackgroundJobLabel } from "./trace-labels";
import { readTraceStateLabel, TraceLink, useTraceDisclosure, useTraceNow } from "./trace-parts";
import type { TraceLinkComponent, TraceStepState, TraceSubAgent, TraceViewMode } from "./trace-types";
import agentStyles from "./trace-agents.module.scss";
import stepStyles from "./trace-steps.module.scss";

/** The parent waits for its sub-agents. */
export interface SubAgentWaiting {
  /** When the parent stops waiting (a server date-time); the row names the clock time. */
  deadlineAt?: string | null;
  /** What ends the wait, in words ("wakes when all are done"); the block has no words of its own for it. */
  wakeConditionText?: string | null;
}

export interface SubAgentStepGroupProps {
  subAgents: TraceSubAgent[];
  /** `verbose` opens the group and adds model, cost and tokens; `summary` renders nothing. Default `normal`. */
  viewMode?: TraceViewMode;
  /** Controls the group; without it the group keeps its own state (open in `verbose`). */
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  /** The sub-agent (its position) whose row starts open. Default: none. */
  defaultOpenSubAgentIndex?: number;
  /** What stands on the right of the group's head ("parallel"). */
  meta?: ReactNode;
  /** The parent waits for the sub-agents: a waiting row under the group. */
  waiting?: SubAgentWaiting | null;
  /** The route of a sub-agent's conversation. */
  buildChildConversationHref?: (childConversationId: number) => string | null;
  /** Opens a sub-agent's conversation, for a host without a route. */
  openChildConversation?: (childConversationId: number) => void;
  /** The trace of a sub-agent's conversation, shown inside its open row (the host loads it when the row opens). */
  renderChildTrace?: (childConversationId: number) => ReactNode;
  linkComponent?: TraceLinkComponent;
  formatCost?: (costInUsd: number) => string;
  isCompact?: boolean;
}

/** How long a sub-agent ran: its newest run from start to end, or to `now` while it runs; null before it started. */
const readSubAgentDurationMs = (subAgent: TraceSubAgent, now: number): number | null => {
  const runs = subAgent.runs ?? [];
  const newestRun = runs[runs.length - 1];
  const startedAt = readTraceMoment(newestRun?.startedAt);
  if (startedAt === null) return null;
  const finishedAt = readTraceMoment(newestRun?.finishedAt);
  return Math.max(0, (finishedAt ?? now) - startedAt);
};

/** The counts of a group's head: "3 sub-agents · 2 done · 1 running". */
export const describeSubAgentCounts = (subAgents: TraceSubAgent[], format: Pick<TraceFormat, "number">): string => {
  const countByState: Record<TraceStepState, number> = { running: 0, done: 0, failed: 0, waiting: 0, cancelled: 0 };
  for (const subAgent of subAgents) countByState[readTraceSubAgentState(subAgent)] += 1;
  const parts = [
    describeSubAgentCount(subAgents.length, format),
  ];
  if (countByState.done > 0) parts.push(translateText("%count% done", { count: format.number(countByState.done) }));
  if (countByState.running > 0) parts.push(translateText("%count% running", { count: format.number(countByState.running) }));
  if (countByState.waiting > 0) parts.push(translateText("%count% waiting", { count: format.number(countByState.waiting) }));
  if (countByState.failed > 0) parts.push(translateText("%count% failed", { count: format.number(countByState.failed) }));
  if (countByState.cancelled > 0) parts.push(translateText("%count% cancelled", { count: format.number(countByState.cancelled) }));
  return parts.join(" · ");
};

export interface SubAgentStepRowProps
  extends Pick<
    SubAgentStepGroupProps,
    "buildChildConversationHref" | "openChildConversation" | "renderChildTrace" | "linkComponent" | "formatCost" | "isCompact"
  > {
  subAgent: TraceSubAgent;
  /** `verbose` adds model, cost and tokens. Default `normal`. */
  viewMode?: TraceViewMode;
  defaultOpen?: boolean;
}

/**
 * One sub-agent as a row: its state, number and label, with its duration (and in the verbose view its model and
 * cost) on the right. Open, it shows the task, the result, the skills, the tokens, a link to its conversation and the
 * trace of that conversation when the host renders one.
 */
export const SubAgentStepRow = (props: SubAgentStepRowProps) => {
  const {
    subAgent,
    viewMode = "normal",
    defaultOpen = false,
    buildChildConversationHref,
    openChildConversation,
    renderChildTrace,
    linkComponent,
    formatCost,
    isCompact = false,
  } = props;
  const format = useTraceFormat();
  const state = readTraceSubAgentState(subAgent);
  const now = useTraceNow(state === "running");
  const isVerbose = viewMode === "verbose";
  const durationMs = readSubAgentDurationMs(subAgent, now);
  const runs = subAgent.runs ?? [];
  const newestRun = runs[runs.length - 1];
  const costInUsd = subAgent.costInUsd ?? newestRun?.costInUsd ?? null;
  const inputTokens = subAgent.inputTokens ?? newestRun?.inputTokens ?? null;
  const outputTokens = subAgent.outputTokens ?? newestRun?.outputTokens ?? null;
  const childConversationId = subAgent.childConversationId ?? null;
  const childConversationHref = childConversationId !== null ? (buildChildConversationHref?.(childConversationId) ?? null) : null;

  // The model as the catalog names it ("GPT-6 Luna"); the words read from the stored name only when the server sent none.
  const modelWords = subAgent.modelLabel || describeTraceModelName(subAgent.modelName);
  // A background job that runs a tool records no run time and no model cost: a "0 ms · 0.00 $" would read as a fact.
  const metaParts = [
    isVerbose && !isCompact ? modelWords : null,
    durationMs === null || (durationMs === 0 && state !== "running")
      ? null
      : state === "running"
        ? translateText("running %clock%", { clock: formatTraceClock(durationMs) })
        : format.duration(durationMs),
    isVerbose && costInUsd !== null && costInUsd > 0 ? (formatCost ?? format.cost)(costInUsd) : null,
  ].filter((part): part is string => part !== null);
  const isBackgroundJob = subAgent.taskKind === "toolRun" || isTraceBackgroundJobLabel(subAgent.taskText);
  const taskText = isBackgroundJob ? describeTraceBackgroundJob(subAgent.toolName ?? subAgent.taskText) : subAgent.taskText;
  const result = readTraceRunResultText(newestRun?.verdict);
  const failureReason = newestRun?.failureReason ?? null;

  return (
    <ToolStepRow
      state={state}
      showsStateInLead
      label={subAgent.number != null ? `#${subAgent.number} ${subAgent.label}` : subAgent.label}
      meta={metaParts.length > 0 ? metaParts.join(" · ") : undefined}
      defaultOpen={defaultOpen}
      isCompact={isCompact}
      testId="trace-sub-agent"
    >
      <div className={agentStyles.subAgentCard}>
        <dl className={agentStyles.facts}>
          {taskText ? (
            <>
              <dt className={agentStyles.factName}>{translateText("Task")}</dt>
              <dd className={agentStyles.factValue}>{taskText}</dd>
            </>
          ) : null}
          {isVerbose && (subAgent.modelName || subAgent.modelLabel) ? (
            <>
              <dt className={agentStyles.factName}>{translateText("Model")}</dt>
              <dd className={`${agentStyles.factValue} ${agentStyles.factStrong}`} title={subAgent.modelName ?? undefined}>
                {modelWords}
              </dd>
            </>
          ) : null}
          {(subAgent.skillNames ?? []).length > 0 ? (
            <>
              <dt className={agentStyles.factName}>{translateText("Skills")}</dt>
              <dd className={`${agentStyles.factValue} ${agentStyles.factStrong}`}>{(subAgent.skillNames ?? []).join(", ")}</dd>
            </>
          ) : null}
          <dt className={agentStyles.factName}>{translateText("Result")}</dt>
          <dd className={`${agentStyles.factValue} ${failureReason && !result ? agentStyles.factDanger : ""}`}>
            {result ?? failureReason ?? <span className={agentStyles.quiet}>{translateText("No result yet")}</span>}
          </dd>
          {isVerbose && (inputTokens !== null || outputTokens !== null) ? (
            <>
              <dt className={agentStyles.factName}>{translateText("Tokens")}</dt>
              <dd className={agentStyles.factValue}>
                {translateText("%input% in · %output% out", { input: format.count(inputTokens ?? 0), output: format.count(outputTokens ?? 0) })}
              </dd>
            </>
          ) : null}
        </dl>
        <div className={agentStyles.cardFoot}>
          {childConversationId !== null && (childConversationHref !== null || openChildConversation) ? (
            <TraceLink
              href={childConversationHref}
              onClick={childConversationHref === null && openChildConversation ? () => openChildConversation(childConversationId) : undefined}
              linkComponent={linkComponent}
            >
              <Icon name="external" pixelSize={13} />
              {translateText("Open conversation #%id%", { id: childConversationId })}
            </TraceLink>
          ) : null}
          {isVerbose && newestRun ? (
            <span className={agentStyles.quiet}>
              {translateText("Run %number% · %status%", { number: newestRun.runNumber ?? runs.length, status: readTraceStateLabel(state) })}
            </span>
          ) : null}
        </div>
        {childConversationId !== null && renderChildTrace ? (
          <div className={agentStyles.childTrace} data-testid="trace-sub-agent-child-trace">
            {renderChildTrace(childConversationId)}
          </div>
        ) : null}
      </div>
    </ToolStepRow>
  );
};

/**
 * The sub-agents of a delegation as a step group: a head "3 sub-agents · 2 done · 1 running" that folds one row per
 * sub-agent, and a waiting row while the parent waits for them. One sub-agent alone is its row without a head.
 */
export const SubAgentStepGroup = (props: SubAgentStepGroupProps) => {
  const {
    subAgents,
    viewMode = "normal",
    isOpen,
    defaultOpen,
    onOpenChange,
    defaultOpenSubAgentIndex,
    meta,
    waiting,
    isCompact = false,
    ...rowProps
  } = props;
  const format = useTraceFormat();
  const [shownIsOpen, toggle] = useTraceDisclosure(isOpen, defaultOpen ?? viewMode === "verbose", onOpenChange);
  if (viewMode === "summary" || subAgents.length === 0) return null;

  const rows = subAgents.map((subAgent, index) => (
    <SubAgentStepRow
      key={subAgent.childConversationId ?? `${subAgent.number ?? index}:${subAgent.label}`}
      subAgent={subAgent}
      viewMode={viewMode}
      defaultOpen={defaultOpenSubAgentIndex === index}
      isCompact={isCompact}
      {...rowProps}
    />
  ));
  const deadline = readTraceMoment(waiting?.deadlineAt);
  const waitingDetail = [
    deadline !== null ? translateText("Deadline %time%", { time: format.time(deadline) }) : null,
    waiting?.wakeConditionText ?? null,
  ].filter((part): part is string => part !== null && part !== "");
  const waitingRow = waiting ? (
    <ToolStepRow
      variant="waiting"
      iconSlot={<span className={`${stepStyles.spinner} ${stepStyles.spinnerWaiting}`} aria-hidden />}
      label={translateText("Waiting for the sub-agents")}
      target={waitingDetail.length > 0 ? waitingDetail.join(" · ") : undefined}
      targetKind="text"
      isCompact={isCompact}
      testId="trace-sub-agents-waiting"
    />
  ) : null;

  if (subAgents.length === 1) {
    return (
      <div className={stepStyles.steps} data-testid="trace-sub-agent-group">
        {rows}
        {waitingRow}
      </div>
    );
  }
  return (
    <div className={stepStyles.steps} data-testid="trace-sub-agent-group">
      <ToolStepRow
        icon="branch"
        variant="fold"
        label={describeSubAgentCounts(subAgents, format)}
        meta={meta}
        isOpen={shownIsOpen}
        onOpenChange={toggle}
        hasPlainBody
        isCompact={isCompact}
        testId="trace-sub-agent-group-head"
      >
        <div className={stepStyles.nest}>{rows}</div>
      </ToolStepRow>
      {waitingRow}
    </div>
  );
};
