import { Fragment, type ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { EntityChip } from "./EntityChip";
import { FileEditBlock } from "./FileEditBlock";
import {
  BackgroundJobFacts,
  CompactionDetail,
  DecisionDetail,
  describeTraceCompaction,
  describeTraceDecision,
  describeTraceDecisionStatus,
  readTraceDecisionStatusClassName,
  SignalDetail,
  SkillLoadDetail,
  StepFactsLine,
  TaskPlanStepDetail,
  WidgetDetail,
} from "./StepKindDetails";
import { SubAgentStepGroup, SubAgentStepRow } from "./SubAgentStepGroup";
import { TerminalBlock } from "./TerminalBlock";
import { ThinkingBlock } from "./ThinkingBlock";
import { ToolStepDetail } from "./ToolStepDetail";
import { ToolStepRow } from "./ToolStepRow";
import { readTaskPlanCountsOfStep } from "./task-plan-counts";
import { describeFileCount, describeStepCount } from "./trace-counts";
import { describeTraceModelName, readTraceStepIcon, readTraceStepState, useTraceFormat, type TraceFormat } from "./trace-format";
import { describeTraceDecisionSummary, describeTraceDetachedCallLine, describeTraceSignal, describeTraceSignalText } from "./trace-labels";
import { TraceLink } from "./trace-parts";
import { findTraceStepRenderer, useTraceStepRenderers, type TraceStepRenderer } from "./trace-step-renderers";
import type { TraceHostBindings, TraceStep, TraceStepKind, TraceViewMode } from "./trace-types";
import styles from "./trace-steps.module.scss";

/** The kinds only the verbose view shows: what the model did between the steps an owner reads. */
const VERBOSE_ONLY_KINDS: readonly TraceStepKind[] = ["THINKING", "MODEL_CALL", "COMPACTION", "SIGNAL", "DECISION"];

/** The steps a view mode shows: all of them in `verbose`, the ones an owner reads in `normal`, none in `summary`. */
export const selectVisibleTraceSteps = (steps: TraceStep[], viewMode: TraceViewMode): TraceStep[] => {
  if (viewMode === "summary") return [];
  if (viewMode === "verbose") return steps;
  return steps.filter((step) => !VERBOSE_ONLY_KINDS.includes(step.kind));
};

/** The words of a step that has no narrated line and no tool name in words. */
const describeStepKind = (step: TraceStep): string => {
  switch (step.kind) {
    case "THINKING":
      return translateText("Thought");
    case "MODEL_CALL":
      return translateText("Model call");
    case "SKILL_LOAD":
      return translateText("Loaded skills");
    case "SUB_AGENT":
      return translateText("Sub-agent");
    case "WIDGET":
      return translateText("Showed a widget");
    case "COMPACTION":
      return translateText("Compacted the conversation");
    case "SIGNAL":
      return translateText("Signal");
    case "DECISION":
      return translateText("Decision");
    case "TASK_PLAN":
      return translateText("Updated the plan");
    case "ERROR":
      return translateText("Error");
    default:
      break;
  }
  if (step.terminal) return translateText("Ran a command");
  if ((step.fileChanges ?? []).length > 0) return translateText("Changed files");
  return translateText("Used a tool");
};

/** The object of a step in monospaced text: its command, its file, the skills it loaded, the widget it showed. */
const readStepTarget = (step: TraceStep, format: TraceFormat): string | null => {
  if (step.terminal?.command) return step.terminal.command;
  const fileChanges = step.fileChanges ?? [];
  if (fileChanges.length === 1) return fileChanges[0].path;
  if (fileChanges.length > 1) return describeFileCount(fileChanges.length, format);
  if (step.kind === "SKILL_LOAD" && (step.loadedSkillNames ?? []).length > 0) return (step.loadedSkillNames ?? []).join(", ");
  if (step.kind === "SKILL_LOAD" && (step.skillLoad?.skills ?? []).length > 0) return (step.skillLoad?.skills ?? []).map((skill) => skill.name).join(", ");
  if (step.kind === "MODEL_CALL" && (step.modelCall?.toolNames ?? []).length > 0) return `→ ${(step.modelCall?.toolNames ?? []).join(", ")}`;
  if (step.kind === "WIDGET" && (step.widget?.type ?? step.widgetType)) return step.widget?.type ?? step.widgetType ?? null;
  if (step.kind === "TASK_PLAN" && step.taskPlanTitle) return step.taskPlanTitle;
  return null;
};

export interface TraceStepRowProps {
  step: TraceStep;
  /** `verbose` leads with the tool's name and opens to arguments, result and the model call's facts. Default `normal`. */
  viewMode?: TraceViewMode;
  host?: TraceHostBindings;
  /** The conversation of the step, for the host's routes that need it (the sandbox of a changed file). */
  conversationId?: number | null;
  isCompact?: boolean;
  defaultOpen?: boolean;
  /** The words of the chip of a step that changes data (`StepFactsLine`); default the text key "changes data". */
  changedFilesLabel?: string;
}

/** The first line of a text, for a row. */
const readFirstLine = (text: string | null | undefined): string | null => {
  const firstLine = (text ?? "").split("\n").find((line) => line.trim() !== "");
  return firstLine ? firstLine.trim() : null;
};

/**
 * One step of a turn as its row: the narrated line in the normal view, the tool's name with its object in the verbose
 * view; the chips of the records it names; its duration and the lines it changed on the right. Every row opens: to
 * the terminal and the file edits, to the plain facts of the step in the normal view, and in the verbose view to the
 * arguments and the result of a call, the facts of a model call with the link to its context, what a decision was
 * sent and answered, what a compaction folded, the text of a signal, the payload of a widget and the loaded skills.
 */
export const TraceStepRow = (props: TraceStepRowProps) => {
  const { step, viewMode = "normal", host, conversationId = null, isCompact = false, defaultOpen } = props;
  const traceOptions = useTraceStepRenderers();
  const changedFilesLabel = props.changedFilesLabel ?? traceOptions.changedFilesLabel;
  const format = useTraceFormat();
  const isVerbose = viewMode === "verbose";
  const state = readTraceStepState(step);

  if (step.kind === "THINKING") {
    return (
      <ThinkingBlock
        durationMs={step.durationMs}
        reasoningTokens={step.modelCall?.reasoningTokens}
        summary={step.thinkingSummary}
        isRunning={state === "running"}
        isCompact={isCompact}
      />
    );
  }
  // A model call whose provider returned its thinking readable (the debug level reads the call as MODEL_CALL): the
  // thinking row comes first, as at the level of steps, then the facts of the call.
  if (step.kind === "MODEL_CALL" && step.thinkingSummary) {
    return (
      <>
        <ThinkingBlock
          durationMs={null}
          reasoningTokens={step.modelCall?.reasoningTokens}
          summary={step.thinkingSummary}
          isCompact={isCompact}
        />
        <TraceStepRow {...props} step={{ ...step, thinkingSummary: null }} />
      </>
    );
  }
  if (step.kind === "SUB_AGENT" && step.subAgent) {
    return (
      <SubAgentStepRow
        subAgent={step.subAgent}
        viewMode={viewMode}
        defaultOpen={defaultOpen}
        isCompact={isCompact}
        buildChildConversationHref={host?.buildChildConversationHref}
        openChildConversation={host?.openChildConversation}
        renderChildTrace={host?.renderChildTrace}
        linkComponent={host?.linkComponent}
        formatCost={host?.formatCost}
      />
    );
  }

  // A call whose work still runs in the background: its narrated line was written from the detach answer and reads as
  // done; until the job's end is reported the line says that it runs on.
  const narratedLine = (step.kind === "TOOL_CALL" ? describeTraceDetachedCallLine(step.backgroundJob, step.terminal != null) : null) ?? (step.line || null);
  const words = step.toolNameInWords || null;
  const target = readStepTarget(step, format);
  const fileChanges = step.fileChanges ?? [];
  const linesAdded = fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesAdded ?? 0), 0);
  const linesRemoved = fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesRemoved ?? 0), 0);

  // Verbose leads with the name the model called; normal with the sentence the owner read.
  // A decision, a compaction and a signal are named by what they are; their line says what came of them.
  const decision = step.kind === "DECISION" ? (step.decision ?? null) : null;
  const compaction = step.kind === "COMPACTION" ? (step.compaction ?? null) : null;
  const signal = step.kind === "SIGNAL" ? (step.signal ?? null) : null;
  const isNamedByKind = step.kind === "DECISION" || step.kind === "COMPACTION" || step.kind === "SIGNAL" || (step.kind === "SKILL_LOAD" && !step.toolName);
  const kindName =
    decision !== null
      ? (describeTraceDecision(decision) ?? describeStepKind(step))
      : signal !== null && (signal.kind || signal.source)
        ? `${describeStepKind(step)} · ${describeTraceSignal(signal.kind, signal.source)}`
        : describeStepKind(step);
  const kindOutcome =
    decision !== null
      ? (describeTraceDecisionSummary(decision.resultSummary) ?? decision.resultSummary ?? decision.subject ?? null)
      : compaction !== null
        ? (describeTraceCompaction(compaction, format) ?? narratedLine)
        : signal !== null
          ? (describeTraceSignalText(signal.text) ?? readFirstLine(signal.text) ?? narratedLine)
          : step.kind === "SKILL_LOAD"
            ? null
            : narratedLine;
  const verboseName = isNamedByKind
    ? kindName
    : step.kind === "MODEL_CALL"
      ? (step.modelLabel ?? describeTraceModelName(step.modelCall?.modelName))
      : (step.toolName ?? null);
  const label = isVerbose || isNamedByKind ? (verboseName ?? narratedLine ?? words ?? describeStepKind(step)) : (narratedLine ?? words ?? describeStepKind(step));
  const isSentence = !isVerbose && !isNamedByKind && narratedLine !== null;
  // The object beside the label: the command or the file; in the verbose view else the narrated line, for a step
  // named by its kind what came of it, and for an error its text. A sentence is set as text, not as code.
  const sentenceTarget =
    step.kind === "ERROR" ? (step.errorText ?? null) : isNamedByKind ? kindOutcome : isVerbose && verboseName !== null ? narratedLine : null;
  const codeTarget = isSentence && !isVerbose ? null : target;
  const shownTarget = codeTarget ?? sentenceTarget;

  const chips = (step.entityReferences ?? [])
    .map((reference) => {
      const description = host?.describeEntity?.(reference) ?? null;
      if (description === null) return null;
      return (
        <EntityChip
          key={`${reference.argumentName}:${reference.id}`}
          label={description.label}
          icon={description.icon}
          href={description.href}
          argumentName={reference.argumentName}
          id={reference.id}
          buildEntityHref={host?.buildEntityHref}
          linkComponent={host?.linkComponent}
        />
      );
    })
    .filter((chip) => chip !== null);

  const metaParts: ReactNode[] = [];
  // a step stored for the owner's click waits too; its widget holds the buttons
  const isWaitingForOwner = step.isHeldForConsent === true || step.isAwaitingOwnerClick === true;
  if (isWaitingForOwner) {
    metaParts.push(
      <span key="consent" className={classNames(styles.badge, styles.badgeWarning)}>
        {translateText("waits for approval")}
      </span>,
    );
  }
  // a call held for the owner's approval has not run yet by design: its "waits for approval" says it all
  if (!isWaitingForOwner && (step.isRefused || (step.status ?? "").toUpperCase() === "REFUSED")) {
    metaParts.push(
      <span key="refused" className={styles.badge}>
        {translateText("not run")}
      </span>,
    );
  }
  const decisionStatusWords = decision !== null ? describeTraceDecisionStatus(decision.status ?? step.status) : null;
  if (decisionStatusWords !== null) {
    metaParts.push(
      <span key="decision-status" className={readTraceDecisionStatusClassName(decision?.status ?? step.status)}>
        {decisionStatusWords}
      </span>,
    );
  }
  if (step.kind === "TASK_PLAN" && step.taskPlanItemCount != null) {
    metaParts.push(
      <span key="plan">
        {translateText("%done% of %total%", {
          done: readTaskPlanCountsOfStep(step).done,
          total: step.taskPlanItemCount,
        })}
      </span>,
    );
  }
  // the row the platform wrote with the result of a detached call: no call of the model, the job's result
  if (step.kind === "TOOL_CALL" && step.resultOfBackgroundJobId != null) {
    metaParts.push(
      <span key="job-result" className={styles.badge} data-testid="trace-step-job-result">
        {translateText("Result of job #%number%", { number: step.resultOfBackgroundJobId })}
      </span>,
    );
  }
  if (linesAdded > 0 || linesRemoved > 0) {
    metaParts.push(
      <span key="lines">
        <span className={styles.added}>+{format.number(linesAdded)}</span> <span className={styles.removed}>−{format.number(linesRemoved)}</span>
      </span>,
    );
  }
  if (isVerbose && step.kind === "MODEL_CALL" && step.modelCall?.costInUsd != null) {
    metaParts.push(<span key="cost">{(host?.formatCost ?? format.cost)(step.modelCall.costInUsd)}</span>);
  }
  for (const hostMeta of host?.renderStepMeta?.(step, viewMode) ?? []) metaParts.push(hostMeta);
  if (step.durationMs != null && state !== "running") metaParts.push(<span key="duration">{format.duration(step.durationMs)}</span>);

  const stepExtras = host?.renderStepExtras?.(step, viewMode) ?? null;
  const hasStepExtras = stepExtras !== null && stepExtras !== false;
  const taskPlanItems = step.kind === "TASK_PLAN" ? (step.taskPlanItems ?? []) : [];
  const widget = step.kind === "WIDGET" ? (step.widget ?? null) : null;
  const skillLoad = step.skillLoad ?? null;
  // The context of a model call is read by the message the server names for it, else by the step's own message.
  const contextMessageId = step.kind === "MODEL_CALL" ? (step.modelCall?.contextMessageId ?? step.messageId ?? null) : null;
  const openModelCallContext = host?.openModelCallContext;
  const hasToolFacts =
    Boolean(step.argumentsJson) ||
    Boolean(step.result) ||
    step.modelCall != null ||
    step.backgroundJob != null ||
    (step.loadedSkills ?? []).length > 0 ||
    ((step.loadedSkillNames ?? []).length > 0 && step.kind !== "SKILL_LOAD" && skillLoad === null);
  // What the verbose view adds below the terminal and the file edits; the normal view shows the step's plain facts.
  const verboseDetail = !isVerbose ? null : (
    <>
      {decision !== null ? <DecisionDetail decision={decision} /> : null}
      {compaction !== null ? <CompactionDetail compaction={compaction} /> : null}
      {signal !== null ? <SignalDetail signal={signal} /> : null}
      {widget !== null ? <WidgetDetail widget={widget} /> : null}
      {skillLoad !== null ? <SkillLoadDetail skillLoad={skillLoad} /> : null}
      {hasToolFacts || step.errorText ? (
        <ToolStepDetail
          argumentsJson={step.argumentsJson}
          isArgumentsCut={step.isArgumentsCut}
          result={step.terminal ? null : step.result}
          resultChars={step.resultChars}
          isResultCut={step.isResultCut}
          errorText={step.errorText}
          loadedSkillNames={step.kind === "SKILL_LOAD" || skillLoad !== null ? [] : step.loadedSkillNames}
          loadedSkills={step.loadedSkills}
          modelCall={step.modelCall}
          modelLabel={step.modelLabel}
          durationMs={step.modelCall ? step.durationMs : null}
          formatCost={host?.formatCost}
          toolSkillNames={step.toolSkillNames}
          onOpenContext={openModelCallContext && contextMessageId !== null ? () => openModelCallContext(contextMessageId) : undefined}
        >
          {/* the job the call started: the verbose view replaces the plain facts, so its pills come here (otherwise
              the verbose view showed no job at the step) */}
          {step.backgroundJob ? (
            <div className={styles.facts} data-testid="trace-step-background-job-facts">
              <BackgroundJobFacts backgroundJob={step.backgroundJob} />
            </div>
          ) : null}
        </ToolStepDetail>
      ) : null}
    </>
  );
  const hasVerboseDetail =
    isVerbose && (decision !== null || compaction !== null || signal !== null || widget !== null || skillLoad !== null || hasToolFacts || Boolean(step.errorText));
  const hasPlainFacts =
    Boolean(step.toolNameInWords || step.toolName) || step.durationMs != null || Boolean(step.startedAt) || (step.toolSkillNames ?? []).length > 0;
  // A row without anything of its own to show still opens, to the plain facts of the step.
  const showsPlainFacts = !hasVerboseDetail && hasPlainFacts;
  const showsWidgetWords = !isVerbose && widget !== null && Boolean(widget.title || widget.summary);
  const hasDetail =
    step.terminal != null ||
    fileChanges.length > 0 ||
    taskPlanItems.length > 0 ||
    hasVerboseDetail ||
    Boolean(step.errorText) ||
    showsWidgetWords ||
    showsPlainFacts ||
    hasStepExtras;
  const sandboxHrefOf = (path: string, fileChangeId: number | null | undefined): string | null =>
    conversationId === null ? null : (host?.buildSandboxHref?.(conversationId, fileChangeId != null ? { path, fileChangeId } : { path }) ?? null);

  // the host's line under the closed row (a run at its step), shown whether the row is open or not
  const stepFooter = host?.renderStepFooter?.(step, viewMode) ?? null;
  const row = (
    <ToolStepRow
      icon={host?.resolveToolIcon?.(step) ?? readTraceStepIcon(step)}
      state={state}
      label={label}
      labelWeight={isSentence ? "regular" : "strong"}
      target={shownTarget ?? undefined}
      targetKind={codeTarget === null ? "text" : "code"}
      chips={chips.length > 0 ? chips : undefined}
      deliveredThroughCallTool={isVerbose && step.deliveredThroughCallTool === true}
      meta={metaParts.length > 0 ? metaParts : undefined}
      variant={state === "waiting" ? "waiting" : "step"}
      defaultOpen={defaultOpen}
      isCompact={isCompact}
      className={step.kind === "TOOL_CALL" && step.resultOfBackgroundJobId != null ? styles.rowWrapsMeta : undefined}
      testId="trace-step"
      anchorId={step.stepId ?? null}
    >
      {hasDetail ? (
        <>
          {step.terminal ? <TerminalBlock {...step.terminal} isRunning={state === "running"} isNarrow={isCompact} /> : null}
          {fileChanges.map((fileChange, index) => (
            <FileEditBlock
              key={`${fileChange.id ?? index}:${fileChange.path}`}
              fileChange={fileChange}
              describeMount={host?.describeMount}
              onLoadFullDiff={host?.loadFullDiff}
              onOpenInViewer={(host?.canOpenFileInViewer?.(fileChange) ?? true) ? host?.openFileInViewer : undefined}
              thumbnail={host?.renderFileThumbnail?.(fileChange)}
              sandboxHref={sandboxHrefOf(fileChange.path, fileChange.id)}
              linkComponent={host?.linkComponent}
              isNarrow={isCompact}
              maxLines={isCompact ? undefined : 24}
            />
          ))}
          {taskPlanItems.length > 0 ? <TaskPlanStepDetail title={step.taskPlanTitle} items={taskPlanItems} /> : null}
          {verboseDetail}
          {!isVerbose && step.errorText ? (
            <div className={classNames(styles.badge, styles.badgeDanger)} style={{ height: "auto", whiteSpace: "normal", padding: "4px 10px", borderRadius: 8 }}>
              {step.errorText}
            </div>
          ) : null}
          {showsWidgetWords ? (
            <div className={styles.detail}>
              {widget?.title ? <div className={styles.detailText}>{widget.title}</div> : null}
              {widget?.summary ? <div className={styles.detailQuiet}>{widget.summary}</div> : null}
            </div>
          ) : null}
          {showsPlainFacts ? <StepFactsLine step={step} changedFilesLabel={changedFilesLabel} /> : null}
          {hasStepExtras ? stepExtras : null}
        </>
      ) : null}
    </ToolStepRow>
  );
  if (stepFooter === null || stepFooter === false) return row;
  return (
    <>
      {row}
      <div className={styles.stepFooter} data-slot="trace-step-footer">
        {stepFooter}
      </div>
    </>
  );
};

