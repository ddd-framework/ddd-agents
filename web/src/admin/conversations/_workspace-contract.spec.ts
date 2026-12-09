import { describe, expect, it } from "vitest";
import { mapWireConversationActivity } from "../../client/http/agents-http-mappers";
import { mapWireToolCallOutcome, mapWireTraceChatDelivery, mapWireTraceStep, mapWireTurnSummary, mapWireTurnTraces } from "../../client/http/agents-http-trace-mappers";
import { buildAgentInspectRequests } from "./agent-inspect-api";
import { mapAgentInspectRuns, mapAgentInspectTrace, mapAgentInspectWorkspace } from "./agent-inspect-mappers";

/** The outcome of step 1 of conversation 19 as `ToolCallOutcome` serializes it (sets as `{ elements }`). */
const wireOutcome = {
  actionKey: "web.pageSaved",
  target: { label: "example.com", kind: "URL" },
  status: "PARTIAL",
  counts: { elements: [{ unitKey: "files", value: 2 }, { unitKey: "", value: 1 }] },
  issues: { elements: [{ subjectKey: "logo", reasonCode: "NOT_FOUND", severity: "WARNING" }, { subjectKey: "x" }] },
  notes: { elements: [{ noteKey: "redirected", parameters: { to: "example.com/fi-fi", count: 2 } }, { noteKey: "empty", parameters: [] }] },
  attemptKey: "logo@example.com",
  phases: { elements: [{ phaseKey: "capture", startedAt: "2026-12-09 14:02:10.000", endedAt: "2026-12-09 14:02:23.000", budgetSeconds: 190, inForeground: true, followedByKey: "download" }] },
  order: { elements: [{ labelKey: "address", value: "example.com" }, { labelKey: "lookedFor", value: "" }] },
  fileReferences: { elements: [{ path: "web/example.com/pages/fi-fi/page.html", role: "pageText", sizeBytes: 30_000 }, { mountName: "x" }] },
  omittedFileReferenceCount: 0,
};

