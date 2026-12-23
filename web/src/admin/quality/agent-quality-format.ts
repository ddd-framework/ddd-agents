import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { Ban, CircleCheck, CircleDashed, CircleHelp, CircleMinus, CircleX, Clock, Flag, Hand, Hourglass, type LucideIcon, Repeat, ServerCrash, ShieldX, SkipForward, TextCursorInput, TriangleAlert, Wrench } from "lucide-react";
import { type AdminWireSet, wireElementsOf, wireNumberOf } from "../wire/admin-wire";
import { AGENT_QUALITY_FAILURE_KINDS, type AgentQualityEvalRunSummary, type AgentQualityEvalVerdict, type AgentQualityFailureGroup, type AgentQualityFailureKind, type AgentQualityPeriodFigures } from "./agent-quality-types";

/** How a failure kind shows: its name, what it means, its icon. */
export interface AgentQualityFailureKindDefinition {
  label: string;
  description: string;
  icon: LucideIcon;
}

export const AGENT_QUALITY_FAILURE_KIND_DEFINITIONS: Readonly<Record<AgentQualityFailureKind, AgentQualityFailureKindDefinition>> = {
  TOOL_TIMEOUT: { label: m("Tool timeout", { context: "agent-failure-kind" }), description: m("A tool ran into its execution time limit.", { context: "agent-failure-kind" }), icon: Clock },
  INVALID_ARGUMENTS: { label: m("Invalid arguments", { context: "agent-failure-kind" }), description: m("A tool refused the arguments the model sent.", { context: "agent-failure-kind" }), icon: TextCursorInput },
  REFUSED_BY_GATE: { label: m("Refused by a gate", { context: "agent-failure-kind" }), description: m("A right, a mandate or a confirmation refused the call before the tool ran.", { context: "agent-failure-kind" }), icon: ShieldX },
  MODEL_ERROR: { label: m("Model error", { context: "agent-failure-kind" }), description: m("The model call failed at the provider.", { context: "agent-failure-kind" }), icon: ServerCrash },
  RUN_STUCK: { label: m("Run stuck", { context: "agent-failure-kind" }), description: m("A conversation is still marked as running long after its last heartbeat.", { context: "agent-failure-kind" }), icon: Hourglass },
  TURN_GAVE_UP: { label: m("Turn given up", { context: "agent-failure-kind" }), description: m("A turn ended because the agent gave up.", { context: "agent-failure-kind" }), icon: Hand },
  TURN_FAILED: { label: m("Turn failed", { context: "agent-failure-kind" }), description: m("A turn ended as failed.", { context: "agent-failure-kind" }), icon: CircleX },
  TURN_EXPIRED: { label: m("Turn expired", { context: "agent-failure-kind" }), description: m("A turn was never answered and expired.", { context: "agent-failure-kind" }), icon: CircleDashed },
  RUN_ERROR: { label: m("Run error", { context: "agent-failure-kind" }), description: m("The run stopped on a stored error: a budget, a scope, a step limit.", { context: "agent-failure-kind" }), icon: TriangleAlert },
  REPEATED_CALL: { label: m("Repeated call", { context: "agent-failure-kind" }), description: m("The loop refused or aborted a call the model repeated.", { context: "agent-failure-kind" }), icon: Repeat },
  TOOL_ERROR: { label: m("Tool error", { context: "agent-failure-kind" }), description: m("A tool failed for another reason: an exception, an external service, a write without effect.", { context: "agent-failure-kind" }), icon: Wrench },
};

/** Whether a kind is one the package names. */
export const isKnownAgentQualityFailureKind = (kind: string): kind is AgentQualityFailureKind => AGENT_QUALITY_FAILURE_KINDS.includes(kind as AgentQualityFailureKind);

/** The failures of one kind, as the table lists them under one heading. */
export interface AgentQualityFailureKindSection {
  kind: string;
  /** The occurrences of the kind over all of its lines. */
  count: number;
  groups: AgentQualityFailureGroup[];
}

/**
 * The failure lines by kind: the kind with the most occurrences first (equal counts in the order of
 * `AGENT_QUALITY_FAILURE_KINDS`, unknown kinds last by name); inside a kind the lines keep the order they came in
 * (the most frequent first).
 */
export const groupAgentQualityFailuresByKind = (failures: AdminWireSet<AgentQualityFailureGroup> | null | undefined): AgentQualityFailureKindSection[] => {
  const sections = new Map<string, AgentQualityFailureKindSection>();
  for (const group of wireElementsOf(failures)) {
    const kind = String(group.kind ?? "");
    const section = sections.get(kind) ?? { kind, count: 0, groups: [] };
    section.count += Math.max(0, wireNumberOf(group.count) ?? 0);
    section.groups.push(group);
    sections.set(kind, section);
  }
  const positionOf = (kind: string): number => {
    const position = AGENT_QUALITY_FAILURE_KINDS.indexOf(kind as AgentQualityFailureKind);
    return position < 0 ? AGENT_QUALITY_FAILURE_KINDS.length : position;
  };
  return [...sections.values()].sort((first, second) => second.count - first.count || positionOf(first.kind) - positionOf(second.kind) || first.kind.localeCompare(second.kind));
};

/** What a failure line happened with: its tool, else its model, with the error code beside it; null when it names none. */
export const agentQualityFailureSubjectOf = (group: Pick<AgentQualityFailureGroup, "toolName" | "modelName" | "errorCode">): { name: string | null; errorCode: string | null } => {
  const textOf = (value: string | null | undefined): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);
  return { name: textOf(group.toolName) ?? textOf(group.modelName), errorCode: textOf(group.errorCode) };
};

