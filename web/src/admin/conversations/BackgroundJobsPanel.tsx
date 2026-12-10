import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap, EmptyValue, StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Bot, FolderOpen, Hourglass, ListTree } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import { Disclosure } from "../blocks/Disclosure";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { useTraceNow } from "../../chat/trace/trace-parts";
import { UntrustedContentText } from "../../chat/trace/UntrustedContentText";
import { mapAgentInspectBackgroundJobs, mapAgentInspectRuns } from "./agent-inspect-mappers";
import { describeBackgroundJob } from "./background-job-words";
import type { AgentInspectBackgroundJob, AgentInspectRun } from "./agent-inspect-types";
import { InspectActionButton } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";
import { useRunsRead } from "./optional-reads";
import { AGENT_OUTCOME_STATUS, AGENT_OUTCOME_STATUS_CONTEXT, composeOutcomeSentence, describeToolInWords, readDetachWait } from "./outcome-words";
import { filterChipClassName, RoundFilter } from "./RoundFilter";
import { RunsTimeline } from "./RunsTimeline";
import { DetachWaitBar, readJobDurationMs, useOutcomeWords } from "./StepOutcomeParts";

/** The translation context of the background job states. */
export const AGENT_BACKGROUND_JOB_STATE_CONTEXT = "agent-background-job-state";

/** The states of a background job as status badges (`AgentBackgroundJob::STATES`). */
export const AGENT_BACKGROUND_JOB_STATE = defineStatusMap(
  {
    RUNNING: { label: m("Running", { context: "agent-background-job-state" }), tone: "info" },
    SUCCEEDED: { label: m("Finished", { context: "agent-background-job-state" }), tone: "success" },
    FAILED: { label: m("Failed", { context: "agent-background-job-state" }), tone: "danger" },
    TIMED_OUT: { label: m("Timed out", { context: "agent-background-job-state" }), tone: "danger" },
    CANCELLED: { label: m("Stopped", { context: "agent-background-job-state" }), tone: "neutral" },
    LOST: { label: m("Lost", { context: "agent-background-job-state" }), tone: "warning" },
  },
  { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT },
);

type AgentBackgroundJobStateValue = keyof typeof AGENT_BACKGROUND_JOB_STATE;

/** The translation context of how a job's end was reported. */
export const AGENT_BACKGROUND_JOB_REPORT_CONTEXT = "agent-background-job-report";

/**
 * How the end of a job reached the conversation (`AgentBackgroundJob::REPORT_KINDS`), in words: told to the agent by a
 * notification, in a tool result or within the same step of a synchronous drive, or not at all because a stop or the
 * deletion of the conversation ended it.
 */
export const AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS: Readonly<Record<string, string>> = {
  NOTIFICATION: m("reported to the agent", { context: "agent-background-job-report" }),
  TOOL_RESULT: m("reported in a tool result", { context: "agent-background-job-report" }),
  SYNCHRONOUS_STEP: m("read in the same step", { context: "agent-background-job-report" }),
  AGENT_STOP: m("stopped by the agent", { context: "agent-background-job-report" }),
  OWNER_STOP: m("stopped by the owner", { context: "agent-background-job-report" }),
  TURN_STOP: m("stopped with the turn", { context: "agent-background-job-report" }),
  RUN_CANCEL: m("stopped with the cancelled run", { context: "agent-background-job-report" }),
  CONVERSATION_DELETED: m("conversation deleted", { context: "agent-background-job-report" }),
};

/**
 * How a job's end was reported, as a fact value: the words of the kind (the stored value as its tooltip, for the
 * diagnosis) and the moment; a kind this screen does not know reads as stored. Null while unreported.
 */
export const BackgroundJobReportValue = ({ reportKind, reportedAt }: { reportKind: string | null | undefined; reportedAt: string | null }) => {
  const { t } = useTranslate();
  if (!reportKind) return null;
  const label = Object.hasOwn(AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS, reportKind)
    ? t(AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS[reportKind], { context: AGENT_BACKGROUND_JOB_REPORT_CONTEXT })
    : reportKind;
  return (
    <span data-testid="agent-background-job-report" data-report-kind={reportKind}>
      <span title={reportKind}>{label}</span>
      {reportedAt ? ` · ${reportedAt}` : null}
    </span>
  );
};

