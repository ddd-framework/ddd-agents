import { readTraceMoment } from "../../chat/trace/trace-format";
import type { AgentInspectSubAgent, AgentInspectWaitingWindow } from "./agent-inspect-types";

// The geometry of the delegation timeline: one lane per sub-agent with its runs as bars on a shared time axis, and
// the windows in which the parent waited. Positions are shares of the axis (0–100). Pure, so it is covered by tests.

/** The source of a waiting window that no delegation batch recorded: it is derived from the times of the sub-agents' runs. */
export const SWIMLANE_WINDOW_SOURCE_SUB_AGENT_RUNS = "SUB_AGENT_RUNS";

/** The smallest width of a bar, so a run of a few milliseconds stays visible and clickable. */
export const SWIMLANE_MINIMUM_BAR_PERCENT = 0.8;

export interface DelegationSwimlaneBar {
  key: string;
  runNumber: number | null;
  /** The stored status of the run (`QUEUED`, `RUNNING`, `COMPLETED`, `FAILED`, `CANCELLED`, …). */
  status: string | null;
  /** Epoch milliseconds. */
  startedAt: number;
  /** Null while the run lasts (the bar then ends at `now`). */
  endedAt: number | null;
  durationMs: number;
  leftPercent: number;
  widthPercent: number;
}

export interface DelegationSwimlane {
  key: string;
  subAgent: AgentInspectSubAgent;
  bars: DelegationSwimlaneBar[];
}

export interface DelegationSwimlaneWindow {
  key: string;
  startedAt: number;
  /** Null while the parent still waits. */
  endedAt: number | null;
  durationMs: number;
  leftPercent: number;
  widthPercent: number;
  /** What the window was derived from, as the server names it (`DELEGATION_BATCHES`, `SUB_AGENT_RUNS`, `BOTH`). */
  source: string | null;
  /** No delegation batch recorded the wait: the window comes from the times of the sub-agents' runs alone. */
  isDerivedFromRuns: boolean;
}

export interface DelegationSwimlaneTick {
  /** Milliseconds from the start of the axis. */
  offsetMs: number;
  leftPercent: number;
}

export interface DelegationSwimlanes {
  /** The start of the axis (epoch milliseconds): the earliest run or waiting window. */
  startedAt: number;
  endedAt: number;
  durationMs: number;
  ticks: DelegationSwimlaneTick[];
  waitingWindows: DelegationSwimlaneWindow[];
  lanes: DelegationSwimlane[];
}

const TICK_STEPS_MS = [
  100, 250, 500, 1000, 2000, 5000, 10_000, 15_000, 30_000, 60_000, 120_000, 300_000, 600_000, 900_000, 1_800_000, 3_600_000, 7_200_000, 21_600_000,
  43_200_000, 86_400_000,
];

/** The marks of an axis of `durationMs`: at round distances, at most `maximumTicks` of them, the start included. */
export const buildSwimlaneTicks = (durationMs: number, maximumTicks = 6): DelegationSwimlaneTick[] => {
  if (!(durationMs > 0)) return [{ offsetMs: 0, leftPercent: 0 }];
  const stepMs = TICK_STEPS_MS.find((step) => durationMs / step <= maximumTicks - 1) ?? Math.ceil(durationMs / (maximumTicks - 1));
  const ticks: DelegationSwimlaneTick[] = [];
  for (let offsetMs = 0; offsetMs <= durationMs; offsetMs += stepMs) {
    ticks.push({ offsetMs, leftPercent: (offsetMs / durationMs) * 100 });
  }
  return ticks;
};

interface Span {
  startedAt: number;
  endedAt: number | null;
}

const placeSpan = (span: Span, axisStartedAt: number, axisDurationMs: number, now: number): { leftPercent: number; widthPercent: number; durationMs: number } => {
  const endedAt = span.endedAt ?? Math.max(now, span.startedAt);
  const durationMs = Math.max(0, endedAt - span.startedAt);
  if (!(axisDurationMs > 0)) return { leftPercent: 0, widthPercent: 100, durationMs };
  const widthPercent = Math.max(SWIMLANE_MINIMUM_BAR_PERCENT, (durationMs / axisDurationMs) * 100);
  // A bar widened to the minimum stays inside the axis.
  const leftPercent = Math.min(((span.startedAt - axisStartedAt) / axisDurationMs) * 100, 100 - widthPercent);
  return { leftPercent: Math.max(0, leftPercent), widthPercent, durationMs };
};

export interface BuildDelegationSwimlanesInput {
  subAgents: readonly AgentInspectSubAgent[];
  waitingWindows?: readonly AgentInspectWaitingWindow[];
  /** The moment a running run or an open window ends at (epoch milliseconds). */
  now: number;
}

