import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { type ReactNode, useMemo } from "react";
import { FileEditBlock } from "../../chat/trace/FileEditBlock";
import { LoadedSkillsDisclosure } from "../../chat/trace/LoadedSkillsDisclosure";
import { TerminalBlock } from "../../chat/trace/TerminalBlock";
import { readTaskPlanCountsOfStep } from "../../chat/trace/task-plan-counts";
import { ToolStepDetail } from "../../chat/trace/ToolStepDetail";
import { describeTraceDetachedCallLine, describeTraceSignal, describeTraceSignalSource, describeTraceSignalText } from "../../chat/trace/trace-labels";
import { createTraceFormat, describeTraceModelName, readTraceMoment, readTraceStepState } from "../../chat/trace/trace-format";
import { UntrustedContentText } from "../../chat/trace/UntrustedContentText";
import { CodeBlock } from "../blocks/CodeBlock";
import { DetailModal } from "../blocks/DetailModal";
import { ContextCompositionPanel } from "../context/ContextCompositionPanel";
import type { AgentInspectStep } from "./agent-inspect-types";
import { AGENT_BACKGROUND_JOB_STATE, AGENT_BACKGROUND_JOB_STATE_CONTEXT, BackgroundJobReportValue } from "./BackgroundJobsPanel";
import { ChildConversationTrace, CompactionNodeLine, InspectStepExtras } from "./ConversationTurns";
import { formatAgentInspectCount } from "./inspect-format";
import { AgentTraceFrame } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";
import { describeAgentDecision, formatJsonForReading, wordsOfIdentifier } from "./step-descriptions";
import { composeOutcomeSentence, describeOutcomeCount, describeOutcomeFactLabel, describeOutcomeIssue, describeOutcomeNote, readDetachWait } from "./outcome-words";
import { describeStepAttempt, DetachWaitBar, OutcomeFileList, OutcomePhaseTimeline, readJobDurationMs, readOutcomeFolder, useOutcomeWords } from "./StepOutcomeParts";

const KIND_CONTEXT = "agent-step-kind";

/** The kinds of a step, in words. */
const KIND_LABELS: Readonly<Record<string, string>> = {
  THINKING: m("Model call", { context: "agent-step-kind" }),
  MODEL_CALL: m("Model call", { context: "agent-step-kind" }),
  TOOL_CALL: m("Tool call", { context: "agent-step-kind" }),
  SKILL_LOAD: m("Skill load", { context: "agent-step-kind" }),
  SUB_AGENT: m("Sub-agent", { context: "agent-step-kind" }),
  WIDGET: m("Widget", { context: "agent-step-kind" }),
  COMPACTION: m("Compaction", { context: "agent-step-kind" }),
  SIGNAL: m("Signal", { context: "agent-step-kind" }),
  DECISION: m("Decision", { context: "agent-step-kind" }),
  TASK_PLAN: m("Task plan", { context: "agent-step-kind" }),
  ERROR: m("Error", { context: "agent-step-kind" }),
};

const STATE_CONTEXT = "agent-step-state";

/** Where a step stands, in words and tone. */
const STATE_LABELS: Readonly<Record<string, { label: string; tone: "neutral" | "success" | "danger" | "warning" | "info" }>> = {
  done: { label: m("done", { context: "agent-step-state" }), tone: "success" },
  running: { label: m("running", { context: "agent-step-state" }), tone: "info" },
  failed: { label: m("failed", { context: "agent-step-state" }), tone: "danger" },
  waiting: { label: m("waiting", { context: "agent-step-state" }), tone: "warning" },
  refused: { label: m("not run", { context: "agent-step-state" }), tone: "neutral" },
};

interface FactListProps {
  /** Caption and value of each fact; a fact without a value is left out. */
  facts: readonly (readonly [caption: string, value: ReactNode])[];
}

/** The facts of a step as a grid of captions and values. */
const FactList = ({ facts }: FactListProps) => {
  const shownFacts = facts.filter(([, value]) => value !== null && value !== undefined && value !== "" && value !== false);
  if (shownFacts.length === 0) return null;
  return (
    <dl className="grid grid-cols-2 gap-x-4 gap-y-2.5 sm:grid-cols-3 lg:grid-cols-4" data-slot="agent-step-facts">
      {shownFacts.map(([caption, value]) => (
        <div key={caption} className="min-w-0">
          <dt className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{caption}</dt>
          <dd className="break-words text-sm font-semibold text-foreground">{value}</dd>
        </div>
      ))}
    </dl>
  );
};

