import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { MetricGrid, MetricTile, NoteList } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, getUiLocale, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import {
  Button,
  Card,
  CardContent,
  cn,
  type PageLinkComponent,
  SegmentedControl,
  type SegmentedControlOption,
  Skeleton,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowDown } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import type { AdminPeriod, AdminPeriodGranularity } from "../period/admin-period";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import type { AgentControlPanelStatistics, AgentConversationStat, AgentToolResponseStat, AgentTopConversationsOrder } from "./agent-control-panel-types";
import {
  buildControlPanelKeyFigures,
  controlPanelBucketsOf,
  controlPanelSeriesValuesOf,
  formatBucketTick,
  formatBucketTitle,
  formatCharacterCount,
  formatShare,
  formatUsdAmount,
  hasControlPanelSequencePoints,
  sortToolResponseStats,
  type ToolResponseStatSort,
} from "./control-panel-statistics";
import { AGENT_SERIES_COLOR_VALUES, type AgentTimeSeriesChartProps, type AgentTimeSeriesChartRenderer, type AgentTimeSeriesChartSeries } from "./time-series-chart";
import { TimeSeriesChartCard } from "./TimeSeriesChartCard";
import { ToolResponseSamplesDrawer } from "./ToolResponseSamplesDrawer";
import type { SeriesFillSlot } from "../blocks/series-fill-classes";

export interface StatisticsTabProps {
  api: AgentControlPanelApi;
  period: AdminPeriod;
  granularity: AdminPeriodGranularity;
  excludeTestUsers: boolean;
  topConversationsOrder: AgentTopConversationsOrder;
  onTopConversationsOrderChange: (order: AgentTopConversationsOrder) => void;
  /** The tool whose responses are open in the drawer; `null` = closed. */
  selectedToolName: string | null;
  onSelectTool: (toolName: string | null) => void;
  linkComponent?: PageLinkComponent;
  buildConversationHref?: (conversationId: number) => string | null;
  buildAccountHref?: (accountId: number) => string | null;
  renderTimeSeriesChart?: AgentTimeSeriesChartRenderer;
}

const CHART_HEIGHT = 220;
/** The height of the three small charts beside each other. */
const SMALL_CHART_HEIGHT = 180;
/** How many of the top conversations show before "Show all". */
const TOP_CONVERSATIONS_SHOWN = 10;

const TOP_ORDER_OPTIONS: readonly SegmentedControlOption<AgentTopConversationsOrder>[] = [
  { value: "totalCostInUSD", label: m("Cost", { context: "agent-statistics" }), context: "agent-statistics" },
  { value: "totalTokens", label: m("Tokens", { context: "agent-statistics" }), context: "agent-statistics" },
  { value: "messageCount", label: m("Messages", { context: "agent-statistics" }), context: "agent-statistics" },
];

const seriesOf = (key: string, label: string, colorSlot: SeriesFillSlot, values: number[]): AgentTimeSeriesChartSeries => ({
  key,
  label,
  colorSlot,
  color: AGENT_SERIES_COLOR_VALUES[colorSlot],
  values,
  total: values.reduce((sum, value) => sum + value, 0),
});

interface SortableHeadProps {
  sort: ToolResponseStatSort;
  activeSort: ToolResponseStatSort;
  onSort: (sort: ToolResponseStatSort) => void;
  children: ReactNode;
}

/** A numeric column header that orders the tool table by its measure, largest first. */
const SortableHead = ({ sort, activeSort, onSort, children }: SortableHeadProps) => (
  <TableHead aria-sort={activeSort === sort ? "descending" : undefined} className="px-2 text-right text-xs whitespace-nowrap text-muted-foreground">
    <button
      type="button"
      onClick={() => onSort(sort)}
      className={cn("inline-flex items-center gap-1 rounded-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring", activeSort === sort && "font-semibold text-foreground")}
    >
      {children}
      <ArrowDown aria-hidden className={cn("size-3", activeSort !== sort && "invisible")} />
    </button>
  </TableHead>
);

