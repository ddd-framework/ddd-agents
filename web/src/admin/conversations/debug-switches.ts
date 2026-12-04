import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import type { TraceTurnTotals } from "../../chat/trace/trace-types";
import type { AgentInspectStep } from "./agent-inspect-types";

// The switches of the debug bar of a conversation: what the debug view shows of every turn. Pure (no React), so what a
// switch leaves out is covered by tests. The view filters and strips the steps before it hands them to the chat's
// step blocks; nothing is read again from the server.

/** The switches, in the order of the bar. */
export const AGENT_INSPECT_DEBUG_SWITCH_NAMES = [
  "skills",
  "toolCalls",
  "argumentsAndResults",
  "modelAndEffort",
  "tokensAndCosts",
  "times",
  "compaction",
  "subAgents",
  "widgets",
  "signalsAndDecisions",
] as const;

export type AgentInspectDebugSwitchName = (typeof AGENT_INSPECT_DEBUG_SWITCH_NAMES)[number];

/** Which switch is on. */
export type AgentInspectDebugSwitches = Readonly<Record<AgentInspectDebugSwitchName, boolean>>;

/** Every switch on except the signals and decisions (they are many and quiet: the reader turns them on when needed). */
export const AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS: AgentInspectDebugSwitches = {
  skills: true,
  toolCalls: true,
  argumentsAndResults: true,
  modelAndEffort: true,
  tokensAndCosts: true,
  times: true,
  compaction: true,
  subAgents: true,
  widgets: true,
  signalsAndDecisions: false,
};

export const AGENT_INSPECT_DEBUG_SWITCH_CONTEXT = "agent-debug-switch";

/** The words of the switches. */
export const AGENT_INSPECT_DEBUG_SWITCH_LABELS: Readonly<Record<AgentInspectDebugSwitchName, string>> = {
  skills: m("Skills", { context: "agent-debug-switch" }),
  toolCalls: m("Tool calls", { context: "agent-debug-switch" }),
  argumentsAndResults: m("Arguments + results", { context: "agent-debug-switch" }),
  modelAndEffort: m("Model + effort", { context: "agent-debug-switch" }),
  tokensAndCosts: m("Tokens + costs", { context: "agent-debug-switch" }),
  times: m("Times", { context: "agent-debug-switch" }),
  compaction: m("Compaction", { context: "agent-debug-switch" }),
  subAgents: m("Sub-agents", { context: "agent-debug-switch" }),
  widgets: m("Widgets", { context: "agent-debug-switch" }),
  signalsAndDecisions: m("Signals + decisions", { context: "agent-debug-switch" }),
};

/**
 * The switches as a stored text keeps them: the names of the switches that differ from the defaults, each with `+`
 * (on) or `-` (off), comma-separated (`-times,+signalsAndDecisions`); `""` = the defaults.
 */
export const writeAgentInspectDebugSwitches = (switches: AgentInspectDebugSwitches): string =>
  AGENT_INSPECT_DEBUG_SWITCH_NAMES.filter((name) => switches[name] !== AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS[name])
    .map((name) => `${switches[name] ? "+" : "-"}${name}`)
    .join(",");

/** The switches a stored text names (`writeAgentInspectDebugSwitches`); an unknown or broken part is ignored. */
export const readAgentInspectDebugSwitches = (text: string | null | undefined): AgentInspectDebugSwitches => {
  const switches: Record<AgentInspectDebugSwitchName, boolean> = { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS };
  for (const part of (text ?? "").split(",")) {
    const trimmedPart = part.trim();
    const name = trimmedPart.slice(1) as AgentInspectDebugSwitchName;
    if ((trimmedPart.startsWith("+") || trimmedPart.startsWith("-")) && AGENT_INSPECT_DEBUG_SWITCH_NAMES.includes(name)) {
      switches[name] = trimmedPart.startsWith("+");
    }
  }
  return switches;
};

/** The step kinds each switch leaves out when it is off. */
const STEP_KINDS_OF_SWITCH: Readonly<Partial<Record<AgentInspectDebugSwitchName, readonly string[]>>> = {
  skills: ["SKILL_LOAD"],
  toolCalls: ["TOOL_CALL"],
  modelAndEffort: ["MODEL_CALL", "THINKING"],
  compaction: ["COMPACTION"],
  subAgents: ["SUB_AGENT"],
  widgets: ["WIDGET"],
  signalsAndDecisions: ["SIGNAL", "DECISION"],
};

/**
 * The steps of a turn as the switches show them: the kinds of a switch that is off are left out, and the facts of a
 * switch that is off are taken off the steps that stay (arguments and results, tokens and costs, durations, the
 * loaded skills). A step the reader opened by a link stays, whatever the switches say (`keptStepId`).
 */
export const applyAgentInspectDebugSwitches = <TStep extends AgentInspectStep>(
  steps: readonly TStep[],
  switches: AgentInspectDebugSwitches,
  keptStepId: string | null = null,
): TStep[] => {
  const hiddenKinds = new Set<string>();
  for (const name of AGENT_INSPECT_DEBUG_SWITCH_NAMES) {
    if (!switches[name]) for (const kind of STEP_KINDS_OF_SWITCH[name] ?? []) hiddenKinds.add(kind);
  }
  return steps
    .filter((step) => !hiddenKinds.has(step.kind) || (keptStepId !== null && step.stepId === keptStepId))
    .map((step) => {
      let shownStep: TStep = step;
      if (!switches.argumentsAndResults && (step.argumentsJson !== null || step.result !== null)) {
        shownStep = { ...shownStep, argumentsJson: null, isArgumentsCut: false, result: null, isResultCut: false };
      }
      if (!switches.tokensAndCosts && step.modelCall !== null) {
        shownStep = {
          ...shownStep,
          modelCall: { ...step.modelCall, inputTokens: null, outputTokens: null, cachedInputTokens: null, cachePercent: null, costInUsd: null, reasoningTokens: null },
          executionCostInUsd: null,
        };
      } else if (!switches.tokensAndCosts && step.executionCostInUsd !== null) {
        shownStep = { ...shownStep, executionCostInUsd: null };
      }
      if (!switches.times && step.durationMs !== null) shownStep = { ...shownStep, durationMs: null };
      if (!switches.skills && (step.loadedSkills !== null || step.loadedSkillNames.length > 0)) {
        shownStep = { ...shownStep, loadedSkills: null, loadedSkillNames: [] };
      }
      return shownStep;
    });
};

/** The totals of a turn as the switches show them: tokens and costs, and the duration, only while their switch is on. */
export const applyAgentInspectDebugSwitchesToTotals = <TTotals extends TraceTurnTotals>(totals: TTotals, switches: AgentInspectDebugSwitches): TTotals => {
  let shownTotals: TTotals = totals;
  if (!switches.tokensAndCosts) {
    shownTotals = { ...shownTotals, inputTokens: null, outputTokens: null, cachedInputTokens: null, cachePercent: null, costInUsd: null, newestModelCallInputTokens: null };
  }
  if (!switches.times) shownTotals = { ...shownTotals, durationMs: null };
  if (!switches.modelAndEffort) shownTotals = { ...shownTotals, modelName: null, effort: null };
  return shownTotals;
};
