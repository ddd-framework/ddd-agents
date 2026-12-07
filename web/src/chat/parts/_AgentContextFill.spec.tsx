// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ConversationContextComposition } from "../../contract/conversation-trace";
import { canSeeAgentDebugPartsOfPolicy, resolveCanSeeAgentDebugParts } from "./agent-debug-parts";
import { AgentContextFillRing } from "./AgentContextFillRing";
import { useLatestContextFill } from "./use-latest-context-fill";

afterEach(cleanup);

const composition = (fillPercent: number | null): ConversationContextComposition => ({
  messageId: null,
  totalTokens: 71000,
  contextWindowTokens: 100000,
  fillPercent,
  segments: [],
});

const DEBUG_POLICY = { maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true } as const;
const STEPS_POLICY = { maxDetailLevel: "STEPS", defaultDetailLevel: "STEPS", isSwitchShown: true } as const;

describe("the debug gate", () => {
  it("follows the Verbose view of the trace: DEBUG allowed, else refused; the host's answer wins", () => {
    expect(canSeeAgentDebugPartsOfPolicy(DEBUG_POLICY)).toBe(true);
    expect(canSeeAgentDebugPartsOfPolicy(STEPS_POLICY)).toBe(false);
    expect(canSeeAgentDebugPartsOfPolicy(null)).toBe(false);
    expect(resolveCanSeeAgentDebugParts(undefined, undefined)).toBe(false);
    expect(resolveCanSeeAgentDebugParts(true, STEPS_POLICY)).toBe(true);
    expect(resolveCanSeeAgentDebugParts(false, DEBUG_POLICY)).toBe(false);
  });
});

describe("useLatestContextFill", () => {
  it("reads the fill of the newest call once per message, keeps it until the next is in, and reads nothing while disabled", async () => {
    const getMessageContextComposition = vi.fn(async () => composition(71));
    const client = { getMessageContextComposition };
    const { result, rerender } = renderHook(({ messageId, isEnabled }) => useLatestContextFill(client, 7, messageId, isEnabled), {
      initialProps: { messageId: 40 as number | null, isEnabled: false },
    });
    expect(result.current).toBeNull();
    expect(getMessageContextComposition).not.toHaveBeenCalled();
    rerender({ messageId: 40, isEnabled: true });
    await waitFor(() => expect(result.current).toEqual({ messageId: 40, percent: 71, usedTokens: 71000, contextWindowTokens: 100000 }));
    getMessageContextComposition.mockRejectedValueOnce(new Error("403"));
    rerender({ messageId: 42, isEnabled: true });
    await act(async () => undefined);
    expect(result.current?.messageId).toBe(40);
    expect(getMessageContextComposition).toHaveBeenCalledTimes(2);
  });

  it("names no fill when the server names no share", async () => {
    const client = { getMessageContextComposition: async () => composition(null) };
    const { result } = renderHook(() => useLatestContextFill(client, 7, 40, true));
    await act(async () => undefined);
    expect(result.current).toBeNull();
  });
});

describe("AgentContextFillRing", () => {
  it("draws the ring for a debug reader only and opens the context of the call", async () => {
    const client = { getMessageContextComposition: async () => composition(71) } as never;
    const onOpenContext = vi.fn();
    const { rerender, container } = render(
      <AgentContextFillRing client={client} conversationId={7} messageId={40} traceViewPolicy={STEPS_POLICY} onOpenContext={onOpenContext} />,
    );
    await act(async () => undefined);
    expect(container.innerHTML).toBe("");
    rerender(<AgentContextFillRing client={client} conversationId={7} messageId={40} traceViewPolicy={DEBUG_POLICY} onOpenContext={onOpenContext} />);
    const ring = await screen.findByTestId("trace-context-ring");
    expect(ring.getAttribute("aria-label")).toContain("71");
    fireEvent.click(ring);
    expect(onOpenContext).toHaveBeenCalledWith(40);
  });
});
