// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationOptimisationGoals } from "../../contract/conversation";
import { AgentOptimisationGoalsPicker, toggleAgentOptimisationGoal } from "./AgentOptimisationGoalsPicker";
import { useConversationOptimisationGoals } from "./use-conversation-optimisation-goals";

afterEach(() => cleanup());

const goalsOf = (goals: ConversationOptimisationGoals["goals"], mayChange: boolean): ConversationOptimisationGoals => ({
  conversationId: 7,
  goals,
  conversationGoals: goals,
  defaultGoals: ["QUALITY"],
  availableGoals: ["COST", "QUALITY", "SPEED"],
  mayChange,
});

describe("AgentOptimisationGoalsPicker", () => {
  it("toggles a goal: a chosen one is removed, another appended as the least important", () => {
    expect(toggleAgentOptimisationGoal(["SPEED"], "COST")).toEqual(["SPEED", "COST"]);
    expect(toggleAgentOptimisationGoal(["SPEED", "COST"], "SPEED")).toEqual(["COST"]);
  });

  it("draws one unstyled toggle per goal with its rank", () => {
    const onGoalsChange = vi.fn();
    const { container } = render(<AgentOptimisationGoalsPicker goals={["SPEED", "COST"]} onGoalsChange={onGoalsChange} />);
    const buttons = Array.from(container.querySelectorAll("button"));
    expect(buttons.map((button) => [button.dataset.goal, button.dataset.rank ?? null, button.getAttribute("aria-pressed")])).toEqual([
      ["COST", "2", "true"],
      ["QUALITY", null, "false"],
      ["SPEED", "1", "true"],
    ]);
    expect(buttons.every((button) => button.className === "")).toBe(true);
    fireEvent.click(buttons[1]);
    expect(onGoalsChange).toHaveBeenCalledWith(["SPEED", "COST", "QUALITY"]);
  });
});

describe("useConversationOptimisationGoals", () => {
  it("reads the goals and offers a change only when the caller may change them", async () => {
    const changeConversationOptimisationGoals = vi.fn(async () => goalsOf(["COST"], true));
    const client = {
      getConversationOptimisationGoals: vi.fn(async () => goalsOf(["QUALITY"], true)),
      changeConversationOptimisationGoals,
    } as unknown as AgentsConversationClient;
    const { result } = renderHook(() => useConversationOptimisationGoals({ conversationId: 7, client }));
    expect(result.current.isAvailable).toBe(true);
    await waitFor(() => expect(result.current.optimisationGoals?.goals).toEqual(["QUALITY"]));
    await act(async () => result.current.changeGoals?.(["COST"]));
    expect(changeConversationOptimisationGoals).toHaveBeenCalledWith(7, ["COST"]);
    expect(result.current.optimisationGoals?.goals).toEqual(["COST"]);

    const readOnlyClient = { getConversationOptimisationGoals: vi.fn(async () => goalsOf(["QUALITY"], false)), changeConversationOptimisationGoals } as unknown as AgentsConversationClient;
    const readOnly = renderHook(() => useConversationOptimisationGoals({ conversationId: 7, client: readOnlyClient }));
    await waitFor(() => expect(readOnly.result.current.optimisationGoals).not.toBeNull());
    expect(readOnly.result.current.changeGoals).toBeUndefined();
  });

  it("drops a change's answer that arrives after another conversation is shown", async () => {
    let releaseChange: (() => void) | null = null;
    const client = {
      getConversationOptimisationGoals: async (conversationId: number) => ({ ...goalsOf(conversationId === 7 ? ["QUALITY"] : ["SPEED"], true), conversationId }),
      changeConversationOptimisationGoals: async (conversationId: number, goals: ConversationOptimisationGoals["goals"]) => {
        await new Promise<void>((resolve) => (releaseChange = resolve));
        return { ...goalsOf(goals, true), conversationId };
      },
    } as unknown as AgentsConversationClient;
    const { result, rerender } = renderHook((props: { conversationId: number }) => useConversationOptimisationGoals({ conversationId: props.conversationId, client }), {
      initialProps: { conversationId: 7 },
    });
    await waitFor(() => expect(result.current.changeGoals).toBeDefined());
    let change: Promise<void> | undefined;
    act(() => {
      change = result.current.changeGoals?.(["COST"]);
    });
    rerender({ conversationId: 8 });
    await waitFor(() => expect(result.current.optimisationGoals?.conversationId).toBe(8));
    await act(async () => {
      releaseChange?.();
      await change;
    });
    expect(result.current.optimisationGoals?.conversationId).toBe(8);
    expect(result.current.optimisationGoals?.goals).toEqual(["SPEED"]);
  });

  it("is not loading once no conversation is shown while a change of the earlier one still runs", async () => {
    let releaseChange: (() => void) | null = null;
    const client = {
      getConversationOptimisationGoals: async () => goalsOf(["QUALITY"], true),
      changeConversationOptimisationGoals: async (_conversationId: number, goals: ConversationOptimisationGoals["goals"]) => {
        await new Promise<void>((resolve) => (releaseChange = resolve));
        return goalsOf(goals, true);
      },
    } as unknown as AgentsConversationClient;
    const { result, rerender } = renderHook((props: { conversationId: number | null }) => useConversationOptimisationGoals({ conversationId: props.conversationId, client }), {
      initialProps: { conversationId: 7 as number | null },
    });
    await waitFor(() => expect(result.current.changeGoals).toBeDefined());
    let change: Promise<void> | undefined;
    act(() => {
      change = result.current.changeGoals?.(["COST"]);
    });
    expect(result.current.isLoading).toBe(true);
    rerender({ conversationId: null });
    expect(result.current.isLoading).toBe(false);
    await act(async () => {
      releaseChange?.();
      await change;
    });
    expect(result.current.isLoading).toBe(false);
    expect(result.current.optimisationGoals).toBeNull();
  });

  it("is not available without the route", () => {
    const { result } = renderHook(() => useConversationOptimisationGoals({ conversationId: 7, client: {} as AgentsConversationClient }));
    expect(result.current.isAvailable).toBe(false);
    expect(result.current.optimisationGoals).toBeNull();
  });
});
