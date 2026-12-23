import { afterEach, describe, expect, it } from "vitest";
import { buildAgentEvalsRequests } from "./agent-evals-api";
import {
  agentEvalFollowUpUrlValuesOf,
  agentEvalRunStartRefusalOf,
  buildAgentEvalRunSelection,
  EMPTY_EVAL_RUN_SELECTION_DRAFT,
  EVAL_RUN_POLLING_INTERVAL_MS,
  evalCostLinesOfEstimate,
  evalCostLinesOfRunCosts,
  evalEstimateUnitCountsOf,
  evalFlavorsOfSuites,
  evalRunElapsedSecondsOf,
  evalRunKindLabelOf,
  evalRunOutcomeOf,
  evalRunPollingIntervalOf,
  evalRunProgressFiguresOf,
  evalRunRemainingSecondsOf,
  evalRunSelectionDraftOf,
  evalSelectionSuiteCountsOf,
  hasAgentEvalRunSelectionContent,
  parseAgentEvalFollowUpReference,
  wireMomentOf,
} from "./agent-evals-format";
import type { AgentEvalSuiteCatalogEntry } from "./agent-evals-types";

const catalog: AgentEvalSuiteCatalogEntry[] = [
  { suiteName: "alpha", flavors: ["call"], caseCount: 2, cases: { elements: [{ caseId: "alpha.one", skillName: "Skill.A" }, { caseId: "alpha.two", skillName: "Skill.B", writes: true }] } },
  { suiteName: "beta", flavors: ["call", "judge"], caseCount: 1, cases: { elements: [{ caseId: "beta.one", skillName: "Skill.A" }] } },
];

