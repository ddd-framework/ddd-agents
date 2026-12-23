import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { Ban, CircleCheck, CircleDashed, CircleStop, CircleX, Gauge, Hourglass, Loader, OctagonX, TimerOff } from "lucide-react";
import { wireElementsOf, wireNumberOf } from "../wire/admin-wire";
import {
  AGENT_EVAL_ESTIMATE_PARTS,
  AGENT_EVAL_RUN_ACTIVE_STATUSES,
  type AgentEvalEstimatePart,
  type AgentEvalFlavor,
  type AgentEvalFollowUpReference,
  type AgentEvalFollowUpSelectionResponse,
  type AgentEvalRun,
  type AgentEvalRunCosts,
  type AgentEvalRunEstimate,
  type AgentEvalRunSelection,
  type AgentEvalRunStartRefusal,
  type AgentEvalSelectedCaseRun,
  type AgentEvalSuiteCatalogEntry,
  type AgentEvalUnitSource,
} from "./agent-evals-types";

/** How often a screen asks for the progress of an active run, in ms (the process writes it every 5 s). */
export const EVAL_RUN_POLLING_INTERVAL_MS = 4000;

/** Whether a run in this state holds the run slot (PREPARING, RUNNING, STOPPING). */
export const isActiveEvalRunStatus = (status: string | null | undefined): boolean => typeof status === "string" && (AGENT_EVAL_RUN_ACTIVE_STATUSES as readonly string[]).includes(status);

/** The state of a run; a row without one reads FINISHED (`AgentEvalSuiteRun::getEffectiveStatus()`). */
export const effectiveEvalRunStatusOf = (run: Pick<AgentEvalRun, "status"> | null | undefined): string => (typeof run?.status === "string" && run.status !== "" ? run.status : "FINISHED");

/** The polling interval for a run: `EVAL_RUN_POLLING_INTERVAL_MS` while it is active, 0 (off) once it ended or before the first answer. */
export const evalRunPollingIntervalOf = (run: Pick<AgentEvalRun, "status"> | null | undefined): number =>
  run !== null && run !== undefined && isActiveEvalRunStatus(effectiveEvalRunStatusOf(run)) ? EVAL_RUN_POLLING_INTERVAL_MS : 0;

/** How a run shows in lists and on its page: its state, and for an ended run why it ended or how it ended. */
export type AgentEvalRunOutcome =
  | "PREPARING"
  | "RUNNING"
  | "STOPPING"
  | "STOPPED"
  | "CAP_REACHED"
  | "MAX_DURATION"
  | "START_CANCELLED"
  | "START_FAILED"
  | "ABORTED"
  | "GREEN"
  | "NOT_GREEN"
  | "NOTHING_JUDGED";

/** The fields `evalRunOutcomeOf` reads: an `AgentEvalRun` or a quality run summary. */
export interface AgentEvalRunOutcomeFields {
  status?: string | null;
  endReason?: string | null;
  isGreen?: boolean;
  casesPassed?: number;
  casesFailed?: number;
  casesErrored?: number;
  casesWithoutVerdict?: number;
}

/**
 * The outcome of a run: an active state as it is; an ended run by its end reason (stopped, cap reached, max duration,
 * start cancelled, start failed, process lost → aborted), else green when every judged case run passed (errors and
 * case runs without a verdict count as not passed), not green, or nothing judged.
 */
export const evalRunOutcomeOf = (run: AgentEvalRunOutcomeFields | null | undefined): AgentEvalRunOutcome => {
  const status = effectiveEvalRunStatusOf(run);
  if (status === "PREPARING" || status === "RUNNING" || status === "STOPPING") return status;
  switch (run?.endReason) {
    case "STOPPED_BY_USER":
      return "STOPPED";
    case "CAP_REACHED":
      return "CAP_REACHED";
    case "MAX_DURATION":
      return "MAX_DURATION";
    case "START_CANCELLED":
      return "START_CANCELLED";
    case "START_FAILED":
      return "START_FAILED";
    case "PROCESS_LOST":
      return "ABORTED";
    default:
      break;
  }
  if (status === "STOPPED") return "STOPPED";
  if (status === "ABORTED") return "ABORTED";
  const notPassed = (run?.casesFailed ?? 0) + (run?.casesErrored ?? 0) + (run?.casesWithoutVerdict ?? 0);
  if (notPassed > 0) return "NOT_GREEN";
  if (run?.isGreen === true || (run?.casesPassed ?? 0) > 0) return "GREEN";
  return "NOTHING_JUDGED";
};

