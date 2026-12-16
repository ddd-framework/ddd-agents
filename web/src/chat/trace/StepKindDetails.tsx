import { useMemo } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { LoadedSkillsDisclosure } from "./LoadedSkillsDisclosure";
import { TaskPlanRow, type TaskPlanItem } from "./TaskPlanRow";
import { TraceCodePanel } from "./ToolStepDetail";
import { describeCheckCount, describeMessageCount } from "./trace-counts";
import { describeTraceSkillCause, prettyPrintTraceJson, readTraceIdInWords, readTraceMoment, readTraceStepIcon, readTraceStepState, useTraceFormat } from "./trace-format";
import { describeTraceDecisionSite, describeTraceDecisionSummary, describeTraceSignalSource } from "./trace-labels";
import { readTraceStateLabel } from "./trace-parts";
import type {
  TraceBackgroundJob,
  TraceCompaction,
  TraceDecision,
  TraceLoadedSkill,
  TraceSignal,
  TraceSkillLoad,
  TraceStep,
  TraceTaskPlanStepItem,
  TraceWidget,
} from "./trace-types";
import styles from "./trace-steps.module.scss";

// The details of the step kinds that are no tool call: what a decision decided, what a compaction folded, the text of
// a signal, the payload of a widget, the skills a step loaded, and the plain facts of any step. Each is a small block
// inside the open row; a large view (the context of a model call) goes through a callback of the host.

/** The name of a decision in the reader's language: the text of its site, else the server's words for it, else the site's id in words. */
export const describeTraceDecision = (decision: TraceDecision): string | null => describeTraceDecisionSite(decision.site, decision.siteLabel);

const DECISION_STATUS_LABELS: Readonly<Record<string, () => string>> = {
  APPLIED: () => translateText("applied", undefined, "decision-status"),
  DECIDED: () => translateText("decided", undefined, "decision-status"),
  SHADOW: () => translateText("recorded only", undefined, "decision-status"),
  FALLBACK: () => translateText("fallback", undefined, "decision-status"),
  SKIPPED: () => translateText("not asked", undefined, "decision-status"),
};

/** The status of a decision in words ("applied", "fallback"); a status the block does not know reads as the server wrote it. */
export const describeTraceDecisionStatus = (status: string | null | undefined): string | null =>
  status ? (DECISION_STATUS_LABELS[status]?.() ?? readTraceIdInWords(status)) : null;

/** The badge class of a decision's status: applied reads as success, a fallback as a warning. */
export const readTraceDecisionStatusClassName = (status: string | null | undefined): string =>
  classNames(styles.badge, status === "APPLIED" && styles.badgeSuccess, status === "FALLBACK" && styles.badgeWarning);

export interface DecisionDetailProps {
  decision: TraceDecision;
}

/**
 * A decision of the agent's loop, opened: what came of it in one line, who decided and how sure, why the loop went on
 * without an answer, and what was sent and answered — the state, the questions, the answers and the outcome as JSON.
 */
