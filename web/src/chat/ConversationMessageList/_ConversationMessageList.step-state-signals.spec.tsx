// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import React, { createRef } from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import {
  createInMemoryAgentsConversationClient,
  type InMemoryAgentsConversationClient,
} from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { buildStepConfirmationRefreshKey } from "../../widgets/_shared/step-proposal/step-confirmation-refresh";
import type { ChatMessage } from "../chat-message";
import { ConversationMessageList } from "./ConversationMessageList";

/**
 * A card mounted before the owner's message keeps its own copy of the step. When the owner's typed "yes" runs the step
 * (or a click in another tab, or the step expires), the server writes a step-state signal into the chat: the mounted
 * cards read their step again then, so the card no longer reads OPEN with buttons whose click the server refuses.
 */
describe("ConversationMessageList — step-state signals refresh the mounted step cards", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ texts: { translate: (key) => key } });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const openStep = (): ConversationStepConfirmation => ({
    id: 41,
    toolName: "updateTicketStatus",
    contentHash: "hash-1",
    targetLine: "Set ticket #12 to closed",
    consequenceLine: "The customer gets a mail",
    targetText: null,
    consequenceText: null,
    status: "OPEN",
    expiresAt: "2999-01-01 00:00:00",
    answeredAt: null,
    resultExcerpt: null,
  });

  const cardMessage: ChatMessage = {
    id: 10,
    role: "ASSISTANT",
    messageType: "TEXT",
    message: '```widget\n{"type":"OwnerStepConfirmation","stepConfirmationId":41,"contentHash":"hash-1"}\n```',
    fresh: true,
  };
  const ownerYes: ChatMessage = { id: 11, role: "USER", messageType: "TEXT", message: "yes, do it" };
  const signalOf = (id: number, signalSource: string): ChatMessage => ({
    id,
    role: "SYSTEM",
    messageType: "SIGNAL",
    signalSource,
    message: "The owner (account 7) confirmed step #41 by their message in the chat.",
  });

  const renderChat = (step: ConversationStepConfirmation) => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Tickets",
            titleManuallyEdited: false,
            summary: null,
            created: null,
            updated: null,
            purposeName: null,
            initiatorType: null,
            scheduleId: null,
            entryPointKey: null,
            progressSteps: [],
          },
          messages: [],
          stepConfirmations: [step],
        },
      ],
    });
    const listOf = (messages: ChatMessage[]) => (
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <ConversationMessageList messages={messages} isDebugMode={false} aiThinking={false} error={null} messagesBottomRef={createRef<HTMLDivElement>()} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>
    );
    const rendered = render(listOf([cardMessage]));
    return { client, rerender: (messages: ChatMessage[]) => rendered.rerender(listOf(messages)) };
  };

  const readCount = (client: InMemoryAgentsConversationClient) => client.readRequestCount("getStepConfirmation");

  it("reads the step again when the typed yes ran it, and the card drops its buttons", async () => {
    const step = openStep();
    const { client, rerender } = renderChat(step);
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    const readsAfterMount = readCount(client);

    // the turn of the owner's "yes" ran the stored step on the server; the card still shows the copy it read
    await client.executeStepConfirmation(7, 41, "hash-1");
    const readsAfterTheRun = readCount(client);
    rerender([cardMessage, ownerYes]);
    expect(readCount(client)).toBe(readsAfterTheRun);
    expect(screen.getByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();

    rerender([cardMessage, ownerYes, signalOf(12, "STEP_CONFIRMATION")]);
    await waitFor(() => expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull());
    expect(screen.queryByTestId("owner-step-confirmation-widget-discard")).toBeNull();
    expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("Done");
    expect(readCount(client)).toBe(readsAfterTheRun + 1);
    expect(readsAfterTheRun).toBeGreaterThanOrEqual(readsAfterMount);
  });

  it("reads a waiting step again on the signal of a message that did not confirm it", async () => {
    const step = openStep();
    const { client, rerender } = renderChat(step);
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    const readsAfterMount = readCount(client);

    // a click in another tab discarded it meanwhile
    await client.discardStepConfirmation(7, 41);
    rerender([cardMessage, ownerYes, signalOf(12, "STEP_NOT_CONFIRMED_BY_MESSAGE")]);
    await waitFor(() => expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull());
    expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("Discarded");
    expect(readCount(client)).toBe(readsAfterMount + 1);
  });

  it("never reads an ended step again", async () => {
    const step = { ...openStep(), status: "EXECUTED" as const, resultExcerpt: "Closed." };
    const { client, rerender } = renderChat(step);
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("Done");
    const readsAfterMount = readCount(client);

    rerender([cardMessage, ownerYes, signalOf(12, "STEP_CONFIRMATION")]);
    rerender([cardMessage, ownerYes, signalOf(12, "STEP_CONFIRMATION"), signalOf(13, "STEP_CONFIRMATIONS_ENDED")]);
    expect(readCount(client)).toBe(readsAfterMount);
  });

  it("keys only the step-state signals", () => {
    expect(buildStepConfirmationRefreshKey(null)).toBe("");
    expect(buildStepConfirmationRefreshKey([cardMessage, ownerYes, signalOf(12, "FRONTEND_WIDGET_CLICK")])).toBe("");
    expect(
      buildStepConfirmationRefreshKey([
        signalOf(12, "STEP_CONFIRMATION"),
        signalOf(13, "STEP_NOT_CONFIRMED_BY_MESSAGE"),
        signalOf(14, "STEP_CONFIRMATIONS_ENDED"),
      ]),
    ).toBe("12,13,14");
  });
});