/** The outcome of a run as a badge. */
export const AGENT_EVAL_RUN_OUTCOME = defineStatusMap<AgentEvalRunOutcome>(
  {
    PREPARING: { label: m("Preparing", { context: "agent-eval-run-state" }), tone: "info", icon: Hourglass },
    RUNNING: { label: m("Running", { context: "agent-eval-run-state" }), tone: "info", icon: Loader },
    STOPPING: { label: m("Stopping", { context: "agent-eval-run-state" }), tone: "warning", icon: CircleStop },
    STOPPED: { label: m("Stopped", { context: "agent-eval-run-state" }), tone: "neutral", icon: CircleStop },
    CAP_REACHED: { label: m("Cap reached", { context: "agent-eval-run-state" }), tone: "warning", icon: Gauge },
    MAX_DURATION: { label: m("Time limit reached", { context: "agent-eval-run-state" }), tone: "warning", icon: TimerOff },
    START_CANCELLED: { label: m("Start cancelled", { context: "agent-eval-run-state" }), tone: "neutral", icon: Ban },
    START_FAILED: { label: m("Not started", { context: "agent-eval-run-state" }), tone: "danger", icon: OctagonX },
    ABORTED: { label: m("Aborted", { context: "agent-eval-run-state" }), tone: "danger", icon: OctagonX },
    GREEN: { label: m("Green", { context: "agent-eval-run-state" }), tone: "success", icon: CircleCheck },
    NOT_GREEN: { label: m("Not green", { context: "agent-eval-run-state" }), tone: "danger", icon: CircleX },
    NOTHING_JUDGED: { label: m("Nothing judged", { context: "agent-eval-run-state" }), tone: "neutral", icon: CircleDashed },
  },
  { context: "agent-eval-run-state" },
);

/** What a run of an evaluation command covers, by the command that recorded it (the command itself is never shown). */
export const AGENT_EVAL_RUN_KIND_LABELS: Readonly<Record<string, string>> = {
  "app:agent:eval-suite": m("Evaluation suites", { context: "agent-eval-run-kind" }),
  "app:agent:eval-tools": m("Tool cases", { context: "agent-eval-run-kind" }),
  "app:agent:eval-selection": m("Tool selection cases", { context: "agent-eval-run-kind" }),
};

/**
 * Whether a follow-up selection names nothing to prepare: an exact selection without case runs, or one the server gave
 * a reason for (`emptyReasonCode`). False while it loads and for a selection by filters (`caseRunCount` null).
 */
export const isEmptyEvalFollowUpSelection = (response: AgentEvalFollowUpSelectionResponse | null | undefined): boolean =>
  response !== null && response !== undefined && ((typeof response.emptyReasonCode === "string" && response.emptyReasonCode !== "") || response.caseRunCount === 0);

/** The label of what a run covers, untranslated (pass it to `t()` with the context `agent-eval-run-kind`); null for a command the package does not name. */
export const evalRunKindLabelOf = (command: string | null | undefined): string | null => (typeof command === "string" ? (AGENT_EVAL_RUN_KIND_LABELS[command.trim()] ?? null) : null);

/** How a part of the cost is named: its label (the agent's with `%agentName%` and `%modelName%`) and what it does. */
export interface AgentEvalEstimatePartDefinition {
  label: string;
  detail: string;
}

