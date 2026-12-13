// @vitest-environment jsdom
import { act, cleanup, renderHook } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { useStartOptimisationGoals } from "./use-start-optimisation-goals";

afterEach(cleanup);

describe("useStartOptimisationGoals", () => {
  it("holds the goals of one start, feeds them to the chat's start source and resets after the start and on a new conversation", () => {
    const hook = renderHook(({ conversationId }: { conversationId: number | null }) => useStartOptimisationGoals({ conversationId }), {
      initialProps: { conversationId: null as number | null },
    });
    const startSource = hook.result.current.startOptimisationGoalsSource;
    expect(hook.result.current.chosenGoals).toBeNull();
    expect(startSource.readOptimisationGoalsForStart()).toBeUndefined();

    act(() => hook.result.current.chooseGoals(["SPEED", "COST"]));
    expect(hook.result.current.chosenGoals).toEqual(["SPEED", "COST"]);
    // the start reads the choice and takes it: the next start runs on the default again (also when the chat follows the
    // new conversation by itself and the host's id does not change)
    let goalsOfStart: string[] | undefined;
    act(() => {
      goalsOfStart = startSource.readOptimisationGoalsForStart();
    });
    expect(goalsOfStart).toEqual(["SPEED", "COST"]);
    expect(hook.result.current.chosenGoals).toBeNull();
    expect(startSource.readOptimisationGoalsForStart()).toBeUndefined();

    // a chosen value is dropped when the shown conversation changes too
    act(() => hook.result.current.chooseGoals(["COST"]));
    hook.rerender({ conversationId: 12 });
    expect(hook.result.current.chosenGoals).toBeNull();
    expect(hook.result.current.startOptimisationGoalsSource).toBe(startSource);
    expect(startSource.readOptimisationGoalsForStart()).toBeUndefined();

    act(() => hook.result.current.chooseGoals(["QUALITY"]));
    // a new conversation: back to the empty chat, back to the default
    hook.rerender({ conversationId: null });
    expect(hook.result.current.chosenGoals).toBeNull();
    expect(startSource.readOptimisationGoalsForStart()).toBeUndefined();
  });

  it("an empty choice and resetGoals go back to the host's default", () => {
    const hook = renderHook(() => useStartOptimisationGoals({ conversationId: null }));
    act(() => hook.result.current.chooseGoals(["COST"]));
    act(() => hook.result.current.chooseGoals([]));
    expect(hook.result.current.chosenGoals).toBeNull();
    act(() => hook.result.current.chooseGoals(["COST"]));
    act(() => hook.result.current.resetGoals());
    expect(hook.result.current.startOptimisationGoalsSource.readOptimisationGoalsForStart()).toBeUndefined();
  });
});