/** A part of the detail under its heading. */
const DetailSection = ({ title, aside, children }: { title: string; aside?: ReactNode; children: ReactNode }) => (
  <section className="flex min-w-0 flex-col gap-2">
    <div className="flex flex-wrap items-center gap-2">
      <h3 className="text-sm font-bold">{title}</h3>
      {aside}
    </div>
    {children}
  </section>
);

/** A JSON text of a step with the mark of a cut one. */
const JsonSection = ({ title, json, isCut }: { title: string; json: string | null | undefined; isCut?: boolean }) => {
  const { t } = useTranslate();
  if (!json) return null;
  return (
    <DetailSection title={title} aside={isCut ? <Tag size="sm">{t("shortened", { context: "agent-inspect" })}</Tag> : undefined}>
      <CodeBlock code={formatJsonForReading(json)} language="json" aria-label={title} />
    </DetailSection>
  );
};

/** The detail of a side decision: where, what decided, how it ended, and what went in and came out. */
const DecisionDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const decision = step.decision;
  if (!decision) return null;
  const words = describeAgentDecision(decision, (text, context) => t(text, { context }));
  const probabilities = decision.probabilities ?? [];
  return (
    <>
      {words.summary ? <p className="rounded-xl bg-muted px-3 py-2 text-sm font-semibold">{words.summary}</p> : null}
      <FactList
        facts={[
          [t("Decision", { context: "agent-step-fact" }), words.site],
          [t("Decided by", { context: "agent-step-fact" }), words.engine],
          [t("Status", { context: "agent-step-fact" }), words.status ? <StatusBadge tone={words.statusTone} label={words.status} /> : null],
          [t("Model", { context: "agent-step-fact" }), decision.modelVersion ?? decision.modelName],
          [t("Duration", { context: "agent-step-fact" }), decision.durationMs !== null ? format.duration(decision.durationMs) : null],
          [t("Confidence", { context: "agent-step-fact" }), decision.confidence !== null ? formatUiNumber(decision.confidence, { maximumFractionDigits: 2 }) : null],
          [t("Mode", { context: "agent-step-fact" }), decision.mode],
          [t("Subject", { context: "agent-step-fact" }), decision.subject],
          [t("No action because", { context: "agent-step-fact" }), decision.skipReason ? wordsOfIdentifier(decision.skipReason) : null],
          [t("Fallback because", { context: "agent-step-fact" }), decision.fallbackReason],
        ]}
      />
      {probabilities.length > 0 ? (
        <DetailSection title={t("Probabilities")}>
          <ul className="flex flex-col gap-1 text-xs" data-slot="agent-decision-probabilities">
            {probabilities.map((entry) => (
              <li key={entry.name} className="grid grid-cols-[minmax(0,14rem)_minmax(0,1fr)_3rem] items-center gap-2">
                <span className="truncate font-mono" title={entry.name}>
                  {entry.name}
                </span>
                <span className="h-1.5 overflow-hidden rounded-full bg-muted">
                  <span className="block h-full rounded-full bg-brand" style={{ width: `${Math.max(0, Math.min(1, entry.probability)) * 100}%` }} />
                </span>
                <span className="text-right tabular-nums">{formatUiNumber(entry.probability, { maximumFractionDigits: 2 })}</span>
              </li>
            ))}
          </ul>
        </DetailSection>
      ) : null}
      <JsonSection title={t("Input", { context: "agent-step-section" })} json={decision.inputJson} isCut={decision.isInputCut} />
      <JsonSection title={t("Questions", { context: "agent-step-section" })} json={decision.questionsJson} isCut={decision.isQuestionsCut} />
      <JsonSection title={t("Output", { context: "agent-step-section" })} json={decision.outputJson} isCut={decision.isOutputCut} />
      <JsonSection title={t("Outcome", { context: "agent-step-section" })} json={decision.outcomeJson} isCut={decision.isOutcomeCut} />
      {!decision.inputJson && !decision.outputJson && !decision.outcomeJson ? (
        <p className="text-xs text-muted-foreground">{t("The call behind this decision is not stored any more: only its result is kept.")}</p>
      ) : null}
    </>
  );
};

