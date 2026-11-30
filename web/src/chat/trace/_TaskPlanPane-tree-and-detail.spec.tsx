// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { mapWireTraceStep } from "../../client/http/agents-http-trace-mappers";
import type { ConversationTraceTaskPlanItem } from "../../contract/conversation-trace";
import { buildSpecStep, buildSpecTurn } from "./_conversation-trace.spec-helper";
import { buildTaskPlanTree, readDefaultExpandedKeys, readNeighbours, readVisibleNodes } from "./task-plan-tree";
import { TaskPlanPane } from "./TaskPlanPane";
import { collectTraceTaskPlan } from "./trace-collect";

afterEach(cleanup);

const item = (numberPath: string, title: string, shownStatus: string, extra: Partial<ConversationTraceTaskPlanItem> = {}): ConversationTraceTaskPlanItem => ({
  key: numberPath,
  numberPath,
  depth: numberPath.split(".").length - 1,
  title,
  status: shownStatus,
  shownStatus,
  ...extra,
});

/** The ticket plan of the boards: 1 done (folded), 2 running with 2.4, 3 open. */
const ticketPlan = (state24 = "open", extra24: Partial<ConversationTraceTaskPlanItem> = {}): ConversationTraceTaskPlanItem[] => [
  item("1", "Read the ticket and the account", "done"),
  item("1.1", "Read the ticket", "done", { statusNote: "Ride of Friday is missing" }),
  item("1.2", "Find the account", "done"),
  item("2", "Check the rides since Thursday", state24 === "blocked" ? "open" : "open", { status: "open" }),
  item("2.1", "Load the rides", "done", { statusNote: "6 rides since Thursday" }),
  item("2.2", "Check overlaps", "done"),
  item("2.3", "Look at the GPS track", "done"),
  item("2.4", "Create the ride again", state24, { isSeeded: true, closesItself: true, ...extra24 }),
  item("2.5", "Recount the campaign km", "not_applicable", { statusNote: "No campaign with a km goal" }),
  item("3", "Answer Meerkatze", "open"),
  item("3.1", "Write the answer", "open"),
  item("3.2", "Close the ticket", "open"),
];

describe("the tree of the task plan", () => {
  it("counts the leaves, names the running step and opens only what is not closed", () => {
    const tree = buildTaskPlanTree(ticketPlan());
    expect(tree.leafCount).toBe(9);
    expect(tree.closedLeafCount).toBe(6);
    expect(tree.running?.key).toBe("2.4");
    expect(tree.byKey.get("2")?.state).toBe("running");
    expect([tree.byKey.get("2")?.closedLeafCount, tree.byKey.get("2")?.leafCount]).toEqual([4, 5]);
    expect(tree.currentTopLevelPosition).toBe(2);
    const expanded = readDefaultExpandedKeys(tree);
    expect([...expanded].sort()).toEqual(["2", "3"]);
    expect(readVisibleNodes(tree, expanded).map((node) => node.key)).toEqual(["1", "2", "2.1", "2.2", "2.3", "2.4", "2.5", "3", "3.1", "3.2"]);
    expect(readNeighbours(tree, "2.1")).toMatchObject({ previous: { key: "2" }, next: { key: "2.2" } });
  });

  it("derives a container from its subtasks for a server that sends no shown status", () => {
    const tree = buildTaskPlanTree([
      { key: "1", numberPath: "1", depth: 0, title: "Container", status: "open" },
      { key: "1.1", numberPath: "1.1", depth: 1, title: "Leaf", status: "blocked" },
      { key: "2", numberPath: "2", depth: 0, title: "Done container", status: "open" },
      { key: "2.1", numberPath: "2.1", depth: 1, title: "Leaf", status: "done" },
    ]);
    expect(tree.byKey.get("1")?.state).toBe("blocked");
    expect(tree.byKey.get("2")?.state).toBe("done");
    expect(tree.running).toBeNull();
  });
});

