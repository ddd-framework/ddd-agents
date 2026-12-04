// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { ChangedFilesPane } from "./ChangedFilesPane";
import { ToolStepGroup, TraceStepRow } from "./ToolStepGroup";
import type { TraceHostBindings, TraceStep } from "./trace-types";

afterEach(cleanup);

/**
 * Every row of a turn opens to its details. Verbose: a decision names its kind, its status and what came of it, and
 * opens to who decided and to what was sent and answered; a model call opens to its facts and to the host's view of
 * its context; a compaction, a signal, a widget and a skill load each show what they carry. Normal: a step without
 * anything of its own opens to its plain facts. A turn that worked in the sandbox links to it, as does every changed
 * file.
 */

const DECISION_STEP: TraceStep = {
  key: "e1",
  kind: "DECISION",
  durationMs: 366,
  status: "APPLIED",
  decision: {
    site: "replyLanguage",
    siteLabel: "Reply language",
    engineLabel: "Decision model",
    status: "APPLIED",
    resultSummary: "de (written by the owner)",
    modelName: "TYPESAFE.JEV_1_13",
    durationMs: 366,
    confidence: 0.97,
    probabilities: [{ name: "de", probability: 0.97 }],
    inputJson: '{"ownerMessage":"Hallo"}',
    outputJson: '{"language":"de"}',
    outcomeJson: '{"applied":true}',
  },
};

describe("a decision row", () => {
  it("names the kind of decision, its status and its result, and opens to who decided and to the input and output", () => {
    render(<TraceStepRow step={DECISION_STEP} viewMode="verbose" />);
    const row = screen.getByTestId("trace-step");
    expect(row.textContent).toContain("Reply language");
    expect(row.textContent).toContain("de (written by the owner)");
    expect(row.textContent).toContain("applied");
    expect(row.textContent).toContain("366 ms");
    expect(screen.queryByTestId("trace-decision-detail")).toBeNull();

    fireEvent.click(within(row).getByRole("button", { name: "Reply language de (written by the owner)" }));
    const detail = screen.getByTestId("trace-decision-detail");
    expect(detail.textContent).toContain("Decision model");
    expect(detail.textContent).toContain("TYPESAFE.JEV_1_13");
    expect(detail.textContent).toContain("97 % sure");
    expect(screen.getByTestId("trace-decision-probabilities").textContent).toContain("de 0.97");
    expect(screen.getByTestId("trace-decision-input").querySelector("pre")?.textContent).toBe('{\n  "ownerMessage": "Hallo"\n}');
    expect(screen.getByTestId("trace-decision-output").textContent).toContain('"language": "de"');
    expect(screen.getByTestId("trace-decision-outcome")).toBeTruthy();
  });

  it("reads a site without the server's words by its id, and says why a fallback gave no answer", () => {
    render(
      <TraceStepRow
        step={{ key: "e2", kind: "DECISION", decision: { site: "turnClosing", status: "FALLBACK", fallbackReason: "transport", outcomeJson: "{}" } }}
        viewMode="verbose"
        defaultOpen
      />,
    );
    const row = screen.getByTestId("trace-step");
    expect(row.textContent).toContain("Turn closing");
    expect(row.textContent).toContain("fallback");
    expect(screen.getByTestId("trace-decision-detail").textContent).toContain("No answer: transport.");
  });

  it("stays out of the normal view", () => {
    render(<ToolStepGroup steps={[DECISION_STEP]} viewMode="normal" defaultOpen />);
    expect(screen.queryByTestId("trace-step-group")).toBeNull();
  });
});

