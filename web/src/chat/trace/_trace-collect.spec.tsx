// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { buildSpecStep, buildSpecTurn } from "./_conversation-trace.spec-helper";
import { ChangedRecordsList, describeChangedFieldName, describeChangedRecord } from "./ChangedRecordsList";
import { TaskPlanPane } from "./TaskPlanPane";
import { collectTraceChangedRecords, collectTraceTaskPlan } from "./trace-collect";

afterEach(cleanup);

const planItem = (key: string, numberPath: string, title: string, status: string, depth = 0) => ({ key, numberPath, depth, title, status });

const planStep = (messageId: number, items: ReturnType<typeof planItem>[], openItemCount: number | null = null) =>
  buildSpecStep(messageId, {
    key: `${messageId}:TASK_PLAN`,
    kind: "TASK_PLAN",
    toolName: "update_task_plan",
    effect: null,
    taskPlanTitle: "Support.Ticket",
    taskPlanItems: items,
    taskPlanItemCount: items.length,
    taskPlanOpenItemCount: openItemCount ?? items.filter((item) => item.status !== "done" && item.status !== "not_applicable").length,
  });

/** What the pane beside the chat reads of the whole conversation: its task plan as it stands, and its writing tool calls. */
describe("collectTraceTaskPlan", () => {
  it("answers null for turns without a plan update", () => {
    expect(collectTraceTaskPlan([])).toBeNull();
    expect(collectTraceTaskPlan([buildSpecTurn(1, 100, 0)])).toBeNull();
  });

  it("reads the newest plan update of the newest turn that has one", () => {
    const olderItems = [planItem("a", "1", "Read the ticket", "open"), planItem("b", "2", "Answer", "open")];
    const newerItems = [planItem("a", "1", "Read the ticket", "done"), planItem("b", "2", "Answer", "open"), planItem("c", "3", "Close", "not_applicable")];
    const turns = [
      buildSpecTurn(1, 100, 0, { steps: [planStep(101, olderItems)] }),
      buildSpecTurn(2, 200, 10, { steps: [planStep(201, olderItems), buildSpecStep(202), planStep(203, newerItems)] }),
      buildSpecTurn(3, 300, 20),
    ];
    const plan = collectTraceTaskPlan(turns);
    expect(plan).toMatchObject({ turnNumber: 2, turnMessageId: 200, stepKey: "203:TASK_PLAN", title: "Support.Ticket", itemCount: 3, doneCount: 2 });
    expect(plan?.items.map((item) => item.status)).toEqual(["done", "open", "not_applicable"]);
  });

  it("keeps the counts of a plan whose items the trace does not name, and skips a plan step without a plan", () => {
    const countsOnly = buildSpecStep(101, { key: "101:TASK_PLAN", kind: "TASK_PLAN", taskPlanTitle: "Report", taskPlanItemCount: 5, taskPlanOpenItemCount: 2 });
    const empty = buildSpecStep(102, { key: "102:TASK_PLAN", kind: "TASK_PLAN", taskPlanItemCount: null });
    expect(collectTraceTaskPlan([buildSpecTurn(1, 100, 0, { steps: [countsOnly, empty] })])).toMatchObject({ title: "Report", items: [], itemCount: 5, doneCount: 3 });
  });
});