describe("the work plan with its detail view", () => {
  it("shows the part progress of a container, folds a done branch and unfolds it on demand", () => {
    render(<TaskPlanPane title="Rides of Meerkatze" items={ticketPlan()} />);
    expect(screen.getByText("6 of 9 done")).toBeTruthy();
    expect(screen.getByText("4/5")).toBeTruthy();
    expect(screen.queryByText("Read the ticket")).toBeNull();
    const running = document.querySelector('[data-plan-item-key="2.4"]');
    expect(running?.getAttribute("data-plan-item-state")).toBe("next");
    expect(running?.getAttribute("aria-current")).toBe("step");
    fireEvent.click(screen.getAllByRole("button", { name: "Show the subtasks" })[0]);
    expect(screen.getByText("Read the ticket")).toBeTruthy();
  });

  it("opens an item's details and walks to the parent, the neighbours and back to the plan", () => {
    render(<TaskPlanPane title="Rides of Meerkatze" items={ticketPlan("open", { statusNote: null })} />);
    fireEvent.click(within(document.querySelector('[data-plan-item-key="2.4"]') as HTMLElement).getByTestId("trace-task-plan-row"));
    const detail = screen.getByTestId("trace-task-plan-detail");
    expect(within(detail).getByTestId("trace-task-plan-detail-title").textContent).toBe("Create the ride again");
    expect(within(detail).getByText("Closes itself")).toBeTruthy();
    expect(within(detail).getByText("Seeded from the purpose")).toBeTruthy();

    fireEvent.click(within(detail).getByRole("button", { name: "Next step" }));
    expect(within(detail).getByTestId("trace-task-plan-detail-title").textContent).toBe("Recount the campaign km");
    expect(within(detail).getByText("No campaign with a km goal")).toBeTruthy();

    fireEvent.click(within(detail).getByTitle("Parent step"));
    expect(within(detail).getByTestId("trace-task-plan-detail-title").textContent).toBe("Check the rides since Thursday");
    expect(within(detail).getByText("4/5")).toBeTruthy();
    // the running step below names itself in the container's state
    expect(within(detail).getByText("2.4 Create the ride again")).toBeTruthy();

    fireEvent.click(within(detail).getByRole("button", { name: "Plan" }));
    expect(within(detail).getByTestId("trace-task-plan-detail-title").textContent).toBe("Rides of Meerkatze");
    expect(within(detail).getByText("6 of 9 steps")).toBeTruthy();

    fireEvent.click(within(detail).getByRole("button", { name: "Close" }));
    expect(screen.queryByTestId("trace-task-plan-detail")).toBeNull();
  });

  it("names a block that waits for the owner, with its reason, and the debug fields and rejections that are sent", () => {
    const items = ticketPlan("blocked", {
      statusNote: "Overlaps the Strava import",
      requiresUserAction: true,
      retryable: true,
      instruction: "Create the ride again with the times the rider names",
      declarations: [{ name: "doneRequiresToolCall", kind: "text", value: "createActivity" }],
    });
    const rejections = [
      { line: 'Key "2.4" closes itself when done', itemKey: "2.4", toolName: "set_task_status", source: { turnNumber: 3, turnMessageId: 30, stepKey: "s", stepId: null, startedAt: null } },
      { line: 'Key "9" does not exist in your plan.', itemKey: "9", toolName: "update_task_plan", source: { turnNumber: 3, turnMessageId: 30, stepKey: "s", stepId: null, startedAt: null } },
    ];
    render(<TaskPlanPane items={items} rejections={rejections} />);
    expect(screen.getAllByText("Waits for you").length).toBeGreaterThan(0);
    expect(screen.getByText("6 of 9 done · 1 blocked")).toBeTruthy();
    fireEvent.click(within(document.querySelector('[data-plan-item-key="2.4"]') as HTMLElement).getByTestId("trace-task-plan-row"));
    const detail = screen.getByTestId("trace-task-plan-detail");
    expect(within(detail).getByText("Overlaps the Strava import")).toBeTruthy();
    expect(within(detail).getByText("Can be tried again")).toBeTruthy();
    expect(within(detail).getByText("Create the ride again with the times the rider names")).toBeTruthy();
    expect(within(detail).getByText("createActivity")).toBeTruthy();
    expect(within(detail).getByText('Key "2.4" closes itself when done')).toBeTruthy();
    expect(within(detail).queryByText('Key "9" does not exist in your plan.')).toBeNull();
    expect(within(detail).getAllByText("Debug").length).toBe(3);
  });

  it("shows the result of a finished plan with the note of every step", () => {
    const done = ticketPlan("done", { statusNote: "Ride Fri 16:40–17:35 created" }).map((entry) =>
      entry.shownStatus === "open" ? { ...entry, status: "done", shownStatus: "done" } : entry,
    );
    render(<TaskPlanPane title="Rides of Meerkatze" items={done} />);
    expect(screen.getByText("9 of 9 done")).toBeTruthy();
    fireEvent.click(screen.getByTestId("trace-task-plan-details"));
    const detail = screen.getByTestId("trace-task-plan-detail");
    expect(within(detail).getByText("Finished")).toBeTruthy();
    expect(within(detail).getByText("Result")).toBeTruthy();
    expect(within(detail).getByText("· Ride Fri 16:40–17:35 created")).toBeTruthy();
  });

  it("keeps a long title to two lines in the head and shows it whole in the plan details", () => {
    const title = "Bereite bitte in der Sandbox die Logos aus meinem Drive auf, nach deinen Logo-Rezepten…";
    render(<TaskPlanPane title={title} items={ticketPlan()} />);
    const head = screen.getByTitle(title);
    // the stylesheet clamps it (two lines, ellipsis); the full text is its tooltip
    expect(head.className).toMatch(/title/);
    expect(head.textContent).toBe(title);
    fireEvent.click(screen.getByTestId("trace-task-plan-details"));
    expect(screen.getByTestId("trace-task-plan-detail-title").textContent).toBe(title);
  });

  it("leads from the detail view to the plan update that last changed the item", () => {
    const onSelectItem = vi.fn();
    const source = { turnNumber: 2, turnMessageId: 20, stepKey: "21:TASK_PLAN", stepId: "m21.plan", startedAt: "2026-11-30 10:06:00" };
    render(<TaskPlanPane items={ticketPlan()} itemSources={{ "2.4": source }} itemFirstSources={{ "2.4": { ...source, turnNumber: 1 } }} onSelectItem={onSelectItem} />);
    fireEvent.click(within(document.querySelector('[data-plan-item-key="2.4"]') as HTMLElement).getByTestId("trace-task-plan-row"));
    expect(screen.getByText(/^Turn 1 · /)).toBeTruthy();
    fireEvent.click(screen.getByTestId("trace-task-plan-item-link"));
    expect(onSelectItem).toHaveBeenCalledWith(expect.objectContaining({ key: "2.4" }), source);
  });
});

