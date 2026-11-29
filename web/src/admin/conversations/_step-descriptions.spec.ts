import { describe, expect, it } from "vitest";
import { mapAgentInspectTurn } from "./agent-inspect-mappers";
import type { AgentInspectDecision } from "./agent-inspect-types";
import { agentDecisionLine, describeAgentDecision, formatJsonForReading, withInspectStepLine, wordsOfIdentifier } from "./step-descriptions";

const translate = (text: string): string => text;

const decisionOf = (fields: Partial<AgentInspectDecision>): AgentInspectDecision =>
  ({
    site: null,
    siteLabel: null,
    subject: null,
    engine: null,
    engineLabel: null,
    mode: null,
    status: null,
    resultSummary: null,
    modelName: null,
    modelVersion: null,
    durationMs: null,
    confidence: null,
    probabilities: [],
    fallbackReason: null,
    skipReason: null,
    inputJson: null,
    isInputCut: false,
    questionsJson: null,
    isQuestionsCut: false,
    outputJson: null,
    isOutputCut: false,
    outcomeJson: null,
    isOutcomeCut: false,
    ...fields,
  }) as AgentInspectDecision;

const turnOf = (steps: unknown[]) => {
  const turn = mapAgentInspectTurn({ turnNumber: 3, startedAt: "2026-11-28 20:56:30", steps });
  if (turn === null) throw new Error("the turn did not map");
  return turn;
};

describe("wordsOfIdentifier", () => {
  it("writes a camel case id as words and leaves anything else alone", () => {
    expect(wordsOfIdentifier("skillPreload")).toBe("Skill preload");
    expect(wordsOfIdentifier("rule")).toBe("Rule");
    expect(wordsOfIdentifier("Rule · precondition")).toBe("Rule · precondition");
    expect(wordsOfIdentifier("TYPESAFE.JEV_1_13")).toBe("TYPESAFE.JEV_1_13");
  });
});

describe("formatJsonForReading", () => {
  it("sets a whole JSON text out over lines", () => {
    expect(formatJsonForReading('{"applied":true,"skills":["a"]}')).toBe('{\n  "applied": true,\n  "skills": [\n    "a"\n  ]\n}');
  });

  it("leaves a cut excerpt and a plain text as they are", () => {
    expect(formatJsonForReading('{"decidedBy":"jev","pick')).toBe('{"decidedBy":"jev","pick');
    expect(formatJsonForReading("no JSON at all")).toBe("no JSON at all");
  });
});

describe("describeAgentDecision", () => {
  it("words the site, what decided, the end and the result of a decision the server describes", () => {
    const words = describeAgentDecision(
      decisionOf({ site: "skillPreload", siteLabel: "Skill preload", engine: "decisionModel", status: "APPLIED", resultSummary: "preloaded Agent.Sandbox.Shell" }),
      translate,
    );
    expect(words).toEqual({ site: "Skill preload", engine: "decision model", status: "applied", statusTone: "success", summary: "preloaded Agent.Sandbox.Shell" });
    expect(agentDecisionLine(words)).toBe("Skill preload · decision model · applied: preloaded Agent.Sandbox.Shell");
  });

  it("prefers the server's own words for what decided and marks a fallback as a warning", () => {
    const words = describeAgentDecision(
      decisionOf({ site: "reasoningEffort", engine: "default", engineLabel: "Default (no answer)", status: "FALLBACK", fallbackReason: "transport" }),
      translate,
    );
    expect(words.site).toBe("Reasoning effort");
    expect(words.engine).toBe("Default (no answer)");
    expect(words.statusTone).toBe("warning");
    expect(agentDecisionLine(words)).toBe("Reasoning effort · Default (no answer) · fallback: transport");
  });

  it("keeps a status and an engine it does not know, and a decision without a result has no colon", () => {
    const words = describeAgentDecision(decisionOf({ site: "hostSite", engine: "jev", status: "HELD" }), translate);
    expect(agentDecisionLine(words)).toBe("Host site · Jev · HELD");
    expect(words.statusTone).toBe("neutral");
  });

  it("has no line for a decision that says nothing", () => {
    expect(agentDecisionLine(describeAgentDecision(decisionOf({}), translate))).toBeNull();
  });
});

describe("withInspectStepLine", () => {
  it("gives a decision step its words as the line of its row, also over the server's short line", () => {
    const turn = turnOf([
      {
        kind: "DECISION",
        stepId: "e88211",
        line: "Skill preload · applied",
        status: "APPLIED",
        decision: { site: "skillPreload", siteLabel: "Skill preload", engine: "decisionModel", engineLabel: "Decision model", status: "APPLIED", resultSummary: "preloaded Agent.Sandbox.Shell" },
      },
    ]);
    expect(withInspectStepLine(turn.steps[0], translate).line).toBe("Skill preload · Decision model · applied: preloaded Agent.Sandbox.Shell");
  });

  it("words a decision the server sends only as its stored event", () => {
    const turn = turnOf([{ kind: "DECISION", eventKind: "decision", eventSite: "skillPreload", eventPayloadExcerpt: '{"decidedBy":"jev","applied":true,"pickedSkillNa' }]);
    // What decided reads as the contract's mapper names it from the stored stamp.
    expect(withInspectStepLine(turn.steps[0], translate).line).toMatch(/^Skill preload · jev · applied$/i);
  });

  it("gives a signal without a line its name in words and the start of its text, and leaves other steps as they are", () => {
    const turn = turnOf([
      { kind: "SIGNAL", signalSource: "plan", signalText: "[SIGNAL:plan]  the plan\nchanged" },
      { kind: "TOOL_CALL", messageId: 7, toolName: "shell", line: "Counted the bytes" },
    ]);
    expect(withInspectStepLine(turn.steps[0], translate).line).toBe("Task plan: [SIGNAL:plan] the plan changed");
    expect(withInspectStepLine(turn.steps[1], translate)).toBe(turn.steps[1]);
  });

  it("names a known decision site by its stable words and passes them through the label translation", () => {
    const turn = turnOf([{ kind: "DECISION", decision: { site: "skillPreload", siteLabel: "skillPreload", engine: "rule", status: "APPLIED" } }]);
    const line = withInspectStepLine(turn.steps[0], translate, (text) => `<${text}>`).line ?? "";
    expect(line.startsWith("<")).toBe(true);
  });
});

describe("the id of a step", () => {
  it("is the server's when it sends one", () => {
    expect(turnOf([{ kind: "TOOL_CALL", stepId: "m168713.call", messageId: 168713, toolName: "shell" }]).steps[0].stepId).toBe("m168713.call");
  });

  it("is the step's key within its turn for a server that sends none, so two turns never share an id", () => {
    const first = mapAgentInspectTurn({ turnNumber: 1, steps: [{ kind: "DECISION", eventSite: "skillPreload" }] });
    const second = mapAgentInspectTurn({ turnNumber: 2, steps: [{ kind: "DECISION", eventSite: "skillPreload" }] });
    expect(first?.steps[0].stepId).toBe("t1.event:DECISION:0");
    expect(second?.steps[0].stepId).toBe("t2.event:DECISION:0");
  });

  it("names the context of a model call by the message the server names, else by the call's own message", () => {
    const turn = turnOf([
      { kind: "MODEL_CALL", messageId: 11, modelCall: { modelName: "MODEL", contextMessageId: 12 } },
      { kind: "MODEL_CALL", messageId: 13, modelCall: { modelName: "MODEL" } },
      { kind: "TOOL_CALL", messageId: 14, toolName: "shell" },
    ]);
    expect(turn.steps.map((step) => step.contextMessageId)).toEqual([12, 13, null]);
  });
});
