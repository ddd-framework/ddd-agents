// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import React, { createRef } from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation, ConversationStepConfirmationStatus } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import type { ChatMessage } from "../chat-message";
import { ConversationMessageList } from "./ConversationMessageList";

/**
 * A stored step waits for hours. After a reload its card sits in an OLDER reply (the owner wrote past it, the agent
 * answered again): the step's buttons follow the server's state, not the age of the message — Run and Discard while
 * the step is OPEN and not expired, none once it expired, ran or was discarded, and none in a closed conversation.
 */
describe("ConversationMessageList — a stored step's buttons after a reload", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ texts: { translate: (key) => key } });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const stepOf = (status: ConversationStepConfirmationStatus, expiresAt: string | null = null): ConversationStepConfirmation => ({
    id: 41,
    toolName: "updateTicketStatus",
    contentHash: "hash-1",
    targetLine: "Set ticket #12 to closed",
    consequenceLine: "The customer gets a mail",
    targetText: null,
    consequenceText: null,
    status,
    expiresAt,
    answeredAt: null,
    resultExcerpt: status === "EXECUTED" ? "Closed." : null,
  });

  /** The history as a reload reads it: the step's card, the owner's later message, the agent's later reply; none `fresh`. */
  const reloadedHistory: ChatMessage[] = [
    {
      id: 10,
      role: "ASSISTANT",
      messageType: "TEXT",
      message: '```widget\n{"type":"OwnerStepConfirmation","stepConfirmationId":41,"contentHash":"hash-1"}\n```',
    },
    { id: 11, role: "USER", messageType: "TEXT", message: "the button does not work" },
    { id: 12, role: "ASSISTANT", messageType: "TEXT", message: "The step still waits for your click above." },
  ];

  const renderReloadedChat = (step: ConversationStepConfirmation, isConversationClosed = false) => {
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
    render(
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <ConversationMessageList
            messages={reloadedHistory}
            isDebugMode={false}
            aiThinking={false}
            error={null}
            messagesBottomRef={createRef<HTMLDivElement>()}
            isConversationClosed={isConversationClosed}
          />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );
  };

  it("shows Run and Discard for an OPEN step in an older reply", async () => {
    renderReloadedChat(stepOf("OPEN", "2999-01-01 00:00:00"));
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    expect(screen.getByTestId("owner-step-confirmation-widget-discard")).toBeInTheDocument();
  });

  it.each<[string, ConversationStepConfirmation]>([
    ["an expired step", stepOf("OPEN", "2000-01-01 00:00:00")],
    ["a step marked EXPIRED", stepOf("EXPIRED")],
    ["a step that ran", stepOf("EXECUTED")],
    ["a discarded step", stepOf("DISCARDED")],
  ])("shows no buttons for %s", async (_label, step) => {
    renderReloadedChat(step);
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
    expect(screen.queryByTestId("owner-step-confirmation-widget-discard")).toBeNull();
  });

  it("shows no buttons for an OPEN step of a closed conversation", async () => {
    renderReloadedChat(stepOf("OPEN"), true);
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
  });
});
