import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import type { ConversationTraceNotableIssue } from "../../contract/conversation-trace";
import { createTraceFormat } from "./trace-format";
import { describeTurnNotableIssue, TurnNotableLine } from "./TurnNotableLine";

const issue = (overrides: Partial<ConversationTraceNotableIssue>): ConversationTraceNotableIssue => ({
  kind: "ATTEMPTS_WITHOUT_SUCCESS",
  turnNumber: 1,
  stepId: null,
  toolName: null,
  attemptKey: null,
  subjectKey: null,
  subjectLabel: null,
  reasonCode: null,
  count: 1,
  limitMs: null,
  valueMs: null,
  ...overrides,
});

describe("the notable line of a round in the owner's chat", () => {
  const format = createTraceFormat("en");

  it("words each rule-based issue", () => {
    expect(describeTurnNotableIssue(issue({ count: 3, attemptKey: "logo@example.com" }), format.duration, format.number)).toBe("3 attempts for Logo without a result");
    expect(describeTurnNotableIssue(issue({ count: 1 }), format.duration, format.number)).toBe("1 attempt without a result");
    expect(describeTurnNotableIssue(issue({ kind: "OVER_DETACH_WINDOW", valueMs: 211_000 }), format.duration, format.number)).toBe(`A step held the round for ${format.duration(211_000)}`);
    expect(describeTurnNotableIssue(issue({ kind: "FILES_NOT_RELEASED", count: 50 }), format.duration, format.number)).toBe("50 files in the malware scan");
    expect(describeTurnNotableIssue(issue({ kind: "STEP_FAILED", count: 1 }), format.duration, format.number)).toBe("1 step failed");
  });

  it("shows one quiet line, and nothing without issues (a RESULT summary has none)", () => {
    const { rerender } = render(<TurnNotableLine issues={[issue({ count: 2, subjectLabel: "Logo" }), issue({ kind: "FILES_NOT_RELEASED", count: 50 })]} formatDuration={format.duration} formatNumber={format.number} />);
    expect(screen.getByTestId("trace-turn-notable").textContent).toContain("Notable in this round: 2 attempts for Logo without a result · 50 files in the malware scan");
    rerender(<TurnNotableLine issues={null} formatDuration={format.duration} formatNumber={format.number} />);
    expect(screen.queryByTestId("trace-turn-notable")).toBeNull();
  });
});
