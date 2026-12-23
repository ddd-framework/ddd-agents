import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { formatDateTime, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, type PageLinkComponent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronLeft, ChevronRight, FlaskConical, Play } from "lucide-react";
import { type ReactNode, useEffect, useRef } from "react";
import { formatUsdAmount } from "../control-panel/control-panel-statistics";
import type { AgentQualityApi } from "../quality/agent-quality-api";
import { evalRunModelNamesOf, formatQualityDuration } from "../quality/agent-quality-format";
import type { AgentQualityEvalRunSummary } from "../quality/agent-quality-types";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { ScreenHead } from "../shared/ScreenHead";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentEvalsApi } from "./agent-evals-api";
import { AGENT_EVAL_RUN_OUTCOME, effectiveEvalRunStatusOf, evalRunOutcomeOf, evalRunProgressFiguresOf, evalRunRemainingSecondsOf, isActiveEvalRunStatus } from "./agent-evals-format";
import { EvalCapMeter } from "./EvalCapMeter";

/** The URL key of the screen: how many of the newest runs are skipped. */
/** The columns of the run list, the same on every row and on the head (from `sm` up; below it a row stacks). */
const RUN_LIST_COLUMNS = "sm:grid-cols-[minmax(0,2fr)_minmax(0,1.2fr)_9rem_minmax(0,1.4fr)_7rem]";

export const AGENT_EVALUATION_URL_KEYS = ["runsOffset"] as const;

export interface AgentEvaluationScreenProps {
  /** `createAgentQualityApi(…)` of the host: the stored runs. */
  qualityApi: Pick<AgentQualityApi, "useQualityEvalRunsQuery">;
  /** `createAgentEvalsApi(…)` of the host: the catalog and the active run. */
  evalsApi: Pick<AgentEvalsApi, "useEvalSuitesQuery" | "useActiveEvalRunQuery">;
  /** The agent's display name in the texts ("A run sends %agentName% through fixed cases"); default "the agent". */
  agentName?: string;
  /** Where the page of the runs lives: the host's URL adapter. Without one it lives in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** The page title; default "Evaluation". Already translated. */
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's own content (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The host's route of one run (`AgentEvalRunScreen`); `null` / absent = the runs are not links. */
  buildEvalRunHref?: (evalRunId: number) => string | null;
  /** The host's start screen (`AgentEvalRunStartScreen`); absent = no "Start run". */
  evalRunStartHref?: string | null;
  /** The host's display name of a model by its catalog name; null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** The host's name of an account (who started a run); null = "Account #id". */
  describeAccount?: (accountId: number) => string | null;
  /** Runs per page (default 20, at most 200). */
  pageSize?: number;
}

/**
 * The evaluation of the agent: the run that runs now (how far, about how long still, cost so far against the cap), and
 * the runs, the newest first, each with its state (running, stopped, cap reached, aborted, green, not green), who
 * started it (an account or the console), its models, its case runs and its total cost; "Start run" (locked while a
 * run runs). Without any run: what a run is, the suites found and how the first estimate is priced.
 */
