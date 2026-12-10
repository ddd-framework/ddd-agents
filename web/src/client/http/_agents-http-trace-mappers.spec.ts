import { describe, expect, test, vi } from "vitest";
import {
  mapWireContextComposition,
  mapWireTurnStop,
  mapWireFileChangeDiff,
  mapWireTraceFileChange,
  mapWireTraceStep,
  mapWireTurnTrace,
  mapWireTurnTraces,
} from "./agents-http-trace-mappers";
import type { WireTurnTracesResponse } from "./agents-http-trace-wire";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The mappers of the trace routes are tolerant: the server's names are read (`initiatorMessageId`, `fileChangeId`,
 * `costInUSD`, `wasHeldForOwnerConsent`), a missing field reads as null, false or an empty list, a value outside a
 * vocabulary as null, a step of an unknown kind is left out, and the traces are found in the answer itself or in one
 * of its fields. The HTTP client calls the four routes with the query the trace read takes.
 */

const WIRE_TRACES = {
  aiConversationId: 52,
  detailLevel: "DEBUG",
  totalTurnCount: 3,
  hasOlderTurns: true,
  newestMessageIndex: 41,
  isRunLive: true,
  runState: "RUNNING",
  turns: {
    elements: [
      {
        turnNumber: 3,
        initiatorMessageId: 900,
        initiatorMessageIndex: 36,
        startedAt: "2026-11-28 10:00:00",
        durationMs: 16800,
        outcome: "answered",
        isRunning: false,
        modelName: "model-large",
        reasoningEffort: "medium",
        commandCount: 1,
        fileCount: 1,
        linesAdded: 3,
        linesRemoved: 1,
        inputTokens: 200000,
        outputTokens: 800,
        cachedInputTokens: 188000,
        costInUSD: 0.022,
        steps: {
          elements: [
            {
              kind: "TOOL_CALL",
              messageId: 901,
              toolCallId: "call-1",
              toolName: "runCommand",
              deliveredThroughCallTool: true,
              effect: "WORKSPACE",
              status: "COMPLETED",
              durationMs: 1900,
              line: "Ran the tests",
              entityReferences: { elements: [{ argumentName: "accountId", id: 4211 }, { argumentName: "", id: 1 }, { id: 2 }] },
              wasHeldForOwnerConsent: true,
              wasRefusedAsDuplicate: true,
              terminal: { command: "pytest -q", cwd: "/workspace", exitCode: 1, output: "x", isTruncated: true },
              fileChanges: {
                elements: [{ fileChangeId: 7, path: "work/a.py", changeType: "MODIFIED", linesAdded: 3, linesRemoved: 1, diffState: "STORED", diffPreview: "@@ -1 +1 @@" }],
              },
              widget: { type: "ApprovalRequest" },
              loadedSkillNames: "Support.Ticket, Activities.Placement",
              modelCall: { modelName: "model-large", reasoningEffort: "medium", inputTokens: 10, costInUSD: 0.001 },
              loadedSkills: [{ name: "Support.Ticket", residentTokens: 900, isNew: true, tools: { elements: [{ name: "findTickets", usageCount: 2 }] } }],
            },
            { kind: "SOMETHING_NEW", messageId: 902 },
            {
              kind: "SUB_AGENT",
              status: "A_STATUS_OF_TOMORROW",
              effect: "TELEPORT",
              subAgent: {
                number: 2,
                label: "Read the contract",
                skillNames: ["Research.Web"],
                childConversationId: 9002,
                childModelNames: "model-small",
                childCostInUSD: 0.004,
                childInputTokens: 12000,
                runs: [{ runNumber: 1, status: "RUNNING", startedAt: "2026-11-28 10:00:05", costInUsd: 0.002 }],
              },
            },
          ],
        },
      },
    ],
  },
} as unknown as WireTurnTracesResponse;

