// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { CalendarEventProposalConversationWidget } from "./CalendarEventProposalConversationWidget";
import { parseCalendarEventProposalPayload } from "./shared/calendar-event-proposal-payload";
import fixtures from "./calendar-event-proposal.preview-fixtures.json";

/**
 * The event proposal shows the event as the step writes it — the old time of a change, the new invitee, who is told —
 * runs the bound step with the label of its kind, draws a cancel as the destructive step, and only waits when bound to
 * an approval request. An unbound block or an unknown kind renders nothing.
 */
describe("CalendarEventProposal widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ useOwnerSettings: () => ({ dateLocale: "en-GB", timeZone: "Europe/Berlin" }) });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const openStep: ConversationStepConfirmation = {
    id: 52,
    toolName: "cancelCalendarEvent",
    contentHash: "hash-52",
    targetLine: "Cancel event \"Offsite\"",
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

  const renderProposal = (payload: Record<string, unknown>) =>
    render(
      <AgentsConversationClientProvider client={buildClient()}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <CalendarEventProposalConversationWidget payload={JSON.stringify(payload)} interactive messageId={10} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  it("shows a change with the old time, the new invitee and who is told, waiting for an approval", () => {
    renderProposal(fixtures.fixtures[0]!.payload);
    expect(screen.getByTestId("calendar-event-proposal-widget-title").textContent).toBe("Weekly sync");
    expect(screen.getByTestId("calendar-event-proposal-widget-time").textContent).toContain("Thu 10 Dec, 15:00 – 16:00");
    expect(screen.getByTestId("calendar-event-proposal-widget-before-time").textContent).toBe("Thu 10 Dec, 10:00 – 11:00");
    expect(screen.getByTestId("calendar-event-proposal-widget-location").textContent).toContain("Room 2");
    expect(screen.getByTestId("calendar-event-proposal-widget-attendee-max@example.org-new")).toBeTruthy();
    expect(screen.queryByTestId("calendar-event-proposal-widget-attendee-sophie@example.com-new")).toBeNull();
    expect(screen.getByTestId("calendar-event-proposal-widget-attendee-sophie@example.com").textContent).toContain("Sophie Martin <sophie@example.com>");
    expect(screen.getByTestId("calendar-event-proposal-widget-notify").textContent).toBe("The attendees are told about the change.");
    expect(screen.getByTestId("calendar-event-proposal-widget-awaiting-approval")).toBeTruthy();
    expect(screen.queryByTestId("calendar-event-proposal-widget-run")).toBeNull();
  });

  it("shows a new event without a before line and the invitation it sends", () => {
    renderProposal(fixtures.fixtures[1]!.payload);
    expect(screen.queryByTestId("calendar-event-proposal-widget-before")).toBeNull();
    expect(screen.getByTestId("calendar-event-proposal-widget-notify").textContent).toBe("The attendees get an invitation.");
    expect(screen.getByTestId("calendar-event-proposal-widget-description").textContent).toContain("Bring the offer.");
    expect(screen.getByTestId("calendar-event-proposal-widget-kind").textContent).toBe("New event");
  });

  it("marks the attendees outside the account's domain and names what the time overlaps", () => {
    renderProposal(fixtures.fixtures[1]!.payload);
    expect(screen.getByTestId("calendar-event-proposal-widget-attendee-lena.berg@example.org-external").textContent).toBe("External");
    expect(screen.queryByTestId("calendar-event-proposal-widget-attendee-sophie@example.com-external")).toBeNull();
    expect(screen.getByTestId("calendar-event-proposal-widget-conflicts").textContent).toContain("Overlaps with");
    expect(screen.getByTestId("calendar-event-proposal-widget-conflict-0").textContent).toBe("Flour delivery · 12:30 – 13:00");
    expect(screen.getByTestId("calendar-event-proposal-widget-conflict-1").textContent).toBe("Busy · 12:00 – 12:15");
    cleanup();
    renderProposal(fixtures.fixtures[0]!.payload);
    expect(screen.queryByTestId("calendar-event-proposal-widget-conflicts")).toBeNull();
  });

  it("runs a bound cancel as the destructive step with its own label", async () => {
    renderProposal({ ...fixtures.fixtures[2]!.payload, approvalRequestId: undefined, stepConfirmationId: 52, contentHash: "hash-52" });
    const runButton = await screen.findByTestId("calendar-event-proposal-widget-run");
    expect(runButton.textContent).toContain("Cancel the event");
    expect(screen.getByTestId("calendar-event-proposal-widget-time").textContent).toContain("Fri 11 Dec – Sat 12 Dec");
    expect(screen.getByTestId("calendar-event-proposal-widget-notify").textContent).toBe("The attendees are not told.");
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(screen.queryByTestId("calendar-event-proposal-widget-run")).toBeNull();
  });

  it("renders nothing for an unbound block or an unknown change", () => {
    const { approvalRequestId: _approvalRequestId, ...unboundPayload } = fixtures.fixtures[0]!.payload;
    expect(parseCalendarEventProposalPayload(JSON.stringify(unboundPayload))).toBeNull();
    expect(parseCalendarEventProposalPayload(JSON.stringify({ ...fixtures.fixtures[0]!.payload, changeKind: "MOVE" }))).toBeNull();
    const { container } = renderProposal(unboundPayload);
    expect(container.textContent).toBe("");
  });
});
