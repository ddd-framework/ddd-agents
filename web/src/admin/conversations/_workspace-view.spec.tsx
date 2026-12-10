import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { createTraceFormat, readTraceMoment } from "../../chat/trace/trace-format";
import { createStaticAgentInspectApi, type StaticAgentInspectData } from "./agent-inspect-api";
import type { AgentInspectStep, AgentInspectTurn } from "./agent-inspect-types";
import { BackgroundJobsPanel } from "./BackgroundJobsPanel";
import { ChatDeliveryLine } from "./ChatDeliveryLine";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";
import { RoundSummary } from "./RoundSummary";
import { layoutRunsTimeline } from "./RunsTimeline";
import { LiveRoundFactsContext } from "./live-round-facts";
import type { ActivityFacts } from "../../chat/controller/use-conversation-activity";
import { buildStepOutcomeMarks, StepOutcomeFacts } from "./StepOutcomeParts";
import { buildStepOutcomeMap, WorkspacePanel } from "./WorkspacePanel";
import type { ConversationToolCallOutcome } from "../../contract/conversation-trace";

const Link = ({ href, children, ...rest }: { href: string; children?: ReactNode; className?: string }) => (
  <a href={href} {...rest}>
    {children}
  </a>
);

const renderInScope = (children: ReactNode, data: StaticAgentInspectData = {}, scope: Partial<AgentInspectScope> = {}) =>
  render(
    <TooltipProvider>
      <AgentInspectScopeProvider
        value={
          {
            api: createStaticAgentInspectApi(data),
            conversationId: 19,
            locale: "en",
            linkComponent: Link,
            formatCost: (costInUsd: number) => `$${costInUsd.toFixed(4)}`,
            openStepDetail: () => undefined,
            canReadModelContext: true,
            onlySubject: null,
            showStepsOfSubject: () => undefined,
            ...scope,
          } as unknown as AgentInspectScope
        }
      >
        {children}
      </AgentInspectScopeProvider>
    </TooltipProvider>,
  );

const wireWorkspace = {
  workspace: {
    files: [
      {
        origin: "FILE_CHANGE",
        file: { fileChangeId: 9, path: "web/example.com/pages/fi-fi/images/hero.webp", changeType: "DOWNLOADED", sizeAfter: 40_000, sourceUrl: "https://example.com/img/hero.webp", agentBackgroundJobId: 7, fileRole: "image", toolName: "saveWebPage", driveNodeId: 501 },
        turnNumber: 1,
        stepId: "m53.call",
        folder: "web/example.com/pages/fi-fi/images",
        state: "PENDING_SCAN",
        isVisibleToReader: true,
      },
      {
        origin: "FILE_CHANGE",
        file: { fileChangeId: 10, path: "web/example.com/pages/fi-fi/logo.svg", changeType: "ADDED", sizeAfter: 2_000, toolName: "cutOut", driveNodeId: 502 },
        turnNumber: 2,
        stepId: "m80.call",
        folder: "web/example.com/pages/fi-fi",
        state: "RELEASED",
        isVisibleToReader: true,
        isPosted: true,
        isShown: true,
      },
      {
        origin: "FILE_CHANGE",
        file: { fileChangeId: 11, path: "web/example.com/pages/fi-fi/secret.pdf", changeType: "DOWNLOADED", sizeAfter: 1_000, sourceUrl: "https://example.com/a.pdf", toolName: "saveWebPage" },
        turnNumber: 1,
        stepId: "m51.call",
        folder: "web/example.com/pages/fi-fi",
        state: null,
        isVisibleToReader: false,
      },
    ],
    totalCount: 3,
    allFileCount: 74,
    allByteCount: 2_200_000,
    releasedCount: 24,
    pendingScanCount: 50,
    roundCounts: [
      { turnNumber: 1, count: 73 },
      { turnNumber: 2, count: 1 },
    ],
    missingFiles: [{ turnNumber: 1, stepId: "m51.call", subjectKey: "logo", reasonCode: "NOT_FOUND", targetLabel: "example.com" }],
    limit: 200,
    offset: 0,
  },
};

