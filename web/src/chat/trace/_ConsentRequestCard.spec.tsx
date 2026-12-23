// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConversationTranscriptReadOnlyContext } from "../../renderer/ConversationTranscriptReadOnlyContext";
import { ConsentRequestCard } from "./ConsentRequestCard";

afterEach(cleanup);

/**
 * The approval card of a held tool call: it answers in the owner's words through the chat, only inside the live chat
 * of its conversation, and goes once the owner wrote after the turn.
 */
describe("ConsentRequestCard", () => {
  const calls = [{ title: "Create support directive", line: "Creates the directive “Test”." }];

  it("sends the owner's yes once and locks", () => {
    const sendMessageToChat = vi.fn();
    render(
      <StandaloneConversationWidgetProvider callbacks={{ conversationId: 7, sendMessageToChat, messages: [{ id: 10, role: "USER" }] }}>
        <ConsentRequestCard conversationId={7} turnMessageId={10} calls={calls} />
      </StandaloneConversationWidgetProvider>,
    );
    const card = screen.getByTestId("trace-consent-request");
    expect(card.textContent).toContain("Approve: Create support directive?");
    expect(card.textContent).toContain("Creates the directive “Test”.");
    fireEvent.click(screen.getByRole("button", { name: "Approve" }));
    fireEvent.click(screen.getByRole("button", { name: "Don't run it" }));
    expect(sendMessageToChat).toHaveBeenCalledTimes(1);
    expect(sendMessageToChat).toHaveBeenCalledWith("Yes, I explicitly approve this step, exactly as you described it.");
    expect(card.textContent).toContain("Your answer was sent.");
  });

  it("is not shown outside the live chat of its conversation or once the owner wrote after the turn", () => {
    const { container, rerender } = render(<ConsentRequestCard conversationId={7} turnMessageId={10} calls={calls} />);
    expect(container.firstChild).toBeNull();
    rerender(
      <StandaloneConversationWidgetProvider callbacks={{ conversationId: 7, messages: [{ id: 10, role: "USER" }, { id: 11, role: "ASSISTANT" }, { id: 12, role: "USER" }] }}>
        <ConsentRequestCard conversationId={7} turnMessageId={10} calls={calls} />
      </StandaloneConversationWidgetProvider>,
    );
    expect(screen.queryByTestId("trace-consent-request")).toBeNull();
  });

  it("is not shown in a chat the reader may only read", () => {
    render(
      <ConversationTranscriptReadOnlyContext.Provider value>
        <StandaloneConversationWidgetProvider callbacks={{ conversationId: 7, messages: [{ id: 10, role: "USER" }] }}>
          <ConsentRequestCard conversationId={7} turnMessageId={10} calls={calls} />
        </StandaloneConversationWidgetProvider>
      </ConversationTranscriptReadOnlyContext.Provider>,
    );
    expect(screen.queryByTestId("trace-consent-request")).toBeNull();
  });
});