/** The detail of a model call: its figures and the context of this call. */
const ModelCallDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const { api, conversationId, locale, formatCost, renderMarkdown, canReadModelContext, isDebug, openModelContext } = useAgentInspectScope();
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const modelCall = step.modelCall;
  const count = (value: number | null | undefined) => (value == null ? null : formatAgentInspectCount(value, locale));
  const contextMessageId = step.contextMessageId ?? step.messageId;
  return (
    <>
      <FactList
        facts={[
          [t("Model", { context: "agent-step-fact" }), step.modelLabel ?? describeTraceModelName(modelCall?.modelName)],
          [t("Model name", { context: "agent-step-fact" }), modelCall?.modelName ? <span className="font-mono text-xs">{modelCall.modelName}</span> : null],
          [t("Effort", { context: "agent-step-fact" }), modelCall?.effort],
          [t("Call in the turn", { context: "agent-step-fact" }), modelCall?.callNumberInTurn],
          [t("Duration", { context: "agent-step-fact" }), step.durationMs !== null ? format.duration(step.durationMs) : null],
          [t("Tokens in", { context: "agent-step-fact" }), count(modelCall?.inputTokens)],
          [t("Tokens out", { context: "agent-step-fact" }), count(modelCall?.outputTokens)],
          [
            t("From the cache", { context: "agent-step-fact" }),
            modelCall?.cachedInputTokens != null
              ? `${count(modelCall.cachedInputTokens)}${modelCall.cachePercent != null ? ` (${formatUiNumber(modelCall.cachePercent, { maximumFractionDigits: 0 })} %)` : ""}`
              : null,
          ],
          [t("Written to the cache", { context: "agent-step-fact" }), count(modelCall?.cacheWriteTokens)],
          [t("Reasoning tokens", { context: "agent-step-fact" }), count(modelCall?.reasoningTokens)],
          [t("Cost", { context: "agent-step-fact" }), modelCall?.costInUsd != null ? formatCost(modelCall.costInUsd) : null],
          [t("Provider time", { context: "agent-step-fact" }), modelCall?.providerCallMs != null ? format.duration(modelCall.providerCallMs) : null],
          [t("Loop time", { context: "agent-step-fact" }), modelCall?.loopOverheadMs != null ? format.duration(modelCall.loopOverheadMs) : null],
          [t("Wire API", { context: "agent-step-fact" }), modelCall?.wireApi],
          [t("Ended with", { context: "agent-step-fact" }), modelCall?.stopReason ? wordsOfIdentifier(modelCall.stopReason) : null],
          [t("Called tools", { context: "agent-step-fact" }), (modelCall?.toolNames ?? []).length > 0 ? <span className="font-mono text-xs">{(modelCall?.toolNames ?? []).join(", ")}</span> : null],
          [t("Forced tool", { context: "agent-step-fact" }), modelCall?.forcedToolChoice],
          [t("Tool delivery", { context: "agent-step-fact" }), modelCall?.toolDelivery ? wordsOfIdentifier(modelCall.toolDelivery) : null],
          [t("Retries", { context: "agent-step-fact" }), modelCall?.retryCount != null && modelCall.retryCount > 0 ? modelCall.retryCount : null],
        ]}
      />
      {(step.loadedSkills ?? []).length > 0 ? <LoadedSkillsDisclosure skills={step.loadedSkills ?? []} /> : null}
      {contextMessageId !== null && canReadModelContext ? (
        <DetailSection
          title={t("Context of this call")}
          aside={
            isDebug ? (
              <button type="button" className="text-xs font-semibold text-brand-emphasis hover:underline" onClick={() => openModelContext(contextMessageId, "payload")}>
                {t("Sent payload")}
              </button>
            ) : undefined
          }
        >
          <ContextCompositionPanel key={contextMessageId} api={api.context} conversationId={conversationId} messageId={contextMessageId} renderMarkdown={renderMarkdown} />
        </DetailSection>
      ) : null}
    </>
  );
};

