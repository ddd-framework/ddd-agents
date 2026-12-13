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
    // the start reads the choice and takes it: a second start does not read it again, but it stays shown while the
    // start runs (until the start's conversation id arrives)
    let goalsOfStart: string[] | undefined;
    act(() => {
      goalsOfStart = startSource.readOptimisationGoalsForStart();
    });
    expect(goalsOfStart).toEqual(["SPEED", "COST"]);
    expect(hook.result.current.chosenGoals).toEqual(["SPEED", "COST"]);
    expect(startSource.readOptimisationGoalsForStart()).toBeUndefined();
    hook.rerender({ conversationId: 11 });
    expect(hook.result.current.chosenGoals).toBeNull();
    hook.rerender({ conversationId: null });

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

  it("a failed start gives the choice back; a choice made meanwhile wins", () => {
    const hook = renderHook(() => useStartOptimisationGoals({ conversationId: null }));
    const startSource = hook.result.current.startOptimisationGoalsSource;
    act(() => hook.result.current.chooseGoals(["COST"]));
    act(() => {
      startSource.readOptimisationGoalsForStart();
    });
    act(() => startSource.reportStartFailed?.());
    expect(hook.result.current.chosenGoals).toEqual(["COST"]);
    expect(startSource.readOptimisationGoalsForStart()).toEqual(["COST"]);

    act(() => hook.result.current.chooseGoals(["QUALITY"]));
    act(() => startSource.reportStartFailed?.());
    expect(hook.result.current.chosenGoals).toEqual(["QUALITY"]);
    expect(startSource.readOptimisationGoalsForStart()).toEqual(["QUALITY"]);
    // a reset while the start runs: its failure gives nothing back
    act(() => hook.result.current.resetGoals());
    act(() => startSource.reportStartFailed?.());
    expect(hook.result.current.chosenGoals).toBeNull();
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
