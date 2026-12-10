import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { FolderOpen, Workflow } from "lucide-react";
import { formatTraceClock, readTraceMoment } from "../../chat/trace/trace-format";
import { useTraceNow } from "../../chat/trace/trace-parts";
import type { AgentInspectStep } from "./agent-inspect-types";
import { AGENT_BACKGROUND_JOB_STATE, AGENT_BACKGROUND_JOB_STATE_CONTEXT } from "./BackgroundJobsPanel";
import { describeBackgroundJob } from "./background-job-words";
import { useAgentInspectScope } from "./inspect-scope";
import { useLiveRoundFacts } from "./live-round-facts";
import { composeOutcomeSentence, describeOutcomePhase, readDetachWait } from "./outcome-words";
import { DetachWaitBar, readJobDurationMs, useOutcomeWords } from "./StepOutcomeParts";

/**
 * The step is a counted run and gets its line at the step: a call of a background-job tool, a call that announced a
 * job or started one, counted by the server's rule (it detached, stored files, carries a notice, failed or held the
 * round past its window). A server without the rule counts every run; a job's result row is no run.
 */
export const isCountedRunStep = (step: AgentInspectStep): boolean => {
  if (step.kind !== "TOOL_CALL" || step.resultOfBackgroundJobId != null) return false;
  if (step.isCountedRun != null) return step.isCountedRun;
  return step.runsAsBackgroundJobTool === true || step.backgroundJob != null;
};

/** The step still runs: its call has not ended. */
const isStepRunning = (step: AgentInspectStep): boolean => {
  const status = (step.status ?? "").toUpperCase();
  return status === "RUNNING" || status === "PENDING";
};

const HINT_STATUSES: ReadonlySet<string> = new Set(["PARTIAL", "NOTHING", "STOPPED"]);

/**
 * The line of a counted run under its step, shown whether the step is open or not: "Run in the step" or "Job #7",
 * what it did, its files, how long and how it ended ("Finished with a hint"); while it runs, its live phase with a bar
 * against the phase's limit ("0:48 of at most 190 s, then in the background"); a job that outlives its round "goes on".
 * Over the detach window the wait follows as a bar. Nothing for a step that is no counted run.
 */
