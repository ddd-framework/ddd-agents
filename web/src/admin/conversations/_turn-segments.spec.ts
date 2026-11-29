import type { AgentInspectMessage, AgentInspectStep } from "./agent-inspect-types";
import { readAgentInspectTurnAnswers, splitAgentInspectTurnAtInterimTexts, splitAgentInspectWidgetFences } from "./turn-segments";

const stepOf = (key: string, messageId: number | null = null, assistantText: string | null = null): AgentInspectStep =>
  ({ key, kind: assistantText === null ? "TOOL_CALL" : "THINKING", messageId, assistantText }) as unknown as AgentInspectStep;

const messageOf = (messageId: number, isInterim: boolean): AgentInspectMessage => ({ messageId, isInterim, text: `text ${messageId}` }) as unknown as AgentInspectMessage;

describe("the stretches of a turn", () => {
  it("is one stretch for a turn without an interim text, also without steps", () => {
    const steps = [stepOf("a"), stepOf("b")];
    expect(splitAgentInspectTurnAtInterimTexts(steps)).toEqual([{ key: "start", interimStep: null, steps }]);
    expect(splitAgentInspectTurnAtInterimTexts([])).toEqual([{ key: "start", interimStep: null, steps: [] }]);
  });

  it("starts a new stretch at each step that carries an interim text, the step first", () => {
    const interimStep = stepOf("model-2", 42, "I look at each state.");
    const segments = splitAgentInspectTurnAtInterimTexts([stepOf("preload"), interimStep, stepOf("search"), stepOf("read")]);
    expect(segments.map((segment) => segment.steps.map((step) => step.key))).toEqual([["preload"], ["model-2", "search", "read"]]);
    expect(segments[0].interimStep).toBeNull();
    expect(segments[1].interimStep).toBe(interimStep);
    expect(segments[1].key).toBe("interim:model-2");
  });

  it("has no empty stretch before a turn that starts with an interim text", () => {
    const segments = splitAgentInspectTurnAtInterimTexts([stepOf("model-1", 40, "First."), stepOf("tool"), stepOf("model-2", 44, "Then.")]);
    expect(segments.map((segment) => segment.steps.map((step) => step.key))).toEqual([["model-1", "tool"], ["model-2"]]);
  });
});

describe("the answers below the steps of a turn", () => {
  it("leaves out an interim text a step of the turn carries", () => {
    const answers = readAgentInspectTurnAnswers({ answerMessages: [messageOf(42, true), messageOf(46, false)], steps: [stepOf("model", 42, "I look.")] });
    expect(answers.map((message) => message.messageId)).toEqual([46]);
  });

  it("keeps an interim text no step carries, and every answer", () => {
    const answers = readAgentInspectTurnAnswers({ answerMessages: [messageOf(42, true), messageOf(46, false)], steps: [stepOf("tool", 43)] });
    expect(answers.map((message) => message.messageId)).toEqual([42, 46]);
  });
});

describe("the widget blocks of an answer", () => {
  it("takes the blocks out of the text and reads their type and title", () => {
    const text = 'Here are the three.\n\n```widget\n{"type":"ComposedView","title":"The three newest campaigns","view":{}}\n```\n\nAnything else?';
    const { text: shownText, fences } = splitAgentInspectWidgetFences(text);
    expect(shownText).toBe("Here are the three.\n\nAnything else?");
    expect(fences).toEqual([{ type: "ComposedView", title: "The three newest campaigns", json: '{"type":"ComposedView","title":"The three newest campaigns","view":{}}' }]);
  });

  it("takes a broken block out too and leaves a text without blocks as it is", () => {
    expect(splitAgentInspectWidgetFences("A\n``` widget\n{broken\n```").fences).toEqual([{ type: null, title: null, json: "{broken" }]);
    expect(splitAgentInspectWidgetFences("plain ```ts\ncode\n``` text")).toEqual({ text: "plain ```ts\ncode\n``` text", fences: [] });
  });
});