describe("mapWireTurnTraces", () => {
  test("reads the server's trace, whether it is the answer or sits in one of its fields", () => {
    for (const response of [WIRE_TRACES, { agentTurnTraces: WIRE_TRACES } as WireTurnTracesResponse]) {
      const traces = mapWireTurnTraces(response);
      expect(traces).toMatchObject({ conversationId: 52, level: "DEBUG", hasOlderTurns: true, newestMessageIndex: 41, isRunLive: true });
      expect(traces.turns).toHaveLength(1);
      const turn = traces.turns[0];
      expect(turn).toMatchObject({ turnNumber: 3, turnMessageId: 900, startedAt: "2026-11-28 10:00:00", isRunning: false });
      expect(turn.totals).toMatchObject({
        durationMs: 16800,
        costInUsd: 0.022,
        cachePercent: 94,
        modelName: "model-large",
        effort: "medium",
        outcome: "answered",
        commandCount: 1,
        fileCount: 1,
        linesAdded: 3,
        linesRemoved: 1,
        stepCount: 2,
      });
      // The step of a kind the binding does not know is left out.
      expect(turn.steps.map((step) => step.kind)).toEqual(["TOOL_CALL", "SUB_AGENT"]);
    }
  });

  test("maps a step with the server's names and keeps what it cannot read as null", () => {
    const [toolStep, subAgentStep] = mapWireTurnTraces(WIRE_TRACES).turns[0].steps;
    expect(toolStep).toMatchObject({
      key: "901:TOOL_CALL:call-1",
      toolName: "runCommand",
      deliveredThroughCallTool: true,
      effect: "WORKSPACE",
      status: "COMPLETED",
      isHeldForConsent: true,
      isRefused: true,
      widgetType: "ApprovalRequest",
      entityReferences: [{ argumentName: "accountId", id: 4211 }],
      loadedSkillNames: ["Support.Ticket", "Activities.Placement"],
      terminal: { command: "pytest -q", exitCode: 1, isTruncated: true, isBackground: false, timedOut: false, errorOutput: null },
      modelCall: { modelName: "model-large", effort: "medium", inputTokens: 10, outputTokens: null, costInUsd: 0.001 },
    });
    expect(toolStep.fileChanges).toEqual([expect.objectContaining({ id: 7, path: "work/a.py", diffState: "STORED", sha256After: null, isBinary: false })]);
    expect(toolStep.loadedSkills).toEqual([
      { name: "Support.Ticket", residentTokens: 900, isNew: true, isAlwaysLoaded: false, cause: null, tools: [{ name: "findTickets", residentTokens: null, usageCount: 2 }] },
    ]);

    // No message, no call id: the key takes the step's place in its turn. Values outside the vocabularies read as null.
    expect(subAgentStep).toMatchObject({ key: "event:SUB_AGENT:2", messageId: null, status: null, effect: null, terminal: null, fileChanges: [], loadedSkills: null });
    expect(subAgentStep.subAgent).toMatchObject({
      number: 2,
      label: "Read the contract",
      skillNames: ["Research.Web"],
      childConversationId: 9002,
      status: "RUNNING",
      modelName: "model-small",
      costInUsd: 0.004,
      inputTokens: 12000,
      outputTokens: null,
      runs: [{ runNumber: 1, status: "RUNNING", finishedAt: null, costInUsd: 0.002 }],
    });
  });

  test("answers an empty trace for an empty or a foreign answer", () => {
    for (const response of [null, undefined, {}, { message: "ok" }, [] as unknown] as Array<WireTurnTracesResponse | null | undefined>) {
      expect(mapWireTurnTraces(response)).toEqual({
        conversationId: null,
        level: "STEPS",
        turns: [],
        windowMode: null,
        totalTurnCount: null,
        firstTurnNumber: null,
        lastTurnNumber: null,
        hasOlderTurns: false,
        hasNewerTurns: false,
        newestMessageIndex: null,
        isRunLive: false,
        traceViewPolicy: null,
        chatThread: null,
      });
    }
  });

  test("reads the texts of a turn, the interim text of a step and the paging facts of the read", () => {
    const traces = mapWireTurnTraces({
      trace: {
        aiConversationId: 31064,
        detailLevel: "STEPS",
        windowMode: "FROM_TURN",
        totalTurnCount: 13,
        firstTurnNumber: 10,
        lastTurnNumber: 10,
        hasOlderTurns: true,
        hasNewerTurns: true,
        turns: [
          {
            turnNumber: 10,
            initiatorMessageId: 168721,
            isStoppedByOwner: true,
            initiatorMessage: { messageId: 168721, messageIndex: 4, authorKind: "OWNER", text: "Research the funding.", textChars: 21, isTextCut: false, createdAt: "2026-11-28 21:08:10" },
            answerMessages: [
              { messageId: 168722, messageIndex: 5, authorKind: "ASSISTANT", text: "I look at each state.", textChars: 21, isInterim: true, modelLabel: "GPT6 LUNA" },
              { messageId: 168726, messageIndex: 9, authorKind: "ASSISTANT", text: "I stopped", textChars: 4200, isTextCut: true, signalSource: "TURN_STOPPED_BY_OWNER", widgetTypes: ["Table"] },
              "no message",
            ],
            steps: [{ kind: "THINKING", stepId: "m168722.model", messageId: 168722, assistantText: "I look at each state.", assistantTextChars: 21, isAssistantTextCut: false }],
          },
        ],
      },
    } as unknown as WireTurnTracesResponse);
    expect(traces).toMatchObject({ windowMode: "FROM_TURN", totalTurnCount: 13, firstTurnNumber: 10, lastTurnNumber: 10, hasOlderTurns: true, hasNewerTurns: true });
    const turn = traces.turns[0];
    expect(turn.isStoppedByOwner).toBe(true);
    expect(turn.initiatorMessage).toMatchObject({ messageId: 168721, authorKind: "OWNER", text: "Research the funding.", isTextCut: false, isInterim: false, modelLabel: null, widgetTypes: [] });
    expect(turn.answerMessages).toHaveLength(2);
    expect(turn.answerMessages[0]).toMatchObject({ isInterim: true, modelLabel: "GPT6 LUNA", modelName: null, signalSource: null });
    expect(turn.answerMessages[1]).toMatchObject({ isTextCut: true, textChars: 4200, signalSource: "TURN_STOPPED_BY_OWNER", widgetTypes: ["Table"] });
    expect(turn.steps[0]).toMatchObject({ assistantText: "I look at each state.", assistantTextChars: 21, isAssistantTextCut: false });

    // A server that sends none of it: no texts, no interim text, the numbers of the window from its turns.
    const plain = mapWireTurnTraces({ turns: [{ turnNumber: 4, steps: [{ kind: "TOOL_CALL" }] }] } as unknown as WireTurnTracesResponse);
    expect(plain).toMatchObject({ windowMode: null, firstTurnNumber: 4, lastTurnNumber: 4, hasNewerTurns: false });
    expect(plain.turns[0]).toMatchObject({ isStoppedByOwner: false, initiatorMessage: null, answerMessages: [] });
    expect(plain.turns[0].steps[0]).toMatchObject({ assistantText: null, assistantTextChars: null, isAssistantTextCut: false });
  });

  test("takes the totals from an object of their own when one arrives and counts what the server leaves out", () => {
    const turn = mapWireTurnTrace({
      turnMessageId: 12,
      isRunning: true,
      totals: { durationMs: 5, costInUsd: 1.5, effort: "high" },
      steps: [{ kind: "TOOL_CALL", terminal: { command: "ls" } }, { kind: "TOOL_CALL", fileChanges: [{ path: "a" }, { path: "b" }] }],
    });
    expect(turn).toMatchObject({ turnNumber: 0, turnMessageId: 12, isRunning: true });
    expect(turn.totals).toMatchObject({ durationMs: 5, costInUsd: 1.5, effort: "high", stepCount: 2, commandCount: 1, fileCount: 2, linesAdded: 0, cachePercent: null });
  });

  test("reads the model call count and takes the context from the turn's last model call", () => {
    const turn = mapWireTurnTrace({
      turnNumber: 2,
      modelCallCount: 3,
      inputTokens: 70000,
      outputTokens: 900,
      steps: [
        { kind: "MODEL_CALL", modelCall: { inputTokens: 21000, outputTokens: 300 } },
        { kind: "TOOL_CALL", toolName: "readFile" },
        { kind: "MODEL_CALL", modelCall: { inputTokens: 23500, outputTokens: 300 } },
        { kind: "TOOL_CALL", toolName: "editFile" },
        { kind: "MODEL_CALL", modelCall: { inputTokens: 25500, outputTokens: 300 } },
        { kind: "TOOL_CALL", toolName: "runCommand" },
      ],
    });
    expect(turn.totals).toMatchObject({ modelCallCount: 3, newestModelCallInputTokens: 25500, inputTokens: 70000 });
  });

  test("leaves the context null without a model call step and the count null when the server sends none", () => {
    const turn = mapWireTurnTrace({ turnNumber: 2, inputTokens: 500, steps: [{ kind: "TOOL_CALL", toolName: "readFile" }, { kind: "MODEL_CALL" }] });
    expect(turn.totals.modelCallCount).toBeNull();
    expect(turn.totals.newestModelCallInputTokens).toBeNull();
  });

  test("leaves a step that is no object or names no kind out", () => {
    expect(mapWireTraceStep(null as never, 0)).toBeNull();
    expect(mapWireTraceStep({}, 0)).toBeNull();
    expect(mapWireTraceStep({ kind: "ERROR", errorText: "boom" }, 4)).toMatchObject({ key: "event:ERROR:4", errorText: "boom" });
  });

  test("reads the background job a tool call started, and none without an id", () => {
    const step = mapWireTraceStep(
      {
        kind: "TOOL_CALL",
        messageId: 2,
        backgroundJob: {
          id: 12,
          kind: "sandbox.exec",
          label: "npm run build",
          state: "SUCCEEDED",
          startedAt: "2026-12-04 10:00:00",
          endedAt: "2026-12-04 10:04:12",
          deadlineAt: "2026-12-04 10:10:00",
          checkCount: 4,
          reportKind: "NOTIFICATION",
        },
      },
      0,
    );
    expect(step?.backgroundJob).toEqual({
      id: 12,
      kind: "sandbox.exec",
      label: "npm run build",
      state: "SUCCEEDED",
      liveStatus: null,
      startedAt: "2026-12-04 10:00:00",
      endedAt: "2026-12-04 10:04:12",
      deadlineAt: "2026-12-04 10:10:00",
      dueAt: null,
      checkCount: 4,
      lastCheckedAt: null,
      reportKind: "NOTIFICATION",
      reportedAt: null,
    });
    expect(mapWireTraceStep({ kind: "TOOL_CALL", backgroundJob: { label: "no id" } }, 0)?.backgroundJob).toBeNull();
    expect(mapWireTraceStep({ kind: "TOOL_CALL" }, 0)?.backgroundJob).toBeNull();
  });
});

