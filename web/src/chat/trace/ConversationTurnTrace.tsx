import { useEffect, useMemo, useRef, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationTraceStep, ConversationTurnTrace as ConversationTurnTraceData } from "../../contract/conversation-trace";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { ConsentRequestCard } from "./ConsentRequestCard";
import { useIsReadOnlyTranscript } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { ConversationChildTrace } from "./ConversationChildTrace";
import { FileChangesSummary } from "./FileChangesSummary";
import { QueuedMessageChip } from "./QueuedMessageChip";
import { RunningBackgroundJobLines } from "./RunningBackgroundJobLines";
import { RunStatusLine } from "./RunStatusLine";
import { useRunningBackgroundJobs } from "./running-background-jobs-context";
import { buildTaskPlanItems } from "./StepKindDetails";
import { TaskPlanRow, type TaskPlanItem } from "./TaskPlanRow";
import { readTaskPlanCountsOfStep } from "./task-plan-counts";
import { MIN_SHOWN_TURN_DURATION_MS, selectVisibleTraceSteps, ToolStepGroup } from "./ToolStepGroup";
import { describeStepCount } from "./trace-counts";
import { useTraceFormat } from "./trace-format";
import { useAgentAdminSettings, type AgentAdminSettings } from "../parts/agent-admin-settings";
import type { TraceFileChange, TraceHostBindings, TraceViewMode } from "./trace-types";
import { TurnMetaLine } from "./TurnMetaLine";
import { TurnNotableLine } from "./TurnNotableLine";
import { useConversationTurnTrace } from "./use-conversation-trace";
import styles from "./trace-steps.module.scss";

/** The part of the conversation client the turn trace uses: the trace read, the stop and the stored diffs. */
export type ConversationTurnTraceClient = Pick<AgentsConversationClient, "getTurnTraces" | "stopTurn" | "getFileChangeDiff">;

/** A task plan whose items the host knows (the conversation's working state): shown while the turn runs. */
export interface ConversationTurnTracePlan {
  title?: string | null;
  items: TaskPlanItem[];
}

export interface ConversationTurnTraceProps {
  conversationId: number;
  /** The message that started the turn (`AgentChat`'s `TurnTrace` slot hands it over). */
  turnMessageId: number | string;
  /** live = the turn runs right now; done = it ended, or the message started none. */
  phase: "live" | "done";
  /** The chat is the compact side panel: narrow blocks, no side-by-side diff. */
  isCompact: boolean;
  /** The conversation client port: `getTurnTraces` feeds the trace, `stopTurn` the Stop button, `getFileChangeDiff` the full diffs. */
  client: ConversationTurnTraceClient;
  /** `summary` (Short), `normal` or `verbose`; verbose needs `isDebugAllowed`, else it reads as normal. */
  viewMode: TraceViewMode;
  /** The host's records, links, mounts and money. `loadFullDiff` and `renderChildTrace` default to the client's reads. */
  host?: TraceHostBindings;
  /** The reader may see the debug level (tool names, arguments, results, tokens, cost). Default false. */
  isDebugAllowed?: boolean;
  /** How often a running turn is read again. Default 1500 ms. */
  pollIntervalMs?: number;
  /** Opens what the model was sent at a call of this turn (verbose): the id of the turn's newest model call message. */
  onOpenContext?: (messageId: number) => void;
  /** The route of the turn in the host's analysis view (verbose); null for none. */
  buildAnalysisHref?: (conversationId: number, turnMessageId: number) => string | null;
  /** The task plan with its items, when the host has it; without it a running turn shows the plan's counts from the trace. */
  taskPlan?: ConversationTurnTracePlan | null;
  /** A value that changes with every new message of the conversation; default: read from the chat's store. */
  conversationRevision?: string | number | null;
  /**
   * The texts the assistant wrote between the steps of the turn, at their place in `normal` (and `verbose`). Default:
   * the option of the nearest `TraceStepRenderersProvider`, else false (the chat shows them as messages of their own).
   */
  showIntermediateText?: boolean;
  /** The words of the chip of a step that changes data; default the provider's, else the text key "changes data". */
  changedFilesLabel?: string;
  className?: string;
}