describe("collectTraceChangedRecords", () => {
  const reference = { argumentName: "activityId", id: 991204 };
  const turns = [
    buildSpecTurn(1, 100, 0, {
      steps: [
        buildSpecStep(101),
        buildSpecStep(102, { toolName: "createActivity", toolNameInWords: "create activity", effect: "WRITE", stepId: "m102.tool", entityReferences: [reference] }),
        buildSpecStep(103, { toolName: "runCommand", effect: "WORKSPACE" }),
        buildSpecStep(104, { toolName: "deleteActivity", toolNameInWords: "delete activity", effect: "DELETE", isRefused: true }),
      ],
    }),
    buildSpecTurn(2, 200, 10, {
      steps: [
        buildSpecStep(201, { toolName: "deleteActivity", toolNameInWords: "delete activity", effect: "DELETE", isHeldForConsent: true }),
        buildSpecStep(202, { toolName: "updateTicket", toolNameInWords: "update ticket", effect: "WRITE", status: "FAILED" }),
        buildSpecStep(203, { kind: "SKILL_LOAD", effect: "WRITE" }),
      ],
    }),
  ];

  it("lists the writing and deleting tool calls newest first, without reads, workspace calls, refused calls and other kinds", () => {
    const records = collectTraceChangedRecords(turns);
    expect(records.map((record) => [record.turnNumber, record.toolName, record.effect, record.state])).toEqual([
      [2, "updateTicket", "WRITE", "failed"],
      [2, "deleteActivity", "DELETE", "waiting"],
      [1, "createActivity", "WRITE", "done"],
    ]);
    expect(records[2]).toMatchObject({ stepId: "m102.tool", messageId: 102, turnMessageId: 100, entityReferences: [reference] });
    expect(new Set(records.map((record) => record.key)).size).toBe(3);
  });

  it("draws one row per call with its marks, the chips of its records and the link to its step", () => {
    render(
      <ChangedRecordsList
        records={collectTraceChangedRecords(turns)}
        describeEntity={(entity) => ({ label: `Activity #${entity.id}`, href: `/activities/${entity.id}` })}
        buildStepHref={(record) => (record.stepId ? `/analysis?step=${record.stepId}` : null)}
      />,
    );
    const rows = within(screen.getByTestId("trace-changed-records")).getAllByRole("listitem");
    expect(rows).toHaveLength(3);
    expect(rows[0].getAttribute("data-record-state")).toBe("failed");
    expect(rows[0].textContent).toContain("update ticket");
    expect(rows[0].textContent).toContain("Failed");
    expect(rows[1].textContent).toContain("deletes data");
    expect(rows[1].textContent).toContain("waits for approval");
    expect(within(rows[2]).getByText("Activity #991204").closest("a")?.getAttribute("href")).toBe("/activities/991204");
    expect(within(rows[2]).getByText("Open in analysis").closest("a")?.getAttribute("href")).toBe("/analysis?step=m102.tool");
    // A row without a step id offers no link.
    expect(within(rows[0]).queryByText("Open in analysis")).toBeNull();
  });

  it("draws nothing without a record", () => {
    const { container } = render(<ChangedRecordsList records={[]} />);
    expect(container.firstChild).toBeNull();
  });

  it("puts a change set per written record under its call, each field before and after", () => {
    const changedTurns = [
      buildSpecTurn(1, 100, 0, {
        steps: [
          buildSpecStep(102, {
            toolName: "createSupportDirective",
            effect: "WRITE",
            recordChanges: [
              {
                operation: "CHANGED",
                tableName: "SupportDirectives",
                recordId: 41,
                fieldChanges: [
                  { fieldName: "status", before: "OPEN", after: "RETIRED", isCut: false },
                  { fieldName: "validUntil", before: null, after: "2026-12-01", isCut: false },
                ],
                omittedFieldCount: 2,
              },
              { operation: "CREATED", tableName: "Notes", recordId: null, fieldChanges: [{ fieldName: "text", before: null, after: "Hi", isCut: false }], omittedFieldCount: 0 },
            ],
            omittedRecordChangeCount: 3,
          }),
        ],
      }),
    ];
    const records = collectTraceChangedRecords(changedTurns);
    expect(records[0].recordChanges).toHaveLength(2);
    render(
      <ChangedRecordsList
        records={records}
        describeRecord={(tableName, recordId) => (tableName === "SupportDirectives" ? `Directive #${recordId}` : null)}
      />,
    );
    const changeSets = screen.getAllByTestId("trace-change-set");
    expect(changeSets).toHaveLength(2);
    expect(changeSets[0].textContent).toContain("Directive #41");
    expect(changeSets[0].textContent).toContain("changed");
    expect(changeSets[0].textContent).toContain("valid until");
    expect(changeSets[0].textContent).toContain("OPEN");
    expect(changeSets[0].textContent).toContain("RETIRED");
    expect(changeSets[0].textContent).toContain("2 more fields");
    expect(changeSets[1].textContent).toContain("Notes");
    expect(changeSets[1].textContent).toContain("created");
    expect(screen.getByTestId("trace-changed-records").textContent).toContain("3 more records");
  });

  it("reads a stored column and table name in words", () => {
    expect(describeChangedFieldName("validUntil")).toBe("valid until");
    expect(describeChangedFieldName("aiModelName")).toBe("ai model name");
    expect(describeChangedFieldName("rejection_reason")).toBe("rejection reason");
    expect(describeChangedRecord("SupportDirectives", 41)).toBe("Support directives 41");
    expect(describeChangedRecord("Notes", null)).toBe("Notes");
  });
});

describe("TaskPlanPane", () => {
  it("shows the plan with its counts and the state of every item, the first open one as up next", () => {
    render(
      <TaskPlanPane
        title="Support.Ticket"
        items={[
          planItem("a", "1", "Read the ticket", "done"),
          planItem("b", "2", "Check the uploads", "blocked"),
          planItem("c", "2.1", "Find the overlap", "open", 1),
          planItem("d", "3", "Answer", "open"),
          planItem("e", "4", "Escalate", "not_applicable"),
        ]}
      />,
    );
    const pane = screen.getByTestId("trace-task-plan-pane");
    expect(pane.textContent).toContain("Support.Ticket");
    // the steps (leaves) are counted: 2.1 stands for 2, covered by its blocked container, the blocked one apart
    expect(pane.textContent).toContain("2 of 4 done · 1 blocked");
    expect(within(pane).getByRole("progressbar").getAttribute("aria-valuenow")).toBe("2");
    const states = within(pane)
      .getAllByRole("listitem")
      .map((item) => item.getAttribute("data-plan-item-state"));
    expect(states).toEqual(["done", "blocked", "blocked", "next", "skipped"]);
    expect(within(pane).getAllByRole("listitem")[3].getAttribute("aria-current")).toBe("step");
    expect(within(pane).getAllByRole("listitem")[2].style.paddingLeft).toBe("22px");
  });

  it("shows the counts alone for a plan whose items are not known", () => {
    render(<TaskPlanPane items={[]} itemCount={5} doneCount={3} />);
    const pane = screen.getByTestId("trace-task-plan-pane");
    expect(pane.textContent).toContain("3 of 5 done");
    expect(within(pane).queryAllByRole("listitem")).toHaveLength(0);
  });
});
