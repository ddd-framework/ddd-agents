import { describe, expect, it } from "vitest";
import { buildAgentQualityRequests } from "./agent-quality-api";
import {
  abortedAndExpiredTurnCountOf,
  agentQualityFailureSubjectOf,
  evalCaseFileNameOf,
  evalRunModelNamesOf,
  formatQualityDuration,
  groupAgentQualityFailuresByKind,
  isKnownAgentQualityFailureKind,
  qualityFigureChangeOf,
} from "./agent-quality-format";

describe("agent quality", () => {
  it("groups the failure lines by kind, the kind with the most occurrences first", () => {
    const sections = groupAgentQualityFailuresByKind([
      { kind: "REFUSED_BY_GATE", toolName: "sendMail", count: 14 },
      { kind: "REFUSED_BY_GATE", toolName: "replyToTicket", count: 6 },
      { kind: "RUN_ERROR", count: 3 },
      { kind: "MODEL_ERROR", modelName: "PROVIDER.MODEL_A", count: 30 },
    ]);
    expect(sections.map((section) => [section.kind, section.count])).toEqual([
      ["MODEL_ERROR", 30],
      ["REFUSED_BY_GATE", 20],
      ["RUN_ERROR", 3],
    ]);
    expect(sections[1]?.groups.map((group) => group.toolName)).toEqual(["sendMail", "replyToTicket"]);
  });

  it("orders kinds with equal counts as the package lists them, and unknown kinds last", () => {
    const sections = groupAgentQualityFailuresByKind([
      { kind: "SOMETHING_NEW", count: 2 },
      { kind: "TOOL_ERROR", count: 2 },
      { kind: "TOOL_TIMEOUT", count: 2 },
    ]);
    expect(sections.map((section) => section.kind)).toEqual(["TOOL_TIMEOUT", "TOOL_ERROR", "SOMETHING_NEW"]);
    expect(isKnownAgentQualityFailureKind("TOOL_TIMEOUT")).toBe(true);
    expect(isKnownAgentQualityFailureKind("SOMETHING_NEW")).toBe(false);
  });

  it("reads a missing count as 0 and no failures as no section", () => {
    expect(groupAgentQualityFailuresByKind([{ kind: "RUN_STUCK" }])).toEqual([{ kind: "RUN_STUCK", count: 0, groups: [{ kind: "RUN_STUCK" }] }]);
    expect(groupAgentQualityFailuresByKind(null)).toEqual([]);
    expect(groupAgentQualityFailuresByKind([])).toEqual([]);
  });

  it("names what a failure happened with: its tool, else its model", () => {
    expect(agentQualityFailureSubjectOf({ toolName: "sendMail", modelName: "PROVIDER.MODEL_A", errorCode: "E1" })).toEqual({ name: "sendMail", errorCode: "E1" });
    expect(agentQualityFailureSubjectOf({ modelName: "PROVIDER.MODEL_A" })).toEqual({ name: "PROVIDER.MODEL_A", errorCode: null });
    expect(agentQualityFailureSubjectOf({ toolName: " " })).toEqual({ name: null, errorCode: null });
  });

  it("adds aborted and expired turns, and keeps “not read” apart from 0", () => {
    expect(abortedAndExpiredTurnCountOf({ abortedTurnCount: 2, expiredTurnCount: 1 })).toBe(3);
    expect(abortedAndExpiredTurnCountOf({ abortedTurnCount: 2, expiredTurnCount: null })).toBe(2);
    expect(abortedAndExpiredTurnCountOf({ abortedTurnCount: 0, expiredTurnCount: 0 })).toBe(0);
    expect(abortedAndExpiredTurnCountOf({ abortedTurnCount: null, expiredTurnCount: null })).toBeNull();
    expect(abortedAndExpiredTurnCountOf(null)).toBeNull();
  });

  it("compares a figure with the period before only when both were read", () => {
    expect(qualityFigureChangeOf(5, 1)).toBe(4);
    expect(qualityFigureChangeOf(0, 3)).toBe(-3);
    expect(qualityFigureChangeOf(5, null)).toBeNull();
    expect(qualityFigureChangeOf(undefined, 1)).toBeNull();
  });

  it("reads the models of a run from its options", () => {
    expect(evalRunModelNamesOf({ runOptionsJson: '{"model":"PROVIDER.MODEL_A","flavor":"judge"}' })).toEqual(["PROVIDER.MODEL_A"]);
    expect(evalRunModelNamesOf({ runOptionsJson: '{"models":["A","B","A"]}' })).toEqual(["A", "B"]);
    expect(evalRunModelNamesOf({ runOptionsJson: '{"model":"A, B"}' })).toEqual(["A", "B"]);
    expect(evalRunModelNamesOf({ runOptionsJson: "not json" })).toEqual([]);
    expect(evalRunModelNamesOf({ runOptionsJson: "[1,2]" })).toEqual([]);
    expect(evalRunModelNamesOf({ runOptionsJson: null })).toEqual([]);
    expect(evalRunModelNamesOf(null)).toEqual([]);
  });

  it("writes seconds as a short duration", () => {
    expect(formatQualityDuration(48)).toBe("48 s");
    expect(formatQualityDuration(263)).toBe("4 min 23 s");
    expect(formatQualityDuration(3_840)).toBe("1 h 4 min");
    expect(formatQualityDuration(300)).toBe("5 min");
    expect(formatQualityDuration(7_200)).toBe("2 h");
    expect(formatQualityDuration(null)).toBe("–");
    expect(formatQualityDuration(-1)).toBe("–");
  });

  it("names the file of a drafted case safely", () => {
    expect(evalCaseFileNameOf("conversation.31063.turn.4", "case")).toBe("eval-case-conversation.31063.turn.4.json");
    expect(evalCaseFileNameOf("a/b c", "fixture")).toBe("eval-fixture-a-b-c.json");
    expect(evalCaseFileNameOf(null, "case")).toBe("eval-case.json");
  });

  it("builds the requests of the routes", () => {
    const requests = buildAgentQualityRequests("/api/admin/ai/agentQuality/");
    expect(requests.summary({ from: "2026-11-22", to: "2026-11-28" }).url).toBe("/api/admin/ai/agentQuality/summary?from=2026-11-22&to=2026-11-28");
    expect(requests.failures().url).toBe("/api/admin/ai/agentQuality/failures");
    expect(requests.evalRuns({ limit: 9, offset: 8 }).url).toBe("/api/admin/ai/agentQuality/evalRuns?limit=9&offset=8");
    expect(requests.evalRun({ evalRunId: 2246, verdicts: ["FAIL", "ERROR"], top: 50, skip: 0 }).url).toBe("/api/admin/ai/agentQuality/evalRuns/2246?verdicts=FAIL%2CERROR&top=50&skip=0");
    expect(requests.evalRun({ evalRunId: 2246, verdicts: [] }).url).toBe("/api/admin/ai/agentQuality/evalRuns/2246");
    expect(requests.draftEvalCase({ conversationId: 31063, messageId: 168716, messageIndex: 3 })).toEqual({ url: "/api/admin/ai/agentQuality/evalCases", method: "POST", body: { conversationId: 31063, messageId: 168716 } });
    expect(requests.draftEvalCase({ conversationId: 31063, messageIndex: 3 }).body).toEqual({ conversationId: 31063, messageIndex: 3 });
  });
});
