import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { FolderOpen, Hourglass } from "lucide-react";
import { type ReactNode, useCallback, useMemo } from "react";
import { createTraceFormat, readTraceMoment, type TraceFormat } from "../../chat/trace/trace-format";
import type { ConversationToolCallOutcome } from "../../contract/conversation-trace";
import type { AgentInspectStep } from "./agent-inspect-types";
import { InspectActionButton } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";
import {
  AGENT_NOTABLE_ISSUE_CONTEXT,
  AGENT_OUTCOME_STATUS,
  AGENT_OUTCOME_STATUS_CONTEXT,
  type AgentInspectStepWithRepeats,
  describeAttemptSubject,
  describeOutcomeCount,
  describeOutcomeFactLabel,
  describeOutcomeIssue,
  describeOutcomeNote,
  describeOutcomePhase,
  type DetachWait,
  formatByteSize,
  type OutcomeTranslate,
  readDetachWait,
} from "./outcome-words";

/** The words of the outcomes in the reader's language: the translation, numbers and durations of the screen. */
export interface OutcomeWords {
  translate: OutcomeTranslate;
  formatNumber: (value: number) => string;
  format: TraceFormat;
  locale: string | undefined;
}

export const useOutcomeWords = (): OutcomeWords => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const translate = useCallback<OutcomeTranslate>((text, options) => t(text, options), [t]);
  return useMemo(() => ({ translate, formatNumber: (value: number) => formatUiNumber(value), format: createTraceFormat(locale), locale }), [translate, locale]);
};

/** The attempt of a step as its chip text ("Logo 2/3"); null for a step outside a group. */
export const describeStepAttempt = (step: AgentInspectStep, translate: OutcomeTranslate): string | null => {
  if (step.attemptNumber == null || step.attemptCount == null || step.attemptCount < 2) return null;
  const subject = describeAttemptSubject(step.outcome ?? null, step.outcome?.attemptKey ?? null, translate);
  return `${subject ?? ""} ${step.attemptNumber}/${step.attemptCount}`.trim();
};

/**
 * The marks of a step's closed row, before its duration (the host binding `renderStepMeta`): the attempt ("Logo 1/3"),
 * the job it started ("Job #7"), how often it was repeated ("2×"), a wait over the detach window, and how its outcome
 * ended when not plainly done.
 */
export const buildStepOutcomeMarks = (step: AgentInspectStepWithRepeats, words: OutcomeWords, labels: { job: (id: number) => string; overWindow: string }): ReactNode[] => {
  const marks: ReactNode[] = [];
  const attempt = describeStepAttempt(step, words.translate);
  if (attempt !== null) {
    marks.push(
      <span key="attempt" className="rounded-full bg-muted px-1.5 py-px text-[11px] font-semibold text-muted-foreground" data-testid="agent-step-attempt">
        {attempt}
      </span>,
    );
  }
  if (step.backgroundJob) {
    marks.push(
      <span key="job" className="rounded-full bg-info/15 px-1.5 py-px text-[11px] font-semibold text-info" data-testid="agent-step-job">
        {labels.job(step.backgroundJob.id)}
      </span>,
    );
  }
  if ((step.repeatCount ?? 1) > 1) {
    marks.push(
      <span key="repeat" className="text-[11px] font-semibold text-muted-foreground tabular-nums" data-testid="agent-step-repeat">
        {`${step.repeatCount}×`}
      </span>,
    );
  }
  const pendingScanFileCount = step.pendingScanFileCount ?? 0;
  if (pendingScanFileCount > 0) {
    marks.push(
      <span key="scan" className="rounded-full bg-warning/15 px-1.5 py-px text-[11px] font-semibold text-foreground tabular-nums" data-testid="agent-step-pending-scan">
        {words.translate(m("%count% in the scan", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, replacements: { count: words.formatNumber(pendingScanFileCount) } })}
      </span>,
    );
  }
  const wait = readDetachWait(step);
  if (wait?.exceeds) {
    marks.push(
      <span key="wait" className="inline-flex items-center gap-1 text-[11px] font-semibold text-warning" title={labels.overWindow} data-testid="agent-step-over-window">
        <Hourglass className="size-3" aria-hidden />
      </span>,
    );
  }
  const status = step.outcome?.status ?? null;
  if (status !== null && status !== "DONE") {
    marks.push(
      <span key="status" data-testid="agent-step-outcome-status" data-status={status}>
        <StatusBadge tone={AGENT_OUTCOME_STATUS[status].tone} label={words.translate(AGENT_OUTCOME_STATUS[status].label, { context: AGENT_OUTCOME_STATUS_CONTEXT })} />
      </span>,
    );
  }
  return marks;
};

