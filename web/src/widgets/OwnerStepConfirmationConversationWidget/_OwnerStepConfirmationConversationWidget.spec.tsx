// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { OwnerStepConfirmationConversationWidget } from "./OwnerStepConfirmationConversationWidget";
import { hashToConfirm, parseOwnerStepConfirmationPayload, readShownStepStatus } from "./owner-step-confirmation-payload";
import { findStepPreviewRunAction, registerStepPreviewRunAction } from "./step-previews/step-preview-bodies";

/**
 * The widget reads the stored step through the conversation client, runs exactly the step shown (its hash), discards
 * it, reads the state again after each action, announces a changed step, and is one line without the client functions.
 */
describe("OwnerStepConfirmation widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ texts: { translate: (key, replacements) => `«${key.replace(/%(\w+)%/g, (whole, name: string) => String(replacements?.[name] ?? whole))}»` } });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const openStep: ConversationStepConfirmation = {
    id: 41,
    toolName: "updateTicketStatus",
    contentHash: "hash-1",
    targetLine: "Set ticket #12 to closed",
    consequenceLine: "The customer gets a mail",
    targetText: { template: "Set ticket #%ticketId% to closed", replacements: { ticketId: "12" } },
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
  };

  const buildClient = (step: ConversationStepConfirmation) =>
    createInMemoryAgentsConversationClient({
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

  const renderWidget = (client: AgentsConversationClient | null, payload = JSON.stringify({ stepConfirmationId: 41, contentHash: "hash-1" }), interactive = true) => {
    const sentMessages: string[] = [];
    const widget = (
      <ConversationWidgetContext.Provider
        value={{ ...defaultConversationWidgetCallbacks, conversationId: 7, sendMessageToChat: (text) => void sentMessages.push(text) }}
      >
        <OwnerStepConfirmationConversationWidget payload={payload} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>
    );
    render(client === null ? widget : <AgentsConversationClientProvider client={client}>{widget}</AgentsConversationClientProvider>);
    return { sentMessages };
  };

  it("shows the step's lines translated from their text keys, its state and the two buttons", async () => {
    renderWidget(buildClient(openStep));
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    expect(screen.getByTestId("owner-step-confirmation-widget").textContent).toContain("«Set ticket #12 to closed»");
    expect(screen.getByTestId("owner-step-confirmation-widget").textContent).toContain("The customer gets a mail");
    expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Waiting for you»");
    expect(screen.getByTestId("owner-step-confirmation-widget-discard")).toBeInTheDocument();
  });

  it("runs the step once with its hash, sends no chat message and shows the outcome", async () => {
    const client = buildClient(openStep);
    const { sentMessages } = renderWidget(client);
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    await act(async () => {
      fireEvent.click(runButton);
      fireEvent.click(runButton);
    });
    await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Done»"));
    expect(client.readRequestCount("executeStepConfirmation")).toBe(1);
    expect(screen.getByTestId("owner-step-confirmation-widget-result")).toHaveTextContent("Done.");
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
    expect(sentMessages).toEqual([]);
  });

  it("shows a step the owner's typed message confirmed as confirmed in the chat, and a clicked one without the line", async () => {
    renderWidget(buildClient({ ...openStep, status: "EXECUTED", resultExcerpt: "Closed.", answeredAt: "2026-12-16 10:00:00", confirmationChannel: "TYPED" }));
    expect(await screen.findByTestId("owner-step-confirmation-widget-confirmed-in-chat")).toHaveTextContent("«Confirmed by your message in the chat»");
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
    cleanup();
    renderWidget(buildClient({ ...openStep, status: "EXECUTED", resultExcerpt: "Closed.", answeredAt: "2026-12-16 10:00:00" }));
    expect(await screen.findByTestId("owner-step-confirmation-widget-result")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-confirmed-in-chat")).toBeNull();
  });

  it("shows no confirmation line while the step waits", async () => {
    renderWidget(buildClient({ ...openStep, confirmationChannel: "TYPED" }));
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-confirmed-in-chat")).toBeNull();
  });

  it("discards the step", async () => {
    renderWidget(buildClient(openStep));
    const discardButton = await screen.findByTestId("owner-step-confirmation-widget-discard");
    await act(async () => {
      fireEvent.click(discardButton);
    });
    await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Discarded»"));
  });

  it("announces a stored step whose hash differs from the block's and confirms what it shows", async () => {
    const client = buildClient({ ...openStep, contentHash: "hash-2" });
    renderWidget(client);
    expect(await screen.findByTestId("owner-step-confirmation-widget-changed")).toBeInTheDocument();
    await act(async () => {
      fireEvent.click(screen.getByTestId("owner-step-confirmation-widget-run"));
    });
    await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Done»"));
  });

  it("reads the step again when the server refuses the run as changed", async () => {
    const client = buildClient(openStep);
    const executeStepConfirmation = client.executeStepConfirmation;
    const refusingClient: AgentsConversationClient = {
      ...client,
      executeStepConfirmation: async (conversationId, stepConfirmationId) => executeStepConfirmation(conversationId, stepConfirmationId, "stale"),
    };
    renderWidget(refusingClient);
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(await screen.findByTestId("owner-step-confirmation-widget-changed")).toBeInTheDocument();
    expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Waiting for you»");
    expect(client.readRequestCount("getStepConfirmation")).toBe(2);
  });

  it("keeps reading a RUNNING step after a failed read and drops the failure once a read works again", async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    try {
      const client = buildClient({ ...openStep, status: "RUNNING" });
      const answers: ("running" | "fail" | "executed")[] = ["running", "fail", "executed"];
      const readSteps: number[] = [];
      renderWidget({
        ...client,
        getStepConfirmation: async (conversationId, stepConfirmationId) => {
          readSteps.push(stepConfirmationId);
          const answer = answers.shift() ?? "executed";
          if (answer === "fail") throw new Error("offline");
          const step = await client.getStepConfirmation(conversationId, stepConfirmationId);
          return answer === "executed" ? { ...step, status: "EXECUTED", resultExcerpt: "Closed." } : step;
        },
      });
      await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Running»"));
      await act(async () => {
        await vi.advanceTimersByTimeAsync(3000);
      });
      expect(screen.getByTestId("owner-step-confirmation-widget-problem")).toBeInTheDocument();
      await act(async () => {
        await vi.advanceTimersByTimeAsync(3000);
      });
      await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Done»"));
      expect(screen.queryByTestId("owner-step-confirmation-widget-problem")).toBeNull();
      expect(readSteps).toEqual([41, 41, 41]);
      await act(async () => {
        await vi.advanceTimersByTimeAsync(9000);
      });
      expect(readSteps).toHaveLength(3);
    } finally {
      vi.useRealTimers();
    }
  });

  it("shows no run failure next to the outcome when another tab ran the step first", async () => {
    const client = buildClient(openStep);
    let isExecutedElsewhere = false;
    renderWidget({
      ...client,
      executeStepConfirmation: async () => {
        isExecutedElsewhere = true;
        throw new Error("timeout");
      },
      getStepConfirmation: async (conversationId, stepConfirmationId) => {
        const step = await client.getStepConfirmation(conversationId, stepConfirmationId);
        return isExecutedElsewhere ? { ...step, status: "EXECUTED", resultExcerpt: "Closed." } : step;
      },
    });
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    await act(async () => {
      fireEvent.click(runButton);
    });
    await waitFor(() => expect(screen.getByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Done»"));
    expect(screen.queryByTestId("owner-step-confirmation-widget-problem")).toBeNull();
  });

  it("shows no buttons on a message that is not interactive, and a closed step without them", async () => {
    renderWidget(buildClient(openStep), undefined, false);
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
    cleanup();
    renderWidget(buildClient({ ...openStep, status: "SUPERSEDED" }));
    expect(await screen.findByTestId("owner-step-confirmation-widget-status")).toHaveTextContent("«Replaced»");
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
  });

  it("is one line without the client functions or with an invalid block", () => {
    renderWidget(null);
    expect(screen.getByTestId("owner-step-confirmation-widget")).toHaveTextContent("«This step cannot be confirmed here.»");
    cleanup();
    renderWidget(buildClient(openStep), "{");
    expect(screen.getByTestId("owner-step-confirmation-widget")).toHaveTextContent("«This step cannot be confirmed here.»");
  });

  it("shows the step without buttons when the binding can read but not act", async () => {
    const client = buildClient(openStep);
    renderWidget({ ...client, executeStepConfirmation: undefined, discardStepConfirmation: undefined });
    expect(await screen.findByText("«This step cannot be confirmed here.»")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-run")).toBeNull();
  });

  it("names the Run button after the drive change, the trash in the danger tone", async () => {
    renderWidget(buildClient({ ...openStep, preview: { kind: "DRIVE_ITEM_CHANGE", data: { change: "TRASH", driveName: "Google Drive", folderPath: "Preise", item: { name: "preisliste-2025.pdf", kind: "FILE" } } } }));
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    expect(runButton).toHaveTextContent("«Move to the trash»");
    expect(runButton.closest("[data-destructive]")).toHaveAttribute("data-destructive", "true");
  });

  it("names every drive change's Run; keeps Run for an unknown change and an unknown kind; a host reader wins", () => {
    expect(findStepPreviewRunAction({ kind: "DRIVE_ITEM_CHANGE", data: { change: "RENAME" } })).toEqual({ label: "Rename", icon: "edit", isDestructive: false });
    expect(findStepPreviewRunAction({ kind: "DRIVE_ITEM_CHANGE", data: { change: "EDIT_DOC" } })?.label).toBe("Save the change");
    expect(findStepPreviewRunAction({ kind: "DRIVE_ITEM_CHANGE", data: { change: "SHRED" } })).toBeNull();
    expect(findStepPreviewRunAction({ kind: "TICKET_CHANGE", data: {} })).toBeNull();
    registerStepPreviewRunAction("TICKET_CHANGE", () => ({ label: "Close the ticket", icon: "check", isDestructive: false }));
    expect(findStepPreviewRunAction({ kind: "TICKET_CHANGE", data: {} })?.label).toBe("Close the ticket");
  });

  it("shows Run for a step without preview", async () => {
    renderWidget(buildClient(openStep));
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    expect(runButton).toHaveTextContent("«Run»");
    expect(runButton.closest("[data-destructive]")).toHaveAttribute("data-destructive", "false");
  });

  it("parses the block and reads the shown state", () => {
    expect(parseOwnerStepConfirmationPayload(JSON.stringify({ stepConfirmationId: "41", contentHash: " h " }))).toEqual({ stepConfirmationId: 41, contentHash: "h" });
    expect(parseOwnerStepConfirmationPayload(JSON.stringify({ stepConfirmationId: 0, contentHash: "h" }))).toBeNull();
    expect(parseOwnerStepConfirmationPayload(JSON.stringify({ stepConfirmationId: 4 }))).toBeNull();
    expect(parseOwnerStepConfirmationPayload(undefined)).toBeNull();
    const now = Date.parse("2026-12-04T12:00:00Z");
    expect(readShownStepStatus({ ...openStep, expiresAt: "2026-12-04 11:59:00" }, now)).toBe("EXPIRED");
    expect(readShownStepStatus({ ...openStep, expiresAt: "2026-12-04 12:30:00" }, now)).toBe("OPEN");
    expect(readShownStepStatus({ ...openStep, status: "FAILED" }, now)).toBe("FAILED");
    expect(hashToConfirm({ ...openStep, contentHash: null })).toBeNull();
  });
});
