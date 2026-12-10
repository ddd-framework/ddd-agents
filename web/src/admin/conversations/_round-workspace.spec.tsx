import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { mapAgentInspectRuns } from "./agent-inspect-mappers";
import { createStaticAgentInspectApi, type StaticAgentInspectData } from "./agent-inspect-api";
import type { AgentInspectStep, AgentInspectTurn } from "./agent-inspect-types";
import { BackgroundJobsPanel } from "./BackgroundJobsPanel";
import { describeBackgroundJob } from "./background-job-words";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";
import { isCountedRunStep, RoundRunLine } from "./RoundRunLine";
import { RoundSummary } from "./RoundSummary";
import { buildStepNumbers, RoundSideFacts, RoundWorkspaceBlock } from "./RoundWorkspaceBlock";
import { WorkspacePanel } from "./WorkspacePanel";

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

const translate = (text: string, options?: { replacements?: Record<string, string | number> }) =>
  Object.entries(options?.replacements ?? {}).reduce((result, [key, value]) => result.replaceAll(`%${key}%`, String(value)), text);

/** One round's page: a released logo, a picture in the scan, 70 more files; the logo was looked for in steps 1 and 7. */
const wireRoundWorkspace = {
  workspace: {
    files: [
      { origin: "FILE_CHANGE", turnNumber: 1, stepId: "m51.call", folder: "web/example.com", state: "RELEASED", isVisibleToReader: true, isShown: false, isPosted: false, file: { fileChangeId: 1, path: "web/example.com/logo.png", changeType: "DOWNLOADED", sizeAfter: 3_000, contentType: "image/png", driveNodeId: 11 } },
      { origin: "FILE_CHANGE", turnNumber: 1, stepId: "m53.call", folder: "web/example.com", state: "PENDING_SCAN", isVisibleToReader: true, isShown: false, isPosted: false, file: { fileChangeId: 2, path: "web/example.com/hero.webp", changeType: "DOWNLOADED", sizeAfter: 40_000, contentType: "image/webp", driveNodeId: 12 } },
    ],
    totalCount: 72,
    allFileCount: 73,
    allByteCount: 2_200_000,
    matchingByteCount: 2_100_000,
    matchingReleasedCount: 22,
    matchingPendingScanCount: 50,
    matchingBlockedCount: 0,
    roundCounts: [{ turnNumber: 1, count: 72 }, { turnNumber: 2, count: 1 }],
    missingFiles: [
      { turnNumber: 1, stepId: "m51.call", subjectKey: "logo", subjectLabel: "Logo", reasonCode: "NOT_FOUND" },
      { turnNumber: 1, stepId: "m59.call", subjectKey: "logo", subjectLabel: "Logo", reasonCode: "NOT_FOUND" },
    ],
    limit: 7,
    offset: 0,
  },
};

const toolStep = (stepId: string, extra: Partial<AgentInspectStep> = {}): AgentInspectStep =>
  ({ key: stepId, stepId, kind: "TOOL_CALL", turnNumber: 1, status: "COMPLETED", toolName: "saveWebPage", fileChanges: [], durationMs: 13_000, ...extra }) as unknown as AgentInspectStep;

const roundSteps = [toolStep("m51.call"), toolStep("m53.call"), toolStep("m55.call"), toolStep("m57.call"), toolStep("m58.call"), toolStep("m58b.call"), toolStep("m59.call")];

/** An observer that sees every element at once: the round's block reads as soon as it is drawn. */
class SeeingIntersectionObserver {
  constructor(protected readonly callback: (entries: { isIntersecting: boolean }[]) => void) {}
  observe() {
    this.callback([{ isIntersecting: true }]);
  }
  unobserve() {}
  disconnect() {}
}