export interface ToolStepGroupProps {
  /** The steps of the turn, oldest first. */
  steps: TraceStep[];
  /**
   * `summary` renders nothing but `result`; `normal` folds the steps closed, each with its narrated line; `verbose`
   * opens the group and shows tool names, thinking, model calls and `metaLine`. Default `normal`.
   */
  viewMode?: TraceViewMode;
  /** How long the turn took (the head's figure). */
  durationMs?: number | null;
  /** The turn still runs: the head spins and the group stays open. */
  isRunning?: boolean;
  /** Controls the fold; without it the group keeps its own state (open in `verbose` and while running). */
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  /** What stands on the right of the head beside the duration (`FileChangesSummary`). */
  summary?: ReactNode;
  /** The turn's figures under the steps, in `verbose` only (`TurnMetaLine`). */
  metaLine?: ReactNode;
  /** What the turn produced, shown in every view mode under the steps (a `ChangeSetCard`). */
  result?: ReactNode;
  /** The host's records, links, mounts, money and file callbacks. */
  host?: TraceHostBindings;
  /** The conversation of the turn, for the host's routes that need it (its sandbox). */
  conversationId?: number | null;
  /** The group stands in a narrow thread (a floating panel). */
  isCompact?: boolean;
  /**
   * The texts the assistant wrote between the steps (`TraceStep.assistantText`: what a model call wrote before its
   * tools ran), each at its place among the rows, in `normal` and `verbose`. Default: the option of the nearest
   * `TraceStepRenderersProvider`, else false.
   */
  showIntermediateText?: boolean;
  /** The words of the chip of a step that changes data; default the provider's, else the text key "changes data". */
  changedFilesLabel?: string;
  className?: string;
}

