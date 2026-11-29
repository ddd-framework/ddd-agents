import type { ReactNode } from "react";
import type { SeriesFillSlot } from "../blocks/series-fill-classes";
import type { AdminPeriodGranularity } from "../period/admin-period";

/**
 * The colour of a series slot as a CSS value, for a chart library that takes colours as values: the host's categorical
 * series property, with the colour role the fill classes fall back to.
 */
export const AGENT_SERIES_COLOR_VALUES: Readonly<Record<SeriesFillSlot, string>> = {
  series1: "var(--series-1, var(--brand))",
  series2: "var(--series-2, var(--warning))",
  series3: "var(--series-3, var(--primary))",
  series4: "var(--series-4, var(--warning))",
  series5: "var(--series-5, var(--destructive))",
  series6: "var(--series-6, var(--success))",
  series7: "var(--series-7, var(--info))",
  series8: "var(--series-8, var(--destructive))",
  neutral: "var(--muted-foreground)",
  ink: "var(--foreground)",
};

/** One series of a time-series chart: its values along the chart's buckets. */
export interface AgentTimeSeriesChartSeries {
  key: string;
  /** Already translated. */
  label: string;
  /** The slot of the categorical palette the series keeps on every chart. */
  colorSlot: SeriesFillSlot;
  /** The slot's colour as a CSS value (`AGENT_SERIES_COLOR_VALUES`). */
  color: string;
  /** One value per bucket, in the order of `buckets`. */
  values: readonly number[];
  total: number;
}

/** What a chart implementation of the host gets (`renderTimeSeriesChart`). */
export interface AgentTimeSeriesChartProps {
  /** Which chart of the screen this is: `cost`, `tokens`, `conversations` or `activeAccounts`. */
  chartId: string;
  /** Accessible name of the chart, already translated. */
  ariaLabel: string;
  /** The bucket keys in order (`YYYY-MM-DD`; with weekly buckets each week's Monday). */
  buckets: readonly string[];
  granularity: AdminPeriodGranularity;
  series: readonly AgentTimeSeriesChartSeries[];
  /** `bar`: the series of a bucket stacked into one bar (parts of a sum). `line`: one line per series on one axis. */
  kind: "bar" | "line";
  /** A value in full, for a tooltip (`$1.92`, `12,400`). */
  formatValue: (value: number) => string;
  /** A value on the axis, short (`$2`, `12k`). */
  formatAxisValue: (value: number) => string;
  /** A bucket on the axis (`15 Nov`). */
  formatBucket: (bucket: string) => string;
  /** A bucket in a tooltip (`Sat, 15 Nov 2026`, or the week it starts). */
  formatBucketTitle: (bucket: string) => string;
  /** The label of the sum of a stacked bucket, already translated. */
  totalLabel: string;
  /** The height of the plot in px. */
  height: number;
  /** True: the values are counts, so an axis shows no fractions. */
  isWholeNumbers?: boolean;
}

/** Draws a time-series chart with the host's chart library; the package's own bars are the fallback. */
export type AgentTimeSeriesChartRenderer = (props: AgentTimeSeriesChartProps) => ReactNode;

/** The largest stacked sum (bars) or single value (lines) of a chart; 0 for an empty chart. */
export const timeSeriesChartMaximumOf = (series: readonly Pick<AgentTimeSeriesChartSeries, "values">[], bucketCount: number, kind: "bar" | "line"): number => {
  let maximum = 0;
  for (let index = 0; index < bucketCount; index += 1) {
    const values = series.map((item) => Math.max(0, item.values[index] ?? 0));
    const value = kind === "bar" ? values.reduce((sum, item) => sum + item, 0) : Math.max(0, ...values);
    if (value > maximum) maximum = value;
  }
  return maximum;
};

/** The positions of the buckets an axis labels when there is room for about `maximumLabels`: the first, the last, and even steps between. */
export const timeSeriesAxisLabelPositions = (bucketCount: number, maximumLabels = 7): number[] => {
  if (bucketCount <= 0) return [];
  if (bucketCount <= maximumLabels) return Array.from({ length: bucketCount }, (_, index) => index);
  const step = (bucketCount - 1) / (maximumLabels - 1);
  return [...new Set(Array.from({ length: maximumLabels }, (_, index) => Math.round(index * step)))];
};
