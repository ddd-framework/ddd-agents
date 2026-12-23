import type { AdminWireSet } from "../wire/admin-wire";

/** The states of an eval run (`AgentEvalSuiteRun::STATUSES`); a row without one reads FINISHED. */
export const AGENT_EVAL_RUN_STATUSES = ["PREPARING", "RUNNING", "STOPPING", "STOPPED", "ABORTED", "FINISHED"] as const;

/** A state of an eval run (one of `AGENT_EVAL_RUN_STATUSES`). */
export type AgentEvalRunStatus = (typeof AGENT_EVAL_RUN_STATUSES)[number];

/** The states a run holds the run slot in (`AgentEvalSuiteRun::ACTIVE_STATUSES`): the screens poll while a run is in one. */
export const AGENT_EVAL_RUN_ACTIVE_STATUSES = ["PREPARING", "RUNNING", "STOPPING"] as const satisfies readonly AgentEvalRunStatus[];

/** Why a run ended (`AgentEvalSuiteRun::END_REASONS`). */
export const AGENT_EVAL_RUN_END_REASONS = ["COMPLETED", "CAP_REACHED", "STOPPED_BY_USER", "MAX_DURATION", "START_CANCELLED", "START_FAILED", "PROCESS_LOST", "SLOT_RELEASED"] as const;

/** Why a run ended (one of `AGENT_EVAL_RUN_END_REASONS`). */
export type AgentEvalRunEndReason = (typeof AGENT_EVAL_RUN_END_REASONS)[number];

/** The parts an estimate line prices (`AgentEvalRunEstimateLine::PART_*`), in the order the breakdown lists them. */
export const AGENT_EVAL_ESTIMATE_PARTS = ["AGENT", "JUDGE", "SIMULATED_OWNER", "DECISION_MODEL", "ADVISOR", "OTHER"] as const;

/** A part of an estimate line (one of `AGENT_EVAL_ESTIMATE_PARTS`). */
export type AgentEvalEstimatePart = (typeof AGENT_EVAL_ESTIMATE_PARTS)[number];

/** Where the unit cost of a line comes from (`AgentEvalRunEstimateLine::UNIT_SOURCE_*`). */
export const AGENT_EVAL_UNIT_SOURCES = ["MEASURED", "ASSUMED", "DEFAULT", "MIXED"] as const;

/** Where the unit cost of a line comes from (one of `AGENT_EVAL_UNIT_SOURCES`). */
export type AgentEvalUnitSource = (typeof AGENT_EVAL_UNIT_SOURCES)[number];

/** The flavors of a suite task (`AgentEvalSuiteTask::FLAVOR_*`): `call` single shot, `judge` rated conversation. */
export const AGENT_EVAL_FLAVORS = ["call", "judge"] as const;

/** A flavor of a suite task (one of `AGENT_EVAL_FLAVORS`). */
export type AgentEvalFlavor = (typeof AGENT_EVAL_FLAVORS)[number];

/** The kinds of a follow-up selection: the rest of a run, a repeat of its failed case runs, one stored case. */
export type AgentEvalFollowUpKind = "REST" | "REPEAT" | "CASE";

/** One case of a suite in the catalog (`AgentEvalSuiteCatalogCase`). */
export interface AgentEvalSuiteCatalogCase {
  caseId?: string;
  fixtureName?: string;
  skillName?: string | null;
  access?: string;
  /** True: the case changes data (skipped on a stage that refuses write cases). */
  writes?: boolean;
}

/** One suite of the catalog (`AgentEvalSuiteCatalogEntry`). */
export interface AgentEvalSuiteCatalogEntry {
  suiteName?: string;
  taskKind?: string;
  /** The flavors the suite runs in (`call`, `judge`). */
  flavors?: string[];
  /** True: part of the standard run. */
  isDefault?: boolean;
  caseCount?: number;
  writingCaseCount?: number;
  /** Why the suite's fixtures could not be read; null when they could. */
  unreadableReason?: string | null;
  cases?: AdminWireSet<AgentEvalSuiteCatalogCase> | null;
}

/** The facts of the stage the admin runs on (`AgentEvalRunEnvironment`). */
export interface AgentEvalRunEnvironment {
  stage?: string | null;
  runSlot?: string;
  /** False: the job columns are missing, a start is refused (`eval_run_schema_missing`). */
  jobColumnsAvailable?: boolean;
  /** False: the cost log is off, a start is refused (`usage_log_off`). */
  usageLogEnabled?: boolean;
  /** Why write cases are skipped on this stage; null when they run. */
  writeCasesRefusalReason?: string | null;
  maxProcesses?: number;
  defaultModelName?: string | null;
  defaultJudgeModelName?: string | null;
  defaultDriverModelName?: string | null;
  /** The unit a case run without any measurement is priced at. */
  defaultCaseRunCostInUSD?: number;
  capPresetPercents?: number[];
  /** The highest cap a start accepts in USD; null = no maximum (`AI.evalSuite.adminStartMaxCapInUSD`). */
  maxCapInUSD?: number | null;
  /** How far the confirmed estimate may lie from a fresh one at the start, in percent. */
  estimateTolerancePercent?: number;
  startClaimTimeoutSeconds?: number;
  heartbeatStaleSeconds?: number;
}