describe("eval run states", () => {
  it("polls while a run is active and stops at every end state", () => {
    expect(evalRunPollingIntervalOf({ status: "PREPARING" })).toBe(EVAL_RUN_POLLING_INTERVAL_MS);
    expect(evalRunPollingIntervalOf({ status: "RUNNING" })).toBe(EVAL_RUN_POLLING_INTERVAL_MS);
    expect(evalRunPollingIntervalOf({ status: "STOPPING" })).toBe(EVAL_RUN_POLLING_INTERVAL_MS);
    for (const status of ["STOPPED", "ABORTED", "FINISHED", null]) expect(evalRunPollingIntervalOf({ status })).toBe(0);
    expect(evalRunPollingIntervalOf(null)).toBe(0);
    expect(EVAL_RUN_POLLING_INTERVAL_MS).toBeGreaterThanOrEqual(3000);
    expect(EVAL_RUN_POLLING_INTERVAL_MS).toBeLessThanOrEqual(5000);
  });

  it("names an ended run by why it ended, else green or not green", () => {
    expect(evalRunOutcomeOf({ status: "RUNNING" })).toBe("RUNNING");
    expect(evalRunOutcomeOf({ status: "FINISHED", endReason: "CAP_REACHED" })).toBe("CAP_REACHED");
    expect(evalRunOutcomeOf({ status: "STOPPED", endReason: "STOPPED_BY_USER" })).toBe("STOPPED");
    expect(evalRunOutcomeOf({ status: "ABORTED", endReason: "PROCESS_LOST" })).toBe("ABORTED");
    expect(evalRunOutcomeOf({ status: "ABORTED", endReason: "START_FAILED" })).toBe("START_FAILED");
    expect(evalRunOutcomeOf({ status: "STOPPED", endReason: "START_CANCELLED" })).toBe("START_CANCELLED");
    expect(evalRunOutcomeOf({ status: null, casesPassed: 23, casesFailed: 0 })).toBe("GREEN");
    // an error and a case run without a verdict count as not passed
    expect(evalRunOutcomeOf({ status: "FINISHED", casesPassed: 76, casesWithoutVerdict: 1 })).toBe("NOT_GREEN");
    expect(evalRunOutcomeOf({ status: "FINISHED" })).toBe("NOTHING_JUDGED");
  });

  it("reads the figures of a running run from its progress and of an ended run from its counts", () => {
    const running = evalRunProgressFiguresOf({ status: "RUNNING", casesPlanned: 84, progress: { casesPlanned: 84, casesFinished: 51, casesPassed: 47, casesFailed: 3, casesErrored: 1, casesRunning: 6, casesQueued: 27, costSoFarInUSD: 14.33, chargedCostInUSD: 0.5, projectedCostInUSD: 26.9 } });
    // the server's cost so far already holds the charged amount: measured = total - charged
    expect(running).toMatchObject({ planned: 84, running: 6, queued: 27, costSoFarInUSD: 13.83, chargedCostInUSD: 0.5, costAgainstCapInUSD: 14.33, projectedCostInUSD: 26.9 });
    expect(running.finished).toBe(51);
    expect(running.finishedShare).toBeCloseTo(51 / 84);
    const ended = evalRunProgressFiguresOf({ status: "FINISHED", casesPlanned: 906, casesPassed: 89, casesFailed: 3, casesErrored: 1, casesNotRun: 813, totalCostInUSD: 20.06 });
    expect(ended).toMatchObject({ planned: 906, finished: 93, notRun: 813, costSoFarInUSD: 20.06 });
  });

  it("counts the charged amount once: a stopped run's stored total already holds it", () => {
    const stopped = evalRunProgressFiguresOf({ status: "STOPPED", endReason: "STOPPED_BY_USER", casesPlanned: 263, casesPassed: 12, casesFailed: 1, casesNotRun: 250, totalCostInUSD: 4.053246, runCosts: { agentCostUsd: 0.04, otherCostUsd: 0.013246, chargedCostUsd: 4 } });
    expect(stopped.costAgainstCapInUSD).toBeCloseTo(4.053246);
    expect(stopped.costSoFarInUSD).toBeCloseTo(0.053246);
    expect(stopped.chargedCostInUSD).toBe(4);
  });

  it("does not count case runs that did not run or were skipped as finished, also when an older server's progress does", () => {
    const stopping = evalRunProgressFiguresOf({ status: "STOPPING", progress: { casesPlanned: 263, casesFinished: 263, casesPassed: 6, casesFailed: 1, casesErrored: 0, casesNotRun: 250, casesSkipped: 6 } });
    expect(stopping).toMatchObject({ planned: 263, finished: 7, notRun: 250, skipped: 6 });
    const ended = evalRunProgressFiguresOf({ status: "STOPPED", casesPlanned: 263, casesPassed: 6, casesFailed: 1, casesNotApplicable: 2, casesFailedAsExpected: 1, casesNotRun: 250, casesSkipped: 3 });
    expect(ended).toMatchObject({ finished: 10, notRun: 250, skipped: 3 });
  });

  it("estimates the time left from the pace, else from the estimate", () => {
    const startedAt = "2026-12-21T09:00:00Z";
    const now = Date.parse("2026-12-21T09:11:00Z");
    expect(evalRunRemainingSecondsOf({ startedAt, progress: { casesPlanned: 84, casesFinished: 51, casesPassed: 51 } }, now)).toBe(Math.round((660 / 51) * 33));
    expect(evalRunRemainingSecondsOf({ startedAt, costEstimate: { estimatedSeconds: 1080 }, progress: { casesPlanned: 84, casesFinished: 0 } }, now)).toBe(420);
    expect(evalRunRemainingSecondsOf({ progress: { casesPlanned: 84, casesFinished: 3, casesPassed: 3 } }, now)).toBeNull();
  });
});

describe("cost lines", () => {
  it("lists the agent per model first, then the judge, the simulated user, the decision model and the rest; free parts without case runs left out", () => {
    const lines = evalCostLinesOfEstimate({
      lines: {
        elements: [
          { part: "OTHER", caseRuns: 42, costInUSD: 0.08, unitSource: "MEASURED" },
          { part: "JUDGE", caseRuns: 84, costInUSD: 1.68, unitSource: "MIXED", measuredCaseRuns: 46, assumedCaseRuns: 38 },
          { part: "AGENT", modelName: "PROVIDER.MODEL_A", caseRuns: 42, costInUSD: 1.87, unitCostInUSD: 0.045, unitSource: "MIXED", measuredCaseRuns: 23, assumedCaseRuns: 19 },
          { part: "ADVISOR", caseRuns: 0, costInUSD: 0 },
          { part: "AGENT", modelName: "PROVIDER.MODEL_B", caseRuns: 42, costInUSD: 23.38, unitSource: "DEFAULT", defaultCaseRuns: 42 },
        ],
      },
    });
    expect(lines.map((line) => [line.part, line.modelName])).toEqual([
      ["AGENT", "PROVIDER.MODEL_A"],
      ["AGENT", "PROVIDER.MODEL_B"],
      ["JUDGE", null],
      ["OTHER", null],
    ]);
    expect(evalEstimateUnitCountsOf({ lines: { elements: lines.map((line) => ({ ...line })) } })).toEqual({ measured: 23, assumed: 19, default: 42, total: 84 });
  });

  it("splits a run's measured cost by part", () => {
    expect(evalCostLinesOfRunCosts({ agentCostUsd: 12.78, judgeCostUsd: 1.06, simulatedOwnerCostUsd: 0.33, decisionModelCostUsd: 0.11, otherCostUsd: 0.05 }).map((line) => [line.part, line.costInUSD])).toEqual([
      ["AGENT", 12.78],
      ["JUDGE", 1.06],
      ["SIMULATED_OWNER", 0.33],
      ["DECISION_MODEL", 0.11],
      ["OTHER", 0.05],
    ]);
    expect(evalCostLinesOfRunCosts(null)).toEqual([]);
  });
});

