import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import type { ConversationTraceNotableIssue } from "../../contract/conversation-trace";
import { setAgentsEnvironment } from "../../provider/environment";
import { createTraceFormat } from "./trace-format";
import { describeTurnNotableIssue, mergeTurnNotableIssues, TurnNotableLine } from "./TurnNotableLine";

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

  afterEach(() => setAgentsEnvironment({}));

  it("asks the analysis view's plural key in its context, so the count reads translated like the inspector", () => {
    const askedKeys: string[] = [];
    const germanTexts: Record<string, string> = {
      "Notable in this round:": "Auffällig in diesem Durchlauf:",
      "{count, plural, one {# step failed} other {# steps failed}}__agent-notable-issue":
        "{count, plural, one {# Schritt fehlgeschlagen} other {# Schritte fehlgeschlagen}}",
    };
    setAgentsEnvironment({
      texts: {
        translate: (key, _replacements, context) => {
          askedKeys.push(context ? `${key}__${context}` : key);
          return germanTexts[context ? `${key}__${context}` : key] ?? key;
        },
      },
    });
    const germanFormat = createTraceFormat("de");
    render(<TurnNotableLine issues={[issue({ kind: "STEP_FAILED", stepId: "m1:call" })]} formatDuration={germanFormat.duration} formatNumber={germanFormat.number} locale={germanFormat.locale} />);
    expect(screen.getByTestId("trace-turn-notable").textContent).toContain("Auffällig in diesem Durchlauf: 1 Schritt fehlgeschlagen");
    expect(askedKeys).toContain("{count, plural, one {# step failed} other {# steps failed}}__agent-notable-issue");
    expect(describeTurnNotableIssue(issue({ kind: "STEP_FAILED", count: 3 }), germanFormat.duration, germanFormat.number, germanFormat.locale)).toBe("3 Schritte fehlgeschlagen");
  });

  it("shows a failed step once, and several failed steps as one count", () => {
    const failedStep = issue({ kind: "STEP_FAILED", stepId: "m7:call" });
    expect(mergeTurnNotableIssues([failedStep, { ...failedStep }])).toHaveLength(1);
    const { rerender } = render(<TurnNotableLine issues={[failedStep, { ...failedStep }]} formatDuration={format.duration} formatNumber={format.number} />);
    expect(screen.getByTestId("trace-turn-notable").textContent).toBe("Notable in this round: 1 step failed");
    rerender(
      <TurnNotableLine
        issues={[failedStep, issue({ kind: "FILES_NOT_RELEASED", count: 2 }), issue({ kind: "STEP_FAILED", stepId: "m9:call" })]}
        formatDuration={format.duration}
        formatNumber={format.number}
      />,
    );
    expect(screen.getByTestId("trace-turn-notable").textContent).toBe("Notable in this round: 2 steps failed · 2 files in the malware scan");
  });
});