/** The detail of a tool call, a skill load or a plan update: what was called with what, and what came back. */
const ToolCallDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const { locale, formatCost, describeMount, loadFullDiff, host } = useAgentInspectScope();
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const skillLoad = step.skillLoad;
  const skillEntries = skillLoad?.skills ?? [];
  // a call whose work still runs in the background: its narrated line reads as done (as in the trace's row)
  const stepLine =
    (step.kind === "TOOL_CALL" ? describeTraceDetachedCallLine(step.backgroundJob, step.terminal != null, (text, replacements) => t(text, { replacements })) : null) ?? step.line;
  const planItems = step.taskPlanItems ?? [];
  return (
    <>
      <FactList
        facts={[
          [t("Tool", { context: "agent-step-fact" }), step.toolName ? <span className="font-mono text-xs">{step.toolName}</span> : null],
          [t("Reached through", { context: "agent-step-fact" }), step.deliveredThroughCallTool ? <span className="font-mono text-xs">call_tool</span> : null],
          [t("Effect", { context: "agent-step-fact" }), step.effect],
          [t("Duration", { context: "agent-step-fact" }), step.durationMs !== null ? format.duration(step.durationMs) : null],
          [t("Brought by", { context: "agent-step-fact" }), (step.toolSkillNames ?? []).length > 0 ? <span className="font-mono text-xs">{(step.toolSkillNames ?? []).join(", ")}</span> : null],
          [t("Execution cost", { context: "agent-step-fact" }), step.executionCostInUsd !== null ? formatCost(step.executionCostInUsd) : null],
          [t("Plan", { context: "agent-step-fact" }), step.taskPlanTitle],
          [
            t("Plan items done", { context: "agent-step-fact" }),
            step.taskPlanItemCount != null ? t("%done% of %total%", { replacements: { done: readTaskPlanCountsOfStep(step).done, total: step.taskPlanItemCount } }) : null,
          ],
          [t("Loaded", { context: "agent-step-fact" }), skillLoad?.loadedCount],
          [t("Not loaded", { context: "agent-step-fact" }), skillLoad?.notLoadedCount != null && skillLoad.notLoadedCount > 0 ? skillLoad.notLoadedCount : null],
        ]}
      />
      {stepLine && stepLine !== step.toolName && !step.outcome ? <p className="text-sm text-muted-foreground">{stepLine}</p> : null}
      <OutcomeSections step={step} />
      {skillEntries.length > 0 ? (
        <DetailSection title={t("Skills of this load")}>
          <ul className="flex flex-col gap-1 text-xs" data-slot="agent-step-skill-load">
            {skillEntries.map((skill) => (
              <li key={skill.name} className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                <span className="font-mono font-semibold">{skill.name}</span>
                {skill.outcome ? <Tag size="sm">{wordsOfIdentifier(skill.outcome.toLowerCase().replace(/_([a-z])/g, (_match, letter: string) => letter.toUpperCase()))}</Tag> : null}
                {skill.cause ? <span className="text-muted-foreground">{wordsOfIdentifier(skill.cause.toLowerCase().replace(/_([a-z])/g, (_match, letter: string) => letter.toUpperCase()))}</span> : null}
                {skill.residentTokens !== null ? (
                  <span className="text-muted-foreground tabular-nums">{t("%count% tokens", { replacements: { count: formatAgentInspectCount(skill.residentTokens, locale) } })}</span>
                ) : null}
              </li>
            ))}
          </ul>
          {skillLoad?.notLoadedText ? <p className="text-xs text-muted-foreground">{skillLoad.notLoadedText}</p> : null}
        </DetailSection>
      ) : (step.loadedSkillNames ?? []).length > 0 ? (
        <DetailSection title={t("Skills of this load")}>
          <p className="font-mono text-xs">{(step.loadedSkillNames ?? []).join(", ")}</p>
        </DetailSection>
      ) : null}
      {planItems.length > 0 ? (
        <DetailSection title={t("Items of the plan")}>
          <ol className="flex flex-col gap-0.5 text-xs" data-slot="agent-step-plan-items">
            {planItems.map((item) => (
              <li key={item.key} className="flex items-baseline gap-2" style={{ paddingLeft: `${Math.max(0, item.depth) * 14}px` }}>
                <span className="text-muted-foreground tabular-nums">{item.numberPath}</span>
                <span className="min-w-0 flex-1">{item.title}</span>
                {item.status ? <span className="text-muted-foreground">{item.status.toLowerCase().replace(/_/g, " ")}</span> : null}
              </li>
            ))}
          </ol>
        </DetailSection>
      ) : null}
      <BackgroundJobDetail step={step} />
      {step.terminal ? <TerminalBlock {...step.terminal} /> : null}
      {step.fileChanges.map((fileChange, index) => (
        <FileEditBlock key={`${fileChange.id ?? index}:${fileChange.path}`} fileChange={fileChange} describeMount={describeMount} onLoadFullDiff={loadFullDiff} onOpenInViewer={host.openFileInViewer} />
      ))}
      <ToolStepDetail
        argumentsJson={step.argumentsJson}
        isArgumentsCut={step.isArgumentsCut}
        result={step.terminal ? null : step.result}
        resultChars={step.resultChars}
        isResultCut={step.isResultCut}
        errorText={step.errorText}
        formatCost={formatCost}
      />
    </>
  );
};

/**
 * The facts of a call's outcome in sections: the order (the readable arguments), the result (counts, files,
 * folder), the hints (issues and notes), the timeline of its phases with the wait against the detach window, and its
 * files. Raw arguments and results stay behind Debug.
 */