export const DecisionDetail = (props: DecisionDetailProps) => {
  const { decision } = props;
  const format = useTraceFormat();
  const statusWords = describeTraceDecisionStatus(decision.status);
  const model = [decision.modelName, decision.modelVersion].filter(Boolean).join(" · ") || null;
  const probabilities = (decision.probabilities ?? []).slice(0, 6);
  const panels = useMemo(
    () =>
      [
        { key: "input", title: translateText("Sent state"), text: decision.inputJson, isCut: decision.isInputCut },
        { key: "questions", title: translateText("Questions"), text: decision.questionsJson, isCut: decision.isQuestionsCut },
        { key: "output", title: translateText("Answers"), text: decision.outputJson, isCut: decision.isOutputCut },
        { key: "outcome", title: translateText("Outcome"), text: decision.outcomeJson, isCut: decision.isOutcomeCut },
      ].flatMap((panel) => (panel.text ? [{ ...panel, text: prettyPrintTraceJson(panel.text), isCut: panel.isCut === true }] : [])),
    [decision],
  );
  return (
    <div className={styles.detail} data-testid="trace-decision-detail">
      {decision.resultSummary ? (
        <div className={styles.detailText} title={decision.resultSummary}>
          {describeTraceDecisionSummary(decision.resultSummary) ?? decision.resultSummary}
        </div>
      ) : null}
      <div className={styles.facts}>
        {statusWords !== null ? <span className={readTraceDecisionStatusClassName(decision.status)}>{statusWords}</span> : null}
        {decision.engineLabel || decision.engine ? (
          <span className={styles.pill}>
            <Icon name="decision" pixelSize={12} className={styles.pillIcon} />
            {decision.engineLabel || readTraceIdInWords(decision.engine ?? "")}
          </span>
        ) : null}
        {model !== null ? (
          <span className={classNames(styles.pill, styles.pillModel)}>
            <Icon name="model" pixelSize={12} className={styles.pillIcon} />
            {model}
          </span>
        ) : null}
        {decision.confidence != null ? (
          <span className={styles.pill}>{translateText("%percent% % sure", { percent: format.number(Math.round(decision.confidence * 100)) })}</span>
        ) : null}
        {decision.durationMs != null ? (
          <span className={styles.pill} data-testid="trace-decision-duration">
            <Icon name="stepWaiting" pixelSize={12} className={styles.pillIcon} />
            {(decision.sharedRequestDecisionCount ?? 0) > 1
              ? translateText("%duration% for %count% decisions together", {
                  duration: format.duration(decision.durationMs),
                  count: format.number(decision.sharedRequestDecisionCount ?? 0),
                })
              : format.duration(decision.durationMs)}
          </span>
        ) : null}
        {decision.mode && decision.mode !== "on" ? <span className={classNames(styles.pill, styles.pillCode)}>{decision.mode}</span> : null}
        {decision.subject ? <span className={classNames(styles.pill, styles.pillCode)}>{decision.subject}</span> : null}
      </div>
      {decision.fallbackReason ? (
        <div className={styles.detailQuiet}>{translateText("No answer: %reason%. The turn went on as without this decision.", { reason: decision.fallbackReason })}</div>
      ) : null}
      {decision.skipReason ? <div className={styles.detailQuiet}>{translateText("No action: %reason%", { reason: readTraceIdInWords(decision.skipReason) })}</div> : null}
      {probabilities.length > 0 ? (
        <div className={styles.facts} data-testid="trace-decision-probabilities">
          {probabilities.map((entry) => (
            <span key={entry.name} className={classNames(styles.pill, styles.pillCode)}>
              {entry.name} {entry.probability.toFixed(2)}
            </span>
          ))}
        </div>
      ) : null}
      {panels.length > 0 ? (
        <div className={classNames(styles.detailPanels, panels.length === 1 && styles.detailPanelsSingle)}>
          {panels.map((panel) => (
            <TraceCodePanel key={panel.key} title={panel.title} text={panel.text} isCut={panel.isCut} testId={`trace-decision-${panel.key}`} />
          ))}
        </div>
      ) : null}
    </div>
  );
};

/** The compaction of a step in one line: "42 messages · 18.2K → 1.2K tokens". */
export const describeTraceCompaction = (compaction: TraceCompaction, format: ReturnType<typeof useTraceFormat>): string | null => {
  const parts: string[] = [];
  if (compaction.foldedMessageCount != null) parts.push(describeMessageCount(compaction.foldedMessageCount, format));
  if (compaction.tokensBefore != null && compaction.tokensAfter != null) {
    parts.push(translateText("%before% → %after% tokens", { before: format.count(compaction.tokensBefore), after: format.count(compaction.tokensAfter) }));
  }
  return parts.length > 0 ? parts.join(" · ") : null;
};

export interface CompactionDetailProps {
  compaction: TraceCompaction;
}