/**
 * The wait of a background-job tool's call as a bar: the detach window ("up to 30 s: as planned"), the time
 * over it ("3:01 min over: the round stood"), and the job that ran on in the background.
 */
export const DetachWaitBar = ({ wait, jobLabel, jobDurationMs }: { wait: DetachWait; jobLabel?: string | null; jobDurationMs?: number | null }) => {
  const { t } = useTranslate();
  const { format } = useOutcomeWords();
  const total = wait.foregroundMs + Math.max(0, jobDurationMs ?? 0);
  const percentOf = (milliseconds: number) => (total <= 0 ? 0 : (milliseconds / total) * 100);
  const insideMs = Math.min(wait.foregroundMs, wait.detachWindowMs);
  return (
    <div className="flex flex-col gap-1.5" data-slot="agent-step-wait" data-exceeds={wait.exceeds ? "true" : undefined}>
      <div className="flex h-2.5 overflow-hidden rounded-full bg-muted" role="img" aria-label={t("Time in the foreground against the detach window", { context: "agent-step-wait" })}>
        <div className="h-full bg-brand-emphasis/60" style={{ width: `${percentOf(insideMs)}%` }} />
        {wait.overMs > 0 ? <div className="h-full bg-warning" style={{ width: `${percentOf(wait.overMs)}%` }} /> : null}
        {jobDurationMs != null && jobDurationMs > 0 ? <div className="h-full bg-info/60" style={{ width: `${percentOf(jobDurationMs)}%` }} /> : null}
      </div>
      <div className="flex flex-wrap gap-x-4 gap-y-0.5 text-[11px] text-muted-foreground">
        <span>
          <span className="mr-1 inline-block size-2 rounded-full bg-brand-emphasis/60 align-middle" aria-hidden />
          {t("up to %duration%: as planned", { context: "agent-step-wait", replacements: { duration: format.duration(wait.detachWindowMs) } })}
        </span>
        {wait.overMs > 0 ? (
          <span className="font-semibold text-foreground">
            <span className="mr-1 inline-block size-2 rounded-full bg-warning align-middle" aria-hidden />
            {t("%duration% over it: the round stood", { context: "agent-step-wait", replacements: { duration: format.duration(wait.overMs) } })}
          </span>
        ) : null}
        {jobDurationMs != null && jobDurationMs > 0 ? (
          <span>
            <span className="mr-1 inline-block size-2 rounded-full bg-info/60 align-middle" aria-hidden />
            {t("%job% in the background · %duration%", {
              context: "agent-step-wait",
              replacements: { job: jobLabel ?? t("Background job", { context: "agent-background-jobs" }), duration: format.duration(jobDurationMs) },
            })}
          </span>
        ) : null}
      </div>
    </div>
  );
};

/** The duration of a job from its start to its end (or to now while it runs); null without a start. */
export const readJobDurationMs = (startedAt: string | null, endedAt: string | null): number | null => {
  const started = readTraceMoment(startedAt);
  if (started === null) return null;
  const ended = readTraceMoment(endedAt) ?? Date.now();
  return Math.max(0, ended - started);
};

/** A caption and its value in the outcome's facts. */
const OutcomeFact = ({ caption, children }: { caption: string; children: ReactNode }) => (
  <div className="flex min-w-0 flex-wrap items-baseline gap-x-2">
    <dt className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{caption}</dt>
    <dd className="min-w-0 break-words text-xs font-semibold text-foreground">{children}</dd>
  </div>
);

/** The folder of the files a call stored: the common directory of their paths; null without files. */
export const readOutcomeFolder = (outcome: ConversationToolCallOutcome): string | null => {
  const paths = outcome.fileReferences.map((reference) => reference.path);
  if (paths.length === 0) return null;
  const directories = paths.map((path) => path.split("/").slice(0, -1));
  const common: string[] = [];
  for (let position = 0; position < directories[0].length; position += 1) {
    const part = directories[0][position];
    if (directories.every((directory) => directory[position] === part)) common.push(part);
    else break;
  }
  return common.length === 0 ? null : common.join("/");
};

/** The files of an outcome and their size; null for an outcome without files. */
const describeOutcomeFiles = (outcome: ConversationToolCallOutcome, words: OutcomeWords, t: OutcomeTranslate): string | null => {
  const fileCount = outcome.fileReferences.length + outcome.omittedFileReferenceCount;
  if (fileCount === 0) return null;
  const byteCount = outcome.fileReferences.reduce((sum, reference) => sum + (reference.sizeBytes ?? 0), 0);
  const files = t("{count, plural, one {# file} other {# files}}", { context: "agent-step-outcome", count: fileCount });
  return byteCount > 0 ? `${files} · ${formatByteSize(byteCount, words.locale)}` : files;
};