const OutcomeSections = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { showInTab } = useAgentInspectScope();
  const outcome = step.outcome ?? null;
  const wait = readDetachWait(step);
  if (outcome === null && wait === null) return null;
  const folder = outcome === null ? null : readOutcomeFolder(outcome);
  const fileCount = outcome === null ? 0 : outcome.fileReferences.length + outcome.omittedFileReferenceCount;
  const attempt = describeStepAttempt(step, words.translate);
  const job = step.backgroundJob ?? null;
  const jobLabel = job === null ? null : t("Job #%number%", { context: "agent-step-outcome", replacements: { number: job.id } });
  return (
    <>
      {outcome !== null ? (
        <p className="text-sm font-semibold" data-testid="agent-step-outcome-sentence">
          {composeOutcomeSentence(outcome, words.translate, words.formatNumber)}
        </p>
      ) : null}
      {outcome !== null && outcome.order.length > 0 ? (
        <DetailSection title={t("Order", { context: "agent-step-outcome" })}>
          <FactList facts={outcome.order.map((fact) => [describeOutcomeFactLabel(fact.labelKey, words.translate), fact.value] as const)} />
        </DetailSection>
      ) : null}
      {outcome !== null && (outcome.counts.length > 0 || fileCount > 0 || outcome.target !== null) ? (
        <DetailSection title={t("Result", { context: "agent-step-outcome" })} aside={attempt !== null ? <Tag size="sm">{attempt}</Tag> : undefined}>
          <FactList
            facts={[
              ...outcome.counts.map((count) => [describeOutcomeFactLabel(count.unitKey, words.translate), describeOutcomeCount(count, words.translate, words.formatNumber)] as const),
              [t("Target", { context: "agent-step-outcome" }), outcome.target?.label ?? null] as const,
              [t("Folder", { context: "agent-step-outcome" }), folder !== null ? <span className="font-mono text-xs">{folder}</span> : null] as const,
            ]}
          />
        </DetailSection>
      ) : null}
      {outcome !== null && (outcome.issues.length > 0 || outcome.notes.length > 0) ? (
        <DetailSection title={t("Hints", { context: "agent-step-outcome" })}>
          <ul className="flex flex-col gap-1.5 text-sm">
            {outcome.issues.map((issue, position) => (
              <li key={`issue-${position}`} className="flex flex-wrap items-baseline gap-x-2">
                <span className={issue.severity === "ERROR" ? "font-semibold text-destructive" : "font-semibold"}>{describeOutcomeIssue(issue, words.translate)}</span>
                <span className="font-mono text-[10.5px] text-muted-foreground">{issue.reasonCode}</span>
              </li>
            ))}
            {outcome.notes.map((note, position) => (
              <li key={`note-${position}`} className="text-muted-foreground">
                {describeOutcomeNote(note, words.translate)}
              </li>
            ))}
          </ul>
        </DetailSection>
      ) : null}
      {(outcome !== null && outcome.phases.length > 0) || wait !== null ? (
        <DetailSection title={t("Timeline", { context: "agent-step-outcome" })}>
          {outcome !== null ? <OutcomePhaseTimeline outcome={outcome} /> : null}
          {wait !== null ? <DetachWaitBar wait={wait} jobLabel={jobLabel} jobDurationMs={job === null ? null : readJobDurationMs(job.startedAt, job.endedAt)} /> : null}
          {step.runsAsBackgroundJobTool ? (
            <p className="text-xs text-muted-foreground">
              {job !== null
                ? t("%job% in the background", { context: "agent-step-outcome", replacements: { job: jobLabel ?? "" } })
                : t("ran in the step, no background job", { context: "agent-step-outcome" })}
            </p>
          ) : null}
        </DetailSection>
      ) : null}
      {outcome !== null && fileCount > 0 ? (
        <DetailSection
          title={t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: fileCount })}
          aside={
            showInTab && step.stepId ? (
              <button type="button" className="text-xs font-semibold text-brand-emphasis hover:underline" onClick={() => showInTab("files", { stepId: step.stepId, turnNumber: step.turnNumber ?? undefined })}>
                {t("In the workspace", { context: "agent-step-outcome" })}
              </button>
            ) : undefined
          }
        >
          <OutcomeFileList outcome={outcome} />
        </DetailSection>
      ) : null}
    </>
  );
};

