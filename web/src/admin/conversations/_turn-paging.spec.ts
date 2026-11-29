import type { AgentInspectStep, AgentInspectTrace, AgentInspectTurn } from "./agent-inspect-types";
import {
  type AgentInspectTurnPage,
  collectAgentInspectModelCalls,
  findAgentInspectStep,
  followUpPositionOfAgentInspectTrace,
  mergeAgentInspectTraces,
  mergeAgentInspectTurns,
  newestAgentInspectModelCallMessageId,
  previousAgentInspectTurnWindow,
} from "./turn-paging";

const stepOf = (kind: AgentInspectStep["kind"], messageId: number | null, modelName: string | null = null): AgentInspectStep =>
  ({ key: `${kind}-${messageId}`, kind, messageId, modelCall: modelName === null ? null : { modelName } }) as unknown as AgentInspectStep;

const turnOf = (
  turnNumber: number,
  options: { steps?: AgentInspectStep[]; answerMessageIds?: number[]; isRunning?: boolean; modelName?: string | null; turnMessageIndex?: number | null } = {},
): AgentInspectTurn =>
  ({
    turnNumber,
    turnMessageIndex: options.turnMessageIndex ?? null,
    isRunning: options.isRunning ?? false,
    steps: options.steps ?? [],
    answerMessageIds: options.answerMessageIds ?? [],
    answerMessages: [],
    totals: { modelName: options.modelName ?? null },
  }) as unknown as AgentInspectTurn;

/** A page read as the server answers it: the paging facts are the server's, never derived by the screen. */
const traceOf = (turns: AgentInspectTurn[], facts: Partial<AgentInspectTrace> = {}): AgentInspectTrace => ({
  conversationId: 1,
  level: "STEPS",
  turns,
  windowMode: "NEWEST",
  totalTurnCount: turns[turns.length - 1]?.turnNumber ?? 0,
  firstTurnNumber: turns[0]?.turnNumber ?? null,
  lastTurnNumber: turns[turns.length - 1]?.turnNumber ?? null,
  hasOlderTurns: (turns[0]?.turnNumber ?? 1) > 1,
  hasNewerTurns: false,
  newestMessageIndex: null,
  isRunLive: false,
  runState: "COMPLETED",
  ...facts,
});

/** A page of older turns. */
const pageOf = (turns: AgentInspectTurn[], hasOlderTurns: boolean): AgentInspectTurnPage => ({ turns, firstTurnNumber: turns[0]?.turnNumber ?? null, hasOlderTurns });

/** A follow-up read as the server answers it: no page, so both paging facts are false. */
const followUpOf = (turns: AgentInspectTurn[], facts: Partial<AgentInspectTrace> = {}): AgentInspectTrace =>
  traceOf(turns, { windowMode: "FOLLOW_UP", hasOlderTurns: false, hasNewerTurns: false, ...facts });

describe("merging the turns of two reads", () => {
  it("keeps the turns oldest first whatever order the windows arrive in", () => {
    const merged = mergeAgentInspectTurns([turnOf(11), turnOf(12)], [turnOf(3), turnOf(1), turnOf(2)]);
    expect(merged.map((turn) => turn.turnNumber)).toEqual([1, 2, 3, 11, 12]);
  });

  it("replaces a loaded turn by the incoming turn of the same number", () => {
    const loadedTurn = turnOf(4, { isRunning: true, steps: [stepOf("TOOL_CALL", 40)] });
    const polledTurn = turnOf(4, { isRunning: true, steps: [stepOf("TOOL_CALL", 40), stepOf("TOOL_CALL", 41)] });
    const merged = mergeAgentInspectTurns([turnOf(3), loadedTurn], [polledTurn]);
    expect(merged).toHaveLength(2);
    expect(merged[1]).toBe(polledTurn);
    expect(merged[0].turnNumber).toBe(3);
  });

  it("returns a copy when nothing arrives", () => {
    const loaded = [turnOf(1)];
    const merged = mergeAgentInspectTurns(loaded, []);
    expect(merged).toEqual(loaded);
    expect(merged).not.toBe(loaded);
  });
});