describe("the details of a step", () => {
  test("reads a decision as the server types it, with its probabilities highest first", () => {
    const step = mapWireTraceStep(
      {
        kind: "DECISION",
        stepId: "e88211",
        turnNumber: 1,
        durationMs: 327,
        status: "APPLIED",
        eventSite: "skillPreload",
        eventPayloadExcerpt: '{"applied":true}',
        decision: {
          site: "skillPreload",
          siteLabel: "Skill preload",
          engine: "decisionModel",
          engineLabel: "Decision model",
          decidedBy: "jev",
          status: "APPLIED",
          isApplied: true,
          resultSummary: "preloaded Agent.Sandbox.Shell",
          modelName: "TYPESAFE.JEV_1_13",
          confidence: 0.94,
          probabilities: { none: 0.03, "agent.sandbox.shell": 0.94, broken: "x" },
          inputJson: '{"ownerMessage":"hi"}',
          outputJson: '{"skill":"agent.sandbox.shell"}',
          outcomeJson: '{"applied":true}',
          isOutcomeCut: true,
        },
      },
      0,
    );
    expect(step).toMatchObject({ key: "e88211", stepId: "e88211", turnNumber: 1 });
    expect(step?.decision).toMatchObject({
      site: "skillPreload",
      siteLabel: "Skill preload",
      engineLabel: "Decision model",
      status: "APPLIED",
      resultSummary: "preloaded Agent.Sandbox.Shell",
      durationMs: 327,
      confidence: 0.94,
      inputJson: '{"ownerMessage":"hi"}',
      outcomeJson: '{"applied":true}',
      isOutcomeCut: true,
      isInputCut: false,
    });
    expect(step?.decision?.probabilities).toEqual([
      { name: "agent.sandbox.shell", probability: 0.94 },
      { name: "none", probability: 0.03 },
    ]);
  });

  test("names a decision from its stored event when the server sends no decision object", () => {
    // The excerpt is cut in the middle of its JSON: who decided and whether it was applied are still read.
    const applied = mapWireTraceStep(
      { kind: "DECISION", durationMs: 513, eventSite: "planDynamics", eventPayloadExcerpt: '{"applied":true,"mode":"on","decidedBy":"jev","directive":"[SIGNAL:plan] Answer th' },
      0,
    );
    expect(applied?.decision).toMatchObject({ site: "planDynamics", siteLabel: null, engineLabel: "jev", status: "APPLIED", durationMs: 513 });
    expect(applied?.decision?.outcomeJson).toContain("[SIGNAL:plan]");

    const fallback = mapWireTraceStep({ kind: "DECISION", eventSite: "turnClosing", eventPayloadExcerpt: '{"decidedBy":"fallback:transport","applied":false}' }, 1);
    expect(fallback?.decision).toMatchObject({ status: "FALLBACK", fallbackReason: "transport", engineLabel: null });

    expect(mapWireTraceStep({ kind: "DECISION" }, 2)?.decision).toBeNull();
    // Only a decision step carries a decision.
    expect(mapWireTraceStep({ kind: "TOOL_CALL", eventSite: "x" }, 3)?.decision).toBeNull();
  });

  test("reads a compaction, a signal, a widget, a skill load, the plan's items and the facts of a model call", () => {
    const compaction = mapWireTraceStep(
      { kind: "COMPACTION", compaction: { level: 1, coveredMessageCount: 42, coveredFromMessageIndex: 3, coveredToMessageIndex: 44, coveredTokens: 18200, summaryTokens: 1150, summaryText: "They talked." } },
      0,
    );
    expect(compaction?.compaction).toMatchObject({ foldedMessageCount: 42, foldedFromMessageIndex: 3, tokensBefore: 18200, tokensAfter: 1150, compressionPercent: 94, summaryText: "They talked." });

    const signal = mapWireTraceStep({ kind: "SIGNAL", signalSource: "platform", signalText: "[SIGNAL:plan] Answer this directly.", isSignalTextCut: true }, 1);
    expect(signal?.signal).toEqual({ source: "platform", kind: "plan", tag: "plan", text:"[SIGNAL:plan] Answer this directly.", isTextCut: true });

    const widget = mapWireTraceStep({ kind: "WIDGET", widget: { type: "RideCard", emittedBy: "model", title: "Morning ride", payloadJson: '{"type":"RideCard"}' } }, 2);
    expect(widget).toMatchObject({ widgetType: "RideCard", widget: { type: "RideCard", emittedBy: "model", isValid: true, title: "Morning ride", payloadJson: '{"type":"RideCard"}' } });

    const skillLoad = mapWireTraceStep(
      {
        kind: "SKILL_LOAD",
        skillLoad: {
          cause: "PRELOAD",
          loadedCount: 1,
          notLoadedCount: 0,
          skills: [{ name: "Agent.Sandbox.Shell", type: "SKILL", outcome: "LOADED", cause: "DECISION_MODEL", residentTokens: 835, residentTokensWithTools: 2166, tools: [{ name: "shell", residentTokens: 388 }] }],
        },
      },
      3,
    );
    expect(skillLoad?.skillLoad).toMatchObject({ cause: "PRELOAD", loadedCount: 1, requestedNames: [], notLoadedText: null });
    expect(skillLoad?.skillLoad?.skills[0]).toMatchObject({ name: "Agent.Sandbox.Shell", outcome: "LOADED", cause: "DECISION_MODEL", residentTokensWithTools: 2166, tools: [{ name: "shell", residentTokens: 388, usageCount: null }] });

    const plan = mapWireTraceStep({ kind: "TASK_PLAN", taskPlanItems: [{ key: "a", numberPath: "1", depth: 0, title: "Read the rides", status: "done" }, { title: "Answer" }] }, 4);
    expect(plan?.taskPlanItems).toMatchObject([
      { key: "a", numberPath: "1", depth: 0, title: "Read the rides", status: "done", shownStatus: null, statusNote: null },
      { key: "1", numberPath: null, depth: 0, title: "Answer", status: null, declarations: [], skillNames: [] },
    ]);

    const modelCall = mapWireTraceStep(
      { kind: "MODEL_CALL", messageId: 168713, modelLabel: "GPT6 LUNA", modelCall: { modelName: "OPENAI.GPT6_LUNA", contextMessageId: 168713, callNumberInTurn: 2, toolNames: ["writeFile"], stopReason: "toolCalls", cacheWriteTokens: 23243, providerCallMs: 1257, loopOverheadMs: 193, forceToolChoice: "writeFile", wireApi: "responses" } },
      5,
    );
    expect(modelCall).toMatchObject({ modelLabel: "GPT6 LUNA" });
    expect(modelCall?.modelCall).toMatchObject({ contextMessageId: 168713, callNumberInTurn: 2, toolNames: ["writeFile"], stopReason: "toolCalls", cacheWriteTokens: 23243, providerCallMs: 1257, loopOverheadMs: 193, forcedToolChoice: "writeFile", wireApi: "responses", hasStoredPayload: false });
  });
});

