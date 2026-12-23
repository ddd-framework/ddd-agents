// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ConversationTurnTracesOptions } from "../../contract/conversation-trace";
import { buildSpecStep, buildSpecTurn, createSpecTraceServer, type SpecTraceServer } from "./_conversation-trace.spec-helper";
import { releaseConversationTraceLoaders } from "./conversation-trace-loader";
import { ConversationTranscriptReadOnlyContext } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { ConversationTurnTrace, type ConversationTurnTraceClient, type ConversationTurnTraceProps } from "./ConversationTurnTrace";
import { collectTraceBackgroundTasks, collectTraceFileChangesByTurn } from "./trace-collect";

const clients: ConversationTurnTraceClient[] = [];
afterEach(() => {
  cleanup();
  for (const client of clients.splice(0)) releaseConversationTraceLoaders(client);
});

/** A server whose second turn holds a model call, a narrated tool call through call_tool, a command and a file edit. */
const createServerWithRichTurn = (): SpecTraceServer => {
  const server = createSpecTraceServer(1);
  server.addTurn(200, {
    steps: [
      buildSpecStep(201, {
        key: "201:MODEL_CALL:0",
        kind: "MODEL_CALL",
        toolName: null,
        line: null,
        toolNameInWords: null,
        modelCall: { modelName: "model-a", effort: "medium", inputTokens: 1200, outputTokens: 300, cachedInputTokens: 600, cachePercent: 50, costInUsd: 0.02, reasoningTokens: null },
      }),
      buildSpecStep(202, { deliveredThroughCallTool: true, line: "Looked up the rides of the account", argumentsJson: '{"accountId":4211}', result: "3 rides found" }),
      buildSpecStep(203, {
        toolName: "runCommand",
        line: "Ran the tests",
        effect: "WORKSPACE",
        terminal: { command: "pytest -q", cwd: "/work", exitCode: 0, durationMs: 900, output: "ok", errorOutput: null, isTruncated: false, isBackground: false, timedOut: false },
      }),
      buildSpecStep(204, {
        toolName: "editFile",
        line: "Rounded the kilometres",
        effect: "WORKSPACE",
        fileChanges: [
          {
            id: 9,
            source: "SANDBOX",
            mountKind: "OWN_DRIVE",
            mountName: "work",
            driveSpaceId: 3,
            path: "work/report.py",
            previousPath: null,
            changeType: "MODIFIED",
            sizeBefore: 100,
            sizeAfter: 120,
            sha256Before: null,
            sha256After: null,
            contentType: "text/x-python",
            isBinary: false,
            linesAdded: 3,
            linesRemoved: 1,
            diffState: "STORED",
            diffPreview: "@@ -1 +1 @@\n-a\n+b\n",
            driveNodeId: 55,
            driveFileVersionId: null,
            externalRevisionId: null,
          },
        ],
      }),
    ],
  });
  const richTurn = server.turns[1];
  richTurn.totals = { ...richTurn.totals, inputTokens: 1200, outputTokens: 300, cachePercent: 50, costInUsd: 0.02, modelName: "model-a", effort: "medium", commandCount: 1, fileCount: 1, linesAdded: 3, linesRemoved: 1 };
  return server;
};

const renderTurn = (server: SpecTraceServer, props: Partial<ConversationTurnTraceProps> & { client?: ConversationTurnTraceClient } = {}) => {
  const client = props.client ?? server.client;
  clients.push(client);
  return render(<ConversationTurnTrace conversationId={7} turnMessageId={200} phase="done" isCompact={false} viewMode="normal" {...props} client={client} />);
};

