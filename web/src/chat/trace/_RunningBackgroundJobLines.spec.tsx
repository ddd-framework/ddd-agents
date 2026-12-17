// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ConversationBackgroundJob } from "../../contract/conversation";
import { buildSpecStep, createSpecTraceServer } from "./_conversation-trace.spec-helper";
import { releaseConversationTraceLoaders } from "./conversation-trace-loader";
import { ConversationTurnTrace, type ConversationTurnTraceClient } from "./ConversationTurnTrace";
import { RunningBackgroundJobLines } from "./RunningBackgroundJobLines";
import { RunningBackgroundJobsContext, type RunningBackgroundJobsContextValue } from "./running-background-jobs-context";

const clients: ConversationTurnTraceClient[] = [];
afterEach(() => {
  cleanup();
  vi.useRealTimers();
  for (const client of clients.splice(0)) releaseConversationTraceLoaders(client);
});

const buildJob = (overrides: Partial<ConversationBackgroundJob> = {}): ConversationBackgroundJob => ({
  id: 12,
  kind: "sandbox.exec",
  label: "npm run build",
  state: "RUNNING",
  liveStatus: "RUNNING",
  liveNote: null,
  startedAt: "2026-12-04T10:00:00Z",
  deadlineAt: "2026-12-04T10:10:00Z",
  dueAt: null,
  ...overrides,
});

/**
 * The lines of the conversation's background jobs: one status line per job like the running turn's own (spinner,
 * label and clock, never the job number), the hint while it waits for the host, the time until a wake-up rings, and a Stop per job
 * that reads the activity again once the call settled.
 */
describe("RunningBackgroundJobLines", () => {
  it("shows one line per job with its label and clock, never its number", () => {
    vi.useFakeTimers({ now: Date.parse("2026-12-04T10:01:05Z") });
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob(), buildJob({ id: 13, label: "pytest" })]} />);
    const lines = screen.getAllByTestId("running-background-job");
    expect(lines).toHaveLength(2);
    expect(lines[0].textContent).toContain("npm run build");
    expect(lines[0].textContent).not.toContain("#12");
    expect(lines[0].getAttribute("data-background-job-id")).toBe("12");
    expect(lines[0].textContent).toContain("1:05");
    expect(lines[1].textContent).toContain("pytest");
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("shows the progress a running job reports below its label, never the note of a job that waits for the host", () => {
    vi.useFakeTimers({ now: Date.parse("2026-12-04T10:01:05Z") });
    render(
      <RunningBackgroundJobLines
        backgroundJobs={[
          buildJob({ label: "copyFiles", liveNote: "12 of 45 files done (11 copied, 0 refused, 1 failed)" }),
          buildJob({ id: 13, label: "dl-38", liveStatus: "WAITING_FOR_HOST", liveNote: "the host approves the download" }),
        ]}
      />,
    );
    const progressLines = screen.getAllByTestId("running-background-job-progress");
    expect(progressLines).toHaveLength(1);
    expect(progressLines[0].textContent).toBe("12 of 45 files done (11 copied, 0 refused, 1 failed)");
    expect(screen.getAllByTestId("running-background-job")[0].contains(progressLines[0])).toBe(true);
  });

  it("keeps the clock outside the label, so a long label never cuts it off", () => {
    vi.useFakeTimers({ now: Date.parse("2026-12-04T10:01:05Z") });
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob({ label: "sleep 120 && echo a-very-long-label-of-a-command" })]} />);
    const label = screen.getByText("sleep 120 && echo a-very-long-label-of-a-command");
    expect(label.textContent).not.toContain("1:05");
    const metaParts = screen.getAllByTestId("running-background-job-meta");
    expect(label.nextElementSibling).toBe(metaParts[0]);
    expect(metaParts.map((part) => part.textContent)).toEqual(["1:05"]);
  });

  it("never writes the separator before the clock into the text, so it cannot open a wrapped line", () => {
    vi.useFakeTimers({ now: Date.parse("2026-12-04T10:01:05Z") });
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob({ label: "a label long enough to push the clock onto a line of its own" })]} />);
    for (const metaPart of screen.getAllByTestId("running-background-job-meta")) {
      expect(metaPart.textContent).not.toContain("·");
    }
  });

  it("renders nothing without a job", () => {
    const { container } = render(<RunningBackgroundJobLines backgroundJobs={[]} />);
    expect(container.firstChild).toBeNull();
  });

  it("shows the hint while a job waits for the host", () => {
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob({ liveStatus: "WAITING_FOR_HOST", liveNote: "the sandbox restarts" })]} />);
    const hint = screen.getByTestId("background-job-waiting-for-host");
    expect(hint.textContent).toBe("waits for the host");
    expect(hint.getAttribute("title")).toBe("the sandbox restarts");
    expect(screen.getByTestId("running-background-job").getAttribute("data-live-status")).toBe("WAITING_FOR_HOST");
  });

  it("counts down to a wake-up instead of its run time", () => {
    vi.useFakeTimers({ now: Date.parse("2026-12-04T10:00:00Z") });
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob({ kind: "timer", label: "Check the build", dueAt: "2026-12-04T10:02:30Z" })]} />);
    expect(screen.getByTestId("running-background-job").textContent).toContain("rings in 2:30");
  });

  it("stops one job and reads again once the call settled", async () => {
    const onStop = vi.fn(async () => ({ isStopped: true, state: "CANCELLED" as const }));
    const onStopped = vi.fn();
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob(), buildJob({ id: 13, label: "site download dl-38 of example.com" })]} onStop={onStop} onStopped={onStopped} />);
    fireEvent.click(screen.getByRole("button", { name: "Stop the background job site download dl-38 of example.com" }));
    expect(onStop).toHaveBeenCalledWith(13);
    await waitFor(() => expect(onStopped).toHaveBeenCalledTimes(1));
  });

  it("offers the Stop again when the call failed", async () => {
    const onStop = vi.fn(async () => {
      throw new Error("network");
    });
    const onStopped = vi.fn();
    render(<RunningBackgroundJobLines backgroundJobs={[buildJob()]} onStop={onStop} onStopped={onStopped} />);
    const stopButton = screen.getByRole("button", { name: "Stop the background job npm run build" });
    await act(async () => {
      fireEvent.click(stopButton);
    });
    await waitFor(() => expect(onStopped).toHaveBeenCalledTimes(1));
    expect((screen.getByRole("button", { name: "Stop the background job npm run build" }) as HTMLButtonElement).disabled).toBe(false);
  });
});

