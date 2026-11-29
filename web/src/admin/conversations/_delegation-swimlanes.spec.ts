import type { AgentInspectSubAgent } from "./agent-inspect-types";
import { buildDelegationSwimlanes, buildSwimlaneTicks, SWIMLANE_MINIMUM_BAR_PERCENT, summarizeDelegation } from "./delegation-swimlanes";

interface RunFixture {
  runNumber?: number | null;
  status?: string | null;
  startedAt?: string | null;
  finishedAt?: string | null;
  costInUsd?: number | null;
  inputTokens?: number | null;
  outputTokens?: number | null;
}

const subAgentOf = (number: number, runs: RunFixture[], facts: Partial<AgentInspectSubAgent> = {}): AgentInspectSubAgent =>
  ({
    number,
    label: `worker ${number}`,
    childConversationId: 100 + number,
    status: runs[runs.length - 1]?.status ?? null,
    costInUsd: null,
    inputTokens: null,
    outputTokens: null,
    queuedAtByRunNumber: {},
    runs: runs.map((run, position) => ({
      runNumber: position + 1,
      status: "COMPLETED",
      startedAt: null,
      finishedAt: null,
      costInUsd: null,
      inputTokens: null,
      outputTokens: null,
      ...run,
    })),
    ...facts,
  }) as unknown as AgentInspectSubAgent;

const at = (clock: string): number => Date.parse(`2026-03-02T${clock}Z`);

describe("the ticks of the swimlane axis", () => {
  it("stand at round distances and never exceed the maximum", () => {
    expect(buildSwimlaneTicks(100_000).map((tick) => tick.offsetMs)).toEqual([0, 30_000, 60_000, 90_000]);
    expect(buildSwimlaneTicks(100_000)[1].leftPercent).toBe(30);
    for (const durationMs of [1, 99, 640, 7_300, 59_999, 3_599_000, 86_400_000, 400_000_000]) {
      expect(buildSwimlaneTicks(durationMs).length).toBeLessThanOrEqual(6);
    }
  });

  it("is the start alone for an axis without a length", () => {
    expect(buildSwimlaneTicks(0)).toEqual([{ offsetMs: 0, leftPercent: 0 }]);
  });
});

describe("the swimlanes of a delegation", () => {
  it("is none when no run and no window has a start", () => {
    expect(buildDelegationSwimlanes({ subAgents: [subAgentOf(1, [{ status: "QUEUED" }])], now: at("10:00:00") })).toBeNull();
    expect(buildDelegationSwimlanes({ subAgents: [], now: at("10:00:00") })).toBeNull();
  });

  it("places the runs of parallel sub-agents on one axis", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [
        subAgentOf(1, [{ startedAt: "2026-03-02 10:00:00", finishedAt: "2026-03-02 10:00:50" }]),
        subAgentOf(2, [{ startedAt: "2026-03-02 10:00:20", finishedAt: "2026-03-02 10:01:40", status: "FAILED" }]),
      ],
      now: at("10:05:00"),
    });
    expect(swimlanes).not.toBeNull();
    expect(swimlanes?.startedAt).toBe(at("10:00:00"));
    expect(swimlanes?.durationMs).toBe(100_000);
    expect(swimlanes?.lanes.map((lane) => lane.key)).toEqual(["101:1", "102:2"]);
    expect(swimlanes?.lanes[0].bars[0]).toMatchObject({ leftPercent: 0, widthPercent: 50, durationMs: 50_000, status: "COMPLETED" });
    expect(swimlanes?.lanes[1].bars[0]).toMatchObject({ leftPercent: 20, widthPercent: 80, durationMs: 80_000, status: "FAILED" });
  });

  it("lets a running run and an open waiting window end now", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [subAgentOf(1, [{ startedAt: "2026-03-02 10:00:10", status: "RUNNING" }])],
      waitingWindows: [{ startedAt: "2026-03-02 10:00:00", endedAt: null }],
      now: at("10:00:40"),
    });
    expect(swimlanes?.durationMs).toBe(40_000);
    expect(swimlanes?.lanes[0].bars[0]).toMatchObject({ endedAt: null, durationMs: 30_000, leftPercent: 25, widthPercent: 75 });
    expect(swimlanes?.waitingWindows[0]).toMatchObject({ endedAt: null, durationMs: 40_000, leftPercent: 0, widthPercent: 100 });
    // A window of a server that names no source reads as recorded by a batch.
    expect(swimlanes?.waitingWindows[0]).toMatchObject({ source: null, isDerivedFromRuns: false });
  });

  it("starts a queued run where it was queued and gives a continued sub-agent a bar per run", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [
        subAgentOf(
          1,
          [
            { startedAt: "2026-03-02 10:00:00", finishedAt: "2026-03-02 10:00:10" },
            { status: "QUEUED" },
          ],
          { queuedAtByRunNumber: { 2: "2026-03-02 10:00:30" } },
        ),
      ],
      now: at("10:00:40"),
    });
    const bars = swimlanes?.lanes[0].bars ?? [];
    expect(bars.map((bar) => bar.key)).toEqual(["run-1", "run-2"]);
    expect(bars[1]).toMatchObject({ status: "QUEUED", startedAt: at("10:00:30"), leftPercent: 75, widthPercent: 25 });
  });

  it("keeps a very short run visible and inside the axis", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [
        subAgentOf(1, [{ startedAt: "2026-03-02 10:00:00", finishedAt: "2026-03-02 11:00:00" }]),
        subAgentOf(2, [{ startedAt: "2026-03-02 10:59:59", finishedAt: "2026-03-02 11:00:00" }]),
      ],
      now: at("12:00:00"),
    });
    const shortBar = swimlanes?.lanes[1].bars[0];
    expect(shortBar?.widthPercent).toBe(SWIMLANE_MINIMUM_BAR_PERCENT);
    expect((shortBar?.leftPercent ?? 0) + (shortBar?.widthPercent ?? 0)).toBeLessThanOrEqual(100);
  });

  it("fills the lane when the axis has no length", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [subAgentOf(1, [{ startedAt: "2026-03-02 10:00:00", finishedAt: "2026-03-02 10:00:00" }])],
      now: at("10:00:00"),
    });
    expect(swimlanes?.lanes[0].bars[0]).toMatchObject({ leftPercent: 0, widthPercent: 100, durationMs: 0 });
  });

  it("keeps a lane for a sub-agent without a readable run", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [subAgentOf(1, [{ startedAt: "2026-03-02 10:00:00", finishedAt: "2026-03-02 10:00:10" }]), subAgentOf(2, [{ status: "QUEUED" }])],
      now: at("10:00:20"),
    });
    expect(swimlanes?.lanes).toHaveLength(2);
    expect(swimlanes?.lanes[1].bars).toEqual([]);
  });
});

