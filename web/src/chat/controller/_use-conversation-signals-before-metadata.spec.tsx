// @vitest-environment jsdom
import { act, renderHook } from "@testing-library/react";
import { describe, expect, test, vi } from "vitest";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { type ConversationSignalsInputs, useConversationSignals } from "./use-conversation-signals";

/**
 * An automatic signal (a widget render report, the corrective signal of a dropped widget, a parked ride-along) waits
 * for the conversation's metadata: before it arrives the chat does not know whether the reader may write, so none is
 * sent. A click is sent as before (the server refuses a reader's).
 */
const buildInputs = (conversation: { id?: number | null } | null, injectSignal: ReturnType<typeof vi.fn>): ConversationSignalsInputs => ({
  client: { injectSignal } as unknown as AgentsConversationClient,
  conversationId: 1,
  conversation,
  messages: null,
  runStatus: "idle",
  startingNewConversation: false,
  isConversationRunEnded: false,
  isReadOnlyForReader: false,
  handleSendMessage: vi.fn(() => true),
  rejectAsConversationClosed: vi.fn(),
  refetchConversationSummary: vi.fn(),
  setScrollToBottomNonce: vi.fn(),
});

describe("useConversationSignals before the conversation's metadata arrived", () => {
  test("an automatic signal is not sent until the metadata is there, then it is", async () => {
    const injectSignal = vi.fn(async () => undefined);
    const { result, rerender } = renderHook((inputs: ConversationSignalsInputs) => useConversationSignals(inputs), {
      initialProps: buildInputs(null, injectSignal),
    });

    await act(async () => {
      expect(await result.current.handleInjectSignal("render report", { signalOrigin: "PROGRAMMATIC" })).toBe(false);
    });
    expect(injectSignal).not.toHaveBeenCalled();

    rerender(buildInputs({ id: 1 }, injectSignal));
    await act(async () => {
      expect(await result.current.handleInjectSignal("render report", { signalOrigin: "PROGRAMMATIC" })).toBe(true);
    });
    expect(injectSignal).toHaveBeenCalledTimes(1);
  });

  test("a click is sent before the metadata arrived", async () => {
    const injectSignal = vi.fn(async () => undefined);
    const { result } = renderHook(() => useConversationSignals(buildInputs(null, injectSignal)));

    await act(async () => {
      await result.current.handleInjectSignal("User picked A");
    });
    expect(injectSignal).toHaveBeenCalledTimes(1);
  });
});
