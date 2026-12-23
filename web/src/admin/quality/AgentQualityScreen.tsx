import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { DeltaText, MetricGrid, MetricTile, NoteList, type NoteItem } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell, formatDateTime } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Button, Card, CardContent, cn, type PageLinkComponent, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronLeft, ChevronRight, CircleCheck, CircleX, FlaskConical, PartyPopper, TriangleAlert } from "lucide-react";
import { Fragment, type ReactNode, useMemo } from "react";
import { ScreenHead } from "../shared/ScreenHead";
import { formatShare } from "../control-panel/control-panel-statistics";
import { resolveAdminPeriod } from "../period/admin-period";
import { AdminPeriodControl } from "../period/AdminPeriodControl";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { effectiveEvalRunStatusOf, evalRunKindLabelOf, isActiveEvalRunStatus } from "../evals/agent-evals-format";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentQualityApi } from "./agent-quality-api";
import {
  abortedAndExpiredTurnCountOf,
  AGENT_QUALITY_FAILURE_KIND_DEFINITIONS,
  agentQualityFailureSubjectOf,
  evalRunModelNamesOf,
  formatQualityDuration,
  groupAgentQualityFailuresByKind,
  isKnownAgentQualityFailureKind,
  qualityFigureChangeOf,
  UNKNOWN_FAILURE_KIND_ICON,
} from "./agent-quality-format";
import type { AgentQualityEvalRunSummary, AgentQualityFailuresResponse, AgentQualitySummary } from "./agent-quality-types";

/** The URL keys of the screen: the period (`period`, `from`, `to`) and how many of the newest evaluation runs are skipped. */
export const AGENT_QUALITY_URL_KEYS = ["period", "from", "to", "runsOffset"] as const;

