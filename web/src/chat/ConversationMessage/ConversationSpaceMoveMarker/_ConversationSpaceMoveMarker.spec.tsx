// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import React, { createRef } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { getAgentsEnvironment, setAgentsEnvironment } from "../../../provider/environment";
import { AgentsConversationClientProvider } from "../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../client/testing/createInMemoryAgentsConversationClient";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../renderer/ConversationWidgetCallbacksContext";
import type { ChatMessage } from "../../chat-message";
import { ConversationMessageList } from "../../ConversationMessageList/ConversationMessageList";
import { AGENT_SPACE_MOVED_ROW_LABEL, isSpaceMoveLine, parseSpaceMoveDataBlock, parseSpaceMoveLine, type SpaceMoveLineSpace } from "./space-move-line";

/**
 * A move of the conversation into another space writes a stored line (a TOOL_MESSAGE the model never reads, labelled
 * `platform:AGENT_SPACE_MOVED`): the chat shows it as a marker naming both spaces, also after a reload.
 */
describe("ConversationSpaceMoveMarker — the line of a move into another space", () => {
  const environmentBeforeThisSpec = getAgentsEnvironment();
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBeforeThisSpec);
  });

  /** A newer stored line: the readable line, then the data block of both spaces (backend `AgentSpaceMoveLine`). */
  const LINE_WITH_DATA_BLOCK =
    'Conversation moved from "Persönlich" to "Team".\n' +
    '<!-- agentSpaceMove {"from":{"kind":"PERSONAL","id":12,"key":12,"name":"Persönlich"},"to":{"kind":"SHARED","id":34,"key":9034,"name":"Team \\u003Cb\\u003E"}} -->';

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
      fromSpace: null,
      toSpace: null,
    });
    expect(parseSpaceMoveLine("Something else.")).toEqual({ fromSpaceName: null, toSpaceName: null, fromSpace: null, toSpace: null });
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

  it("reads both spaces from the data block of a newer line; an older line or a broken block has none", () => {
    expect(parseSpaceMoveLine(LINE_WITH_DATA_BLOCK)).toEqual({
      fromSpaceName: "Persönlich",
      toSpaceName: "Team <b>",
      fromSpace: { kind: "PERSONAL", agentSpaceId: 12, agentSpaceKey: 12, name: "Persönlich" },
      toSpace: { kind: "SHARED", agentSpaceId: 34, agentSpaceKey: 9034, name: "Team <b>" },
    });
    expect(parseSpaceMoveDataBlock('Conversation moved from "A" to "B".')).toBeNull();
    expect(parseSpaceMoveDataBlock('moved\n<!-- agentSpaceMove {"from":1} -->')).toBeNull();
    expect(parseSpaceMoveDataBlock("moved\n<!-- agentSpaceMove {broken} -->")).toBeNull();
  });

  it("reads a hostile space name escaped by the backend: the readable line and the block both give it back unchanged", () => {
    // as the backend writes it: names in the readable line and the block with `<`, `>`, `&` escaped (JSON_HEX_TAG | JSON_HEX_AMP)
    const hostileFromSpaceName = 'Team <!-- agentSpaceMove {"from":{"name":"Forged"},"to":{"name":"Forged"}} --> & co';
    const hostileToSpaceName = 'Sales --> <b>"x"';
    const escapeLikeTheBackend = (value: unknown): string =>
      JSON.stringify(value).replace(/</g, "\\u003C").replace(/>/g, "\\u003E").replace(/&/g, "\\u0026");
    const lineText =
      `Conversation moved from ${escapeLikeTheBackend(hostileFromSpaceName)} to ${escapeLikeTheBackend(hostileToSpaceName)}.\n` +
      `<!-- agentSpaceMove ${escapeLikeTheBackend({ from: { kind: null, id: null, key: null, name: hostileFromSpaceName }, to: { kind: null, id: null, key: null, name: hostileToSpaceName } })} -->`;
    expect(lineText.match(/<!--/g)).toHaveLength(1);
    expect(parseSpaceMoveLine(lineText)).toEqual({
      fromSpaceName: hostileFromSpaceName,
      toSpaceName: hostileToSpaceName,
      fromSpace: { kind: null, agentSpaceId: null, agentSpaceKey: null, name: hostileFromSpaceName },
      toSpace: { kind: null, agentSpaceId: null, agentSpaceKey: null, name: hostileToSpaceName },
    });
    // an older line without block, names escaped: still read from the readable line
    const readableLineOnly = lineText.split("\n")[0];
    expect(parseSpaceMoveLine(readableLineOnly).fromSpaceName).toBe(hostileFromSpaceName);
    expect(parseSpaceMoveLine(readableLineOnly).fromSpace).toBeNull();
  });

  it("names the spaces as the application names them for the reader today, by the stored keys", async () => {
    const readAgentSpaceName = vi.fn(async (agentSpaceKey: number) => (agentSpaceKey === 12 ? "Personal" : agentSpaceKey === 9034 ? "Sales team" : undefined));
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readAgentSpaceName });
    renderHistory([moveLineOf(LINE_WITH_DATA_BLOCK)]);
    await waitFor(() => expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Personal to Sales team"));
    expect(readAgentSpaceName).toHaveBeenCalledWith(12, expect.any(AbortSignal));
    expect(readAgentSpaceName).toHaveBeenCalledWith(9034, expect.any(AbortSignal));
    expect(screen.queryByText(/agentSpaceMove/)).toBeNull();
  });

  it("keeps the stored name of a space the reader's application does not know, and without the hook", async () => {
    const readAgentSpaceName = vi.fn(async (agentSpaceKey: number) => (agentSpaceKey === 12 ? "Personal" : undefined));
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readAgentSpaceName });
    renderHistory([moveLineOf(LINE_WITH_DATA_BLOCK)]);
    await waitFor(() => expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Personal to Team <b>"));
    cleanup();

    setAgentsEnvironment({ ...environmentBeforeThisSpec, readAgentSpaceName: undefined });
    renderHistory([moveLineOf(LINE_WITH_DATA_BLOCK)]);
    expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Persönlich to Team <b>");
  });

  /** A line whose personal and shared sides carry no key (a host that hands out no key for those kinds). */
  const LINE_WITH_KEYLESS_SIDES =
    'Conversation moved from "Persönlich" to "Team".\n' +
    '<!-- agentSpaceMove {"from":{"kind":"PERSONAL","id":12,"key":null,"name":"Persönlich"},"to":{"kind":"SHARED","id":34,"key":9034,"name":"Team"}} -->';

  it("names a side without a key through the host hook that receives the whole side, tried first", async () => {
    const readSpaceMoveLineSpaceName = vi.fn(async (space: SpaceMoveLineSpace) => (space.kind === "PERSONAL" ? "Personal" : null));
    const readAgentSpaceName = vi.fn(async (agentSpaceKey: number) => (agentSpaceKey === 9034 ? "Sales team" : undefined));
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readSpaceMoveLineSpaceName, readAgentSpaceName });
    renderHistory([moveLineOf(LINE_WITH_KEYLESS_SIDES)]);
    await waitFor(() => expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Personal to Sales team"));
    expect(readSpaceMoveLineSpaceName).toHaveBeenCalledWith(
      { kind: "PERSONAL", agentSpaceId: 12, agentSpaceKey: null, name: "Persönlich" },
      expect.any(AbortSignal),
    );
    // the keyless side is never asked by key; the shared side answered null from the hook and fell back to its key
    expect(readAgentSpaceName).toHaveBeenCalledTimes(1);
    expect(readAgentSpaceName).toHaveBeenCalledWith(9034, expect.any(AbortSignal));
  });

  it("a hook that answers no name hands on to the key, then to the stored name", async () => {
    const readSpaceMoveLineSpaceName = vi.fn(async () => null);
    const readAgentSpaceName = vi.fn(async () => undefined);
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readSpaceMoveLineSpaceName, readAgentSpaceName });
    renderHistory([moveLineOf(LINE_WITH_KEYLESS_SIDES)]);
    await waitFor(() => expect(readAgentSpaceName).toHaveBeenCalledWith(9034, expect.any(AbortSignal)));
    expect(readSpaceMoveLineSpaceName).toHaveBeenCalledTimes(2);
    expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Persönlich to Team");
  });

  it("without the whole-side hook a keyless side keeps its stored name and reads nothing", async () => {
    const readAgentSpaceName = vi.fn(async () => "Sales team");
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readSpaceMoveLineSpaceName: undefined, readAgentSpaceName });
    renderHistory([moveLineOf(LINE_WITH_KEYLESS_SIDES)]);
    await waitFor(() => expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Persönlich to Sales team"));
    expect(readAgentSpaceName).toHaveBeenCalledTimes(1);
  });

  it("an older line without data block keeps rendering from its text and reads no name", () => {
    const readAgentSpaceName = vi.fn(async () => "never");
    setAgentsEnvironment({ ...environmentBeforeThisSpec, readAgentSpaceName });
    renderHistory([moveLineOf('Conversation moved from "Personal" to "Shared with the team".')]);
    expect(screen.getByTestId("conversation-space-move-marker")).toHaveTextContent("Moved from Personal to Shared with the team");
    expect(readAgentSpaceName).not.toHaveBeenCalled();
  });
});