describe("selection", () => {
  it("builds the selection of suites or cases, and the exact case runs of a follow-up", () => {
    expect(buildAgentEvalRunSelection({ ...EMPTY_EVAL_RUN_SELECTION_DRAFT, suites: ["beta"], modelNames: ["PROVIDER.MODEL_A"], flavor: "judge", skill: " Skill.A " }, catalog)).toEqual({
      suites: ["beta"],
      modelNames: ["PROVIDER.MODEL_A"],
      flavors: ["judge"],
      caseIds: [],
      skill: "Skill.A",
      judgeModelName: null,
      driverModelName: null,
      caseRuns: null,
    });
    expect(buildAgentEvalRunSelection({ ...EMPTY_EVAL_RUN_SELECTION_DRAFT, mode: "cases", caseIds: ["alpha.two"] }, catalog)).toMatchObject({ suites: ["alpha"], caseIds: ["alpha.two"] });
    const followUp = buildAgentEvalRunSelection({ ...EMPTY_EVAL_RUN_SELECTION_DRAFT, caseRuns: [{ suite: "beta", caseId: "beta.one", modelName: null, flavor: "judge" }] }, catalog);
    expect(followUp).toMatchObject({ suites: ["beta"], caseRuns: { elements: [{ suite: "beta", caseId: "beta.one" }] } });
    expect(hasAgentEvalRunSelectionContent(followUp)).toBe(true);
    expect(hasAgentEvalRunSelectionContent(buildAgentEvalRunSelection(EMPTY_EVAL_RUN_SELECTION_DRAFT, catalog))).toBe(false);
    expect(evalRunSelectionDraftOf(followUp).caseRuns).toHaveLength(1);
  });

  it("counts the cases per suite and the flavors of the chosen suites", () => {
    expect(evalSelectionSuiteCountsOf({ suites: ["alpha", "beta"], skill: "Skill.A" }, catalog)).toEqual([
      { suiteName: "alpha", caseCount: 1 },
      { suiteName: "beta", caseCount: 1 },
    ]);
    expect(evalFlavorsOfSuites(catalog, ["alpha", "beta"])).toEqual(["call", "judge"]);
    expect(evalFlavorsOfSuites(catalog, ["alpha"])).toEqual(["call"]);
  });
});