describe("the round's workspace", () => {
  beforeEach(() => {
    vi.stubGlobal("IntersectionObserver", SeeingIntersectionObserver);
  });
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("numbers the round's tool calls as the reader counts them, without a job's result row", () => {
    const numbers = buildStepNumbers([toolStep("m51.call"), { ...toolStep("m52.result"), resultOfBackgroundJobId: 7 } as AgentInspectStep, toolStep("m53.call")]);
    expect(numbers.get("m51.call")).toBe(1);
    expect(numbers.get("m53.call")).toBe(2);
    expect(numbers.has("m52.result")).toBe(false);
  });

  it("shows the round's files as tiles with a thumbnail only for a released picture, the scan state, what is missing and the link into the tab", () => {
    const showInTab = vi.fn();
    const renderFileThumbnail = vi.fn((_fileChange: { path: string }) => <img alt="" src="/thumb.png" />);
    const workspaceFiles = vi.fn(() => wireRoundWorkspace);
    renderInScope(<RoundWorkspaceBlock turnNumber={1} steps={roundSteps} />, { workspaceFiles }, { showInTab, renderFileThumbnail });
    expect(workspaceFiles).toHaveBeenCalledWith(expect.objectContaining({ conversationId: 19, turnNumber: 1, limit: 7 }));
    const block = document.querySelector('[data-slot="agent-round-workspace"]') as HTMLElement;
    expect(block.textContent).toContain("Workspace of this round");
    expect(block.textContent).toContain("72 files");
    expect(block.textContent).toContain("22 released");
    expect(block.textContent).toContain("50 in the scan");
    expect(screen.getByTestId("agent-round-workspace-missing").textContent).toBe("missing: Logo from steps 1 and 7");
    // two tiles of the page and "+70" for the rest of the round
    expect(screen.getAllByTestId("agent-round-workspace-tile")).toHaveLength(2);
    expect(block.textContent).toContain("+70");
    // the thumbnail only for the released picture, on the checkerboard; the held one stays hatched
    expect(renderFileThumbnail.mock.calls.length).toBeGreaterThan(0);
    expect(renderFileThumbnail.mock.calls.every(([fileChange]) => fileChange.path.endsWith("logo.png"))).toBe(true);
    const tiles = block.querySelectorAll('[data-slot="agent-workspace-file-tile"]');
    expect(tiles[0].getAttribute("data-thumbnail")).toBe("true");
    expect((tiles[0] as HTMLElement).style.backgroundSize).toBe("10px 10px");
    expect(tiles[1].getAttribute("data-thumbnail")).toBeNull();
    fireEvent.click(screen.getByTestId("agent-round-workspace-open-tab"));
    expect(showInTab).toHaveBeenCalledWith("files", { turnNumber: 1 });
    fireEvent.click(screen.getAllByTestId("agent-round-workspace-tile")[0]);
    expect(within(screen.getByTestId("agent-round-workspace-file-drawer")).getByTestId("agent-workspace-selected-file").textContent).toContain("logo.png");
  });

  it("says in the side column what the round stored, what it ran and links into the tabs on the round", () => {
    const showInTab = vi.fn();
    const runs = () => ({
      runs: [
        { kind: "JOB", turnNumber: 1, stepId: "m53.call", toolName: "saveWebPage", fileCount: 66, isCounted: true, backgroundJob: { id: 7, kind: "browser.download", label: "page download dl-7 of example.com", state: "SUCCEEDED" }, outcome: null },
        { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", fileCount: 2, isCounted: true, outcome: { actionKey: "web.pageSaved", status: "PARTIAL", issues: [{ subjectKey: "logo", reasonCode: "NOT_FOUND", severity: "WARNING" }] } },
        { kind: "IN_STEP", turnNumber: 1, stepId: "m55.call", toolName: "readWebPage", state: "COMPLETED", fileCount: 0, isCounted: false },
      ],
      roundCounts: [{ turnNumber: 1, count: 2 }],
      countedRunCount: 2,
      hasRunningRun: false,
    });
    const steps = [toolStep("m51.call"), toolStep("m53.call", { foregroundMs: 211_000, detachWindowMs: 30_000 }), toolStep("m55.call")];
    renderInScope(<RoundSideFacts turnNumber={1} steps={steps} isRunning={false} requestCount={11} />, { workspaceFiles: () => wireRoundWorkspace, runs }, { showInTab });
    const facts = document.querySelector('[data-slot="agent-round-side-facts"]') as HTMLElement;
    expect(facts.textContent).toContain("Waiting time");
    expect(facts.textContent).toContain("Step 2");
    expect(facts.textContent).toContain("Files of this round");
    expect(facts.textContent).toContain("Missing");
    expect(facts.textContent).toContain("#7 finished");
    expect(facts.textContent).toContain("1 · with a hint");
    expect(facts.textContent).toContain("1 · not counted");
    fireEvent.click(within(facts).getByText("Background jobs (2)"));
    expect(showInTab).toHaveBeenCalledWith("backgroundJobs", { turnNumber: 1 });
    fireEvent.click(within(facts).getByText("Requests (11)"));
    expect(showInTab).toHaveBeenCalledWith("requests", { turnNumber: 1 });
  });

  it("opens the round at its workspace from the chips when the view asks for it", () => {
    const onOpenWorkspace = vi.fn();
    const showInTab = vi.fn();
    const turn = { turnNumber: 1, startedAt: null, isRunning: false, totals: { durationMs: null }, summary: { fileCount: 73, runCount: 3, requestCount: 0, notableIssues: [], outcomeState: "ANSWERED" } } as unknown as AgentInspectTurn;
    renderInScope(<RoundSummary turn={turn} authorLabel="Owner" onOpenWorkspace={onOpenWorkspace} />, {}, { showInTab });
    fireEvent.click(screen.getByTestId("agent-round-files"));
    fireEvent.click(screen.getByTestId("agent-round-runs"));
    expect(onOpenWorkspace).toHaveBeenCalledTimes(2);
    expect(showInTab).not.toHaveBeenCalled();
  });
});

describe("the runs", () => {
  it("draws a line only under a counted run, an older server's run counts", () => {
    expect(isCountedRunStep(toolStep("a", { isCountedRun: true }))).toBe(true);
    expect(isCountedRunStep(toolStep("b", { isCountedRun: false, runsAsBackgroundJobTool: true }))).toBe(false);
    expect(isCountedRunStep(toolStep("c", { runsAsBackgroundJobTool: true }))).toBe(true);
    expect(isCountedRunStep(toolStep("d", { isCountedRun: true, resultOfBackgroundJobId: 7 }))).toBe(false);
    expect(isCountedRunStep(toolStep("e"))).toBe(false);
  });

  it("words a run under its step: the job in the reader's language, its files, how it ended and the wait over the window", () => {
    const showInTab = vi.fn();
    const step = toolStep("m53.call", {
      isCountedRun: true,
      fileCount: 66,
      foregroundMs: 211_000,
      detachWindowMs: 30_000,
      backgroundJob: { id: 7, kind: "browser.download", label: "page download dl-7 of example.com", state: "SUCCEEDED", startedAt: "2026-12-09 14:06:01", endedAt: "2026-12-09 14:06:28" },
      outcome: { actionKey: "web.pageSaved", target: { label: "example.com/fi-fi", kind: "URL", reference: null }, status: "DONE", counts: [], issues: [], notes: [], attemptKey: null, phases: [], order: [], fileReferences: [], omittedFileReferenceCount: 0 },
    } as Partial<AgentInspectStep>);
    renderInScope(<RoundRunLine step={step} isRoundRunning={false} />, {}, { showInTab });
    const line = document.querySelector('[data-slot="agent-run-line"]') as HTMLElement;
    expect(line.getAttribute("data-run-kind")).toBe("JOB");
    expect(line.textContent).toContain("Job #7");
    expect(line.textContent).toContain("Download of example.com/fi-fi");
    expect(line.textContent).not.toContain("dl-7");
    expect(line.textContent).toContain("66 files");
    expect(line.textContent).toContain("27 s in the background");
    expect(line.textContent).toContain("Finished");
    expect(document.querySelector('[data-slot="agent-run-line-wait"]')?.textContent).toContain("Held the round for 3:31 min");
    fireEvent.click(screen.getByTestId("agent-run-line-files"));
    expect(showInTab).toHaveBeenCalledWith("files", { backgroundJobId: 7, turnNumber: 1 });
  });

  it("says that a job goes on after its round ended", () => {
    const step = toolStep("m53.call", { isCountedRun: true, backgroundJob: { id: 8, kind: "sandbox.exec", label: "npm run build", state: "RUNNING", startedAt: "2026-12-09 14:06:01", endedAt: null } } as Partial<AgentInspectStep>);
    renderInScope(<RoundRunLine step={step} isRoundRunning={false} />);
    expect(screen.getByTestId("agent-run-line-goes-on")).toBeTruthy();
    expect(document.querySelector('[data-slot="agent-run-line"]')?.textContent).toContain("Command in the sandbox: npm run build");
  });

  it("names a job by its kind, never by the provider's English label", () => {
    expect(describeBackgroundJob({ kind: "browser.download", toolName: null, label: "page download dl-61 of de.wikipedia.org" }, translate)).toBe("Download of a web page");
    expect(describeBackgroundJob({ kind: "timer", toolName: null, label: "look at the download again" }, translate)).toBe("Wake-up: look at the download again");
    expect(describeBackgroundJob({ kind: "tool.call", toolName: "writeDueChronicleNodes", label: "tool call" }, translate)).toBe("Write due chronicle nodes in the background");
    expect(describeBackgroundJob({ kind: "unknown.kind", toolName: null }, translate)).toBe("Background job");
  });

  it("counts only the counted runs and lists the short ones apart", () => {
    const runs = mapAgentInspectRuns({
      runs: [
        { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", fileCount: 2, isCounted: true },
        { kind: "IN_STEP", turnNumber: 1, stepId: "m55.call", toolName: "readWebPage", state: "COMPLETED", fileCount: 0, isCounted: false },
      ],
      roundCounts: [{ turnNumber: 1, count: 1 }],
      countedRunCount: 1,
      hasRunningRun: false,
    });
    expect(runs.countedRunCount).toBe(1);
    expect(runs.runs.map((run) => run.isCounted)).toEqual([true, false]);
    renderInScope(<BackgroundJobsPanel turnNumber={null} onTurnNumberChange={() => undefined} />, { runs: () => ({ ...runs, runs: [
      { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", fileCount: 2, isCounted: true },
      { kind: "IN_STEP", turnNumber: 1, stepId: "m55.call", toolName: "readWebPage", state: "COMPLETED", fileCount: 0, isCounted: false },
    ] }) });
    expect(screen.getAllByTestId("agent-run")).toHaveLength(1);
    expect(screen.getByText("1 short run · not counted")).toBeTruthy();
  });
});

describe("the workspace tab at all rounds", () => {
  it("stands one group per round, newest first, each to fold", () => {
    const wire = {
      workspace: {
        ...wireRoundWorkspace.workspace,
        files: [
          ...wireRoundWorkspace.workspace.files,
          { origin: "FILE_CHANGE", turnNumber: 2, stepId: "m70.call", folder: "web", state: "RELEASED", isVisibleToReader: true, isShown: false, isPosted: true, file: { fileChangeId: 3, path: "web/logo-header.svg", changeType: "ADDED", sizeAfter: 3_000 } },
        ],
        totalCount: 3,
        limit: 200,
      },
    };
    const roundFacts = new Map([[2, { startedAt: "2026-12-09 14:11:00", requestExcerpt: "cut the logo out" }]]);
    renderInScope(<WorkspacePanel turnNumber={null} stepId={null} backgroundJobId={null} onFilterChange={() => undefined} fallback={null} roundFacts={roundFacts} />, { workspaceFiles: () => wire });
    const rounds = Array.from(document.querySelectorAll('[data-slot="agent-workspace-round"]'));
    expect(rounds.map((round) => round.getAttribute("data-turn-number"))).toEqual(["2", "1"]);
    const newestHead = rounds[0].querySelector('[data-slot="agent-workspace-round-head"]') as HTMLElement;
    expect(newestHead.textContent).toContain("„cut the logo out“");
    expect(newestHead.textContent).toContain("1 posted");
    fireEvent.click(newestHead);
    expect(within(rounds[0] as HTMLElement).queryAllByTestId("agent-workspace-file")).toHaveLength(0);
    expect(within(rounds[1] as HTMLElement).getAllByTestId("agent-workspace-file")).toHaveLength(2);
  });
});