describe("the plan of the trace", () => {
  it("keeps when an item first appeared, when it last changed and the rejections of refused plan calls", () => {
    const first = buildSpecStep(101, { key: "101:TASK_PLAN", stepId: "m101.plan", kind: "TASK_PLAN", toolName: "update_task_plan", taskPlanItems: [item("1", "Read", "open")] });
    const second = buildSpecStep(201, {
      key: "201:TASK_PLAN",
      stepId: "m201.plan",
      kind: "TASK_PLAN",
      toolName: "set_task_status",
      startedAt: "2026-11-30 10:06:00",
      taskPlanItems: [item("1", "Read", "done", { statusNote: "Read it" })],
      taskPlanRejections: [{ line: 'Key "1" closes itself', itemKey: "1" }],
    });
    const plan = collectTraceTaskPlan([buildSpecTurn(1, 100, 0, { steps: [first] }), buildSpecTurn(2, 200, 10, { steps: [second] })]);
    expect(plan?.itemFirstSources["1"]).toMatchObject({ turnNumber: 1, stepId: "m101.plan" });
    expect(plan?.itemSources["1"]).toMatchObject({ turnNumber: 2, stepId: "m201.plan", startedAt: "2026-11-30 10:06:00" });
    expect(plan?.rejections).toEqual([
      expect.objectContaining({ line: 'Key "1" closes itself', itemKey: "1", toolName: "set_task_status", source: expect.objectContaining({ turnNumber: 2 }) }),
    ]);
  });

  it("maps the item details and the rejections of the wire", () => {
    const step = mapWireTraceStep(
      {
        kind: "TASK_PLAN",
        taskPlanItems: {
          elements: [
            {
              key: "1",
              numberPath: "1",
              depth: 0,
              title: "Create the ride",
              status: "blocked",
              shownStatus: "blocked",
              statusNote: "Overlaps",
              requiresUserAction: true,
              isSeeded: true,
              closesItself: true,
              skillNames: ["Support.Rides"],
              declarations: { elements: [{ name: "doneRequiresToolCall", kind: "text", value: "createActivity" }] },
              evidenceMessageIndex: 7,
            },
          ],
        },
        taskPlanRejections: { elements: [{ line: 'Key "2" does not exist', itemKey: "2" }] },
      },
      4,
    );
    expect(step?.taskPlanItems[0]).toMatchObject({
      shownStatus: "blocked",
      statusNote: "Overlaps",
      requiresUserAction: true,
      retryable: false,
      isSeeded: true,
      closesItself: true,
      skillNames: ["Support.Rides"],
      declarations: [{ name: "doneRequiresToolCall", kind: "text", value: "createActivity" }],
      evidenceMessageIndex: 7,
      instruction: null,
    });
    expect(step?.taskPlanRejections).toEqual([{ line: 'Key "2" does not exist', itemKey: "2" }]);
  });
});
