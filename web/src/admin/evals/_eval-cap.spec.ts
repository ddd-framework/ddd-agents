import { describe, expect, it } from "vitest";
import type { AgentEvalRunEstimate } from "./agent-evals-types";
import { evalCapAbovePercent, evalCapCheckOf, evalCapPresetsOf, evalCostToCoverOf, evalMaxCapOf, evalStartBlockersOf, evalStartedCaseRunsOf, isEvalEstimateConfirmedBy, parseEvalCapInput } from "./eval-cap";

const estimate = (further: Partial<AgentEvalRunEstimate> = {}): AgentEvalRunEstimate => ({
  plannedCaseRuns: 84,
  skippedCaseRuns: 0,
  costInUSD: 27.67,
  rangeMinInUSD: null,
  rangeMaxInUSD: null,
  lines: { elements: [] },
  capPresets: { elements: [] },
  blockers: { elements: [] },
  ...further,
});

describe("parseEvalCapInput", () => {
  it("reads amounts with a dot or a comma, a dollar sign, USD and grouped thousands", () => {
    expect(parseEvalCapInput("35")).toBe(35);
    expect(parseEvalCapInput("35.5")).toBe(35.5);
    expect(parseEvalCapInput("35,50")).toBe(35.5);
    expect(parseEvalCapInput("$ 42")).toBe(42);
    expect(parseEvalCapInput("42 USD")).toBe(42);
    expect(parseEvalCapInput("1,250.00")).toBe(1250);
    expect(parseEvalCapInput("1.250,75")).toBe(1250.75);
    expect(parseEvalCapInput("1 250")).toBe(1250);
    expect(parseEvalCapInput("1,250")).toBe(1250);
  });

  it("refuses empty text, words, negative and zero amounts", () => {
    expect(parseEvalCapInput("")).toBeNull();
    expect(parseEvalCapInput("   ")).toBeNull();
    expect(parseEvalCapInput("ten")).toBeNull();
    expect(parseEvalCapInput("-5")).toBeNull();
    expect(parseEvalCapInput("0")).toBeNull();
    expect(parseEvalCapInput("0.004")).toBeNull();
    expect(parseEvalCapInput(undefined)).toBeNull();
  });
});

describe("evalCostToCoverOf and evalCapCheckOf", () => {
  it("covers the estimate, or the top of the range when that is higher", () => {
    expect(evalCostToCoverOf(estimate())).toBe(27.67);
    expect(evalCostToCoverOf(estimate({ rangeMinInUSD: 26, rangeMaxInUSD: 29.1 }))).toBe(29.1);
    expect(evalCostToCoverOf(estimate({ rangeMinInUSD: 20, rangeMaxInUSD: 21 }))).toBe(27.67);
    expect(evalCostToCoverOf(null)).toBe(0);
  });

  it("names the headroom of a cap that covers, and the covered share of one that does not", () => {
    expect(evalCapCheckOf(35, estimate())).toEqual({ capInUSD: 35, costToCoverInUSD: 27.67, isCovered: true, headroomInUSD: 7.33, coverShare: 35 / 27.67 });
    const short = evalCapCheckOf(150, estimate({ costInUSD: 525.7 }));
    expect(short.isCovered).toBe(false);
    expect(short.headroomInUSD).toBe(-375.7);
    expect(short.coverShare).toBeCloseTo(0.285, 3);
    expect(evalCapCheckOf(27.67, estimate()).isCovered).toBe(true);
    expect(evalCapCheckOf(null, estimate())).toEqual({ capInUSD: null, costToCoverInUSD: 27.67, isCovered: false, headroomInUSD: null, coverShare: null });
  });
});

describe("evalCapPresetsOf", () => {
  it("takes the estimate's presets, else computes them above the cost to cover, rounded up to the cent", () => {
    expect(evalCapPresetsOf(estimate({ capPresets: { elements: [{ percentAboveEstimate: 10, capInUSD: 30.44 }] } }))).toEqual([{ percentAboveEstimate: 10, capInUSD: 30.44 }]);
    expect(evalCapPresetsOf(estimate(), [10, 25, 50])).toEqual([
      { percentAboveEstimate: 10, capInUSD: 30.44 },
      { percentAboveEstimate: 25, capInUSD: 34.59 },
      { percentAboveEstimate: 50, capInUSD: 41.51 },
    ]);
    expect(evalCapAbovePercent(10, 10)).toBe(11);
    expect(evalCapPresetsOf(estimate({ costInUSD: 0 }))).toEqual([]);
    expect(evalCapPresetsOf(null)).toEqual([]);
  });

  it("offers no preset above the highest cap allowed: one at exactly that cap instead, none when the estimate is above it", () => {
    // an estimate of 46 at a highest cap of 5: no cap can cover it, so no preset (51 to 70 were offered before)
    expect(evalCapPresetsOf(estimate({ costInUSD: 46, maxCapInUSD: 5 }), [10, 25, 50])).toEqual([]);
    // the server's presets are bounded too
    expect(evalCapPresetsOf(estimate({ costInUSD: 46, capPresets: { elements: [{ percentAboveEstimate: 10, capInUSD: 50.6 }] } }), [10], 5)).toEqual([]);
    expect(evalCapPresetsOf(estimate({ costInUSD: 4, maxCapInUSD: 5.5 }), [10, 25, 50])).toEqual([
      { percentAboveEstimate: 10, capInUSD: 4.4 },
      { percentAboveEstimate: 25, capInUSD: 5 },
      { percentAboveEstimate: 37, capInUSD: 5.5 },
    ]);
    expect(evalCapPresetsOf(estimate({ costInUSD: 4, maxCapInUSD: 5 }), [10, 25, 50])).toEqual([
      { percentAboveEstimate: 10, capInUSD: 4.4 },
      { percentAboveEstimate: 25, capInUSD: 5 },
    ]);
    expect(evalCapPresetsOf(estimate({ costInUSD: 4, maxCapInUSD: null }), [10])).toEqual([{ percentAboveEstimate: 10, capInUSD: 4.4 }]);
    expect(evalMaxCapOf(estimate({ maxCapInUSD: null }), { maxCapInUSD: 7 })).toBe(7);
    expect(evalMaxCapOf(estimate({ maxCapInUSD: 0 }))).toBeNull();
  });
});