/** The names of the parts an estimate or a run's cost is split into. */
export const AGENT_EVAL_ESTIMATE_PART_DEFINITIONS: Readonly<Record<AgentEvalEstimatePart, AgentEvalEstimatePartDefinition>> = {
  AGENT: { label: m("%agentName% on %modelName%", { context: "agent-eval-cost-part" }), detail: m("answers the case", { context: "agent-eval-cost-part" }) },
  JUDGE: { label: m("Judge", { context: "agent-eval-cost-part" }), detail: m("rates every conversation", { context: "agent-eval-cost-part" }) },
  SIMULATED_OWNER: { label: m("Simulated user", { context: "agent-eval-cost-part" }), detail: m("leads the conversation", { context: "agent-eval-cost-part" }) },
  DECISION_MODEL: { label: m("Decision model", { context: "agent-eval-cost-part" }), detail: m("decides in every round", { context: "agent-eval-cost-part" }) },
  ADVISOR: { label: m("Advisor", { context: "agent-eval-cost-part" }), detail: m("advises the agent", { context: "agent-eval-cost-part" }) },
  OTHER: { label: m("Other", { context: "agent-eval-cost-part" }), detail: m("summaries and control calls", { context: "agent-eval-cost-part" }) },
};

/** Whether a part is one the package names. */
export const isKnownAgentEvalEstimatePart = (part: string): part is AgentEvalEstimatePart => (AGENT_EVAL_ESTIMATE_PARTS as readonly string[]).includes(part);

/** One line of a cost breakdown (`EvalCostBreakdown`): an estimate line, or one part of a run's measured cost. */
export interface EvalCostLine {
  key: string;
  part: string;
  /** The agent's model of an AGENT line; null for the other parts and for a run's agent cost. */
  modelName: string | null;
  costInUSD: number;
  /** Case runs the line prices; null for a run's measured part. */
  caseRuns: number | null;
  unitCostInUSD: number | null;
  /** Where the unit comes from; null for a run's measured part. */
  unitSource: AgentEvalUnitSource | string | null;
  measuredCaseRuns: number;
  assumedCaseRuns: number;
  defaultCaseRuns: number;
}

const partOrderOf = (part: string): number => {
  const position = (AGENT_EVAL_ESTIMATE_PARTS as readonly string[]).indexOf(part);
  return position < 0 ? AGENT_EVAL_ESTIMATE_PARTS.length : position;
};

/**
 * The lines of an estimate in the order the breakdown lists them: the agent per model (in the order they came), the
 * judge, the simulated user, the decision model, the advisor, the rest. Lines of a part that costs nothing and prices no
 * case run are left out.
 */
export const evalCostLinesOfEstimate = (estimate: Pick<AgentEvalRunEstimate, "lines"> | null | undefined): EvalCostLine[] =>
  wireElementsOf(estimate?.lines)
    .map((line, index) => ({
      index,
      line: {
        key: `${String(line.part ?? "OTHER")}:${line.modelName ?? ""}:${index}`,
        part: String(line.part ?? "OTHER"),
        modelName: typeof line.modelName === "string" && line.modelName !== "" ? line.modelName : null,
        costInUSD: Math.max(0, wireNumberOf(line.costInUSD) ?? 0),
        caseRuns: wireNumberOf(line.caseRuns) ?? 0,
        unitCostInUSD: wireNumberOf(line.unitCostInUSD),
        unitSource: typeof line.unitSource === "string" ? line.unitSource : null,
        measuredCaseRuns: wireNumberOf(line.measuredCaseRuns) ?? 0,
        assumedCaseRuns: wireNumberOf(line.assumedCaseRuns) ?? 0,
        defaultCaseRuns: wireNumberOf(line.defaultCaseRuns) ?? 0,
      } satisfies EvalCostLine,
    }))
    .filter(({ line }) => line.costInUSD > 0 || (line.caseRuns ?? 0) > 0 || line.part === "AGENT")
    .sort((first, second) => partOrderOf(first.line.part) - partOrderOf(second.line.part) || first.index - second.index)
    .map(({ line }) => line);

