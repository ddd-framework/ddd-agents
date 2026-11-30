// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { buildSpecStep, buildSpecTurn } from "./_conversation-trace.spec-helper";
import { TaskPlanPane } from "./TaskPlanPane";
import { collectTraceTaskPlan } from "./trace-collect";
import { focusTraceStep, TRACE_HIGHLIGHT_ATTRIBUTE } from "./trace-step-focus";

afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

const planItem = (key: string, numberPath: string, title: string, status: string) => ({ key, numberPath, depth: 0, title, status });

const planStep = (messageId: number, items: ReturnType<typeof planItem>[]) =>
  buildSpecStep(messageId, {
    key: `${messageId}:TASK_PLAN`,
    stepId: `m${messageId}.plan`,
    kind: "TASK_PLAN",
    toolName: "update_task_plan",
    effect: null,
    taskPlanTitle: "Report",
    taskPlanItems: items,
    taskPlanItemCount: items.length,
    taskPlanOpenItemCount: items.filter((item) => item.status !== "done").length,
  });

/** The work plan beside the chat: shown only with a plan, every item with its state, each leading to its step. */
describe("the work plan", () => {
  it("is not offered for a conversation without a plan (no snapshot to show)", () => {
    expect(collectTraceTaskPlan([buildSpecTurn(1, 100, 0, { steps: [buildSpecStep(101)] })])).toBeNull();
  });

  it("lists the items with their states", () => {
    const turns = [
      buildSpecTurn(1, 100, 0, { steps: [planStep(101, [planItem("a", "1", "Read the numbers", "open"), planItem("b", "2", "Write the report", "open")])] }),
      buildSpecTurn(2, 200, 10, { steps: [planStep(201, [planItem("a", "1", "Read the numbers", "done"), planItem("b", "2", "Write the report", "in_progress")])] }),
    ];
    const plan = collectTraceTaskPlan(turns);
    expect(plan).not.toBeNull();
    render(<TaskPlanPane title={plan?.title} items={plan?.items ?? []} itemSources={plan?.itemSources} onSelectItem={() => undefined} />);
    const states = screen.getAllByRole("listitem").map((item) => item.getAttribute("data-plan-item-state"));
    expect(states).toEqual(["done", "next"]);
    expect(screen.getByText("Read the numbers")).toBeTruthy();
  });

  it("leads an item to the plan update that last changed it, and that step is scrolled to and highlighted", () => {
    const turns = [
      buildSpecTurn(1, 100, 0, { steps: [planStep(101, [planItem("a", "1", "Read the numbers", "open"), planItem("b", "2", "Write the report", "open")])] }),
      buildSpecTurn(2, 200, 10, { steps: [planStep(201, [planItem("a", "1", "Read the numbers", "done"), planItem("b", "2", "Write the report", "open")])] }),
    ];
    const plan = collectTraceTaskPlan(turns);
    // "a" changed in turn 2, "b" is unchanged since turn 1
    expect(plan?.itemSources.a).toMatchObject({ turnNumber: 2, turnMessageId: 200, stepKey: "201:TASK_PLAN", stepId: "m201.plan" });
    expect(plan?.itemSources.b).toMatchObject({ turnNumber: 1, stepId: "m101.plan" });

    const onSelectItem = vi.fn();
    render(<TaskPlanPane items={plan?.items ?? []} itemSources={plan?.itemSources} onSelectItem={onSelectItem} />);
    // the link to the step sits in the detail view of the item
    fireEvent.click(screen.getAllByTestId("trace-task-plan-row")[0]);
    fireEvent.click(screen.getByTestId("trace-task-plan-item-link"));
    expect(onSelectItem).toHaveBeenCalledWith(expect.objectContaining({ key: "a" }), plan?.itemSources.a);

    vi.useFakeTimers();
    const host = document.createElement("div");
    host.innerHTML = '<div data-trace-turn-number="2"><div data-trace-step-anchor="m201.plan"></div></div>';
    document.body.appendChild(host);
    const row = host.querySelector<HTMLElement>('[data-trace-step-anchor="m201.plan"]');
    const scrollIntoView = vi.fn();
    if (row) row.scrollIntoView = scrollIntoView;
    expect(focusTraceStep(document, plan!.itemSources.a)).toBe(true);
    expect(scrollIntoView).toHaveBeenCalled();
    expect(row?.getAttribute(TRACE_HIGHLIGHT_ATTRIBUTE)).toBe("true");
    vi.advanceTimersByTime(2500);
    expect(row?.hasAttribute(TRACE_HIGHLIGHT_ATTRIBUTE)).toBe(false);
    // a step the view does not draw: its turn instead
    expect(focusTraceStep(document, { turnNumber: 2, turnMessageId: 200, stepKey: "x", stepId: "m999.plan" })).toBe(true);
    expect(host.firstElementChild?.getAttribute(TRACE_HIGHLIGHT_ATTRIBUTE)).toBe("true");
    host.remove();
  });

  it("counts a blocked item apart, never as done, and fills the meter with the done items only", () => {
    const items = [
      planItem("a", "1", "Read the numbers", "done"),
      planItem("b", "2", "Check the totals", "done"),
      planItem("c", "3", "Ask for the export", "not_applicable"),
      planItem("d", "4", "Write the report", "done"),
      planItem("e", "5", "Send the report", "blocked"),
    ];
    // an older server names only the open items (0): "total minus open" counted the blocked item done
    const olderServerStep = { ...planStep(101, items), taskPlanOpenItemCount: 0 };
    const plan = collectTraceTaskPlan([buildSpecTurn(1, 100, 0, { steps: [olderServerStep] })]);
    expect(plan).toMatchObject({ itemCount: 5, doneCount: 4, blockedCount: 1 });
    // the server's own counts win over the items
    const serverStep = { ...planStep(201, items), taskPlanOpenItemCount: 0, taskPlanDoneItemCount: 4, taskPlanBlockedItemCount: 1 };
    expect(collectTraceTaskPlan([buildSpecTurn(2, 200, 0, { steps: [serverStep] })])).toMatchObject({ doneCount: 4, blockedCount: 1 });

    render(<TaskPlanPane title={plan?.title} items={plan?.items ?? []} itemCount={plan?.itemCount} doneCount={plan?.doneCount} blockedCount={plan?.blockedCount} />);
    expect(screen.getByText("4 of 5 done · 1 blocked")).toBeTruthy();
    const meter = screen.getByRole("progressbar");
    expect(meter.getAttribute("aria-valuenow")).toBe("4");
    // one segment per step
    expect(meter.firstElementChild?.children.length).toBe(5);
  });

  it("counts from its items without counts, nested items left out, and names no blocked part when none is blocked", () => {
    render(
      <TaskPlanPane
        items={[
          planItem("a", "1", "Read the numbers", "done"),
          { ...planItem("a1", "1.1", "Open the file", "done"), depth: 1 },
          planItem("b", "2", "Write the report", "open"),
        ]}
      />,
    );
    expect(screen.getByText("1 of 2 done")).toBeTruthy();
    cleanup();
    render(<TaskPlanPane items={[planItem("a", "1", "Read", "blocked"), planItem("b", "2", "Write", "blocked"), planItem("c", "3", "Send", "open")]} />);
    expect(screen.getByText("0 of 3 done · 2 blocked")).toBeTruthy();
  });

  it("without a handler the items stay plain text", () => {
    render(<TaskPlanPane items={[planItem("a", "1", "Read the numbers", "open")]} />);
    expect(screen.queryByTestId("trace-task-plan-item-link")).toBeNull();
  });
});