interface ToolResponseStatsCardProps {
  statistics: AgentControlPanelStatistics;
  selectedToolName: string | null;
  onSelectTool: (toolName: string) => void;
}

const ToolResponseStatsCard = ({ statistics, selectedToolName, onSelectTool }: ToolResponseStatsCardProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const [sort, setSort] = useState<ToolResponseStatSort>("sum");
  const stats = useMemo(() => sortToolResponseStats(wireElementsOf<AgentToolResponseStat>(statistics.toolResponseStats), sort), [statistics, sort]);
  const headProps = { activeSort: sort, onSort: setSort };
  return (
    <Card data-slot="tool-response-stats" className="gap-0 py-0">
      <CardContent className="px-2 py-4">
        <div className="px-3 pb-2">
          <h3 className="text-base font-semibold">{t("Tools by response size")}</h3>
          <p className="text-sm text-muted-foreground">{t("What each tool put into the context, in characters. A row opens its largest responses.")}</p>
        </div>
        {statistics.toolResponseDataAvailable === false ? (
          <StatusCallout size="compact" tone="warning" className="mx-3" title={t("The tool sizes are not available on this database.")} description={t("The generated tool columns of the message table are missing.")} />
        ) : stats.length === 0 ? (
          <p className="px-3 py-6 text-center text-sm text-muted-foreground">{t("No tool was called in this period.")}</p>
        ) : (
          <div className="max-h-[26rem] overflow-auto">
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="w-full max-w-0 px-3 text-xs text-muted-foreground">{t("Tool", { context: "agent-statistics" })}</TableHead>
                  <SortableHead sort="calls" {...headProps}>
                    {t("Calls", { context: "agent-statistics" })}
                  </SortableHead>
                  <SortableHead sort="avg" {...headProps}>
                    {t("Ø size")}
                  </SortableHead>
                  <SortableHead sort="max" {...headProps}>
                    {t("Largest", { context: "agent-statistics" })}
                  </SortableHead>
                  <SortableHead sort="sum" {...headProps}>
                    {t("Total size")}
                  </SortableHead>
                  <SortableHead sort="failed" {...headProps}>
                    {t("Failed", { context: "agent-statistics" })}
                  </SortableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {stats.map((stat) => (
                  <TableRow key={stat.toolName} data-tool={stat.toolName} aria-current={selectedToolName === stat.toolName ? "true" : undefined} onClick={() => onSelectTool(stat.toolName)} className="cursor-pointer aria-[current=true]:bg-tint-strong">
                    <TableCell className="w-full max-w-0 px-3 py-2">
                      <button
                        type="button"
                        onClick={(event) => {
                          event.stopPropagation();
                          onSelectTool(stat.toolName);
                        }}
                        className="block max-w-full truncate rounded-sm text-left font-mono text-xs text-primary-emphasis outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        title={stat.toolName}
                      >
                        {stat.toolName}
                      </button>
                    </TableCell>
                    <TableCell className="px-2 py-2 text-right whitespace-nowrap tabular-nums">{formatUiNumber(stat.callCount ?? 0)}</TableCell>
                    <TableCell className="px-2 py-2 text-right whitespace-nowrap tabular-nums">{formatCharacterCount(stat.avgResultChars, locale)}</TableCell>
                    <TableCell className="px-2 py-2 text-right whitespace-nowrap tabular-nums">{formatCharacterCount(stat.maxResultChars, locale)}</TableCell>
                    <TableCell className="px-2 py-2 text-right whitespace-nowrap tabular-nums">{formatCharacterCount(stat.sumResultChars, locale)}</TableCell>
                    <TableCell className="px-2 py-2 text-right whitespace-nowrap tabular-nums">
                      {stat.failedCallCount === null || stat.failedCallCount === undefined ? (
                        <span className="text-muted-foreground">–</span>
                      ) : stat.failedCallCount > 0 ? (
                        formatUiNumber(stat.failedCallCount)
                      ) : (
                        <span className="text-muted-foreground">0</span>
                      )}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        )}
      </CardContent>
    </Card>
  );
};

interface TopConversationsCardProps extends Pick<StatisticsTabProps, "linkComponent" | "buildConversationHref" | "buildAccountHref" | "topConversationsOrder" | "onTopConversationsOrderChange"> {
  statistics: AgentControlPanelStatistics;
  isRefreshing: boolean;
}

const TopConversationsCard = ({ statistics, isRefreshing, linkComponent, buildConversationHref, buildAccountHref, topConversationsOrder, onTopConversationsOrderChange }: TopConversationsCardProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const [showsAll, setShowsAll] = useState(false);
  const conversations = wireElementsOf<AgentConversationStat>(statistics.topConversations);
  const shown = showsAll ? conversations : conversations.slice(0, TOP_CONVERSATIONS_SHOWN);
  const largestCost = conversations.reduce((largest, conversation) => Math.max(largest, conversation.totalCostInUSD ?? 0), 0);
  return (
    <Card data-slot="top-conversations" className="gap-0 py-0">
      <CardContent className="px-2 py-4">
        <div className="flex flex-wrap items-start justify-between gap-2 px-3 pb-2">
          <div>
            <h3 className="text-base font-semibold">{t("Top conversations")}</h3>
            <p className="text-sm text-muted-foreground">{t("With their sub-agents, by what they cost or how long they are.")}</p>
          </div>
          <SegmentedControl<AgentTopConversationsOrder> aria-label={t("Order the top conversations by")} value={topConversationsOrder} onValueChange={onTopConversationsOrderChange} options={TOP_ORDER_OPTIONS} />
        </div>
        {conversations.length === 0 ? (
          <p className="px-3 py-6 text-center text-sm text-muted-foreground">{t("No conversation in this period.")}</p>
        ) : (
          <div className={cn("transition-opacity motion-reduce:transition-none", isRefreshing && "opacity-60")}>
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="px-3 text-xs text-muted-foreground">{t("Conversation", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Messages", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Tokens", { context: "agent-statistics" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Cost", { context: "agent-statistics" })}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {shown.map((conversation) => {
                  const title = typeof conversation.title === "string" && conversation.title.trim() !== "" ? conversation.title : t("Conversation #%id%", { replacements: { id: String(conversation.conversationId) } });
                  const accountId = conversation.accountId ?? null;
                  return (
                    <TableRow key={conversation.conversationId} className="hover:bg-transparent">
                      <TableCell className="max-w-72 px-3 py-2 whitespace-normal">
                        <AdminHrefLink href={buildConversationHref?.(conversation.conversationId) ?? null} linkComponent={linkComponent} className="line-clamp-2 text-sm font-medium break-words">
                          {title}
                        </AdminHrefLink>
                        <div className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                          <span className="font-mono">#{conversation.conversationId}</span>
                          {accountId !== null && (
                            <AdminHrefLink href={buildAccountHref?.(accountId) ?? null} linkComponent={linkComponent}>
                              {t("Account #%id%", { replacements: { id: String(accountId) } })}
                            </AdminHrefLink>
                          )}
                          <DateCell value={conversation.created} className="text-xs" />
                        </div>
                      </TableCell>
                      <TableCell className="px-3 py-2 text-right align-top tabular-nums">{formatUiNumber(conversation.messageCount ?? 0)}</TableCell>
                      <TableCell className="px-3 py-2 text-right align-top tabular-nums">{formatCharacterCount(conversation.totalTokens ?? 0, locale)}</TableCell>
                      <TableCell className="w-24 px-3 py-2 text-right align-top">
                        <span className="font-semibold tabular-nums">{formatUsdAmount(conversation.totalCostInUSD ?? 0, locale)}</span>
                        <span aria-hidden className="mt-1 ml-auto block h-1 rounded-full bg-[color:var(--series-1,var(--brand))]" style={{ width: `${largestCost > 0 ? Math.max(4, ((conversation.totalCostInUSD ?? 0) / largestCost) * 100) : 0}%` }} />
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
            {conversations.length > TOP_CONVERSATIONS_SHOWN && (
              <div className="px-3 pt-2">
                <Button type="button" variant="ghost" size="sm" onClick={() => setShowsAll((current) => !current)}>
                  {showsAll ? t("Show fewer") : t("Show all %count%", { replacements: { count: formatUiNumber(conversations.length) } })}
                </Button>
              </div>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
};

/**
 * The statistics of a range: the key figures, the cost per bucket (by origin when the statistics carry it), three small
 * charts (tokens, conversations, active accounts per bucket: one axis each), the tools by response size (a row opens
 * its largest responses) and the top conversations.
 */
export const StatisticsTab = ({
  api,
  period,
  granularity,
  excludeTestUsers,
  topConversationsOrder,
  onTopConversationsOrderChange,
  selectedToolName,
  onSelectTool,
  linkComponent,
  buildConversationHref,
  buildAccountHref,
  renderTimeSeriesChart,
}: StatisticsTabProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const query = api.useControlPanelStatisticsQuery({ from: period.from, to: period.to, granularity, excludeTestUsers, topConversationsOrderBy: topConversationsOrder });
  const statistics = query.data?.statistics ?? null;
  const isLoading = query.isLoading || (statistics === null && query.isFetching);
  const figures = useMemo(() => buildControlPanelKeyFigures(statistics), [statistics]);

  const charts = useMemo(() => {
    const usage = statistics?.aiUsagePerBucket;
    const byOrigin = statistics?.costInUSDPerBucketByOrigin;
    const sequences = [
      statistics?.conversationsPerBucket,
      statistics?.activeAccountsPerBucket,
      usage?.inputTokensPerBucket,
      usage?.outputTokensPerBucket,
      usage?.costInUSDPerBucket,
      byOrigin?.chatCostInUSDPerBucket,
      byOrigin?.scheduledRunCostInUSDPerBucket,
      byOrigin?.voiceCostInUSDPerBucket,
    ];
    const buckets = controlPanelBucketsOf(period.from, period.to, granularity, sequences);
    const valuesOf = (sequence: Parameters<typeof controlPanelSeriesValuesOf>[0]) => controlPanelSeriesValuesOf(sequence, buckets, granularity);
    const hasOrigins = [byOrigin?.chatCostInUSDPerBucket, byOrigin?.scheduledRunCostInUSDPerBucket, byOrigin?.voiceCostInUSDPerBucket].some(hasControlPanelSequencePoints);
    const countFormat = (value: number) => formatUiNumber(value);
    const compactFormat = (value: number) => new Intl.NumberFormat(locale, { notation: "compact", maximumFractionDigits: 1 }).format(value);
    const shared = {
      buckets,
      granularity,
      formatBucket: (bucket: string) => formatBucketTick(bucket, locale),
      formatBucketTitle: (bucket: string) => (granularity === "WEEK" ? t("Week from %date%", { replacements: { date: formatBucketTitle(bucket, locale) } }) : formatBucketTitle(bucket, locale)),
      totalLabel: t("Total", { context: "agent-statistics" }),
      height: CHART_HEIGHT,
    };
    const cost: AgentTimeSeriesChartProps = {
      ...shared,
      chartId: "cost",
      ariaLabel: granularity === "WEEK" ? t("Cost per week") : t("Cost per day"),
      kind: "bar",
      series: hasOrigins
        ? [
            seriesOf("chat", t("Chat", { context: "agent-origin" }), "series1", valuesOf(byOrigin?.chatCostInUSDPerBucket)),
            seriesOf("scheduledRuns", t("Scheduled runs", { context: "agent-origin" }), "series3", valuesOf(byOrigin?.scheduledRunCostInUSDPerBucket)),
            seriesOf("voice", t("Voice", { context: "agent-origin" }), "series4", valuesOf(byOrigin?.voiceCostInUSDPerBucket)),
          ]
        : [seriesOf("cost", t("Cost", { context: "agent-statistics" }), "series1", valuesOf(usage?.costInUSDPerBucket))],
      formatValue: (value) => formatUsdAmount(value, locale),
      formatAxisValue: (value) => new Intl.NumberFormat(locale, { style: "currency", currency: "USD", notation: "compact", maximumFractionDigits: 2 }).format(value),
    };
    // conversations and active accounts differ by orders of magnitude: one chart each, never two scales on one axis
    const conversations: AgentTimeSeriesChartProps = {
      ...shared,
      height: SMALL_CHART_HEIGHT,
      chartId: "conversations",
      ariaLabel: granularity === "WEEK" ? t("Conversations per week") : t("Conversations per day"),
      kind: "bar",
      series: [seriesOf("conversations", t("Conversations", { context: "agent-statistics" }), "series1", valuesOf(statistics?.conversationsPerBucket))],
      formatValue: countFormat,
      formatAxisValue: compactFormat,
      isWholeNumbers: true,
    };
    const activeAccounts: AgentTimeSeriesChartProps = {
      ...shared,
      height: SMALL_CHART_HEIGHT,
      chartId: "activeAccounts",
      ariaLabel: granularity === "WEEK" ? t("Active accounts per week") : t("Active accounts per day"),
      kind: "line",
      series: [seriesOf("activeAccounts", t("Active accounts"), "series3", valuesOf(statistics?.activeAccountsPerBucket))],
      formatValue: countFormat,
      formatAxisValue: compactFormat,
      isWholeNumbers: true,
    };
    const tokens: AgentTimeSeriesChartProps = {
      ...shared,
      height: SMALL_CHART_HEIGHT,
      chartId: "tokens",
      ariaLabel: granularity === "WEEK" ? t("Tokens per week") : t("Tokens per day"),
      kind: "bar",
      series: [
        seriesOf("inputTokens", t("Input", { context: "agent-tokens" }), "series7", valuesOf(usage?.inputTokensPerBucket)),
        seriesOf("outputTokens", t("Output", { context: "agent-tokens" }), "series2", valuesOf(usage?.outputTokensPerBucket)),
      ],
      formatValue: countFormat,
      formatAxisValue: compactFormat,
      isWholeNumbers: true,
    };
    return { cost, conversations, activeAccounts, tokens, hasOrigins };
  }, [statistics, period.from, period.to, granularity, locale, t]);

  if (query.isError && statistics === null) {
    return <StatusCallout tone="destructive" title={t("The statistics could not be loaded.")} description={normalizeDddError(query.error, "").message} />;
  }

  const isFromMessageRows = statistics?.costInUSDPerBucketByOrigin?.isFromMessageRows === true;
  const periodHint = t("{count, plural, one {# day} other {# days}}", { count: period.dayCount });
  return (
    <div data-slot="agent-statistics-tab" className={cn("space-y-4 transition-opacity motion-reduce:transition-none", query.isFetching && !isLoading && "opacity-80")}>
      <MetricGrid columns={4} isLoading={isLoading} skeletonCount={8}>
        <MetricTile label={t("Cost", { context: "agent-statistics" })} value={formatUsdAmount(figures.costInUSD, locale)} hint={periodHint} />
        <MetricTile label={t("Cost per conversation")} value={formatUsdAmount(figures.costPerConversationInUSD, locale)} hint={figures.costPerConversationInUSD === null ? t("No cost or no conversation") : undefined} />
        <MetricTile
          label={t("Tokens", { context: "agent-statistics" })}
          value={formatCharacterCount(figures.totalTokens, locale)}
          hint={
            figures.totalTokens === null
              ? t("No usage log")
              : t("%input% in · %output% out", { replacements: { input: formatCharacterCount(figures.inputTokens, locale), output: formatCharacterCount(figures.outputTokens, locale) } })
          }
        />
        <MetricTile label={t("Conversations", { context: "agent-statistics" })} value={formatUiNumber(figures.conversationCount)} hint={excludeTestUsers ? t("Without test users") : periodHint} />
        <MetricTile label={t("Active accounts · 7 days")} value={figures.weeklyActiveAccounts === null ? "–" : formatUiNumber(figures.weeklyActiveAccounts)} hint={t("Sent a message, up to the last day")} />
        <MetricTile label={t("Active accounts · 30 days")} value={figures.monthlyActiveAccounts === null ? "–" : formatUiNumber(figures.monthlyActiveAccounts)} hint={t("Sent a message, up to the last day")} />
        <MetricTile label={t("Scheduled runs", { context: "agent-origin" })} value={figures.scheduledRunCount === null ? "–" : formatUiNumber(figures.scheduledRunCount)} hint={periodHint} />
        <MetricTile
          label={t("Error rate")}
          value={formatShare(figures.errorRate, locale)}
          hint={
            figures.errorRate === null
              ? t("No turn events in this period")
              : t("%errored% of %turns% turns ended in an error", { replacements: { errored: formatUiNumber(figures.erroredTurnCount ?? 0), turns: formatUiNumber(figures.turnCount ?? 0) } })
          }
        />
      </MetricGrid>

      <TimeSeriesChartCard
        title={granularity === "WEEK" ? t("Cost per week") : t("Cost per day")}
        description={charts.hasOrigins ? t("By the way a conversation starts.") : undefined}
        chart={charts.cost}
        renderChart={renderTimeSeriesChart}
        isLoading={isLoading}
        emptyText={t("No cost in this period.")}
        footer={
          isFromMessageRows ? (
            <NoteList notes={[{ id: "messageRows", text: t("Sums of the conversations' message rows. Cost booked outside them (the audio of a call, decision calls, summaries) is not included.") }]} />
          ) : undefined
        }
      />

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <TimeSeriesChartCard
          title={t("Tokens", { context: "agent-statistics" })}
          description={t("Sent to the models and written by them.")}
          chart={charts.tokens}
          renderChart={renderTimeSeriesChart}
          isLoading={isLoading}
          emptyText={t("No token usage in this period.")}
          legendPlacement="below"
        />
        <TimeSeriesChartCard
          title={t("Conversations", { context: "agent-statistics" })}
          description={t("Conversations started.")}
          chart={charts.conversations}
          renderChart={renderTimeSeriesChart}
          isLoading={isLoading}
          emptyText={t("No conversation in this period.")}
          legendPlacement="below"
        />
        <TimeSeriesChartCard
          title={t("Active accounts")}
          description={granularity === "WEEK" ? t("Accounts that sent a message in the week.") : t("Accounts that sent a message on the day.")}
          chart={charts.activeAccounts}
          renderChart={renderTimeSeriesChart}
          isLoading={isLoading}
          emptyText={t("No account sent a message in this period.")}
          showTotals={false}
          legendPlacement="below"
        />
      </div>

      {isLoading || statistics === null ? (
        <Skeleton className="h-64 w-full rounded-2xl" />
      ) : (
        <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
          <ToolResponseStatsCard statistics={statistics} selectedToolName={selectedToolName} onSelectTool={onSelectTool} />
          <TopConversationsCard
            statistics={statistics}
            isRefreshing={query.isFetching}
            linkComponent={linkComponent}
            buildConversationHref={buildConversationHref}
            buildAccountHref={buildAccountHref}
            topConversationsOrder={topConversationsOrder}
            onTopConversationsOrderChange={onTopConversationsOrderChange}
          />
        </div>
      )}

      <ToolResponseSamplesDrawer
        api={api}
        toolName={selectedToolName}
        onClose={() => onSelectTool(null)}
        period={period}
        stat={wireElementsOf<AgentToolResponseStat>(statistics?.toolResponseStats).find((stat) => stat.toolName === selectedToolName) ?? null}
        linkComponent={linkComponent}
        buildConversationHref={buildConversationHref}
      />
    </div>
  );
};