/** The turn trace shows the lines under the turn the chat names, also once that turn answered, and nowhere else. */
describe("ConversationTurnTrace with background jobs", () => {
  const renderWithJobs = (contextValue: RunningBackgroundJobsContextValue, turnMessageId: number) => {
    const server = createSpecTraceServer(1);
    server.addTurn(200, { steps: [buildSpecStep(201, { line: "Started the build" })] });
    clients.push(server.client);
    return render(
      <RunningBackgroundJobsContext.Provider value={contextValue}>
        <ConversationTurnTrace conversationId={7} turnMessageId={turnMessageId} phase="done" isCompact={false} viewMode="normal" client={server.client} />
      </RunningBackgroundJobsContext.Provider>,
    );
  };

  it("shows the lines under the anchor turn after it answered, with a Stop that reaches the chat", async () => {
    const stopBackgroundJob = vi.fn(async () => ({ isStopped: true, state: "CANCELLED" as const }));
    const refresh = vi.fn();
    renderWithJobs({ conversationId: 7, anchorTurnMessageId: 200, backgroundJobs: [buildJob()], stopBackgroundJob, refresh }, 200);
    expect(screen.getByTestId("running-background-jobs")).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Stop the background job npm run build" }));
    expect(stopBackgroundJob).toHaveBeenCalledWith(12);
    await waitFor(() => expect(refresh).toHaveBeenCalledTimes(1));
  });

  it("shows no line under another turn, another conversation or without a job", () => {
    const refresh = vi.fn();
    const { unmount } = renderWithJobs({ conversationId: 7, anchorTurnMessageId: 300, backgroundJobs: [buildJob()], refresh }, 200);
    expect(screen.queryByTestId("running-background-jobs")).toBeNull();
    unmount();
    const second = renderWithJobs({ conversationId: 8, anchorTurnMessageId: 200, backgroundJobs: [buildJob()], refresh }, 200);
    expect(screen.queryByTestId("running-background-jobs")).toBeNull();
    second.unmount();
    renderWithJobs({ conversationId: 7, anchorTurnMessageId: 200, backgroundJobs: [], refresh }, 200);
    expect(screen.queryByTestId("running-background-jobs")).toBeNull();
  });

  it("offers no Stop when the client has no job stop", () => {
    renderWithJobs({ conversationId: 7, anchorTurnMessageId: 200, backgroundJobs: [buildJob()], refresh: vi.fn() }, 200);
    expect(screen.getByTestId("running-background-job")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /Stop the background job/ })).toBeNull();
  });
});