/** One exact case run of a selection (`AgentEvalRunSelectedCaseRun`). */
export interface AgentEvalSelectedCaseRun {
  suite?: string;
  caseId?: string;
  modelName?: string | null;
  flavor?: string;
}

/** What a run runs (`AgentEvalRunSelection`). */
export interface AgentEvalRunSelection {
  suites?: string[];
  /** Empty = the default model; `default` beside named ones. */
  modelNames?: string[];
  /** Empty = every flavor of the chosen suites. */
  flavors?: string[];
  caseIds?: string[];
  skill?: string | null;
  judgeModelName?: string | null;
  driverModelName?: string | null;
  /** Exact case runs (a follow-up); null = the selection by the filters above. */
  caseRuns?: AdminWireSet<AgentEvalSelectedCaseRun> | null;
}

/** One line of an estimate (`AgentEvalRunEstimateLine`): one part, for the agent one line per model. */
export interface AgentEvalEstimateLine {
  part?: AgentEvalEstimatePart | string;
  modelName?: string | null;
  caseRuns?: number;
  unitCostInUSD?: number;
  costInUSD?: number;
  unitSource?: AgentEvalUnitSource | string;
  measuredCaseRuns?: number;
  assumedCaseRuns?: number;
  defaultCaseRuns?: number;
}

/** A cap preset of an estimate (`AgentEvalRunCapPreset`). */
export interface AgentEvalCapPreset {
  percentAboveEstimate?: number;
  capInUSD?: number;
}

/** What blocks a start (`AgentEvalRunEstimateBlocker`). */
export interface AgentEvalEstimateBlocker {
  code?: string;
  message?: string;
}

/** The estimate of a selection on a stage (`AgentEvalRunEstimate`). */
export interface AgentEvalRunEstimate {
  selectionSignature?: string;
  plannedCaseRuns?: number;
  writingCaseRuns?: number;
  skippedCaseRuns?: number;
  writeCasesRefusalReason?: string | null;
  costInUSD?: number;
  /** The range of former runs of the same selection; null when it never ran. */
  rangeMinInUSD?: number | null;
  rangeMaxInUSD?: number | null;
  rangeRunCount?: number;
  estimatedSeconds?: number;
  maxProcesses?: number;
  lines?: AdminWireSet<AgentEvalEstimateLine> | null;
  capPresets?: AdminWireSet<AgentEvalCapPreset> | null;
  blockers?: AdminWireSet<AgentEvalEstimateBlocker> | null;
  /** False: the measurements of former runs could not be read; every unit is the default. */
  isHistoryReadable?: boolean;
  defaultCaseRunCostInUSD?: number;
  /** The highest cap a start accepts in USD; null = no maximum. The presets stay at or below it. */
  maxCapInUSD?: number | null;
  stage?: string | null;
  estimatedAt?: string | null;
}

/** The cost of a run by part (`AgentEvalRunCosts`). */
export interface AgentEvalRunCosts {
  agentCostUsd?: number;
  decisionModelCostUsd?: number;
  advisorCostUsd?: number;
  simulatedOwnerCostUsd?: number;
  judgeCostUsd?: number;
  otherCostUsd?: number;
  /** Charged at the default unit for case runs that left no measurement. */
  chargedCostUsd?: number;
  chargedCases?: number;
  measuredCases?: number;
  judgedCases?: number;
  casesWithoutUsageLog?: number;
}

/** What a running run's process wrote last (`AgentEvalSuiteRunProgress`, written every 5 s). */
export interface AgentEvalRunProgress {
  takenAt?: string | null;
  phase?: string | null;
  casesPlanned?: number;
  /** Case runs that ended with a verdict (not run and skipped not included; an older server counted them too; the screens add the verdict counts instead). */
  casesFinished?: number;
  casesPassed?: number;
  casesFailed?: number;
  casesErrored?: number;
  casesNotApplicable?: number;
  casesNotRun?: number;
  casesSkipped?: number;
  casesWithoutVerdict?: number;
  casesQueued?: number;
  casesRunning?: number;
  runningCaseRuns?: AdminWireSet<AgentEvalSelectedCaseRun> | null;
  queuedCaseRuns?: AdminWireSet<AgentEvalSelectedCaseRun> | null;
  /** The cost so far, measured plus charged: what counts against the cap. */
  costSoFarInUSD?: number;
  /** Of it, charged at the default unit for case runs without a measurement. */
  chargedCostInUSD?: number;
  runCosts?: AgentEvalRunCosts | null;
  projectedCostInUSD?: number | null;
  maxCostInUSD?: number | null;
}

