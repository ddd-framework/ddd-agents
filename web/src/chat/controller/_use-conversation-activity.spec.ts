import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createElement, type ReactNode } from "react";
import { act, renderHook } from "@testing-library/react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import type { ConversationActivity } from "../../contract/conversation";
import {
  MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED,
  RUNNING_FLOOR_MS,
  useConversationActivity,
} from "./use-conversation-activity";

/** The conversation client's activity read; every other port function stays unused by the hook. */
const getConversationActivityMock = vi.fn<AgentsConversationClient["getConversationActivity"]>();
const conversationClient = { getConversationActivity: getConversationActivityMock } as unknown as AgentsConversationClient;
const withConversationClient = ({ children }: { children: ReactNode }) =>
  createElement(AgentsConversationClientProvider, { client: conversationClient }, children);

const activityAnswer = (
  turnRunning: boolean,
  state: "running" | "finished",
  line: string,
): Promise<ConversationActivity> =>
  Promise.resolve({
    turnMessageId: 77,
    turnRunning,
    elements: [{ toolCallMessageId: 1, batchId: null, state, kind: "tool", childCount: null, helperIndex: null, line }],
  });
const RUNNING_TURN = () => activityAnswer(true, "running", "Looking for A");
const ENDED_TURN = () => activityAnswer(false, "finished", "Found A");
const FAILED_REQUEST = () => Promise.reject(new Error("network"));

type HookProps = { conversationId: number; runStatus: string | null; signalVersion: number };

const flushRequests = async (ms = 0) => {
  await act(async () => {
    await vi.advanceTimersByTimeAsync(ms);
  });
};

