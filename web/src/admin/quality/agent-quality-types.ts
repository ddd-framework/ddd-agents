import type { AgentEvalRunCosts } from "../evals/agent-evals-types";
import type { AdminWireSet } from "../wire/admin-wire";

/** The kinds a quality view groups failures by (`AgentQualityFailureKind::KINDS`), in the order equal counts are listed. */
export const AGENT_QUALITY_FAILURE_KINDS = [
  "TOOL_TIMEOUT",
  "INVALID_ARGUMENTS",
  "REFUSED_BY_GATE",
  "MODEL_ERROR",
  "RUN_STUCK",
  "TURN_GAVE_UP",
  "TURN_FAILED",
  "TURN_EXPIRED",
  "RUN_ERROR",
  "REPEATED_CALL",
  "TOOL_ERROR",
] as const;

export type AgentQualityFailureKind = (typeof AGENT_QUALITY_FAILURE_KINDS)[number];

/** The counted figures of one period (`AgentQualityPeriodFigures`); a figure that could not be read is null. */
export interface AgentQualityPeriodFigures {
  fromDay?: string;
  toDay?: string;
  conversationsWithFailureCount?: number | null;
  toolTimeoutCount?: number | null;
  turnCount?: number | null;
  answeredTurnCount?: number | null;
  /** Turns that ended without an answer and not by expiry: failed, given up or cancelled. */
  abortedTurnCount?: number | null;
  failedTurnCount?: number | null;
  gaveUpTurnCount?: number | null;
  cancelledTurnCount?: number | null;
  expiredTurnCount?: number | null;
}

/** One recorded evaluation run (`AgentQualityEvalRunSummary`). */
export interface AgentQualityEvalRunSummary {
  evalRunId?: number | null;
  suiteLabel?: string | null;
  command?: string | null;
  host?: string | null;
  startedAt?: string | null;
  finishedAt?: string | null;
  durationSeconds?: number | null;
  casesTotal?: number;
  /** Cases that could pass or fail. */
  casesJudged?: number;
  casesPassed?: number;
  casesFailed?: number;
  casesErrored?: number;
  casesNotApplicable?: number;
  casesFailedAsExpected?: number;
  /** The share of the judged cases that passed, 0 to 1; null without a judged case. */
  passRate?: number | null;
  isGreen?: boolean;
  /** The run's options as a small JSON object (models, flavors, suites). */
  runOptionsJson?: string | null;
  logDirectoryName?: string | null;
  /** The run's state (`PREPARING`, `RUNNING`, `STOPPING`, `STOPPED`, `ABORTED`, `FINISHED`); FINISHED for a run recorded before 3.19.0. */
  status?: string | null;
  /** Why it ended (`COMPLETED`, `CAP_REACHED`, `STOPPED_BY_USER`, …); null while it runs or for an older run. */
  endReason?: string | null;
  /** `ADMIN` or `CONSOLE`. */
  origin?: string | null;
  startedByAccountId?: number | null;
  /** The model of a one-model run; `modelNames` names every model of the run. */
  modelName?: string | null;
  modelNames?: string[] | null;
  /** What the run cost, everything included. */
  costInUSD?: number | null;
  maxCostInUSD?: number | null;
  estimatedCostInUSD?: number | null;
  totalCostInUSD?: number | null;
  /** The cost by part (`AgentEvalRunCosts`). */
  runCosts?: AgentEvalRunCosts | null;
  /** Case runs not run (cap, stop, abort), skipped (write cases on a stage that refuses them), judged without a verdict. */
  casesNotRun?: number;
  casesSkipped?: number;
  casesWithoutVerdict?: number;
  followUpOfEvalRunId?: number | null;
}

/** The quality figures of a period (`AgentQualitySummary`). */
export interface AgentQualitySummary {
  figures?: AgentQualityPeriodFigures | null;
  previousFigures?: AgentQualityPeriodFigures | null;
  /** Conversations marked as running although their last heartbeat is older than the limit, now. */
  stuckRunCount?: number | null;
  stuckAfterSeconds?: number;
  purposeRunCount?: number | null;
  finishedPurposeRunCount?: number | null;
  purposeFinishRate?: number | null;
  latestEvalRun?: AgentQualityEvalRunSummary | null;
  /** False: no rating of an answer is stored, so there is no count of negative ratings. */
  isSatisfactionCaptured?: boolean;
  thumbsDownCount?: number | null;
  unavailableParts?: string[] | null;
}

