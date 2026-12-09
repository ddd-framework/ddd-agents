// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { MailSignatureChangeConversationWidget } from "./MailSignatureChangeConversationWidget";
import { parseMailSignatureChangePayload } from "./mail-signature-change-payload";

/**
 * The signature step as it will run (RB AV-30): before and after, where it is stored, when it is appended, the way
 * back; Run goes through the step-confirmation port. The after-HTML only in a sandboxed frame. A block bound to nothing
 * renders nothing.
 */
describe("MailSignatureChange widget", () => {
  afterEach(() => cleanup());

  const openStep: ConversationStepConfirmation = {
    id: 5530,
    toolName: "setMailSignature",
    contentHash: "hash-5530",
    targetLine: "Set the signature of max@example.org",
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
            title: "Mail",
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

  const renderProposal = (fields: Record<string, unknown>) =>
    render(
      <AgentsConversationClientProvider client={buildClient()}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <MailSignatureChangeConversationWidget payload={JSON.stringify(fields)} interactive messageId={10} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  const binding = { stepConfirmationId: 5530, contentHash: "hash-5530" };
  const afterHtml = '<div style="font-family:Arial"><strong>Max Beispiel</strong><br>Radbonus GmbH</div>';

  it("shows none before, the after in a sandboxed frame and its text, only here, and runs the bound step", async () => {
    renderProposal({
      ...binding,
      changeKind: "SET",
      connection: "Max · Mail",
      connectionAddress: "max@example.org",
      provider: "GOOGLE",
      address: "max@example.org",
      source: "MANAGED",
      afterText: "Max Beispiel\nRadbonus GmbH",
      afterHtml,
    });
    const runButton = await screen.findByTestId("mail-signature-change-widget-run");
    expect(runButton.textContent).toContain("Set the signature");
    expect(screen.getByTestId("mail-signature-change-widget-before-none").textContent).toBe("No signature yet");
    const frame = screen.getByTestId("mail-signature-change-widget-after-preview");
    expect(frame.tagName).toBe("IFRAME");
    expect(frame.getAttribute("sandbox")).toBe("");
    expect(frame.getAttribute("srcdoc")).toContain("Content-Security-Policy");
    expect(screen.getByTestId("mail-signature-change-widget-after-text").textContent).toBe("-- \nMax Beispiel\nRadbonus GmbH");
    expect(screen.getByTestId("mail-signature-change-widget-where").textContent).toContain("Only here");
    expect(screen.getByTestId("mail-signature-change-widget-address").textContent).toContain("max@example.org");
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(screen.getByTestId("mail-signature-change-widget-result")).toBeTruthy();
  });

  it("draws a revert with the earlier text before and Gmail as the place", async () => {
    renderProposal({ ...binding, changeKind: "REVERT", address: "max@example.org", source: "GMAIL", beforeText: "Max B.", afterText: "Max Beispiel" });
    const runButton = await screen.findByTestId("mail-signature-change-widget-run");
    expect(runButton.textContent).toContain("Restore the signature");
    expect(screen.getByTestId("mail-signature-change-widget-before").textContent).toContain("Max B.");
    expect(screen.getByTestId("mail-signature-change-widget-after-preview").tagName).toBe("DIV");
    expect(screen.getByTestId("mail-signature-change-widget-where").textContent).toContain("In Gmail");
  });

  it("refuses a block bound to nothing, of an unknown kind or without an after text", () => {
    expect(parseMailSignatureChangePayload(JSON.stringify({ changeKind: "SET", afterText: "x" }))).toBeNull();
    expect(parseMailSignatureChangePayload(JSON.stringify({ ...binding, changeKind: "DELETE", afterText: "x" }))).toBeNull();
    expect(parseMailSignatureChangePayload(JSON.stringify({ ...binding, changeKind: "SET", afterText: " " }))).toBeNull();
    expect(parseMailSignatureChangePayload(JSON.stringify({ ...binding, changeKind: "SET", afterText: "x", afterHtml: "a".repeat(20001) }))?.afterHtml).toBeNull();
  });
});
