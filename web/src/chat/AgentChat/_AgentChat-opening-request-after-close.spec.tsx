// @vitest-environment jsdom
import { act, cleanup, render, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import type { StartConversationRequest, StartedConversation } from "../../client";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { createAgentsChatStore } from "../store/create-agents-chat-store";
import { AgentChat } from "./AgentChat";

/**
 * A chat closed while its start is on its way blocks no later start: a new opening request on the same store, handed
 * to a newly mounted chat, is sent at once. The late answer of the closed chat's start opens no conversation; the new
 * start's answer does.
 */

/** A client whose every start answers only when the test releases that start. */
const buildClientWithHeldStarts = () => {
  const client = createInMemoryAgentsConversationClient({ conversations: [] });
  const answerStart = client.startConversation.bind(client);
  const releaseStarts: Array<() => void> = [];
  const startConversation = vi
    .spyOn(client, "startConversation")
    .mockImplementation((request: StartConversationRequest): Promise<StartedConversation> => {
      const startReleased = new Promise<void>((resolve) => {
        releaseStarts.push(resolve);
      });
      return startReleased.then(() => answerStart(request));
    });
  return { client, startConversation, releaseStarts };
};

describe("AgentChat sends a new opening request after a chat closed during its start", () => {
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

  test("the second request goes out at once; only its answer opens a conversation", async () => {
    const { client, startConversation, releaseStarts } = buildClientWithHeldStarts();
    // 1. one store that outlives the chat
    const chatStore = createAgentsChatStore();
    const onNewConversation = vi.fn();

    // 2. the first request, the first chat: one start, its answer pending
    chatStore.dispatch({ type: "openingRequestSet", openingRequest: { userMessage: "First request." } });
    const firstChat = render(<AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />);
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(1));
    expect(startConversation.mock.calls[0]![0].text).toBe("First request.");

    // 3. the chat is closed while that start is pending
    firstChat.unmount();

    // 4. the second request, a new chat on the same store
    chatStore.dispatch({ type: "openingRequestSet", openingRequest: { userMessage: "Second request." } });
    render(<AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />);

    // 5. the second start is sent without waiting for the first answer
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(2));
    expect(startConversation.mock.calls[1]![0].text).toBe("Second request.");
    expect(chatStore.getState().messages?.map((message) => message.message)).toEqual(["Second request."]);

    // 6. the late first answer opens nothing; the second answer opens its conversation
    await act(async () => releaseStarts[0]!());
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(onNewConversation).not.toHaveBeenCalled();
    expect(chatStore.getState().conversation).toBeNull();
    expect(chatStore.getState().startingNewConversation).toBe(true);
    expect(chatStore.getState().error).toBeNull();

    await act(async () => releaseStarts[1]!());
    await waitFor(() => expect(onNewConversation).toHaveBeenCalledTimes(1));
    const secondConversationId = onNewConversation.mock.calls[0]![0] as number;
    expect(chatStore.getState().conversation?.id).toBe(secondConversationId);
    expect(chatStore.getState().startingNewConversation).toBe(false);
    expect(startConversation).toHaveBeenCalledTimes(2);
  });
});