describe("the source of a waiting window", () => {
  it("marks a window derived from the run times of sub-agents without a batch row, and only that", () => {
    const swimlanes = buildDelegationSwimlanes({
      subAgents: [],
      waitingWindows: [
        { startedAt: "2026-03-02 10:00:00", endedAt: "2026-03-02 10:00:08", source: "SUB_AGENT_RUNS", delegateCallMessageIds: [96973] },
        { startedAt: "2026-03-02 10:00:10", endedAt: "2026-03-02 10:00:20", source: "DELEGATION_BATCHES", delegationBatchIds: [4] },
        { startedAt: "2026-03-02 10:00:30", endedAt: "2026-03-02 10:00:40", source: "BOTH" },
      ],
      now: Date.parse("2026-03-02T10:01:00Z"),
    });
    expect(swimlanes?.waitingWindows.map((window) => [window.source, window.isDerivedFromRuns])).toEqual([
      ["SUB_AGENT_RUNS", true],
      ["DELEGATION_BATCHES", false],
      ["BOTH", false],
    ]);
    // Four windows of a parent without a single sub-agent lane still span the axis.
    expect(swimlanes?.waitingWindows[0].leftPercent).toBe(0);
    expect(swimlanes?.durationMs).toBe(40_000);
  });
});

describe("the totals of a delegation", () => {
  it("counts sub-agents, runs and states", () => {
    const totals = summarizeDelegation([
      subAgentOf(1, [{ status: "COMPLETED" }, { status: "RUNNING" }]),
      subAgentOf(2, [{ status: "FAILED" }]),
      subAgentOf(3, [{ status: "COMPLETED" }]),
    ]);
    expect(totals).toMatchObject({ subAgentCount: 3, runCount: 4, runningCount: 1, failedCount: 1 });
  });

  it("takes the total of a sub-agent's conversation where it is sent, else the sum of its runs", () => {
    const totals = summarizeDelegation([
      subAgentOf(1, [{ costInUsd: 0.1, inputTokens: 100, outputTokens: 10 }], { costInUsd: 0.5, inputTokens: 900, outputTokens: 90 }),
      subAgentOf(2, [
        { costInUsd: 0.2, inputTokens: 200, outputTokens: 20 },
        { costInUsd: 0.3, inputTokens: 300, outputTokens: 30 },
      ]),
    ]);
    expect(totals.costInUsd).toBeCloseTo(1.0);
    expect(totals.inputTokens).toBe(1400);
    expect(totals.outputTokens).toBe(140);
  });

  it("answers no figure when nothing carries one", () => {
    expect(summarizeDelegation([subAgentOf(1, [{}])])).toMatchObject({ costInUsd: null, inputTokens: null, outputTokens: null });
  });
});
