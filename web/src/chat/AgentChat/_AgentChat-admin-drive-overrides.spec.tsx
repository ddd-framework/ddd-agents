// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { createRef } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import type { AgentChatComposerHandle } from "../controller/AgentChatController";
import { resetAgentAdminSettings, updateAgentAdminSettings } from "../parts/agent-admin-settings";
import { AgentChat } from "./AgentChat";

/** The chat's own drive request carries the admin settings of the side pane, and nothing while every row inherits. */

const buildClient = () => {
  const client = createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: {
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
        },
        messages: [],
      },
    ],
  });
  const postMessage = vi.spyOn(client, "postMessage");
  return { client, postMessage };
};

const sendDraft = async (text: string) => {
  const composerRef = createRef<AgentChatComposerHandle>();
  const { client, postMessage } = buildClient();
  render(<AgentChat client={client} conversationId={1} composerRef={composerRef} />);
  await waitFor(() => expect(composerRef.current).not.toBeNull());
  act(() => composerRef.current?.setComposerDraft(text));
  fireEvent.click(screen.getByTestId("chat-input-send-button"));
  await waitFor(() => expect(postMessage).toHaveBeenCalled());
  return postMessage.mock.calls[0]![1];
};

describe("AgentChat drives with the admin settings", () => {
  let appEnvironment: AgentsEnvironment;
  beforeEach(() => {
    appEnvironment = getAgentsEnvironment();
    setAgentsEnvironment({});
    Element.prototype.scrollIntoView ??= vi.fn();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(appEnvironment);
    resetAgentAdminSettings();
  });

  test("a posted message carries the active overrides", async () => {
    updateAgentAdminSettings({ modelName: "PROVIDER.ADMIN", decisionModelReplyLanguage: "off", showTokens: false });
    const message = await sendDraft("Compare with last month");
    expect(message.text).toBe("Compare with last month");
    expect(message.adminDriveOverrides).toEqual({ aiModelName: "PROVIDER.ADMIN", decisionModelReplyLanguage: "off" });
  });

  test("a posted message carries no overrides while every row inherits", async () => {
    const message = await sendDraft("Hello");
    expect(message.adminDriveOverrides).toBeUndefined();
  });
});