export interface AgentQualityRangeArg {
  from?: string;
  to?: string;
}

/** `GET {prefix}/summary`. */
export interface AgentQualitySummaryResponse {
  summary?: AgentQualitySummary | null;
}

/** One line of the failures of a period (`AgentQualityFailureGroup`). */
export interface AgentQualityFailureGroup {
  kind: AgentQualityFailureKind | string;
  toolName?: string | null;
  modelName?: string | null;
  errorCode?: string | null;
  count?: number;
  latestConversationId?: number | null;
  latestConversationTitle?: string | null;
  latestAt?: string | null;
}

/** `GET {prefix}/failures`. */
export interface AgentQualityFailuresResponse {
  rangeFrom?: string;
  rangeTo?: string;
  /** The groups (`AgentQualityFailureGroups`, an object set; read through `wireElementsOf`). */
  failures?: AdminWireSet<AgentQualityFailureGroup> | null;
  /** True: a read reached its row limit, the counts are a lower bound. */
  isTruncated?: boolean;
  /** The parts that could not be read (`toolCalls`, `errorRows`, `turnEnds`, `stuckRuns`). */
  unavailableParts?: string[] | null;
}

export interface AgentQualityEvalRunsArg {
  limit?: number;
  offset?: number;
}

/** `GET {prefix}/evalRuns`. */
export interface AgentQualityEvalRunsResponse {
  /** The runs (`AgentQualityEvalRunSummaries`, an object set; read through `wireElementsOf`). */
  evalRuns?: AdminWireSet<AgentQualityEvalRunSummary> | null;
}

export type AgentQualityEvalVerdict = "PASS" | "FAIL" | "ERROR" | "NOT_APPLICABLE" | "EXPECTED_FAIL" | "NO_VERDICT" | "NOT_RUN" | "SKIPPED";

/** One case of a recorded run (`AgentEvalSuiteCase`). */
export interface AgentQualityEvalCase {
  id?: number;
  agentEvalSuiteRunId?: number | null;
  caseId?: string | null;
  suiteName?: string | null;
  fixtureName?: string | null;
  modelName?: string | null;
  /** `call` (deterministic, single-shot) or `judge` (simulated owner and judge). */
  flavor?: string | null;
  aiConversationId?: number | null;
  verdict?: AgentQualityEvalVerdict | string | null;
  /** What went wrong, one finding per line. */
  findings?: string | null;
  wallSeconds?: number | null;
  agentSeconds?: number | null;
  ownerTurns?: number | null;
  modelCalls?: number | null;
  toolCalls?: number | null;
  costUsd?: number | null;
}

export interface AgentQualityEvalRunArg {
  evalRunId: number;
  /** Only cases with one of these verdicts; empty or absent = every case. */
  verdicts?: readonly string[];
  top?: number;
  skip?: number;
}

/** `GET {prefix}/evalRuns/{evalRunId}`. */
export interface AgentQualityEvalRunResponse {
  evalRun?: AgentQualityEvalRunSummary | null;
  cases?: AdminWireSet<AgentQualityEvalCase> | null;
  /** How many cases of the run match the verdict filter, over every page. */
  caseCount?: number;
}

/** `POST {prefix}/evalCases`: the turn a case is drafted from. */
export interface AgentQualityEvalCaseDraftArg {
  conversationId: number;
  /** The id of a message of the turn. */
  messageId?: number;
  /** Without `messageId`: the position of a message of the turn in the conversation. */
  messageIndex?: number;
}

/** The draft of an evaluation case (`AgentQualityEvalCaseDraft`). Nothing is written by the route. */
export interface AgentQualityEvalCaseDraft {
  caseId?: string;
  conversationId?: number | null;
  initiatorMessageIndex?: number | null;
  prompt?: string;
  agentSpaceId?: number | null;
  purposeName?: string | null;
  skillNames?: string[] | null;
  toolNames?: string[] | null;
  /** The case alone as JSON. */
  caseJson?: string;
  /** A fixture file with this one case as JSON. */
  fixtureJson?: string;
}

/** The answer of `POST {prefix}/evalCases`. */
export interface AgentQualityEvalCaseDraftResponse {
  evalCase?: AgentQualityEvalCaseDraft | null;
}