/**
 * The facts of a step's outcome in its open row and in its detail: the order (the readable
 * arguments), the result (counts, files and their folder), the hints (issues and notes as sentences), the wait
 * against the detach window, and whether the work ran in the step or as a job. Nothing for a step without an outcome
 * and without a wait.
 */
export const StepOutcomeFacts = ({ step, showsFilesAction = true, showsWait = true }: { step: AgentInspectStep; showsFilesAction?: boolean; showsWait?: boolean }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { showInTab } = useAgentInspectScope();
  const outcome = step.outcome ?? null;
  const wait = readDetachWait(step);
  if (outcome === null && wait === null) return null;
  const files = outcome === null ? null : describeOutcomeFiles(outcome, words, t);
  const folder = outcome === null ? null : readOutcomeFolder(outcome);
  const job = step.backgroundJob ?? null;
  const jobLabel = job === null ? null : t("Job #%number%", { context: "agent-step-outcome", replacements: { number: job.id } });
  const issueLines = (outcome?.issues ?? []).map((issue) => ({ text: describeOutcomeIssue(issue, words.translate), severity: issue.severity, code: issue.reasonCode }));
  const noteLines = (outcome?.notes ?? []).map((note) => describeOutcomeNote(note, words.translate));
  return (
    <div className="flex min-w-0 flex-col gap-2 font-sans" data-slot="agent-step-outcome">
      {outcome !== null && (outcome.order.length > 0 || outcome.counts.length > 0 || files !== null) ? (
        <dl className="flex flex-col gap-1">
          {outcome.order.length > 0 ? (
            <OutcomeFact caption={t("Order", { context: "agent-step-outcome" })}>
              {outcome.order.map((fact) => `${describeOutcomeFactLabel(fact.labelKey, words.translate)} ${fact.value}`).join(" · ")}
            </OutcomeFact>
          ) : null}
          {outcome.counts.length > 0 || files !== null ? (
            <OutcomeFact caption={t("Result", { context: "agent-step-outcome" })}>
              {[...outcome.counts.map((count) => describeOutcomeCount(count, words.translate, words.formatNumber)), ...(files !== null && outcome.counts.length === 0 ? [files] : [])].join(" · ")}
              {folder !== null ? <span className="ml-2 font-mono font-normal text-muted-foreground">{folder}</span> : null}
            </OutcomeFact>
          ) : null}
        </dl>
      ) : null}
      {issueLines.length > 0 || noteLines.length > 0 ? (
        <ul className="flex flex-col gap-1 text-xs" data-slot="agent-step-outcome-hints">
          {issueLines.map((issue, position) => (
            <li key={`issue-${position}`} className={cn("flex items-baseline gap-1.5", issue.severity === "ERROR" ? "text-destructive" : issue.severity === "WARNING" ? "text-foreground" : "text-muted-foreground")}>
              <span className={cn("mt-1 inline-block size-1.5 shrink-0 rounded-full", issue.severity === "ERROR" ? "bg-destructive" : issue.severity === "WARNING" ? "bg-warning" : "bg-muted-foreground")} aria-hidden />
              <span className="min-w-0">
                {issue.text}
                <span className="ml-1.5 font-mono text-[10.5px] text-muted-foreground">{issue.code}</span>
              </span>
            </li>
          ))}
          {noteLines.map((note, position) => (
            <li key={`note-${position}`} className="flex items-baseline gap-1.5 text-muted-foreground">
              <span className="mt-1 inline-block size-1.5 shrink-0 rounded-full bg-info" aria-hidden />
              <span className="min-w-0">{note}</span>
            </li>
          ))}
        </ul>
      ) : null}
      {showsWait && wait !== null && wait.exceeds ? (
        <div className="flex flex-col gap-1.5 rounded-lg bg-warning/10 px-3 py-2">
          <p className="text-xs font-semibold">
            {job !== null
              ? t("Held the round for %duration%; only then did the rest run as %job% in the background.", {
                  context: "agent-step-outcome",
                  replacements: { duration: words.format.duration(wait.foregroundMs), job: jobLabel ?? "" },
                })
              : t("Held the round for %duration%, longer than the detach window of %window%.", {
                  context: "agent-step-outcome",
                  replacements: { duration: words.format.duration(wait.foregroundMs), window: words.format.duration(wait.detachWindowMs) },
                })}
          </p>
          <DetachWaitBar wait={wait} jobLabel={jobLabel} jobDurationMs={job === null ? null : readJobDurationMs(job.startedAt, job.endedAt)} />
        </div>
      ) : null}
      <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
        {step.runsAsBackgroundJobTool ? (
          <Tag size="sm">{job !== null ? t("%job% in the background", { context: "agent-step-outcome", replacements: { job: jobLabel ?? "" } }) : t("ran in the step, no background job", { context: "agent-step-outcome" })}</Tag>
        ) : null}
        {showsFilesAction && showInTab && files !== null && step.fileCount !== 0 && step.stepId ? (
          <InspectActionButton icon={<FolderOpen aria-hidden />} onClick={() => showInTab?.("files", { stepId: step.stepId, turnNumber: step.turnNumber ?? undefined })} testId="agent-step-show-files">
            {t("{count, plural, one {Show # file} other {Show # files}}", {
              context: "agent-step-outcome",
              // the one count of the conversation where the server sends it; else the files the outcome names
              count: step.fileCount ?? (outcome?.fileReferences.length ?? 0) + (outcome?.omittedFileReferenceCount ?? 0),
            })}
          </InspectActionButton>
        ) : null}
      </div>
    </div>
  );
};

