import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { MetricGrid, MetricTile } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { formatDateTime, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { type ApiMutationHook, type ApiQueryHook, type ApiQueryResult } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, type PageLinkComponent, SegmentedControl, type SegmentedControlOption, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronLeft, ChevronRight, RotateCcw } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useState } from "react";
import { ProportionBar } from "../blocks/ProportionBar";
import { SERIES_FILL_CLASS_NAMES } from "../blocks/series-fill-classes";
import { formatShare, formatUsdAmount } from "../control-panel/control-panel-statistics";
import type { AgentQualityApi } from "../quality/agent-quality-api";
import { AGENT_QUALITY_EVAL_VERDICT, AGENT_QUALITY_EVAL_VERDICT_FILTERS, type AgentQualityEvalVerdictFilter, evalRunModelNamesOf, formatQualityDuration } from "../quality/agent-quality-format";
import type { AgentQualityEvalCase, AgentQualityEvalRunSummary, AgentQualityEvalVerdict } from "../quality/agent-quality-types";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentEvalsApi } from "./agent-evals-api";
import {
  AGENT_EVAL_RUN_OUTCOME,
  type AgentEvalRunOutcome,
  effectiveEvalRunStatusOf,
  evalCostLinesOfRunCosts,
  evalRunElapsedSecondsOf,
  evalRunKindLabelOf,
  evalRunOutcomeOf,
  evalRunPollingIntervalOf,
  evalRunProgressFiguresOf,
  evalRunRemainingSecondsOf,
  isActiveEvalRunStatus,
  isEmptyEvalFollowUpSelection,
} from "./agent-evals-format";
import type { AgentEvalFollowUpReference, AgentEvalFollowUpSelectionResponse, AgentEvalRun, AgentEvalRunResponse, AgentEvalSuitesResponse } from "./agent-evals-types";
import { EvalCapMeter, type EvalCapMeterMark } from "./EvalCapMeter";
import { EvalCostBreakdown } from "./EvalCostBreakdown";
import { EvalFollowUpEmptyReason } from "./EvalFollowUpEmptyReason";
import { EvalStopDialog } from "./EvalStopDialog";

/** The URL keys of the run screen: the verdict filter and the page of the case runs (1-based). */
export const AGENT_EVAL_RUN_URL_KEYS = ["verdict", "page"] as const;

export interface AgentEvalRunScreenProps {
  /** `createAgentQualityApi(…)` of the host: the run's figures and its case runs. */
  qualityApi: Pick<AgentQualityApi, "useQualityEvalRunQuery">;
  /** `createAgentEvalsApi(…)` of the host: the live state, the stop, the writing cases. Without it the screen shows the stored run only. */
  evalsApi?: Pick<AgentEvalsApi, "useEvalRunProgressQuery" | "useStopEvalRunMutation" | "useEvalSuitesQuery"> &
    /** Since 3.22.2: with it, "Prepare repeat" is disabled with the reason when the repeat names no case run. */
    Partial<Pick<AgentEvalsApi, "useEvalFollowUpSelectionQuery">>;
  /** The id of the run (the host's route parameter). */
  evalRunId: number;
  /** The agent's display name ("%agentName% on %modelName%" in the cost lines); default "Agent". */
  agentName?: string;
  /** Where the verdict filter and the page live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** Before the title: the host's link back to the evaluation. */
  backLink?: ReactNode;
  headerActions?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The link of the conversation a case run drove; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** The host's start screen with a follow-up (`AgentEvalRunStartScreen`, `agentEvalFollowUpUrlValuesOf`); absent = no "Prepare rest run" / "Prepare repeat". */
  buildEvalRunStartHref?: (followUp: AgentEvalFollowUpReference) => string | null;
  /** False: no stop button (the host's account may not start or stop runs). Default `true`. */
  canStopRun?: boolean;
  /** Case runs per page (default 50, at most 500). */
  pageSize?: number;
  /** The host's display name of a model by its catalog name; null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** The host's name of an account (who started or stopped a run); null = "Account #id". */
  describeAccount?: (accountId: number) => string | null;
}