describe("the details of the other kinds", () => {
  it("opens a model call to its facts and to the host's view of exactly that call's context", () => {
    const openModelCallContext = vi.fn();
    render(
      <TraceStepRow
        step={{
          key: "m1.model",
          kind: "MODEL_CALL",
          messageId: 501,
          modelLabel: "GPT6 LUNA",
          durationMs: 1300,
          modelCall: { modelName: "OPENAI.GPT6_LUNA", effort: "medium", inputTokens: 23940, outputTokens: 79, cachePercent: 27, costInUsd: 0.006, contextMessageId: 777, callNumberInTurn: 2, toolNames: ["writeFile"], stopReason: "toolCalls" },
        }}
        viewMode="verbose"
        host={{ openModelCallContext }}
        defaultOpen
      />,
    );
    const row = screen.getByTestId("trace-step");
    expect(row.textContent).toContain("GPT6 LUNA");
    expect(row.textContent).toContain("→ writeFile");
    const detail = screen.getByTestId("trace-step-detail");
    // The model in words, as everywhere; the stored name is the pill's title.
    expect(detail.textContent).toContain("GPT6 LUNA · Medium");
    expect(detail.querySelector('[title="OPENAI.GPT6_LUNA"]')).not.toBeNull();
    expect(detail.textContent).toContain("27 % cached");
    expect(detail.textContent).toContain("Call 2 of the turn");
    expect(detail.textContent).toContain("called tools");
    fireEvent.click(within(detail).getByRole("button", { name: "Context of this call" }));
    expect(openModelCallContext).toHaveBeenCalledWith(777);
  });

  it("shows what a compaction folded, the text of a signal, the payload of a widget and the skills a step loaded", () => {
    render(
      <ToolStepGroup
        viewMode="verbose"
        steps={[
          { key: "c1", kind: "COMPACTION", compaction: { foldedMessageCount: 42, foldedFromMessageIndex: 3, foldedToMessageIndex: 44, tokensBefore: 18200, tokensAfter: 1150, compressionPercent: 94, summaryText: "They talked about rides." } },
          { key: "s1", kind: "SIGNAL", signal: { source: "platform", kind: "plan", text: "[SIGNAL:plan] Answer this directly.\nSecond line." } },
          { key: "w1", kind: "WIDGET", widget: { type: "RideCard", emittedBy: "model", title: "Morning ride", payloadJson: '{"type":"RideCard"}' } },
          {
            key: "p1",
            kind: "SKILL_LOAD",
            line: "Loaded without a call: Agent.Sandbox.Shell (decision model)",
            skillLoad: { cause: "PRELOAD", skills: [{ name: "Agent.Sandbox.Shell", outcome: "LOADED", cause: "DECISION_MODEL", residentTokensWithTools: 2166, tools: [{ name: "shell", residentTokens: 388 }] }] },
          },
        ]}
      />,
    );
    const rows = screen.getAllByTestId("trace-step");
    expect(rows.map((row) => row.textContent)).toEqual([
      expect.stringContaining("42 messages · 18.2K → 1.2K tokens"),
      expect.stringContaining("Signal · Task plan[SIGNAL:plan] Answer this directly."),
      expect.stringContaining("RideCard"),
      expect.stringContaining("Agent.Sandbox.Shell"),
    ]);
    for (const row of rows) fireEvent.click(within(row).getAllByRole("button")[0]);
    expect(screen.getByTestId("trace-compaction-detail").textContent).toContain("42 messages (#3–#44)");
    expect(screen.getByTestId("trace-compaction-detail").textContent).toContain("94 % saved");
    expect(screen.getByTestId("trace-compaction-summary").textContent).toContain("They talked about rides.");
    expect(screen.getByTestId("trace-signal-text").textContent).toContain("Second line.");
    expect(screen.getByTestId("trace-widget-detail").textContent).toContain("Morning ride");
    expect(screen.getByTestId("trace-widget-payload").textContent).toContain('"type": "RideCard"');
    const skillLoad = screen.getByTestId("trace-skill-load-detail");
    expect(skillLoad.textContent).toContain("loaded without a call");
    expect(skillLoad.textContent).toContain("1 skill loaded");
    expect(skillLoad.textContent).toContain("decision model");
  });

  it("opens a narrated step of the normal view to its plain facts, and a plan step to its items", () => {
    render(
      <ToolStepGroup
        viewMode="normal"
        defaultOpen
        steps={[
          { key: "t1", kind: "TOOL_CALL", line: "Looked up the rides.", toolName: "findActivities", toolNameInWords: "find activities", effect: "READ", status: "COMPLETED", durationMs: 420, startedAt: "2026-11-28 15:31:02" },
          { key: "t2", kind: "TASK_PLAN", taskPlanTitle: "Report", taskPlanItemCount: 2, taskPlanOpenItemCount: 1, taskPlanItems: [{ key: "a", numberPath: "1", title: "Read the rides", status: "done" }, { key: "b", numberPath: "2", title: "Write it", status: "open" }] },
        ]}
      />,
    );
    const [toolRow, planRow] = screen.getAllByTestId("trace-step");
    fireEvent.click(within(toolRow).getByRole("button", { name: "Looked up the rides." }));
    const facts = screen.getByTestId("trace-step-facts");
    expect(facts.textContent).toContain("find activities");
    expect(facts.textContent).toContain("reads");
    expect(facts.textContent).toContain("420 ms");
    expect(screen.queryByTestId("trace-step-arguments")).toBeNull();

    fireEvent.click(within(planRow).getAllByRole("button")[0]);
    const plan = within(planRow).getByTestId("trace-task-plan");
    expect(plan.textContent).toContain("1 of 2");
    expect(plan.textContent).toContain("1 Read the rides");
    expect(plan.querySelectorAll('[data-plan-item-state="done"]')).toHaveLength(1);
  });

  it("names the background job a call started in its facts: number, state, the hint, checks and limit", () => {
    render(
      <ToolStepGroup
        viewMode="normal"
        defaultOpen
        steps={[
          {
            key: "t1",
            kind: "TOOL_CALL",
            line: "Started the build.",
            toolName: "shell",
            status: "COMPLETED",
            backgroundJob: { id: 12, kind: "sandbox.exec", label: "npm run build", state: "RUNNING", liveStatus: "WAITING_FOR_HOST", checkCount: 4, deadlineAt: "2026-12-04 10:10:00" },
          },
          { key: "t2", kind: "TOOL_CALL", line: "Built again.", toolName: "shell", status: "COMPLETED", backgroundJob: { id: 13, state: "TIMED_OUT", checkCount: 1 } },
        ]}
      />,
    );
    const [runningRow, endedRow] = screen.getAllByTestId("trace-step");
    // the call's work runs on and its end is not reported: the row says so instead of the narrated line
    expect(within(runningRow).queryByText("Started the build.")).toBeNull();
    fireEvent.click(within(runningRow).getByRole("button", { name: "Runs in the background as job #12." }));
    const runningFacts = within(runningRow).getByTestId("trace-step-facts");
    expect(within(runningFacts).getByTestId("trace-background-job").textContent).toBe("Background job #12");
    expect(within(runningFacts).getByTestId("trace-background-job").getAttribute("title")).toBe("npm run build");
    expect(runningFacts.textContent).toContain("runs");
    expect(runningFacts.textContent).toContain("waits for the host");
    expect(runningFacts.textContent).toContain("4 checks");
    expect(runningFacts.textContent).toContain("limit ");

    fireEvent.click(within(endedRow).getByRole("button", { name: "Built again." }));
    const endedFacts = within(endedRow).getByTestId("trace-step-facts");
    expect(endedFacts.textContent).toContain("Background job #13");
    expect(endedFacts.textContent).toContain("timed out");
    expect(endedFacts.textContent).toContain("1 check");
    expect(endedFacts.textContent).not.toContain("limit ");
    expect(endedFacts.textContent).not.toContain("waits for the host");
  });

  it("names the background job in the verbose view too, beside the arguments of the call", () => {
    render(
      <ToolStepGroup
        viewMode="verbose"
        defaultOpen
        steps={[
          {
            key: "t1",
            kind: "TOOL_CALL",
            line: "Started the build.",
            toolName: "shell",
            status: "COMPLETED",
            argumentsJson: '{"command":"npm run build"}',
            backgroundJob: { id: 12, kind: "sandbox.exec", label: "npm run build", state: "SUCCEEDED", checkCount: 7 },
          },
        ]}
      />,
    );
    const row = screen.getByTestId("trace-step");
    const toggle = within(row).getByRole("button", { name: /shell/ });
    if (toggle.getAttribute("aria-expanded") !== "true") fireEvent.click(toggle);
    const jobFacts = within(row).getByTestId("trace-step-background-job-facts");
    expect(within(jobFacts).getByTestId("trace-background-job").textContent).toBe("Background job #12");
    expect(jobFacts.textContent).toContain("finished");
    expect(jobFacts.textContent).toContain("7 checks");
  });
});

