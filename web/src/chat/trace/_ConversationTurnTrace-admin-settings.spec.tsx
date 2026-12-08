// @vitest-environment jsdom
import { act, cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { resetAgentAdminSettings, updateAgentAdminSettings } from "../parts/agent-admin-settings";
import { buildSpecStep, createSpecTraceServer, type SpecTraceServer } from "./_conversation-trace.spec-helper";
import { releaseConversationTraceLoaders } from "./conversation-trace-loader";
import { ConversationTurnTrace, type ConversationTurnTraceClient, type ConversationTurnTraceProps } from "./ConversationTurnTrace";

const clients: ConversationTurnTraceClient[] = [];
afterEach(() => {
  cleanup();
  for (const client of clients.splice(0)) releaseConversationTraceLoaders(client);
  resetAgentAdminSettings();
});

/** A turn with a model call, a tool call and a sub-agent, with tokens and cost. */
const createServer = (): SpecTraceServer => {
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
      buildSpecStep(202, { line: "Looked up the rides of the account" }),
      buildSpecStep(203, { key: "203:SUB_AGENT:0", kind: "SUB_AGENT", toolName: "delegate", line: "Asked a sub-agent to check the invoices" }),
    ],
  });
  const turn = server.turns[1];
  turn.totals = { ...turn.totals, inputTokens: 1200, outputTokens: 300, cachePercent: 50, costInUsd: 0.02, modelName: "model-a", effort: "medium" };
  return server;
};

const renderTurn = (server: SpecTraceServer, props: Partial<ConversationTurnTraceProps> = {}) => {
  clients.push(server.client);
  return render(
    <ConversationTurnTrace conversationId={7} turnMessageId={200} phase="done" isCompact={false} viewMode="verbose" isDebugAllowed {...props} client={server.client} />,
  );
};

/** The display toggles of the admin settings reach the trace of a turn; the defaults change nothing. */
describe("the turn trace under the admin settings", () => {
  it("shows tool calls, sub-agents, tokens, cost and the context link by default", async () => {
    renderTurn(createServer(), { onOpenContext: () => undefined });
    const group = await screen.findByTestId("trace-step-group");
    expect(within(group).getByText("Looked up the rides of the account")).toBeTruthy();
    expect(within(group).getByText("Asked a sub-agent to check the invoices")).toBeTruthy();
    const metaLine = screen.getByTestId("trace-turn-meta");
    expect(metaLine.textContent).toContain("tokens");
    expect(metaLine.textContent).toContain("0.02");
    expect(within(metaLine).queryByText("What the model saw")).toBeTruthy();
  });

  it("hides what the toggles switch off, and shows it again when they are switched on", async () => {
    act(() =>
      updateAgentAdminSettings({ showToolCalls: false, showDelegations: false, showTokens: false, showCost: false, showRequestSnapshot: false }),
    );
    renderTurn(createServer(), { onOpenContext: () => undefined });
    const metaLine = await screen.findByTestId("trace-turn-meta");
    expect(screen.queryByText("Looked up the rides of the account")).toBeNull();
    expect(screen.queryByText("Asked a sub-agent to check the invoices")).toBeNull();
    expect(metaLine.textContent).not.toContain("tokens");
    expect(metaLine.textContent).not.toContain("0.02");
    expect(within(metaLine).queryByText("What the model saw")).toBeNull();

    act(() => updateAgentAdminSettings({ showToolCalls: true }));
    expect(await screen.findByText("Looked up the rides of the account")).toBeTruthy();
    expect(screen.queryByText("Asked a sub-agent to check the invoices")).toBeNull();
  });
});