/** A compaction, opened: how many messages it folded into a summary, the tokens before and after, and the summary. */
export const CompactionDetail = (props: CompactionDetailProps) => {
  const { compaction } = props;
  const format = useTraceFormat();
  const hasRange = compaction.foldedFromMessageIndex != null && compaction.foldedToMessageIndex != null;
  return (
    <div className={styles.detail} data-testid="trace-compaction-detail">
      <div className={styles.facts}>
        {compaction.foldedMessageCount != null ? (
          <span className={styles.pill}>
            <Icon name="compaction" pixelSize={12} className={styles.pillIcon} />
            {describeMessageCount(compaction.foldedMessageCount, format)}
            {hasRange ? ` (#${compaction.foldedFromMessageIndex}–#${compaction.foldedToMessageIndex})` : null}
          </span>
        ) : null}
        {compaction.tokensBefore != null && compaction.tokensAfter != null ? (
          <span className={styles.pill}>
            {translateText("%before% → %after% tokens", { before: format.count(compaction.tokensBefore), after: format.count(compaction.tokensAfter) })}
          </span>
        ) : null}
        {compaction.compressionPercent != null ? (
          <span className={classNames(styles.pill, styles.pillSuccess)}>
            {translateText("%percent% % saved", { percent: format.number(Math.round(compaction.compressionPercent)) })}
          </span>
        ) : null}
        {compaction.level != null && compaction.level > 1 ? (
          <span className={styles.pill}>{translateText("Summary of summaries, level %level%", { level: compaction.level })}</span>
        ) : null}
        {compaction.modelName ? (
          <span className={classNames(styles.pill, styles.pillModel)}>
            <Icon name="model" pixelSize={12} className={styles.pillIcon} />
            {compaction.modelName}
          </span>
        ) : null}
      </div>
      {compaction.summaryText ? (
        <TraceCodePanel title={translateText("Summary")} text={compaction.summaryText} isCut={compaction.isSummaryCut === true} testId="trace-compaction-summary" />
      ) : null}
      {compaction.preservedFactsJson ? (
        <TraceCodePanel title={translateText("Kept facts")} text={prettyPrintTraceJson(compaction.preservedFactsJson)} testId="trace-compaction-facts" />
      ) : null}
    </div>
  );
};

export interface SignalDetailProps {
  signal: TraceSignal;
}

/** A signal, opened: where it came from and the note the platform wrote into the conversation. */
export const SignalDetail = (props: SignalDetailProps) => {
  const { signal } = props;
  return (
    <div className={styles.detail} data-testid="trace-signal-detail">
      {signal.source || signal.kind ? (
        <div className={styles.facts}>
          {signal.kind ? <span className={classNames(styles.pill, styles.pillCode)}>{signal.kind}</span> : null}
          {signal.source ? (
            <span className={styles.pill}>
              <Icon name="signal" pixelSize={12} className={styles.pillIcon} />
              {describeTraceSignalSource(signal.source, signal.kind)}
            </span>
          ) : null}
        </div>
      ) : null}
      {signal.text ? <TraceCodePanel title={translateText("Signal text")} text={signal.text} isCut={signal.isTextCut === true} testId="trace-signal-text" marksUntrustedContent /> : null}
    </div>
  );
};

export interface WidgetDetailProps {
  widget: TraceWidget;
}

/** A widget, opened: its type, who emitted it, its title and summary, and its payload as JSON. */
export const WidgetDetail = (props: WidgetDetailProps) => {
  const { widget } = props;
  return (
    <div className={styles.detail} data-testid="trace-widget-detail">
      {widget.title ? <div className={styles.detailText}>{widget.title}</div> : null}
      {widget.summary ? <div className={styles.detailQuiet}>{widget.summary}</div> : null}
      <div className={styles.facts}>
        {widget.type ? (
          <span className={classNames(styles.pill, styles.pillCode)}>
            <Icon name="widget" pixelSize={12} className={styles.pillIcon} />
            {widget.type}
          </span>
        ) : null}
        {widget.emittedBy ? <span className={styles.pill}>{translateText("emitted by: %source%", { source: readTraceIdInWords(widget.emittedBy) })}</span> : null}
        {widget.isValid === false ? <span className={classNames(styles.pill, styles.pillDanger)}>{translateText("Invalid widget data")}</span> : null}
      </div>
      {widget.payloadJson ? (
        <TraceCodePanel title={translateText("Widget data")} text={prettyPrintTraceJson(widget.payloadJson)} isCut={widget.isPayloadCut === true} testId="trace-widget-payload" />
      ) : null}
    </div>
  );
};

export interface SkillLoadDetailProps {
  skillLoad: TraceSkillLoad;
}

