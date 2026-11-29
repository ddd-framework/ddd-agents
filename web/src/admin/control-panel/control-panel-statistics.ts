import { adminPeriodBucketKeyOf, adminPeriodBucketKeys, type AdminPeriodGranularity } from "../period/admin-period";
import { wireElementsOf, wireNumberOf } from "../wire/admin-wire";
import type { AgentControlPanelDateValue, AgentControlPanelSequence, AgentControlPanelStatistics, AgentToolResponseStat } from "./agent-control-panel-types";

/** The points of a sequence in either wire form. */
export const controlPanelSequencePointsOf = (sequence: AgentControlPanelSequence | null | undefined): AgentControlPanelDateValue[] =>
  wireElementsOf<AgentControlPanelDateValue>(sequence as Parameters<typeof wireElementsOf<AgentControlPanelDateValue>>[0]);

/** The sum of a sequence's values. */
export const sumControlPanelSequence = (sequence: AgentControlPanelSequence | null | undefined): number =>
  controlPanelSequencePointsOf(sequence).reduce((sum, point) => sum + (wireNumberOf(point.y) ?? 0), 0);

/** Whether a sequence holds a point at all (an application that supplies no usage log sends empty sequences). */
export const hasControlPanelSequencePoints = (sequence: AgentControlPanelSequence | null | undefined): boolean => controlPanelSequencePointsOf(sequence).length > 0;

/**
 * The buckets of a chart: every bucket of the period in order, joined with the buckets the sequences name outside it
 * (a week's Monday before the first day).
 */
export const controlPanelBucketsOf = (from: string, to: string, granularity: AdminPeriodGranularity, sequences: readonly (AgentControlPanelSequence | null | undefined)[]): string[] => {
  const keys = new Set(adminPeriodBucketKeys(from, to, granularity));
  for (const sequence of sequences) {
    for (const point of controlPanelSequencePointsOf(sequence)) {
      const key = adminPeriodBucketKeyOf(String(point.x ?? ""), granularity);
      if (key !== "") keys.add(key);
    }
  }
  return [...keys].sort();
};

/** The values of a sequence along `buckets`: a bucket without a point is 0; points of one bucket add up. */
export const controlPanelSeriesValuesOf = (sequence: AgentControlPanelSequence | null | undefined, buckets: readonly string[], granularity: AdminPeriodGranularity): number[] => {
  const valueByBucket = new Map<string, number>();
  for (const point of controlPanelSequencePointsOf(sequence)) {
    const key = adminPeriodBucketKeyOf(String(point.x ?? ""), granularity);
    valueByBucket.set(key, (valueByBucket.get(key) ?? 0) + (wireNumberOf(point.y) ?? 0));
  }
  return buckets.map((bucket) => valueByBucket.get(bucket) ?? 0);
};

/** The key figures of a range, each null when the statistics do not carry it. */
export interface ControlPanelKeyFigures {
  conversationCount: number;
  weeklyActiveAccounts: number | null;
  monthlyActiveAccounts: number | null;
  /** The cost of the usage log; without one, the summed cost by origin; null without both. */
  costInUSD: number | null;
  costPerConversationInUSD: number | null;
  inputTokens: number | null;
  outputTokens: number | null;
  totalTokens: number | null;
  scheduledRunCount: number | null;
  errorRate: number | null;
  failedMessageCount: number | null;
  /** The turns that ended in an error: what `errorRate` counts. */
  erroredTurnCount: number | null;
  turnCount: number | null;
}