/** The background job a tool call started: its number, state, times, checks and how its end was reported. */
const BackgroundJobDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const formatMoment = useMemo(() => {
    const format = new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "medium" });
    return (value: string | null | undefined): string | null => {
      const moment = readTraceMoment(value);
      return moment === null ? null : format.format(moment);
    };
  }, [locale]);
  const backgroundJob = step.backgroundJob;
  if (!backgroundJob) return null;
  const state = backgroundJob.state;
  const stateEntry = state !== null && Object.hasOwn(AGENT_BACKGROUND_JOB_STATE, state) ? AGENT_BACKGROUND_JOB_STATE[state as keyof typeof AGENT_BACKGROUND_JOB_STATE] : null;
  return (
    <DetailSection title={t("Background job #%number%", { context: "agent-step-section", replacements: { number: backgroundJob.id } })}>
      <FactList
        facts={[
          [t("Job", { context: "agent-step-fact" }), backgroundJob.label || null],
          [t("Kind", { context: "agent-step-fact" }), backgroundJob.kind ? <span className="font-mono text-xs">{backgroundJob.kind}</span> : null],
          [
            t("Status", { context: "agent-step-fact" }),
            stateEntry !== null ? (
              <StatusBadge tone={stateEntry.tone} label={t(stateEntry.label, { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} />
            ) : (
              state
            ),
          ],
          [
            t("Live status", { context: "agent-step-fact" }),
            state === "RUNNING" && backgroundJob.liveStatus === "WAITING_FOR_HOST" ? <StatusBadge tone="warning" label={t("Waits for the host", { context: "agent-background-jobs" })} /> : null,
          ],
          [t("Started", { context: "agent-step-fact" }), formatMoment(backgroundJob.startedAt)],
          [t("Due", { context: "agent-step-fact" }), formatMoment(backgroundJob.dueAt)],
          [t("Deadline", { context: "agent-step-fact" }), formatMoment(backgroundJob.deadlineAt)],
          [t("Checks", { context: "agent-step-fact" }), backgroundJob.checkCount > 0 ? formatUiNumber(backgroundJob.checkCount) : null],
          [t("Last check", { context: "agent-step-fact" }), formatMoment(backgroundJob.lastCheckedAt)],
          [t("Ended", { context: "agent-step-fact" }), formatMoment(backgroundJob.endedAt)],
          [
            t("How it ended", { context: "agent-step-fact" }),
            backgroundJob.reportKind ? <BackgroundJobReportValue reportKind={backgroundJob.reportKind} reportedAt={formatMoment(backgroundJob.reportedAt)} /> : null,
          ],
        ]}
      />
    </DetailSection>
  );
};

/** The detail of a delegation: the task, where it stands, and the sub-agent's own trace. */
const SubAgentDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const { locale, formatCost, buildConversationHref, linkComponent: Link } = useAgentInspectScope();
  const subAgent = step.subAgent;
  if (!subAgent) return null;
  const childHref = subAgent.childConversationId !== null ? (buildConversationHref?.(subAgent.childConversationId) ?? null) : null;
  const newestRun = subAgent.runs[subAgent.runs.length - 1];
  return (
    <>
      <FactList
        facts={[
          [t("Sub-agent", { context: "agent-step-fact" }), subAgent.label],
          [t("Status", { context: "agent-step-fact" }), subAgent.status ? subAgent.status.toLowerCase().replace(/_/g, " ") : null],
          [t("Model", { context: "agent-step-fact" }), subAgent.modelName ? <span title={subAgent.modelName}>{describeTraceModelName(subAgent.modelName)}</span> : null],
          [t("Cost", { context: "agent-step-fact" }), subAgent.costInUsd !== null ? formatCost(subAgent.costInUsd) : null],
          [
            t("Tokens", { context: "agent-step-fact" }),
            subAgent.inputTokens !== null ? formatAgentInspectCount((subAgent.inputTokens ?? 0) + (subAgent.outputTokens ?? 0), locale) : null,
          ],
          [t("Runs", { context: "agent-step-fact" }), subAgent.runs.length > 1 ? subAgent.runs.length : null],
          [t("Skills", { context: "agent-step-fact" }), subAgent.skillNames.length > 0 ? <span className="font-mono text-xs">{subAgent.skillNames.join(", ")}</span> : null],
          [
            t("Conversation", { context: "agent-step-fact" }),
            childHref !== null ? (
              <Link href={childHref} className="text-brand-emphasis hover:underline">
                #{subAgent.childConversationId}
              </Link>
            ) : subAgent.childConversationId !== null ? (
              `#${subAgent.childConversationId}`
            ) : null,
          ],
        ]}
      />
      {subAgent.taskText ? (
        <DetailSection title={t("Task", { context: "agent-step-section" })}>
          <p className="max-h-60 overflow-auto whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 text-xs leading-5">{subAgent.taskText}</p>
        </DetailSection>
      ) : null}
      {newestRun?.verdict || newestRun?.failureReason ? (
        <DetailSection title={t("Verdict", { context: "agent-step-section" })}>
          <p className="max-h-60 overflow-auto whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 text-xs leading-5">{newestRun.verdict ?? newestRun.failureReason}</p>
        </DetailSection>
      ) : null}
      {subAgent.childConversationId !== null ? (
        <DetailSection title={t("Trace of the sub-agent")}>
          <ChildConversationTrace conversationId={subAgent.childConversationId} />
        </DetailSection>
      ) : null}
    </>
  );
};