/**
 * What a step loaded, opened: why (the model asked, a preload without a call, another tool's call), the names the
 * model asked for, each skill with its tokens, its tools and what loaded it, and what was not loaded and why.
 */
export const SkillLoadDetail = (props: SkillLoadDetailProps) => {
  const { skillLoad } = props;
  const format = useTraceFormat();
  const causeWords = describeTraceSkillCause(skillLoad.cause);
  const skills = useMemo<TraceLoadedSkill[]>(
    () =>
      (skillLoad.skills ?? []).map((entry) => ({
        name: entry.name,
        residentTokens: entry.residentTokensWithTools ?? entry.residentTokens,
        isNew: entry.outcome === "LOADED",
        cause: entry.cause,
        outcome: entry.outcome,
        tools: entry.tools,
      })),
    [skillLoad.skills],
  );
  const requestedNames = skillLoad.requestedNames ?? [];
  return (
    <div className={styles.detail} data-testid="trace-skill-load-detail">
      <div className={styles.facts}>
        {causeWords !== null ? (
          <span className={styles.pill}>
            <Icon name="skill" pixelSize={12} className={styles.pillIcon} />
            {causeWords}
          </span>
        ) : null}
        {skillLoad.notLoadedCount != null && skillLoad.notLoadedCount > 0 ? (
          <span className={classNames(styles.pill, styles.pillWarning)}>{translateText("%count% not loaded", { count: format.number(skillLoad.notLoadedCount) })}</span>
        ) : null}
        {requestedNames.map((name) => (
          <span key={name} className={classNames(styles.pill, styles.pillCode)} title={translateText("The model asked for this name")}>
            {name}
          </span>
        ))}
      </div>
      {skills.length > 0 ? <LoadedSkillsDisclosure skills={skills} defaultOpen /> : null}
      {skillLoad.notLoadedText ? <div className={styles.detailQuiet}>{skillLoad.notLoadedText}</div> : null}
    </div>
  );
};

/** The items of a task plan step as the checklist's items: done, or open. */
export const buildTaskPlanItems = (items: TraceTaskPlanStepItem[]): TaskPlanItem[] =>
  items.map((item) => ({
    key: item.key,
    text: item.numberPath ? `${item.numberPath} ${item.title}` : item.title,
    state: item.status === "done" || item.status === "not_applicable" ? "done" : "open",
  }));

export interface TaskPlanStepDetailProps {
  title?: string | null;
  items: TraceTaskPlanStepItem[];
}

/** The task plan after a step, opened: its items as a checklist. */
export const TaskPlanStepDetail = (props: TaskPlanStepDetailProps) => <TaskPlanRow title={props.title} items={buildTaskPlanItems(props.items)} defaultOpen />;

/** The state of a background job in words (`AgentBackgroundJob::STATES`); an unknown state as the server named it. */
const BACKGROUND_JOB_STATE_LABELS: Readonly<Record<string, () => string>> = {
  RUNNING: () => translateText("runs", undefined, "background-job-state"),
  SUCCEEDED: () => translateText("finished", undefined, "background-job-state"),
  FAILED: () => translateText("failed", undefined, "background-job-state"),
  TIMED_OUT: () => translateText("timed out", undefined, "background-job-state"),
  CANCELLED: () => translateText("stopped", undefined, "background-job-state"),
  LOST: () => translateText("lost", undefined, "background-job-state"),
};

/** The state of a background job in the reader's language. */
export const describeBackgroundJobState = (state: string | null | undefined): string | null =>
  state ? (BACKGROUND_JOB_STATE_LABELS[state]?.() ?? state) : null;

const EFFECT_LABELS: Readonly<Record<string, () => string>> = {
  READ: () => translateText("reads", undefined, "tool-effect"),
  WORKSPACE: () => translateText("works in the workspace", undefined, "tool-effect"),
  WRITE: () => translateText("changes data", undefined, "tool-effect"),
  DELETE: () => translateText("deletes data", undefined, "tool-effect"),
};

export interface StepFactsLineProps {
  step: TraceStep;
  /**
   * The words of the chip of a step that changes data (declared effect `WRITE`): a host whose writes are file edits
   * names them so ("edits files"). Default: the text key "changes data".
   */
  changedFilesLabel?: string;
}