export const AgentEvaluationScreen = ({
  qualityApi,
  evalsApi,
  agentName,
  urlStateAdapter,
  title,
  description,
  headerActions,
  belowHeader,
  linkComponent,
  buildEvalRunHref,
  evalRunStartHref,
  describeModelName,
  describeAccount,
  pageSize = 20,
}: AgentEvaluationScreenProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const memory = useMemoryUrlState();
  const state = useUrlListState(AGENT_EVALUATION_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const runsOffset = /^\d+$/.test(state.values.runsOffset) ? Number(state.values.runsOffset) : 0;
  const shownPageSize = Math.min(200, Math.max(1, pageSize));
  const runsQuery = qualityApi.useQualityEvalRunsQuery({ limit: shownPageSize + 1, offset: runsOffset });
  const suitesQuery = evalsApi.useEvalSuitesQuery(undefined);
  const activeRunQuery = evalsApi.useActiveEvalRunQuery(undefined);
  const activeRun = activeRunQuery.data?.evalRun ?? suitesQuery.data?.activeRun ?? null;
  // a run that ends (or starts) changes the list: read it again
  const activeRunId = activeRun?.id ?? null;
  const shownActiveRunId = useRef(activeRunId);
  useEffect(() => {
    if (shownActiveRunId.current === activeRunId) return;
    shownActiveRunId.current = activeRunId;
    void runsQuery.refetch();
  }, [activeRunId, runsQuery]);
  const runs = runsQuery.data?.evalRuns == null ? null : wireElementsOf<AgentQualityEvalRunSummary>(runsQuery.data.evalRuns);
  const shownRuns = (runs ?? []).slice(0, shownPageSize);
  const hasMoreRuns = (runs ?? []).length > shownPageSize;
  const catalog = wireElementsOf(suitesQuery.data?.suites);
  const caseTotal = catalog.reduce((total, suite) => total + (suite.caseCount ?? 0), 0);
  const shownAgentName = agentName !== undefined && agentName.trim() !== "" ? agentName : t("the agent");
  const accountName = (origin: string | null | undefined, accountId: number | null | undefined): string | null =>
    origin === "CONSOLE" ? t("Console", { context: "agent-eval-origin" }) : typeof accountId === "number" ? (describeAccount?.(accountId) ?? t("Account #%id%", { replacements: { id: String(accountId) } })) : null;
  const startHref = typeof evalRunStartHref === "string" && evalRunStartHref !== "" ? evalRunStartHref : null;

  const startAction =
    startHref === null ? null : activeRun !== null ? (
      <span className="flex flex-col items-end gap-0.5">
        <Button type="button" disabled data-slot="agent-evaluation-start">
          <Play aria-hidden />
          {t("Start run", { context: "agent-eval-start" })}
        </Button>
        <span className="text-xs text-muted-foreground">{t("Locked while run #%id% is running.", { replacements: { id: String(activeRun.id ?? "") } })}</span>
      </span>
    ) : (
      <AdminHrefLink href={startHref} linkComponent={linkComponent} className="inline-flex h-9 items-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground no-underline hover:bg-primary/90 hover:no-underline">
        <Play aria-hidden className="size-4" />
        {t("Start run", { context: "agent-eval-start" })}
      </AdminHrefLink>
    );

  const activeFigures = evalRunProgressFiguresOf(activeRun);
  const activeRunHasLabel = typeof activeRun?.suiteLabel === "string" && activeRun.suiteLabel.trim() !== "";
  const activeRemaining = activeRun !== null ? evalRunRemainingSecondsOf(activeRun, Date.now()) : null;
  const isEmpty = runs !== null && shownRuns.length === 0 && runsOffset === 0;

  return (
    <div data-slot="agent-evaluation-screen" className="space-y-4">
      <ScreenHead
        belowHeader={belowHeader}
        header={
          <PageHeader
            title={title ?? t("Evaluation", { context: "agent-evaluation" })}
            description={description ?? t("Runs of the evaluation suites: what they passed and what they cost.")}
            actions={
              <>
                {headerActions}
                {!isEmpty && startAction}
              </>
            }
          />
        }
      />

      {activeRun !== null && (
        <Card data-slot="agent-evaluation-active-run" className="gap-0 py-0">
          <CardContent className="grid gap-4 px-5 py-4 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_auto] md:items-center">
            <div className="min-w-0 space-y-1">
              <div className="flex flex-wrap items-center gap-2">
                <StatusBadge value={evalRunOutcomeOf(activeRun)} map={AGENT_EVAL_RUN_OUTCOME} />
                <span className="text-sm font-semibold break-all">{activeRunHasLabel ? activeRun.suiteLabel : t("Run #%id%", { replacements: { id: String(activeRun.id ?? "") } })}</span>
              </div>
              <p className="text-sm text-muted-foreground">
                {[
                  // the id shows once: in the title when the run has no label of its own, else here
                  activeRunHasLabel ? t("Run #%id%", { replacements: { id: String(activeRun.id ?? "") } }) : "",
                  (activeRun.selection?.suites ?? []).join(", "),
                  accountName(activeRun.origin, activeRun.startedByAccountId) !== null ? t("by %who%", { replacements: { who: accountName(activeRun.origin, activeRun.startedByAccountId) ?? "" } }) : "",
                ]
                  .filter((part) => part !== "")
                  .join(" · ")}
              </p>
              <p className="text-sm tabular-nums">
                {t("%finished% of %planned% case runs finished", { replacements: { finished: formatUiNumber(activeFigures.finished), planned: formatUiNumber(activeFigures.planned) } })}
                {activeFigures.running > 0 && ` · ${t("{count, plural, one {# running} other {# running}}", { count: activeFigures.running })}`}
                {activeRemaining !== null && ` · ${t("about %duration% left", { replacements: { duration: formatQualityDuration(activeRemaining) } })}`}
              </p>
            </div>
            <EvalCapMeter valueInUSD={activeFigures.costAgainstCapInUSD} capInUSD={typeof activeRun.maxCostInUSD === "number" ? activeRun.maxCostInUSD : null} label={t("Cost so far", { context: "agent-eval-cost" })} />
            {typeof activeRun.id === "number" && (
              <AdminHrefLink href={buildEvalRunHref?.(activeRun.id) ?? null} linkComponent={linkComponent} className="text-sm font-medium">
                {t("View run")}
              </AdminHrefLink>
            )}
          </CardContent>
        </Card>
      )}

      {runsQuery.isError && runs === null ? (
        <StatusCallout tone="destructive" title={t("The evaluation runs could not be loaded.")} description={normalizeDddError(runsQuery.error, "").message} />
      ) : runs === null ? (
        <div className="space-y-2">
          <Skeleton className="h-16 w-full" />
          <Skeleton className="h-16 w-full" />
          <Skeleton className="h-16 w-full" />
        </div>
      ) : isEmpty ? (
        <Card data-slot="agent-evaluation-empty" className="gap-0 py-0">
          <CardContent className="flex flex-col items-center gap-3 px-5 py-12 text-center">
            <FlaskConical aria-hidden className="size-8 text-muted-foreground" />
            <h2 className="text-lg font-semibold">{t("No run yet")}</h2>
            <p className="max-w-lg text-sm text-muted-foreground">
              {t("A run sends %agentName% through fixed cases and shows what it passes. Before anything starts you see what the run costs and set a cap.", { replacements: { agentName: shownAgentName } })}
            </p>
            {startHref !== null && (
              <AdminHrefLink href={startHref} linkComponent={linkComponent} className="inline-flex h-9 items-center gap-2 rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground no-underline hover:bg-primary/90 hover:no-underline">
                <Play aria-hidden className="size-4" />
                {t("Prepare first run")}
              </AdminHrefLink>
            )}
            <p className="text-xs text-muted-foreground">{t("Runs started on the console show here too.")}</p>
            {catalog.length > 0 && (
              <p className="max-w-lg text-xs text-muted-foreground">
                {t("{count, plural, one {# suite with %cases% cases found.} other {# suites with %cases% cases found.}}", { count: catalog.length, replacements: { cases: formatUiNumber(caseTotal) } })}{" "}
                {t("The first estimate has no measurements yet: it uses the default of %unit% per case run, and the cap must cover it. After the first run the estimate uses its measurements.", {
                  replacements: { unit: formatUsdAmount(suitesQuery.data?.environment?.defaultCaseRunCostInUSD ?? null, locale) },
                })}
              </p>
            )}
          </CardContent>
        </Card>
      ) : (
        <Card data-slot="agent-evaluation-runs" className="gap-0 py-0">
          <CardContent className="px-5 py-4">
            <h2 className="text-base font-semibold">{t("Latest runs")}</h2>
            <p className="text-sm text-muted-foreground">{t("Green means: every judged case run passed.")}</p>
            {shownRuns.length === 0 ? (
              <p className="py-8 text-center text-sm text-muted-foreground">{t("No older evaluation run.")}</p>
            ) : (
              <ul className={cn("divide-y divide-border transition-opacity motion-reduce:transition-none", runsQuery.isFetching && "opacity-60")}>
                <li aria-hidden data-slot="agent-evaluation-runs-head" className={cn("hidden py-2 text-xs text-muted-foreground sm:grid", RUN_LIST_COLUMNS)}>
                  <span>{t("Run", { context: "agent-evaluation-column" })}</span>
                  <span>{t("Models", { context: "agent-evaluation-column" })}</span>
                  <span>{t("State", { context: "agent-evaluation-column" })}</span>
                  <span>{t("Cases", { context: "agent-evaluation-column" })}</span>
                  <span className="text-right">{t("Cost", { context: "agent-evaluation-column" })}</span>
                </li>
                {shownRuns.map((run, index) => {
                  const evalRunId = run.evalRunId ?? null;
                  const outcome = evalRunOutcomeOf(run);
                  const starter = accountName(run.origin, run.startedByAccountId);
                  const models = evalRunModelNamesOf(run).map((modelName) => describeModelName?.(modelName) ?? modelName);
                  const judged = run.casesJudged ?? 0;
                  const cost = run.totalCostInUSD ?? run.costInUSD ?? null;
                  const hasOwnLabel = typeof run.suiteLabel === "string" && run.suiteLabel.trim() !== "";
                  const label = hasOwnLabel ? run.suiteLabel : evalRunId !== null ? t("Run #%id%", { replacements: { id: String(evalRunId) } }) : t("Evaluation run");
                  return (
                    <li key={evalRunId ?? index} data-slot="agent-evaluation-run" data-eval-run={evalRunId ?? ""} data-outcome={outcome} className={cn("grid gap-x-4 gap-y-1 py-3 sm:items-center", RUN_LIST_COLUMNS)}>
                      <div className="min-w-0">
                        <AdminHrefLink href={evalRunId === null ? null : (buildEvalRunHref?.(evalRunId) ?? null)} linkComponent={linkComponent} className="text-sm font-semibold break-all">
                          {label}
                        </AdminHrefLink>
                        <span className="block text-xs text-muted-foreground">
                          {[hasOwnLabel && evalRunId !== null ? `#${evalRunId}` : "", formatDateTime(run.startedAt ?? null, ""), starter ?? ""].filter((part) => part !== "").join(" · ")}
                        </span>
                      </div>
                      <span className={cn("min-w-0 text-xs break-all text-muted-foreground", describeModelName === undefined && "font-mono")}>{models.join(", ")}</span>
                      <span className="min-w-0">
                        <StatusBadge value={outcome} map={AGENT_EVAL_RUN_OUTCOME} />
                      </span>
                      <span className="min-w-0 text-xs text-muted-foreground tabular-nums">
                        {[
                          judged > 0 ? t("%passed% of %judged% passed", { replacements: { passed: formatUiNumber(run.casesPassed ?? 0), judged: formatUiNumber(judged) } }) : isActiveEvalRunStatus(effectiveEvalRunStatusOf(run)) ? t("No case run judged yet.") : t("No case run was judged."),
                          (run.casesWithoutVerdict ?? 0) > 0 ? t("%count% without a verdict", { replacements: { count: formatUiNumber(run.casesWithoutVerdict ?? 0) } }) : "",
                          (run.casesNotRun ?? 0) > 0 ? t("%count% not run", { replacements: { count: formatUiNumber(run.casesNotRun ?? 0) } }) : "",
                          (run.casesSkipped ?? 0) > 0 ? t("%count% skipped", { replacements: { count: formatUiNumber(run.casesSkipped ?? 0) } }) : "",
                        ]
                          .filter((part) => part !== "")
                          .join(" · ")}
                      </span>
                      <span className="text-sm tabular-nums sm:text-right" data-slot="agent-evaluation-run-cost">
                        {formatUsdAmount(cost, locale)}
                        {typeof run.maxCostInUSD === "number" && <span className="block text-xs text-muted-foreground">{t("cap %cap%", { replacements: { cap: formatUsdAmount(run.maxCostInUSD, locale) } })}</span>}
                      </span>
                    </li>
                  );
                })}
              </ul>
            )}
            {(runsOffset > 0 || hasMoreRuns) && (
              <div className="flex items-center justify-end gap-2 border-t border-border pt-3">
                <Button type="button" variant="outline" size="sm" disabled={runsOffset === 0} onClick={() => state.setValue("runsOffset", runsOffset - shownPageSize > 0 ? String(runsOffset - shownPageSize) : "")}>
                  <ChevronLeft aria-hidden />
                  {t("Newer", { context: "agent-quality" })}
                </Button>
                <Button type="button" variant="outline" size="sm" disabled={!hasMoreRuns} onClick={() => state.setValue("runsOffset", String(runsOffset + shownPageSize))}>
                  {t("Older", { context: "agent-quality" })}
                  <ChevronRight aria-hidden />
                </Button>
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
};