/** The turn trace per view mode, over a fake port: a counted text key is its singular ("4 steps"), as in the block specs. */
describe("ConversationTurnTrace", () => {
  it("short: one line that opens the steps, and nothing for a turn without steps", async () => {
    const server = createServerWithRichTurn();
    server.addTurn(300, { steps: [] });
    const { container } = renderTurn(server, { viewMode: "summary" });
    renderTurn(server, { viewMode: "summary", turnMessageId: 300 });

    const chip = await screen.findByTestId("trace-summary-chip");
    // the model call is no step a reader counts; a turn under 30 s names no length
    expect(chip.textContent).toBe("3 steps");
    expect(screen.getAllByTestId("conversation-turn-trace")).toHaveLength(1);
    expect(screen.queryByTestId("trace-step-group")).toBeNull();
    // the turns of the thread shared one read
    expect(server.requests).toEqual([{ level: "STEPS", limit: 20 }]);

    fireEvent.click(chip);
    const group = within(container).getByTestId("trace-step-group");
    expect(group.getAttribute("data-view-mode")).toBe("normal");
    expect(within(group).getByText("Looked up the rides of the account")).toBeTruthy();
  });

  it("normal: the steps folded with their narrated lines, no tool names and no figures of the turn", async () => {
    const server = createServerWithRichTurn();
    renderTurn(server);
    const head = await screen.findByTestId("trace-step-group-head");
    expect(head.textContent).toContain("3 steps");
    expect(head.textContent).toContain("1 command · 1 file");
    expect(screen.queryByText("Looked up the rides of the account")).toBeNull();

    fireEvent.click(within(head).getByRole("button"));
    expect(screen.getByText("Looked up the rides of the account")).toBeTruthy();
    expect(screen.queryByText("findActivities")).toBeNull();
    expect(screen.queryByText("via call_tool")).toBeNull();
    expect(screen.queryByTestId("trace-turn-meta")).toBeNull();
  });

  it("verbose without the debug right reads the steps level and shows the normal view", async () => {
    const server = createServerWithRichTurn();
    renderTurn(server, { viewMode: "verbose", isDebugAllowed: false });
    const group = await screen.findByTestId("trace-step-group");
    expect(group.getAttribute("data-view-mode")).toBe("normal");
    expect(server.requests[0].level).toBe("STEPS");
  });

  it("verbose: the debug level, the steps open with tool names and the call_tool mark, the turn's figures and links", async () => {
    const server = createServerWithRichTurn();
    const onOpenContext = vi.fn();
    renderTurn(server, {
      viewMode: "verbose",
      isDebugAllowed: true,
      onOpenContext,
      buildAnalysisHref: (conversationId, turnMessageId) => `/analysis/${conversationId}?turn=${turnMessageId}`,
    });
    const group = await screen.findByTestId("trace-step-group");
    expect(server.requests[0].level).toBe("DEBUG");
    expect(group.getAttribute("data-view-mode")).toBe("verbose");
    expect(within(group).getByText("findActivities")).toBeTruthy();
    expect(within(group).getAllByText("via call_tool")).toHaveLength(1);
    expect(within(group).getByText("model-a")).toBeTruthy();

    const metaLine = screen.getByTestId("trace-turn-meta");
    expect(metaLine.textContent).toContain("model-a · Medium");
    expect(metaLine.textContent).toContain("1.5K tokens · 50 % cached");
    fireEvent.click(within(metaLine).getByText("What the model saw"));
    expect(onOpenContext).toHaveBeenCalledWith(201);
    expect(within(metaLine).getByText("Open in analysis").closest("a")?.getAttribute("href")).toBe("/analysis/7?turn=200");
  });

  it("loads the whole diff of a stored file change through the port", async () => {
    const server = createServerWithRichTurn();
    const getFileChangeDiff = vi.fn(async (fileChangeId: number) => ({ fileChangeId, diff: "@@ -1,2 +1,2 @@\n-a\n+b\n-c\n+d\n", isCut: false }));
    renderTurn(server, { client: { ...server.client, getFileChangeDiff } });
    fireEvent.click(within(await screen.findByTestId("trace-step-group-head")).getByRole("button"));
    fireEvent.click(screen.getByRole("button", { name: /Rounded the kilometres/ }));
    fireEvent.click(screen.getByText(/Load the full diff/));
    await waitFor(() => expect(getFileChangeDiff).toHaveBeenCalledWith(9));
    expect(await screen.findByText("d")).toBeTruthy();
  });

  it("live: the status line with Stop, the plan's counts, the steps open, new steps arriving, and the fold closing at the end", async () => {
    const server = createSpecTraceServer(1);
    server.addTurn(200, {
      isRunning: true,
      steps: [buildSpecStep(201, { key: "201:TASK_PLAN:0", kind: "TASK_PLAN", toolName: null, line: null, taskPlanTitle: "Ticket", taskPlanItemCount: 5, taskPlanOpenItemCount: 2 }), buildSpecStep(202)],
    });
    const stopTurn = vi.fn(async () => ({ isStopped: true, runState: "IDLE" }));
    const client = { ...server.client, stopTurn };
    const { rerender } = renderTurn(server, { phase: "live", pollIntervalMs: 250, client });

    const statusLine = await screen.findByTestId("trace-run-status");
    expect(statusLine.textContent).toContain("Working");
    const plan = await screen.findByTestId("trace-task-plan");
    expect(plan.textContent).toContain("Ticket");
    expect(plan.textContent).toContain("3 of 5");
    // open while it runs, one row per step, the head without a spinner of its own
    expect(screen.getAllByTestId("trace-step")).toHaveLength(2);
    expect(within(screen.getByTestId("trace-step-group-head")).queryByRole("img", { name: "Running" })).toBeNull();

    server.addStep(2, { line: "Read the ticket" });
    expect(await screen.findByText("Read the ticket", {}, { timeout: 3000 })).toBeTruthy();
    expect(screen.getAllByTestId("trace-step")).toHaveLength(3);
    const followRead = server.requests[server.requests.length - 1] as ConversationTurnTracesOptions;
    expect(followRead.afterMessageIndex).toBe((server.turns[1].turnMessageIndex ?? 0) - 1);

    fireEvent.click(within(statusLine).getByRole("button", { name: "Stop" }));
    await waitFor(() => expect(stopTurn).toHaveBeenCalledWith(7));
    await waitFor(() => expect(statusLine.textContent).toContain("Stopping…"));
    expect((within(statusLine).getByRole("button", { name: "Stop" }) as HTMLButtonElement).disabled).toBe(true);

    server.endTurn(2);
    rerender(<ConversationTurnTrace conversationId={7} turnMessageId={200} phase="done" isCompact={false} viewMode="normal" client={client} pollIntervalMs={250} />);
    await waitFor(() => expect(screen.queryByTestId("trace-run-status")).toBeNull());
    expect(screen.queryByTestId("trace-task-plan")).toBeNull();
    // folded again: the head stays, the rows are gone
    await waitFor(() => expect(screen.getByTestId("trace-step-group-head").textContent).toContain("steps"));
    // the turn took 16.8 s: under 30 s the head names no length
    expect(screen.getByTestId("trace-step-group-head").textContent).not.toContain("16.8 s");
    expect(screen.queryAllByTestId("trace-step")).toHaveLength(0);
  });

  it("live in a chat the reader may only read: the status line without Stop", async () => {
    const server = createSpecTraceServer(1);
    server.addTurn(200, { isRunning: true, steps: [buildSpecStep(201)] });
    const stopTurn = vi.fn(async () => ({ isStopped: true, runState: "IDLE" }));
    const client = { ...server.client, stopTurn };
    clients.push(client);
    render(
      <ConversationTranscriptReadOnlyContext.Provider value>
        <ConversationTurnTrace conversationId={7} turnMessageId={200} phase="live" isCompact={false} viewMode="normal" client={client} pollIntervalMs={250} />
      </ConversationTranscriptReadOnlyContext.Provider>,
    );
    const statusLine = await screen.findByTestId("trace-run-status");
    expect(within(statusLine).queryByRole("button", { name: "Stop" })).toBeNull();
    expect(stopTurn).not.toHaveBeenCalled();
  });

  it("live before the trace is read, and with a failing read: the status line alone; done with a failing read: nothing", async () => {
    const server = createSpecTraceServer(1);
    server.failNextReads(50);
    const { container, rerender } = renderTurn(server, { phase: "live", pollIntervalMs: 250 });
    expect(screen.getByTestId("trace-run-status")).toBeTruthy();
    await waitFor(() => expect(server.requests.length).toBeGreaterThan(0));
    expect(screen.queryByTestId("trace-step-group")).toBeNull();

    rerender(<ConversationTurnTrace conversationId={7} turnMessageId={200} phase="done" isCompact={false} viewMode="normal" client={server.client} pollIntervalMs={250} />);
    await waitFor(() => expect(container.innerHTML).toBe(""));
  });

  it("renders nothing for a message without a stored id and reads nothing for it", async () => {
    const server = createSpecTraceServer(1);
    const { container } = renderTurn(server, { turnMessageId: "optimistic-1" });
    await Promise.resolve();
    expect(container.innerHTML).toBe("");
    expect(server.requests).toHaveLength(0);
  });

  it("reads the trace of a sub-agent's conversation when its row opens, through the same port", async () => {
    const server = createSpecTraceServer(1);
    server.addTurn(200, {
      steps: [
        buildSpecStep(201, {
          key: "201:SUB_AGENT:0",
          kind: "SUB_AGENT",
          toolName: "delegate",
          line: null,
          subAgent: {
            number: 1,
            label: "Check the overlap",
            taskText: "Find the overlapping ride",
            skillNames: [],
            childConversationId: 91,
            status: "COMPLETED",
            runs: [{ runNumber: 1, status: "COMPLETED", startedAt: "2026-11-28 15:31:00", finishedAt: "2026-11-28 15:31:05", verdict: "One overlap found", failureReason: null, costInUsd: null, inputTokens: null, outputTokens: null }],
            modelName: null,
            costInUsd: null,
            inputTokens: null,
            outputTokens: null,
            cachedInputTokens: null,
            messageCount: null,
          },
        }),
      ],
    });
    const readConversationIds: number[] = [];
    const child = buildSpecTurn(1, 9100, 0, { steps: [buildSpecStep(9101, { line: "Compared the two rides" })] });
    const client: ConversationTurnTraceClient = {
      getTurnTraces: async (conversationId, options) => {
        readConversationIds.push(conversationId);
        if (conversationId === 91) {
          return { conversationId: 91, level: "STEPS", turns: [{ ...child, turnMessageId: null }], windowMode: "NEWEST", totalTurnCount: 1, firstTurnNumber: 1, lastTurnNumber: 1, hasOlderTurns: false, hasNewerTurns: false, newestMessageIndex: 2, isRunLive: false };
        }
        return server.client.getTurnTraces(conversationId, options);
      },
    };
    renderTurn(server, { client });
    fireEvent.click(within(await screen.findByTestId("trace-step-group-head")).getByRole("button"));
    expect(readConversationIds).toEqual([7]);

    fireEvent.click(screen.getByRole("button", { name: /Check the overlap/ }));
    expect(screen.getByText("One overlap found")).toBeTruthy();
    expect(await screen.findByText("Compared the two rides")).toBeTruthy();
    expect(readConversationIds).toEqual([7, 91]);
  });
});

describe("the collectors of a pane", () => {
  it("groups the file changes per turn and lists sub-agents and background commands, newest first", () => {
    const server = createServerWithRichTurn();
    server.addStep(2, {
      toolName: "runCommand",
      status: "RUNNING",
      terminal: { command: "python3 build.py", cwd: "/work", exitCode: null, durationMs: null, output: null, errorOutput: null, isTruncated: false, isBackground: true, timedOut: false },
    });
    expect(collectTraceFileChangesByTurn(server.turns)).toMatchObject([{ turnNumber: 2, turnMessageId: 200, fileCount: 1, linesAdded: 3, linesRemoved: 1 }]);
    expect(collectTraceBackgroundTasks(server.turns)).toMatchObject([{ type: "command", title: "python3 build.py", detail: "/work", state: "running" }]);
  });
});