/** The detail of the kinds that carry one text or one block: a signal, a widget, a compaction, an error. */
const PlainStepDetail = ({ step }: { step: AgentInspectStep }) => {
  const { t } = useTranslate();
  const signalText = step.signal?.text ?? step.signalText;
  const signalSource = step.signal?.source ?? step.signalSource;
  const translateLabel = (text: string, replacements?: Record<string, string | number>) => t(text, { replacements });
  // the note in the reader's words where the package knows its form (a job's end, a sub-agent's end, the owner's messages)
  const signalNote = step.kind === "SIGNAL" ? describeTraceSignalText(signalText, translateLabel) : null;
  return (
    <>
      <FactList
        facts={[
          [
            t("Source", { context: "agent-step-fact" }),
            signalSource ? <span title={signalSource}>{describeTraceSignalSource(signalSource, step.signal?.kind ?? null, translateLabel) ?? signalSource}</span> : null,
          ],
          [t("Signal kind", { context: "agent-step-fact" }), step.signal?.kind],
          [t("Widget", { context: "agent-step-fact" }), step.widget?.type],
          [t("Written by", { context: "agent-step-fact" }), step.widget?.emittedBy],
          [t("Title", { context: "agent-step-fact" }), step.widget?.title],
          [t("Error code", { context: "agent-step-fact" }), step.errorCode],
          [t("Turn went on", { context: "agent-step-fact" }), step.kind === "ERROR" && step.wasRetried ? t("yes, with another model call") : null],
        ]}
      />
      {signalNote ? <p className="text-sm text-muted-foreground" data-testid="agent-step-signal-note">{signalNote}</p> : null}
      {step.widget?.summary ? <p className="text-sm text-muted-foreground">{step.widget.summary}</p> : null}
      {step.widget && !step.widget.isValid ? <StatusCallout size="compact" tone="warning" title={t("not a readable widget")} /> : null}
      {signalText ? (
        <DetailSection
          title={t("Text of the signal")}
          aside={step.signal?.isTextCut ? <Tag size="sm">{t("shortened", { context: "agent-inspect" })}</Tag> : undefined}
        >
          <p className="max-h-96 overflow-auto whitespace-pre-wrap break-words rounded-xl bg-muted px-3 py-2 text-xs leading-5">
            <UntrustedContentText text={signalText} />
          </p>
        </DetailSection>
      ) : null}
      {step.compactionNode ? <CompactionNodeLine node={step.compactionNode} /> : null}
      <JsonSection title={t("Facts kept beside the summary")} json={step.compaction?.preservedFactsJson} />
      <JsonSection title={t("Fields of the widget")} json={step.widget?.payloadJson} isCut={step.widget?.isPayloadCut} />
      {step.errorText ? <StatusCallout size="compact" tone="destructive" title={step.errorText} /> : null}
    </>
  );
};

export interface StepDetailDialogProps {
  /** The id a link names (`?step=`); null closes the dialog. */
  stepId: string | null;
  /** The step of that id among the loaded turns; null when it is not among them. */
  step: AgentInspectStep | null;
  /** The turns are still being read (or earlier pages are looked through), so a missing step may yet arrive. */
  isLoading: boolean;
  /** The reader may switch to the debug level and has not: the note of an unresolved step names it as a way. */
  canSwitchToDebug?: boolean;
  onClose: () => void;
}

/**
 * One step of a conversation in full, beside the conversation: a side decision with its input and output, a model
 * call with its figures and the context of that very call, a tool call with arguments, result, terminal and file
 * edits, a skill load, a delegation with the sub-agent's trace, a compaction, a signal, a widget. The link `?step=`
 * names it, so a step can be passed on.
 */