describe("the contract of the workspace view", () => {
  it("maps a tool call's outcome and leaves out parts without their key", () => {
    const outcome = mapWireToolCallOutcome(wireOutcome);
    expect(outcome).toMatchObject({
      actionKey: "web.pageSaved",
      target: { label: "example.com", kind: "URL", reference: null },
      status: "PARTIAL",
      counts: [{ unitKey: "files", value: 2 }],
      issues: [{ subjectKey: "logo", subjectLabel: null, reasonCode: "NOT_FOUND", severity: "WARNING" }],
      notes: [
        { noteKey: "redirected", parameters: { to: "example.com/fi-fi", count: "2" } },
        { noteKey: "empty", parameters: {} },
      ],
      attemptKey: "logo@example.com",
      phases: [{ phaseKey: "capture", budgetSeconds: 190, inForeground: true, followedByKey: "download" }],
      order: [{ labelKey: "address", value: "example.com" }],
      fileReferences: [{ path: "web/example.com/pages/fi-fi/page.html", role: "pageText", sizeBytes: 30_000, driveNodeId: null }],
    });
    expect(mapWireToolCallOutcome({ status: "DONE" }), "an outcome names its action").toBeNull();
    expect(mapWireToolCallOutcome({ actionKey: "x", status: "ODD" })?.status).toBe("DONE");
  });

  it("carries the outcome, the attempt and the wait on a step", () => {
    const step = mapWireTraceStep(
      { kind: "TOOL_CALL", stepId: "m51.call", toolName: "saveWebPage", outcome: wireOutcome, attemptNumber: 1, attemptCount: 3, runsAsBackgroundJobTool: true, foregroundMs: 211_000, detachWindowMs: 30_000 },
      0,
    );
    expect(step).toMatchObject({ attemptNumber: 1, attemptCount: 3, runsAsBackgroundJobTool: true, foregroundMs: 211_000, detachWindowMs: 30_000 });
    expect(step?.outcome?.actionKey).toBe("web.pageSaved");
    expect(mapWireTraceStep({ kind: "TOOL_CALL" }, 0)?.outcome).toBeNull();
  });

  it("maps a round's summary, its notable issues and an answer's chat delivery", () => {
    const summary = mapWireTurnSummary({
      originAuthorKind: "OWNER",
      originAuthorName: "Jana Example-Muster",
      originPlace: "int-support",
      originProvider: "SLACK",
      outcomeState: "ANSWERED",
      answerExcerpt: "Auf example.com liegt das Logo nicht als eigene Datei.",
      durationMs: 350_000,
      costInUSD: 0.0274,
      fileCount: 73,
      runCount: 3,
      requestCount: 11,
      stepCount: 7,
      attemptGroups: { elements: [{ attemptKey: "logo@example.com", attemptCount: 3, hasDone: false, stepIds: ["m51.call", "m60.call"], lastReasonCode: "NOT_FOUND" }] },
      notableIssues: { elements: [{ kind: "OVER_DETACH_WINDOW", turnNumber: 1, stepId: "m53.call", valueMs: 211_000, limitMs: 30_000 }, { kind: "UNKNOWN" }] },
    });
    expect(summary).toMatchObject({ outcomeState: "ANSWERED", costInUsd: 0.0274, fileCount: 73, runCount: 3, requestCount: 11, originPlace: "int-support" });
    expect(summary?.attemptGroups[0]).toMatchObject({ attemptCount: 3, hasDone: false, stepIds: ["m51.call", "m60.call"] });
    expect(summary?.notableIssues).toHaveLength(1);
    expect(mapWireTraceChatDelivery({ state: "POSTED", postedAt: "2026-12-09 14:06:31", isPermalinkHidden: true, place: "int-support", provider: "SLACK" })).toEqual({
      state: "POSTED",
      postedAt: "2026-12-09 14:06:31",
      permalink: null,
      isPermalinkHidden: true,
      place: "int-support",
      provider: "SLACK",
    });
    const traces = mapWireTurnTraces({ totalTurnCount: 1, elements: [{ turnNumber: 1, summary: { outcomeState: "RUNNING" } }], notableIssues: [{ kind: "STEP_FAILED", count: 1 }] });
    expect(traces.turns[0].summary?.outcomeState).toBe("RUNNING");
    expect(traces.notableIssues).toHaveLength(1);
    expect(mapAgentInspectTrace({ trace: { elements: [], notableIssues: { elements: [{ kind: "FILES_NOT_RELEASED", count: 50 }] } } }).notableIssues[0]).toMatchObject({ kind: "FILES_NOT_RELEASED", count: 50 });
  });

  it("maps a page of the conversation's files with its sums, rounds and missing files", () => {
    const workspace = mapAgentInspectWorkspace({
      workspace: {
        files: {
          elements: [
            {
              origin: "FILE_CHANGE",
              file: { fileChangeId: 9, path: "web/example.com/pages/fi-fi/images/hero.webp", changeType: "DOWNLOADED", sizeAfter: 40_000, sourceUrl: "https://example.com/img/hero.webp", agentBackgroundJobId: 7, fileRole: "image" },
              turnNumber: 1,
              stepId: "m53.call",
              folder: "web/example.com/pages/fi-fi/images",
              state: "PENDING_SCAN",
              isVisibleToReader: true,
              isPosted: false,
            },
            { origin: "OUTCOME", file: { path: "logo.svg" }, state: "ODD" },
          ],
        },
        totalCount: 2,
        allFileCount: 74,
        allByteCount: 2_200_000,
        releasedCount: 24,
        pendingScanCount: 50,
        roundCounts: { elements: [{ turnNumber: 2, count: 1 }, { turnNumber: 1, count: 73 }] },
        missingFiles: { elements: [{ turnNumber: 1, stepId: "m51.call", subjectKey: "logo", reasonCode: "NOT_FOUND", targetLabel: "example.com" }, { turnNumber: 1 }] },
        limit: 200,
        isScanStateShownToEveryReader: false,
        stepOutcomes: { elements: [{ stepId: "m53.call", toolName: "saveWebPage", outcome: { actionKey: "web.pageSaved", status: "DONE", counts: [{ unitKey: "files", value: 12 }] } }, { stepId: "m54.call" }, { outcome: { actionKey: "x" } }] },
      },
    });
    expect(workspace.files[0]).toMatchObject({ state: "PENDING_SCAN", file: { changeType: "DOWNLOADED", agentBackgroundJobId: 7, fileRole: "image", sourceUrl: "https://example.com/img/hero.webp" } });
    expect(workspace.files[1]).toMatchObject({ origin: "OUTCOME", state: null, isVisibleToReader: false });
    expect(workspace.roundCounts).toEqual([
      { turnNumber: 1, count: 73 },
      { turnNumber: 2, count: 1 },
    ]);
    expect(workspace.missingFiles).toHaveLength(1);
    expect(workspace).toMatchObject({ allFileCount: 74, pendingScanCount: 50, blockedCount: 0, limit: 200 });
    expect(workspace.stepOutcomes).toHaveLength(1);
    expect(workspace.stepOutcomes[0]).toMatchObject({ stepId: "m53.call", toolName: "saveWebPage", outcome: { actionKey: "web.pageSaved", counts: [{ unitKey: "files", value: 12 }] } });
    expect(mapAgentInspectWorkspace(undefined).files).toEqual([]);
    expect(mapAgentInspectWorkspace(undefined).stepOutcomes).toEqual([]);
  });

  it("maps the runs: a job with its stored job, a run that ended in its step", () => {
    const runs = mapAgentInspectRuns({
      runs: [
        { kind: "JOB", turnNumber: 1, stepId: "m53.call", toolName: "saveWebPage", state: "SUCCEEDED", foregroundMs: 211_000, detachWindowMs: 30_000, fileCount: 66, backgroundJob: { id: 7, label: "site download", state: "SUCCEEDED" }, outcome: wireOutcome },
        { kind: "IN_STEP", turnNumber: 1, stepId: "m51.call", toolName: "saveWebPage", state: "COMPLETED", durationMs: 13_000, fileCount: 2 },
      ],
      roundCounts: [{ turnNumber: 1, count: 2 }],
    });
    expect(runs.runs[0]).toMatchObject({ kind: "JOB", backgroundJob: { id: 7, label: "site download" }, outcome: { actionKey: "web.pageSaved" }, fileCount: 66 });
    expect(runs.runs[1]).toMatchObject({ kind: "IN_STEP", backgroundJob: null, outcome: null, durationMs: 13_000 });
    expect(runs.roundCounts).toEqual([{ turnNumber: 1, count: 2 }]);
  });

  it("asks the workspace and the runs with their filters", () => {
    const requests = buildAgentInspectRequests("/api/admin/ai/agentInspect/");
    expect(requests.workspaceFiles({ conversationId: 19, turnNumber: 1, states: ["PENDING_SCAN", "UNKNOWN"], onlyPosted: true, agentBackgroundJobId: 7, limit: 200, offset: 0 }).url).toBe(
      "/api/admin/ai/agentInspect/19/workspaceFiles?turnNumber=1&states=PENDING_SCAN%2CUNKNOWN&onlyPosted=1&agentBackgroundJobId=7&limit=200&offset=0",
    );
    expect(requests.workspaceFiles({ conversationId: 19 }).url).toBe("/api/admin/ai/agentInspect/19/workspaceFiles");
    expect(requests.runs({ conversationId: 19, turnNumber: 2 }).url).toBe("/api/admin/ai/agentInspect/19/runs?turnNumber=2");
  });

  it("reads the live phases of a reader's activity and leaves them out of the owner's read", () => {
    const activity = mapWireConversationActivity({
      turnMessageId: 40,
      turnRunning: true,
      livePhases: { elements: [{ toolCallMessageId: 60, toolName: "saveWebPage", stepId: "m60.call", phase: { phaseKey: "capture", startedAt: "2026-12-09 14:06:45.000", budgetSeconds: 190, inForeground: true }, detachWindowMs: 30_000, targetLabel: "example.com/fi-fi" }, { toolName: "x" }] },
      turnStartedAt: "2026-12-09 14:02:08",
      stepCount: 7,
      pendingScanFileCount: 50,
    });
    expect(activity.livePhases).toEqual([
      {
        toolCallMessageId: 60,
        toolName: "saveWebPage",
        stepId: "m60.call",
        phaseKey: "capture",
        phaseStartedAt: "2026-12-09 14:06:45.000",
        budgetSeconds: 190,
        inForeground: true,
        followedByKey: null,
        detachWindowMs: 30_000,
        callStartedAt: null,
        targetLabel: "example.com/fi-fi",
      },
    ]);
    expect(activity).toMatchObject({ stepCount: 7, pendingScanFileCount: 50, turnStartedAt: "2026-12-09 14:02:08" });
    expect(mapWireConversationActivity({ turnRunning: false }).livePhases).toBeUndefined();
  });
});
