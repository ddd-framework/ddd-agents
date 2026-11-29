import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { MetricGrid, MetricTile } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { formatDateTime, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { PageHeader, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, type PageLinkComponent, SegmentedControl, type SegmentedControlOption, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronLeft, ChevronRight } from "lucide-react";
import type { ReactNode } from "react";
import { formatShare, formatUsdAmount } from "../control-panel/control-panel-statistics";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentQualityApi } from "./agent-quality-api";
import { AGENT_QUALITY_EVAL_VERDICT, AGENT_QUALITY_EVAL_VERDICT_FILTERS, type AgentQualityEvalVerdictFilter, evalRunModelNamesOf, formatQualityDuration } from "./agent-quality-format";
import type { AgentQualityEvalCase, AgentQualityEvalVerdict } from "./agent-quality-types";

/** The URL keys of the screen: the verdict filter and the page of the cases (1-based). */
export const AGENT_QUALITY_EVAL_RUN_URL_KEYS = ["verdict", "page"] as const;

export interface AgentQualityEvalRunScreenProps {
  /** `createAgentQualityApi(…)` of the host. */
  api: Pick<AgentQualityApi, "useQualityEvalRunQuery">;
  /** The id of the recorded run (the host's route parameter). */
  evalRunId: number;
  /** Where the verdict filter and the page live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** Before the title: the host's link back to the quality screen. */
  backLink?: ReactNode;
  headerActions?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** The link of the conversation a case drove; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** Cases per page (default 50, at most 500). */
  pageSize?: number;
  /** The host's display name of a model by its catalog name ("GPT-6 Luna"); null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
}

const VERDICT_FILTER_OPTIONS: readonly SegmentedControlOption<AgentQualityEvalVerdictFilter>[] = [
  { value: "all", label: m("All", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "failed", label: m("Failed or broken", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "passed", label: m("Passed", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
  { value: "notJudged", label: m("Not judged", { context: "agent-eval-filter" }), context: "agent-eval-filter" },
];

const isVerdictFilter = (value: string): value is AgentQualityEvalVerdictFilter => value in AGENT_QUALITY_EVAL_VERDICT_FILTERS;

/**
 * One recorded evaluation run: what ran and how its cases ended, and its cases with a verdict filter and pages. A
 * case names its fixture and model, its verdict, what went wrong (one finding per line), how long it took, its model
 * and tool calls, what it cost and the conversation it drove.
 */
export const AgentQualityEvalRunScreen = ({ api, evalRunId, urlStateAdapter, backLink, headerActions, linkComponent, buildConversationHref, pageSize = 50, describeModelName }: AgentQualityEvalRunScreenProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const memory = useMemoryUrlState();
  const state = useUrlListState(AGENT_QUALITY_EVAL_RUN_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const verdictFilter: AgentQualityEvalVerdictFilter = isVerdictFilter(state.values.verdict) ? state.values.verdict : "all";
  const top = Math.min(500, Math.max(1, pageSize));
  const page = /^\d+$/.test(state.values.page) && Number(state.values.page) > 0 ? Number(state.values.page) : 1;
  const query = api.useQualityEvalRunQuery({ evalRunId, verdicts: AGENT_QUALITY_EVAL_VERDICT_FILTERS[verdictFilter], top, skip: (page - 1) * top }, { skip: evalRunId <= 0 });
  const run = query.data?.evalRun ?? null;
  const cases = wireElementsOf<AgentQualityEvalCase>(query.data?.cases);
  const caseCount = query.data?.caseCount ?? 0;
  const pageCount = Math.max(1, Math.ceil(caseCount / top));
  const modelNames = evalRunModelNamesOf(run).map((modelName) => describeModelName?.(modelName) ?? modelName);
  const title = run !== null && typeof run.suiteLabel === "string" && run.suiteLabel.trim() !== "" ? run.suiteLabel : t("Run #%id%", { replacements: { id: String(evalRunId) } });

  const header = (
    <PageHeader
      leading={backLink}
      title={title}
      description={
        run !== null
          ? [t("Run #%id%", { replacements: { id: String(evalRunId) } }), formatDateTime(run.startedAt ?? null, ""), formatQualityDuration(run.durationSeconds), modelNames.join(", "), run.host ?? ""]
              .filter((part) => part !== "" && part !== "–")
              .join(" · ")
          : undefined
      }
      actions={headerActions}
    />
  );
  if (evalRunId <= 0 || (query.isError && run === null)) {
    return (
      <div data-slot="agent-quality-eval-run-screen" className="space-y-4">
        {header}
        <StatusCallout tone="destructive" title={t("The evaluation run could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} />
      </div>
    );
  }
  const isLoading = run === null;
  return (
    <div data-slot="agent-quality-eval-run-screen" className="space-y-4">
      {header}
      <MetricGrid columns={6} isLoading={isLoading} skeletonCount={6}>
        <MetricTile label={t("Pass rate")} value={formatShare(run?.passRate, locale)} hint={t("%passed% of %judged% judged cases", { replacements: { passed: formatUiNumber(run?.casesPassed ?? 0), judged: formatUiNumber(run?.casesJudged ?? 0) } })} />
        <MetricTile label={t("Passed", { context: "agent-eval-verdict" })} value={formatUiNumber(run?.casesPassed ?? 0)} />
        <MetricTile label={t("Failed", { context: "agent-eval-verdict" })} value={formatUiNumber(run?.casesFailed ?? 0)} />
        <MetricTile label={t("Error", { context: "agent-eval-verdict" })} value={formatUiNumber(run?.casesErrored ?? 0)} hint={t("Did not finish")} />
        <MetricTile label={t("Not judged", { context: "agent-eval-filter" })} value={formatUiNumber((run?.casesNotApplicable ?? 0) + (run?.casesFailedAsExpected ?? 0))} hint={t("Not applicable, or failing by design")} />
        <MetricTile label={t("Cases", { context: "agent-eval" })} value={formatUiNumber(run?.casesTotal ?? 0)} hint={typeof run?.command === "string" ? <span className="font-mono break-all">{run.command}</span> : undefined} />
      </MetricGrid>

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
          {isLoading ? (
            <div className="space-y-2 px-3">
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-10 w-full" />
            </div>
          ) : cases.length === 0 ? (
            <p className="px-3 py-10 text-center text-sm text-muted-foreground">{verdictFilter === "all" ? t("This run recorded no case.") : t("No case with this verdict.")}</p>
          ) : (
            <div className={cn("overflow-x-auto transition-opacity motion-reduce:transition-none", query.isFetching && "opacity-60")}>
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
                    return (
                      <TableRow key={evalCase.id ?? `${evalCase.caseId}-${index}`} data-slot="agent-quality-eval-case" data-verdict={evalCase.verdict ?? ""} className="hover:bg-transparent">
                        <TableCell className="max-w-md px-3 py-2.5 align-top whitespace-normal">
                          <span className="font-mono text-xs font-semibold break-all">{evalCase.caseId ?? "–"}</span>
                          <span className="block text-xs text-muted-foreground">{[evalCase.suiteName, evalCase.fixtureName, evalCase.flavor].filter((part) => typeof part === "string" && part !== "").join(" · ")}</span>
                          {findings !== "" && (
                            <p data-slot="agent-quality-eval-case-findings" className={cn("mt-1 text-xs whitespace-pre-line", evalCase.verdict === "FAIL" || evalCase.verdict === "ERROR" ? "text-foreground" : "text-muted-foreground")}>
                              {findings}
                            </p>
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
