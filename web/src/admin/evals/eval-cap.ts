import { wireElementsOf, wireNumberOf } from "../wire/admin-wire";
import type { AgentEvalRun, AgentEvalRunEnvironment, AgentEvalRunEstimate } from "./agent-evals-types";

/** Below this difference two amounts in USD count as equal (half a cent). */
export const EVAL_CAP_EPSILON_IN_USD = 0.005;

/**
 * The cap a person typed, in USD; null when the text is empty, not a number or not above zero. Takes a dot or a comma
 * as the decimal mark, a leading `$` or a trailing `USD`, and spaces or apostrophes between thousands (`35`, `35,50`,
 * `$1,250.00`, `1 250`).
 */
export const parseEvalCapInput = (text: string | null | undefined): number | null => {
  if (typeof text !== "string") return null;
  let cleaned = text.trim().replace(/^\$\s*/, "").replace(/\s*(usd|\$)$/i, "").replace(/[\s'’]/g, "");
  if (cleaned === "" || !/^\d[\d.,]*$/.test(cleaned)) return null;
  const lastDot = cleaned.lastIndexOf(".");
  const lastComma = cleaned.lastIndexOf(",");
  if (lastDot >= 0 && lastComma >= 0) {
    // both marks: the later one is the decimal mark, the other groups thousands
    const decimalMark = lastDot > lastComma ? "." : ",";
    const groupMark = decimalMark === "." ? "," : ".";
    cleaned = cleaned.split(groupMark).join("").replace(decimalMark, ".");
  } else if (lastComma >= 0) {
    // a comma alone: a decimal mark when one or two digits follow its only use, else it groups thousands
    const parts = cleaned.split(",");
    cleaned = parts.length === 2 && (parts[1] ?? "").length <= 2 ? `${parts[0]}.${parts[1]}` : parts.join("");
  } else if (lastDot >= 0 && cleaned.split(".").length > 2) {
    cleaned = cleaned.split(".").join("");
  }
  const value = Number(cleaned);
  const rounded = Number.isFinite(value) ? Math.round(value * 100) / 100 : 0;
  return rounded > 0 ? rounded : null;
};

/** The amount a cap must at least cover: the estimate, or the top of the range of former runs when that is higher. */
export const evalCostToCoverOf = (estimate: Pick<AgentEvalRunEstimate, "costInUSD" | "rangeMaxInUSD"> | null | undefined): number => {
  const cost = Math.max(0, wireNumberOf(estimate?.costInUSD) ?? 0);
  const rangeMax = wireNumberOf(estimate?.rangeMaxInUSD);
  return rangeMax !== null && rangeMax > cost ? rangeMax : cost;
};

/** The case runs that start: planned minus skipped. */
export const evalStartedCaseRunsOf = (estimate: Pick<AgentEvalRunEstimate, "plannedCaseRuns" | "skippedCaseRuns"> | null | undefined): number =>
  Math.max(0, (wireNumberOf(estimate?.plannedCaseRuns) ?? 0) - (wireNumberOf(estimate?.skippedCaseRuns) ?? 0));

/** A cap against an estimate. */
export interface EvalCapCheck {
  capInUSD: number | null;
  costToCoverInUSD: number;
  /** True: the cap covers the cost to cover. False without a cap. */
  isCovered: boolean;
  /** What is left between the cover and the cap (negative: short by); null without a cap. */
  headroomInUSD: number | null;
  /** The share of the cost to cover the cap pays (0.285 = 28.5 %); null without a cap or a cost. */
  coverShare: number | null;
}

/** How a cap stands against an estimate: covered, with how much headroom, or short and how much of the cost it covers. */
export const evalCapCheckOf = (capInUSD: number | null, estimate: Pick<AgentEvalRunEstimate, "costInUSD" | "rangeMaxInUSD"> | null | undefined): EvalCapCheck => {
  const costToCoverInUSD = evalCostToCoverOf(estimate);
  if (capInUSD === null || !Number.isFinite(capInUSD) || capInUSD <= 0) return { capInUSD: null, costToCoverInUSD, isCovered: false, headroomInUSD: null, coverShare: null };
  const headroomInUSD = Math.round((capInUSD - costToCoverInUSD) * 100) / 100;
  return {
    capInUSD,
    costToCoverInUSD,
    isCovered: capInUSD + EVAL_CAP_EPSILON_IN_USD >= costToCoverInUSD,
    headroomInUSD,
    coverShare: costToCoverInUSD > 0 ? capInUSD / costToCoverInUSD : null,
  };
};

/** A cap the screen offers as a one-click choice. */
export interface EvalCapPresetChoice {
  percentAboveEstimate: number;
  capInUSD: number;
}

/** `base` raised by `percent` %, rounded up to the cent (as `AgentEvalRunCapPreset::abovePercent()`). */
export const evalCapAbovePercent = (baseInUSD: number, percent: number): number => Math.ceil(Number((Math.max(0, baseInUSD) * (100 + percent)).toFixed(6))) / 100;

/** The highest cap a start accepts in USD: the estimate's, else the environment's; null = no maximum. */
export const evalMaxCapOf = (estimate: Pick<AgentEvalRunEstimate, "maxCapInUSD"> | null | undefined, environment?: Pick<AgentEvalRunEnvironment, "maxCapInUSD"> | null): number | null => {
  const maxCap = wireNumberOf(estimate?.maxCapInUSD) ?? wireNumberOf(environment?.maxCapInUSD);
  return maxCap !== null && maxCap > 0 ? maxCap : null;
};

/**
 * The cap presets of an estimate: the ones the estimate carries, else `percents` above the cost to cover (the stage's
 * `capPresetPercents`, default 10, 25 and 50). None lies above the highest cap (`maxCapInUSD`): a share above it is left
 * out and one preset at exactly that cap takes its place, as long as that cap covers the cost; a cost to cover above it
 * leaves no preset. Empty without an estimate or for a cost of zero.
 */
export const evalCapPresetsOf = (
  estimate: AgentEvalRunEstimate | null | undefined,
  percents: readonly number[] = [10, 25, 50],
  maxCapInUSD: number | null = evalMaxCapOf(estimate),
): EvalCapPresetChoice[] => {
  if (estimate === null || estimate === undefined) return [];
  const base = evalCostToCoverOf(estimate);
  const carried = wireElementsOf(estimate.capPresets)
    .map((preset) => ({ percentAboveEstimate: wireNumberOf(preset.percentAboveEstimate) ?? 0, capInUSD: wireNumberOf(preset.capInUSD) ?? 0 }))
    .filter((preset) => preset.capInUSD > 0);
  const presets = carried.length > 0 ? carried : base > 0 ? percents.map((percent) => ({ percentAboveEstimate: percent, capInUSD: evalCapAbovePercent(base, percent) })) : [];
  if (maxCapInUSD === null) return presets;
  if (base > maxCapInUSD + EVAL_CAP_EPSILON_IN_USD) return [];
  const withinMaximum = presets.filter((preset) => preset.capInUSD <= maxCapInUSD + EVAL_CAP_EPSILON_IN_USD);
  if (withinMaximum.length === presets.length || withinMaximum.some((preset) => Math.abs(preset.capInUSD - maxCapInUSD) < EVAL_CAP_EPSILON_IN_USD)) return withinMaximum;
  const percentAtMaximum = base > 0 ? Math.max(0, Math.floor(Number(((maxCapInUSD / base - 1) * 100).toFixed(6)))) : 0;
  return [...withinMaximum, { percentAboveEstimate: percentAtMaximum, capInUSD: Math.round(maxCapInUSD * 100) / 100 }];
};

/** Whether a cap lies above the highest cap a start accepts (never without a maximum). */
export const isEvalCapAboveMaximum = (capInUSD: number | null, maxCapInUSD: number | null): boolean =>
  capInUSD !== null && maxCapInUSD !== null && capInUSD > maxCapInUSD + EVAL_CAP_EPSILON_IN_USD;

/** Why the start screen cannot start now. Codes of the server's estimate blockers pass through as they are. */
export type EvalStartBlockerCode =
  | "already_running"
  | "eval_run_schema_missing"
  | "usage_log_off"
  | "nothing_selected"
  | "estimate_pending"
  | "nothing_to_run"
  | "cap_missing"
  | "cap_invalid"
  | "cap_below_estimate"
  | "cap_above_maximum"
  | "estimate_above_maximum_cap"
  | (string & {});

/** One reason the start is blocked; `message` is the server's sentence for a server blocker. */
export interface EvalStartBlocker {
  code: EvalStartBlockerCode;
  message?: string;
}

/** What the start gate reads. */
export interface EvalStartGateInput {
  environment?: AgentEvalRunEnvironment | null;
  /** The run that holds the slot of this stage (the active run, or the one a 409 named). */
  activeRun?: Pick<AgentEvalRun, "id" | "status"> | null;
  /** False: nothing is chosen yet. */
  hasSelection: boolean;
  /** The estimate of the selection as it is now; null while it is asked or when it failed. */
  estimate?: AgentEvalRunEstimate | null;
  /** The cap as typed. */
  capText: string;
}

/**
 * Every reason the start is blocked now, in the order the server checks them: a run holds the slot, the job columns
 * are missing, the cost log is off, nothing chosen, no current estimate, the estimate's own blockers (nothing to run,
 * an unknown suite or model, an estimate above the highest cap, …), then the cap (missing, not a number, above the
 * highest cap a start accepts, below the cost to cover). Empty: the person may
 * confirm and start.
 */
export const evalStartBlockersOf = ({ environment, activeRun, hasSelection, estimate, capText }: EvalStartGateInput): EvalStartBlocker[] => {
  const blockers: EvalStartBlocker[] = [];
  if (activeRun !== null && activeRun !== undefined) blockers.push({ code: "already_running" });
  if (environment?.jobColumnsAvailable === false) blockers.push({ code: "eval_run_schema_missing" });
  if (environment?.usageLogEnabled === false) blockers.push({ code: "usage_log_off" });
  if (!hasSelection) {
    blockers.push({ code: "nothing_selected" });
    return blockers;
  }
  if (estimate === null || estimate === undefined) {
    blockers.push({ code: "estimate_pending" });
    return blockers;
  }
  const known = new Set(blockers.map((blocker) => blocker.code));
  for (const blocker of wireElementsOf(estimate.blockers)) {
    const code = typeof blocker.code === "string" && blocker.code !== "" ? blocker.code : "nothing_to_run";
    if (known.has(code)) continue;
    known.add(code);
    blockers.push({ code, message: typeof blocker.message === "string" && blocker.message !== "" ? blocker.message : undefined });
  }
  if (!known.has("nothing_to_run") && evalStartedCaseRunsOf(estimate) === 0) blockers.push({ code: "nothing_to_run" });
  const capInUSD = parseEvalCapInput(capText);
  if (capText.trim() === "") blockers.push({ code: "cap_missing" });
  else if (capInUSD === null) blockers.push({ code: "cap_invalid" });
  else if (isEvalCapAboveMaximum(capInUSD, evalMaxCapOf(estimate, environment))) blockers.push({ code: "cap_above_maximum" });
  else if (!evalCapCheckOf(capInUSD, estimate).isCovered) blockers.push({ code: "cap_below_estimate" });
  return blockers;
};

/** Whether `confirmedInUSD` lies within `tolerancePercent` of the estimate (as `AgentEvalRunEstimate::isConfirmedBy()`). */
export const isEvalEstimateConfirmedBy = (estimate: Pick<AgentEvalRunEstimate, "costInUSD"> | null | undefined, confirmedInUSD: number, tolerancePercent: number): boolean => {
  const cost = wireNumberOf(estimate?.costInUSD) ?? 0;
  if (cost <= 0) return Math.abs(confirmedInUSD) < EVAL_CAP_EPSILON_IN_USD;
  return Math.abs(confirmedInUSD - cost) <= (cost * Math.max(0, tolerancePercent)) / 100;
};