describe("the sandbox links", () => {
  const host: TraceHostBindings = {
    buildSandboxHref: (conversationId, target) =>
      `/conversations/${conversationId}?tab=sandbox${target.path ? `&file=${encodeURIComponent(target.path)}` : ""}${target.fileChangeId ? `&change=${target.fileChangeId}` : ""}`,
  };
  const fileStep: TraceStep = {
    key: "f1",
    kind: "TOOL_CALL",
    toolName: "editFile",
    line: "Changed the note.",
    fileChanges: [{ id: 9, path: "notes/a.txt", changeType: "MODIFIED", linesAdded: 1, linesRemoved: 1, diffState: "INLINE", diffPreview: "@@ -1 +1 @@\n-a\n+b" }],
  };

  it("links the group of a turn that worked in the sandbox, and every changed file with the file preselected", () => {
    render(<ToolStepGroup steps={[fileStep]} viewMode="normal" host={host} conversationId={52} defaultOpen />);
    const head = screen.getByTestId("trace-step-group-head");
    expect(within(head).getByRole("link", { name: "Sandbox" }).getAttribute("href")).toBe("/conversations/52?tab=sandbox");
    expect(head.textContent).toContain("1 step");

    fireEvent.click(within(screen.getByTestId("trace-step")).getAllByRole("button")[0]);
    const fileBlock = screen.getByTestId("trace-file-edit");
    expect(within(fileBlock).getByRole("link", { name: "Sandbox" }).getAttribute("href")).toBe("/conversations/52?tab=sandbox&file=notes%2Fa.txt&change=9");
  });

  it("shows no sandbox link for a turn without a command or a file, without a conversation or without the host's route", () => {
    const { rerender } = render(<ToolStepGroup steps={[{ key: "t1", kind: "TOOL_CALL", line: "Looked up the rides." }]} viewMode="normal" host={host} conversationId={52} />);
    expect(screen.queryByRole("link")).toBeNull();
    rerender(<ToolStepGroup steps={[fileStep]} viewMode="normal" host={host} />);
    expect(screen.queryByRole("link")).toBeNull();
    rerender(<ToolStepGroup steps={[fileStep]} viewMode="normal" conversationId={52} />);
    expect(screen.queryByRole("link")).toBeNull();
  });

  it("links every row of the changed files pane beside its button", () => {
    render(
      <ChangedFilesPane
        fileChanges={[
          { id: 9, path: "notes/a.txt", changeType: "MODIFIED" },
          { id: 10, path: "notes/b.txt", changeType: "ADDED" },
        ]}
        buildSandboxHref={(fileChange) => host.buildSandboxHref?.(52, { path: fileChange.path, fileChangeId: fileChange.id ?? undefined }) ?? null}
      />,
    );
    const links = screen.getAllByRole("link", { name: "Show this file in the sandbox" });
    expect(links.map((link) => link.getAttribute("href"))).toEqual([
      "/conversations/52?tab=sandbox&file=notes%2Fa.txt&change=9",
      "/conversations/52?tab=sandbox&file=notes%2Fb.txt&change=10",
    ]);
    for (const link of links) expect(link.closest("button")).toBeNull();
    // the block of the selected file links to the same place
    expect(screen.getByRole("link", { name: "Sandbox" }).getAttribute("href")).toBe("/conversations/52?tab=sandbox&file=notes%2Fa.txt&change=9");
  });
});