export interface AgentQualityScreenProps {
  /** `createAgentQualityApi(…)` of the host. */
  api: AgentQualityApi;
  /** Where the period and the page of the runs live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** The page title; default "Quality". Already translated. */
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's own content (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The link of a conversation in the host's agent screens; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** The host's route of one evaluation run (`AgentQualityEvalRunScreen`); `null` / absent = the runs are not links. */
  buildEvalRunHref?: (evalRunId: number) => string | null;
  /** Evaluation runs per page (default 8, at most 200). */
  evalRunsPageSize?: number;
  /** The host's display name of a model by its catalog name ("GPT-6 Luna"); null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
}

/** The parts a quality read may name as not readable, as the screen words them. */
const UNAVAILABLE_PART_LABELS: Readonly<Record<string, string>> = {
  toolCalls: m("tool calls", { context: "agent-quality-part" }),
  errorRows: m("error rows", { context: "agent-quality-part" }),
  turnEnds: m("turn ends", { context: "agent-quality-part" }),
  stuckRuns: m("stuck runs", { context: "agent-quality-part" }),
  purposeRuns: m("purposed runs", { context: "agent-quality-part" }),
  evalRuns: m("evaluation runs", { context: "agent-quality-part" }),
};

const countText = (value: number | null | undefined): string => (typeof value === "number" ? formatUiNumber(value) : "–");

interface QualityTilesProps {
  summary: AgentQualitySummary | null;
  isLoading: boolean;
}

const QualityTiles = ({ summary, isLoading }: QualityTilesProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const figures = summary?.figures ?? null;
  const previous = summary?.previousFigures ?? null;
  const comparedText = t("against the period before");
  const abortedAndExpired = abortedAndExpiredTurnCountOf(figures);
  const latestRun = summary?.latestEvalRun ?? null;
  // what the newest run covers: its own label, else the kind of its command (the command itself is never shown)
  const latestRunKindLabel = evalRunKindLabelOf(latestRun?.command);
  const latestRunLabel =
    typeof latestRun?.suiteLabel === "string" && latestRun.suiteLabel.trim() !== "" ? latestRun.suiteLabel : latestRunKindLabel !== null ? t(latestRunKindLabel, { context: "agent-eval-run-kind" }) : "";
  const deltaOf = (current: number | null | undefined, before: number | null | undefined) => {
    const change = qualityFigureChangeOf(current, before);
    return change === null ? undefined : <DeltaText value={change} preference="lower" title={comparedText} />;
  };
  return (
    <MetricGrid columns={3} isLoading={isLoading} skeletonCount={6}>
      <MetricTile
        label={t("Conversations with a failure")}
        value={countText(figures?.conversationsWithFailureCount)}
        delta={deltaOf(figures?.conversationsWithFailureCount, previous?.conversationsWithFailureCount)}
        hint={t("An error row or a failed tool call")}
      />
      <MetricTile label={t("Tool timeouts")} value={countText(figures?.toolTimeoutCount)} delta={deltaOf(figures?.toolTimeoutCount, previous?.toolTimeoutCount)} hint={t("Calls that ran into their time limit")} />
      <MetricTile
        label={t("Aborted or expired turns")}
        value={countText(abortedAndExpired)}
        delta={deltaOf(abortedAndExpired, abortedAndExpiredTurnCountOf(previous))}
        hint={
          abortedAndExpired === null
            ? t("No turn events in this period")
            : t("%aborted% aborted · %expired% expired", { replacements: { aborted: countText(figures?.abortedTurnCount ?? 0), expired: countText(figures?.expiredTurnCount ?? 0) } })
        }
      />
      <MetricTile
        label={t("Purposes finished")}
        value={formatShare(summary?.purposeFinishRate, locale)}
        hint={
          typeof summary?.purposeRunCount === "number"
            ? t("%finished% of %runs% purposed runs", { replacements: { finished: countText(summary.finishedPurposeRunCount ?? 0), runs: countText(summary.purposeRunCount) } })
            : t("Not readable")
        }
      />
      <MetricTile
        label={t("Eval cases green")}
        value={latestRun !== null ? `${countText(latestRun.casesPassed ?? 0)} / ${countText(latestRun.casesJudged ?? 0)}` : "–"}
        hint={latestRun !== null ? [latestRunLabel, formatDateTime(latestRun.startedAt ?? null, "")].filter((part) => typeof part === "string" && part !== "").join(" · ") : t("No evaluation run recorded")}
      />
      <MetricTile
        label={t("Negative ratings")}
        value={summary?.isSatisfactionCaptured === true ? countText(summary.thumbsDownCount) : <span className="text-base font-medium text-muted-foreground">{t("Not captured")}</span>}
        hint={summary?.isSatisfactionCaptured === true ? t("Answers rated negatively") : t("No rating of an answer is stored")}
      />
    </MetricGrid>
  );
};

interface FailuresCardProps extends Pick<AgentQualityScreenProps, "linkComponent" | "buildConversationHref" | "describeModelName"> {
  response: AgentQualityFailuresResponse | null;
  isLoading: boolean;
  error: unknown;
}

const FailuresCard = ({ response, isLoading, error, linkComponent, buildConversationHref, describeModelName }: FailuresCardProps) => {
  const { t } = useTranslate();
  const sections = useMemo(() => groupAgentQualityFailuresByKind(response?.failures), [response]);
  const notes: NoteItem[] = [];
  if (response?.isTruncated === true) notes.push({ id: "truncated", tone: "warning", text: t("A read reached its row limit: the counts are a lower bound.") });
  const unavailableParts = response?.unavailableParts ?? [];
  if (unavailableParts.length > 0) {
    notes.push({
      id: "unavailable",
      tone: "warning",
      text: t("Not readable in this period: %parts%.", { replacements: { parts: unavailableParts.map((part) => (UNAVAILABLE_PART_LABELS[part] !== undefined ? t(UNAVAILABLE_PART_LABELS[part], { context: "agent-quality-part" }) : part)).join(", ") } }),
    });
  }
  return (
    <Card data-slot="agent-quality-failures" className="gap-0 py-0">
      <CardContent className="px-2 py-4">
        <div className="px-3 pb-2">
          <h2 className="text-base font-semibold">{t("Failures by kind")}</h2>
          <p className="text-sm text-muted-foreground">{t("Grouped by kind and by the tool or model they happened with, each with its newest conversation.")}</p>
        </div>
        <NoteList notes={notes} className="px-3 pb-2" />
        {error !== undefined && response === null ? (
          <StatusCallout size="compact" tone="destructive" className="mx-3" title={t("The failures could not be loaded.")} description={normalizeDddError(error, "").message} />
        ) : isLoading ? (
          <div className="space-y-2 px-3">
            <Skeleton className="h-9 w-full" />
            <Skeleton className="h-9 w-full" />
            <Skeleton className="h-9 w-full" />
          </div>
        ) : sections.length === 0 ? (
          <div className="flex flex-col items-center gap-2 px-3 py-10 text-center">
            <PartyPopper aria-hidden className="size-6 text-muted-foreground" />
            <p className="text-sm text-muted-foreground">{t("No failure in this period.")}</p>
          </div>
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Tool or model")}</TableHead>
                <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Count", { context: "agent-quality" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Newest conversation")}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Latest", { context: "agent-quality" })}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {sections.map((section) => {
                const definition = isKnownAgentQualityFailureKind(section.kind) ? AGENT_QUALITY_FAILURE_KIND_DEFINITIONS[section.kind] : null;
                const KindIcon = definition?.icon ?? UNKNOWN_FAILURE_KIND_ICON;
                return (
                  <Fragment key={section.kind}>
                    <TableRow data-slot="agent-quality-failure-kind" data-kind={section.kind} className="bg-tint hover:bg-tint">
                      <TableCell className="px-3 py-2 whitespace-normal">
                        <span className="flex items-center gap-2 text-sm font-semibold">
                          <KindIcon aria-hidden className="size-4 shrink-0 text-destructive" />
                          {definition !== null ? t(definition.label, { context: "agent-failure-kind" }) : section.kind}
                        </span>
                        {definition !== null && <span className="block pl-6 text-xs font-normal text-muted-foreground">{t(definition.description, { context: "agent-failure-kind" })}</span>}
                      </TableCell>
                      <TableCell className="px-3 py-2 text-right align-top text-sm font-semibold tabular-nums">{formatUiNumber(section.count)}</TableCell>
                      <TableCell colSpan={2} />
                    </TableRow>
                    {section.groups.map((group, index) => {
                      const subject = agentQualityFailureSubjectOf(group);
                      // a model is named by the host's display name; a tool keeps its machine name
                      const modelDisplayName = subject.name !== null && subject.name === group.modelName ? (describeModelName?.(subject.name) ?? null) : null;
                      const conversationId = group.latestConversationId ?? null;
                      return (
                        <TableRow key={`${section.kind}-${index}`} data-slot="agent-quality-failure" className="hover:bg-transparent">
                          <TableCell className="max-w-56 px-3 py-2 pl-9 whitespace-normal">
                            {modelDisplayName !== null ? (
                              <span className="text-sm" title={subject.name ?? undefined}>
                                {modelDisplayName}
                              </span>
                            ) : (
                              <span className={cn("font-mono text-xs break-all", subject.name === null && "text-muted-foreground")}>{subject.name ?? "–"}</span>
                            )}
                            {subject.errorCode !== null && (
                              <Badge variant="outline" className="ml-2 font-mono text-[10px]">
                                {subject.errorCode}
                              </Badge>
                            )}
                          </TableCell>
                          <TableCell className="px-3 py-2 text-right tabular-nums">{formatUiNumber(group.count ?? 0)}</TableCell>
                          <TableCell className="max-w-64 px-3 py-2 whitespace-normal">
                            {conversationId === null ? (
                              <span className="text-muted-foreground">–</span>
                            ) : (
                              <AdminHrefLink href={buildConversationHref?.(conversationId) ?? null} linkComponent={linkComponent} className="line-clamp-2 text-sm break-words">
                                {typeof group.latestConversationTitle === "string" && group.latestConversationTitle.trim() !== ""
                                  ? group.latestConversationTitle
                                  : t("Conversation #%id%", { replacements: { id: String(conversationId) } })}
                              </AdminHrefLink>
                            )}
                          </TableCell>
                          <TableCell className="px-3 py-2">
                            <DateCell value={group.latestAt} />
                          </TableCell>
                        </TableRow>
                      );
                    })}
                  </Fragment>
                );
              })}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  );
};