/** The phases of a call as a timeline: each phase with its time, its limit and whether it held the round. */
export const OutcomePhaseTimeline = ({ outcome }: { outcome: ConversationToolCallOutcome }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  if (outcome.phases.length === 0) return null;
  const clock = new Intl.DateTimeFormat(words.locale, { timeStyle: "medium" });
  return (
    <ol className="flex flex-col gap-1.5 text-xs" data-slot="agent-step-phases">
      {outcome.phases.map((phase, position) => {
        const started = readTraceMoment(phase.startedAt);
        const ended = readTraceMoment(phase.endedAt);
        const durationMs = started !== null && ended !== null ? Math.max(0, ended - started) : null;
        const isOverBudget = durationMs !== null && phase.budgetSeconds !== null && durationMs > phase.budgetSeconds * 1000;
        return (
          <li key={`${phase.phaseKey}-${position}`} className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
            <span className="w-16 shrink-0 text-muted-foreground tabular-nums">{started !== null ? clock.format(started) : ""}</span>
            <span className="font-semibold">{describeOutcomePhase(phase.phaseKey, words.translate)}</span>
            {durationMs !== null ? <span className={cn("tabular-nums", isOverBudget && "font-semibold text-warning")}>{words.format.duration(durationMs)}</span> : null}
            {phase.budgetSeconds !== null ? (
              <span className="text-muted-foreground">{t("at most %seconds% s", { context: "agent-step-outcome", replacements: { seconds: formatUiNumber(phase.budgetSeconds) } })}</span>
            ) : null}
            <Tag size="sm">{phase.inForeground ? t("round waits", { context: "agent-step-outcome" }) : t("in the background", { context: "agent-step-outcome" })}</Tag>
            {phase.followedByKey ? (
              <span className="text-muted-foreground">→ {describeOutcomePhase(phase.followedByKey, words.translate)}</span>
            ) : null}
          </li>
        );
      })}
    </ol>
  );
};

/** The files an outcome names: path, role and size, at most the stored references, the rest counted. */
export const OutcomeFileList = ({ outcome, maxShown = 12 }: { outcome: ConversationToolCallOutcome; maxShown?: number }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  if (outcome.fileReferences.length === 0) return null;
  const shown = outcome.fileReferences.slice(0, maxShown);
  const moreCount = outcome.fileReferences.length - shown.length + outcome.omittedFileReferenceCount;
  return (
    <ul className="flex flex-col gap-1 text-xs" data-slot="agent-step-outcome-files">
      {shown.map((reference) => (
        <li key={reference.path} className="flex min-w-0 items-baseline gap-2">
          <span className="min-w-0 flex-1 truncate font-mono" title={reference.path}>
            {reference.path}
          </span>
          {reference.role ? <Tag size="sm">{reference.role}</Tag> : null}
          {reference.sizeBytes !== null ? <span className="shrink-0 text-muted-foreground tabular-nums">{formatByteSize(reference.sizeBytes, words.locale)}</span> : null}
        </li>
      ))}
      {moreCount > 0 ? <li className="text-muted-foreground">{t("{count, plural, one {and # more file} other {and # more files}}", { context: "agent-step-outcome", count: moreCount })}</li> : null}
    </ul>
  );
};