/** A turn shorter than this shows no length on its steps head (outside the verbose view): the steps are what counts. */
export const MIN_SHOWN_TURN_DURATION_MS = 30_000;

type GroupEntry =
  | { kind: "step"; step: TraceStep }
  | { kind: "subAgents"; key: string; steps: TraceStep[] }
  | { kind: "text"; key: string; step: TraceStep };

/**
 * The rows of a group: every visible step its own, a run of two or more sub-agent steps as one nested group (a step a
 * host renderer takes stays its own), and with `showsIntermediateText` the text a step's model call wrote before it,
 * at its place (also of a step the view mode does not show: a model call in `normal`).
 */
const buildGroupEntries = (
  steps: TraceStep[],
  visibleSteps: TraceStep[],
  showsIntermediateText: boolean,
  renderers: readonly TraceStepRenderer[],
): GroupEntry[] => {
  const visibleKeys = new Set(visibleSteps.map((step) => step.key));
  const entries: GroupEntry[] = [];
  let subAgentRun: TraceStep[] = [];
  const flushSubAgentRun = () => {
    if (subAgentRun.length >= 2) entries.push({ kind: "subAgents", key: `sub-agents:${subAgentRun[0].key}`, steps: subAgentRun });
    else for (const step of subAgentRun) entries.push({ kind: "step", step });
    subAgentRun = [];
  };
  for (const step of steps) {
    if (showsIntermediateText && step.assistantText) {
      flushSubAgentRun();
      entries.push({ kind: "text", key: `text:${step.key}`, step });
    }
    if (!visibleKeys.has(step.key)) continue;
    if (step.kind === "SUB_AGENT" && step.subAgent && findTraceStepRenderer(renderers, step) === null) {
      subAgentRun.push(step);
      continue;
    }
    flushSubAgentRun();
    entries.push({ kind: "step", step });
  }
  flushSubAgentRun();
  return entries;
};