interface EvalRunLineProps extends Pick<AgentQualityScreenProps, "linkComponent" | "buildEvalRunHref" | "describeModelName"> {
  run: AgentQualityEvalRunSummary;
}

/** The counts of a run as three marks with their numbers: passed, failed, broken. */
export const EvalRunCounts = ({ run, className }: { run: AgentQualityEvalRunSummary; className?: string }) => {
  const { t } = useTranslate();
  return (
    <span data-slot="eval-run-counts" className={cn("inline-flex items-center gap-3 text-xs tabular-nums", className)}>
      <span className="inline-flex items-center gap-1" title={t("Passed", { context: "agent-eval-verdict" })}>
        <CircleCheck aria-hidden className="size-3.5 text-success" />
        <span className="sr-only">{t("Passed", { context: "agent-eval-verdict" })}</span>
        {formatUiNumber(run.casesPassed ?? 0)}
      </span>
      <span className={cn("inline-flex items-center gap-1", (run.casesFailed ?? 0) === 0 && "text-muted-foreground")} title={t("Failed", { context: "agent-eval-verdict" })}>
        <CircleX aria-hidden className={cn("size-3.5", (run.casesFailed ?? 0) > 0 ? "text-destructive" : "text-muted-foreground")} />
        <span className="sr-only">{t("Failed", { context: "agent-eval-verdict" })}</span>
        {formatUiNumber(run.casesFailed ?? 0)}
      </span>
      <span className={cn("inline-flex items-center gap-1", (run.casesErrored ?? 0) === 0 && "text-muted-foreground")} title={t("Error", { context: "agent-eval-verdict" })}>
        <TriangleAlert aria-hidden className={cn("size-3.5", (run.casesErrored ?? 0) > 0 ? "text-destructive" : "text-muted-foreground")} />
        <span className="sr-only">{t("Error", { context: "agent-eval-verdict" })}</span>
        {formatUiNumber(run.casesErrored ?? 0)}
      </span>
    </span>
  );
};

