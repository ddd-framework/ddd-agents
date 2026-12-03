import { describe, expect, it } from "vitest";
import { mapWireTraceStep } from "../../client/http/agents-http-trace-mappers";
import { readTraceStepState } from "./trace-format";

/**
 * A write stored as a step that waits for the owner's click on its widget is asked by that widget only: the server sends
 * it as `isAwaitingOwnerClick` without `wasHeldForOwnerConsent`, so the turn shows no approval card beside the widget,
 * and the step still reads as waiting (not as done).
 */
describe("a step that waits for the owner's click", () => {
  it("is mapped as waiting for the click, not as held for the chat's approval card", () => {
    const step = mapWireTraceStep(
      { kind: "TOOL_CALL", messageId: 77, toolName: "setSupportTicketStatus", status: "COMPLETED", wasHeldForOwnerConsent: false, isAwaitingOwnerClick: true },
      0,
    );

    expect(step).toMatchObject({ isHeldForConsent: false, isAwaitingOwnerClick: true });
    expect(readTraceStepState({ kind: "TOOL_CALL", status: "COMPLETED", isHeldForConsent: false, isAwaitingOwnerClick: true, isRefused: false })).toBe("waiting");
  });

  it("leaves a call held for the chat's approval as before", () => {
    const step = mapWireTraceStep({ kind: "TOOL_CALL", messageId: 78, toolName: "deleteActivity", status: "COMPLETED", wasHeldForOwnerConsent: true }, 0);

    expect(step).toMatchObject({ isHeldForConsent: true, isAwaitingOwnerClick: false });
    expect(readTraceStepState({ kind: "TOOL_CALL", status: "COMPLETED", isHeldForConsent: true, isRefused: false })).toBe("waiting");
    expect(readTraceStepState({ kind: "TOOL_CALL", status: "COMPLETED", isHeldForConsent: false, isAwaitingOwnerClick: false, isRefused: false })).not.toBe("waiting");
  });
});
