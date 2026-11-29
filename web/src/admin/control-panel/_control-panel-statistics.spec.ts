import { describe, expect, it } from "vitest";
import { buildControlPanelKeyFigures, controlPanelBucketsOf, controlPanelSeriesValuesOf, sortToolResponseStats, sumControlPanelSequence } from "./control-panel-statistics";
import { timeSeriesAxisLabelPositions, timeSeriesChartMaximumOf } from "./time-series-chart";

const sequence = (points: [string, number][]) => ({ name: "S", elements: points.map(([x, y]) => ({ x, y })) });

describe("control panel statistics", () => {
  it("fills the days without a point with 0, so a quiet day shows as a gap and not as a missing bar", () => {
    const cost = sequence([["2026-11-26", 3.96], ["2026-11-28", 0.005]]);
    const buckets = controlPanelBucketsOf("2026-11-25", "2026-11-28", "DAY", [cost]);
    expect(buckets).toEqual(["2026-11-25", "2026-11-26", "2026-11-27", "2026-11-28"]);
    expect(controlPanelSeriesValuesOf(cost, buckets, "DAY")).toEqual([0, 3.96, 0, 0.005]);
  });

  it("adds the points of a week into the bucket of its Monday", () => {
    const conversations = sequence([["2026-11-16", 2], ["2026-11-19", 3], ["2026-11-23", 5]]);
    const buckets = controlPanelBucketsOf("2026-11-16", "2026-11-28", "WEEK", [conversations]);
    expect(buckets).toEqual(["2026-11-16", "2026-11-23"]);
    expect(controlPanelSeriesValuesOf(conversations, buckets, "WEEK")).toEqual([5, 5]);
  });

  it("sums a sequence and reads an absent one as 0", () => {
    expect(sumControlPanelSequence(sequence([["2026-11-26", 1.5], ["2026-11-27", 2.25]]))).toBe(3.75);
    expect(sumControlPanelSequence(null)).toBe(0);
    expect(sumControlPanelSequence({ name: "S" })).toBe(0);
  });

  it("builds the key figures from the sequences and counters", () => {
    const figures = buildControlPanelKeyFigures({
      aiUsagePerBucket: { inputTokensPerBucket: sequence([["2026-11-26", 1_000]]), outputTokensPerBucket: sequence([["2026-11-26", 250]]), costInUSDPerBucket: sequence([["2026-11-26", 4], ["2026-11-27", 2]]) },
      conversationsPerBucket: sequence([["2026-11-26", 3], ["2026-11-27", 1]]),
      weeklyActiveAccounts: 7,
      monthlyActiveAccounts: 8,
      scheduledRunCount: 36,
      turnCount: 393,
      failedMessageCount: 200,
      erroredTurnCount: 12,
      errorRate: 0.0305,
    });
    expect(figures.costInUSD).toBe(6);
    expect(figures.conversationCount).toBe(4);
    expect(figures.costPerConversationInUSD).toBe(1.5);
    expect(figures.weeklyActiveAccounts).toBe(7);
    expect(figures.errorRate).toBe(0.0305);
    expect(figures.erroredTurnCount).toBe(12);
    expect(figures.failedMessageCount).toBe(200);
  });

  it("sorts the tool lines by the chosen figure, the largest first, without touching the list it got", () => {
    const stats = [
      { toolName: "a", callCount: 10, sumResultChars: 100, avgResultChars: 10, maxResultChars: 50, failedCallCount: 0 },
      { toolName: "b", callCount: 2, sumResultChars: 900, avgResultChars: 450, maxResultChars: 800, failedCallCount: 1 },
    ];
    expect(sortToolResponseStats(stats, "sum").map((stat) => stat.toolName)).toEqual(["b", "a"]);
    expect(sortToolResponseStats(stats, "calls").map((stat) => stat.toolName)).toEqual(["a", "b"]);
    expect(sortToolResponseStats(stats, "failed").map((stat) => stat.toolName)).toEqual(["b", "a"]);
    expect(stats.map((stat) => stat.toolName)).toEqual(["a", "b"]);
  });

  it("scales a stacked chart to the highest column and a line chart to the highest point", () => {
    const series = [
      { key: "chat", label: "Chat", colorSlot: "series1" as const, color: "", values: [1, 4], total: 5 },
      { key: "runs", label: "Runs", colorSlot: "series3" as const, color: "", values: [2, 3], total: 5 },
    ];
    expect(timeSeriesChartMaximumOf(series, 2, "bar")).toBe(7);
    expect(timeSeriesChartMaximumOf(series, 2, "line")).toBe(4);
    expect(timeSeriesChartMaximumOf([], 0, "bar")).toBe(0);
  });

  it("labels the first and the last bucket and a few between them", () => {
    const positions = timeSeriesAxisLabelPositions(30, 6);
    expect(positions[0]).toBe(0);
    expect(positions[positions.length - 1]).toBe(29);
    expect(positions.length).toBeLessThanOrEqual(6);
    expect(timeSeriesAxisLabelPositions(3, 6)).toEqual([0, 1, 2]);
    expect(timeSeriesAxisLabelPositions(0, 6)).toEqual([]);
  });
});