/** The measured cost of a run by part (`AgentEvalRunCosts`), the parts that cost something; the charged default units as OTHER beside it are not included. */
export const evalCostLinesOfRunCosts = (runCosts: AgentEvalRunCosts | null | undefined): EvalCostLine[] => {
  if (runCosts === null || runCosts === undefined) return [];
  const amounts: [AgentEvalEstimatePart, unknown][] = [
    ["AGENT", runCosts.agentCostUsd],
    ["JUDGE", runCosts.judgeCostUsd],
    ["SIMULATED_OWNER", runCosts.simulatedOwnerCostUsd],
    ["DECISION_MODEL", runCosts.decisionModelCostUsd],
    ["ADVISOR", runCosts.advisorCostUsd],
    ["OTHER", runCosts.otherCostUsd],
  ];
  return amounts
    .map(([part, amount]) => ({ part, costInUSD: Math.max(0, wireNumberOf(amount) ?? 0) }))
    .filter(({ part, costInUSD }) => costInUSD > 0 || part === "AGENT")
    .map(({ part, costInUSD }) => ({ key: part, part, modelName: null, costInUSD, caseRuns: null, unitCostInUSD: null, unitSource: null, measuredCaseRuns: 0, assumedCaseRuns: 0, defaultCaseRuns: 0 }));
};

/** The units of an estimate's case runs: how many of the agent's case runs are measured, assumed or at the default. */
export interface EvalEstimateUnitCounts {
  measured: number;
  assumed: number;
  default: number;
  total: number;
}

/** The units of the agent lines of an estimate (the case runs are counted once, on the agent's lines). */
export const evalEstimateUnitCountsOf = (estimate: Pick<AgentEvalRunEstimate, "lines"> | null | undefined): EvalEstimateUnitCounts => {
  const counts = { measured: 0, assumed: 0, default: 0, total: 0 };
  for (const line of evalCostLinesOfEstimate(estimate)) {
    if (line.part !== "AGENT") continue;
    counts.measured += line.measuredCaseRuns;
    counts.assumed += line.assumedCaseRuns;
    counts.default += line.defaultCaseRuns;
    counts.total += line.caseRuns ?? 0;
  }
  return counts;
};

/** Where a run stands: case runs planned, finished, running, waiting and not run, and the finished share. */
export interface EvalRunProgressFigures {
  planned: number;
  /** Case runs that ended with a verdict (passed, failed, error, not applicable, failing by design, without a verdict); not run and skipped are not finished. */
  finished: number;
  running: number;
  queued: number;
  /** Case runs that did not run (the cap, a stop, an abort). */
  notRun: number;
  /** Case runs skipped on this stage (not allowed here). */
  skipped: number;
  passed: number;
  failed: number;
  errored: number;
  withoutVerdict: number;
  /** finished / planned, 0 to 1. */
  finishedShare: number;
  /** Measured so far (the total without the charged amount). */
  costSoFarInUSD: number;
  /** Charged for case runs that ended without a measured cost. */
  chargedCostInUSD: number;
  /** Measured plus charged: the run's total, what counts against the cap (the server's total already holds the charged amount). */
  costAgainstCapInUSD: number;
  projectedCostInUSD: number | null;
}

/**
 * The figures of a run from its progress (while it runs), else from its stored counts. Finished counts the case runs
 * with a verdict only; not run and skipped stand apart. The server's cost so far and the stored total already hold the
 * charged amount: the total is what counts against the cap, the measured part is the total without the charged one.
 */
