// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { CanvasState } from "../../renderer/canvas/canvas-state";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { MailThreadCanvasBody } from "./MailThreadCanvasBody";
import { MailThreadConversationWidget } from "./MailThreadConversationWidget";
import { MAIL_THREAD_CANVAS_ID } from "./shared/mail-thread-canvas";
import { MAIL_THREAD_MAXIMUM_MESSAGES, parseMailThreadPayload } from "./shared/mail-thread-payload";

/**
 * The thread oldest first, the newest open and the others folded (each opens and folds); the subject, the connection's
 * chip and "as of"; at most the backend's 15 mails (the left-out ones counted); a sender the server did not verify is
 * marked; bodies are plain text (an `<img>` stays text, a link stays text); attachments by name and size only. A long
 * thread (more than 3 mails, or a body over about 1 500 characters) opens the canvas `mailThread`: a card on a wide
 * chat, the thread with "Open in canvas" on a narrow one; the canvas body re-reads the block from its message.
 */
describe("MailThread widget", () => {
  let environmentBefore: AgentsEnvironment;
  const innerWidthBefore = window.innerWidth;

  /** The chat is as wide as `width`: below 850 the canvas does not fit beside it. */
  const setChatWidth = (width: number) => {
    Object.defineProperty(window, "innerWidth", { configurable: true, writable: true, value: width });
  };

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({
      texts: {
        translate: (key, replacements) =>
          Object.entries(replacements ?? {}).reduce((text, [name, value]) => text.split(`%${name}%`).join(String(value)), key),
      },
      ownerSettings: { dateLocale: "en-GB", locale: "en-GB", timeZone: "Europe/Berlin" },
    });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
    setChatWidth(innerWidthBefore);
  });

  const message = (messageId: string, extra: Record<string, unknown> = {}) => ({
    messageId,
    from: "ben@example.org",
    fromName: "Ben Example",
    to: ["anna@example.org"],
    sentAt: "2026-12-01T09:30:00+01:00",
    bodyText: `Body of ${messageId}\nSecond line`,
    attachments: [],
    senderAuthenticated: true,
    ...extra,
  });

  const payloadOf = (fields: Record<string, unknown>) =>
    JSON.stringify({
      connectionId: 12,
      connection: "Anna (Google)",
      connectionAddress: "anna@example.org",
      provider: "GOOGLE",
      threadId: "t1",
      subject: "The offer",
      readAt: "2026-12-07T10:00:00+01:00",
      ...fields,
    });

  const renderWidget = (payload: string, openCanvas: (request: unknown) => void = () => {}) =>
    render(
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, openCanvas }}>
        <MailThreadConversationWidget payload={payload} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );

  it("opens the newest mail and folds the older ones; each toggles", () => {
    renderWidget(
      payloadOf({
        messages: [
          message("m1"),
          message("m2", { attachments: [{ fileName: "offer.pdf", mimeType: "application/pdf", sizeBytes: 245000 }] }),
        ],
        webLink: "https://mail.google.com/mail/#all/t1",
      }),
    );
    expect(screen.getByTestId("mail-thread-widget-subject")).toHaveTextContent("The offer");
    expect(screen.getByTestId("mail-thread-widget-connection-name")).toHaveTextContent("Anna (Google)");
    expect(screen.getByTestId("mail-thread-widget-count")).toHaveTextContent("2 mail");
    expect(screen.queryByTestId("mail-thread-widget-message-m1-body")).toBeNull();
    expect(screen.getByTestId("mail-thread-widget-message-m2-body")).toHaveTextContent("Body of m2");
    expect(screen.getByTestId("mail-thread-widget-message-m2-attachments")).toHaveTextContent("offer.pdf");
    expect(screen.getByTestId("mail-thread-widget-message-m2-attachments").querySelector("a, img")).toBeNull();
    fireEvent.click(screen.getByTestId("mail-thread-widget-message-m1-toggle"));
    expect(screen.getByTestId("mail-thread-widget-message-m1-body")).toHaveTextContent("Body of m1");
    expect(screen.getByTestId("mail-thread-widget-message-m1-toggle")).toHaveAttribute("aria-expanded", "true");
    fireEvent.click(screen.getByTestId("mail-thread-widget-message-m2-toggle"));
    expect(screen.queryByTestId("mail-thread-widget-message-m2-body")).toBeNull();
    const link = screen.getByTestId("mail-thread-widget-open");
    expect(link).toHaveAttribute("href", "https://mail.google.com/mail/#all/t1");
    expect(link).toHaveAttribute("rel", "noopener noreferrer");
    expect(screen.getByTestId("mail-thread-widget-as-of")).toBeInTheDocument();
  });

  it("keeps at most the newest mails of the cap and counts the left-out ones", () => {
    setChatWidth(390);
    const messages = Array.from({ length: MAIL_THREAD_MAXIMUM_MESSAGES + 2 }, (_, index) => message(`m${index}`));
    renderWidget(payloadOf({ messages, omittedMessageCount: 3 }));
    expect(screen.queryByTestId("mail-thread-widget-message-m0")).toBeNull();
    expect(screen.queryByTestId("mail-thread-widget-message-m1")).toBeNull();
    expect(screen.getByTestId("mail-thread-widget-message-m2")).toBeInTheDocument();
    expect(screen.getByTestId("mail-thread-widget-omitted")).toHaveTextContent("5 older mail is not shown here");
    expect(screen.getByTestId("mail-thread-widget-count")).toHaveTextContent(`${MAIL_THREAD_MAXIMUM_MESSAGES + 5} mail`);
  });

  it("lists the attached files first, a picture in the text after them and a mail in the mail as Mail (0.43.0)", () => {
    renderWidget(
      payloadOf({
        messages: [
          message("m1", {
            attachments: [
              { fileName: "image-1.png", mimeType: "image/png", isInline: true, fileReference: "mail/6-m1-1" },
              { fileName: "Rechnung.eml", mimeType: "message/rfc822", isMessage: true, sizeBytes: 12000 },
              { fileName: "Freigabe.pdf", mimeType: "application/pdf", sizeBytes: 184000 },
            ],
          }),
        ],
      }),
    );
    const list = screen.getByTestId("mail-thread-widget-message-m1-attachments");
    expect(Array.from(list.querySelectorAll("li")).map((item) => item.getAttribute("data-attachment-kind"))).toEqual(["message", "file", "inline"]);
    expect(screen.getByTestId("mail-thread-widget-message-m1-attachments-0-message")).toHaveTextContent("Mail");
    expect(screen.getByTestId("mail-thread-widget-message-m1-attachments-2-inline")).toHaveTextContent("In the text");
    expect(list.querySelector("a, img")).toBeNull();
  });

  it("renders nothing for a thread without mails", () => {
    renderWidget(payloadOf({ messages: [] }));
    renderWidget("{");
    expect(screen.queryByTestId("mail-thread-widget")).toBeNull();
  });

  it("marks a sender the receiving server did not verify", () => {
    renderWidget(payloadOf({ messages: [message("m1", { senderAuthenticated: false })] }));
    expect(screen.getByTestId("mail-thread-widget-message-m1-unverified")).toBeInTheDocument();
  });

  it("shows a body as plain text: no markup, no image, no link", () => {
    const bodyText = "Hi <img src=x onerror=alert(1)>\n**bold** [click](https://evil.example) https://evil.example/path";
    const { container } = renderWidget(payloadOf({ subject: "<b>Subject</b>", messages: [message("m1", { bodyText })] }));
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("strong")).toBeNull();
    expect(container.querySelector("b")).toBeNull();
    expect(container.querySelectorAll("a")).toHaveLength(0);
    expect(screen.getByTestId("mail-thread-widget-message-m1-body")).toHaveTextContent("<img src=x onerror=alert(1)>");
    expect(screen.getByTestId("mail-thread-widget-message-m1-body")).toHaveTextContent("**bold** [click](https://evil.example)");
    expect(screen.getByTestId("mail-thread-widget-subject")).toHaveTextContent("<b>Subject</b>");
  });

  it("says when a body was cut", () => {
    renderWidget(payloadOf({ messages: [message("m1", { isTruncated: true })] }));
    expect(screen.getByTestId("mail-thread-widget-message-m1-truncated")).toBeInTheDocument();
  });

  it("parses leniently: drops a mail without an id and an attachment without a name", () => {
    const parsed = parseMailThreadPayload(
      JSON.stringify({ messages: [{ bodyText: "x" }, { messageId: "m1", attachments: [{ mimeType: "image/png" }, { fileName: "a.png", sizeBytes: -1 }] }] }),
    );
    expect(parsed?.messages).toHaveLength(1);
    expect(parsed?.messages[0]?.attachments).toEqual([{ fileName: "a.png", mimeType: null, sizeBytes: null, fileReference: null, isInline: false, isMessage: false }]);
    expect(parsed?.omittedMessageCount).toBe(0);
  });

  it("opens a long thread in the canvas: a card with the subject, the count and the senders on a wide chat", () => {
    setChatWidth(1280);
    const openCanvas = vi.fn();
    renderWidget(
      payloadOf({
        messages: [message("m1"), message("m2", { from: "anna@example.org", fromName: "Anna Weber" }), message("m3"), message("m4")],
      }),
      openCanvas,
    );
    const card = screen.getByTestId("mail-thread-widget");
    expect(card).toHaveTextContent("The offer");
    expect(card).toHaveTextContent("4 mail · Ben Example, Anna Weber");
    expect(screen.queryByTestId("mail-thread-widget-message-m4")).toBeNull();
    fireEvent.click(screen.getByTestId("mail-thread-widget-open-canvas"));
    expect(openCanvas).toHaveBeenCalledWith(expect.objectContaining({ canvasId: MAIL_THREAD_CANVAS_ID, origin: "widgetClick" }));
  });

  it("opens a thread with one long body in the canvas, a short one stays inline", () => {
    setChatWidth(1280);
    renderWidget(payloadOf({ messages: [message("m1", { bodyText: "x".repeat(1501) })] }));
    expect(screen.getByTestId("mail-thread-widget-open-canvas")).toBeInTheDocument();
    cleanup();
    renderWidget(payloadOf({ messages: [message("m1", { bodyText: "x".repeat(1500) }), message("m2"), message("m3")] }));
    expect(screen.queryByTestId("mail-thread-widget-open-canvas")).toBeNull();
    expect(screen.getByTestId("mail-thread-widget-message-m3-body")).toBeInTheDocument();
  });

  it("shows a long thread inline with Open in canvas on a narrow chat", () => {
    setChatWidth(390);
    renderWidget(payloadOf({ messages: [message("m1"), message("m2"), message("m3"), message("m4")] }));
    expect(screen.getByTestId("mail-thread-widget-message-m4-body")).toBeInTheDocument();
    expect(screen.getByTestId("mail-thread-widget-open-canvas")).toBeInTheDocument();
  });

  it("shows the thread in the canvas from the block of its message, plain text as inline", () => {
    const payload = payloadOf({ messages: [message("m1"), message("m2", { bodyText: "Hi <img src=x>" }), message("m3"), message("m4")] });
    const canvas: CanvasState = {
      canvasId: MAIL_THREAD_CANVAS_ID,
      instanceId: `${MAIL_THREAD_CANVAS_ID}:message:10`,
      anchor: { kind: "message", messageId: 10 },
      origin: "widgetClick",
      mountGeneration: 1,
    };
    const { container } = render(
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks }}>
        <MailThreadCanvasBody canvas={canvas} anchorMessageMarkdown={`Here it is.\n\n\`\`\`widget\n${JSON.stringify({ type: "MailThread", ...JSON.parse(payload) })}\n\`\`\``} />
      </ConversationWidgetContext.Provider>,
    );
    expect(screen.getByTestId("mail-thread-widget-canvas-subject")).toHaveTextContent("The offer");
    expect(screen.getByTestId("mail-thread-widget-canvas-message-m4-body")).toHaveTextContent("Body of m4");
    fireEvent.click(screen.getByTestId("mail-thread-widget-canvas-message-m2-toggle"));
    expect(screen.getByTestId("mail-thread-widget-canvas-message-m2-body")).toHaveTextContent("Hi <img src=x>");
    expect(container.querySelector("img")).toBeNull();
    cleanup();
    render(<MailThreadCanvasBody canvas={canvas} anchorMessageMarkdown="No block any more." />);
    expect(screen.queryByTestId("mail-thread-widget-canvas")).toBeNull();
  });
});
