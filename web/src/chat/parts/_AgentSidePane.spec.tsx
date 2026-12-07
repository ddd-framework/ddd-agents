// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { BackgroundTask } from "../trace/BackgroundTasksList";
import type { TraceTaskPlanSnapshot } from "../trace/trace-collect";
import {
  type AgentSidePaneContent,
  AgentSidePaneBody,
  AgentSidePaneTabs,
  agentSidePaneCountsOf,
  agentSidePaneTabIdsOf,
  agentSidePaneTabLabelOf,
  agentSidePaneTabsOf,
} from "./AgentSidePane";
import { installMarkingTexts } from "./chat-parts.spec-helper";

const task = (key: string, state: BackgroundTask["state"]): BackgroundTask => ({ key, type: "subAgent", title: `Task ${key}`, state });

const plan: TraceTaskPlanSnapshot = {
  turnNumber: 3,
  turnMessageId: 30,
  stepKey: "s1",
  title: "Prepare the report",
  items: [],
  itemCount: 4,
  doneCount: 1,
  blockedCount: 0,
  updatedAt: null,
  itemSources: {},
  itemFirstSources: {},
  rejections: [],
};

const content = (overrides: Partial<AgentSidePaneContent> = {}): AgentSidePaneContent => ({
  changesByTurn: [],
  changeCount: 0,
  changedRecords: [],
  changedRecordCount: 0,
  tasks: [],
  runningTaskCount: 0,
  plan: null,
  ...overrides,
});

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

describe("the tabs of the side pane", () => {
  it("offers only the tabs with something to show, in order, and the context tab only when asked", () => {
    expect(agentSidePaneTabsOf(content(), false)).toEqual([]);
    const full = content({ tasks: [task("a", "running"), task("b", "done")], runningTaskCount: 1, plan, changeCount: 2, changedRecordCount: 1 });
    expect(agentSidePaneTabsOf(full, true)).toEqual(["tasks", "plan", "changes", "context"]);
    expect(agentSidePaneCountsOf(full)).toEqual({ changes: 3, tasks: 1 });
  });

  it("draws the tab row through the host's texts and changes the tab", () => {
    const onTabChange = vi.fn();
    render(<AgentSidePaneTabs tabs={["plan", "changes", "context"]} tab="plan" onTabChange={onTabChange} counts={{ changes: 3 }} />);
    const tabs = screen.getAllByRole("tab");
    expect(tabs.map((tab) => tab.textContent)).toEqual(["[t] Work plan", "[t] Changes3", "[t] Context"]);
    expect(tabs[0].getAttribute("aria-selected")).toBe("true");
    fireEvent.click(tabs[1]);
    expect(onTabChange).toHaveBeenCalledWith("changes");
  });
});

describe("the host's tabs and labels in the side pane", () => {
  it("places the host's tabs at their position, a missing position at the end", () => {
    expect(agentSidePaneTabIdsOf(["tasks", "changes"], [{ id: "view", label: "View", position: 0 }, { id: "notes", label: "Notes" }])).toEqual([
      "view",
      "tasks",
      "changes",
      "notes",
    ]);
    expect(agentSidePaneTabIdsOf([], [{ id: "view", label: "View", position: 9 }])).toEqual(["view"]);
  });

  it("draws a host tab like a built-in one, selects it, and takes the host's labels for the built-in tabs", () => {
    const onTabChange = vi.fn();
    const { rerender } = render(
      <AgentSidePaneTabs
        tabs={["tasks", "changes"]}
        tab="tasks"
        onTabChange={onTabChange}
        extraTabs={[{ id: "view", label: "View", icon: <span data-testid="view-icon" />, count: 2, position: 0 }]}
        labels={{ tasks: "Aufgaben" }}
      />,
    );
    const tabs = screen.getAllByRole("tab");
    expect(tabs.map((tab) => tab.textContent)).toEqual(["View2", "Aufgaben", "[t] Changes"]);
    expect(screen.getByTestId("view-icon")).toBeTruthy();
    fireEvent.click(tabs[0]);
    expect(onTabChange).toHaveBeenCalledWith("view");
    rerender(<AgentSidePaneTabs tabs={[]} tab="view" onTabChange={onTabChange} extraTabs={[{ id: "view", label: "View" }]} />);
    expect(screen.getByRole("tab").getAttribute("aria-selected")).toBe("true");
    expect(agentSidePaneTabLabelOf("plan")).toBe("[t] Work plan");
    expect(agentSidePaneTabLabelOf("plan", { plan: "Plan" })).toBe("Plan");
  });

  it("renders a host tab's body through renderTab", () => {
    const renderTab = vi.fn((tabId: string) => <div data-testid="host-tab">{tabId}</div>);
    render(<AgentSidePaneBody conversationId={7} content={content()} tab="view" renderTab={renderTab} />);
    expect(screen.getByTestId("host-tab").textContent).toBe("view");
    expect(renderTab).toHaveBeenCalledWith("view");
  });
});

