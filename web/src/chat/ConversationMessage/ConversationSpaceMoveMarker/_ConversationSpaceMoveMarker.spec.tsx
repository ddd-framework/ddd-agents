// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import React, { createRef } from "react";
import { afterEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../client/testing/createInMemoryAgentsConversationClient";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../renderer/ConversationWidgetCallbacksContext";
import type { ChatMessage } from "../../chat-message";
import { ConversationMessageList } from "../../ConversationMessageList/ConversationMessageList";
import { AGENT_SPACE_MOVED_ROW_LABEL, isSpaceMoveLine, parseSpaceMoveLine } from "./space-move-line";

/**
 * A move of the conversation into another space writes a stored line (a TOOL_MESSAGE the model never reads, labelled
 * `platform:AGENT_SPACE_MOVED`): the chat shows it as a marker naming both spaces, also after a reload.
 */
describe("ConversationSpaceMoveMarker — the line of a move into another space", () => {
  afterEach(() => {
    cleanup();
  });

  const moveLineOf = (lineText: string): ChatMessage => ({
    id: 21,
    role: "ASSISTANT",
    messageType: "TOOL_MESSAGE",
    authorType: "TOOL",
    signalSource: AGENT_SPACE_MOVED_ROW_LABEL,
    message: lineText,
  });

  const renderHistory = (messages: ChatMessage[]) => {
    const client = createInMemoryAgentsConversationClient({ conversations: [] });
    render(
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <ConversationMessageList
            messages={messages}
            isDebugMode={false}
            aiThinking={false}
            error={null}
            messagesBottomRef={createRef<HTMLDivElement>()}
          />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );
  };

  it("reads both names back from the stored line, quotes and backslashes included", () => {
    expect(parseSpaceMoveLine('Conversation moved from "Personal" to "Team \\"Sales\\" to go".')).toEqual({
      fromSpaceName: "Personal",
      toSpaceName: 'Team "Sales" to go',
    });
    expect(parseSpaceMoveLine("Something else.")).toEqual({ fromSpaceName: null, toSpaceName: null });
    expect(isSpaceMoveLine(moveLineOf("x"))).toBe(true);
    expect(isSpaceMoveLine({ ...moveLineOf("x"), signalSource: "platform:OTHER" })).toBe(false);
  });

  it("renders the stored line of a reloaded history as a marker naming both spaces", () => {
    renderHistory([
      { id: 20, role: "USER", messageType: "TEXT", message: "a question" },
      moveLineOf('Conversation moved from "Personal" to "Shared with the team".'),
      { id: 22, role: "ASSISTANT", messageType: "TEXT", message: "I work in the shared space now." },
    ]);
    const marker = screen.getByTestId("conversation-space-move-marker");
    expect(marker).toHaveTextContent("Moved from Personal to Shared with the team");
    expect(screen.queryByText(/Conversation moved from/)).toBeNull();
    expect(screen.getByText("I work in the shared space now.")).toBeInTheDocument();
  });

  it("degrades to a line without names for a text of another shape", () => {
    renderHistory([moveLineOf("moved")]);
    expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved to another space");
  });
});