/** The key figures the tiles show, summed from the statistics of one range. */
export const buildControlPanelKeyFigures = (statistics: AgentControlPanelStatistics | null | undefined): ControlPanelKeyFigures => {
  const usage = statistics?.aiUsagePerBucket;
  const byOrigin = statistics?.costInUSDPerBucketByOrigin;
  const conversationCount = sumControlPanelSequence(statistics?.conversationsPerBucket);
  const hasUsageCost = hasControlPanelSequencePoints(usage?.costInUSDPerBucket);
  const originSequences = [byOrigin?.chatCostInUSDPerBucket, byOrigin?.scheduledRunCostInUSDPerBucket, byOrigin?.voiceCostInUSDPerBucket];
  const hasOriginCost = originSequences.some(hasControlPanelSequencePoints);
  const costInUSD = hasUsageCost ? sumControlPanelSequence(usage?.costInUSDPerBucket) : hasOriginCost ? originSequences.reduce((sum, sequence) => sum + sumControlPanelSequence(sequence), 0) : null;
  const hasTokens = hasControlPanelSequencePoints(usage?.inputTokensPerBucket) || hasControlPanelSequencePoints(usage?.outputTokensPerBucket);
  const inputTokens = hasTokens ? sumControlPanelSequence(usage?.inputTokensPerBucket) : null;
  const outputTokens = hasTokens ? sumControlPanelSequence(usage?.outputTokensPerBucket) : null;
  return {
    conversationCount,
    weeklyActiveAccounts: wireNumberOf(statistics?.weeklyActiveAccounts),
    monthlyActiveAccounts: wireNumberOf(statistics?.monthlyActiveAccounts),
    costInUSD,
    costPerConversationInUSD: costInUSD !== null && conversationCount > 0 ? costInUSD / conversationCount : null,
    inputTokens,
    outputTokens,
    totalTokens: inputTokens !== null && outputTokens !== null ? inputTokens + outputTokens : null,
    scheduledRunCount: wireNumberOf(statistics?.scheduledRunCount),
    errorRate: wireNumberOf(statistics?.errorRate),
    failedMessageCount: wireNumberOf(statistics?.failedMessageCount),
    erroredTurnCount: wireNumberOf(statistics?.erroredTurnCount),
    turnCount: wireNumberOf(statistics?.turnCount),
  };
};

/** What the tool table is sorted by. */
export type ToolResponseStatSort = "sum" | "calls" | "avg" | "max" | "failed";

const TOOL_SORT_VALUE: Readonly<Record<ToolResponseStatSort, (stat: AgentToolResponseStat) => number>> = {
  sum: (stat) => stat.sumResultChars ?? 0,
  calls: (stat) => stat.callCount ?? 0,
  avg: (stat) => stat.avgResultChars ?? 0,
  max: (stat) => stat.maxResultChars ?? 0,
  failed: (stat) => stat.failedCallCount ?? 0,
};

/** The tools ordered by a measure, largest first; equal values by name. */
export const sortToolResponseStats = (stats: readonly AgentToolResponseStat[], sort: ToolResponseStatSort): AgentToolResponseStat[] =>
  [...stats].sort((first, second) => TOOL_SORT_VALUE[sort](second) - TOOL_SORT_VALUE[sort](first) || first.toolName.localeCompare(second.toolName));

/** A character count in a short form (`940`, `2.1k`, `1.4M`), in `locale`. */
export const formatCharacterCount = (value: number | null | undefined, locale?: string): string => {
  if (value === null || value === undefined || !Number.isFinite(value)) return "–";
  return new Intl.NumberFormat(locale, { notation: "compact", maximumFractionDigits: value >= 1000 ? 1 : 0 }).format(value);
};

/** An amount in USD (`$1.92`); below one cent with four decimals (`$0.0042`), zero as `$0.00`. */
export const formatUsdAmount = (value: number | null | undefined, locale?: string): string => {
  if (value === null || value === undefined || !Number.isFinite(value)) return "–";
  const digits = value !== 0 && Math.abs(value) < 0.01 ? 4 : 2;
  return new Intl.NumberFormat(locale, { style: "currency", currency: "USD", minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value);
};

/** A share of 0 to 1 as a percentage with one decimal below 10 % (`1.4 %`, `91 %`). */
export const formatShare = (value: number | null | undefined, locale?: string): string => {
  if (value === null || value === undefined || !Number.isFinite(value)) return "–";
  return new Intl.NumberFormat(locale, { style: "percent", maximumFractionDigits: Math.abs(value) < 0.1 && value !== 0 ? 1 : 0 }).format(value);
};

/** A bucket key as an axis label: day and month (`15 Nov`). */
export const formatBucketTick = (bucket: string, locale?: string): string => {
  const [year, month, day] = bucket.split("-").map(Number);
  if (year === undefined || month === undefined || day === undefined || Number.isNaN(year + month + day)) return bucket;
  return new Intl.DateTimeFormat(locale, { day: "numeric", month: "short", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, day)));
};

/** A bucket key in full (`Sat, 28 Nov 2026`). */
export const formatBucketTitle = (bucket: string, locale?: string): string => {
  const [year, month, day] = bucket.split("-").map(Number);
  if (year === undefined || month === undefined || day === undefined || Number.isNaN(year + month + day)) return bucket;
  return new Intl.DateTimeFormat(locale, { weekday: "short", day: "numeric", month: "short", year: "numeric", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, day)));
};