/** The file rows of the panel by their file name (the rounds stand newest first). */
const fileRowsByName = (): Record<string, HTMLElement> =>
  Object.fromEntries(screen.getAllByTestId("agent-workspace-file").map((row) => [row.querySelector("[title]")?.textContent ?? "", row]));

describe("the workspace view", () => {
  it("lists every file with its state, source and marks, the missing ones and the sums; the round filter changes the filter", () => {
    const onFilterChange = vi.fn();
    const workspaceFiles = vi.fn(() => wireWorkspace);
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={onFilterChange} fallback={<p>old files</p>} />, { workspaceFiles });
    const panel = screen.getByTestId("agent-workspace-panel");
    expect(screen.queryByText("old files")).toBeNull();
    expect(screen.getByTestId("agent-workspace-sums").textContent).toBe("74 files · 2.2 MB · 24 released · 50 in the scan");
    const { "hero.webp": hero, "logo.svg": logo, "secret.pdf": secret } = fileRowsByName();
    expect(hero.getAttribute("data-state")).toBe("PENDING_SCAN");
    expect(hero.textContent).toContain("hero.webp");
    expect(hero.textContent).toContain("example.com/img/hero.webp");
    expect(hero.textContent).toContain("in the scan");
    expect(within(logo).getByTestId("agent-workspace-file-posted")).toBeTruthy();
    expect(secret.textContent).toContain("no preview");
    expect(screen.getByTestId("agent-workspace-missing").textContent).toContain("Logo not found");
    // grouped by step and job: the job's files under "Job #7"
    expect(within(panel).getAllByText("Job #7").length).toBeGreaterThan(0);
    fireEvent.click(within(screen.getByTestId("agent-round-filter")).getByText("Round 1"));
    expect(onFilterChange).toHaveBeenCalledWith({ turnNumber: 1 });
    fireEvent.click(screen.getAllByTestId("agent-workspace-kind-filter").find((button) => button.getAttribute("data-filter") === "pendingScan") as HTMLElement);
    expect(workspaceFiles).toHaveBeenLastCalledWith(expect.objectContaining({ states: ["PENDING_SCAN"], offset: 0 }));
  });

  it("shows the picked file with the drive link only where the reader may see it, never a preview before the scan", () => {
    const renderFilePreview = vi.fn(() => <p>preview</p>);
    const buildDriveFileHref = vi.fn((file: { driveNodeId: number | null }) => `/drive?node=${file.driveNodeId}`);
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} />, { workspaceFiles: () => wireWorkspace }, { renderFilePreview, buildDriveFileHref } as Partial<AgentInspectScope>);
    const { "hero.webp": hero, "logo.svg": logo, "secret.pdf": secret } = fileRowsByName();
    fireEvent.click(hero);
    expect(screen.getByTestId("agent-workspace-selected-file").textContent).toContain("The malware scan still checks this file.");
    expect(renderFilePreview).not.toHaveBeenCalled();
    fireEvent.click(logo);
    expect(screen.getByText("preview")).toBeTruthy();
    expect(screen.getByTestId("agent-workspace-drive-link").getAttribute("href")).toBe("/drive?node=502");
    fireEvent.click(secret);
    expect(screen.queryByTestId("agent-workspace-drive-link")).toBeNull();
    expect(screen.getByTestId("agent-workspace-selected-file").textContent).toContain("Preview and download need your own rights");
  });

  it("heads a step's group with the step's sentence from its outcome, else with the tool in words", () => {
    const stepOutcomes = new Map([["m53.call", { actionKey: "web.pageSaved", target: { label: "example.com", kind: "URL", reference: null }, status: "DONE", counts: [{ unitKey: "files", value: 12 }], issues: [], notes: [], attemptKey: null, phases: [], order: [], fileReferences: [], omittedFileReferenceCount: 0 }]]) as unknown as ReadonlyMap<string, ConversationToolCallOutcome>;
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} stepOutcomes={stepOutcomes} />, { workspaceFiles: () => wireWorkspace });
    const headlines = screen.getAllByTestId("agent-workspace-group-headline").map((element) => element.textContent);
    expect(headlines).toContain("Saved the page example.com · 12 files");
    expect(headlines).toContain("Cut out");
    expect(buildStepOutcomeMap(null).size).toBe(0);
  });

  it("prefers the page's own outcome of a step over the trace's, and words a step outside the loaded trace", () => {
    const traceOutcomes = new Map([["m53.call", { actionKey: "web.pageSaved", target: { label: "old.example", kind: "URL", reference: null }, status: "DONE", counts: [], issues: [], notes: [], attemptKey: null, phases: [], order: [], fileReferences: [], omittedFileReferenceCount: 0 }]]) as unknown as ReadonlyMap<string, ConversationToolCallOutcome>;
    const withStepOutcomes = {
      workspace: {
        ...wireWorkspace.workspace,
        stepOutcomes: {
          elements: [
            { stepId: "m53.call", toolName: "saveWebPage", outcome: { actionKey: "web.pageSaved", target: { label: "example.com" }, status: "DONE", counts: [{ unitKey: "files", value: 12 }] } },
            { stepId: "m80.call", toolName: "cutOut", outcome: { actionKey: "web.logoSaved", target: { label: "example.com" }, status: "DONE" } },
            { stepId: "m99.call", toolName: "x" },
          ],
        },
      },
    };
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} stepOutcomes={traceOutcomes} />, { workspaceFiles: () => withStepOutcomes });
    const headlines = screen.getAllByTestId("agent-workspace-group-headline").map((element) => element.textContent);
    expect(headlines).toContain("Saved the page example.com · 12 files");
    expect(headlines).toContain("Saved the logo of example.com");
    expect(headlines).not.toContain("Saved the page old.example");
  });

  it("falls back to the recorded file changes when the api has no workspace read", () => {
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={<p>old files</p>} />);
    expect(screen.getByText("old files")).toBeTruthy();
  });

  it("lists the runs: a job with its sentence and a run that ended in its step", () => {
    const showInTab = vi.fn();
    renderInScope(<BackgroundJobsPanel turnNumber={null} onTurnNumberChange={() => undefined} />, {
      runs: () => ({
        runs: [
          {
            kind: "JOB",
            turnNumber: 1,
            stepId: "m53.call",
            toolName: "saveWebPage",
            foregroundMs: 211_000,
            detachWindowMs: 30_000,
            fileCount: 66,
            backgroundJob: { id: 7, label: "site download dl-7 of example.com", state: "SUCCEEDED", startedAt: "2026-12-09 14:06:01", endedAt: "2026-12-09 14:06:28" },
            outcome: { actionKey: "web.pageSaved", target: { label: "example.com/fi-fi" }, status: "DONE", counts: [{ unitKey: "images", value: 66 }] },
          },
          { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", durationMs: 13_000, foregroundMs: 13_000, detachWindowMs: 30_000, fileCount: 2 },
        ],
        roundCounts: [{ turnNumber: 1, count: 2 }],
      }),
    }, { showInTab });
    const [job, inStep] = screen.getAllByTestId("agent-run");
    expect(job.textContent).toContain("Saved the page example.com/fi-fi · 66 images");
    expect(job.textContent).toContain("Job #7");
    expect(job.textContent).toContain("Finished");
    expect(within(job).getByText("Facts of the job")).toBeTruthy();
    expect(inStep.getAttribute("data-run-kind")).toBe("IN_STEP");
    expect(inStep.textContent).toContain("ran in the step");
    expect(inStep.textContent).toContain("Save web page");
    fireEvent.click(within(job).getByTestId("agent-run-files"));
    expect(showInTab).toHaveBeenCalledWith("files", { backgroundJobId: 7 });
  });

  it("summarizes a round with its outcome, figures, links into the tabs and its notable issues", () => {
    const showInTab = vi.fn();
    const openStepDetail = vi.fn();
    const turn = {
      turnNumber: 1,
      startedAt: "2026-12-09 14:02:08",
      isRunning: false,
      totals: { durationMs: 350_000 },
      summary: {
        originAuthorName: "Jana Example-Muster",
        originPlace: "int-support",
        originProvider: "SLACK",
        outcomeState: "ANSWERED",
        answerExcerpt: "Auf example.com liegt das Logo nicht als eigene Datei.",
        durationMs: 350_000,
        costInUsd: 0.0274,
        fileCount: 73,
        runCount: 3,
        requestCount: 11,
        stepCount: 7,
        attemptGroups: [],
        notableIssues: [{ kind: "OVER_DETACH_WINDOW", turnNumber: 1, stepId: "m53.call", toolName: null, attemptKey: null, subjectKey: null, subjectLabel: null, reasonCode: null, count: 1, limitMs: 30_000, valueMs: 211_000 }],
      },
    } as unknown as AgentInspectTurn;
    renderInScope(<RoundSummary turn={turn} authorLabel="Owner" />, {}, { showInTab, openStepDetail });
    const summary = document.querySelector('[data-slot="agent-round-summary"]') as HTMLElement;
    expect(summary.getAttribute("data-outcome")).toBe("ANSWERED");
    expect(summary.textContent).toContain("Round 1");
    expect(summary.textContent).toContain("JE");
    expect(summary.textContent).toContain("int-support");
    expect(summary.textContent).toContain("Answered");
    expect(summary.textContent).toContain("$0.0274");
    expect(summary.textContent).toContain("Answer: „Auf example.com");
    fireEvent.click(screen.getByTestId("agent-round-files"));
    expect(showInTab).toHaveBeenCalledWith("files", { turnNumber: 1 });
    expect(screen.getByTestId("agent-round-runs").textContent).toBe("3 runs");
    expect(screen.getByTestId("agent-round-requests").textContent).toBe("11 requests");
    fireEvent.click(screen.getByTestId("agent-notable-issue"));
    expect(openStepDetail).toHaveBeenCalledWith("m53.call");
  });

  it("says under an answer whether it reached the channel, with the link for a member only", () => {
    renderInScope(
      <>
        <ChatDeliveryLine delivery={{ state: "POSTED", postedAt: "2026-12-09 14:06:31", permalink: "https://slack.example/p1", isPermalinkHidden: false, place: "int-support", provider: "SLACK" }} />
        <ChatDeliveryLine delivery={{ state: "POSTED", postedAt: null, permalink: null, isPermalinkHidden: true, place: "int-support", provider: "SLACK" }} />
        <ChatDeliveryLine delivery={{ state: "NOT_POSTED", postedAt: null, permalink: null, isPermalinkHidden: false, place: "int-support", provider: "SLACK" }} />
      </>,
    );
    const [posted, hidden, failed] = screen.getAllByTestId("agent-chat-delivery");
    expect(posted.textContent).toContain("posted in #int-support");
    expect(within(posted).getByTestId("agent-chat-delivery-link").getAttribute("href")).toBe("https://slack.example/p1");
    expect(within(posted).getByTestId("agent-chat-delivery-link").textContent).toContain("In Slack");
    expect(hidden.textContent).toContain("link for members of the channel");
    expect(failed.textContent).toBe("did not reach #int-support");
  });

  it("marks a step's row and opens its facts: attempt, job, repeat, outcome status, wait", () => {
    const step = {
      stepId: "m53.call",
      turnNumber: 1,
      kind: "TOOL_CALL",
      toolName: "saveWebPage",
      attemptNumber: 1,
      attemptCount: 3,
      repeatCount: 2,
      runsAsBackgroundJobTool: true,
      foregroundMs: 211_000,
      detachWindowMs: 30_000,
      backgroundJob: { id: 7, startedAt: "2026-12-09 14:06:01", endedAt: "2026-12-09 14:06:28" },
      pendingScanFileCount: 50,
      outcome: {
        actionKey: "web.pageSaved",
        target: { label: "example.com", kind: "URL", reference: null },
        status: "PARTIAL",
        counts: [{ unitKey: "files", value: 2 }],
        issues: [{ subjectKey: "logo", subjectLabel: null, reasonCode: "NOT_FOUND", severity: "WARNING" }],
        notes: [{ noteKey: "redirected", parameters: { to: "example.com/fi-fi" } }],
        attemptKey: "logo@example.com",
        phases: [],
        order: [{ labelKey: "address", value: "example.com" }],
        fileReferences: [{ path: "web/example.com/pages/fi-fi/a.html", mountName: null, driveNodeId: null, role: null, sizeBytes: 38_000, contentType: null }],
        omittedFileReferenceCount: 1,
      },
    } as unknown as AgentInspectStep;
    const words = { translate: (text: string, options?: { replacements?: Record<string, string | number> }) => text.replace(/%(\w+)%/g, (match, name: string) => String(options?.replacements?.[name] ?? match)), formatNumber: String, format: createTraceFormat("en"), locale: "en" };
    const marks = buildStepOutcomeMarks(step, words, { job: (id) => `Job #${id}`, overWindow: "over" });
    renderInScope(<div data-testid="marks">{marks}</div>);
    expect(screen.getByTestId("agent-step-attempt").textContent).toBe("Logo 1/3");
    expect(screen.getByTestId("agent-step-job").textContent).toBe("Job #7");
    expect(screen.getByTestId("agent-step-repeat").textContent).toBe("2×");
    expect(screen.getByTestId("agent-step-outcome-status").getAttribute("data-status")).toBe("PARTIAL");
    expect(screen.getByTestId("agent-step-over-window")).toBeTruthy();
    expect(screen.getByTestId("agent-step-pending-scan").textContent).toBe("50 in the scan");

    const showInTab = vi.fn();
    renderInScope(<StepOutcomeFacts step={step} />, {}, { showInTab });
    const facts = document.querySelector('[data-slot="agent-step-outcome"]') as HTMLElement;
    expect(facts.textContent).toContain("Address example.com");
    expect(facts.textContent).toContain("Logo not found");
    expect(facts.textContent).toContain("Redirected: example.com/fi-fi");
    expect(facts.textContent).toContain("Held the round for");
    expect(document.querySelector('[data-slot="agent-step-wait"]')?.getAttribute("data-exceeds")).toBe("true");
    fireEvent.click(screen.getByTestId("agent-step-show-files"));
    expect(showInTab).toHaveBeenCalledWith("files", { stepId: "m53.call", turnNumber: 1 });
  });

  it("puts every run on one timeline: foreground inside and over the detach window, the job in the background", () => {
    const runs = [
      { kind: "JOB", turnNumber: 1, stepId: "m53.call", toolCallMessageId: 53, toolName: "saveWebPage", state: null, startedAt: "2026-12-09 14:02:30", endedAt: "2026-12-09 14:06:28", durationMs: null, foregroundMs: 211_000, detachWindowMs: 30_000, outcome: null, fileCount: 66, backgroundJob: { id: 7, state: "SUCCEEDED", startedAt: "2026-12-09 14:06:01", endedAt: "2026-12-09 14:06:28" } },
      { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolCallMessageId: 51, toolName: "saveWebPage", state: "COMPLETED", startedAt: "2026-12-09 14:02:10", endedAt: "2026-12-09 14:02:23", durationMs: 13_000, foregroundMs: 13_000, detachWindowMs: 30_000, outcome: null, fileCount: 2, backgroundJob: null },
      { kind: "IN_STEP", turnNumber: 1, stepId: "m60.call", toolCallMessageId: 60, toolName: "saveWebPage", state: "RUNNING", startedAt: "2026-12-09 14:06:45", endedAt: null, durationMs: null, foregroundMs: null, detachWindowMs: 190_000, outcome: null, fileCount: 0, backgroundJob: null },
    ] as unknown as Parameters<typeof layoutRunsTimeline>[0];
    const nowMs = readTraceMoment("2026-12-09 14:07:33") as number;
    const layout = layoutRunsTimeline(runs, nowMs);
    expect(layout).not.toBeNull();
    expect(layout?.endsNow).toBe(true);
    expect(layout?.endMs).toBe(nowMs);
    expect(layout?.detachWindowMs).toBe(30_000);
    expect(layout?.foregroundBars.map((bar) => bar.kind)).toEqual(["FOREGROUND", "OVER_WINDOW", "FOREGROUND", "FOREGROUND"]);
    expect(layout?.backgroundBars).toHaveLength(1);
    expect(layout?.foregroundBars[0].leftPercent).toBeGreaterThan(0);
    expect(layout?.tickMoments.length).toBeGreaterThan(0);
    expect(layoutRunsTimeline([], nowMs)).toBeNull();
  });

  it("shows the timeline above the runs and filters them by state", () => {
    const openStepDetail = vi.fn();
    renderInScope(<BackgroundJobsPanel turnNumber={null} onTurnNumberChange={() => undefined} />, {
      runs: () => ({
        runs: [
          { kind: "JOB", turnNumber: 1, stepId: "m53.call", toolName: "saveWebPage", startedAt: "2026-12-09 14:02:30", endedAt: "2026-12-09 14:06:28", foregroundMs: 211_000, detachWindowMs: 30_000, fileCount: 66, backgroundJob: { id: 7, label: "site download", state: "SUCCEEDED", startedAt: "2026-12-09 14:06:01", endedAt: "2026-12-09 14:06:28" } },
          { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", startedAt: "2026-12-09 14:02:10", endedAt: "2026-12-09 14:02:23", durationMs: 13_000, foregroundMs: 13_000, detachWindowMs: 30_000, fileCount: 2 },
        ],
        roundCounts: [{ turnNumber: 1, count: 2 }],
      }),
    }, { openStepDetail });
    const timeline = screen.getByTestId("agent-runs-timeline");
    expect(timeline.textContent).toContain("Round 1 on a timeline");
    expect(timeline.textContent).toContain("Foreground over the detach window (30 s)");
    fireEvent.click(timeline.querySelector('[data-kind="OVER_WINDOW"]') as HTMLElement);
    expect(openStepDetail).toHaveBeenCalledWith("m53.call");
    const filters = within(screen.getByTestId("agent-run-state-filter")).getAllByRole("button");
    expect(filters.map((button) => button.textContent)).toEqual(["All2", "Running0", "Finished2", "With a hint1"]);
    fireEvent.click(filters[3]);
    expect(screen.getAllByTestId("agent-run")).toHaveLength(1);
    fireEvent.click(filters[1]);
    expect(screen.queryAllByTestId("agent-run")).toHaveLength(0);
    expect(screen.getByTestId("agent-runs-none-matching")).toBeTruthy();
  });

  it("shows the scan state of a file outside the reader's rights, without preview or drive link", () => {
    const buildDriveFileHref = vi.fn(() => "/drive?node=1");
    const hidden = { ...wireWorkspace.workspace.files[2], state: "PENDING_SCAN" };
    renderInScope(
      <WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} />,
      { workspaceFiles: () => ({ workspace: { ...wireWorkspace.workspace, files: [hidden], totalCount: 1 } }) },
      { buildDriveFileHref } as Partial<AgentInspectScope>,
    );
    const [file] = screen.getAllByTestId("agent-workspace-file");
    expect(file.getAttribute("data-state")).toBe("PENDING_SCAN");
    expect(file.textContent).toContain("in the scan");
    expect(file.textContent).toContain("no preview");
    fireEvent.click(file);
    const selected = screen.getByTestId("agent-workspace-selected-file");
    expect(selected.textContent).toContain("You see the name, the source and the scan state.");
    expect(selected.textContent).toContain("The malware scan still checks this file.");
    expect(screen.queryByTestId("agent-workspace-drive-link")).toBeNull();
  });

  describe("on a phone", () => {
    const originalMatchMedia = window.matchMedia;
    afterEach(() => {
      window.matchMedia = originalMatchMedia;
    });

    it("opens the picked file as a sheet from below instead of the side panel", () => {
      window.matchMedia = ((query: string) => ({ matches: query.includes("max-width: 639px"), media: query, addEventListener: () => undefined, removeEventListener: () => undefined })) as unknown as typeof window.matchMedia;
      renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} />, { workspaceFiles: () => wireWorkspace });
      expect(screen.queryByTestId("agent-workspace-file-sheet")).toBeNull();
      fireEvent.click(fileRowsByName()["logo.svg"]);
      const sheet = screen.getByTestId("agent-workspace-file-sheet");
      expect(within(sheet).getByTestId("agent-workspace-selected-file").textContent).toContain("logo.svg");
      fireEvent.click(within(sheet).getByRole("button", { name: "Close" }));
      expect(screen.queryByTestId("agent-workspace-file-sheet")).toBeNull();
    });
  });

  it("says in the running round's summary what it does now", () => {
    const turn = { turnNumber: 1, startedAt: "2026-12-09 14:02:08", isRunning: true, totals: { durationMs: null }, summary: null } as unknown as AgentInspectTurn;
    const facts = {
      stepCount: 7,
      livePhases: [{ toolCallMessageId: 60, toolName: "saveWebPage", stepId: "m60.call", phaseKey: "capture", phaseStartedAt: null, budgetSeconds: 190, inForeground: true, followedByKey: null, detachWindowMs: 30_000, callStartedAt: null, targetLabel: "example.com/fi-fi" }],
    } as unknown as ActivityFacts;
    render(
      <TooltipProvider>
        <AgentInspectScopeProvider value={{ api: createStaticAgentInspectApi({}), conversationId: 19, locale: "en", formatCost: String, openStepDetail: () => undefined } as unknown as AgentInspectScope}>
          <LiveRoundFactsContext.Provider value={facts}>
            <RoundSummary turn={turn} authorLabel="Owner" />
          </LiveRoundFactsContext.Provider>
        </AgentInspectScopeProvider>
      </TooltipProvider>,
    );
    expect(screen.getByTestId("agent-round-now").textContent).toBe("Now: Step 7 captures the page example.com/fi-fi");
  });

  it("folds a finished round to its summary line and opens it again", () => {
    const onToggle = vi.fn();
    const turn = { turnNumber: 2, startedAt: "2026-12-09 14:11:00", isRunning: false, totals: { durationMs: 21_000 }, summary: null } as unknown as AgentInspectTurn;
    const { rerender } = renderInScope(<RoundSummary turn={turn} authorLabel="Owner" collapse={{ isCollapsed: false, onToggle }} />);
    const toggle = screen.getByTestId("agent-round-collapse");
    expect(toggle.getAttribute("aria-expanded")).toBe("true");
    fireEvent.click(toggle);
    expect(onToggle).toHaveBeenCalled();
    rerender(<TooltipProvider><AgentInspectScopeProvider value={{ api: createStaticAgentInspectApi({}), conversationId: 19, locale: "en", formatCost: String, openStepDetail: () => undefined } as unknown as AgentInspectScope}><RoundSummary turn={{ ...turn, isRunning: true } as AgentInspectTurn} authorLabel="Owner" collapse={null} /></AgentInspectScopeProvider></TooltipProvider>);
    expect(screen.queryByTestId("agent-round-collapse")).toBeNull();
  });
});
