import { describe, expect, test } from "vitest";
import { mapAgentInspectTurn } from "../../admin/conversations/agent-inspect-mappers";
import { mapWireTraceStep, mapWireTurnTrace } from "./agents-http-trace-mappers";
import type { WireTraceStep, WireTurnTrace } from "./agents-http-trace-wire";

/**
 * The fields the trace added for refused control calls, queued owner messages, the widgets under an answer and the
 * background jobs: each is mapped, a value outside a vocabulary is tolerated, and a server that sends none reads as
 * null, false or an empty list.
 */
describe("trace mappers: refusals, queued messages, answer widgets, background jobs", () => {
  test("a refused wait reads as REFUSED with its reason and stored status", () => {
    const step = mapWireTraceStep(
      { kind: "TOOL_CALL", stepId: "m7.call", status: "REFUSED", storedStatus: "FAILED", refusalReason: "turnAnswersOwner", toolName: "wait_for_sub_agents" },
      0,
    );
    expect(step?.status).toBe("REFUSED");
    expect(step?.storedStatus).toBe("FAILED");
    expect(step?.refusalReason).toBe("turnAnswersOwner");
    expect(mapWireTraceStep({ kind: "TOOL_CALL", status: "REFUSED", refusalReason: "somethingNew" }, 0)?.refusalReason).toBe("other");
    expect(mapWireTraceStep({ kind: "TOOL_CALL" }, 0)?.refusalReason).toBeNull();
  });

  test("a background job step carries its operation and its stable key; a sub-agent its task kind", () => {
    const jobStep = mapWireTraceStep(
      { kind: "TOOL_CALL", stepId: "m41.call", toolName: "countRows", backgroundOperationName: "executeTool", backgroundJobKey: "executeTool:countRows" },
      0,
    );
    expect(jobStep?.backgroundOperationName).toBe("executeTool");
    expect(jobStep?.backgroundJobKey).toBe("executeTool:countRows");
    const wireSubAgentStep: WireTraceStep = {
      kind: "SUB_AGENT",
      subAgent: {
        label: "Count",
        taskKind: "toolRun",
        toolName: "countRows",
        operationName: "executeTool",
        backgroundJobKey: "executeTool:countRows",
        verdictText: "12 worlds",
        resultText: "12 worlds",
        runs: [{ runNumber: 1, status: "COMPLETED", resultText: "12 worlds", isToolResponse: true, isError: false }],
      },
    };
    const subAgent = mapWireTraceStep(wireSubAgentStep, 0)?.subAgent;
    expect(subAgent?.taskKind).toBe("toolRun");
    expect(subAgent?.backgroundJobKey).toBe("executeTool:countRows");
    expect(subAgent?.verdictText).toBe("12 worlds");
    expect(subAgent?.runs[0]?.isToolResponse).toBe(true);
    expect(subAgent?.runs[0]?.isError).toBe(false);
    expect(mapWireTraceStep({ kind: "SUB_AGENT", subAgent: { taskKind: "unknown" } }, 0)?.subAgent?.taskKind).toBeNull();
  });

  test("the signal tag stands apart from the source", () => {
    const signal = mapWireTraceStep({ kind: "SIGNAL", signalSource: "plan", signalKind: "plan", signalTag: "plan", signalText: "[SIGNAL:plan] Start" }, 0)?.signal;
    expect(signal?.tag).toBe("plan");
    expect(signal?.source).toBe("plan");
    expect(mapWireTraceStep({ kind: "SIGNAL", signalSource: "MID_TURN_OWNER_INBOUND", signalText: "The owner wrote" }, 0)?.signal?.tag).toBeNull();
  });

  test("a turn carries its queued owner messages and an answer its widgets", () => {
    const wireTurn: WireTurnTrace = {
      turnNumber: 2,
      isStartedForQueuedOwnerMessage: true,
      startedBySignalMessageId: 20,
      queuedMessages: [{ messageId: 12, messageIndex: 1, text: "and the campaigns too", isQueuedDuringRun: true, arrivedDuringTurnNumber: 1, handledInTurnNumber: 2, foldSignalMessageId: 20 }],
      answerMessages: {
        elements: [
          { messageId: 15, text: "Here it is", widgets: [{ type: "RideCard", title: "Morning ride", messageId: 15, stepId: "m15.widget0", payloadJson: null }] },
        ],
      },
    };
    const turn = mapWireTurnTrace(wireTurn);
    expect(turn.isStartedForQueuedOwnerMessage).toBe(true);
    expect(turn.startedBySignalMessageId).toBe(20);
    expect(turn.queuedMessages).toHaveLength(1);
    expect(turn.queuedMessages?.[0]).toMatchObject({ messageId: 12, isQueuedDuringRun: true, arrivedDuringTurnNumber: 1, handledInTurnNumber: 2, foldSignalMessageId: 20 });
    expect(turn.answerMessages[0]?.widgets).toEqual([
      expect.objectContaining({ type: "RideCard", title: "Morning ride", messageId: 15, stepId: "m15.widget0", payloadJson: null }),
    ]);
    // the admin turn keeps the fields
    expect(mapAgentInspectTurn(wireTurn)?.queuedMessages).toHaveLength(1);

    const bareTurn = mapWireTurnTrace({ turnNumber: 1, answerMessages: [{ messageId: 3, text: "Hi" }] });
    expect(bareTurn.queuedMessages).toEqual([]);
    expect(bareTurn.isStartedForQueuedOwnerMessage).toBe(false);
    expect(bareTurn.answerMessages[0]?.widgets).toEqual([]);
    expect(bareTurn.answerMessages[0]?.isQueuedDuringRun).toBe(false);
  });
});