/**
 * The swimlanes of a conversation's sub-agents; null when no run and no window has a readable start. A run without a
 * start (still queued) starts where it was queued; a run without an end lasts until `now`.
 */
export const buildDelegationSwimlanes = ({ subAgents, waitingWindows = [], now }: BuildDelegationSwimlanesInput): DelegationSwimlanes | null => {
  const laneSpans = subAgents.map((subAgent, position) => ({
    key: `${subAgent.childConversationId ?? "none"}:${subAgent.number ?? position}`,
    subAgent,
    spans: subAgent.runs.flatMap((run, runPosition) => {
      const queuedAt = run.runNumber !== null ? readTraceMoment(subAgent.queuedAtByRunNumber[run.runNumber]) : null;
      const startedAt = readTraceMoment(run.startedAt) ?? queuedAt;
      if (startedAt === null) return [];
      return [{ key: `run-${run.runNumber ?? runPosition}`, runNumber: run.runNumber, status: run.status, startedAt, endedAt: readTraceMoment(run.finishedAt) }];
    }),
  }));
  const windowSpans = waitingWindows.flatMap((window, position) => {
    const startedAt = readTraceMoment(window.startedAt);
    const source = window.source ?? null;
    return startedAt === null
      ? []
      : [{ key: `window-${position}`, startedAt, endedAt: readTraceMoment(window.endedAt), source, isDerivedFromRuns: source === SWIMLANE_WINDOW_SOURCE_SUB_AGENT_RUNS }];
  });
  const allSpans: Span[] = [...laneSpans.flatMap((lane) => lane.spans), ...windowSpans];
  if (allSpans.length === 0) return null;

  const axisStartedAt = Math.min(...allSpans.map((span) => span.startedAt));
  const axisEndedAt = Math.max(...allSpans.map((span) => span.endedAt ?? Math.max(now, span.startedAt)));
  const axisDurationMs = Math.max(0, axisEndedAt - axisStartedAt);
  return {
    startedAt: axisStartedAt,
    endedAt: axisEndedAt,
    durationMs: axisDurationMs,
    ticks: buildSwimlaneTicks(axisDurationMs),
    waitingWindows: windowSpans.map((span) => ({ ...span, ...placeSpan(span, axisStartedAt, axisDurationMs, now) })),
    lanes: laneSpans.map((lane) => ({
      key: lane.key,
      subAgent: lane.subAgent,
      bars: lane.spans.map((span) => ({ ...span, ...placeSpan(span, axisStartedAt, axisDurationMs, now) })),
    })),
  };
};

/** The totals of a conversation's sub-agents. */
export interface DelegationTotals {
  subAgentCount: number;
  runCount: number;
  runningCount: number;
  failedCount: number;
  costInUsd: number | null;
  inputTokens: number | null;
  outputTokens: number | null;
}

const RUNNING_STATUSES: readonly string[] = ["QUEUED", "RUNNING", "PENDING"];
const FAILED_STATUSES: readonly string[] = ["FAILED", "ERROR", "TIMED_OUT"];

const sumOrNull = (values: readonly (number | null)[]): number | null => {
  const numbers = values.filter((value): value is number => value !== null);
  return numbers.length === 0 ? null : numbers.reduce((sum, value) => sum + value, 0);
};

/**
 * What the sub-agents cost together. A sub-agent counts with the total of its conversation where the server sends it
 * (debug level), else with the sum of what its runs carry.
 */
export const summarizeDelegation = (subAgents: readonly AgentInspectSubAgent[]): DelegationTotals => ({
  subAgentCount: subAgents.length,
  runCount: subAgents.reduce((sum, subAgent) => sum + subAgent.runs.length, 0),
  runningCount: subAgents.filter((subAgent) => RUNNING_STATUSES.includes(subAgent.status ?? "")).length,
  failedCount: subAgents.filter((subAgent) => FAILED_STATUSES.includes(subAgent.status ?? "")).length,
  costInUsd: sumOrNull(subAgents.map((subAgent) => subAgent.costInUsd ?? sumOrNull(subAgent.runs.map((run) => run.costInUsd)))),
  inputTokens: sumOrNull(subAgents.map((subAgent) => subAgent.inputTokens ?? sumOrNull(subAgent.runs.map((run) => run.inputTokens)))),
  outputTokens: sumOrNull(subAgents.map((subAgent) => subAgent.outputTokens ?? sumOrNull(subAgent.runs.map((run) => run.outputTokens)))),
});