export const evalRunProgressFiguresOf = (run: AgentEvalRun | null | undefined): EvalRunProgressFigures => {
  const progress = run?.progress ?? null;
  const numberOf = (value: unknown): number => Math.max(0, wireNumberOf(value) ?? 0);
  const planned = numberOf(progress?.casesPlanned) || numberOf(run?.casesPlanned) || numberOf(run?.casesTotal);
  const source = progress !== null ? progress : run;
  const passed = numberOf(source?.casesPassed);
  const failed = numberOf(source?.casesFailed);
  const errored = numberOf(source?.casesErrored);
  const withoutVerdict = numberOf(source?.casesWithoutVerdict);
  const notApplicable = numberOf(source?.casesNotApplicable);
  const failedAsExpected = progress !== null ? 0 : numberOf(run?.casesFailedAsExpected);
  const notRun = numberOf(progress?.casesNotRun) || numberOf(run?.casesNotRun);
  const skipped = numberOf(progress?.casesSkipped) || numberOf(run?.casesSkipped);
  const finished = passed + failed + errored + withoutVerdict + notApplicable + failedAsExpected;
  const totalInUSD = progress !== null ? numberOf(progress.costSoFarInUSD) : numberOf(run?.totalCostInUSD);
  const charged = Math.min(totalInUSD, progress !== null ? numberOf(progress.chargedCostInUSD) : numberOf(run?.runCosts?.chargedCostUsd));
  const projected = wireNumberOf(progress?.projectedCostInUSD);
  return {
    planned,
    finished,
    running: numberOf(progress?.casesRunning) || wireElementsOf(progress?.runningCaseRuns).length,
    queued: numberOf(progress?.casesQueued),
    notRun,
    skipped,
    passed,
    failed,
    errored,
    withoutVerdict,
    finishedShare: planned > 0 ? Math.min(1, finished / planned) : 0,
    costSoFarInUSD: totalInUSD - charged,
    chargedCostInUSD: charged,
    costAgainstCapInUSD: totalInUSD,
    projectedCostInUSD: projected !== null && projected >= 0 ? projected : null,
  };
};

/**
 * A moment of the wire in ms; null when it does not parse. The server writes UTC without a zone
 * (`2026-12-21 09:12:04`), which `Date.parse` would read as the viewer's local time: a value without a zone is read as
 * UTC, a value that names its zone (`Z`, `+01:00`) as it is.
 */
export const wireMomentOf = (value: string | null | undefined): number | null => {
  if (typeof value !== "string" || value.trim() === "") return null;
  const trimmed = value.trim().replace(" ", "T");
  const hasZone = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(trimmed);
  const parsed = Date.parse(hasZone ? trimmed : /T/.test(trimmed) ? `${trimmed}Z` : `${trimmed}T00:00:00Z`);
  return Number.isFinite(parsed) ? parsed : null;
};

/** Seconds since the run started, at `nowMs`; null without a start. */
export const evalRunElapsedSecondsOf = (run: Pick<AgentEvalRun, "startedAt"> | null | undefined, nowMs: number): number | null => {
  const startedAt = wireMomentOf(run?.startedAt);
  return startedAt === null ? null : Math.max(0, Math.round((nowMs - startedAt) / 1000));
};

/**
 * About how long the run still needs, in seconds: from its pace (elapsed per finished case run) once a case run
 * finished, else the estimate's wall time minus the elapsed time; null when neither is known.
 */
export const evalRunRemainingSecondsOf = (run: AgentEvalRun | null | undefined, nowMs: number): number | null => {
  const figures = evalRunProgressFiguresOf(run);
  const elapsed = evalRunElapsedSecondsOf(run, nowMs);
  if (elapsed === null) return null;
  const left = Math.max(0, figures.planned - figures.finished - figures.notRun - figures.skipped);
  if (figures.finished > 0) return Math.round((elapsed / figures.finished) * left);
  const estimated = wireNumberOf(run?.costEstimate?.estimatedSeconds);
  return estimated !== null && estimated > 0 ? Math.max(0, estimated - elapsed) : null;
};

/** The URL keys of the start screen: a follow-up's kind and the run or case it follows. */
export const AGENT_EVAL_RUN_START_URL_KEYS = ["followUpKind", "followUpOf"] as const;

/** A follow-up as the start screen's URL values (`{ followUpKind: "REST", followUpOf: "3421" }`). */
export const agentEvalFollowUpUrlValuesOf = (reference: AgentEvalFollowUpReference): Record<(typeof AGENT_EVAL_RUN_START_URL_KEYS)[number], string> => ({
  followUpKind: reference.kind,
  followUpOf: String(reference.kind === "CASE" ? reference.evalCaseId : reference.evalRunId),
});

