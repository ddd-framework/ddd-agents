import type { AgentInspectStep, AgentInspectTurn } from "./agent-inspect-types";
import {
  buildAgentInspectModelCallRows,
  previousAgentInspectTracePage,
  readAgentInspectTraceCoverage,
  summarizeAgentInspectModelCalls,
} from "./model-call-rows";

type ModelCallFacts = Partial<NonNullable<AgentInspectStep["modelCall"]>>;

const modelCallStep = (messageId: number, facts: ModelCallFacts | null = {}, step: Partial<AgentInspectStep> = {}): AgentInspectStep =>
  ({
    key: `m${messageId}.model`,
    stepId: `m${messageId}.model`,
    kind: "MODEL_CALL",
    messageId,
    contextMessageId: messageId,
    modelLabel: null,
    startedAt: null,
    durationMs: null,
    isTruncated: false,
    modelCallFacts: null,
    modelCall: facts === null ? null : { toolNames: [], ...facts },
    ...step,
  }) as unknown as AgentInspectStep;

const otherStep = (kind: AgentInspectStep["kind"], messageId: number, step: Partial<AgentInspectStep> = {}): AgentInspectStep =>
  ({ key: `${kind}-${messageId}`, stepId: `${kind}-${messageId}`, kind, messageId, modelCall: null, isTruncated: false, ...step }) as unknown as AgentInspectStep;

const turnOf = (turnNumber: number, steps: AgentInspectStep[]): AgentInspectTurn => ({ turnNumber, steps }) as unknown as AgentInspectTurn;

describe("the model calls of a conversation as rows", () => {
  it("lists the model call steps oldest first, whatever order the pages arrived in, and leaves other steps out", () => {
    const rows = buildAgentInspectModelCallRows([
      turnOf(2, [otherStep("DECISION", 20), modelCallStep(21), otherStep("TOOL_CALL", 22), modelCallStep(23)]),
      turnOf(1, [modelCallStep(11)]),
    ]);
    expect(rows.map((row) => [row.turnNumber, row.callNumber, row.messageId])).toEqual([
      [1, 1, 11],
      [2, 1, 21],
      [2, 2, 23],
    ]);
  });

  it("reads the facts of a call: tokens, cost, model in words, tools, how it ended, the context message", () => {
    const [row] = buildAgentInspectModelCallRows([
      turnOf(4, [
        modelCallStep(
          41,
          {
            modelName: "OPENAI.GPT6_LUNA",
            effort: "medium",
            inputTokens: 21835,
            outputTokens: 134,
            cachedInputTokens: 16515,
            cachePercent: 75.6,
            costInUsd: 0.0017787,
            providerCallMs: 1665,
            loopOverheadMs: 93,
            callNumberInTurn: 3,
            toolNames: ["getCampaign", "listChallenges"],
            stopReason: "toolCalls",
            retryCount: 1,
          },
          { durationMs: 1758, contextMessageId: 40, modelCallFacts: { hasStoredPayload: true } as AgentInspectStep["modelCallFacts"] },
        ),
      ]),
    ]);
    expect(row).toMatchObject({
      key: "m41.model",
      turnNumber: 4,
      callNumber: 3,
      contextMessageId: 40,
      modelLabel: "GPT6 LUNA",
      modelName: "OPENAI.GPT6_LUNA",
      effort: "medium",
      inputTokens: 21835,
      outputTokens: 134,
      cachedInputTokens: 16515,
      cachePercent: 75.6,
      costInUsd: 0.0017787,
      durationMs: 1758,
      stopReason: "toolCalls",
      toolNames: ["getCampaign", "listChallenges"],
      retryCount: 1,
      hasStoredPayload: true,
    });
  });

  it("prefers the server's model label and derives a missing cache share and duration", () => {
    const [row] = buildAgentInspectModelCallRows([
      turnOf(1, [modelCallStep(11, { modelName: "OPENAI.GPT6_LUNA", inputTokens: 1000, cachedInputTokens: 255, providerCallMs: 900 }, { modelLabel: "Luna" })]),
    ]);
    expect(row.modelLabel).toBe("Luna");
    expect(row.cachePercent).toBe(25.5);
    expect(row.durationMs).toBe(900);
  });

  it("keeps a call without stored facts as a row of empty figures", () => {
    const [row] = buildAgentInspectModelCallRows([turnOf(1, [modelCallStep(11, null)])]);
    expect(row).toMatchObject({ callNumber: 1, modelLabel: null, inputTokens: null, costInUsd: null, toolNames: [], retryCount: 0, hasStoredPayload: false });
  });

  it("counts a thinking step with facts only when no model call step stands for its message", () => {
    const facts = { modelName: "A.B" };
    const rows = buildAgentInspectModelCallRows([
      turnOf(1, [otherStep("THINKING", 11, { modelCall: facts as AgentInspectStep["modelCall"] }), modelCallStep(11)]),
      turnOf(2, [otherStep("THINKING", 21, { modelCall: facts as AgentInspectStep["modelCall"] }), otherStep("THINKING", 22)]),
    ]);
    expect(rows.map((row) => row.key)).toEqual(["m11.model", "THINKING-21"]);
  });

  it("has no rows for a read below the debug level", () => {
    expect(buildAgentInspectModelCallRows([turnOf(1, [otherStep("THINKING", 11), otherStep("TOOL_CALL", 12)])])).toEqual([]);
  });
});

