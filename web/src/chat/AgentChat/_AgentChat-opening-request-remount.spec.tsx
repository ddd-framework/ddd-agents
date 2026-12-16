// @vitest-environment jsdom
import { act, cleanup, render, waitFor } from "@testing-library/react";
import { StrictMode } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { createAgentsChatStore } from "../store/create-agents-chat-store";
import { AgentChat } from "./AgentChat";

/**
 * The host hands an opening request over before the chat mounts; the chat sends the start from its mount effect. A
 * remount while the start is on its way (React StrictMode's extra unmount and mount) keeps the start: it is sent once,
 * its answer lands and `onNewConversation` fires once. A real close drops the answer instead of opening the
 * conversation in a closed window.
 */

/** A client whose start answers only when the test releases it. */
const buildClientWithHeldStart = () => {
  const client = createInMemoryAgentsConversationClient({ conversations: [] });
  const answerStart = client.startConversation.bind(client);
  let releaseStart: () => void = () => undefined;
  const startReleased = new Promise<void>((resolve) => {
    releaseStart = resolve;
  });
  const startConversation = vi.spyOn(client, "startConversation").mockImplementation(async (request) => {
    await startReleased;
    return answerStart(request);
  });
  return { client, startConversation, releaseStart };
};

const buildChatStoreWithOpeningRequest = () => {
  const chatStore = createAgentsChatStore();
  chatStore.dispatch({ type: "openingRequestSet", openingRequest: { userMessage: "Summarise my week." } });
  return chatStore;
};

describe("AgentChat keeps a start on its way across a remount", () => {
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

  test("under StrictMode the opening request starts once and its answer opens the conversation", async () => {
    const { client, startConversation, releaseStart } = buildClientWithHeldStart();
    const chatStore = buildChatStoreWithOpeningRequest();
    const onNewConversation = vi.fn();
    render(
      <StrictMode>
        <AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />
      </StrictMode>,
    );
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(1));
    expect(chatStore.getState().startingNewConversation).toBe(true);

    await act(async () => releaseStart());

    await waitFor(() => expect(onNewConversation).toHaveBeenCalledTimes(1));
    const startedConversationId = onNewConversation.mock.calls[0]![0] as number;
    expect(chatStore.getState().conversation?.id).toBe(startedConversationId);
    expect(chatStore.getState().startingNewConversation).toBe(false);
    expect(startConversation).toHaveBeenCalledTimes(1);
  });

  test("mount, unmount, mount again while the start is in flight: the answer lands, onNewConversation fires once", async () => {
    const { client, startConversation, releaseStart } = buildClientWithHeldStart();
    const chatStore = buildChatStoreWithOpeningRequest();
    const onNewConversation = vi.fn();
    const firstMount = render(
      <AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />,
    );
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(1));
    firstMount.unmount();
    expect(chatStore.getState().pendingStartToken).not.toBeNull();
    expect(chatStore.getState().messages?.[0]?.message).toBe("Summarise my week.");

    render(<AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />);
    expect(chatStore.getState().startingNewConversation).toBe(true);

    await act(async () => releaseStart());

    await waitFor(() => expect(onNewConversation).toHaveBeenCalledTimes(1));
    expect(chatStore.getState().conversation?.id).toBe(onNewConversation.mock.calls[0]![0]);
    expect(startConversation).toHaveBeenCalledTimes(1);
  });

  test("a real close during the start drops its answer: no conversation in the closed chat, a cold chat next time", async () => {
    const { client, startConversation, releaseStart } = buildClientWithHeldStart();
    const chatStore = buildChatStoreWithOpeningRequest();
    const onNewConversation = vi.fn();
    const mounted = render(<AgentChat chatStore={chatStore} client={client} onNewConversation={onNewConversation} />);
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(1));
    mounted.unmount();

    await act(async () => releaseStart());
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 0));
    });

    expect(onNewConversation).not.toHaveBeenCalled();
    const state = chatStore.getState();
    expect(state.conversation).toBeNull();
    expect(state.messages).toBeNull();
    expect(state.startingNewConversation).toBe(false);
    expect(state.pendingStartToken).toBeNull();
    expect(state.error).toBeNull();
  });
});