const EvalRunLine = ({ run, linkComponent, buildEvalRunHref, describeModelName }: EvalRunLineProps) => {
  const { t } = useTranslate();
  const evalRunId = run.evalRunId ?? null;
  const modelNames = evalRunModelNamesOf(run).map((modelName) => describeModelName?.(modelName) ?? modelName);
  const label = typeof run.suiteLabel === "string" && run.suiteLabel.trim() !== "" ? run.suiteLabel : evalRunId !== null ? t("Run #%id%", { replacements: { id: String(evalRunId) } }) : t("Evaluation run");
  return (
    <li data-slot="agent-quality-eval-run" data-eval-run={evalRunId ?? ""} className="space-y-1 py-3">
      <div className="flex items-start gap-x-3">
        <AdminHrefLink href={evalRunId === null ? null : (buildEvalRunHref?.(evalRunId) ?? null)} linkComponent={linkComponent} className="min-w-0 flex-1 text-sm font-semibold break-all">
          {label}
        </AdminHrefLink>
        <Badge variant={run.isGreen === true ? "success" : (run.casesJudged ?? 0) > 0 ? "destructive" : "secondary"} className="shrink-0 text-[11px]">
          {(run.casesJudged ?? 0) > 0
            ? t("%passed% of %judged% passed", { replacements: { passed: formatUiNumber(run.casesPassed ?? 0), judged: formatUiNumber(run.casesJudged ?? 0) } })
            : isActiveEvalRunStatus(effectiveEvalRunStatusOf(run))
              ? t("No case run judged yet.")
              : t("No case run was judged.")}
        </Badge>
      </div>
      <div className="flex items-start justify-between gap-x-3 text-xs text-muted-foreground">
        <span className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-0.5">
          <DateCell value={run.startedAt} className="text-xs" />
          <span>{formatQualityDuration(run.durationSeconds)}</span>
          {modelNames.length > 0 && <span className={cn("break-all", describeModelName === undefined && "font-mono")}>{modelNames.join(", ")}</span>}
        </span>
        <EvalRunCounts run={run} className="shrink-0" />
      </div>
    </li>
  );
};

/**
 * Where the agent fails and whether it still passes its evaluation: the figures of a period beside the period before
 * (conversations with a failure, tool timeouts, aborted or expired turns, purposes finished, the newest evaluation
 * run, ratings), the failures grouped by kind and by tool or model with their newest conversation, and the recorded
 * evaluation runs.
 */