/** The newest model call of a turn that a stored message carries: what "What the model saw" opens. */
const findNewestModelCallMessageId = (steps: ConversationTraceStep[]): number | null => {
  for (let position = steps.length - 1; position >= 0; position -= 1) {
    const step = steps[position];
    if ((step.kind === "MODEL_CALL" || step.modelCall !== null) && step.messageId !== null) return step.messageId;
  }
  return null;
};

/** The server's words for the turn's model, from its newest model call of that model; null when no step names it. */
const findTurnModelLabel = (steps: ConversationTraceStep[], modelName: string | null | undefined): string | null => {
  if (!modelName) return null;
  for (let position = steps.length - 1; position >= 0; position -= 1) {
    const step = steps[position];
    if (step.modelCall?.modelName === modelName && step.modelLabel) return step.modelLabel;
  }
  return null;
};

/** The newest plan update of a turn. */
const findNewestTaskPlanStep = (steps: ConversationTraceStep[]): ConversationTraceStep | null => {
  for (let position = steps.length - 1; position >= 0; position -= 1) {
    if (steps[position].kind === "TASK_PLAN" && steps[position].taskPlanItemCount !== null) return steps[position];
  }
  return null;
};

/**
 * The steps the admin settings let the trace show: without `showToolCalls` no tool call, without `showDelegations` no
 * sub-agent. Every other step stays.
 */
const selectTraceStepsOfAdminSettings = (steps: ConversationTraceStep[], settings: Pick<AgentAdminSettings, "showToolCalls" | "showDelegations">): ConversationTraceStep[] =>
  settings.showToolCalls && settings.showDelegations
    ? steps
    : steps.filter((step) => (settings.showToolCalls || step.kind !== "TOOL_CALL") && (settings.showDelegations || step.kind !== "SUB_AGENT"));

/** The figures of a turn the admin settings let the meta line show: tokens and cost only when shown. */
const hideTotalsOfAdminSettings = (
  totals: ConversationTurnTraceData["totals"],
  settings: Pick<AgentAdminSettings, "showTokens" | "showCost">,
): ConversationTurnTraceData["totals"] => {
  if (settings.showTokens && settings.showCost) return totals;
  return {
    ...totals,
    ...(settings.showTokens ? {} : { inputTokens: null, outputTokens: null, cachedInputTokens: null, cachePercent: null, newestModelCallInputTokens: null }),
    ...(settings.showCost ? {} : { costInUsd: null }),
  };
};

/** What a running turn spent so far, summed over its model calls (the turn's own totals come with its end). */
const sumModelCalls = (turn: ConversationTurnTraceData): { tokens: number | null; costInUsd: number | null } => {
  let tokens: number | null = turn.totals.inputTokens !== null || turn.totals.outputTokens !== null ? (turn.totals.inputTokens ?? 0) + (turn.totals.outputTokens ?? 0) : null;
  let costInUsd = turn.totals.costInUsd;
  if (tokens === null || costInUsd === null) {
    let summedTokens = 0;
    let summedCost = 0;
    let hasTokens = false;
    let hasCost = false;
    for (const step of turn.steps) {
      if (step.kind !== "MODEL_CALL" || step.modelCall === null) continue;
      if (step.modelCall.inputTokens !== null || step.modelCall.outputTokens !== null) {
        summedTokens += (step.modelCall.inputTokens ?? 0) + (step.modelCall.outputTokens ?? 0);
        hasTokens = true;
      }
      if (step.modelCall.costInUsd !== null) {
        summedCost += step.modelCall.costInUsd;
        hasCost = true;
      }
    }
    if (tokens === null && hasTokens) tokens = summedTokens;
    if (costInUsd === null && hasCost) costInUsd = summedCost;
  }
  return { tokens, costInUsd };
};