describe("the other trace mappers", () => {
  test("maps a file change by either id name and nulls an unknown operation", () => {
    expect(mapWireTraceFileChange({ id: 3, path: "a.txt", changeType: "TELEPORTED", isBinary: true })).toMatchObject({
      id: 3,
      path: "a.txt",
      changeType: null,
      isBinary: true,
      diffState: null,
      diffPreview: null,
    });
    expect(mapWireTraceFileChange({}).path).toBe("");
  });

  test("maps the context composition of the server: the three segment lists in order, the fill from the threshold", () => {
    const composition = mapWireContextComposition({
      messageId: 77,
      composition: {
        systemSegments: [{ type: "BASE_PROMPT", label: "Base prompt", tokenCount: 4000 }],
        toolSchemaSegments: { elements: [{ type: "TOOL_SCHEMAS", tokenCount: 6000 }] },
        messageSegments: [{ type: "USER_MESSAGE", tokenCount: 5000 }, { type: "USER_MESSAGE", tokenCount: 5000 }, {}],
      },
      compactionThreshold: { thresholdTokens: 100000, latestContextInputTokens: 71000 },
    });
    expect(composition).toMatchObject({ messageId: 77, totalTokens: 71000, contextWindowTokens: 100000, fillPercent: 71 });
    expect(composition.segments).toEqual([
      { key: "BASE_PROMPT:0", label: "Base prompt", tokens: 4000, percent: 20 },
      { key: "TOOL_SCHEMAS:1", label: "TOOL_SCHEMAS", tokens: 6000, percent: 30 },
      { key: "USER_MESSAGE:2", label: "USER_MESSAGE", tokens: 5000, percent: 25 },
      { key: "USER_MESSAGE:3", label: "USER_MESSAGE", tokens: 5000, percent: 25 },
      { key: "segment:4", label: "segment", tokens: 0, percent: 0 },
    ]);
  });

  test("reads a composition under its older field name and a flat answer, and derives what is left out", () => {
    const older = mapWireContextComposition({ contextComposition: { systemSegments: [{ type: "BASE_PROMPT", tokenCount: 10 }] } });
    expect(older).toMatchObject({ totalTokens: 10, contextWindowTokens: null, fillPercent: null });
    const flat = mapWireContextComposition({
      aiConversationMessageId: 78,
      contextWindowTokens: 400000,
      segments: { elements: [{ key: "system", label: "System prompt", tokens: 4000, percent: 1 }, { name: "history", tokens: 280000 }] },
    });
    expect(flat).toMatchObject({ messageId: 78, totalTokens: 284000, contextWindowTokens: 400000, fillPercent: 71 });
    expect(flat.segments[0]).toEqual({ key: "system:0", label: "System prompt", tokens: 4000, percent: 1 });
    expect(mapWireContextComposition(null)).toEqual({ messageId: null, totalTokens: null, contextWindowTokens: null, fillPercent: null, segments: [] });
  });

  test("maps the stored diff by either field name and keeps the asked id", () => {
    expect(mapWireFileChangeDiff({ diff: "@@ -1 +1 @@", isCut: true }, 7)).toEqual({ fileChangeId: 7, diff: "@@ -1 +1 @@", isCut: true });
    expect(mapWireFileChangeDiff({ fileChangeDiff: { fileChangeId: 8, diffText: "x", isDiffCut: false } } as never, 7)).toEqual({ fileChangeId: 8, diff: "x", isCut: false });
    expect(mapWireFileChangeDiff({ fileChange: { fileChangeId: 9 }, diff: "y" }, 7)).toEqual({ fileChangeId: 9, diff: "y", isCut: false });
    expect(mapWireFileChangeDiff(null, 7)).toEqual({ fileChangeId: 7, diff: "", isCut: false });
  });

  test("maps the answer of a stop", () => {
    expect(mapWireTurnStop({ isStopped: true, runState: "IDLE" })).toEqual({ isStopped: true, runState: "IDLE" });
    expect(mapWireTurnStop(null)).toEqual({ isStopped: false, runState: null });
  });
});

