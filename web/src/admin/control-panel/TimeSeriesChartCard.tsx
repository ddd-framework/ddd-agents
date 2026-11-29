import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Card, CardContent, cn, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChartNoAxesColumn } from "lucide-react";
import type { ReactNode } from "react";
import { Disclosure } from "../blocks/Disclosure";
import { seriesFillClassNameOf } from "../blocks/series-fill-classes";
import { type AgentTimeSeriesChartProps, type AgentTimeSeriesChartRenderer, timeSeriesAxisLabelPositions, timeSeriesChartMaximumOf } from "./time-series-chart";

/**
 * The package's own drawing of a time-series chart, without a chart library: one column per bucket, the series of a
 * bucket stacked (`bar`) or side by side (`line`), scaled to the largest value; every column names its values in its
 * hover text. A host passes its chart library through `renderTimeSeriesChart` instead.
 */
export const TimeSeriesFallbackChart = ({ ariaLabel, buckets, series, kind, formatValue, formatBucket, formatBucketTitle, height }: AgentTimeSeriesChartProps) => {
  const maximum = timeSeriesChartMaximumOf(series, buckets.length, kind);
  const labelPositions = new Set(timeSeriesAxisLabelPositions(buckets.length));
  return (
    <div data-slot="time-series-fallback-chart" role="img" aria-label={ariaLabel}>
      <div className="flex items-end gap-1 border-b border-border" style={{ height }}>
        {buckets.map((bucket, bucketIndex) => {
          const title = [formatBucketTitle(bucket), ...series.map((item) => `${item.label}: ${formatValue(item.values[bucketIndex] ?? 0)}`)].join("\n");
          return (
            <div
              key={bucket}
              title={title}
              className={cn("flex h-full min-w-0 flex-1 justify-center", kind === "bar" ? "flex-col-reverse items-center justify-start gap-0.5" : "items-end gap-px")}
            >
              {series.map((item, seriesIndex) => {
                const value = Math.max(0, item.values[bucketIndex] ?? 0);
                if (value <= 0) return null;
                const isTopOfStack = kind === "bar" && series.slice(seriesIndex + 1).every((later) => (later.values[bucketIndex] ?? 0) <= 0);
                return (
                  <span
                    key={item.key}
                    className={cn(
                      "block min-h-px",
                      seriesFillClassNameOf(item.colorSlot),
                      kind === "bar" ? cn("w-full max-w-7", isTopOfStack && "rounded-t-[4px]") : "max-w-3 flex-1 rounded-t-[4px]",
                    )}
                    style={{ height: `${maximum > 0 ? (value / maximum) * 100 : 0}%` }}
                  />
                );
              })}
            </div>
          );
        })}
      </div>
      <div aria-hidden className="mt-1.5 flex gap-1 text-xs text-muted-foreground">
        {buckets.map((bucket, bucketIndex) => (
          <span key={bucket} className="min-w-0 flex-1 overflow-visible text-center whitespace-nowrap">
            {labelPositions.has(bucketIndex) ? formatBucket(bucket) : ""}
          </span>
        ))}
      </div>
    </div>
  );
};

export interface TimeSeriesChartCardProps {
  title: ReactNode;
  /** One muted line under the title (what is counted, where the figures come from). */
  description?: ReactNode;
  chart: AgentTimeSeriesChartProps;
  /** The host's chart implementation; default the package's own bars. */
  renderChart?: AgentTimeSeriesChartRenderer;
  isLoading?: boolean;
  /** The text of the empty state, already translated. */
  emptyText: string;
  /** Under the chart (a footnote on the source of the figures). */
  footer?: ReactNode;
  /**
   * `false`: the legend names no total per series (a sum over the buckets that means nothing, like the accounts active
   * per day). A single series then shows no legend at all: the title names it. Default `true`.
   */
  showTotals?: boolean;
  /**
   * Where the legend stands: `beside` the title (a wide chart), or `below` it on a row of its own that keeps its
   * height when it is empty, so the plots of small charts beside each other start on one line. Default `beside`.
   */
  legendPlacement?: "beside" | "below";
  className?: string;
}

