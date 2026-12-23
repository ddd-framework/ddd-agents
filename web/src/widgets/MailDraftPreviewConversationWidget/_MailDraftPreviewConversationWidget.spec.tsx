// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import {
  type ConversationWidgetTranscriptMessage,
  ConversationWidgetContext,
  defaultConversationWidgetCallbacks,
} from "../../renderer/ConversationWidgetCallbacksContext";
import { MailDraftPreviewBody } from "./MailDraftPreviewBody/MailDraftPreviewBody";
import { MailDraftPreviewConversationWidget } from "./MailDraftPreviewConversationWidget";
import { isSentMailDraftPreviewOf, parseMailDraftPreviewPayload } from "./mail-draft-preview-payload";

/**
 * The DRAFT preview's one button posts its translated label as the owner's message, once; the button goes away after a
 * later SENT row of the same step or a later owner message; a SENT preview shows the chip, its moment and no button; a
 * block without a recipient renders nothing. A block bound to a stored step runs exactly that step through the
 * step-confirmation port (no chat message); one bound to an approval request only says it waits. The head is the
 * connection's chip and names the thread a reply answers.
 */
describe("MailDraftPreview widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    // A visible translation, so the spec sees that the label the owner reads is what goes out.
    // The replacements are filled in, so a sentence with a value reads as the owner sees it.
    setAgentsEnvironment({
      texts: {
        translate: (key, replacements) =>
          `«${Object.entries(replacements ?? {}).reduce((text, [name, value]) => text.split(`%${name}%`).join(String(value)), key)}»`,
      },
    });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const fields = {
    status: "DRAFT",
    connectionId: 4,
    from: "owner@example.org",
    to: ["first@example.org", "second@example.org"],
    subject: "Quarterly numbers",
    bodyText: "Hello,\n\n| Month | Total |\n| --- | --- |\n| May | 12 |\n\nRegards",
    contentHash: "hash-1",
  };
  const draftPayload = JSON.stringify(fields);
  const sentRow = (contentHash: string): ConversationWidgetTranscriptMessage => ({
    id: 12,
    role: "TOOL",
    message: `\`\`\`widget\n${JSON.stringify({ type: "MailDraftPreview", ...fields, status: "SENT", contentHash, emittedBy: "tool:sendMail" })}\n\`\`\``,
  });
  const hostRow: ConversationWidgetTranscriptMessage = { id: 10, role: "TOOL", message: "" };

  const renderWidget = (
    payload: string,
    messages: ConversationWidgetTranscriptMessage[],
    sendMessageToChat: (text: string) => void | Promise<boolean> = () => {},
    interactive = true,
  ) =>
    render(
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, sendMessageToChat, messages }}>
        <MailDraftPreviewConversationWidget payload={payload} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );

  it("shows the header fields and the body as markdown", () => {
    renderWidget(draftPayload, [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-to")).toHaveTextContent("first@example.org, second@example.org");
    expect(screen.getByTestId("mail-draft-preview-widget-subject")).toHaveTextContent("Quarterly numbers");
    expect(screen.getByTestId("mail-draft-preview-widget-body").querySelector("table")).not.toBeNull();
    expect(screen.queryByTestId("mail-draft-preview-widget-cc")).toBeNull();
  });

  it("sends the translated label as the owner's message, once", async () => {
    const sentTexts: string[] = [];
    renderWidget(draftPayload, [hostRow], async (text) => {
      sentTexts.push(text);
      return true;
    });
    const button = screen.getByTestId("mail-draft-preview-widget-send");
    await act(async () => {
      fireEvent.click(button);
    });
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-draft-preview-widget-send"));
    });
    expect(sentTexts).toEqual(["«Send»"]);
    expect(screen.getByTestId("mail-draft-preview-widget-send")).toBeDisabled();
  });

  it("frames a mail on the owner's own request for the owner and shows the others a waiting line (since the permissions release)", () => {
    const ownerRequestPayload = JSON.stringify({ ...fields, onOwnerRequest: { ownerAccountId: 31, ownerLabel: "Anna", placeLabel: "Sales" } });
    setAgentsEnvironment({ ...getAgentsEnvironment(), viewerAccountId: 31 });
    renderWidget(ownerRequestPayload, [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-owner-request")).toHaveTextContent("«Once through your own account»");
    expect(screen.getByTestId("mail-draft-preview-widget-owner-request-consent")).toBeInTheDocument();
    expect(screen.getByTestId("mail-draft-preview-widget-send")).toBeInTheDocument();
    cleanup();
    setAgentsEnvironment({ ...getAgentsEnvironment(), viewerAccountId: 32 });
    renderWidget(ownerRequestPayload, [hostRow]);
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
    expect(screen.queryByTestId("mail-draft-preview-widget-owner-request")).toBeNull();
    expect(screen.getByTestId("mail-draft-preview-widget-owner-request-waiting")).toHaveTextContent("Anna");
  });

  it("stays usable when the host refuses the send", async () => {
    const sendMessageToChat = vi.fn(async () => false);
    renderWidget(draftPayload, [hostRow], sendMessageToChat);
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-draft-preview-widget-send"));
    });
    expect(sendMessageToChat).toHaveBeenCalledTimes(1);
    expect(screen.getByTestId("mail-draft-preview-widget-send")).not.toBeDisabled();
  });

  it("hides the button after a later SENT row of the same step", () => {
    renderWidget(draftPayload, [hostRow, sentRow("hash-1")]);
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
  });

  it("keeps the button after a later SENT row of another step", () => {
    renderWidget(draftPayload, [hostRow, sentRow("hash-2")]);
    expect(screen.getByTestId("mail-draft-preview-widget-send")).toBeInTheDocument();
  });

  it("hides the button after a later owner message", () => {
    renderWidget(draftPayload, [hostRow, { id: 11, role: "USER", message: "Please change the subject" }]);
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
  });

  it("hides the button on a message that is not interactive", () => {
    renderWidget(draftPayload, [hostRow], () => {}, false);
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
  });

  it("shows the Sent chip and no button for a SENT preview", () => {
    renderWidget(JSON.stringify({ ...fields, status: "SENT" }), [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-sent")).toBeInTheDocument();
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
  });

  it("renders nothing for an invalid block", () => {
    renderWidget("{", [hostRow]);
    renderWidget(JSON.stringify({ ...fields, to: [] }), [hostRow]);
    expect(screen.queryByTestId("mail-draft-preview-widget")).toBeNull();
  });

  it("parses the payload leniently and refuses a block without a recipient", () => {
    expect(parseMailDraftPreviewPayload(undefined)).toBeNull();
    expect(parseMailDraftPreviewPayload("[]")).toBeNull();
    expect(parseMailDraftPreviewPayload(JSON.stringify({ to: [" ", 3] }))).toBeNull();
    expect(parseMailDraftPreviewPayload(JSON.stringify({ status: "UNKNOWN", connectionId: "7", to: [" a@example.org "], cc: "x" }))).toEqual({
      status: "DRAFT",
      connectionId: 7,
      from: "",
      connectionName: null,
      connectionAddress: null,
      provider: null,
      inReplyToSubject: null,
      sentAt: null,
      draftWebLink: null,
      to: ["a@example.org"],
      cc: [],
      bcc: [],
      subject: "",
      bodyText: "",
      contentHash: "",
      binding: null,
      onOwnerRequest: null,
      fromAddress: null,
      attachments: [],
      signatureText: null,
      quotedText: null,
    });
  });

  it("shows the files, the signature once and the forwarded mail (0.43.0)", () => {
    const parsed = parseMailDraftPreviewPayload(
      JSON.stringify({
        to: ["anna@example.org"],
        fromAddress: "team@example.org",
        signatureText: "Max Beispiel\nExample GmbH",
        quotedText: "---------- Forwarded message ---------\nFrom: presse@example.org\n\nHallo",
        attachments: [
          { fileName: "Angebot.pdf", mimeType: "application/pdf", sizeBytes: 19456, origin: "FILE", originLabel: "Meine Ablage > huber", fileReference: "drive/7" },
          { fileName: "Rechnung.eml", mimeType: "message/rfc822", origin: "FORWARDED" },
          { mimeType: "image/png" },
        ],
      }),
    );
    expect(parsed?.attachments.map((attachment) => attachment.origin)).toEqual(["FILE", "FORWARDED"]);
    expect(parsed?.attachments[1]?.sizeBytes).toBeNull();
    render(<MailDraftPreviewBody preview={parsed!} testId="draft" />);
    expect(screen.getByTestId("draft-send-as")).toHaveTextContent("team@example.org");
    expect(screen.getByTestId("draft-signature-text")).toHaveTextContent("Max Beispiel");
    expect(screen.getByTestId("draft-signature")).toHaveTextContent("Appended once, above the quote");
    expect(screen.getByTestId("draft-quote-text")).toHaveTextContent("presse@example.org");
    expect(screen.getByTestId("draft-attachments-count")).toHaveTextContent("2 attachment");
    expect(screen.getByTestId("draft-attachment-0-origin")).toHaveTextContent("Meine Ablage > huber");
    expect(screen.getByTestId("draft-attachment-1-origin")).toHaveTextContent("From the forwarded mail");
    expect(screen.getByTestId("draft-attachments").querySelector("a, img")).toBeNull();
  });

  it("adds nothing below a mail without files, signature or forward", () => {
    const parsed = parseMailDraftPreviewPayload(JSON.stringify({ to: ["anna@example.org"], bodyText: "Hallo" }));
    render(<MailDraftPreviewBody preview={parsed!} testId="plain" />);
    expect(screen.queryByTestId("plain-extras")).toBeNull();
  });

  it("recognizes the SENT row of a step only by its hash", () => {
    expect(isSentMailDraftPreviewOf(sentRow("hash-1").message, "hash-1")).toBe(true);
    expect(isSentMailDraftPreviewOf(sentRow("hash-1").message, "hash-2")).toBe(false);
    expect(isSentMailDraftPreviewOf(sentRow("hash-1").message, "")).toBe(false);
    expect(isSentMailDraftPreviewOf(`\`\`\`widget\n${JSON.stringify({ type: "MailDraftPreview", ...fields })}\n\`\`\``, "hash-1")).toBe(false);
  });

  it("shows an image of the body as its alt text, never loads it", () => {
    const payload = JSON.stringify({ ...fields, bodyText: "Hello ![Logo](https://tracker.example.org/p.png)" });
    const { container } = renderWidget(payload, [hostRow]);
    expect(container.querySelector("img")).toBeNull();
    expect(screen.getByTestId("mail-draft-preview-widget-body").textContent).toContain("Logo");
  });

  describe("bound to a stored step", () => {
    const openStep: ConversationStepConfirmation = {
      id: 41,
      toolName: "sendMail",
      contentHash: "step-hash-41",
      targetLine: "Send mail \"Quarterly numbers\" to first@example.org",
      consequenceLine: "It reaches first@example.org.",
      targetText: null,
      consequenceText: null,
      status: "OPEN",
      expiresAt: null,
      answeredAt: null,
      resultExcerpt: null,
    };

    const boundFields = {
      ...fields,
      stepConfirmationId: 41,
      contentHash: "step-hash-41",
      changeKind: "SEND",
      connectionName: "Anna (Google)",
      connectionAddress: "owner@example.org",
      provider: "GOOGLE",
      inReplyToSubject: "Numbers for May",
    };

    const renderBound = (
      payloadFields: Record<string, unknown>,
      sendMessageToChat: (text: string) => void | Promise<boolean> = () => {},
      storedStep: ConversationStepConfirmation = openStep,
    ) => {
      const client = createInMemoryAgentsConversationClient({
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
            stepConfirmations: [storedStep],
          },
        ],
      });
      return render(
        <AgentsConversationClientProvider client={client}>
          <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7, sendMessageToChat, messages: [hostRow] }}>
            <MailDraftPreviewConversationWidget payload={JSON.stringify(payloadFields)} interactive messageId={10} />
          </ConversationWidgetContext.Provider>
        </AgentsConversationClientProvider>,
      );
    };

    it("runs exactly the stored step and posts no chat message", async () => {
      const sendMessageToChat = vi.fn();
      renderBound(boundFields, sendMessageToChat);
      await screen.findByTestId("mail-draft-preview-widget-run");
      expect(screen.getByTestId("mail-draft-preview-widget-run")).toHaveTextContent("«Send»");
      expect(screen.getByTestId("mail-draft-preview-widget-discard")).toBeInTheDocument();
      expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
      await act(async () => {
        fireEvent.click(screen.getByTestId("mail-draft-preview-widget-run"));
      });
      expect(sendMessageToChat).not.toHaveBeenCalled();
      expect(screen.queryByTestId("mail-draft-preview-widget-run")).toBeNull();
      expect(screen.getByTestId("mail-draft-preview-widget-result")).toBeInTheDocument();
    });

    it("heads the mail with the connection's chip and the thread it answers", async () => {
      renderBound(boundFields);
      await screen.findByTestId("mail-draft-preview-widget-run");
      expect(screen.getByTestId("mail-draft-preview-widget-connection-name")).toHaveTextContent("Anna (Google)");
      expect(screen.getByTestId("mail-draft-preview-widget-connection-address")).toHaveTextContent("owner@example.org");
      expect(screen.queryByTestId("mail-draft-preview-widget-from")).toBeNull();
      expect(screen.getByTestId("mail-draft-preview-widget-in-reply-to")).toHaveTextContent("Numbers for May");
    });

    it("only says it waits when bound to an approval request", () => {
      const { stepConfirmationId: _unusedStepId, ...approvalFields } = boundFields;
      renderBound({ ...approvalFields, approvalRequestId: 418 });
      expect(screen.getByTestId("mail-draft-preview-widget-awaiting-approval")).toBeInTheDocument();
      expect(screen.queryByTestId("mail-draft-preview-widget-run")).toBeNull();
      expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
      expect(screen.getByTestId("mail-draft-preview-widget-to")).toHaveTextContent("first@example.org");
      expect(screen.getByTestId("mail-draft-preview-widget-awaiting-approval-chip")).toHaveTextContent("«Awaiting approval»");
      expect(screen.getByTestId("mail-draft-preview-widget-awaiting-approval")).toHaveTextContent("#418");
      expect(screen.queryByTestId("mail-draft-preview-widget-discard")).toBeNull();
    });

    it("dims the mail and drops the buttons once the owner discarded the step", async () => {
      renderBound(boundFields);
      await screen.findByTestId("mail-draft-preview-widget-discard");
      await act(async () => {
        fireEvent.click(screen.getByTestId("mail-draft-preview-widget-discard"));
      });
      expect(screen.getByTestId("mail-draft-preview-widget-status")).toHaveTextContent("«Discarded»");
      expect(screen.queryByTestId("mail-draft-preview-widget-run")).toBeNull();
      expect(screen.getByTestId("mail-draft-preview-widget-to").closest('[data-status="DISCARDED"]')).not.toBeNull();
    });

    it("shows a step that expired meanwhile with its state and without buttons", async () => {
      renderBound(boundFields, () => {}, { ...openStep, status: "EXPIRED" });
      await screen.findByTestId("mail-draft-preview-widget-status");
      expect(screen.getByTestId("mail-draft-preview-widget-status")).toHaveTextContent("«Expired»");
      expect(screen.queryByTestId("mail-draft-preview-widget-run")).toBeNull();
      expect(screen.getByTestId("mail-draft-preview-widget-to").closest('[data-status="EXPIRED"]')).not.toBeNull();
    });
  });

  it("shows a saved draft: the chip, that nothing was sent, the link to the draft, no button", () => {
    renderWidget(JSON.stringify({ ...fields, status: "SAVED", draftWebLink: "https://mail.google.com/mail/#drafts" }), [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-saved")).toHaveTextContent("«Saved as draft»");
    expect(screen.getByTestId("mail-draft-preview-widget-saved-note")).toBeInTheDocument();
    const link = screen.getByTestId("mail-draft-preview-widget-open");
    expect(link).toHaveAttribute("href", "https://mail.google.com/mail/#drafts");
    expect(link).toHaveAttribute("rel", "noopener noreferrer");
    expect(screen.queryByTestId("mail-draft-preview-widget-send")).toBeNull();
    expect(screen.queryByTestId("mail-draft-preview-widget-sent")).toBeNull();
    cleanup();
    renderWidget(JSON.stringify({ ...fields, status: "SAVED", draftWebLink: "javascript:alert(1)" }), [hostRow]);
    expect(screen.queryByTestId("mail-draft-preview-widget-open")).toBeNull();
  });

  it("states when a sent mail went out", () => {
    renderWidget(JSON.stringify({ ...fields, status: "SENT", sentAt: "2026-12-07T09:12:00+01:00" }), [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-as-of")).toBeInTheDocument();
    renderWidget(JSON.stringify({ ...fields, status: "SENT" }), [hostRow]);
    expect(screen.getAllByTestId("mail-draft-preview-widget-as-of")).toHaveLength(1);
  });

  it("asks the header labels in the context mail-header (a host keeps the recipient's To apart from a date range's)", () => {
    setAgentsEnvironment({ texts: { translate: (key: string, replacements?: Record<string, string | number>, context?: string) => (context ? `${key}@${context}` : key) } });
    renderWidget(JSON.stringify({ ...fields, connectionId: null, cc: ["third@example.org"], bcc: ["fourth@example.org"] }), [hostRow]);
    expect(screen.getByTestId("mail-draft-preview-widget-to")).toHaveTextContent("To@mail-header");
    expect(screen.getByTestId("mail-draft-preview-widget-subject")).toHaveTextContent("Subject@mail-header");
    expect(screen.getByTestId("mail-draft-preview-widget-cc")).toHaveTextContent("Cc@mail-header");
    expect(screen.getByTestId("mail-draft-preview-widget-bcc")).toHaveTextContent("Bcc@mail-header");
  });

});