describe("follow-up reference and refusals", () => {
  it("carries a follow-up as two URL values and reads it back", () => {
    expect(agentEvalFollowUpUrlValuesOf({ kind: "REST", evalRunId: 3421 })).toEqual({ followUpKind: "REST", followUpOf: "3421" });
    expect(parseAgentEvalFollowUpReference({ followUpKind: "REPEAT", followUpOf: "3421" })).toEqual({ kind: "REPEAT", evalRunId: 3421 });
    expect(parseAgentEvalFollowUpReference({ followUpKind: "CASE", followUpOf: "40129" })).toEqual({ kind: "CASE", evalCaseId: 40129 });
    expect(parseAgentEvalFollowUpReference({ followUpKind: "OTHER", followUpOf: "1" })).toBeNull();
    expect(parseAgentEvalFollowUpReference({ followUpKind: "REST", followUpOf: "x" })).toBeNull();
  });

  it("reads a 409 with the running run and a 422 with its code and fresh estimate", () => {
    expect(agentEvalRunStartRefusalOf({ status: 409, data: { error: "A run is running.", refusalCode: "eval_run_already_running", evalRunId: 3421, origin: "ADMIN", startedByAccountId: 7, startedAt: "2026-12-21 09:12:04", status: "RUNNING" } })).toEqual({
      status: 409,
      refusalCode: "eval_run_already_running",
      message: "A run is running.",
      estimate: null,
      evalRunId: 3421,
      origin: "ADMIN",
      startedByAccountId: 7,
      startedAt: "2026-12-21 09:12:04",
      runStatus: "RUNNING",
    });
    const refusal = agentEvalRunStartRefusalOf({ status: 422, data: { error: "The estimate changed.", refusalCode: "estimate_changed", estimate: { costInUSD: 31 } } });
    expect(refusal).toMatchObject({ status: 422, refusalCode: "estimate_changed", estimate: { costInUSD: 31 } });
  });

  it("builds the routes of the trait", () => {
    const requests = buildAgentEvalsRequests("/api/admin/ai/agentEvals/");
    expect(requests.suites()).toEqual({ url: "/api/admin/ai/agentEvals/suites" });
    expect(requests.runProgress({ evalRunId: 3421 })).toEqual({ url: "/api/admin/ai/agentEvals/runs/3421/progress" });
    expect(requests.stopRun({ evalRunId: 3421 })).toEqual({ url: "/api/admin/ai/agentEvals/runs/3421/stop", method: "POST" });
    expect(requests.followUpSelection({ kind: "REST", evalRunId: 3421 })).toEqual({ url: "/api/admin/ai/agentEvals/runs/3421/followUpSelection?kind=REST" });
    expect(requests.followUpSelection({ kind: "CASE", evalCaseId: 40129 })).toEqual({ url: "/api/admin/ai/agentEvals/cases/40129/followUpSelection" });
    expect(requests.startRun({ selection: { suites: ["alpha"] }, maxCostInUSD: 35, confirmedEstimatedCostInUSD: 27.67 })).toEqual({
      url: "/api/admin/ai/agentEvals/runs",
      method: "POST",
      body: { selection: { suites: ["alpha"] }, maxCostInUSD: 35, confirmedEstimatedCostInUSD: 27.67 },
    });
  });
});

describe("server date-times in a zone other than UTC", () => {
  const zoneBefore = process.env.TZ;
  afterEach(() => {
    if (zoneBefore === undefined) delete process.env.TZ;
    else process.env.TZ = zoneBefore;
  });

  it("reads a date-time without a zone as UTC, not as the viewer's local time", () => {
    process.env.TZ = "Europe/Berlin";
    // the zone really is in effect: a local reading would be an hour off in December
    expect(new Date(2026, 11, 23, 4, 0, 0).getTimezoneOffset()).toBe(-60);
    expect(wireMomentOf("2026-12-23 03:24:41")).toBe(Date.UTC(2026, 11, 23, 3, 24, 41));
    expect(wireMomentOf("2026-12-23T03:24:41")).toBe(Date.UTC(2026, 11, 23, 3, 24, 41));
    expect(wireMomentOf("2026-12-23T04:24:41+01:00")).toBe(Date.UTC(2026, 11, 23, 3, 24, 41));
    expect(wireMomentOf("2026-12-23T03:24:41Z")).toBe(Date.UTC(2026, 11, 23, 3, 24, 41));
    expect(wireMomentOf("not a date")).toBeNull();
  });

  it("gives the elapsed and the remaining time of a run that just started in seconds, not shifted by the offset", () => {
    process.env.TZ = "Europe/Berlin";
    const now = Date.UTC(2026, 11, 23, 3, 24, 49);
    const run = { status: "RUNNING", startedAt: "2026-12-23 03:24:41", costEstimate: { estimatedSeconds: 600 }, progress: { casesPlanned: 6, casesFinished: 0 } };
    expect(evalRunElapsedSecondsOf(run, now)).toBe(8);
    expect(evalRunRemainingSecondsOf(run, now)).toBe(592);
  });
});

describe("run kind labels", () => {
  it("names the commands of the package and never returns a command itself", () => {
    expect(evalRunKindLabelOf("app:agent:eval-suite")).toBe("Evaluation suites");
    expect(evalRunKindLabelOf("app:agent:eval-tools")).toBe("Tool cases");
    expect(evalRunKindLabelOf("app:other:command")).toBeNull();
    expect(evalRunKindLabelOf(null)).toBeNull();
  });
});