describe("the trace a screen shows", () => {
  const newest = traceOf([turnOf(11), turnOf(12, { isRunning: true, steps: [stepOf("TOOL_CALL", 120)] })], {
    totalTurnCount: 12,
    newestMessageIndex: 310,
    isRunLive: true,
    runState: "RUNNING",
  });

  it("is the newest window alone before anything else is read", () => {
    const trace = mergeAgentInspectTraces(newest, [], null);
    expect(trace.turns.map((turn) => turn.turnNumber)).toEqual([11, 12]);
    expect(trace.hasOlderTurns).toBe(true);
    expect(trace.isRunLive).toBe(true);
    expect(trace.newestMessageIndex).toBe(310);
  });

  it("lays the polled running turn over the loaded one and adds the turn that started meanwhile", () => {
    const polledTurn = turnOf(12, { steps: [stepOf("TOOL_CALL", 120), stepOf("TOOL_CALL", 121)], answerMessageIds: [122] });
    const followUp = followUpOf([polledTurn, turnOf(13, { isRunning: true })], { totalTurnCount: 13, newestMessageIndex: 330, isRunLive: true, runState: "RUNNING" });
    const trace = mergeAgentInspectTraces(newest, [pageOf([turnOf(9), turnOf(10)], true)], followUp);
    expect(trace.turns.map((turn) => turn.turnNumber)).toEqual([9, 10, 11, 12, 13]);
    expect(trace.turns[3]).toBe(polledTurn);
    expect(trace.totalTurnCount).toBe(13);
    expect(trace.newestMessageIndex).toBe(330);
    expect(trace).toMatchObject({ firstTurnNumber: 9, lastTurnNumber: 13 });
    // The follow-up read says `hasOlderTurns: false` (it is no page): the fact of the oldest page stays.
    expect(trace.hasOlderTurns).toBe(true);
  });

  it("takes the end of the run from the follow-up read", () => {
    const followUp = followUpOf([turnOf(12, { answerMessageIds: [122] })], { totalTurnCount: 12, newestMessageIndex: 322, isRunLive: false, runState: "COMPLETED" });
    const trace = mergeAgentInspectTraces(newest, [], followUp);
    expect(trace.isRunLive).toBe(false);
    expect(trace.runState).toBe("COMPLETED");
    expect(trace.turns[1].isRunning).toBe(false);
  });

  it("takes whether older turns exist from the page that reaches furthest back, whatever order the pages arrive in", () => {
    const pageOfTurns5To8 = pageOf([turnOf(5), turnOf(8)], true);
    const pageOfTurns1To4 = pageOf([turnOf(1), turnOf(4)], false);
    expect(mergeAgentInspectTraces(newest, [pageOfTurns5To8], null).hasOlderTurns).toBe(true);
    expect(mergeAgentInspectTraces(newest, [pageOfTurns1To4, pageOfTurns5To8], null).hasOlderTurns).toBe(false);
    expect(mergeAgentInspectTraces(newest, [pageOfTurns5To8, pageOfTurns1To4], null).hasOlderTurns).toBe(false);
  });

  it("believes the server over the turn numbers: a page that starts after turn 1 may still be the oldest there is", () => {
    // Truncated rows are left out of a read without them: the oldest page starts at turn 3 and nothing is older.
    const trace = mergeAgentInspectTraces(traceOf([turnOf(3)], { hasOlderTurns: false }), [], null);
    expect(trace.hasOlderTurns).toBe(false);
    expect(previousAgentInspectTurnWindow(trace, 10)).toBeNull();
  });

  it("ignores an older page without turns", () => {
    const trace = mergeAgentInspectTraces(newest, [{ turns: [], firstTurnNumber: null, hasOlderTurns: false }], null);
    expect(trace.hasOlderTurns).toBe(true);
  });

  it("keeps the run facts of the newest window when the follow-up read answers no turn", () => {
    const followUp = followUpOf([], { totalTurnCount: 12, newestMessageIndex: null, isRunLive: true, runState: null });
    const trace = mergeAgentInspectTraces(newest, [], followUp);
    expect(trace.turns).toHaveLength(2);
    expect(trace.newestMessageIndex).toBe(310);
    expect(trace.runState).toBe("RUNNING");
  });
});

