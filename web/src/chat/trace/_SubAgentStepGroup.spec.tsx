// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { SPEC_SUB_AGENTS } from "./_trace-fixtures";
import { describeSubAgentCounts, SubAgentStepGroup } from "./SubAgentStepGroup";
import { createTraceFormat } from "./trace-format";

afterEach(cleanup);

/**
 * The sub-agent group: the head counts the sub-agents by state, each row opens to the task, the result and the link
 * to the sub-agent's conversation, the verbose view adds model and cost, and a waiting row names the deadline. A
 * counted text is the package's singular key ("3 sub-agents"); the host's translation gives the plural.
 */
describe("SubAgentStepGroup", () => {
  const format = createTraceFormat("en-US", "UTC");

  it("counts the sub-agents by state", () => {
    expect(describeSubAgentCounts(SPEC_SUB_AGENTS, format)).toBe("3 sub-agents · 2 done · 1 running");
    expect(describeSubAgentCounts(SPEC_SUB_AGENTS.slice(0, 1), format)).toBe("1 sub-agent · 1 done");
    expect(
      describeSubAgentCounts(
        [
          { label: "a", status: "FAILED" },
          { label: "b", status: "QUEUED" },
          { label: "c", status: "CANCELLED" },
          { label: "d", runs: [{ status: "RUNNING" }] },
        ],
        format,
      ),
    ).toBe("4 sub-agents · 1 running · 1 waiting · 1 failed · 1 cancelled");
  });

  it("names a background job that runs one tool as a job, without a 0 ms run time and a 0 cost", () => {
    render(
      <SubAgentStepGroup
        viewMode="verbose"
        defaultOpenSubAgentIndex={0}
        subAgents={[
          {
            number: 3,
            label: "Count the challenges",
            taskKind: "toolRun",
            toolName: "findChallenges",
            taskText: "Background job: run tool findChallenges",
            costInUsd: 0,
            runs: [{ runNumber: 1, status: "COMPLETED", startedAt: "2026-11-28 10:00:00", finishedAt: "2026-11-28 10:00:00" }],
          },
        ]}
      />,
    );
    const row = screen.getByTestId("trace-sub-agent");
    expect(row.textContent).toContain("Background job: runs the tool findChallenges");
    expect(row.textContent).not.toContain("0 ms");
    expect(row.textContent).not.toContain("$0.00");
    expect(row.textContent).not.toContain("COMPLETED");
  });

  it("folds one row per sub-agent under a head with the counts", () => {
    render(<SubAgentStepGroup subAgents={SPEC_SUB_AGENTS} />);
    const head = within(screen.getByTestId("trace-sub-agent-group-head")).getAllByRole("button")[0];
    expect(head.getAttribute("aria-label")).toBe("3 sub-agents · 2 done · 1 running");
    expect(head.getAttribute("aria-expanded")).toBe("false");
    fireEvent.click(head);
    const rows = screen.getAllByTestId("trace-sub-agent");
    expect(rows).toHaveLength(3);
    expect(rows[0].textContent).toContain("#1 Check the price list");
    expect(rows[0].textContent).toContain("38 s");
    expect(within(rows[2]).getByRole("img", { name: "Running" })).toBeTruthy();
  });

  it("opens a sub-agent to its task, its result, the link to its conversation and its trace", () => {
    const openChildConversation = vi.fn();
    render(
      <SubAgentStepGroup
        subAgents={SPEC_SUB_AGENTS}
        defaultOpen
        defaultOpenSubAgentIndex={0}
        openChildConversation={openChildConversation}
        renderChildTrace={(childConversationId) => <p>trace of {childConversationId}</p>}
      />,
    );
    const row = screen.getAllByTestId("trace-sub-agent")[0];
    expect(row.textContent).toContain("Compare the price list with the offer.");
    expect(row.textContent).toContain("The price list matches.");
    expect(row.textContent).toContain("Research.Web");
    // Model, cost and tokens belong to the verbose view.
    expect(row.textContent).not.toContain("model-small");
    expect(within(row).getByTestId("trace-sub-agent-child-trace").textContent).toBe("trace of 9001");
    fireEvent.click(within(row).getByRole("button", { name: "Open conversation #9001" }));
    expect(openChildConversation).toHaveBeenCalledWith(9001);
  });

  it("adds model, cost and tokens in the verbose view, opens the group and links by route", () => {
    render(
      <SubAgentStepGroup
        subAgents={SPEC_SUB_AGENTS}
        viewMode="verbose"
        defaultOpenSubAgentIndex={0}
        buildChildConversationHref={(childConversationId) => `/conversations/${childConversationId}`}
      />,
    );
    const row = screen.getAllByTestId("trace-sub-agent")[0];
    expect(row.textContent).toContain("model-small");
    expect(row.textContent).toContain("$0.004");
    expect(row.textContent).toContain("12K in · 600 out");
    expect(within(row).getByRole("link", { name: "Open conversation #9001" }).getAttribute("href")).toBe("/conversations/9001");
  });

  it("names the model as the catalog does when the server sends its label", () => {
    render(
      <SubAgentStepGroup
        viewMode="verbose"
        defaultOpenSubAgentIndex={0}
        subAgents={[{ number: 1, label: "Check the ride", modelName: "OPENAI.GPT6_LUNA", modelLabel: "GPT-6 Luna", runs: [{ runNumber: 1, status: "COMPLETED" }] }]}
      />,
    );
    const row = screen.getByTestId("trace-sub-agent");
    expect(row.textContent).toContain("GPT-6 Luna");
    expect(row.textContent).not.toContain("GPT6 LUNA");
  });

  it("shows a waiting row with the deadline and renders nothing in the summary view", () => {
    const { rerender, container } = render(
      <SubAgentStepGroup subAgents={SPEC_SUB_AGENTS} waiting={{ deadlineAt: "2026-11-28 10:30:00", wakeConditionText: "wakes when all are done" }} />,
    );
    const waiting = screen.getByTestId("trace-sub-agents-waiting");
    expect(waiting.textContent).toContain("Waiting for the sub-agents");
    expect(waiting.textContent).toContain("wakes when all are done");
    // The owner's time zone of the specs is Europe/Berlin: 10:30 UTC is 11:30 there.
    expect(waiting.textContent).toMatch(/Deadline 11:30/);

    rerender(<SubAgentStepGroup subAgents={SPEC_SUB_AGENTS} viewMode="summary" />);
    expect(container.firstChild).toBeNull();
  });

  it("is the row alone for one sub-agent", () => {
    render(<SubAgentStepGroup subAgents={SPEC_SUB_AGENTS.slice(0, 1)} />);
    expect(screen.queryByTestId("trace-sub-agent-group-head")).toBeNull();
    expect(screen.getAllByTestId("trace-sub-agent")).toHaveLength(1);
  });
});
