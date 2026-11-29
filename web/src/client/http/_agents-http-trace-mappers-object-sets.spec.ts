import { describe, expect, test } from "vitest";
import { mapAgentInspectTrace } from "../../admin/conversations/agent-inspect-mappers";
import { mapWireTurnTraces } from "./agents-http-trace-mappers";
import type { WireTurnTracesResponse } from "./agents-http-trace-wire";

/** `AgentTurnTraces` and the lists of its turns are object sets: each list arrives as `{ elements: [...] }`. */
const wireTraceOfObjectSets = {
  aiConversationId: 7,
  detailLevel: "STEPS",
  totalTurnCount: 2,
  firstTurnNumber: 2,
  lastTurnNumber: 2,
  hasOlderTurns: true,
  elements: [
    {
      turnNumber: 2,
      steps: { elements: [{ kind: "TOOL_CALL", stepId: "m5.call", entityReferences: { elements: [{ argumentName: "worldId", id: 3 }] } }] },
      answerMessages: { elements: [] },
      queuedMessages: { elements: [] },
    },
  ],
};

describe("the trace read as object sets", () => {
  test("the chat binding reads the turns from the elements of the set, also inside a response DTO", () => {
    const traces = mapWireTurnTraces({ trace: wireTraceOfObjectSets } as unknown as WireTurnTracesResponse);
    expect(traces.conversationId).toBe(7);
    expect(traces.totalTurnCount).toBe(2);
    expect(traces.hasOlderTurns).toBe(true);
    expect(traces.turns.map((turn) => turn.turnNumber)).toEqual([2]);
    expect(traces.turns[0].steps.map((step) => step.kind)).toEqual(["TOOL_CALL"]);
  });

  test("the admin binding reads the same answer", () => {
    const trace = mapAgentInspectTrace({ trace: wireTraceOfObjectSets });
    expect(trace.turns.map((turn) => turn.turnNumber)).toEqual([2]);
    expect(trace.firstTurnNumber).toBe(2);
  });

  test("an empty set is an empty trace", () => {
    const traces = mapWireTurnTraces({ trace: { totalTurnCount: 0, elements: [] } } as unknown as WireTurnTracesResponse);
    expect(traces.turns).toEqual([]);
    expect(traces.totalTurnCount).toBe(0);
  });
});
