// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { createRef } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { AgentsConversationMessage } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import type { AgentChatActivityProps, AgentChatComposerHandle, AgentChatTurnTraceProps } from "../controller/AgentChatController";
import { AgentChat } from "./AgentChat";

/**
 * The host slots of `AgentChat` an avatar host builds on: the avatar beside each assistant message, the resting
 * indicator mounted between turns with the chat store and the open widget question, `onMessageSent` for a send
 * animation, and host icons in the composer's action row that keep their own fill.
 */

const buildMessage = (
  fields: Pick<AgentsConversationMessage, "id" | "indexInConversation" | "role" | "message">,
): AgentsConversationMessage => ({
  conversationId: 1,
  messageType: "TEXT",
  status: "COMPLETED",
  authorType: fields.role === "USER" ? "USER" : "ASSISTANT",
  signalSource: null,
  createdDate: null,
  toolCall: null,
  delegatedConversations: [],
  subAgent: null,
  ...fields,
});

const buildClient = (options: { runState?: "IDLE" | "RUNNING"; furtherMessages?: AgentsConversationMessage[] } = {}) =>
  createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: {
          id: 1,
          agentSpaceKey: 7,
          runState: options.runState ?? "IDLE",
          agentTurnOwedAt: null,
          title: "Visits",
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
        messages: [
          buildMessage({ id: 11, indexInConversation: 0, role: "USER", message: "How were my visits?" }),
          buildMessage({ id: 12, indexInConversation: 1, role: "ASSISTANT", message: "They grew." }),
          ...(options.furtherMessages ?? []),
        ],
      },
    ],
  });

const receivedActivityProps: AgentChatActivityProps[] = [];

const RecordingIndicator = (props: AgentChatActivityProps) => {
  receivedActivityProps.push(props);
  return <span data-testid="resting-indicator">{props.active ? "working" : "resting"}</span>;
};

describe("AgentChat host slots", () => {
  let appEnvironment: AgentsEnvironment;

  beforeEach(() => {
    appEnvironment = getAgentsEnvironment();
    setAgentsEnvironment({});
    Element.prototype.scrollIntoView ??= vi.fn();
    receivedActivityProps.length = 0;
  });

  afterEach(() => {
    cleanup();
    setAgentsEnvironment(appEnvironment);
  });

  test("AssistantAvatar stands beside each assistant message and beside no owner message", async () => {
    render(
      <AgentChat
        client={buildClient()}
        conversationId={1}
        AssistantAvatar={({ message }) => <span data-testid="assistant-avatar">{String(message.id)}</span>}
      />,
    );
    await screen.findByText("They grew.");

    expect(screen.getAllByTestId("assistant-avatar").map((avatar) => avatar.textContent)).toEqual(["12"]);
  });

  test("the indicator is mounted while the chat rests and gets the chat store and the open widget question", async () => {
    render(<AgentChat client={buildClient()} conversationId={1} ThinkingIndicator={RecordingIndicator} />);
    await screen.findByText("They grew.");

    expect(screen.getByTestId("resting-indicator")).toHaveTextContent("resting");
    const latestActivityProps = receivedActivityProps[receivedActivityProps.length - 1];
    expect(typeof latestActivityProps.chatStore.getState).toBe("function");
    expect(latestActivityProps.unansweredWidgetMessageId).toBeNull();
  });

  test("onMessageSent reports an accepted send with its text", async () => {
    const onMessageSent = vi.fn();
    const composerRef = createRef<AgentChatComposerHandle>();
    render(<AgentChat client={buildClient()} conversationId={1} composerRef={composerRef} onMessageSent={onMessageSent} />);
    await screen.findByText("They grew.");

    act(() => composerRef.current?.setComposerDraft("And last week?"));
    act(() => {
      fireEvent.click(screen.getByTestId("chat-input-send-button"));
    });

    expect(onMessageSent).toHaveBeenCalledTimes(1);
    expect(onMessageSent).toHaveBeenCalledWith("And last week?");
  });

  test("TurnTrace stands once per turn, right after the message that started it, also for a turn of the history", async () => {
    const TurnTrace = (props: AgentChatTurnTraceProps) => (
      <span data-testid="turn-trace">{`${props.conversationId}:${props.turnMessageId}:${props.phase}:${props.isCompact}`}</span>
    );
    render(
      <AgentChat
        client={buildClient()}
        conversationId={1}
        TurnTrace={TurnTrace}
        keepActivityHistoryAfterAnswer
        ActivityHistory={() => <span data-testid="activity-history" />}
      />,
    );
    await screen.findByText("They grew.");

    const traces = screen.getAllByTestId("turn-trace");
    expect(traces.map((trace) => trace.textContent)).toEqual(["1:11:done:false"]);
    // Between the owner's message and the answer.
    const ownerMessage = screen.getByText("How were my visits?");
    const answer = screen.getByText("They grew.");
    expect(ownerMessage.compareDocumentPosition(traces[0]) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(traces[0].compareDocumentPosition(answer) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    // The trace takes the place of the kept activity lines.
    expect(screen.queryByTestId("activity-history")).toBeNull();
  });

  test("the trace of the running turn is live, and a message sent behind it is marked as queued", async () => {
    const TurnTrace = (props: AgentChatTurnTraceProps) => <span data-testid="turn-trace">{`${props.turnMessageId}:${props.phase}`}</span>;
    const client = buildClient({
      runState: "RUNNING",
      furtherMessages: [
        buildMessage({ id: 13, indexInConversation: 2, role: "USER", message: "And last week?" }),
        buildMessage({ id: 14, indexInConversation: 3, role: "USER", message: "Per day, please." }),
      ],
    });
    const { unmount } = render(<AgentChat client={client} conversationId={1} TurnTrace={TurnTrace} showsQueuedMessages />);
    await screen.findByText("Per day, please.");

    expect(screen.getAllByTestId("turn-trace").map((trace) => trace.textContent)).toEqual(["11:done", "13:live"]);
    const queued = screen.getAllByTestId("trace-queued-message");
    expect(queued).toHaveLength(1);
    expect(screen.getByText("Per day, please.").compareDocumentPosition(queued[0]) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    unmount();

    // Without the option the message behind the running turn carries no mark.
    render(<AgentChat client={client} conversationId={1} TurnTrace={TurnTrace} />);
    await screen.findByText("Per day, please.");
    expect(screen.queryByTestId("trace-queued-message")).toBeNull();
    // It has started no turn either way: no trace for it.
    expect(screen.getAllByTestId("turn-trace").map((trace) => trace.textContent)).toEqual(["11:done", "13:live"]);
  });

  test("a host control in the action row sits outside the package's own icon fill", async () => {
    render(
      <AgentChat
        client={buildClient()}
        conversationId={1}
        inputActionsSlot={<button data-testid="host-gear" type="button" />}
      />,
    );
    await screen.findByText("They grew.");

    expect(screen.getByTestId("host-gear").closest('[class*="ownAction"]')).toBeNull();
    expect(screen.getByTestId("chat-input-send-button").closest('[class*="ownAction"]')).not.toBeNull();
  });
});