const isKnownBackgroundJobState = (state: string | null): state is AgentBackgroundJobStateValue =>
  state !== null && Object.hasOwn(AGENT_BACKGROUND_JOB_STATE, state);

interface BackgroundJobRowProps {
  backgroundJob: AgentInspectBackgroundJob;
  formatMoment: (value: string | null) => string | null;
}

/**
 * One fact of a job's row: a quiet label and its value; nothing without a value. A `breakable` value (a provider's
 * reference, a workspace key) breaks anywhere instead of running off a narrow screen (390 px wide).
 */
const BackgroundJobFact = ({ label, value, breakable = false }: { label: string; value: ReactNode; breakable?: boolean }) =>
  value === null || value === undefined || value === "" ? null : (
    <span className={breakable ? "min-w-0 break-all" : "whitespace-nowrap"}>
      <span className="text-muted-foreground">{label} </span>
      <span className="tabular-nums">{value}</span>
    </span>
  );

const BackgroundJobRow = ({ backgroundJob, formatMoment }: BackgroundJobRowProps) => {
  const { t } = useTranslate();
  const { linkComponent: Link, conversationId, buildConversationHref } = useAgentInspectScope();
  const state = backgroundJob.state;
  // the jobs of the whole tree belong to its root: a job is a sub-agent's when another conversation than the root started
  // it (the inspected one may be a sub-agent itself); without the root's id the inspected conversation stands in
  const startedByConversationId = backgroundJob.startedByConversationId;
  const rootConversationId = backgroundJob.rootConversationId ?? conversationId;
  const isSubAgent = startedByConversationId !== null && startedByConversationId !== rootConversationId;
  // no link to the conversation on screen
  const subAgentHref =
    isSubAgent && startedByConversationId !== null && startedByConversationId !== conversationId ? (buildConversationHref?.(startedByConversationId) ?? null) : null;
  const isWaitingForHost = state === "RUNNING" && backgroundJob.liveStatus === "WAITING_FOR_HOST";
  const startedAt = formatMoment(backgroundJob.startedAt);
  const endedAt = formatMoment(backgroundJob.endedAt);
  return (
    <li className="flex flex-col gap-1.5 px-3 py-2.5" data-testid="agent-background-job" data-background-job-id={backgroundJob.id}>
      <div className="flex min-w-0 flex-wrap items-center gap-2">
        {backgroundJob.kind ? <Tag size="sm">{backgroundJob.kind}</Tag> : null}
        {/* the stored label is the provider's English text for the agent: the tooltip, for the diagnosis */}
        <span className="truncate text-sm font-medium" title={backgroundJob.label || undefined}>
          {describeBackgroundJob({ kind: backgroundJob.kind, toolName: backgroundJob.toolName, label: backgroundJob.label }, (text, options) => t(text, options))}
        </span>
        <span className="text-xs text-muted-foreground tabular-nums">#{backgroundJob.id}</span>
        {isKnownBackgroundJobState(state) ? (
          <StatusBadge tone={AGENT_BACKGROUND_JOB_STATE[state].tone} label={t(AGENT_BACKGROUND_JOB_STATE[state].label, { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} />
        ) : state ? (
          <StatusBadge tone="neutral" label={state} />
        ) : null}
        {isWaitingForHost ? <StatusBadge tone="warning" label={t("Waits for the host", { context: "agent-background-jobs" })} /> : null}
        {backgroundJob.delivery === "WITHOUT_RESUME" ? <Tag size="sm">{t("read later", { context: "agent-background-jobs" })}</Tag> : null}
        {isSubAgent ? (
          <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
            <Bot aria-hidden className="size-3" />
            {subAgentHref !== null ? (
              <Link href={subAgentHref} className="underline-offset-2 hover:underline">
                {t("by a sub-agent", { context: "agent-background-jobs" })}
              </Link>
            ) : (
              t("by a sub-agent", { context: "agent-background-jobs" })
            )}
          </span>
        ) : null}
      </div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
        <span className="inline-flex items-center gap-1 whitespace-nowrap tabular-nums">
          <Hourglass aria-hidden className="size-3.5 text-muted-foreground" />
          {startedAt === null ? <EmptyValue /> : endedAt === null ? startedAt : `${startedAt} – ${endedAt}`}
        </span>
        <BackgroundJobFact label={t("due", { context: "agent-background-jobs" })} value={formatMoment(backgroundJob.dueAt)} />
        <BackgroundJobFact label={t("limit", { context: "agent-background-jobs" })} value={formatMoment(backgroundJob.deadlineAt)} />
        {/* a job without checks (a tool call, a timer) shows no "checks 0" */}
        <BackgroundJobFact
          label={t("checks", { context: "agent-background-jobs" })}
          value={backgroundJob.checkCount > 0 || backgroundJob.lastCheckedAt ? formatUiNumber(backgroundJob.checkCount) : null}
        />
        <BackgroundJobFact label={t("last check", { context: "agent-background-jobs" })} value={formatMoment(backgroundJob.lastCheckedAt)} />
        <BackgroundJobFact label={t("next check", { context: "agent-background-jobs" })} value={state === "RUNNING" ? formatMoment(backgroundJob.nextCheckAt) : null} />
        <BackgroundJobFact
          label={t("end", { context: "agent-background-jobs" })}
          value={backgroundJob.reportKind === null ? null : <BackgroundJobReportValue reportKind={backgroundJob.reportKind} reportedAt={formatMoment(backgroundJob.reportedAt)} />}
        />
        <BackgroundJobFact
          label={t("started by the tool", { context: "agent-background-jobs" })}
          value={backgroundJob.toolName ? <code className="font-mono text-xs" title={backgroundJob.toolName}>{backgroundJob.toolName}</code> : null}
        />
      </div>
      {backgroundJob.liveNote ? <p className="text-xs text-muted-foreground">{backgroundJob.liveNote}</p> : null}
      {backgroundJob.outcome?.text ? (
        <pre className="max-h-40 overflow-auto whitespace-pre-wrap rounded-lg bg-muted px-2.5 py-2 text-xs" data-testid="agent-background-job-outcome">
          <UntrustedContentText text={backgroundJob.outcome.text} />
        </pre>
      ) : null}
      {backgroundJob.reference || backgroundJob.workspaceKey ? (
        <div className="flex flex-wrap gap-x-4 gap-y-1 font-mono text-[11.5px] text-muted-foreground">
          <BackgroundJobFact label={t("reference", { context: "agent-background-jobs" })} value={backgroundJob.reference} breakable />
          <BackgroundJobFact label={t("workspace", { context: "agent-background-jobs" })} value={backgroundJob.workspaceKey} breakable />
        </div>
      ) : null}
    </li>
  );
};

/** The stored statuses of a call that ended in its step, as the job states read them. */
const IN_STEP_STATES: Readonly<Record<string, AgentBackgroundJobStateValue>> = {
  COMPLETED: "SUCCEEDED",
  FAILED: "FAILED",
  ERROR: "FAILED",
  CANCELLED: "CANCELLED",
  TIMED_OUT: "TIMED_OUT",
  RUNNING: "RUNNING",
};

/**
 * One run of a background-job tool: its sentence from the outcome of the call that started it (else the job's
 * label, else the tool in words), "Job #7" or "ran in the step", its state, round, times and the wait against the
 * detach window, its files as a link into "Workspace", the link to its step, and the job's stored facts folded below.
 */
const RunRow = ({ run, formatMoment }: { run: AgentInspectRun; formatMoment: (value: string | null) => string | null }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { showInTab, openStepDetail } = useAgentInspectScope();
  const job = run.backgroundJob;
  const sentence = run.outcome
    ? composeOutcomeSentence(run.outcome, words.translate, words.formatNumber)
    : job !== null
      ? describeBackgroundJob({ kind: job.kind, toolName: job.toolName ?? run.toolName, label: job.label }, words.translate)
      : describeToolInWords(run.toolName, null) || t("Background job", { context: "agent-background-jobs" });
  const state: AgentBackgroundJobStateValue | null =
    job !== null ? (isKnownBackgroundJobState(job.state) ? job.state : null) : run.state !== null && Object.hasOwn(IN_STEP_STATES, run.state) ? IN_STEP_STATES[run.state] : null;
  const outcomeStatus = run.outcome?.status ?? null;
  const wait = readDetachWait(run);
  const startedAt = formatMoment(run.startedAt);
  const endedAt = formatMoment(run.endedAt);
  const jobLabel = job !== null ? t("Job #%number%", { context: "agent-step-outcome", replacements: { number: job.id } }) : null;
  return (
    <li className="flex flex-col gap-1.5 px-3 py-2.5" data-testid="agent-run" data-run-kind={run.kind} data-background-job-id={job?.id ?? undefined}>
      <div className="flex min-w-0 flex-wrap items-center gap-2">
        <span className="min-w-0 flex-1 text-sm font-semibold">{sentence}</span>
        {jobLabel !== null ? (
          <span className="rounded-full bg-info/15 px-1.5 py-px text-[11px] font-semibold text-info">{jobLabel}</span>
        ) : (
          <Tag size="sm">{t("ran in the step", { context: "agent-run" })}</Tag>
        )}
        {state !== null ? <StatusBadge tone={AGENT_BACKGROUND_JOB_STATE[state].tone} label={t(AGENT_BACKGROUND_JOB_STATE[state].label, { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} /> : null}
        {outcomeStatus !== null && outcomeStatus !== "DONE" ? (
          <StatusBadge tone={AGENT_OUTCOME_STATUS[outcomeStatus].tone} label={t(AGENT_OUTCOME_STATUS[outcomeStatus].label, { context: AGENT_OUTCOME_STATUS_CONTEXT })} />
        ) : null}
      </div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
        {run.turnNumber !== null ? <span className="text-muted-foreground">{t("Round %number%", { context: "agent-round", replacements: { number: run.turnNumber } })}</span> : null}
        <span className="inline-flex items-center gap-1 whitespace-nowrap tabular-nums">
          <Hourglass aria-hidden className="size-3.5 text-muted-foreground" />
          {startedAt === null ? <EmptyValue /> : endedAt === null ? startedAt : `${startedAt} – ${endedAt}`}
        </span>
        {run.durationMs !== null ? <span className="tabular-nums">{words.format.duration(run.durationMs)}</span> : null}
        <BackgroundJobFact
          label={t("in the foreground", { context: "agent-run" })}
          value={run.foregroundMs !== null && job !== null ? words.format.duration(run.foregroundMs) : null}
        />
      </div>
      {wait !== null && (wait.exceeds || job !== null) ? (
        <DetachWaitBar wait={wait} jobLabel={jobLabel} jobDurationMs={job === null ? null : readJobDurationMs(job.startedAt, job.endedAt)} />
      ) : null}
      <div className="flex flex-wrap items-center gap-1.5">
        {run.fileCount > 0 && showInTab ? (
          <InspectActionButton
            icon={<FolderOpen aria-hidden />}
            onClick={() => showInTab("files", job !== null ? { backgroundJobId: job.id } : { stepId: run.stepId ?? undefined, turnNumber: run.turnNumber ?? undefined })}
            testId="agent-run-files"
          >
            {t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: run.fileCount })}
          </InspectActionButton>
        ) : null}
        {run.stepId !== null ? (
          <InspectActionButton icon={<ListTree aria-hidden />} onClick={() => openStepDetail(run.stepId as string)} testId="agent-run-step">
            {t("To the step", { context: "agent-workspace" })}
          </InspectActionButton>
        ) : null}
      </div>
      {job !== null ? (
        <Disclosure size="sm" title={t("Facts of the job", { context: "agent-run" })}>
          <ul>
            <BackgroundJobRow backgroundJob={job} formatMoment={formatMoment} />
          </ul>
        </Disclosure>
      ) : null}
    </li>
  );
};

/** The state filter of the runs: all, running, finished, with a hint. */
export type AgentRunStateFilter = "ALL" | "RUNNING" | "FINISHED" | "WITH_HINT";

/** A run still runs: its job runs, or the call that ended in no job has not ended. */
export const isRunRunning = (run: AgentInspectRun): boolean =>
  run.backgroundJob !== null ? run.backgroundJob.state === "RUNNING" : run.state === "RUNNING" || (run.endedAt === null && run.state === null);

/** A run with a hint: an outcome other than done, an issue or a note, or a foreground over its detach window. */
export const hasRunHint = (run: AgentInspectRun): boolean => {
  const outcome = run.outcome;
  if (outcome !== null && (outcome.status !== "DONE" || outcome.issues.length > 0 || outcome.notes.length > 0)) return true;
  return readDetachWait(run)?.exceeds === true;
};

const matchesRunStateFilter = (run: AgentInspectRun, filter: AgentRunStateFilter): boolean =>
  filter === "ALL" ? true : filter === "RUNNING" ? isRunRunning(run) : filter === "FINISHED" ? !isRunRunning(run) : hasRunHint(run);

/**
 * The runs of the conversation: every call of a background-job tool, detached or ended in
 * its step, newest first, with a round filter. Read from `GET /{id}/runs`.
 */
const RunsList = ({ turnNumber, onTurnNumberChange, formatMoment }: { turnNumber: number | null; onTurnNumberChange: (turnNumber: number | null) => void; formatMoment: (value: string | null) => string | null }) => {
  const { t } = useTranslate();
  const { api, conversationId, openStepDetail, locale } = useAgentInspectScope();
  const query = useRunsRead(api, { conversationId, turnNumber: turnNumber ?? undefined });
  const words = useOutcomeWords();
  const runs = useMemo(() => (query.data ? mapAgentInspectRuns(query.data) : null), [query.data]);
  const [stateFilter, setStateFilter] = useState<AgentRunStateFilter>("ALL");
  const nowMs = useTraceNow(runs?.runs.some(isRunRunning) ?? false);
  if (query.isError) {
    return (
      <StatusCallout
        tone="destructive"
        title={t("The background jobs could not be loaded", { context: "agent-background-jobs" })}
        description={normalizeDddError(query.error, t("The background jobs could not be loaded.", { context: "agent-background-jobs" })).message}
      />
    );
  }
  if (runs === null) return <Skeleton className="h-32 w-full rounded-2xl" />;
  const allCount = runs.countedRunCount;
  const stateFilters: { value: AgentRunStateFilter; label: string; count: number }[] = [
    { value: "ALL", label: t("All", { context: "agent-run-filter" }), count: runs.runs.length },
    { value: "RUNNING", label: t("Running", { context: "agent-run-filter" }), count: runs.runs.filter(isRunRunning).length },
    { value: "FINISHED", label: t("Finished", { context: "agent-run-filter" }), count: runs.runs.filter((run) => !isRunRunning(run)).length },
    { value: "WITH_HINT", label: t("With a hint", { context: "agent-run-filter" }), count: runs.runs.filter(hasRunHint).length },
  ];
  const shownRuns = runs.runs.filter((run) => matchesRunStateFilter(run, stateFilter));
  // a short run (no job, no file, no notice, inside the window) is listed apart and not counted
  const countedRuns = shownRuns.filter((run) => run.isCounted);
  const shortRuns = shownRuns.filter((run) => !run.isCounted);
  return (
    <div className="flex flex-col gap-2" data-testid="agent-runs-panel">
      <RunsTimeline runs={runs.runs} turnNumber={turnNumber} nowMs={nowMs} locale={locale} formatDuration={words.format.duration} onOpenStep={openStepDetail} />
      <div className="flex flex-wrap items-center gap-2">
        <RoundFilter roundCounts={runs.roundCounts} allCount={allCount} value={turnNumber} onChange={onTurnNumberChange} />
        {runs.runs.length > 0 ? (
          <div className="flex min-w-0 items-center gap-1.5 overflow-x-auto pb-0.5" role="group" aria-label={t("State", { context: "agent-run-filter" })} data-testid="agent-run-state-filter">
            {stateFilters.map((filter) => (
              <button
                key={filter.value}
                type="button"
                className={filterChipClassName(stateFilter === filter.value)}
                aria-pressed={stateFilter === filter.value}
                onClick={() => setStateFilter(filter.value)}
                data-state-filter={filter.value}
              >
                {filter.label}
                <span className="tabular-nums opacity-70">{formatUiNumber(filter.count)}</span>
              </button>
            ))}
          </div>
        ) : null}
      </div>
      <p className="text-xs text-muted-foreground">
        {t("Every run, newest first: detached as a job, or ended within its step. Short runs are listed below and not counted.", { context: "agent-run" })}
      </p>
      {runs.runs.length === 0 ? (
        <StatusCallout
          tone="info"
          title={t("No background jobs", { context: "agent-background-jobs" })}
          description={t("No tool call of this conversation left work running in the background.", { context: "agent-background-jobs" })}
        />
      ) : shownRuns.length === 0 ? (
        <p className="text-xs text-muted-foreground" data-testid="agent-runs-none-matching">{t("No run matches the filter.", { context: "agent-run-filter" })}</p>
      ) : (
        <>
          {countedRuns.length > 0 ? (
            <Card className="gap-0 py-0">
              <CardContent className="px-0">
                <ul className="divide-y divide-border">
                  {countedRuns.map((run, position) => (
                    <RunRow key={`${run.kind}-${run.backgroundJob?.id ?? run.toolCallMessageId ?? position}`} run={run} formatMoment={formatMoment} />
                  ))}
                </ul>
              </CardContent>
            </Card>
          ) : null}
          {shortRuns.length > 0 ? (
            <Disclosure
              size="sm"
              title={t("{count, plural, one {# short run · not counted} other {# short runs · not counted}}", { context: "agent-run", count: shortRuns.length })}
              className="agent-runs-short"
            >
              <p className="mb-1.5 text-xs text-muted-foreground">
                {t("Ended in their step within the detach window, without a file and without a notice.", { context: "agent-run" })}
              </p>
              <Card className="gap-0 py-0">
                <CardContent className="px-0">
                  <ul className="divide-y divide-border">
                    {shortRuns.map((run, position) => (
                      <RunRow key={`short-${run.toolCallMessageId ?? position}`} run={run} formatMoment={formatMoment} />
                    ))}
                  </ul>
                </CardContent>
              </Card>
            </Disclosure>
          ) : null}
        </>
      )}
    </div>
  );
};

/**
 * "Background jobs": every background job of the conversation's tree (a command after the detach window, a wake-up),
 * newest first, at most 200 — its kind and label, its state (the hint while it waits for the host), when it ran, its
 * deadline, its checks, how its end was reported (in words, the stored kind as tooltip), the tool that started it, its
 * outcome (third-party passages set apart as in the trace), and the provider's reference and workspace the owner's
 * chat never reads. A job a sub-agent started links to that conversation. Empty at trace level RESULT.
 */
export const BackgroundJobsPanel = ({ turnNumber = null, onTurnNumberChange }: { turnNumber?: number | null; onTurnNumberChange?: (turnNumber: number | null) => void } = {}) => {
  const { t } = useTranslate();
  const { api, conversationId, locale } = useAgentInspectScope();
  const hasRuns = api.useRunsQuery !== undefined;
  const query = api.useBackgroundJobsQuery({ conversationId }, { skip: hasRuns });
  const backgroundJobs = useMemo(() => (query.data ? mapAgentInspectBackgroundJobs(query.data) : null), [query.data]);
  const formatMoment = useMemo(() => {
    const format = new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "medium" });
    return (value: string | null): string | null => {
      const moment = readTraceMoment(value);
      return moment === null ? null : format.format(moment);
    };
  }, [locale]);

  if (hasRuns) return <RunsList turnNumber={turnNumber} onTurnNumberChange={onTurnNumberChange ?? (() => undefined)} formatMoment={formatMoment} />;
  if (query.isError) {
    return (
      <StatusCallout
        tone="destructive"
        title={t("The background jobs could not be loaded", { context: "agent-background-jobs" })}
        description={normalizeDddError(query.error, t("The background jobs could not be loaded.", { context: "agent-background-jobs" })).message}
      />
    );
  }
  if (backgroundJobs === null) return <Skeleton className="h-32 w-full rounded-2xl" />;
  if (backgroundJobs.length === 0) {
    return (
      <StatusCallout
        tone="info"
        title={t("No background jobs", { context: "agent-background-jobs" })}
        description={t("No tool call of this conversation left work running in the background.", { context: "agent-background-jobs" })}
      />
    );
  }
  return (
    <div className="flex flex-col gap-2" data-testid="agent-background-jobs-panel">
      <p className="text-xs text-muted-foreground">{t("Every background job of the conversation and its sub-agents, newest first.", { context: "agent-background-jobs" })}</p>
      <Card className="gap-0 py-0">
        <CardContent className="px-0">
          <ul className="divide-y divide-border">
            {backgroundJobs.map((backgroundJob) => (
              <BackgroundJobRow key={backgroundJob.id} backgroundJob={backgroundJob} formatMoment={formatMoment} />
            ))}
          </ul>
        </CardContent>
      </Card>
    </div>
  );
};