/**
 * The plain facts of a step for a reader who is no debugger: what it used, what that does to data, where it stands,
 * when it started and how long it took. Shown in the open row of a step in the normal view, below its terminal and
 * its file edits.
 */
export const StepFactsLine = (props: StepFactsLineProps) => {
  const { step, changedFilesLabel } = props;
  const format = useTraceFormat();
  const startedAt = readTraceMoment(step.startedAt);
  const toolWords = step.toolNameInWords || step.toolName || null;
  const state = readTraceStepState(step);
  return (
    <div className={styles.facts} data-testid="trace-step-facts">
      {toolWords !== null ? (
        <span className={styles.pill}>
          <Icon name={readTraceStepIcon(step)} pixelSize={12} className={styles.pillIcon} />
          {toolWords}
        </span>
      ) : null}
      {step.effect && EFFECT_LABELS[step.effect] ? (
        <span className={styles.pill} data-testid={`trace-step-effect-${step.effect.toLowerCase()}`}>
          {step.effect === "WRITE" && changedFilesLabel ? changedFilesLabel : EFFECT_LABELS[step.effect]()}
        </span>
      ) : null}
      {step.kind === "TOOL_CALL" || step.kind === "SKILL_LOAD" ? (
        <span className={classNames(styles.pill, state === "failed" && styles.pillDanger)}>{readTraceStateLabel(state)}</span>
      ) : null}
      {startedAt !== null ? <span className={styles.pill}>{format.time(startedAt)}</span> : null}
      {step.durationMs != null ? (
        <span className={styles.pill}>
          <Icon name="stepWaiting" pixelSize={12} className={styles.pillIcon} />
          {format.duration(step.durationMs)}
        </span>
      ) : null}
      {step.backgroundJob ? <BackgroundJobFacts backgroundJob={step.backgroundJob} /> : null}
      {(step.toolSkillNames ?? []).map((skillName) => (
        <span key={skillName} className={styles.pill} title={translateText("The skill that brought this tool")}>
          <Icon name="skill" pixelSize={12} className={styles.pillIcon} />
          {skillName}
        </span>
      ))}
    </div>
  );
};

export interface BackgroundJobFactsProps {
  backgroundJob: TraceBackgroundJob;
}

/**
 * The background job a tool call started, as pills in the facts of its step: its number, its state (the hint while
 * it waits for the host), its checks and its deadline. Its end is the signal step of its notification.
 */
export const BackgroundJobFacts = (props: BackgroundJobFactsProps) => {
  const { backgroundJob } = props;
  const format = useTraceFormat();
  const stateWords = describeBackgroundJobState(backgroundJob.state);
  const deadlineAt = readTraceMoment(backgroundJob.deadlineAt);
  const isWaitingForHost = backgroundJob.state === "RUNNING" && backgroundJob.liveStatus === "WAITING_FOR_HOST";
  const isFailed = backgroundJob.state === "FAILED" || backgroundJob.state === "TIMED_OUT" || backgroundJob.state === "LOST";
  return (
    <>
      <span className={styles.pill} title={backgroundJob.label ?? undefined} data-testid="trace-background-job">
        <Icon name="stepWaiting" pixelSize={12} className={styles.pillIcon} />
        {translateText("Background job #%number%", { number: backgroundJob.id })}
      </span>
      {stateWords !== null ? (
        <span className={classNames(styles.pill, isFailed && styles.pillDanger, backgroundJob.state === "SUCCEEDED" && styles.pillSuccess)}>{stateWords}</span>
      ) : null}
      {isWaitingForHost ? <span className={classNames(styles.pill, styles.pillWarning)}>{translateText("waits for the host")}</span> : null}
      {(backgroundJob.checkCount ?? 0) > 0 ? (
        <span className={styles.pill}>{describeCheckCount(backgroundJob.checkCount ?? 0)}</span>
      ) : null}
      {deadlineAt !== null && backgroundJob.state === "RUNNING" ? (
        <span className={styles.pill}>{translateText("limit %time%", { time: format.time(deadlineAt) })}</span>
      ) : null}
    </>
  );
};