const VERDICT_FILTER_OPTIONS: readonly SegmentedControlOption<AgentQualityEvalVerdictFilter>[] = [
  { value: "all", label: m("All", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "failed", label: m("Failed or broken", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "passed", label: m("Passed", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "notJudged", label: m("Not judged", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
];

const isVerdictFilter = (value: string): value is AgentQualityEvalVerdictFilter => value in AGENT_QUALITY_EVAL_VERDICT_FILTERS;

/** The verdicts a repeat brings back: failed, broken, without a verdict. */
const REPEATABLE_VERDICTS: readonly string[] = ["FAIL", "ERROR", "NO_VERDICT"];

const skippedQuery = <TData,>(): ApiQueryResult<TData> => ({ data: undefined, currentData: undefined, isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/** The stop of a screen without the eval-run api: never called (the screen shows no stop button then). */
const withoutStop: ApiMutationHook<{ evalRunId: number }, AgentEvalRunResponse> = () => [() => ({ unwrap: () => Promise.resolve({}), abort: () => undefined }), { isLoading: false }] as const;

/** The stored run summary in the shape of a run row (the counts, the cost, the state), for a screen without the live read. */
const evalRunOfSummary = (summary: AgentQualityEvalRunSummary | null, evalRunId: number): AgentEvalRun | null =>
  summary === null
    ? null
    : {
        id: summary.evalRunId ?? evalRunId,
        suiteLabel: summary.suiteLabel,
        command: summary.command,
        host: summary.host,
        startedAt: summary.startedAt,
        finishedAt: summary.finishedAt,
        casesTotal: summary.casesTotal,
        casesPassed: summary.casesPassed,
        casesFailed: summary.casesFailed,
        casesErrored: summary.casesErrored,
        casesNotApplicable: summary.casesNotApplicable,
        casesFailedAsExpected: summary.casesFailedAsExpected,
        casesNotRun: summary.casesNotRun,
        casesSkipped: summary.casesSkipped,
        casesWithoutVerdict: summary.casesWithoutVerdict,
        totalCostInUSD: summary.totalCostInUSD ?? summary.costInUSD ?? null,
        runCosts: summary.runCosts ?? null,
        status: summary.status ?? null,
        endReason: summary.endReason ?? null,
        origin: summary.origin ?? null,
        startedByAccountId: summary.startedByAccountId ?? null,
        maxCostInUSD: summary.maxCostInUSD ?? null,
        estimatedCostInUSD: summary.estimatedCostInUSD ?? null,
        followUpOfAgentEvalSuiteRunId: summary.followUpOfEvalRunId ?? null,
      };

/** Re-renders every `intervalMs` while `isOn`, for the times that count up (running for, time left). */
const useNow = (isOn: boolean, intervalMs = 10_000): number => {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!isOn) return undefined;
    setNow(Date.now());
    const timer = setInterval(() => setNow(Date.now()), intervalMs);
    return () => clearInterval(timer);
  }, [isOn, intervalMs]);
  return now;
};

interface FollowUpLinkProps {
  href: string | null;
  linkComponent?: PageLinkComponent;
  children: ReactNode;
}

const FollowUpLink = ({ href, linkComponent, children }: FollowUpLinkProps) =>
  href === null ? null : (
    <AdminHrefLink href={href} linkComponent={linkComponent} className="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-3 py-1.5 text-sm font-medium text-foreground no-underline hover:bg-tint hover:no-underline">
      <RotateCcw aria-hidden className="size-4" />
      {children}
    </AdminHrefLink>
  );

/**
 * One eval run, live and after its end. While it is being prepared: the order, the plan, the cost at zero against the
 * cap, and "Cancel start". While it runs: how far it is (finished, running, waiting, by share), how long it runs and
 * about how long it still needs, the cost so far against the cap with the projection and the estimate, the cost by part,
 * the case runs running now, and "Stop run" with its question. While it stops: what still finishes. After its end: why
 * it ended (green or not, cap reached, stopped, aborted, not started, cancelled) with "Prepare rest run" and "Prepare
 * repeat" (they open the start screen with that selection), its figures, its cost against cap and estimate, and its
 * case runs with a verdict filter, pages and "Prepare repeat" per failed case run. The live parts poll every few
 * seconds while the run is active and stop at its end.
 */
export const AgentEvalRunScreen = ({
  qualityApi,
  evalsApi,
  evalRunId,
  agentName,
  urlStateAdapter,
  backLink,
  headerActions,
  linkComponent,
  buildConversationHref,
  buildEvalRunStartHref,
  canStopRun = true,
  pageSize = 50,
  describeModelName,
  describeAccount,
}: AgentEvalRunScreenProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const memory = useMemoryUrlState();
  const state = useUrlListState(AGENT_EVAL_RUN_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const verdictFilter: AgentQualityEvalVerdictFilter = isVerdictFilter(state.values.verdict) ? state.values.verdict : "all";
  const top = Math.min(500, Math.max(1, pageSize));
  const page = /^\d+$/.test(state.values.page) && Number(state.values.page) > 0 ? Number(state.values.page) : 1;

  const useProgressQuery: ApiQueryHook<{ evalRunId: number }, AgentEvalRunResponse> = evalsApi?.useEvalRunProgressQuery ?? skippedQuery;
  const progressQuery = useProgressQuery({ evalRunId }, { skip: evalsApi === undefined || evalRunId <= 0 });
  const liveRun = progressQuery.data?.evalRun ?? null;
  const [summaryPollingInterval, setSummaryPollingInterval] = useState(0);
  const query = qualityApi.useQualityEvalRunQuery(
    { evalRunId, verdicts: AGENT_QUALITY_EVAL_VERDICT_FILTERS[verdictFilter], top, skip: (page - 1) * top },
    { skip: evalRunId <= 0, pollingInterval: liveRun !== null ? evalRunPollingIntervalOf(liveRun) : summaryPollingInterval },
  );
  const summary = query.data?.evalRun ?? null;
  const run: AgentEvalRun | null = liveRun ?? evalRunOfSummary(summary, evalRunId);
  const status = run !== null ? effectiveEvalRunStatusOf(run) : null;
  const isActive = isActiveEvalRunStatus(status);
  const nextSummaryPollingInterval = evalRunPollingIntervalOf(run);
  useEffect(() => {
    setSummaryPollingInterval(nextSummaryPollingInterval);
  }, [nextSummaryPollingInterval]);
  const useSuitesQuery: ApiQueryHook<void, AgentEvalSuitesResponse> = evalsApi?.useEvalSuitesQuery ?? skippedQuery;
  const suitesQuery = useSuitesQuery(undefined, { skip: !isActive });
  const useStopMutation: ApiMutationHook<{ evalRunId: number }, AgentEvalRunResponse> = evalsApi?.useStopEvalRunMutation ?? withoutStop;
  const [stopRun, stopState] = useStopMutation();
  const [stopError, setStopError] = useState<string | null>(null);
  const now = useNow(isActive);

  const cases = wireElementsOf<AgentQualityEvalCase>(query.data?.cases);
  const caseCount = query.data?.caseCount ?? 0;
  const pageCount = Math.max(1, Math.ceil(caseCount / top));
  const outcome: AgentEvalRunOutcome | null = run !== null ? evalRunOutcomeOf({ ...run, isGreen: summary?.isGreen }) : null;
  const figures = evalRunProgressFiguresOf(run);
  const runKindLabel = evalRunKindLabelOf(summary?.command ?? run?.command);
  const modelNames = evalRunModelNamesOf(summary).map((modelName) => describeModelName?.(modelName) ?? modelName);
  const suiteNames = run?.selection?.suites ?? [];
  const title = typeof run?.suiteLabel === "string" && run.suiteLabel.trim() !== "" ? run.suiteLabel : t("Run #%id%", { replacements: { id: String(evalRunId) } });
  const accountName = (accountId: number | null | undefined): string | null =>
    typeof accountId === "number" ? (describeAccount?.(accountId) ?? t("Account #%id%", { replacements: { id: String(accountId) } })) : null;
  const starter = run?.origin === "CONSOLE" ? t("Console", { context: "agent-eval-origin" }) : accountName(run?.startedByAccountId);

  const writingRunningCaseRuns = useMemo(() => {
    const catalog = wireElementsOf(suitesQuery.data?.suites);
    if (catalog.length === 0) return null;
    const writingCases = new Set(catalog.flatMap((suite) => wireElementsOf(suite.cases).filter((catalogCase) => catalogCase.writes === true).map((catalogCase) => `${suite.suiteName}:${catalogCase.caseId}`)));
    return wireElementsOf(liveRun?.progress?.runningCaseRuns).filter((caseRun) => writingCases.has(`${caseRun.suite}:${caseRun.caseId}`)).length;
  }, [suitesQuery.data, liveRun]);

  const followUpHref = (reference: AgentEvalFollowUpReference): string | null => buildEvalRunStartHref?.(reference) ?? null;
  const notPassedCount = figures.failed + figures.errored + figures.withoutVerdict;
  const restCount = figures.notRun;
  const canPrepareRest = run !== null && !isActive && (restCount > 0 || outcome === "START_FAILED");
  const canPrepareRepeat = run !== null && !isActive && notPassedCount > 0;
  const useRepeatSelectionQuery: ApiQueryHook<AgentEvalFollowUpReference, AgentEvalFollowUpSelectionResponse> = evalsApi?.useEvalFollowUpSelectionQuery ?? skippedQuery;
  const repeatSelectionQuery = useRepeatSelectionQuery({ kind: "REPEAT", evalRunId }, { skip: !canPrepareRepeat || buildEvalRunStartHref === undefined });
  const isRepeatEmpty = canPrepareRepeat && isEmptyEvalFollowUpSelection(repeatSelectionQuery.data);
  const followUpActions = (
    <>
      {canPrepareRest && (
        <FollowUpLink href={followUpHref({ kind: "REST", evalRunId })} linkComponent={linkComponent}>
          {outcome === "START_FAILED" ? t("Prepare again", { context: "agent-eval-run" }) : t("{count, plural, one {Prepare rest run · # case run} other {Prepare rest run · # case runs}}", { count: restCount })}
        </FollowUpLink>
      )}
      {canPrepareRepeat && !isRepeatEmpty && (
        <FollowUpLink href={followUpHref({ kind: "REPEAT", evalRunId })} linkComponent={linkComponent}>
          {t("{count, plural, one {Prepare repeat · # case run} other {Prepare repeat · # case runs}}", { count: notPassedCount })}
        </FollowUpLink>
      )}
      {isRepeatEmpty && followUpHref({ kind: "REPEAT", evalRunId }) !== null && (
        <span data-slot="agent-eval-run-repeat-unavailable" className="inline-flex flex-wrap items-center gap-2">
          <Button type="button" variant="outline" size="sm" disabled>
            <RotateCcw aria-hidden className="size-4" />
            {t("Prepare repeat", { context: "agent-eval-run" })}
          </Button>
          <EvalFollowUpEmptyReason response={repeatSelectionQuery.data} />
        </span>
      )}
    </>
  );

  const sendStop = async () => {
    setStopError(null);
    try {
      await stopRun({ evalRunId }).unwrap();
      void progressQuery.refetch();
    } catch (error) {
      setStopError(normalizeDddError(error, t("The run could not be stopped.")).message);
    }
  };

  const header = (
    <PageHeader
      leading={backLink}
      title={title}
      description={
        run !== null
          ? [
              t("Run #%id%", { replacements: { id: String(evalRunId) } }),
              starter !== null ? t("started %when% by %who%", { replacements: { when: formatDateTime(run.startedAt ?? null, ""), who: starter } }) : formatDateTime(run.startedAt ?? null, ""),
              !isActive ? formatQualityDuration(summary?.durationSeconds ?? null) : "",
              suiteNames.join(", "),
              modelNames.join(", "),
            ]
              .filter((part) => part !== "" && part !== "–")
              .join(" · ")
          : undefined
      }
      actions={
        <>
          {headerActions}
          {evalsApi !== undefined && canStopRun && liveRun !== null && isActive && (
            <EvalStopDialog run={liveRun} onStop={sendStop} isStopping={stopState.isLoading} writingRunningCaseRuns={writingRunningCaseRuns} />
          )}
        </>
      }
    />
  );
  if (evalRunId <= 0 || (query.isError && summary === null && liveRun === null)) {
    return (
      <div data-slot="agent-quality-eval-run-screen" className="space-y-4">
        {header}
        <StatusCallout tone="destructive" title={t("The evaluation run could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} />
      </div>
    );
  }

  const capInUSD = typeof run?.maxCostInUSD === "number" && run.maxCostInUSD > 0 ? run.maxCostInUSD : null;
  const estimateInUSD = typeof run?.estimatedCostInUSD === "number" ? run.estimatedCostInUSD : typeof run?.costEstimate?.costInUSD === "number" ? run.costEstimate.costInUSD : null;
  const costMarks: EvalCapMeterMark[] = [
    ...(isActive && figures.projectedCostInUSD !== null ? [{ key: "projection", label: t("Projection", { context: "agent-eval-cost" }), valueInUSD: figures.projectedCostInUSD }] : []),
    ...(estimateInUSD !== null ? [{ key: "estimate", label: t("Estimate", { context: "agent-eval-cost" }), valueInUSD: estimateInUSD }] : []),
  ];
  const costLines = evalCostLinesOfRunCosts(liveRun?.progress?.runCosts ?? run?.runCosts ?? null);
  const elapsed = evalRunElapsedSecondsOf(run, now);
  const remaining = status === "RUNNING" ? evalRunRemainingSecondsOf(run, now) : null;
  const runningCaseRuns = wireElementsOf(liveRun?.progress?.runningCaseRuns);
  const isLoading = run === null;

  return (
    <div data-slot="agent-quality-eval-run-screen" data-run-status={status ?? ""} data-run-outcome={outcome ?? ""} className="space-y-4">
      {header}
      {stopError !== null && <StatusCallout tone="destructive" size="compact" title={t("The run could not be stopped.")} description={stopError} />}

      {run !== null && status === "PREPARING" && (
        <Card data-slot="agent-eval-run-preparing" className="gap-0 py-0">
          <CardContent className="grid gap-5 px-5 py-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <div className="space-y-3">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge value="PREPARING" map={AGENT_EVAL_RUN_OUTCOME} />
                {elapsed !== null && <span className="text-sm text-muted-foreground">{t("for %duration%", { replacements: { duration: formatQualityDuration(elapsed) } })}</span>}
              </div>
              <ol className="space-y-2 text-sm">
                <li>
                  <span className="font-medium">{t("Order accepted")}</span>
                  <span className="block text-muted-foreground">
                    {[formatDateTime(run.startedAt ?? null, ""), starter !== null ? t("by %who%", { replacements: { who: starter } }) : ""].filter((part) => part !== "").join(" · ")} · {t("Cap and selection are saved.")}
                  </span>
                </li>
                <li>
                  <span className="font-medium">{t("{count, plural, one {# case run planned} other {# case runs planned}}", { count: figures.planned })}</span>
                </li>
                <li className="text-muted-foreground">{t("A worker takes the run and starts the case runs.")}</li>
              </ol>
            </div>
            <div className="space-y-3">
              <EvalCapMeter valueInUSD={0} capInUSD={capInUSD} label={t("Cost so far, everything included")} marks={costMarks} />
              <p className="text-xs text-muted-foreground">{t("Nothing has run and nothing was charged yet. Until the first case run starts you can cancel the start without cost.")}</p>
            </div>
          </CardContent>
        </Card>
      )}

      {run !== null && (status === "RUNNING" || status === "STOPPING") && (
        <Card data-slot="agent-eval-run-progress" className="gap-0 py-0">
          <CardContent className="grid gap-5 px-5 py-4 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
            <div className="min-w-0 space-y-3">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <StatusBadge value={status} map={AGENT_EVAL_RUN_OUTCOME} />
                {elapsed !== null && <span className="text-sm text-muted-foreground">{t("running for %duration%", { replacements: { duration: formatQualityDuration(elapsed) } })}</span>}
                {remaining !== null && <span className="text-sm text-muted-foreground">{t("about %duration% left", { replacements: { duration: formatQualityDuration(remaining) } })}</span>}
              </div>
              <p className="text-sm">
                <span className="text-2xl font-semibold tabular-nums">{t("%finished% of %planned%", { replacements: { finished: formatUiNumber(figures.finished), planned: formatUiNumber(figures.planned) } })}</span>{" "}
                <span className="text-muted-foreground">{t("case runs finished")}</span>
              </p>
              <ProportionBar
                aria-label={t("Case runs by state")}
                showShare={false}
                segments={[
                  { key: "finished", value: figures.finished, colorClassName: SERIES_FILL_CLASS_NAMES.series1[0], label: t("finished", { context: "agent-eval-progress" }) },
                  { key: "running", value: figures.running, colorClassName: SERIES_FILL_CLASS_NAMES.series1[2], label: status === "STOPPING" ? t("finishing", { context: "agent-eval-progress" }) : t("running", { context: "agent-eval-progress" }) },
                  { key: "queued", value: figures.queued, colorClassName: SERIES_FILL_CLASS_NAMES.neutral[2], label: t("waiting", { context: "agent-eval-progress" }) },
                  ...(figures.notRun > 0 ? [{ key: "notRun", value: figures.notRun, colorClassName: SERIES_FILL_CLASS_NAMES.neutral[0], label: t("not run", { context: "agent-eval-progress" }) }] : []),
                ]}
              />
            </div>
            <div className="min-w-0 space-y-3">
              <EvalCapMeter valueInUSD={figures.costAgainstCapInUSD} capInUSD={capInUSD} label={t("Cost so far, everything included")} marks={costMarks} />
              {costLines.length > 0 && (
                <EvalCostBreakdown lines={costLines} agentName={agentName} describeModelName={describeModelName} showUnits={false} showBar={false} totalLabel={t("Measured", { context: "agent-eval-cost" })} />
              )}
            </div>
          </CardContent>
        </Card>
      )}

      {status === "STOPPING" && (
        <StatusCallout
          tone="warning"
          title={t("The run is being stopped.")}
          description={t("Waiting case runs no longer start; running case runs that write finish and restore their state. You can leave this page: the result shows under the runs afterwards.")}
        />
      )}

      {run !== null && outcome !== null && !isActive && <OutcomeCallout run={run} outcome={outcome} figures={figures} accountName={accountName} actions={followUpActions} />}

      {isActive && runningCaseRuns.length > 0 && (
        <Card data-slot="agent-eval-running-case-runs" className="gap-0 py-0">
          <CardContent className="px-5 py-4">
            <h2 className="text-base font-semibold">{status === "STOPPING" ? t("Finishing") : t("Running now")}</h2>
            <ul className="mt-2 divide-y divide-border">
              {runningCaseRuns.map((caseRun, index) => (
                <li key={`${caseRun.suite}:${caseRun.caseId}:${caseRun.modelName}:${caseRun.flavor}:${index}`} data-slot="agent-eval-running-case-run" className="flex flex-wrap items-baseline justify-between gap-x-3 py-2">
                  <span className="min-w-0">
                    <span className="font-mono text-xs font-semibold break-all">{caseRun.caseId}</span>
                    <span className="block text-xs text-muted-foreground">{[caseRun.suite, caseRun.flavor].filter((part) => typeof part === "string" && part !== "").join(" · ")}</span>
                  </span>
                  <span className={cn("text-xs", describeModelName === undefined && "font-mono")}>{typeof caseRun.modelName === "string" && caseRun.modelName !== "" ? (describeModelName?.(caseRun.modelName) ?? caseRun.modelName) : t("Default model")}</span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      <MetricGrid columns={6} isLoading={isLoading} skeletonCount={6}>
        <MetricTile label={t("Pass rate")} value={formatShare(summary?.passRate, locale)} hint={t("%passed% of %judged% judged cases", { replacements: { passed: formatUiNumber(summary?.casesPassed ?? figures.passed), judged: formatUiNumber(summary?.casesJudged ?? 0) } })} />
        <MetricTile label={t("Passed", { context: "agent-eval-verdict" })} value={formatUiNumber(summary?.casesPassed ?? figures.passed)} />
        <MetricTile label={t("Failed", { context: "agent-eval-verdict" })} value={formatUiNumber(summary?.casesFailed ?? figures.failed)} hint={figures.withoutVerdict > 0 ? t("{count, plural, one {and # without a verdict} other {and # without a verdict}}", { count: figures.withoutVerdict }) : undefined} />
        <MetricTile label={t("Error", { context: "agent-eval-verdict" })} value={formatUiNumber(summary?.casesErrored ?? figures.errored)} hint={t("Did not finish")} />
        <MetricTile
          label={t("Not judged", { context: "agent-eval-filter" })}
          value={formatUiNumber((summary?.casesNotApplicable ?? 0) + (summary?.casesFailedAsExpected ?? 0) + (summary?.casesNotRun ?? 0) + (summary?.casesSkipped ?? 0))}
          hint={(summary?.casesNotRun ?? 0) + (summary?.casesSkipped ?? 0) > 0 ? t("%notRun% not run · %skipped% skipped", { replacements: { notRun: formatUiNumber(summary?.casesNotRun ?? 0), skipped: formatUiNumber(summary?.casesSkipped ?? 0) } }) : t("Not applicable, or failing by design")}
        />
        <MetricTile label={t("Cases", { context: "agent-eval" })} value={formatUiNumber(summary?.casesTotal ?? figures.planned)} hint={runKindLabel !== null ? t(runKindLabel, { context: "agent-eval-run-kind" }) : undefined} />
      </MetricGrid>

      {!isActive && run !== null && (capInUSD !== null || costLines.length > 0) && (
        <Card data-slot="agent-eval-run-cost" className="gap-0 py-0">
          <CardContent className="grid gap-5 px-5 py-4 lg:grid-cols-2">
            <EvalCapMeter valueInUSD={figures.costAgainstCapInUSD} capInUSD={capInUSD} label={t("Cost, everything included")} marks={costMarks} />
            {costLines.length > 0 && <EvalCostBreakdown lines={costLines} agentName={agentName} describeModelName={describeModelName} showUnits={false} totalLabel={t("Measured", { context: "agent-eval-cost" })} />}
          </CardContent>
        </Card>
      )}

      <Card data-slot="agent-quality-eval-cases" className="gap-0 py-0">
        <CardContent className="px-2 py-4">
          <div className="flex flex-wrap items-center justify-between gap-3 px-3 pb-3">
            <h2 className="text-base font-semibold">{t("Cases", { context: "agent-eval" })}</h2>
            <SegmentedControl<AgentQualityEvalVerdictFilter>
              aria-label={t("Verdict of the cases")}
              value={verdictFilter}
              onValueChange={(next) => state.setValues({ verdict: next === "all" ? "" : next, page: "" })}
              options={VERDICT_FILTER_OPTIONS}
            />
          </div>
          {isLoading || query.data === undefined ? (
            <div className="space-y-2 px-3">
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-10 w-full" />
            </div>
          ) : cases.length === 0 ? (
            <p className="px-3 py-10 text-center text-sm text-muted-foreground">
              {status === "PREPARING" ? t("The case runs show here as soon as the first one starts. The page refreshes itself.") : verdictFilter === "all" ? t("This run recorded no case.") : t("No case with this verdict.")}
            </p>
          ) : (
            <div className={cn("overflow-x-auto transition-opacity motion-reduce:transition-none", query.isFetching && !isActive && "opacity-60")}>
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead className="px-3 text-xs text-muted-foreground">{t("Case", { context: "agent-eval" })}</TableHead>
                    <TableHead className="px-3 text-xs text-muted-foreground">{t("Verdict", { context: "agent-eval" })}</TableHead>
                    <TableHead className="px-3 text-xs text-muted-foreground">{t("Model", { context: "agent-eval" })}</TableHead>
                    <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Duration", { context: "agent-eval" })}</TableHead>
                    <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Model calls")}</TableHead>
                    <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Tool calls", { context: "agent-eval" })}</TableHead>
                    <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Cost", { context: "agent-statistics" })}</TableHead>
                    <TableHead className="px-3 text-xs text-muted-foreground">{t("Conversation", { context: "agent-statistics" })}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {cases.map((evalCase, index) => {
                    const conversationId = evalCase.aiConversationId ?? null;
                    const findings = typeof evalCase.findings === "string" ? evalCase.findings.trim() : "";
                    const repeatHref = typeof evalCase.id === "number" && REPEATABLE_VERDICTS.includes(String(evalCase.verdict ?? "")) ? followUpHref({ kind: "CASE", evalCaseId: evalCase.id }) : null;
                    return (
                      <TableRow key={evalCase.id ?? `${evalCase.caseId}-${index}`} data-slot="agent-quality-eval-case" data-verdict={evalCase.verdict ?? ""} className="hover:bg-transparent">
                        <TableCell className="max-w-md px-3 py-2.5 align-top whitespace-normal">
                          <span className="font-mono text-xs font-semibold break-all">{evalCase.caseId ?? "–"}</span>
                          <span className="block text-xs text-muted-foreground">{[evalCase.suiteName, evalCase.fixtureName, evalCase.flavor].filter((part) => typeof part === "string" && part !== "").join(" · ")}</span>
                          {findings !== "" && (
                            <p data-slot="agent-quality-eval-case-findings" className={cn("mt-1 text-xs whitespace-pre-line", REPEATABLE_VERDICTS.includes(String(evalCase.verdict ?? "")) ? "text-foreground" : "text-muted-foreground")}>
                              {findings}
                            </p>
                          )}
                          {repeatHref !== null && (
                            <AdminHrefLink href={repeatHref} linkComponent={linkComponent} className="mt-1 inline-block text-xs">
                              {t("Prepare repeat", { context: "agent-eval-run" })}
                            </AdminHrefLink>
                          )}
                        </TableCell>
                        <TableCell className="px-3 py-2.5 align-top">
                          <StatusBadge value={(evalCase.verdict ?? null) as AgentQualityEvalVerdict | null} map={AGENT_QUALITY_EVAL_VERDICT} />
                        </TableCell>
                        <TableCell className={describeModelName === undefined ? "px-3 py-2.5 align-top font-mono text-xs" : "px-3 py-2.5 align-top text-sm"} title={evalCase.modelName ?? undefined}>
                          {typeof evalCase.modelName === "string" && evalCase.modelName !== "" ? (describeModelName?.(evalCase.modelName) ?? evalCase.modelName) : "–"}
                        </TableCell>
                        <TableCell className="px-3 py-2.5 text-right align-top text-sm tabular-nums">{formatQualityDuration(evalCase.wallSeconds)}</TableCell>
                        <TableCell className="px-3 py-2.5 text-right align-top text-sm tabular-nums">{typeof evalCase.modelCalls === "number" ? formatUiNumber(evalCase.modelCalls) : "–"}</TableCell>
                        <TableCell className="px-3 py-2.5 text-right align-top text-sm tabular-nums">{typeof evalCase.toolCalls === "number" ? formatUiNumber(evalCase.toolCalls) : "–"}</TableCell>
                        <TableCell className="px-3 py-2.5 text-right align-top text-sm tabular-nums">{formatUsdAmount(evalCase.costUsd, locale)}</TableCell>
                        <TableCell className="px-3 py-2.5 align-top">
                          {conversationId === null ? (
                            <span className="text-muted-foreground">–</span>
                          ) : (
                            <AdminHrefLink href={buildConversationHref?.(conversationId) ?? null} linkComponent={linkComponent} className="font-mono text-xs">
                              #{conversationId}
                            </AdminHrefLink>
                          )}
                        </TableCell>
                      </TableRow>
                    );
                  })}
                </TableBody>
              </Table>
            </div>
          )}
          {!isLoading && caseCount > top && (
            <div className="flex items-center justify-between gap-3 px-3 pt-3">
              <span className="text-sm text-muted-foreground">
                {t("Page %page% of %pages% · %count% cases", { replacements: { page: formatUiNumber(page), pages: formatUiNumber(pageCount), count: formatUiNumber(caseCount) } })}
              </span>
              <span className="flex gap-2">
                <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => state.setValue("page", page - 1 > 1 ? String(page - 1) : "")}>
                  <ChevronLeft aria-hidden />
                  {t("Previous", { context: "agent-eval" })}
                </Button>
                <Button type="button" variant="outline" size="sm" disabled={page >= pageCount} onClick={() => state.setValue("page", String(page + 1))}>
                  {t("Next", { context: "agent-eval" })}
                  <ChevronRight aria-hidden />
                </Button>
              </span>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
};

interface OutcomeCalloutProps {
  run: AgentEvalRun;
  outcome: AgentEvalRunOutcome;
  figures: ReturnType<typeof evalRunProgressFiguresOf>;
  accountName: (accountId: number | null | undefined) => string | null;
  actions: ReactNode;
}

/** Why an ended run ended, in one sentence and its consequences. */
const OutcomeCallout = ({ run, outcome, figures, accountName, actions }: OutcomeCalloutProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const finishedOfPlanned = { finished: formatUiNumber(figures.finished), planned: formatUiNumber(figures.planned) };
  const notRunText = t("{count, plural, one {# case run did not run; it counts neither as passed nor as failed.} other {# case runs did not run; they count neither as passed nor as failed.}}", { count: figures.notRun });
  const cap = typeof run.maxCostInUSD === "number" ? run.maxCostInUSD : null;
  const measured = figures.costSoFarInUSD;
  const judged = figures.passed + figures.failed + figures.errored + figures.withoutVerdict;
  let tone: "info" | "warning" | "destructive" | "success" = "info";
  let title: string;
  let description: string | undefined;
  switch (outcome) {
    case "CAP_REACHED":
      tone = "warning";
      title = t("Cap of %cap% reached after %finished% of %planned% case runs.", { replacements: { cap: formatUsdAmount(cap, locale), ...finishedOfPlanned } });
      description = [
        cap !== null && figures.costAgainstCapInUSD > cap
          ? t("Measured %cost%: %over% over the cap, because running case runs were finished.", { replacements: { cost: formatUsdAmount(figures.costAgainstCapInUSD, locale), over: formatUsdAmount(figures.costAgainstCapInUSD - cap, locale) } })
          : t("Measured %cost%.", { replacements: { cost: formatUsdAmount(figures.costAgainstCapInUSD, locale) } }),
        figures.notRun > 0 ? notRunText : "",
      ]
        .filter((part) => part !== "")
        .join(" ");
      break;
    case "STOPPED":
    case "MAX_DURATION": {
      const stopper = accountName(run.stopRequestedByAccountId);
      title =
        outcome === "MAX_DURATION"
          ? t("Stopped at the time limit after %finished% of %planned% case runs.", { replacements: finishedOfPlanned })
          : stopper !== null
            ? t("Stopped by %who% after %finished% of %planned% case runs.", { replacements: { who: stopper, ...finishedOfPlanned } })
            : t("Stopped after %finished% of %planned% case runs.", { replacements: finishedOfPlanned });
      description = figures.notRun > 0 ? notRunText : undefined;
      break;
    }
    case "ABORTED":
      tone = "destructive";
      title = t("Run #%id% was aborted.", { replacements: { id: String(run.id ?? "") } });
      description = [
        t("Its process ended. %finished% case runs finished and are saved, measured %cost%.", { replacements: { finished: formatUiNumber(figures.finished), cost: formatUsdAmount(measured, locale) } }),
        figures.costAgainstCapInUSD > measured + 0.005 ? t("Counted against the cap, with the default unit for case runs without a result: %cost%.", { replacements: { cost: formatUsdAmount(figures.costAgainstCapInUSD, locale) } }) : "",
        figures.notRun > 0 ? notRunText : "",
      ]
        .filter((part) => part !== "")
        .join(" ");
      break;
    case "START_FAILED":
      tone = "destructive";
      title = t("The run was not started.");
      description = t("No worker took the run in time. Nothing ran and nothing was charged.");
      break;
    case "START_CANCELLED":
      title = t("The start was cancelled.");
      description = t("Nothing ran and nothing was charged.");
      break;
    case "GREEN":
      tone = "success";
      title = t("Green.", { context: "agent-eval-run-state" });
      description = t("Every one of %judged% judged case runs passed.", { replacements: { judged: formatUiNumber(judged) } });
      break;
    case "NOT_GREEN":
      tone = "destructive";
      title = t("Not green.", { context: "agent-eval-run-state" });
      description = t("Of %judged% judged case runs %passed% passed: %failed% failed, %errored% with an error, %withoutVerdict% without a verdict.", {
        replacements: { judged: formatUiNumber(judged), passed: formatUiNumber(figures.passed), failed: formatUiNumber(figures.failed), errored: formatUiNumber(figures.errored), withoutVerdict: formatUiNumber(figures.withoutVerdict) },
      });
      break;
    default:
      title = t("No case run was judged.");
      break;
  }
  return (
    <div data-slot="agent-eval-run-outcome" data-outcome={outcome} className="space-y-2">
      <StatusCallout tone={tone} title={title} description={description} />
      <div className="flex flex-wrap gap-2 empty:hidden">{actions}</div>
    </div>
  );
};