/**
 * The trace of one turn in the chat, ready for `AgentChat`'s `TurnTrace` slot: it reads the turn through the
 * conversation's shared loader (the turns on screen share their requests), follows it while it runs and shows it by
 * the view mode. Short: one line "12 steps · 48 s" that opens the steps. Normal: the steps folded, each with its
 * narrated line, sub-agents with their own steps, commands and file edits. Verbose (debug readers): the steps open,
 * with tool names, thinking, arguments and results, the loaded skills and the turn's figures with the links to what
 * the model saw and to the analysis. While the turn runs: the status line with the clock and Stop, and the task plan.
 * A failed read renders nothing: the thread stays as it is. Under the newest turn of the chat (the context of the chat
 * controller names it) stand the lines of the conversation's background jobs whose end is not reported yet, each with
 * its own Stop — also once that turn has answered.
 */
export const ConversationTurnTrace = (props: ConversationTurnTraceProps) => {
  const runningBackgroundJobs = useRunningBackgroundJobs();
  const showsBackgroundJobLines =
    runningBackgroundJobs !== null &&
    runningBackgroundJobs.conversationId === props.conversationId &&
    runningBackgroundJobs.anchorTurnMessageId !== null &&
    String(runningBackgroundJobs.anchorTurnMessageId) === String(props.turnMessageId) &&
    runningBackgroundJobs.backgroundJobs.length > 0;
  return (
    <>
      <ConversationTurnTraceBody {...props} />
      {showsBackgroundJobLines ? (
        <RunningBackgroundJobLines
          backgroundJobs={runningBackgroundJobs.backgroundJobs}
          onStop={runningBackgroundJobs.stopBackgroundJob}
          onStopped={runningBackgroundJobs.refresh}
          isCompact={props.isCompact}
        />
      ) : null}
    </>
  );
};