/** The follow-up the start screen's URL values name; null when they name none or a malformed one. */
export const parseAgentEvalFollowUpReference = (values: Partial<Record<string, string | null | undefined>>): AgentEvalFollowUpReference | null => {
  const kind = values.followUpKind ?? "";
  const id = values.followUpOf ?? "";
  if (!/^\d+$/.test(id) || Number(id) <= 0) return null;
  if (kind === "REST" || kind === "REPEAT") return { kind, evalRunId: Number(id) };
  if (kind === "CASE") return { kind, evalCaseId: Number(id) };
  return null;
};

/** A refused or failed start as the start screen reads it (RTK Query's `{ status, data }`, or a thrown value). */
export const agentEvalRunStartRefusalOf = (error: unknown): AgentEvalRunStartRefusal => {
  const record = (value: unknown): Record<string, unknown> | null => (value !== null && typeof value === "object" ? (value as Record<string, unknown>) : null);
  const errorRecord = record(error);
  const data = record(errorRecord?.data) ?? errorRecord;
  const textOf = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value : null);
  const status = wireNumberOf(errorRecord?.status);
  return {
    status,
    refusalCode: textOf(data?.refusalCode),
    message: textOf(data?.error) ?? textOf(data?.message) ?? (error instanceof Error ? error.message : null),
    estimate: (record(data?.estimate) as AgentEvalRunEstimate | null) ?? null,
    evalRunId: wireNumberOf(data?.evalRunId),
    origin: textOf(data?.origin),
    startedByAccountId: wireNumberOf(data?.startedByAccountId),
    startedAt: textOf(data?.startedAt),
    runStatus: textOf(data?.status),
  };
};

/** How a selection is chosen on the start screen. */
export type EvalRunSelectionMode = "suites" | "cases";

/** The start screen's choice before it becomes an `AgentEvalRunSelection`. */
export interface EvalRunSelectionDraft {
  mode: EvalRunSelectionMode;
  suites: string[];
  caseIds: string[];
  /** Empty = the default model. */
  modelNames: string[];
  /** Empty = every flavor of the chosen suites. */
  flavor: AgentEvalFlavor | "";
  skill: string;
  judgeModelName: string;
  driverModelName: string;
  /** Exact case runs of a follow-up; while set they are the selection. */
  caseRuns: AgentEvalSelectedCaseRun[] | null;
}

/** An empty choice. */
export const EMPTY_EVAL_RUN_SELECTION_DRAFT: EvalRunSelectionDraft = { mode: "suites", suites: [], caseIds: [], modelNames: [], flavor: "", skill: "", judgeModelName: "", driverModelName: "", caseRuns: null };

/** The suites that hold one of the cases. */
const suitesOfCases = (catalog: readonly AgentEvalSuiteCatalogEntry[], caseIds: readonly string[]): string[] =>
  catalog.filter((suite) => wireElementsOf(suite.cases).some((catalogCase) => caseIds.includes(catalogCase.caseId ?? ""))).map((suite) => suite.suiteName ?? "");

/** The selection the server takes for a draft: the exact case runs of a follow-up, else suites (or cases with their suites), models, flavor, skill and harness models. */
export const buildAgentEvalRunSelection = (draft: EvalRunSelectionDraft, catalog: readonly AgentEvalSuiteCatalogEntry[] = []): AgentEvalRunSelection => {
  const text = (value: string): string | null => (value.trim() === "" ? null : value.trim());
  const base = { judgeModelName: text(draft.judgeModelName), driverModelName: text(draft.driverModelName) };
  if (draft.caseRuns !== null) {
    const suites = [...new Set(draft.caseRuns.map((caseRun) => caseRun.suite ?? "").filter((suite) => suite !== ""))];
    return { suites, modelNames: [], flavors: [], caseIds: [], skill: null, ...base, caseRuns: { elements: draft.caseRuns } };
  }
  const caseIds = draft.mode === "cases" ? [...draft.caseIds] : [];
  const suites = draft.mode === "cases" ? suitesOfCases(catalog, caseIds) : [...draft.suites];
  return { suites, modelNames: [...draft.modelNames], flavors: draft.flavor === "" ? [] : [draft.flavor], caseIds, skill: text(draft.skill), ...base, caseRuns: null };
};