/**
 * One chart of the statistics in a card: the title, the legend with every series' total in the period (so a series is
 * never told by colour alone), the plot, and the same figures as a table that opens below.
 */
export const TimeSeriesChartCard = ({ title, description, chart, renderChart, isLoading = false, emptyText, footer, showTotals = true, legendPlacement = "beside", className }: TimeSeriesChartCardProps) => {
  const { t } = useTranslate();
  const isEmpty = !isLoading && (chart.buckets.length === 0 || chart.series.every((series) => series.total === 0));
  const showsLegend = chart.series.length > 1;
  // one series is named by the title: its entry is the sum alone, under the chart's word for a sum
  const legend =
    !isLoading && chart.series.length > 0 && (showsLegend || showTotals) ? (
      <ul data-slot="time-series-legend" className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
        {chart.series.map((series) => (
          <li key={series.key} className="flex items-center gap-1.5">
            {showsLegend && <span aria-hidden className={cn("size-2.5 shrink-0 rounded-[3px]", seriesFillClassNameOf(series.colorSlot))} />}
            <span className="text-foreground">{showsLegend ? series.label : chart.totalLabel}</span>
            {showTotals && <span className="tabular-nums">{chart.formatValue(series.total)}</span>}
          </li>
        ))}
      </ul>
    ) : null;
  return (
    <Card data-slot="time-series-chart-card" data-chart={chart.chartId} className={cn("gap-0 py-0", className)}>
      <CardContent className="space-y-3 px-5 py-4">
        <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
          <div className="min-w-0">
            <h3 className="text-base font-semibold">{title}</h3>
            {description !== undefined && description !== null && <p className="text-sm text-muted-foreground">{description}</p>}
          </div>
          {legendPlacement === "beside" && legend}
        </div>
        {legendPlacement === "below" && <div className="min-h-4">{legend}</div>}
        <div style={{ minHeight: chart.height }}>
          {isLoading ? (
            <Skeleton className="w-full rounded-xl" style={{ height: chart.height }} />
          ) : isEmpty ? (
            <div className="flex flex-col items-center justify-center gap-2 rounded-xl bg-tint text-center" style={{ height: chart.height }}>
              <ChartNoAxesColumn aria-hidden className="size-5 text-muted-foreground" />
              <p className="text-sm text-muted-foreground">{emptyText}</p>
            </div>
          ) : (
            (renderChart ?? ((props) => <TimeSeriesFallbackChart {...props} />))(chart)
          )}
        </div>
        {footer}
        {!isLoading && !isEmpty && (
          <Disclosure size="sm" title={t("Show as table")}>
            <div className="max-h-72 overflow-auto">
              <Table>
                <TableHeader>
                  <TableRow className="hover:bg-transparent">
                    <TableHead className="text-xs text-muted-foreground">{chart.granularity === "WEEK" ? t("Week from") : t("Day", { context: "admin-period" })}</TableHead>
                    {chart.series.map((series) => (
                      <TableHead key={series.key} className="text-right text-xs text-muted-foreground">
                        {series.label}
                      </TableHead>
                    ))}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {chart.buckets.map((bucket, bucketIndex) => (
                    <TableRow key={bucket} className="hover:bg-transparent">
                      <TableCell className="py-1.5 text-sm">{chart.formatBucketTitle(bucket)}</TableCell>
                      {chart.series.map((series) => (
                        <TableCell key={series.key} className="py-1.5 text-right text-sm tabular-nums">
                          {chart.formatValue(series.values[bucketIndex] ?? 0)}
                        </TableCell>
                      ))}
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          </Disclosure>
        )}
      </CardContent>
    </Card>
  );
};