describe("useConversationActivity", () => {
  let tabHidden = false;

  beforeEach(() => {
    vi.useFakeTimers();
    getConversationActivityMock.mockReset();
    tabHidden = false;
    Object.defineProperty(document, "hidden", { configurable: true, get: () => tabHidden });
  });

  afterEach(() => {
    vi.useRealTimers();
    delete (document as { hidden?: boolean }).hidden;
  });

  const renderRunningTurn = async () => {
    getConversationActivityMock.mockImplementationOnce(RUNNING_TURN);
    const hook = renderHook((props: HookProps) => useConversationActivity(props), {
      initialProps: { conversationId: 5, runStatus: "running", signalVersion: 0 },
      wrapper: withConversationClient,
    });
    await flushRequests();
    expect(hook.result.current.running).toBe(true);
    return hook;
  };

  it("asks the client for the activity of the conversation, then for the pinned turn", async () => {
    const { rerender } = await renderRunningTurn();
    expect(getConversationActivityMock).toHaveBeenLastCalledWith(5, null);

    getConversationActivityMock.mockImplementationOnce(ENDED_TURN);
    rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
    await flushRequests();
    expect(getConversationActivityMock).toHaveBeenLastCalledWith(5, 77);
  });

  it("asks again on tab return when the turn ended while the tab was hidden", async () => {
    const { result, rerender } = await renderRunningTurn();

    tabHidden = true;
    rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
    await flushRequests(3 * RUNNING_FLOOR_MS);
    // Nothing is requested for a hidden tab, so the ended turn is not known yet.
    expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
    expect(result.current.running).toBe(true);

    getConversationActivityMock.mockImplementationOnce(ENDED_TURN);
    tabHidden = false;
    document.dispatchEvent(new Event("visibilitychange"));
    await flushRequests();
    expect(getConversationActivityMock).toHaveBeenCalledTimes(2);
    expect(result.current.running).toBe(false);
    expect(result.current.elements[0]).toMatchObject({ state: "finished", line: "Found A" });
  });

  it("asks again on the floor when the request at the turn's end failed, then rests", async () => {
    const { result, rerender } = await renderRunningTurn();

    getConversationActivityMock.mockImplementationOnce(FAILED_REQUEST);
    rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
    await flushRequests();
    expect(getConversationActivityMock).toHaveBeenCalledTimes(2);
    expect(result.current.running).toBe(true);

    getConversationActivityMock.mockImplementationOnce(ENDED_TURN);
    await flushRequests(RUNNING_FLOOR_MS);
    expect(getConversationActivityMock).toHaveBeenCalledTimes(3);
    expect(result.current.running).toBe(false);

    await flushRequests(3 * RUNNING_FLOOR_MS);
    expect(getConversationActivityMock).toHaveBeenCalledTimes(3);
  });

  it(`ends the turn after ${MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED} failed requests in a row once the signal ended`, async () => {
    const { result, rerender } = await renderRunningTurn();

    getConversationActivityMock.mockImplementation(FAILED_REQUEST);
    rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
    await flushRequests();
    expect(result.current.running).toBe(true);

    await flushRequests((MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED - 1) * RUNNING_FLOOR_MS);
    expect(getConversationActivityMock).toHaveBeenCalledTimes(1 + MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED);
    expect(result.current.running).toBe(false);

    await flushRequests(3 * RUNNING_FLOOR_MS);
    expect(getConversationActivityMock).toHaveBeenCalledTimes(1 + MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED);
  });

  it.each([
    ["answers that a step still runs", RUNNING_TURN],
    ["fails", FAILED_REQUEST],
  ])("ends a failed run with its last request when that request %s", async (_, lastAnswer) => {
    const { result, rerender } = await renderRunningTurn();

    getConversationActivityMock.mockImplementationOnce(lastAnswer);
    rerender({ conversationId: 5, runStatus: "failed", signalVersion: 0 });
    await flushRequests();
    expect(getConversationActivityMock).toHaveBeenCalledTimes(2);
    expect(result.current.running).toBe(false);

    await flushRequests(3 * RUNNING_FLOOR_MS);
    expect(getConversationActivityMock).toHaveBeenCalledTimes(2);
  });

  describe("the background jobs of the conversation", () => {
    const JOB = {
      id: 12,
      kind: "sandbox.exec",
      label: "npm run build",
      state: "RUNNING" as const,
      liveStatus: "RUNNING" as const,
      liveNote: null,
      startedAt: "2026-12-04T10:00:00Z",
      deadlineAt: null,
      dueAt: null,
    };
    const ENDED_TURN_WITH_JOB = (): Promise<ConversationActivity> =>
      Promise.resolve({ turnMessageId: 77, turnRunning: false, elements: [], runningBackgroundJobs: [JOB] });
    const ENDED_TURN_WITHOUT_JOB = (): Promise<ConversationActivity> =>
      Promise.resolve({ turnMessageId: 77, turnRunning: false, elements: [], runningBackgroundJobs: [] });

    it("names the jobs of the answer and keeps asking while one runs after the turn ended", async () => {
      const { result, rerender } = await renderRunningTurn();
      expect(result.current.runningBackgroundJobs).toEqual([]);

      getConversationActivityMock.mockImplementation(ENDED_TURN_WITH_JOB);
      rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
      await flushRequests();
      expect(result.current.running).toBe(false);
      expect(result.current.runningBackgroundJobs).toEqual([JOB]);
      const requestsAfterTurnEnd = getConversationActivityMock.mock.calls.length;

      await flushRequests(2 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock.mock.calls.length).toBeGreaterThan(requestsAfterTurnEnd);

      getConversationActivityMock.mockImplementation(ENDED_TURN_WITHOUT_JOB);
      await flushRequests(RUNNING_FLOOR_MS);
      expect(result.current.runningBackgroundJobs).toEqual([]);
      const requestsAfterJobEnd = getConversationActivityMock.mock.calls.length;
      await flushRequests(3 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(requestsAfterJobEnd);
    });

    it("asks on a signal tick while a job runs, and at once on refresh", async () => {
      const { result, rerender } = await renderRunningTurn();
      getConversationActivityMock.mockImplementation(ENDED_TURN_WITH_JOB);
      rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
      await flushRequests();
      const requestsBefore = getConversationActivityMock.mock.calls.length;

      rerender({ conversationId: 5, runStatus: "idle", signalVersion: 1 });
      // past the request window (3 s), before the floor (4 s): only the tick asked
      await flushRequests(RUNNING_FLOOR_MS - 1);
      expect(getConversationActivityMock.mock.calls.length).toBeGreaterThan(requestsBefore);

      const requestsBeforeRefresh = getConversationActivityMock.mock.calls.length;
      getConversationActivityMock.mockImplementation(ENDED_TURN_WITHOUT_JOB);
      act(() => result.current.refresh());
      await flushRequests();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(requestsBeforeRefresh + 1);
      expect(result.current.runningBackgroundJobs).toEqual([]);
    });

    it(`drops the jobs and rests after ${MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED} failed requests in a row once the signal ended`, async () => {
      const { result, rerender } = await renderRunningTurn();
      getConversationActivityMock.mockImplementation(ENDED_TURN_WITH_JOB);
      rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0 });
      await flushRequests();
      expect(result.current.runningBackgroundJobs).toEqual([JOB]);

      getConversationActivityMock.mockImplementation(FAILED_REQUEST);
      await flushRequests(MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED * RUNNING_FLOOR_MS);
      expect(result.current.runningBackgroundJobs).toEqual([]);
      const requestsAfterGivingUp = getConversationActivityMock.mock.calls.length;

      await flushRequests(5 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(requestsAfterGivingUp);
    });

    it("treats an answer without the field as one without a job", async () => {
      const { result } = await renderRunningTurn();
      expect(result.current.runningBackgroundJobs).toEqual([]);
    });
  });

  describe("opening a conversation", () => {
    const JOB = {
      id: 31,
      kind: "sandbox.exec",
      label: "pnpm test",
      state: "RUNNING" as const,
      liveStatus: "RUNNING" as const,
      liveNote: null,
      startedAt: "2026-12-04T10:00:00Z",
      deadlineAt: null,
      dueAt: null,
    };
    const RESTING_WITH_JOB = (): Promise<ConversationActivity> =>
      Promise.resolve({ turnMessageId: 77, turnRunning: false, elements: [], runningBackgroundJobs: [JOB] });
    const RESTING_WITHOUT_JOB = (): Promise<ConversationActivity> =>
      Promise.resolve({ turnMessageId: 77, turnRunning: false, elements: [], runningBackgroundJobs: [] });
    const renderResting = (props: Partial<HookProps & { enabled: boolean }> = {}) =>
      renderHook((hookProps: HookProps & { enabled?: boolean }) => useConversationActivity(hookProps), {
        initialProps: { conversationId: 5, runStatus: "idle", signalVersion: 0, ...props },
        wrapper: withConversationClient,
      });

    it("reads once on opening a resting conversation and shows its running job without a signal", async () => {
      getConversationActivityMock.mockImplementation(RESTING_WITH_JOB);
      const { result } = renderResting();
      await flushRequests();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
      expect(getConversationActivityMock).toHaveBeenLastCalledWith(5, null);
      expect(result.current.running).toBe(false);
      expect(result.current.runningBackgroundJobs).toEqual([JOB]);

      // the job keeps the reads going on the floor's cadence …
      await flushRequests(2 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(3);

      // … until an answer names none: then the conversation rests
      getConversationActivityMock.mockImplementation(RESTING_WITHOUT_JOB);
      await flushRequests(RUNNING_FLOOR_MS);
      expect(result.current.runningBackgroundJobs).toEqual([]);
      const readsAfterJobEnd = getConversationActivityMock.mock.calls.length;
      await flushRequests(5 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(readsAfterJobEnd);
    });

    it("reads once and then rests when the conversation has no job and no turn in flight", async () => {
      getConversationActivityMock.mockImplementation(RESTING_WITHOUT_JOB);
      const { result, rerender } = renderResting();
      await flushRequests(5 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
      expect(result.current.runningBackgroundJobs).toEqual([]);

      // a re-render of the same conversation, a signal tick while nothing runs: no read
      rerender({ conversationId: 5, runStatus: null, signalVersion: 1 });
      await flushRequests(5 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
    });

    it("reads again on opening another conversation, and on turning on", async () => {
      getConversationActivityMock.mockImplementation(RESTING_WITHOUT_JOB);
      const { rerender } = renderResting({ enabled: false });
      await flushRequests();
      expect(getConversationActivityMock).not.toHaveBeenCalled();

      rerender({ conversationId: 5, runStatus: "idle", signalVersion: 0, enabled: true });
      await flushRequests();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
      expect(getConversationActivityMock).toHaveBeenLastCalledWith(5, null);

      rerender({ conversationId: 6, runStatus: "idle", signalVersion: 0, enabled: true });
      await flushRequests();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(2);
      expect(getConversationActivityMock).toHaveBeenLastCalledWith(6, null);
    });

    it("reads when a hidden tab shows again, not while hidden", async () => {
      tabHidden = true;
      getConversationActivityMock.mockImplementation(RESTING_WITH_JOB);
      const { result } = renderResting();
      await flushRequests(3 * RUNNING_FLOOR_MS);
      expect(getConversationActivityMock).not.toHaveBeenCalled();

      tabHidden = false;
      act(() => {
        document.dispatchEvent(new Event("visibilitychange"));
      });
      await flushRequests();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
      expect(result.current.runningBackgroundJobs).toEqual([JOB]);
    });

    it("counts the read of a turn that runs on opening as the read on opening", async () => {
      await renderRunningTurn();
      expect(getConversationActivityMock).toHaveBeenCalledTimes(1);
    });

    it("drops the answer of the previous conversation that lands after the switch", async () => {
      let answerOldConversation: (activity: ConversationActivity) => void = () => {};
      getConversationActivityMock.mockImplementationOnce(
        () => new Promise<ConversationActivity>((resolve) => (answerOldConversation = resolve)),
      );
      const { result, rerender } = renderResting();
      await flushRequests();

      getConversationActivityMock.mockImplementation(RESTING_WITHOUT_JOB);
      rerender({ conversationId: 6, runStatus: "idle", signalVersion: 0 });
      await act(async () => {
        answerOldConversation({ turnMessageId: 77, turnRunning: false, elements: [], runningBackgroundJobs: [JOB] });
        await vi.advanceTimersByTimeAsync(0);
      });
      expect(result.current.runningBackgroundJobs).toEqual([]);
      // the read of the new conversation, held back while the old one was out, follows
      expect(getConversationActivityMock).toHaveBeenLastCalledWith(6, null);
    });
  });
});