/** The turns of a period that ended without an answer: aborted (failed, given up, cancelled) and expired; null when neither was read. */
export const abortedAndExpiredTurnCountOf = (figures: AgentQualityPeriodFigures | null | undefined): number | null => {
  const aborted = wireNumberOf(figures?.abortedTurnCount);
  const expired = wireNumberOf(figures?.expiredTurnCount);
  return aborted === null && expired === null ? null : (aborted ?? 0) + (expired ?? 0);
};

/** `current - previous`; null when one of them is missing. */
export const qualityFigureChangeOf = (current: number | null | undefined, previous: number | null | undefined): number | null =>
  typeof current === "number" && typeof previous === "number" ? current - previous : null;

/** The verdict of an evaluation case. */
export const AGENT_QUALITY_EVAL_VERDICT = defineStatusMap<AgentQualityEvalVerdict>(
  {
    PASS: { label: m("Passed", { context: "agent-eval-verdict" }), tone: "success", icon: CircleCheck },
    FAIL: { label: m("Failed", { context: "agent-eval-verdict" }), tone: "danger", icon: CircleX },
    ERROR: { label: m("Error", { context: "agent-eval-verdict" }), tone: "danger", icon: TriangleAlert, description: m("The case did not finish: an exception, a timeout, no result", { context: "agent-eval-verdict" }) },
    NOT_APPLICABLE: { label: m("Not applicable", { context: "agent-eval-verdict" }), tone: "neutral", icon: CircleMinus, description: m("The case did not apply to its space", { context: "agent-eval-verdict" }) },
    EXPECTED_FAIL: { label: m("Fails by design", { context: "agent-eval-verdict" }), tone: "neutral", icon: Flag, description: m("The case is marked as failing by design", { context: "agent-eval-verdict" }) },
    NO_VERDICT: { label: m("No verdict", { context: "agent-eval-verdict" }), tone: "danger", icon: CircleHelp, description: m("The judge gave no verdict: counted, not passed", { context: "agent-eval-verdict" }) },
    NOT_RUN: { label: m("Not run", { context: "agent-eval-verdict" }), tone: "neutral", icon: CircleDashed, description: m("Not started or not finished because of the cap, a stop or an abort: not counted", { context: "agent-eval-verdict" }) },
    SKIPPED: { label: m("Skipped", { context: "agent-eval-verdict" }), tone: "neutral", icon: SkipForward, description: m("Not allowed here, such as a case that writes on a production stage: not counted", { context: "agent-eval-verdict" }) },
  },
  { context: "agent-eval-verdict" },
);

/** The verdict filter of a run's cases: which verdicts each choice asks for (none = every case). */
export const AGENT_QUALITY_EVAL_VERDICT_FILTERS = {
  all: [],
  failed: ["FAIL", "ERROR", "NO_VERDICT"],
  passed: ["PASS"],
  notJudged: ["NOT_APPLICABLE", "EXPECTED_FAIL", "NOT_RUN", "SKIPPED"],
} as const satisfies Record<string, readonly AgentQualityEvalVerdict[]>;

export type AgentQualityEvalVerdictFilter = keyof typeof AGENT_QUALITY_EVAL_VERDICT_FILTERS;

/** The models of a run: its `modelNames`, else the ones its options name (`models`, `model`, `aiModelName`), in order and without repeats; empty when it names none. */
export const evalRunModelNamesOf = (run: Pick<AgentQualityEvalRunSummary, "runOptionsJson" | "modelNames"> | null | undefined): string[] => {
  const named = (run?.modelNames ?? []).filter((modelName): modelName is string => typeof modelName === "string" && modelName.trim() !== "").map((modelName) => modelName.trim());
  if (named.length > 0) return [...new Set(named)];
  if (typeof run?.runOptionsJson !== "string" || run.runOptionsJson.trim() === "") return [];
  let options: unknown;
  try {
    options = JSON.parse(run.runOptionsJson);
  } catch {
    // options that are no JSON name no model
    return [];
  }
  if (options === null || typeof options !== "object") return [];
  const names: string[] = [];
  for (const key of ["models", "model", "aiModelName", "modelName"]) {
    const value = (options as Record<string, unknown>)[key];
    const candidates = Array.isArray(value) ? value : typeof value === "string" ? value.split(",") : [];
    for (const candidate of candidates) {
      if (typeof candidate === "string" && candidate.trim() !== "" && !names.includes(candidate.trim())) names.push(candidate.trim());
    }
  }
  return names;
};

/** Seconds as a short duration (`48 s`, `3 min 20 s`, `1 h 4 min`). */
export const formatQualityDuration = (seconds: number | null | undefined): string => {
  if (seconds === null || seconds === undefined || !Number.isFinite(seconds) || seconds < 0) return "–";
  const whole = Math.round(seconds);
  if (whole < 60) return `${whole} s`;
  // a zero remainder is left out ("5 min", not "5 min 0 s")
  if (whole < 3600) return whole % 60 === 0 ? `${whole / 60} min` : `${Math.floor(whole / 60)} min ${whole % 60} s`;
  const minutes = Math.floor((whole % 3600) / 60);
  return minutes === 0 ? `${Math.floor(whole / 3600)} h` : `${Math.floor(whole / 3600)} h ${minutes} min`;
};

/** The name of the file a drafted case is saved as (`eval-case-<case id>.json`), safe for a file system. */
export const evalCaseFileNameOf = (caseId: string | null | undefined, kind: "case" | "fixture"): string => {
  const safeId = (caseId ?? "").replace(/[^A-Za-z0-9._-]+/g, "-").replace(/^-+|-+$/g, "");
  return `${kind === "fixture" ? "eval-fixture" : "eval-case"}${safeId !== "" ? `-${safeId}` : ""}.json`;
};

/** The icon of a kind the package does not name. */
export const UNKNOWN_FAILURE_KIND_ICON: LucideIcon = Ban;