export const AgentQualityScreen = ({ api, urlStateAdapter, title, description, headerActions, belowHeader, linkComponent, buildConversationHref, buildEvalRunHref, evalRunsPageSize = 8, describeModelName }: AgentQualityScreenProps) => {
  const { t } = useTranslate();
  const memory = useMemoryUrlState();
  const state = useUrlListState(AGENT_QUALITY_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const values = state.values;
  const period = useMemo(() => resolveAdminPeriod({ preset: values.period, from: values.from, to: values.to }, "7d"), [values.period, values.from, values.to]);
  const pageSize = Math.min(200, Math.max(1, evalRunsPageSize));
  const runsOffset = /^\d+$/.test(values.runsOffset) ? Number(values.runsOffset) : 0;

  const summaryQuery = api.useQualitySummaryQuery({ from: period.from, to: period.to });
  const failuresQuery = api.useQualityFailuresQuery({ from: period.from, to: period.to });
  // one run more than a page shows: whether there is a next page
  const runsQuery = api.useQualityEvalRunsQuery({ limit: pageSize + 1, offset: runsOffset });
  const summary = summaryQuery.data?.summary ?? null;
  const runs = runsQuery.data?.evalRuns == null ? null : wireElementsOf(runsQuery.data.evalRuns);
  const shownRuns = (runs ?? []).slice(0, pageSize);
  const hasMoreRuns = (runs ?? []).length > pageSize;
  const stuckRunCount = summary?.stuckRunCount ?? 0;
  const summaryUnavailableParts = summary?.unavailableParts ?? [];

  return (
    <div data-slot="agent-quality-screen" className="space-y-4">
      <ScreenHead
        belowHeader={belowHeader}
        header={
          <PageHeader
            title={title ?? t("Quality", { context: "agent-quality" })}
            description={description ?? t("Where the agent fails, and whether it still passes its evaluation after a change.")}
            actions={
              <>
                {headerActions}
                <AdminPeriodControl period={period} onChange={(next) => state.setValues({ period: next.preset, from: next.from, to: next.to })} />
              </>
            }
          />
        }
      />

      {summaryQuery.isError && summary === null ? (
        <StatusCallout tone="destructive" title={t("The quality figures could not be loaded.")} description={normalizeDddError(summaryQuery.error, "").message} />
      ) : (
        <QualityTiles summary={summary} isLoading={summaryQuery.isLoading || (summary === null && summaryQuery.isFetching)} />
      )}
      {stuckRunCount > 0 && (
        <StatusCallout
          tone="warning"
          size="compact"
          title={t("{count, plural, one {# conversation is marked as running without a heartbeat.} other {# conversations are marked as running without a heartbeat.}}", { count: stuckRunCount })}
          description={t("No heartbeat for more than %duration%.", { replacements: { duration: formatQualityDuration(summary?.stuckAfterSeconds ?? 0) } })}
        />
      )}
      {summaryUnavailableParts.length > 0 && (
        <NoteList
          notes={[
            {
              id: "summaryUnavailable",
              tone: "warning",
              text: t("Not readable in this period: %parts%.", {
                replacements: { parts: summaryUnavailableParts.map((part) => (UNAVAILABLE_PART_LABELS[part] !== undefined ? t(UNAVAILABLE_PART_LABELS[part], { context: "agent-quality-part" }) : part)).join(", ") },
              }),
            },
          ]}
        />
      )}

      <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <FailuresCard
          response={failuresQuery.data ?? null}
          isLoading={failuresQuery.isLoading || (failuresQuery.data === undefined && failuresQuery.isFetching)}
          error={failuresQuery.isError ? failuresQuery.error : undefined}
          linkComponent={linkComponent}
          buildConversationHref={buildConversationHref}
          describeModelName={describeModelName}
        />

        <Card data-slot="agent-quality-eval-runs" className="gap-0 py-0">
          <CardContent className="px-5 py-4">
            <h2 className="text-base font-semibold">{t("Evaluation runs")}</h2>
            <p className="text-sm text-muted-foreground">{t("The recorded runs of the evaluation suites, the newest first.")}</p>
            {runsQuery.isError && runs === null ? (
              <StatusCallout size="compact" tone="destructive" className="mt-3" title={t("The evaluation runs could not be loaded.")} description={normalizeDddError(runsQuery.error, "").message} />
            ) : runs === null ? (
              <div className="space-y-2 pt-3">
                <Skeleton className="h-12 w-full" />
                <Skeleton className="h-12 w-full" />
                <Skeleton className="h-12 w-full" />
              </div>
            ) : shownRuns.length === 0 ? (
              <div className="flex flex-col items-center gap-2 py-10 text-center">
                <FlaskConical aria-hidden className="size-6 text-muted-foreground" />
                <p className="text-sm text-muted-foreground">{runsOffset > 0 ? t("No older evaluation run.") : t("No evaluation run recorded yet.")}</p>
              </div>
            ) : (
              <ul className={cn("divide-y divide-border transition-opacity motion-reduce:transition-none", runsQuery.isFetching && "opacity-60")}>
                {shownRuns.map((run, index) => (
                  <EvalRunLine key={run.evalRunId ?? index} run={run} linkComponent={linkComponent} buildEvalRunHref={buildEvalRunHref} describeModelName={describeModelName} />
                ))}
              </ul>
            )}
            {(runsOffset > 0 || hasMoreRuns) && (
              <div className="flex items-center justify-end gap-2 border-t border-border pt-3">
                <Button type="button" variant="outline" size="sm" disabled={runsOffset === 0} onClick={() => state.setValue("runsOffset", runsOffset - pageSize > 0 ? String(runsOffset - pageSize) : "")}>
                  <ChevronLeft aria-hidden />
                  {t("Newer", { context: "agent-quality" })}
                </Button>
                <Button type="button" variant="outline" size="sm" disabled={!hasMoreRuns} onClick={() => state.setValue("runsOffset", String(runsOffset + pageSize))}>
                  {t("Older", { context: "agent-quality" })}
                  <ChevronRight aria-hidden />
                </Button>
              </div>
            )}
            <p className="border-t border-border pt-3 text-xs text-muted-foreground">{t("A case is made from a stored turn: in the debug view of a conversation, “Save as eval case”.")}</p>
          </CardContent>
        </Card>
      </div>
    </div>
  );
};