/** Whether a selection names something to run (suites, cases or exact case runs). */
export const hasAgentEvalRunSelectionContent = (selection: AgentEvalRunSelection | null | undefined): boolean =>
  (selection?.suites ?? []).length > 0 || (selection?.caseIds ?? []).length > 0 || wireElementsOf(selection?.caseRuns).length > 0;

/** The draft of a selection the server sent (a follow-up's): its exact case runs, else its filters. */
export const evalRunSelectionDraftOf = (selection: AgentEvalRunSelection | null | undefined): EvalRunSelectionDraft => {
  const caseRuns = wireElementsOf(selection?.caseRuns);
  const caseIds = selection?.caseIds ?? [];
  const flavor = (selection?.flavors ?? []).length === 1 && (selection?.flavors?.[0] === "call" || selection?.flavors?.[0] === "judge") ? (selection.flavors[0] as AgentEvalFlavor) : "";
  return {
    mode: caseIds.length > 0 ? "cases" : "suites",
    suites: [...(selection?.suites ?? [])],
    caseIds: [...caseIds],
    modelNames: [...(selection?.modelNames ?? [])],
    flavor,
    skill: selection?.skill ?? "",
    judgeModelName: selection?.judgeModelName ?? "",
    driverModelName: selection?.driverModelName ?? "",
    caseRuns: caseRuns.length > 0 ? caseRuns : null,
  };
};

/** The flavors the chosen suites run in, in the order of `call`, `judge`. */
export const evalFlavorsOfSuites = (catalog: readonly AgentEvalSuiteCatalogEntry[], suites: readonly string[]): AgentEvalFlavor[] => {
  const flavors = new Set<string>();
  for (const suite of catalog) if (suites.includes(suite.suiteName ?? "")) for (const flavor of suite.flavors ?? []) flavors.add(flavor);
  return (["call", "judge"] as const).filter((flavor) => flavors.has(flavor));
};

/** One suite of a selection with the cases it brings. */
export interface EvalSelectionSuiteCount {
  suiteName: string;
  caseCount: number;
}

/** The cases a selection brings per suite (the case filter and the skill applied); for exact case runs, the distinct cases per suite. */
export const evalSelectionSuiteCountsOf = (selection: AgentEvalRunSelection | null | undefined, catalog: readonly AgentEvalSuiteCatalogEntry[]): EvalSelectionSuiteCount[] => {
  const caseRuns = wireElementsOf(selection?.caseRuns);
  if (caseRuns.length > 0) {
    const casesBySuite = new Map<string, Set<string>>();
    for (const caseRun of caseRuns) {
      const suiteName = caseRun.suite ?? "";
      const cases = casesBySuite.get(suiteName) ?? new Set<string>();
      cases.add(caseRun.caseId ?? "");
      casesBySuite.set(suiteName, cases);
    }
    return [...casesBySuite.entries()].map(([suiteName, cases]) => ({ suiteName, caseCount: cases.size }));
  }
  const caseIds = selection?.caseIds ?? [];
  const skill = typeof selection?.skill === "string" && selection.skill.trim() !== "" ? selection.skill.trim() : null;
  return (selection?.suites ?? []).map((suiteName) => {
    const suite = catalog.find((entry) => entry.suiteName === suiteName);
    const cases = wireElementsOf(suite?.cases);
    const counted = caseIds.length === 0 && skill === null && cases.length === 0 ? (suite?.caseCount ?? 0) : cases.filter((catalogCase) => (caseIds.length === 0 || caseIds.includes(catalogCase.caseId ?? "")) && (skill === null || catalogCase.skillName === skill)).length;
    return { suiteName, caseCount: counted };
  });
};

