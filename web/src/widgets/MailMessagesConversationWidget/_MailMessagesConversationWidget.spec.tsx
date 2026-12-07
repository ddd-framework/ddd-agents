// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { MailMessagesConversationWidget } from "./MailMessagesConversationWidget";
import { MAIL_MESSAGES_MAXIMUM_MESSAGES, parseMailMessagesPayload } from "./shared/mail-messages-payload";

/**
 * The search's mails as rows (sender, subject, snippet, date, marks), the connection's chip and "as of"; capped at the
 * backend's 20; an empty search says so; a sender the server did not verify is marked; mail text is plain text (an
 * `<img>` in a snippet stays text); a provider link only for https. The owner picks a thread: the stored sentence goes
 * out once as a widget click, the row stays outlined, the other rows are no buttons any more; no pick on a message that
 * is not interactive or for a mail without a thread.
 */
describe("MailMessages widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({
      texts: {
        translate: (key, replacements) =>
          Object.entries(replacements ?? {}).reduce((text, [name, value]) => text.split(`%${name}%`).join(String(value)), key),
      },
      ownerSettings: { dateLocale: "en-GB", timeZone: "Europe/Berlin" },
    });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const message = (messageId: string, extra: Record<string, unknown> = {}) => ({
    messageId,
    threadId: `thread-${messageId}`,
    from: "ben@example.org",
    fromName: "Ben Example",
    to: ["anna@example.org"],
    subject: `Offer ${messageId}`,
    snippet: "Here is the offer we talked about",
    sentAt: "2026-12-01T09:30:00+01:00",
    isUnread: false,
    hasAttachments: false,
    senderAuthenticated: true,
    ...extra,
  });

  const payloadOf = (fields: Record<string, unknown>) =>
    JSON.stringify({
      connectionId: 12,
      connection: "Anna (Google)",
      connectionAddress: "anna@example.org",
      provider: "GOOGLE",
      query: "from:ben",
      hasMore: false,
      readAt: "2026-12-07T10:00:00+01:00",
      ...fields,
    });

  const renderWidget = (payload: string, interactive = false, injectSignal: (text: string) => void | Promise<boolean> = () => {}) =>
    render(
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, injectSignal }}>
        <MailMessagesConversationWidget payload={payload} interactive={interactive} />
      </ConversationWidgetContext.Provider>,
    );

  it("shows each mail with its sender, subject, snippet and date, under the connection's chip", () => {
    renderWidget(payloadOf({ messages: [message("m1", { isUnread: true, hasAttachments: true, webLink: "https://mail.google.com/mail/#all/t1" })] }));
    expect(screen.getByTestId("mail-messages-widget-connection-name")).toHaveTextContent("Anna (Google)");
    expect(screen.getByTestId("mail-messages-widget-query")).toHaveTextContent("Search: from:ben");
    expect(screen.getByTestId("mail-messages-widget-message-m1-from")).toHaveTextContent("Ben Example");
    expect(screen.getByTestId("mail-messages-widget-message-m1-subject")).toHaveTextContent("Offer m1");
    expect(screen.getByTestId("mail-messages-widget-message-m1-snippet")).toHaveTextContent("Here is the offer");
    expect(screen.getByTestId("mail-messages-widget-message-m1-sent-at").textContent).not.toBe("");
    expect(screen.getByTestId("mail-messages-widget-message-m1-unread")).toBeInTheDocument();
    expect(screen.getByTestId("mail-messages-widget-message-m1-attachments")).toBeInTheDocument();
    expect(screen.queryByTestId("mail-messages-widget-message-m1-unverified")).toBeNull();
    const link = screen.getByTestId("mail-messages-widget-message-m1-open");
    expect(link).toHaveAttribute("href", "https://mail.google.com/mail/#all/t1");
    expect(link).toHaveAttribute("target", "_blank");
    expect(link).toHaveAttribute("rel", "noopener noreferrer");
    expect(screen.getByTestId("mail-messages-widget-as-of")).toBeInTheDocument();
    expect(screen.getByTestId("mail-messages-widget-count")).toHaveTextContent("1 mail");
  });

  it("heads the list with the owner's words for the search, the search itself in the footer; else \"Mails\"", () => {
    renderWidget(payloadOf({ title: "Unread mails · last 7 days", messages: [message("m1"), message("m2")] }));
    expect(screen.getByTestId("mail-messages-widget-title")).toHaveTextContent("Unread mails · last 7 days");
    expect(screen.getByTestId("mail-messages-widget-capability")).toBeInTheDocument();
    expect(screen.getByTestId("mail-messages-widget-query")).toHaveTextContent("Search: from:ben");
    expect(screen.getByTestId("mail-messages-widget-count")).toHaveTextContent("2 mail");
    cleanup();
    renderWidget(payloadOf({ messages: [message("m1")] }));
    expect(screen.getByTestId("mail-messages-widget-title")).toHaveTextContent("Mails");
  });

  it("shows at most the cap and says the mailbox has more", () => {
    const messages = Array.from({ length: MAIL_MESSAGES_MAXIMUM_MESSAGES + 3 }, (_, index) => message(`m${index}`));
    renderWidget(payloadOf({ messages }));
    expect(screen.getByTestId("mail-messages-widget-messages").querySelectorAll("li")).toHaveLength(MAIL_MESSAGES_MAXIMUM_MESSAGES);
    expect(screen.getByTestId("mail-messages-widget-count")).toHaveTextContent(`${MAIL_MESSAGES_MAXIMUM_MESSAGES} mail shown, the mailbox has more`);
  });

  it("says so when the search found nothing", () => {
    renderWidget(payloadOf({ messages: [] }));
    expect(screen.getByTestId("mail-messages-widget-empty")).toBeInTheDocument();
    expect(screen.queryByTestId("mail-messages-widget-messages")).toBeNull();
  });

  it("marks a sender the receiving server did not verify", () => {
    renderWidget(payloadOf({ messages: [message("m1", { senderAuthenticated: false })] }));
    expect(screen.getByTestId("mail-messages-widget-message-m1-unverified")).toBeInTheDocument();
  });

  it("shows mail text as plain text, never as markup", () => {
    const { container } = renderWidget(
      payloadOf({ messages: [message("m1", { subject: "**Urgent** <b>now</b>", snippet: "Look <img src=x onerror=alert(1)> [here](https://evil.example)" })] }),
    );
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("b")).toBeNull();
    expect(container.querySelector("strong")).toBeNull();
    expect(screen.getByTestId("mail-messages-widget-message-m1-snippet")).toHaveTextContent("<img src=x onerror=alert(1)>");
    expect(screen.getByTestId("mail-messages-widget-message-m1-subject")).toHaveTextContent("**Urgent** <b>now</b>");
    expect(container.querySelectorAll("a")).toHaveLength(0);
  });

  it("links only to an https page of the provider", () => {
    renderWidget(payloadOf({ messages: [message("m1", { webLink: "javascript:alert(1)" }), message("m2", { webLink: "http://mail.example.org/x" })] }));
    expect(screen.queryByTestId("mail-messages-widget-message-m1-open")).toBeNull();
    expect(screen.queryByTestId("mail-messages-widget-message-m2-open")).toBeNull();
  });

  it("renders nothing for a block without a list of mails", () => {
    renderWidget("{");
    renderWidget(JSON.stringify({ connectionId: 12 }));
    expect(screen.queryByTestId("mail-messages-widget")).toBeNull();
  });

  it("parses leniently: drops a mail without an id, keeps the rest", () => {
    const parsed = parseMailMessagesPayload(JSON.stringify({ messages: [{ subject: "no id" }, { messageId: " m1 ", to: ["a@example.org", 3] }], hasMore: "yes" }));
    expect(parsed?.messages).toHaveLength(1);
    expect(parsed?.messages[0]).toMatchObject({ messageId: "m1", to: ["a@example.org"], senderAuthenticated: false, webLink: null });
    expect(parsed?.hasMore).toBe(false);
  });

  it("posts the stored sentence once when the owner picks a thread and outlines the row", async () => {
    const injectSignal = vi.fn(async () => true);
    renderWidget(payloadOf({ messages: [message("m1"), message("m2"), message("m3", { threadId: undefined })] }), true, injectSignal);
    expect(screen.queryByTestId("mail-messages-widget-message-m3-pick")).toBeNull();
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-messages-widget-message-m2-pick"));
    });
    expect(injectSignal).toHaveBeenCalledTimes(1);
    expect(injectSignal).toHaveBeenCalledWith("User picked the mail thread thread-m2 on the MailMessages widget.");
    expect(screen.getByTestId("mail-messages-widget-message-m2")).toHaveAttribute("data-picked", "true");
    expect(screen.getByTestId("mail-messages-widget-message-m2-pick")).toBeDisabled();
    expect(screen.queryByTestId("mail-messages-widget-message-m1-pick")).toBeNull();
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-messages-widget-message-m2-pick"));
    });
    expect(injectSignal).toHaveBeenCalledTimes(1);
  });

  it("keeps the rows pickable and says so when the host refuses the pick", async () => {
    const injectSignal = vi.fn(async () => false);
    renderWidget(payloadOf({ messages: [message("m1")] }), true, injectSignal);
    await act(async () => {
      fireEvent.click(screen.getByTestId("mail-messages-widget-message-m1-pick"));
    });
    expect(screen.getByTestId("mail-messages-widget-pick-failed")).toBeInTheDocument();
    expect(screen.getByTestId("mail-messages-widget-message-m1-pick")).not.toBeDisabled();
  });

  it("offers no pick on a message that is not interactive", () => {
    renderWidget(payloadOf({ messages: [message("m1")] }));
    expect(screen.queryByTestId("mail-messages-widget-message-m1-pick")).toBeNull();
  });
});
