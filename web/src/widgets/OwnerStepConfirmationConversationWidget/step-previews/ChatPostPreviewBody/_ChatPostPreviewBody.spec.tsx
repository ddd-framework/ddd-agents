// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../../renderer/ConversationWidgetCallbacksContext";
import { OwnerStepConfirmationConversationWidget } from "../../OwnerStepConfirmationConversationWidget";
import { findStepPreviewBody, findStepPreviewHeader, findStepPreviewRunAction } from "../step-preview-bodies";
import { ChatPostPreviewBody } from "./ChatPostPreviewBody";
import { parseChatPostPreview } from "./chat-post-preview";

/** The chat post inside the step confirmation: where it goes, the WHOLE text as plain text, the file names. */
describe("CHAT_POST preview body", () => {
  let environmentBefore: AgentsEnvironment;
  const WIDGET_ID = "owner-step-confirmation-widget";
  const TEST_ID = `${WIDGET_ID}-preview`;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({
      texts: { translate: (key, replacements) => `«${key.replace(/%(\w+)%/g, (whole, name: string) => String(replacements?.[name] ?? whole))}»` },
      useOwnerSettings: () => ({ locale: "en", dateLocale: "en-GB", timeZone: "UTC" }),
    });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const step: ConversationStepConfirmation = {
    id: 25,
    toolName: "postChatMessage",
    contentHash: "hash-1",
    targetLine: "Post into #support",
    consequenceLine: "It reaches #support.",
    targetText: null,
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
  };
  const text = "Thanks for the notes!\n\nStill open:\n1. ticket 12 <b>bold</b>\n2. ticket 13";
  const post = { channelId: "C1", channelLabel: "#support", threadId: null, connectionName: "Assistant (Slack)", provider: "SLACK", files: [], text, isTextCut: false };
  const renderBody = (data: Record<string, unknown>) =>
    render(<ChatPostPreviewBody preview={{ kind: "CHAT_POST", data }} stepConfirmation={step} testId={TEST_ID} />);

  it("is the package's body, head and button of the kind", () => {
    const preview = { kind: "CHAT_POST", data: post };
    expect(findStepPreviewBody("CHAT_POST")).toBe(ChatPostPreviewBody);
    expect(findStepPreviewRunAction(preview)).toMatchObject({ label: "Post", isDestructive: false });
    expect(findStepPreviewHeader(preview)).toMatchObject({ title: "Post into %channel%", titleReplacements: { channel: "#support" }, kicker: "Assistant (Slack)", capability: "CHAT" });
    expect(findStepPreviewHeader({ kind: "CHAT_POST", data: { ...post, threadId: "17.1" } })).toMatchObject({ title: "Reply in a thread of %channel%" });
  });

  it("shows the whole text as plain text", () => {
    renderBody(post);
    expect(screen.getByTestId(`${TEST_ID}-text`).textContent).toContain("ticket 12 <b>bold</b>");
    expect(screen.getByTestId(`${TEST_ID}-text`).textContent).toContain("2. ticket 13");
    expect(screen.getByTestId(`${TEST_ID}-text`).querySelector("b")).toBeNull();
    expect(screen.queryByTestId(`${TEST_ID}-text-cut`)).toBeNull();
  });

  it("says when the text is cut and names the files", () => {
    renderBody({ ...post, isTextCut: true, files: [{ name: "logo.png", sizeBytes: 12 }, { name: 3 }] });
    expect(screen.getByTestId(`${TEST_ID}-text-cut`)).toBeTruthy();
    expect(screen.getByTestId(`${TEST_ID}-files`).textContent).toContain("logo.png");
  });

  it("draws nothing for a preview stored before the text was part of it, and none without a channel", () => {
    const { container } = renderBody({ channelId: "C1", channelLabel: "#support", threadId: null, files: [] });
    expect(container.innerHTML).toBe("");
    expect(parseChatPostPreview({})).toBeNull();
  });

  it("stands in the step widget with its text and without the second line", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Ablage",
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
          stepConfirmations: [{ ...step, preview: { kind: "CHAT_POST", data: post } }],
        },
      ],
    });
    render(
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <OwnerStepConfirmationConversationWidget payload={JSON.stringify({ stepConfirmationId: 25, contentHash: "hash-1" })} interactive messageId={10} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );
    expect((await screen.findByTestId(`${TEST_ID}-text`)).textContent).toContain("Still open:");
    expect(screen.getByTestId(`${WIDGET_ID}-head-title`).textContent).toContain("Post into #support");
    expect(screen.queryByText("It reaches #support.")).toBeNull();
  });
});