describe("the window before the loaded turns", () => {
  it("is a full page before the first loaded turn", () => {
    expect(previousAgentInspectTurnWindow({ hasOlderTurns: true, firstTurnNumber: 21 }, 10)).toEqual({ fromTurnNumber: 11, limit: 10 });
  });

  it("shrinks to the turns that are left", () => {
    expect(previousAgentInspectTurnWindow({ hasOlderTurns: true, firstTurnNumber: 4 }, 10)).toEqual({ fromTurnNumber: 1, limit: 3 });
  });

  it("is none when the trace says nothing is older, at the first turn, and for no turns", () => {
    expect(previousAgentInspectTurnWindow({ hasOlderTurns: false, firstTurnNumber: 21 }, 10)).toBeNull();
    expect(previousAgentInspectTurnWindow({ hasOlderTurns: true, firstTurnNumber: 1 }, 10)).toBeNull();
    expect(previousAgentInspectTurnWindow({ hasOlderTurns: true, firstTurnNumber: null }, 10)).toBeNull();
  });
});

describe("the position the follow-up read asks after", () => {
  it("is the newest row the page saw while no turn runs", () => {
    expect(followUpPositionOfAgentInspectTrace(traceOf([turnOf(1, { turnMessageIndex: 0 })], { newestMessageIndex: 9 }))).toBe(9);
  });

  it("moves back before the first row of a running turn, so the turn comes back whole", () => {
    const trace = traceOf([turnOf(1, { turnMessageIndex: 0 }), turnOf(2, { turnMessageIndex: 10, isRunning: true })], { newestMessageIndex: 14 });
    expect(followUpPositionOfAgentInspectTrace(trace)).toBe(9);
    expect(followUpPositionOfAgentInspectTrace(traceOf([turnOf(1, { turnMessageIndex: 0, isRunning: true })], { newestMessageIndex: 3 }))).toBe(-1);
  });

  it("is none for a page that saw no row", () => {
    expect(followUpPositionOfAgentInspectTrace(traceOf([]))).toBeNull();
  });
});

describe("the step a link names", () => {
  const turns = [turnOf(1, { steps: [{ ...stepOf("SKILL_LOAD", 10), stepId: "m10.preload" }, { ...stepOf("TOOL_CALL", 11), stepId: "m11.call" }] })];

  it("is found by its id among the loaded turns", () => {
    expect(findAgentInspectStep(turns, "m10.preload")?.kind).toBe("SKILL_LOAD");
  });

  it("is none for an id no loaded turn holds, and for no id", () => {
    expect(findAgentInspectStep(turns, "m99.call")).toBeNull();
    expect(findAgentInspectStep(turns, null)).toBeNull();
  });
});

describe("the model calls of the loaded turns", () => {
  it("are the model call steps at debug level, numbered within their turn", () => {
    const turns = [
      turnOf(1, { steps: [stepOf("MODEL_CALL", 10, "model-a"), stepOf("TOOL_CALL", 11), stepOf("MODEL_CALL", 12, "model-b")], answerMessageIds: [12] }),
      turnOf(2, { steps: [stepOf("MODEL_CALL", 20, "model-a")] }),
    ];
    expect(collectAgentInspectModelCalls(turns)).toEqual([
      { messageId: 10, turnNumber: 1, callNumber: 1, modelName: "model-a" },
      { messageId: 12, turnNumber: 1, callNumber: 2, modelName: "model-b" },
      { messageId: 20, turnNumber: 2, callNumber: 1, modelName: "model-a" },
    ]);
    expect(newestAgentInspectModelCallMessageId(turns)).toBe(20);
  });

  it("are the answers where a turn carries no model call step", () => {
    const turns = [turnOf(1, { steps: [stepOf("TOOL_CALL", 11)], answerMessageIds: [12, 14], modelName: "model-a" })];
    expect(collectAgentInspectModelCalls(turns)).toEqual([
      { messageId: 12, turnNumber: 1, callNumber: 1, modelName: "model-a" },
      { messageId: 14, turnNumber: 1, callNumber: 2, modelName: "model-a" },
    ]);
  });

  it("skips a model call step without a message and answers none for no turns", () => {
    expect(collectAgentInspectModelCalls([turnOf(1, { steps: [stepOf("MODEL_CALL", null)] })])).toEqual([]);
    expect(newestAgentInspectModelCallMessageId([])).toBeNull();
  });
});