export const RoundRunLine = ({ step, isRoundRunning }: { step: AgentInspectStep; isRoundRunning: boolean }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { showInTab } = useAgentInspectScope();
  const liveFacts = useLiveRoundFacts();
  const job = step.backgroundJob ?? null;
  const isRunning = isStepRunning(step);
  const isJobRunning = job !== null && job.state === "RUNNING";
  const now = useTraceNow(isRunning || isJobRunning);
  const livePhase = isRunning ? (liveFacts?.livePhases?.find((phase) => phase.stepId === step.stepId || phase.toolCallMessageId === step.messageId) ?? null) : null;
  const fileCount = step.fileCount ?? 0;
  const outcome = step.outcome ?? null;
  const wait = readDetachWait(step);
  const jobLabel = job === null ? null : t("Job #%number%", { context: "agent-step-outcome", replacements: { number: job.id } });
  const jobDurationMs = job === null ? null : readJobDurationMs(job.startedAt, job.endedAt);

  let sentence: string;
  if (job !== null) sentence = describeBackgroundJob({ kind: job.kind, toolName: step.toolName ?? null, outcome, label: job.label }, words.translate);
  else if (isRunning && livePhase?.phaseKey) sentence = describeOutcomePhase(livePhase.phaseKey, words.translate);
  else if (outcome !== null) sentence = composeOutcomeSentence(outcome, words.translate, words.formatNumber);
  else sentence = t("Run in the step", { context: "agent-run-line" });

  // the live phase against its limit: "0:48 of at most 190 s, then in the background"
  const phaseStartedAt = livePhase !== null ? readTraceMoment(livePhase.phaseStartedAt) : null;
  const phaseElapsedMs = phaseStartedAt !== null ? Math.max(0, now - phaseStartedAt) : null;
  const phaseBudgetMs = livePhase?.budgetSeconds != null ? livePhase.budgetSeconds * 1000 : null;
  const goesToBackground = livePhase?.followedByKey === "backgroundJob";

  const outcomeHasHint = outcome !== null && (HINT_STATUSES.has(outcome.status) || outcome.issues.some((issue) => issue.severity !== "INFO"));
  const isFailed = outcome?.status === "FAILED" || (step.status ?? "").toUpperCase() === "FAILED" || job?.state === "FAILED" || job?.state === "TIMED_OUT";
  const stateBadge = isRunning ? (
    <StatusBadge tone="info" label={t("Running", { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} />
  ) : job !== null && job.state !== null && Object.hasOwn(AGENT_BACKGROUND_JOB_STATE, job.state) ? (
    <StatusBadge
      tone={AGENT_BACKGROUND_JOB_STATE[job.state as keyof typeof AGENT_BACKGROUND_JOB_STATE].tone}
      label={t(AGENT_BACKGROUND_JOB_STATE[job.state as keyof typeof AGENT_BACKGROUND_JOB_STATE].label, { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })}
    />
  ) : isFailed ? (
    <StatusBadge tone="danger" label={t("Failed", { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} />
  ) : outcomeHasHint ? (
    <StatusBadge tone="warning" label={t("Finished with a hint", { context: "agent-run-line" })} />
  ) : (
    <StatusBadge tone="success" label={t("Finished", { context: AGENT_BACKGROUND_JOB_STATE_CONTEXT })} />
  );

  return (
    <div className="flex min-w-0 flex-col gap-1.5 font-sans" data-slot="agent-run-line" data-run-kind={job !== null ? "JOB" : "IN_STEP"} data-running={isRunning || isJobRunning ? "true" : undefined}>
      <div
        className={cn(
          "flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 rounded-lg px-2.5 py-1.5 text-xs",
          isRunning || isJobRunning ? "bg-info/10 shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--info)_40%,transparent)]" : "bg-muted/60",
        )}
      >
        <Workflow aria-hidden className={cn("size-3.5 shrink-0", isRunning || isJobRunning ? "text-info" : "text-muted-foreground")} />
        <span className="shrink-0 font-semibold">{jobLabel ?? t("Run in the step", { context: "agent-run-line" })}</span>
        <span className="text-muted-foreground">·</span>
        <span className="min-w-0 flex-1 truncate" title={sentence}>
          {sentence}
        </span>
        {fileCount > 0 && showInTab && step.stepId ? (
          <button
            type="button"
            className="inline-flex items-center gap-1 font-semibold text-brand-emphasis hover:underline"
            onClick={() => showInTab("files", job !== null ? { backgroundJobId: job.id, turnNumber: step.turnNumber ?? undefined } : { stepId: step.stepId ?? undefined, turnNumber: step.turnNumber ?? undefined })}
            data-testid="agent-run-line-files"
          >
            <FolderOpen aria-hidden className="size-3" />
            {t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: fileCount })}
          </button>
        ) : null}
        {isRunning && phaseElapsedMs !== null ? (
          <span className="tabular-nums text-muted-foreground">
            {phaseBudgetMs !== null
              ? goesToBackground
                ? t("%elapsed% of at most %budget%, then in the background", {
                    context: "agent-run-line",
                    replacements: { elapsed: formatTraceClock(phaseElapsedMs), budget: words.format.duration(phaseBudgetMs) },
                  })
                : t("%elapsed% of at most %budget%", { context: "agent-run-line", replacements: { elapsed: formatTraceClock(phaseElapsedMs), budget: words.format.duration(phaseBudgetMs) } })
              : formatTraceClock(phaseElapsedMs)}
          </span>
        ) : job !== null && jobDurationMs !== null ? (
          <span className="tabular-nums text-muted-foreground">{t("%duration% in the background", { context: "agent-run-line", replacements: { duration: words.format.duration(jobDurationMs) } })}</span>
        ) : step.durationMs != null && !isRunning ? (
          <span className="tabular-nums text-muted-foreground">{words.format.duration(step.durationMs)}</span>
        ) : null}
        {isJobRunning && !isRoundRunning ? (
          <span className="font-semibold text-info" data-testid="agent-run-line-goes-on">
            {t("goes on after the round", { context: "agent-run-line" })}
          </span>
        ) : null}
        {stateBadge}
      </div>
      {isRunning && phaseElapsedMs !== null && phaseBudgetMs !== null && phaseBudgetMs > 0 ? (
        <div className="h-1.5 overflow-hidden rounded-full bg-muted" role="img" aria-label={t("Time of the phase against its limit", { context: "agent-run-line" })}>
          <div className="h-full rounded-full bg-info" style={{ width: `${Math.min(100, (phaseElapsedMs / phaseBudgetMs) * 100)}%` }} />
        </div>
      ) : null}
      {wait !== null && wait.exceeds ? (
        <div className="flex flex-col gap-1.5 rounded-lg bg-warning/10 px-2.5 py-2" data-slot="agent-run-line-wait">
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
          <DetachWaitBar wait={wait} jobLabel={jobLabel} jobDurationMs={jobDurationMs} />
        </div>
      ) : null}
    </div>
  );
};