describe("AgentSidePaneBody", () => {
  it("shows the plan with the turn it was last updated in", () => {
    render(<AgentSidePaneBody conversationId={7} content={content({ plan })} tab="plan" />);
    expect(document.body.textContent).toContain("Prepare the report");
    expect(document.body.textContent).toContain("[t] Last updated in turn 3");
  });

  it("lists the background tasks and opens one through the host", () => {
    const onOpenTask = vi.fn();
    render(<AgentSidePaneBody conversationId={7} content={content({ tasks: [task("a", "running")] })} tab="tasks" onOpenTask={onOpenTask} />);
    fireEvent.click(screen.getByText("Task a").closest("button") as HTMLElement);
    expect(onOpenTask).toHaveBeenCalledWith(expect.objectContaining({ key: "a" }));
  });

  it("shows the changes with the note of the records list", () => {
    const record = {
      key: "3:s2",
      turnNumber: 3,
      turnMessageId: 30,
      stepId: null,
      messageId: 31,
      toolName: "updateTicket",
      toolNameInWords: "Update ticket",
      line: "Closed the ticket",
      effect: "WRITE" as const,
      state: "done" as const,
      startedAt: null,
      entityReferences: [],
      recordChanges: [],
      omittedRecordChangeCount: 0,
    };
    render(<AgentSidePaneBody conversationId={7} content={content({ changedRecords: [record], changedRecordCount: 1 })} tab="changes" />);
    expect(screen.getByTestId("agent-side-pane-changes").textContent).toContain("[t] Tool calls that change or delete data");
  });

  it("shows the context only to a debug reader: the fill and the host's breakdown", () => {
    const renderContext = vi.fn((conversationId: number, messageId: number) => <div data-testid="host-context">{`${conversationId}/${messageId}`}</div>);
    const fill = { messageId: 40, percent: 71, usedTokens: 71000, contextWindowTokens: 100000 };
    const { rerender, container } = render(
      <AgentSidePaneBody conversationId={7} content={content()} tab="context" contextMessageId={40} contextFill={fill} renderContext={renderContext} />,
    );
    expect(container.innerHTML).toBe("");
    rerender(
      <AgentSidePaneBody
        conversationId={7}
        content={content()}
        tab="context"
        contextMessageId={40}
        contextFill={fill}
        renderContext={renderContext}
        traceViewPolicy={{ maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true }}
      />,
    );
    expect(screen.getByTestId("host-context").textContent).toBe("7/40");
    expect(screen.getByTestId("trace-context-ring")).toBeTruthy();
    expect(screen.getByTestId("agent-side-pane-context").textContent).toContain("[t] of the context is in use at the newest model call.");
    rerender(<AgentSidePaneBody conversationId={7} content={content()} tab="context" contextMessageId={null} canSeeAgentDebugParts />);
    expect(screen.getByTestId("agent-side-pane-context").textContent).toBe("[t] No model call in this conversation so far.");
  });
});