/** The trace of one turn itself: its steps, its status line and plan while it runs, its consent card. */
const ConversationTurnTraceBody = (props: ConversationTurnTraceProps) => {
  const {
    conversationId,
    turnMessageId,
    phase,
    isCompact,
    client,
    viewMode,
    host,
    isDebugAllowed = false,
    pollIntervalMs,
    buildAnalysisHref,
    taskPlan,
    conversationRevision,
    showIntermediateText,
    changedFilesLabel,
    className,
  } = props;
  const format = useTraceFormat();
  const adminSettings = useAgentAdminSettings();
  // a reader who may only read the conversation (or a read-only transcript) gets no Stop
  const isReadOnlyTranscript = useIsReadOnlyTranscript();
  const onOpenContext = adminSettings.showRequestSnapshot ? props.onOpenContext : undefined;
  const isLive = phase === "live";
  const shownViewMode: TraceViewMode = viewMode === "verbose" && !isDebugAllowed ? "normal" : viewMode;
  const isVerbose = shownViewMode === "verbose";
  const numericTurnMessageId = typeof turnMessageId === "number" && Number.isFinite(turnMessageId) ? turnMessageId : null;
  const { turn, refresh } = useConversationTurnTrace({
    client,
    conversationId,
    turnMessageId: numericTurnMessageId,
    level: isVerbose ? "DEBUG" : "STEPS",
    isLive,
    pollIntervalMs,
    conversationRevision,
  });

  // Short opens to the steps on a click; another turn or another mode starts closed again.
  const [isSummaryOpened, setIsSummaryOpened] = useState(false);
  useEffect(() => setIsSummaryOpened(false), [viewMode, numericTurnMessageId]);
  // The clock of a turn whose trace is not read yet ticks from the moment the turn was first seen running.
  const firstSeenLiveAt = useRef<number | null>(null);
  if (isLive && firstSeenLiveAt.current === null) firstSeenLiveAt.current = Date.now();
  if (!isLive) firstSeenLiveAt.current = null;
  // A stop that was accepted keeps the line at "Stopping…" until the turn ends.
  const [isStopping, setIsStopping] = useState(false);
  useEffect(() => {
    if (!isLive) setIsStopping(false);
  }, [isLive]);

  const { getFileChangeDiff, getTurnTraces, stopTurn } = client;
  const boundHost = useMemo<TraceHostBindings>(() => {
    const loadFullDiffOfClient = getFileChangeDiff
      ? async (fileChange: TraceFileChange): Promise<string> => {
          if (fileChange.id == null) return fileChange.diffPreview ?? "";
          return (await getFileChangeDiff(fileChange.id)).diff;
        }
      : undefined;
    return {
      ...host,
      // the admin settings may hide what the model was sent
      openModelCallContext: adminSettings.showRequestSnapshot ? (host?.openModelCallContext ?? onOpenContext) : undefined,
      loadFullDiff: host?.loadFullDiff ?? loadFullDiffOfClient,
      renderChildTrace:
        host?.renderChildTrace ??
        ((childConversationId: number) => (
          <ConversationChildTrace
            client={{ getTurnTraces }}
            conversationId={childConversationId}
            viewMode={shownViewMode}
            host={host}
            isCompact={isCompact}
            pollIntervalMs={pollIntervalMs}
          />
        )),
    };
  }, [host, onOpenContext, adminSettings.showRequestSnapshot, getFileChangeDiff, getTurnTraces, shownViewMode, isCompact, pollIntervalMs]);

  if (turn === null && !isLive) return null;

  const steps = selectTraceStepsOfAdminSettings(turn?.steps ?? [], adminSettings);
  const totals = turn === null ? null : hideTotalsOfAdminSettings(turn.totals, adminSettings);
  const readerSteps = selectVisibleTraceSteps(steps, "normal");
  const handleStop = stopTurn && !isReadOnlyTranscript
    ? async () => {
        try {
          const turnStop = await stopTurn(conversationId);
          setIsStopping(turnStop.isStopped);
          refresh();
        } catch {
          // The stop was not accepted: the button is there again and the turn runs on.
          setIsStopping(false);
        }
      }
    : undefined;

  const spentOfCalls = turn !== null && isVerbose ? sumModelCalls(turn) : { tokens: null, costInUsd: null };
  const spent = {
    tokens: adminSettings.showTokens ? spentOfCalls.tokens : null,
    costInUsd: adminSettings.showCost ? spentOfCalls.costInUsd : null,
  };
  const statusLine = isLive ? (
    <RunStatusLine
      startedAt={turn?.startedAt ?? firstSeenLiveAt.current}
      viewMode={shownViewMode}
      tokens={spent.tokens}
      costInUsd={spent.costInUsd}
      formatCost={boundHost.formatCost}
      onStop={handleStop}
      isStopping={isStopping}
    />
  ) : null;

  const newestPlanStep = isLive ? findNewestTaskPlanStep(steps) : null;
  const planRow = !isLive ? null : taskPlan && taskPlan.items.length > 0 ? (
    <TaskPlanRow title={taskPlan.title} items={taskPlan.items} defaultOpen={!isCompact} />
  ) : newestPlanStep !== null ? (
    <TaskPlanRow
      title={newestPlanStep.taskPlanTitle}
      // The items of the plan when the trace names them, else the head with its counts.
      items={buildTaskPlanItems(newestPlanStep.taskPlanItems)}
      defaultOpen={!isCompact}
      totalCount={newestPlanStep.taskPlanItemCount}
      doneCount={readTaskPlanCountsOfStep(newestPlanStep).done}
    />
  ) : null;

  // The tool calls the finished turn holds for the owner's approval: a card to answer them (the live chat only).
  const consentCalls = !isLive
    ? steps
        .filter((step) => step.isHeldForConsent)
        .map((step) => ({ title: step.toolNameInWords || step.toolName || translateText("Action"), line: step.line ?? null }))
    : [];
  const consentCard =
    consentCalls.length > 0 && numericTurnMessageId !== null ? (
      <ConsentRequestCard conversationId={conversationId} turnMessageId={numericTurnMessageId} calls={consentCalls} isCompact={isCompact} />
    ) : null;

  // The round's notable issues (from STEPS on; RESULT reduces the summary to none), once the round is over.
  const notableLine =
    !isLive && turn !== null ? <TurnNotableLine issues={turn.summary?.notableIssues} formatDuration={format.duration} formatNumber={format.number} locale={format.locale} /> : null;

  // Short: nothing of a turn without steps; one line that opens the steps of a turn with some.
  if (shownViewMode === "summary" && !isSummaryOpened) {
    if (isLive) {
      return (
        <div className={classNames(styles.turnTrace, isCompact && styles.turnTraceCompact, className)} data-testid="conversation-turn-trace" data-view-mode="summary" data-phase={phase}>
          {statusLine}
        </div>
      );
    }
    if (readerSteps.length === 0) return null;
    const summaryParts = [
      describeStepCount(readerSteps.length, format),
      totals?.durationMs != null && totals.durationMs >= MIN_SHOWN_TURN_DURATION_MS ? format.duration(totals.durationMs) : null,
    ].filter((part): part is string => part !== null);
    return (
      <div className={classNames(styles.turnTrace, isCompact && styles.turnTraceCompact, className)} data-testid="conversation-turn-trace" data-view-mode="summary" data-phase={phase}>
        <button
          type="button"
          className={styles.summaryChip}
          aria-expanded={false}
          title={translateText("Show the steps")}
          onClick={() => setIsSummaryOpened(true)}
          data-testid="trace-summary-chip"
        >
          <Icon name="steps" pixelSize={13} />
          {summaryParts.join(" · ")}
        </button>
        {notableLine}
        {consentCard}
      </div>
    );
  }

  const groupViewMode: TraceViewMode = shownViewMode === "summary" ? "normal" : shownViewMode;
  const newestModelCallMessageId = isVerbose ? findNewestModelCallMessageId(steps) : null;
  const analysisHref = isVerbose && numericTurnMessageId !== null ? (buildAnalysisHref?.(conversationId, numericTurnMessageId) ?? null) : null;
  const metaLine =
    isVerbose && totals !== null && !isLive ? (
      <TurnMetaLine
        {...totals}
        modelLabel={findTurnModelLabel(steps, totals.modelName)}
        onOpenContext={onOpenContext && newestModelCallMessageId !== null ? () => onOpenContext(newestModelCallMessageId) : undefined}
        analysisHref={analysisHref}
        linkComponent={boundHost.linkComponent}
        formatCost={boundHost.formatCost}
        isCompact={isCompact}
      />
    ) : null;
  // Owner messages that came in while this turn ran and that it took up: a quiet line each once the turn is over (the
  // thread shows them as plain messages; while the turn runs the controller marks them as queued).
  const queuedMessagesTakenUp =
    !isLive && turn !== null && shownViewMode !== "summary"
      ? (turn.queuedMessages ?? []).filter((message) => message.handledInTurnNumber == null || message.handledInTurnNumber === turn.turnNumber)
      : [];
  const hasGroup = selectVisibleTraceSteps(steps, groupViewMode).length > 0 || isLive || metaLine !== null;
  if (!hasGroup) return consentCard;

  return (
    <div
      className={classNames(styles.turnTrace, styles.anchor, isCompact && styles.turnTraceCompact, className)}
      data-testid="conversation-turn-trace"
      data-view-mode={shownViewMode}
      data-phase={phase}
      data-trace-turn-number={turn?.turnNumber ?? undefined}
    >
      {planRow}
      <ToolStepGroup
        // The fold starts over when the turn ends: open while it runs, then as the mode says (closed in normal).
        key={isLive ? "live" : "done"}
        steps={steps}
        viewMode={groupViewMode}
        durationMs={isLive ? null : totals?.durationMs}
        // The status line below says that the turn runs: the group's head stays calm and only stands open.
        defaultOpen={isLive || shownViewMode === "summary" ? true : undefined}
        summary={
          totals !== null && (totals.commandCount > 0 || totals.fileCount > 0 || totals.linesAdded > 0 || totals.linesRemoved > 0) ? (
            <FileChangesSummary commandCount={totals.commandCount} fileCount={totals.fileCount} linesAdded={totals.linesAdded} linesRemoved={totals.linesRemoved} />
          ) : undefined
        }
        metaLine={metaLine}
        host={boundHost}
        conversationId={conversationId}
        isCompact={isCompact}
        showIntermediateText={showIntermediateText}
        changedFilesLabel={changedFilesLabel}
      />
      {queuedMessagesTakenUp.map((message) => (
        <QueuedMessageChip key={message.messageId ?? message.text} text={message.text} wasTakenUp isCompact={isCompact} />
      ))}
      {notableLine}
      {consentCard}
      {statusLine}
    </div>
  );
};
