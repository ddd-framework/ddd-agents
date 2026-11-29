import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentInspectApi, type StaticAgentInspectData } from "./agent-inspect-api";
import type { AgentInspectTraceArg } from "./agent-inspect-types";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";
import { RequestsPanel } from "./RequestsPanel";

const modelCallStep = (messageId: number, turnNumber: number, callNumberInTurn: number, facts: Record<string, unknown> = {}) => ({
  kind: "MODEL_CALL",
  stepId: `m${messageId}.model`,
  turnNumber,
  messageId,
  durationMs: 1500,
  modelLabel: "GPT6 LUNA",
  modelCall: {
    modelName: "OPENAI.GPT6_LUNA",
    reasoningEffort: "medium",
    inputTokens: 2000,
    outputTokens: 100,
    cachedInputTokens: 1000,
    cachePercent: 50,
    costInUSD: 0.01,
    providerCallMs: 1400,
    loopOverheadMs: 100,
    hasStoredPayload: false,
    contextMessageId: messageId,
    callNumberInTurn,
    toolNames: [],
    stopReason: "answer",
    ...facts,
  },
});

const turn = (turnNumber: number, steps: unknown[]) => ({ turnNumber, initiatorMessageId: turnNumber * 10, steps });

/** A conversation of three turns read two turns per page: the newest page holds turns 2–3, the earlier one turn 1. */
const traceOf = (arg: AgentInspectTraceArg) => {
  const turns = [
    turn(1, [modelCallStep(11, 1, 1, { toolNames: ["getCampaign", "listChallenges"], stopReason: "toolCalls", retryCount: 1 }), { kind: "TOOL_CALL", stepId: "m12", messageId: 12 }, modelCallStep(13, 1, 2)]),
    turn(2, [modelCallStep(21, 2, 1, { hasStoredPayload: true })]),
    turn(3, [modelCallStep(31, 3, 1)]),
  ];
  const window = arg.fromTurnNumber !== undefined ? turns.filter((entry) => entry.turnNumber >= (arg.fromTurnNumber ?? 1)).slice(0, arg.limit) : turns.slice(-(arg.limit ?? 20));
  return {
    trace: {
      aiConversationId: 7,
      detailLevel: arg.detailLevel,
      turns: window,
      windowMode: arg.fromTurnNumber !== undefined ? "FROM_TURN" : "NEWEST",
      totalTurnCount: 3,
      firstTurnNumber: window[0]?.turnNumber ?? null,
      lastTurnNumber: window[window.length - 1]?.turnNumber ?? null,
      hasOlderTurns: (window[0]?.turnNumber ?? 1) > 1,
      hasNewerTurns: false,
      isRunLive: false,
    },
  };
};

const renderPanel = (data: StaticAgentInspectData, panel: ReactNode, openModelContext = vi.fn()) => {
  const scope = {
    api: createStaticAgentInspectApi(data),
    conversationId: 7,
    level: "STEPS",
    isDebug: false,
    locale: "en",
    formatCost: (costInUsd: number) => `$${costInUsd.toFixed(3)}`,
    openModelContext,
  } as unknown as AgentInspectScope;
  render(
    <TooltipProvider>
      <AgentInspectScopeProvider value={scope}>{panel}</AgentInspectScopeProvider>
    </TooltipProvider>,
  );
  return openModelContext;
};

describe("RequestsPanel", () => {
  it("reads the debug trace page by page and lists every model call with the totals", () => {
    const requestedArgs: AgentInspectTraceArg[] = [];
    renderPanel(
      {
        trace: (arg) => {
          requestedArgs.push(arg);
          return traceOf(arg);
        },
      },
      <RequestsPanel pageSize={2} subAgentConversationCount={2} />,
    );
    expect(requestedArgs.every((arg) => arg.detailLevel === "DEBUG")).toBe(true);
    expect(requestedArgs.some((arg) => arg.fromTurnNumber === 1 && arg.limit === 1)).toBe(true);

    const rows = screen.getAllByTestId("agent-requests-row");
    expect(rows.map((row) => row.getAttribute("data-step-id"))).toEqual(["m11.model", "m13.model", "m21.model", "m31.model"]);
    expect(within(rows[0]).getByText("GPT6 LUNA").getAttribute("title")).toBe("OPENAI.GPT6_LUNA");
    expect(within(rows[0]).getByText("getCampaign, listChallenges")).toBeTruthy();
    expect(within(rows[0]).getByText("called tools")).toBeTruthy();
    expect(within(rows[0]).getByText("1 retry")).toBeTruthy();

    expect(screen.getByTestId("agent-requests-coverage").textContent).toBe("Turns 1–3 of 3");
    const totals = screen.getByTestId("agent-requests-totals");
    expect(totals.textContent).toContain("4 model calls");
    expect(totals.textContent).toContain("8K");
    expect(totals.textContent).toContain("50 %");
    expect(totals.textContent).toContain("$0.040");
    expect(screen.queryByTestId("agent-requests-load-earlier")).toBeNull();
    expect(screen.getByText(/2 sub-agent conversations/)).toBeTruthy();
  });

  it("opens what the model was sent from a row and the payload from its button", () => {
    const openModelContext = renderPanel({ trace: traceOf }, <RequestsPanel pageSize={10} />);
    const rows = screen.getAllByTestId("agent-requests-row");
    fireEvent.click(within(rows[2]).getByText("GPT6 LUNA"));
    expect(openModelContext).toHaveBeenLastCalledWith(21, "composition");
    fireEvent.click(within(rows[3]).getByTestId("agent-requests-open-payload"));
    expect(openModelContext).toHaveBeenLastCalledWith(31, "payload");
    expect(openModelContext).toHaveBeenCalledTimes(2);
    expect(within(rows[3]).getByTestId("agent-requests-open-payload").getAttribute("title")).toContain("payload can only be rebuilt");
    expect(within(rows[2]).getByTestId("agent-requests-open-payload").getAttribute("title")).toBe("Sent payload");
  });

  it("says so when the loaded turns hold no model call", () => {
    renderPanel({ trace: () => ({ trace: { detailLevel: "DEBUG", turns: [turn(1, [{ kind: "TOOL_CALL", stepId: "m12", messageId: 12 }])], totalTurnCount: 1, firstTurnNumber: 1, lastTurnNumber: 1 } }) }, <RequestsPanel />);
    expect(screen.getByTestId("agent-requests-empty")).toBeTruthy();
    expect(screen.queryByTestId("agent-requests-table")).toBeNull();
  });
});
