import type { TraceStep, TraceSubAgent, TraceTurnTotals } from "./trace-types";

// Steps and sub-agents the specs of the trace blocks share.

export const TERMINAL_OUTPUT = Array.from({ length: 20 }, (_, index) => `line ${index + 1}`).join("\n");

export const SPEC_DIFF = [
  "--- a/work/build_report.py",
  "+++ b/work/build_report.py",
  "@@ -12,4 +12,6 @@ def build_report(teams):",
  "     rows = []",
  "     for team in teams:",
  "-        rows.append([team.name, team.km])",
  "+        average = team.km / max(team.riders, 1)",
  "+        rows.append([team.name, team.km, round(average, 1)])",
  "+    rows.sort(key=lambda row: row[1], reverse=True)",
  "     return rows",
  "",
].join("\n");

export const SPEC_STEPS: TraceStep[] = [
  { key: "1:THINKING:0", kind: "THINKING", durationMs: 4000, modelCall: { reasoningTokens: 1200 } },
  {
    key: "1:SKILL_LOAD:1",
    kind: "SKILL_LOAD",
    status: "COMPLETED",
    line: "Loaded the ticket skills",
    loadedSkillNames: ["Support.Ticket", "Activities.Placement"],
    durationMs: 120,
  },
  {
    key: "2:TOOL_CALL:call-1",
    kind: "TOOL_CALL",
    status: "COMPLETED",
    toolName: "findActivities",
    toolNameInWords: "find activities",
    deliveredThroughCallTool: true,
    effect: "READ",
    line: "Looked up the rides of the account",
    durationMs: 420,
    entityReferences: [{ argumentName: "accountId", id: 4211 }],
    argumentsJson: '{"accountId":4211,"top":20}',
    result: "3 rides found",
    resultChars: 1840,
    isResultCut: true,
  },
  {
    key: "3:TOOL_CALL:call-2",
    kind: "TOOL_CALL",
    status: "COMPLETED",
    toolName: "runCommand",
    effect: "WORKSPACE",
    line: "Ran the tests",
    durationMs: 1900,
    terminal: { command: "pytest -q tests/", cwd: "/workspace/work", exitCode: 1, durationMs: 1900, output: TERMINAL_OUTPUT, errorOutput: "E  AssertionError" },
  },
  {
    key: "4:TOOL_CALL:call-3",
    kind: "TOOL_CALL",
    status: "COMPLETED",
    toolName: "editFile",
    effect: "WORKSPACE",
    line: "Edited the report script",
    durationMs: 300,
    fileChanges: [{ id: 7, path: "work/build_report.py", changeType: "MODIFIED", linesAdded: 3, linesRemoved: 1, diffState: "INLINE", diffPreview: SPEC_DIFF }],
  },
  {
    key: "5:TOOL_CALL:call-4",
    kind: "TOOL_CALL",
    status: "PENDING",
    toolName: "deleteActivity",
    effect: "DELETE",
    line: "Wants to delete the double ride",
    isHeldForConsent: true,
  },
  { key: "5:MODEL_CALL:5", kind: "MODEL_CALL", durationMs: 2100, modelCall: { modelName: "model-large", effort: "medium", inputTokens: 219000, outputTokens: 800, cachePercent: 94, costInUsd: 0.022 } },
];

export const SPEC_SUB_AGENTS: TraceSubAgent[] = [
  {
    number: 1,
    label: "Check the price list",
    taskText: "Compare the price list with the offer.",
    skillNames: ["Research.Web"],
    childConversationId: 9001,
    status: "COMPLETED",
    modelName: "model-small",
    costInUsd: 0.004,
    inputTokens: 12000,
    outputTokens: 600,
    runs: [{ runNumber: 1, status: "COMPLETED", startedAt: "2026-11-28 10:00:00", finishedAt: "2026-11-28 10:00:38", verdict: "The price list matches." }],
  },
  {
    number: 2,
    label: "Read the contract",
    childConversationId: 9002,
    status: "COMPLETED",
    runs: [{ runNumber: 1, status: "COMPLETED", startedAt: "2026-11-28 10:00:00", finishedAt: "2026-11-28 10:01:10", verdict: "Two clauses differ." }],
  },
  { number: 3, label: "Summarise the mails", childConversationId: 9003, status: "RUNNING", runs: [{ runNumber: 1, status: "RUNNING", startedAt: "2026-11-28 10:00:05" }] },
];

/** The figures of a turn of ten model calls: the tokens add up every call, the context is that of the last one. */
export const SPEC_TURN_TOTALS_MANY_CALLS: TraceTurnTotals = {
  modelName: "model-large",
  effort: "medium",
  inputTokens: 248120,
  outputTokens: 2400,
  cachePercent: 85,
  costInUsd: 0.02,
  durationMs: 33700,
  modelCallCount: 10,
  newestModelCallInputTokens: 25949,
};

/** The figures of a turn of one model call. */
export const SPEC_TURN_TOTALS_ONE_CALL: TraceTurnTotals = {
  modelName: "model-large",
  effort: "medium",
  inputTokens: 21647,
  outputTokens: 310,
  cachePercent: 53,
  costInUsd: 0.004,
  durationMs: 4200,
  modelCallCount: 1,
  newestModelCallInputTokens: 21647,
};