describe("evalStartBlockersOf", () => {
  const environment = { jobColumnsAvailable: true, usageLogEnabled: true };
  const codesOf = (input: Parameters<typeof evalStartBlockersOf>[0]) => evalStartBlockersOf(input).map((blocker) => blocker.code);

  it("is empty for a selection with an estimate and a cap that covers it", () => {
    expect(codesOf({ environment, hasSelection: true, estimate: estimate(), capText: "35" })).toEqual([]);
  });

  it("blocks without a cap, with a cap that is no amount, and with one below the estimate", () => {
    expect(codesOf({ environment, hasSelection: true, estimate: estimate(), capText: "" })).toEqual(["cap_missing"]);
    expect(codesOf({ environment, hasSelection: true, estimate: estimate(), capText: "lots" })).toEqual(["cap_invalid"]);
    expect(codesOf({ environment, hasSelection: true, estimate: estimate(), capText: "20" })).toEqual(["cap_below_estimate"]);
    // the range of former runs must be covered too
    expect(codesOf({ environment, hasSelection: true, estimate: estimate({ rangeMinInUSD: 27, rangeMaxInUSD: 36 }), capText: "35" })).toEqual(["cap_below_estimate"]);
  });

  it("blocks a cap above the highest cap allowed, and passes an estimate above it on", () => {
    expect(codesOf({ environment: { ...environment, maxCapInUSD: 30 }, hasSelection: true, estimate: estimate(), capText: "35" })).toEqual(["cap_above_maximum"]);
    expect(codesOf({ environment, hasSelection: true, estimate: estimate({ maxCapInUSD: 30 }), capText: "30" })).toEqual([]);
    expect(
      codesOf({
        environment,
        hasSelection: true,
        estimate: estimate({ costInUSD: 46, maxCapInUSD: 5, blockers: { elements: [{ code: "estimate_above_maximum_cap", message: "above" }] } }),
        capText: "5",
      }),
    ).toEqual(["estimate_above_maximum_cap", "cap_below_estimate"]);
  });

  it("blocks while a run holds the slot, the job columns are missing or the cost log is off, in the server's order", () => {
    expect(codesOf({ environment: { jobColumnsAvailable: false, usageLogEnabled: false }, activeRun: { id: 3421, status: "RUNNING" }, hasSelection: true, estimate: estimate(), capText: "35" })).toEqual([
      "already_running",
      "eval_run_schema_missing",
      "usage_log_off",
    ]);
  });

  it("asks for a selection first, then waits for the estimate", () => {
    expect(codesOf({ environment, hasSelection: false, estimate: null, capText: "35" })).toEqual(["nothing_selected"]);
    expect(codesOf({ environment, hasSelection: true, estimate: null, capText: "35" })).toEqual(["estimate_pending"]);
  });

  it("passes the estimate's blockers on and blocks an estimate where everything is skipped", () => {
    const blockers = evalStartBlockersOf({ environment, hasSelection: true, estimate: estimate({ blockers: { elements: [{ code: "unknown_model", message: "The model is not known." }] } }), capText: "35" });
    expect(blockers).toEqual([{ code: "unknown_model", message: "The model is not known." }]);
    expect(codesOf({ environment, hasSelection: true, estimate: estimate({ plannedCaseRuns: 12, skippedCaseRuns: 12, costInUSD: 0 }), capText: "1" })).toEqual(["nothing_to_run"]);
    expect(evalStartedCaseRunsOf(estimate({ plannedCaseRuns: 3747, skippedCaseRuns: 642 }))).toBe(3105);
  });
});

describe("isEvalEstimateConfirmedBy", () => {
  it("accepts a confirmed estimate within the tolerance and refuses one beyond it", () => {
    expect(isEvalEstimateConfirmedBy(estimate(), 27.67, 5)).toBe(true);
    expect(isEvalEstimateConfirmedBy(estimate(), 26.4, 5)).toBe(true);
    expect(isEvalEstimateConfirmedBy(estimate(), 25, 5)).toBe(false);
    expect(isEvalEstimateConfirmedBy(estimate({ costInUSD: 0 }), 0, 5)).toBe(true);
    expect(isEvalEstimateConfirmedBy(estimate({ costInUSD: 0 }), 1, 5)).toBe(false);
  });
});
