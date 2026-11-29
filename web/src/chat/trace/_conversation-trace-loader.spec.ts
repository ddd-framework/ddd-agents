import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ConversationTraceLoader, getConversationTraceLoader, releaseConversationTraceLoaders } from "./conversation-trace-loader";
import { createSpecTraceServer } from "./_conversation-trace.spec-helper";

/**
 * The trace loader: the turns of a thread share one request, older turns are read one window at a time, a running
 * turn is followed with reads of the changed turns only, a change of the conversation reads again, and a failed read
 * waits for the next change.
 */
describe("ConversationTraceLoader", () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  /** Lets the scheduled decision and the answered read settle. */
  const settle = async () => {
    for (let round = 0; round < 6; round += 1) await Promise.resolve();
  };

  it("serves every turn asked for in one tick with one read of the newest window", async () => {
    const server = createSpecTraceServer(5);
    const loader = new ConversationTraceLoader(server.client, 7, { pageSize: 3 });
    const listener = vi.fn();
    loader.subscribe(listener);
    loader.requestTurn(server.turnMessageIdOf(5));
    loader.requestTurn(server.turnMessageIdOf(4));
    loader.requestTurn(server.turnMessageIdOf(3));
    await settle();

    expect(server.requests).toEqual([{ level: "STEPS", limit: 3 }]);
    expect(loader.getState()).toMatchObject({ status: "ready", hasOlderTurns: true, isRunLive: false });
    expect(loader.getState().turns.map((turn) => turn.turnNumber)).toEqual([3, 4, 5]);
    expect(loader.findTurn(server.turnMessageIdOf(4))?.turnNumber).toBe(4);
    // loading, then ready
    expect(listener).toHaveBeenCalledTimes(2);
  });

  it("walks back one window at a time until it holds a wanted older turn, and no further", async () => {
    const server = createSpecTraceServer(8);
    const loader = new ConversationTraceLoader(server.client, 7, { pageSize: 3 });
    loader.requestTurn(server.turnMessageIdOf(8));
    loader.requestTurn(server.turnMessageIdOf(2));
    await settle();
    await settle();
    await settle();

    expect(server.requests).toEqual([
      { level: "STEPS", limit: 3 },
      { level: "STEPS", fromTurnNumber: 3, limit: 3 },
      { level: "STEPS", fromTurnNumber: 1, limit: 2 },
    ]);
    expect(loader.getState().turns.map((turn) => turn.turnNumber)).toEqual([1, 2, 3, 4, 5, 6, 7, 8]);
    expect(loader.getState().hasOlderTurns).toBe(false);
  });

  it("reads nothing for a message between two held turns: it started no turn", async () => {
    const server = createSpecTraceServer(3);
    const loader = new ConversationTraceLoader(server.client, 7);
    loader.requestTurn(server.turnMessageIdOf(3));
    await settle();
    loader.requestTurn(server.turnMessageIdOf(2) + 1);
    await settle();

    expect(server.requests).toHaveLength(1);
    expect(loader.findTurn(server.turnMessageIdOf(2) + 1)).toBeNull();
  });

  it("looks once for a turn newer than everything held, and again only after the conversation changed", async () => {
    const server = createSpecTraceServer(2);
    const loader = new ConversationTraceLoader(server.client, 7);
    loader.noteConversationRevision("4:20");
    loader.requestTurn(server.turnMessageIdOf(2));
    await settle();
    const newTurnMessageId = server.turnMessageIdOf(2) + 10;
    loader.requestTurn(newTurnMessageId);
    await settle();
    await settle();
    // one follow read for the unknown newer message, not a loop
    expect(server.requests).toEqual([{ level: "STEPS", limit: 20 }, { level: "STEPS", afterMessageIndex: server.newestMessageIndex() }]);
    const positionBefore = server.newestMessageIndex();

    server.addTurn(newTurnMessageId);
    loader.noteConversationRevision("6:30");
    await settle();
    expect(server.requests[2]).toEqual({ level: "STEPS", afterMessageIndex: positionBefore });
    expect(loader.findTurn(newTurnMessageId)?.turnNumber).toBe(3);
  });

  it("follows a live turn with reads from before its first row, merges its new steps and reads once more at its end", async () => {
    const server = createSpecTraceServer(2);
    const liveTurnMessageId = server.addTurn(undefined, { isRunning: true, stepCount: 1 });
    const loader = new ConversationTraceLoader(server.client, 7);
    loader.requestTurn(liveTurnMessageId);
    const stopFollowing = loader.followLiveTurn(liveTurnMessageId, 1000);
    await settle();
    await settle();
    const liveTurn = loader.findTurn(liveTurnMessageId);
    expect(liveTurn?.steps).toHaveLength(1);
    const turnBefore = loader.findTurn(server.turnMessageIdOf(2));
    const followPosition = (liveTurn?.turnMessageIndex ?? 0) - 1;

    server.addStep(3);
    vi.advanceTimersByTime(1000);
    await settle();
    expect(server.requests[server.requests.length - 1]).toEqual({ level: "STEPS", afterMessageIndex: followPosition });
    expect(loader.findTurn(liveTurnMessageId)?.steps).toHaveLength(2);
    // a turn the read did not change keeps its object
    expect(loader.findTurn(server.turnMessageIdOf(2))).toBe(turnBefore);

    // an unchanged poll publishes nothing
    const listener = vi.fn();
    loader.subscribe(listener);
    vi.advanceTimersByTime(1000);
    await settle();
    expect(listener).not.toHaveBeenCalled();

    server.endTurn(3);
    const requestCountAtEnd = server.requests.length;
    stopFollowing();
    await settle();
    expect(server.requests).toHaveLength(requestCountAtEnd + 1);
    expect(server.requests[requestCountAtEnd]).toEqual({ level: "STEPS", afterMessageIndex: followPosition });
    expect(loader.findTurn(liveTurnMessageId)).toMatchObject({ isRunning: false, totals: { outcome: "answered" } });
    expect(loader.getState().isRunLive).toBe(false);

    // the timer is gone
    vi.advanceTimersByTime(5000);
    await settle();
    expect(server.requests).toHaveLength(requestCountAtEnd + 1);
  });

  it("publishes a failed first read as failed, holds nothing, and tries again after a change", async () => {
    const server = createSpecTraceServer(2);
    server.failNextReads(1);
    const loader = new ConversationTraceLoader(server.client, 7);
    loader.noteConversationRevision("2:1");
    loader.requestTurn(server.turnMessageIdOf(2));
    await settle();
    expect(loader.getState()).toMatchObject({ status: "failed", turns: [] });
    // no retry without a change
    loader.requestTurn(server.turnMessageIdOf(1));
    await settle();
    expect(server.requests).toHaveLength(1);

    loader.noteConversationRevision("3:2");
    await settle();
    expect(loader.getState().status).toBe("ready");
    expect(loader.findTurn(server.turnMessageIdOf(2))).not.toBeNull();
  });

  it("keeps the held turns when a follow read fails", async () => {
    const server = createSpecTraceServer(2);
    const loader = new ConversationTraceLoader(server.client, 7);
    loader.requestTurn(server.turnMessageIdOf(2));
    await settle();
    server.failNextReads(1);
    loader.refresh();
    await settle();
    expect(loader.getState()).toMatchObject({ status: "ready" });
    expect(loader.getState().turns).toHaveLength(2);
  });

  it("keeps the paging fact of its page reads over a follow-up read, which is no page", async () => {
    const server = createSpecTraceServer(5);
    const loader = new ConversationTraceLoader(server.client, 7, { pageSize: 3 });
    loader.requestTurn(server.turnMessageIdOf(5));
    await settle();
    expect(loader.getState()).toMatchObject({ hasOlderTurns: true, totalTurnCount: 5 });

    // the follow-up read answers `hasOlderTurns: false` (it is no page): the fact of the newest page stays
    server.addTurn();
    loader.refresh();
    await settle();
    expect(server.requests[server.requests.length - 1]).toHaveProperty("afterMessageIndex");
    expect(loader.getState().turns.map((turn) => turn.turnNumber)).toEqual([3, 4, 5, 6]);
    expect(loader.getState()).toMatchObject({ hasOlderTurns: true, totalTurnCount: 6 });

    // the page that reaches the first turn says there is nothing older
    loader.requestTurn(server.turnMessageIdOf(1));
    await settle();
    expect(loader.getState().turns.map((turn) => turn.turnNumber)).toEqual([1, 2, 3, 4, 5, 6]);
    expect(loader.getState().hasOlderTurns).toBe(false);
  });

  it("reads a client without the trace read as failed", async () => {
    const loader = new ConversationTraceLoader({}, 7);
    loader.requestTurn(1);
    await settle();
    expect(loader.getState().status).toBe("failed");
  });

  it("is one loader per client, conversation and level", () => {
    const server = createSpecTraceServer(1);
    const loader = getConversationTraceLoader(server.client, 7, { level: "STEPS" });
    expect(getConversationTraceLoader(server.client, 7)).toBe(loader);
    expect(getConversationTraceLoader(server.client, 7, { level: "DEBUG" })).not.toBe(loader);
    expect(getConversationTraceLoader(server.client, 8)).not.toBe(loader);
    releaseConversationTraceLoaders(server.client);
    expect(getConversationTraceLoader(server.client, 7)).not.toBe(loader);
  });
});