export const StepDetailDialog = ({ stepId, step, isLoading, canSwitchToDebug = false, onClose }: StepDetailDialogProps) => {
  const { t } = useTranslate();
  const { locale, frameAttributes } = useAgentInspectScope();
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const kindLabel = step !== null && Object.hasOwn(KIND_LABELS, step.kind) ? t(KIND_LABELS[step.kind], { context: KIND_CONTEXT }) : (step?.kind ?? "");
  const name =
    step === null
      ? null
      : step.kind === "DECISION"
        ? (step.decision?.siteLabel ?? (step.decision?.site ? wordsOfIdentifier(step.decision.site) : null))
        : step.kind === "MODEL_CALL" || step.kind === "THINKING"
          ? (step.modelLabel ?? describeTraceModelName(step.modelCall?.modelName))
          : step.kind === "SUB_AGENT"
            ? (step.subAgent?.label ?? null)
            : step.kind === "WIDGET"
              ? step.widgetType
              : step.kind === "SIGNAL"
                ? describeTraceSignal(step.signal?.tag ?? step.signal?.kind ?? null, step.signal?.source ?? step.signalSource, null, (text, replacements) => t(text, { replacements }))
                : step.toolName;
  const state = step !== null ? readTraceStepState(step) : null;
  const startedAt = step !== null ? readTraceMoment(step.startedAt) : null;
  const facts = [
    step?.turnNumber != null ? t("Turn %number%", { replacements: { number: step.turnNumber } }) : null,
    startedAt !== null ? new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "medium" }).format(startedAt) : null,
    step?.durationMs != null ? format.duration(step.durationMs) : null,
    step?.messageId != null ? t("message #%id%", { replacements: { id: step.messageId } }) : null,
  ].filter((fact): fact is string => fact !== null);
  const isModelStep = step?.kind === "MODEL_CALL" || step?.kind === "THINKING";
  const isToolStep = step?.kind === "TOOL_CALL" || step?.kind === "SKILL_LOAD" || step?.kind === "TASK_PLAN";

  return (
    <DetailModal
      open={stepId !== null}
      onOpenChange={(open) => !open && onClose()}
      presentation="sheet"
      showViewControl={false}
      title={
        <span className="inline-flex flex-wrap items-center gap-2" data-testid="agent-step-detail-title">
          <span>{name ? `${kindLabel} · ${name}` : kindLabel || t("Step", { context: "agent-step-kind" })}</span>
          {state !== null && Object.hasOwn(STATE_LABELS, state) && step?.kind !== "DECISION" ? (
            <StatusBadge tone={STATE_LABELS[state].tone} label={t(STATE_LABELS[state].label, { context: STATE_CONTEXT })} />
          ) : null}
        </span>
      }
      description={facts.length > 0 ? facts.join(" · ") : undefined}
    >
      {stepId === null ? null : step === null ? (
        isLoading ? (
          <Skeleton className="h-40 w-full" />
        ) : (
          <div data-testid="agent-step-detail-unresolved" data-step-id={stepId}>
            <StatusCallout
              tone="info"
              title={t("This step could not be found in the conversation.")}
              description={
                <>
                  <span className="font-mono text-xs break-all">{stepId}</span>
                  <span className="mt-1 block">
                    {canSwitchToDebug
                      ? t("Some steps exist only with Debug switched on (a skill preload, a decision, a model call). It may also belong to a turn further back, to a truncated branch or to a sub-agent's own conversation.")
                      : t("It may belong to a turn further back (load earlier turns), to a truncated branch or to a sub-agent's own conversation.")}
                  </span>
                </>
              }
            />
          </div>
        )
      ) : (
        <div className="flex min-w-0 flex-col gap-4" data-testid="agent-step-detail" data-step-kind={step.kind} data-step-id={step.stepId}>
          {step.kind === "DECISION" ? <DecisionDetail step={step} /> : null}
          {isModelStep ? <ModelCallDetail step={step} /> : null}
          {isToolStep ? (
            <AgentTraceFrame frameAttributes={frameAttributes} className="flex min-w-0 flex-col gap-4">
              <ToolCallDetail step={step} />
            </AgentTraceFrame>
          ) : null}
          {step.kind === "SUB_AGENT" ? (
            <AgentTraceFrame frameAttributes={frameAttributes} className="flex min-w-0 flex-col gap-4">
              <SubAgentDetail step={step} />
            </AgentTraceFrame>
          ) : null}
          {!isModelStep && !isToolStep && step.kind !== "DECISION" && step.kind !== "SUB_AGENT" ? <PlainStepDetail step={step} /> : null}
          <InspectStepExtras step={step} showsDetailLink={false} showsModelCallFacts={false} showsOutcome={false} />
        </div>
      )}
    </DetailModal>
  );
};