describe("the trace routes of the HTTP client", () => {
  const buildClient = (answers: unknown[]) => {
    const requests: Array<{ url: URL; method: string }> = [];
    const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      requests.push({ url: new URL(String(input), "https://host.test"), method: init?.method ?? "GET" });
      return new Response(JSON.stringify(answers.shift() ?? {}), { status: 200 });
    });
    const client = createAgentsHttpConversationClient({
      baseUrl: "/api/agents/conversations/",
      fetch: fetchFunction as unknown as typeof fetch,
      polling: false,
    });
    return { client, requests };
  };

  test("reads the trace with the window the options name", async () => {
    const { client, requests } = buildClient([WIRE_TRACES]);
    const traces = await client.getTurnTraces?.(52, { level: "DEBUG", fromTurnNumber: 2, limit: 5, afterMessageIndex: 41 });
    expect(traces?.turns).toHaveLength(1);
    expect(requests[0].method).toBe("GET");
    expect(requests[0].url.pathname).toBe("/api/agents/conversations/52/trace");
    expect(Object.fromEntries(requests[0].url.searchParams)).toEqual({ detailLevel: "DEBUG", fromTurnNumber: "2", limit: "5", afterMessageIndex: "41" });
  });

  test("reads the trace without options without a query", async () => {
    const { client, requests } = buildClient([{}]);
    await client.getTurnTraces?.(52);
    expect(requests[0].url.search).toBe("");
  });

  test("calls the context composition, the stored diff and the stop route", async () => {
    const { client, requests } = buildClient([{ segments: [] }, { diff: "@@" }, { isStopped: true, runState: "IDLE" }]);
    expect((await client.getMessageContextComposition?.(52, 77))?.messageId).toBe(77);
    expect((await client.getFileChangeDiff?.(7))?.diff).toBe("@@");
    expect(await client.stopTurn?.(52)).toEqual({ isStopped: true, runState: "IDLE" });
    expect(requests.map((request) => `${request.method} ${request.url.pathname}`)).toEqual([
      "GET /api/agents/conversations/52/messages/77/contextComposition",
      "GET /api/agents/conversations/fileChanges/7/diff",
      "POST /api/agents/conversations/52/stop",
    ]);
  });
});
