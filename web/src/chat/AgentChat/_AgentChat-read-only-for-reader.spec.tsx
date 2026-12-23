// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import {
  createInMemoryAgentsConversationClient,
  type InMemoryAgentsConversationClient,
} from "../../client/testing/createInMemoryAgentsConversationClient";
import type { AgentsConversation, AgentsConversationMessage } from "../../contract/conversation";
import { AgentsProvider } from "../../provider/AgentsProvider";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { AgentChat } from "./AgentChat";

/**
 * A conversation the signed-in person may only read (a colleague's conversation in a space both can see; the server
 * answers every write with 404): the chat writes nothing. The newest widget renders as in a closed conversation, the
 * error card offers no retry, the composer gives way to the read-only note (or the host's slot), and no click reaches
 * the client. The read's `isWritableByReader === false` is the default of the prop; without it the chat stays as it was.
 */

const QUICK_REPLIES_FENCE = [
  "```widget",
  JSON.stringify({ type: "QuickReplies", question: "Next?", options: ["Show the top keywords", "Compare months"] }),
  "```",
].join("\n");

const QUICK_REPLY_OPTION = "quick-replies-widget-option-Show the top keywords";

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

const buildConversation = (fields: Partial<AgentsConversation> = {}): AgentsConversation => ({
  id: 1,
  agentSpaceKey: 7,
  runState: "IDLE",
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
  ...fields,
});

const buildClientWithQuestion = (conversationFields: Partial<AgentsConversation> = {}): InMemoryAgentsConversationClient =>
  createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: buildConversation(conversationFields),
        messages: [
          buildMessage({ id: 11, indexInConversation: 0, role: "USER", message: "How were my visits?" }),
          buildMessage({ id: 12, indexInConversation: 1, role: "ASSISTANT", message: `Your **search visits** grew.\n\n${QUICK_REPLIES_FENCE}` }),
        ],
      },
    ],
  });

/** A failed run whose owner message waits unanswered: the error card offers a retry to whoever may write. */
const buildClientWithFailedRun = (conversationFields: Partial<AgentsConversation> = {}): InMemoryAgentsConversationClient =>
  createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: buildConversation({ runState: "FAILED", ...conversationFields }),
        messages: [buildMessage({ id: 11, indexInConversation: 0, role: "USER", message: "How were my visits?" })],
      },
    ],
  });

const countWrites = (client: InMemoryAgentsConversationClient): number =>
  client.readRequestCount("postMessage") + client.readRequestCount("injectSignal") + client.readRequestCount("retryConversation");

describe("AgentChat on a conversation the reader may only read", () => {
  let appEnvironment: AgentsEnvironment;

  beforeEach(() => {
    appEnvironment = getAgentsEnvironment();
    setAgentsEnvironment({});
    Element.prototype.scrollIntoView ??= vi.fn();
  });

  afterEach(() => {
    cleanup();
    setAgentsEnvironment(appEnvironment);
  });

  test("default unchanged: without the flag the newest question is interactive and the composer is there", async () => {
    const client = buildClientWithQuestion();
    render(
      <AgentsProvider client={client}>
        <AgentChat conversationId={1} agentSpaceKey={7} />
      </AgentsProvider>,
    );

    const quickReply = (await screen.findByTestId(QUICK_REPLY_OPTION)) as HTMLButtonElement;
    expect(quickReply.disabled).toBe(false);
    expect(screen.getByTestId("chat-input-textarea")).toBeTruthy();
    expect(screen.queryByTestId("agent-chat-read-only-bar")).toBeNull();
  });

  test("the read's isWritableByReader false: widgets not interactive, the read-only note in place of the composer, a click writes nothing", async () => {
    const client = buildClientWithQuestion({ isWritableByReader: false });
    render(
      <AgentsProvider client={client}>
        <AgentChat conversationId={1} agentSpaceKey={7} />
      </AgentsProvider>,
    );

    const readOnlyBar = await screen.findByTestId("agent-chat-read-only-bar");
    expect(readOnlyBar.textContent).toContain("You can read this conversation, but not write in it.");
    expect(screen.queryByTestId("chat-input-textarea")).toBeNull();
    const quickReply = (await screen.findByTestId(QUICK_REPLY_OPTION)) as HTMLButtonElement;
    expect(quickReply.disabled).toBe(true);
    await act(async () => {
      fireEvent.click(quickReply);
    });
    expect(countWrites(client)).toBe(0);
  });

  test("the prop wins over the read: true on a writable conversation, false on one the read calls read-only", async () => {
    const readOnlyClient = buildClientWithQuestion();
    const { unmount } = render(
      <AgentsProvider client={readOnlyClient}>
        <AgentChat conversationId={1} agentSpaceKey={7} isReadOnlyForReader />
      </AgentsProvider>,
    );
    await screen.findByTestId("agent-chat-read-only-bar");
    expect(((await screen.findByTestId(QUICK_REPLY_OPTION)) as HTMLButtonElement).disabled).toBe(true);
    unmount();

    const writableClient = buildClientWithQuestion({ isWritableByReader: false });
    render(
      <AgentsProvider client={writableClient}>
        <AgentChat conversationId={1} agentSpaceKey={7} isReadOnlyForReader={false} />
      </AgentsProvider>,
    );
    expect(((await screen.findByTestId(QUICK_REPLY_OPTION)) as HTMLButtonElement).disabled).toBe(false);
    expect(screen.getByTestId("chat-input-textarea")).toBeTruthy();
    expect(screen.queryByTestId("agent-chat-read-only-bar")).toBeNull();
  });

  test("the host's inputReplacementSlot stands in place of the read-only note", async () => {
    const client = buildClientWithQuestion({ isWritableByReader: false });
    render(
      <AgentsProvider client={client}>
        <AgentChat conversationId={1} agentSpaceKey={7} inputReplacementSlot={<div data-testid="host-read-only-slot">Ann's conversation</div>} />
      </AgentsProvider>,
    );

    await screen.findByTestId("host-read-only-slot");
    await screen.findByTestId(QUICK_REPLY_OPTION);
    expect(screen.queryByTestId("agent-chat-read-only-bar")).toBeNull();
    expect(screen.queryByTestId("chat-input-textarea")).toBeNull();
  });

  test("the error card of a failed run offers no retry to a reader, and the retry to whoever may write", async () => {
    const readOnlyClient = buildClientWithFailedRun({ isWritableByReader: false });
    const { unmount } = render(
      <AgentsProvider client={readOnlyClient}>
        <AgentChat conversationId={1} agentSpaceKey={7} />
      </AgentsProvider>,
    );
    await screen.findByText("Something went wrong");
    expect(screen.queryByRole("button", { name: "Retry" })).toBeNull();
    unmount();

    const writableClient = buildClientWithFailedRun();
    render(
      <AgentsProvider client={writableClient}>
        <AgentChat conversationId={1} agentSpaceKey={7} />
      </AgentsProvider>,
    );
    await waitFor(() => expect(screen.getByRole("button", { name: "Retry" })).toBeTruthy());
  });
});
