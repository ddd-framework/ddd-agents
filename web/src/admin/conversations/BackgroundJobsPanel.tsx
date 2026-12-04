import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap, EmptyValue, StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Bot, Hourglass } from "lucide-react";
import { type ReactNode, useMemo } from "react";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { UntrustedContentText } from "../../chat/trace/UntrustedContentText";
import { mapAgentInspectBackgroundJobs } from "./agent-inspect-mappers";
import type { AgentInspectBackgroundJob } from "./agent-inspect-types";
import { useAgentInspectScope } from "./inspect-scope";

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
        <span className="truncate text-sm font-medium" title={backgroundJob.label}>
          {backgroundJob.label || t("Background job", { context: "agent-background-jobs" })}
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

/**
 * "Background jobs": every background job of the conversation's tree (a command after the detach window, a wake-up),
 * newest first, at most 200 — its kind and label, its state (the hint while it waits for the host), when it ran, its
 * deadline, its checks, how its end was reported (in words, the stored kind as tooltip), the tool that started it, its
 * outcome (third-party passages set apart as in the trace), and the provider's reference and workspace the owner's
 * chat never reads. A job a sub-agent started links to that conversation. Empty at trace level RESULT.
 */
export const BackgroundJobsPanel = () => {
  const { t } = useTranslate();
  const { api, conversationId, locale } = useAgentInspectScope();
  const query = api.useBackgroundJobsQuery({ conversationId });
  const backgroundJobs = useMemo(() => (query.data ? mapAgentInspectBackgroundJobs(query.data) : null), [query.data]);
  const formatMoment = useMemo(() => {
    const format = new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "medium" });
    return (value: string | null): string | null => {
      const moment = readTraceMoment(value);
      return moment === null ? null : format.format(moment);
    };
  }, [locale]);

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
