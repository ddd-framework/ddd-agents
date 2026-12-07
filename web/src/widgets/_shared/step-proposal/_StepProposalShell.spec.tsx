// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../../contract/conversation";
import { Text } from "../../../provider/components";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../renderer/ConversationWidgetCallbacksContext";
import { parseStepProposalBinding, type StepProposalBinding } from "./step-proposal-payload";
import { StepProposalShell } from "./StepProposalShell";

/**
 * The frame every proposal widget is drawn in: bound to a stored step it runs exactly that step (its hash) through the
 * port and shows the outcome; bound to an approval request it only says that it waits for a person's approval.
 */
describe("StepProposalShell", () => {
  afterEach(() => cleanup());

  const openStep: ConversationStepConfirmation = {
    id: 41,
    toolName: "createCalendarEvent",
    contentHash: "hash-1",
    targetLine: "Create the event Team lunch",
    consequenceLine: "",
    targetText: null,
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
  };

  const buildClient = () =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Calendar",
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
          stepConfirmations: [openStep],
        },
      ],
    });

  const renderShell = (binding: StepProposalBinding) =>
    render(
      <AgentsConversationClientProvider client={buildClient()}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <StepProposalShell binding={binding} runLabel="Create the event" interactive testId="test-event-proposal-widget">
            <Text translate={false}>Team lunch</Text>
          </StepProposalShell>
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  it("runs the bound step and shows it done", async () => {
    renderShell(parseStepProposalBinding({ stepConfirmationId: 41, contentHash: "hash-1", changeKind: "CREATE" })!);
    await screen.findByTestId("test-event-proposal-widget-run");
    await act(async () => {
      fireEvent.click(screen.getByTestId("test-event-proposal-widget-run"));
    });
    expect(screen.getByTestId("test-event-proposal-widget-result").textContent).toContain("Done.");
    expect(screen.queryByTestId("test-event-proposal-widget-run")).toBeNull();
  });

  it("announces a step that changed since the block was written", async () => {
    renderShell(parseStepProposalBinding({ stepConfirmationId: 41, contentHash: "older-hash" })!);
    expect(await screen.findByTestId("test-event-proposal-widget-changed")).toBeTruthy();
  });

  it("only says it waits when bound to an approval request", () => {
    renderShell(parseStepProposalBinding({ approvalRequestId: 9, contentHash: "hash-1" })!);
    expect(screen.getByTestId("test-event-proposal-widget-awaiting-approval")).toBeTruthy();
    expect(screen.queryByTestId("test-event-proposal-widget-run")).toBeNull();
  });

  it("refuses an unbound block", () => {
    expect(parseStepProposalBinding({ contentHash: "hash-1" })).toBeNull();
    expect(parseStepProposalBinding({ stepConfirmationId: 4 })).toBeNull();
  });
});
