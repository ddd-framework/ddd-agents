// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { createRef } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import type { AgentChatComposerHandle } from "../controller/AgentChatController";
import { AgentChat } from "./AgentChat";

/** A conversation the chat starts carries the goals of the host's goals control, read when the first send starts it. */

const startWithDraft = async (readOptimisationGoalsForStart?: () => ["SPEED", "COST"] | undefined) => {
  const client = createInMemoryAgentsConversationClient({ conversations: [] });
  const startConversation = vi.spyOn(client, "startConversation");
  const composerRef = createRef<AgentChatComposerHandle>();
  render(
    <AgentChat
      client={client}
      composerRef={composerRef}
      startOptimisationGoalsSource={readOptimisationGoalsForStart ? { readOptimisationGoalsForStart } : undefined}
    />,
  );
  await waitFor(() => expect(composerRef.current).not.toBeNull());
  act(() => composerRef.current?.setComposerDraft("Make three cards"));
  fireEvent.click(screen.getByTestId("chat-input-send-button"));
  await waitFor(() => expect(startConversation).toHaveBeenCalled());
  return startConversation.mock.calls[0]![0];
};

describe("AgentChat starts a conversation under the host's goals", () => {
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

  test("the start carries the goals the source reads at send time", async () => {
    const start = await startWithDraft(() => ["SPEED", "COST"]);
    expect(start.text).toBe("Make three cards");
    expect(start.optimisationGoals).toEqual(["SPEED", "COST"]);
  });

  test("without a source the start carries no goals", async () => {
    const start = await startWithDraft();
    expect(start.optimisationGoals).toBeUndefined();
  });
});
