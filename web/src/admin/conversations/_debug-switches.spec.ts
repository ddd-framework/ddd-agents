import type { AgentInspectStep } from "./agent-inspect-types";
import {
  AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS,
  applyAgentInspectDebugSwitches,
  applyAgentInspectDebugSwitchesToTotals,
  readAgentInspectDebugSwitches,
  writeAgentInspectDebugSwitches,
} from "./debug-switches";

const stepOf = (stepId: string, kind: string, fields: Record<string, unknown> = {}): AgentInspectStep =>
  ({
    stepId,
    key: stepId,
    kind,
    argumentsJson: null,
    result: null,
    modelCall: null,
    executionCostInUsd: null,
    durationMs: null,
    loadedSkills: null,
    loadedSkillNames: [],
    ...fields,
  }) as unknown as AgentInspectStep;

describe("the stored switches", () => {
  it("keeps only what differs from the defaults and reads it back", () => {
    const switches = { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, times: false, signalsAndDecisions: true };
    expect(writeAgentInspectDebugSwitches(switches)).toBe("-times,+signalsAndDecisions");
    expect(readAgentInspectDebugSwitches("-times,+signalsAndDecisions")).toEqual(switches);
    expect(writeAgentInspectDebugSwitches(AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS)).toBe("");
  });

  it("ignores unknown and broken parts", () => {
    expect(readAgentInspectDebugSwitches("-nothing,times,+,  -skills ")).toEqual({ ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, skills: false });
    expect(readAgentInspectDebugSwitches(null)).toEqual(AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS);
  });
});

describe("the steps the switches show", () => {
  const steps = [
    stepOf("model", "MODEL_CALL", { modelCall: { inputTokens: 10, outputTokens: 2, costInUsd: 0.1 }, durationMs: 900 }),
    stepOf("tool", "TOOL_CALL", { argumentsJson: "{}", result: "ok", durationMs: 40 }),
    stepOf("signal", "SIGNAL"),
    stepOf("decision", "DECISION"),
  ];

  it("leaves out signals and decisions by default and keeps the rest whole", () => {
    const shown = applyAgentInspectDebugSwitches(steps, AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS);
    expect(shown.map((step) => step.stepId)).toEqual(["model", "tool"]);
    expect(shown[1]).toBe(steps[1]);
  });

  it("takes the facts of a switch that is off off the steps that stay", () => {
    const shown = applyAgentInspectDebugSwitches(steps, { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, argumentsAndResults: false, tokensAndCosts: false, times: false });
    expect(shown[0].modelCall?.inputTokens).toBeNull();
    expect(shown[0].modelCall?.costInUsd).toBeNull();
    expect(shown[0].durationMs).toBeNull();
    expect(shown[1].argumentsJson).toBeNull();
    expect(shown[1].result).toBeNull();
  });

  it("keeps a step a link names whatever its switch says", () => {
    const shown = applyAgentInspectDebugSwitches(steps, { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, toolCalls: false }, "signal");
    expect(shown.map((step) => step.stepId)).toEqual(["model", "signal"]);
  });

  it("drops tokens, costs, the duration and the model from the totals with their switches", () => {
    const totals = { inputTokens: 5, outputTokens: 1, cachedInputTokens: 0, cachePercent: 0, costInUsd: 0.2, durationMs: 1000, modelName: "OPENAI.GPT6_LUNA", effort: "low" };
    const shown = applyAgentInspectDebugSwitchesToTotals(totals as never, { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, tokensAndCosts: false, modelAndEffort: false }) as typeof totals;
    expect(shown.costInUsd).toBeNull();
    expect(shown.inputTokens).toBeNull();
    expect(shown.modelName).toBeNull();
    expect(shown.durationMs).toBe(1000);
  });

  it("drops the context of the last model call with the tokens and keeps the model call count", () => {
    const totals = { inputTokens: 250000, outputTokens: 520, cachePercent: 85, modelCallCount: 10, newestModelCallInputTokens: 25949 };
    const hidden = applyAgentInspectDebugSwitchesToTotals(totals, { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, tokensAndCosts: false });
    expect(hidden.newestModelCallInputTokens).toBeNull();
    expect(hidden.inputTokens).toBeNull();
    expect(hidden.modelCallCount).toBe(10);
    const shown = applyAgentInspectDebugSwitchesToTotals(totals, { ...AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS, tokensAndCosts: true });
    expect(shown.newestModelCallInputTokens).toBe(25949);
  });
});