describe("the totals of the model calls", () => {
  it("sums what the calls carry and weighs the cache share by input tokens", () => {
    const rows = buildAgentInspectModelCallRows([
      turnOf(1, [modelCallStep(11, { inputTokens: 1000, outputTokens: 50, cachedInputTokens: 0, costInUsd: 0.01, retryCount: 2 }, { durationMs: 1000 })]),
      turnOf(2, [
        modelCallStep(21, { inputTokens: 3000, outputTokens: 150, cachedInputTokens: 3000, costInUsd: 0.02 }, { durationMs: 2500 }),
        modelCallStep(22, null),
      ]),
    ]);
    expect(summarizeAgentInspectModelCalls(rows)).toEqual({
      callCount: 3,
      turnCount: 2,
      inputTokens: 4000,
      outputTokens: 200,
      cachedInputTokens: 3000,
      cachePercent: 75,
      costInUsd: 0.03,
      durationMs: 3500,
      retryCount: 2,
    });
  });

  it("leaves a figure no call carries empty instead of zero", () => {
    expect(summarizeAgentInspectModelCalls(buildAgentInspectModelCallRows([turnOf(1, [modelCallStep(11, null)])]))).toEqual({
      callCount: 1,
      turnCount: 1,
      inputTokens: null,
      outputTokens: null,
      cachedInputTokens: null,
      cachePercent: null,
      costInUsd: null,
      durationMs: null,
      retryCount: 0,
    });
  });
});

describe("which turns the requests table covers", () => {
  it("takes the paging fact of the page that starts first", () => {
    const coverage = readAgentInspectTraceCoverage([
      { firstTurnNumber: 51, lastTurnNumber: 100, hasOlderTurns: true },
      { firstTurnNumber: 1, lastTurnNumber: 50, hasOlderTurns: false },
    ]);
    expect(coverage).toEqual({ firstTurnNumber: 1, lastTurnNumber: 100, hasOlderTurns: false });
    expect(previousAgentInspectTracePage(coverage)).toBeNull();
  });

  it("asks for the page before the oldest covered turn, shorter at the start of the conversation", () => {
    const newestOnly = readAgentInspectTraceCoverage([{ firstTurnNumber: 121, lastTurnNumber: 170, hasOlderTurns: true }]);
    expect(previousAgentInspectTracePage(newestOnly, 50)).toEqual({ fromTurnNumber: 71, limit: 50 });
    const nearTheStart = readAgentInspectTraceCoverage([{ firstTurnNumber: 21, lastTurnNumber: 70, hasOlderTurns: true }]);
    expect(previousAgentInspectTracePage(nearTheStart, 50)).toEqual({ fromTurnNumber: 1, limit: 20 });
  });

  it("covers nothing before a read answered, and stops at a page that came back empty", () => {
    expect(readAgentInspectTraceCoverage([])).toEqual({ firstTurnNumber: null, lastTurnNumber: null, hasOlderTurns: false });
    const coverage = readAgentInspectTraceCoverage([
      { firstTurnNumber: 11, lastTurnNumber: 20, hasOlderTurns: true },
      { firstTurnNumber: null, lastTurnNumber: null, hasOlderTurns: true },
    ]);
    expect(coverage.hasOlderTurns).toBe(false);
    expect(previousAgentInspectTracePage(coverage)).toBeNull();
  });
});