/** A text the assistant wrote between two steps, at its place among the rows. */
const IntermediateText = (props: { step: TraceStep }) => {
  const { step } = props;
  return (
    <div className={styles.intermediateText} data-testid="trace-intermediate-text" data-step-key={step.key}>
      {step.assistantText}
      {step.isAssistantTextCut ? " …" : null}
    </div>
  );
};

/**
 * The steps of one turn as a fold: a head "7 steps · 16.8 s" over one row per step. How much it shows follows the
 * view mode — nothing but the result (`summary`), the narrated steps folded closed (`normal`), or every step with
 * tool names, thinking and the turn's figures, opened (`verbose`).
 */
export const ToolStepGroup = (props: ToolStepGroupProps) => {
  const {
    steps,
    viewMode = "normal",
    durationMs,
    isRunning = false,
    isOpen,
    defaultOpen,
    onOpenChange,
    summary,
    metaLine,
    result,
    host,
    conversationId = null,
    isCompact = false,
    className,
  } = props;
  const traceOptions = useTraceStepRenderers();
  const showsIntermediateText = props.showIntermediateText ?? traceOptions.showIntermediateText ?? false;
  const changedFilesLabel = props.changedFilesLabel ?? traceOptions.changedFilesLabel;
  const format = useTraceFormat();
  const visibleSteps = selectVisibleTraceSteps(steps, viewMode);
  // A turn that ran a command or changed a file worked in the sandbox: the head links to it.
  const workedInSandbox = steps.some((step) => step.terminal != null || (step.fileChanges ?? []).length > 0);
  const sandboxHref = workedInSandbox && conversationId !== null ? (host?.buildSandboxHref?.(conversationId, {}) ?? null) : null;
  const isVerbose = viewMode === "verbose";
  const hasSteps = visibleSteps.length > 0 || (isRunning && viewMode !== "summary");
  if (!hasSteps && !result && !(isVerbose && metaLine)) return null;

  const stepCount = visibleSteps.length;
  const label =
    stepCount === 0
      ? translateText("Working…")
      : describeStepCount(stepCount, format);
  const headMeta: ReactNode[] = [];
  if (sandboxHref !== null) {
    headMeta.push(
      <TraceLink key="sandbox" href={sandboxHref} linkComponent={host?.linkComponent} title={translateText("Open the sandbox of this conversation")}>
        {translateText("Sandbox")}
      </TraceLink>,
    );
  }
  if (summary) headMeta.push(<span key="summary">{summary}</span>);
  // the turn's length from 30 s on; shorter turns name only their steps, the verbose view every length
  if (durationMs != null && !isRunning && (isVerbose || durationMs >= MIN_SHOWN_TURN_DURATION_MS)) {
    headMeta.push(<span key="duration">{format.duration(durationMs)}</span>);
  }

  return (
    <div className={classNames(styles.steps, isCompact && styles.compact, className)} data-testid="trace-step-group" data-view-mode={viewMode}>
      {hasSteps ? (
        <ToolStepRow
          // The fold starts over in another view mode: verbose opens it, normal closes it.
          key={`${viewMode}:${isRunning}`}
          icon="steps"
          state={isRunning ? "running" : undefined}
          variant="fold"
          label={label}
          meta={headMeta.length > 0 ? headMeta : undefined}
          isOpen={isOpen}
          defaultOpen={defaultOpen ?? (isVerbose || isRunning)}
          onOpenChange={onOpenChange}
          hasPlainBody
          isCompact={isCompact}
          testId="trace-step-group-head"
        >
          {stepCount > 0 ? (
            <div className={styles.nest}>
              {buildGroupEntries(steps, visibleSteps, showsIntermediateText, traceOptions.renderers).map((entry) => {
                if (entry.kind === "text") return <IntermediateText key={entry.key} step={entry.step} />;
                if (entry.kind === "step") {
                  const step = entry.step;
                  const renderDefault = () => (
                    <TraceStepRow
                      step={step}
                      viewMode={viewMode}
                      host={host}
                      conversationId={conversationId}
                      isCompact={isCompact}
                      changedFilesLabel={changedFilesLabel}
                    />
                  );
                  // the host's renderer first (the first whose match names the step), else the package's own row
                  const renderer = findTraceStepRenderer(traceOptions.renderers, step);
                  return <Fragment key={step.key}>{renderer !== null ? renderer.render(step, renderDefault) : renderDefault()}</Fragment>;
                }
                return (
                  <SubAgentStepGroup
                    key={entry.key}
                    subAgents={entry.steps.flatMap((step) => (step.subAgent ? [step.subAgent] : []))}
                    viewMode={viewMode}
                    isCompact={isCompact}
                    buildChildConversationHref={host?.buildChildConversationHref}
                    openChildConversation={host?.openChildConversation}
                    renderChildTrace={host?.renderChildTrace}
                    linkComponent={host?.linkComponent}
                    formatCost={host?.formatCost}
                  />
                );
              })}
            </div>
          ) : null}
        </ToolStepRow>
      ) : null}
      {isVerbose ? metaLine : null}
      {result}
    </div>
  );
};