/** One eval run as stored (`AgentEvalSuiteRun`). */
export interface AgentEvalRun {
  id?: number;
  command?: string | null;
  suiteLabel?: string | null;
  host?: string | null;
  startedAt?: string | null;
  finishedAt?: string | null;
  casesTotal?: number;
  casesPassed?: number;
  casesFailed?: number;
  casesErrored?: number;
  casesNotApplicable?: number;
  casesFailedAsExpected?: number;
  casesNotRun?: number;
  casesSkipped?: number;
  casesWithoutVerdict?: number;
  casesPlanned?: number;
  totalCostInUSD?: number | null;
  runCosts?: AgentEvalRunCosts | null;
  runOptionsJson?: string | null;
  /** Null reads FINISHED. */
  status?: AgentEvalRunStatus | string | null;
  endReason?: AgentEvalRunEndReason | string | null;
  /** `ADMIN` or `CONSOLE`. */
  origin?: string | null;
  startedByAccountId?: number | null;
  stopRequestedAt?: string | null;
  stopRequestedByAccountId?: number | null;
  heartbeatAt?: string | null;
  activeRunSlot?: string | null;
  maxCostInUSD?: number | null;
  estimatedCostInUSD?: number | null;
  costEstimate?: AgentEvalRunEstimate | null;
  selection?: AgentEvalRunSelection | null;
  selectionSignature?: string | null;
  progress?: AgentEvalRunProgress | null;
  stage?: string | null;
  followUpOfAgentEvalSuiteRunId?: number | null;
}

/** `GET {prefix}/suites`. */
export interface AgentEvalSuitesResponse {
  suites?: AdminWireSet<AgentEvalSuiteCatalogEntry> | null;
  environment?: AgentEvalRunEnvironment | null;
  activeRun?: AgentEvalRun | null;
}

/** `POST {prefix}/estimates`. */
export interface AgentEvalEstimateArg {
  selection: AgentEvalRunSelection;
}

/** The answer of `POST {prefix}/estimates`: the normalized selection and its estimate. */
export interface AgentEvalEstimateResponse {
  selection?: AgentEvalRunSelection | null;
  estimate?: AgentEvalRunEstimate | null;
}

/** `POST {prefix}/runs`. */
export interface AgentEvalRunStartArg {
  selection: AgentEvalRunSelection;
  maxCostInUSD: number;
  /** The estimate the person confirmed; the start refuses `estimate_changed` beyond the tolerance. */
  confirmedEstimatedCostInUSD: number;
  followUpOfEvalRunId?: number | null;
}

/** The answer of `POST {prefix}/runs` (201), `GET …/progress` and `POST …/stop`. */
export interface AgentEvalRunResponse {
  evalRun?: AgentEvalRun | null;
}

/** `GET {prefix}/runs/active`. */
export interface AgentEvalActiveRunResponse {
  evalRun?: AgentEvalRun | null;
}

/** `GET {prefix}/runs/{evalRunId}/progress` and `POST {prefix}/runs/{evalRunId}/stop`. */
export interface AgentEvalRunArg {
  evalRunId: number;
}

/**
 * Where a follow-up start comes from: the rest or the repeat of a run, or one stored case. The host carries it in the
 * start screen's URL (`agentEvalFollowUpUrlValuesOf`), never the selection itself.
 */
export type AgentEvalFollowUpReference = { kind: "REST" | "REPEAT"; evalRunId: number } | { kind: "CASE"; evalCaseId: number };

/** `GET {prefix}/runs/{evalRunId}/followUpSelection?kind` or `GET {prefix}/cases/{evalCaseId}/followUpSelection`. */
export type AgentEvalFollowUpSelectionArg = AgentEvalFollowUpReference;

/** The answer of a follow-up selection read. */
export interface AgentEvalFollowUpSelectionResponse {
  kind?: AgentEvalFollowUpKind | string;
  selection?: AgentEvalRunSelection | null;
  /** The case runs of an exact selection; null for a selection by filters. */
  caseRunCount?: number | null;
  /**
   * Why the selection names no case run (since 3.22.2): `nothing_left` (a rest: every case run ran), `no_cases` (the run
   * stored none), `cases_without_suite` (no stored case run could be given a suite and a flavor); null when it names some.
   */
  emptyReasonCode?: AgentEvalFollowUpEmptyReasonCode | string | null;
  /** The server's sentence of `emptyReasonCode`; null when the selection names case runs. */
  emptyReason?: string | null;
  followUpOfEvalRunId?: number | null;
}

/** Why a follow-up selection names no case run. */
export type AgentEvalFollowUpEmptyReasonCode = "nothing_left" | "no_cases" | "cases_without_suite";

/** A refused start as the screens read it: 422 with a refusal code (and the fresh estimate), or 409 with the running run. */
export interface AgentEvalRunStartRefusal {
  status: number | null;
  /** `eval_run_already_running`, `cap_below_estimate`, `estimate_changed`, …; null for another failure. */
  refusalCode: string | null;
  message: string | null;
  estimate: AgentEvalRunEstimate | null;
  /** 409: the run that holds the slot. */
  evalRunId: number | null;
  origin: string | null;
  startedByAccountId: number | null;
  startedAt: string | null;
  runStatus: string | null;
}
