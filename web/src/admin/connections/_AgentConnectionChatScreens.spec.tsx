import { ConfirmContext, type ConfirmOptions } from "@mgamadeus/ddd-admin-ui/logic";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentConnectionsApi } from "./agent-connections-api";
import type { AgentConnectionChatConversationResponse, AgentConnectionChatConversationsArg, AgentConnectionChatConversationsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionsPanel } from "./AgentConnectionsPanel";

const confirm = vi.fn(async (_options: ConfirmOptions) => true);

const withProviders = (node: ReactNode) => (
  <TooltipProvider>
    <ConfirmContext.Provider value={confirm}>{node}</ConfirmContext.Provider>
  </TooltipProvider>
);

const slackBot: AgentConnectionSummary = {
  connectionId: 9,
  name: "helper",
  provider: "SLACK",
  externalAddress: "Team",
  ownership: "AGENT_OWNED",
  ownerAccountId: null,
  visibility: "AGENT_SPACE",
  status: "CONNECTED",
  levels: "CHAT=READ (read)",
};

const conversations: AgentConnectionChatConversationsResponse = {
  conversations: {
    elements: [
      { agentConnectionThreadId: 6, aiConversationId: 301, channelId: "C1", channelLabel: "#support", scope: "CHANNEL", state: "LASTING", accountId: 7, authorName: "Jana Kraus", title: "Who fetches coffee?", aiModelName: "OPENAI.GPT6_LUNA", openedAt: "2026-12-08 01:07:50", lastInboundAt: "2026-12-08 01:08:48", messagesRead: 2, answersPosted: 1 },
      { agentConnectionThreadId: 2, aiConversationId: 297, channelId: "C1", channelLabel: "#support", scope: "THREAD", state: "ENDED", accountId: 8, authorName: "Tim", title: "How many campaigns run?", aiModelName: "OPENAI.GPT6_SOL", openedAt: "2026-12-07 23:56:02", endedAt: "2026-12-08 00:30:00", messagesRead: 13, answersPosted: 12, filesTaken: 2 },
    ],
  },
  metrics: { running: 1, today: 2, answersToday: 14, silentlyReadToday: 3, correctionsToday: 1, costTodayInUSD: 1.04 },
};

const conversation: AgentConnectionChatConversationResponse = {
  conversation: conversations.conversations && "elements" in conversations.conversations ? conversations.conversations.elements![1] : (undefined as never),
  messages: {
    elements: [
      { id: 1, authorName: "Tim", marker: "MENTION", decidedBy: "MENTION", triggersTurn: true, conversationMessageIndex: 0, text: "@helper how many campaigns run?", postedAt: "2026-12-07 23:55:50", permalink: "https://team.slack.com/archives/C1/p1" },
      { id: 2, marker: "AGENT_POST", text: "11 campaigns run right now.", postedAt: "2026-12-07 23:56:21" },
      { id: 3, authorName: "Tim", marker: "READ_SILENT", decidedBy: "CLASSIFIER", addressedProbability: 0.04, text: "Jana, will you call BARMER?", postedAt: "2026-12-07 23:57:59" },
      { id: 4, authorName: "Tim", marker: "CORRECTION", decidedBy: "CLASSIFIER", addressedProbability: 0.31, triggersTurn: true, conversationMessageIndex: 13, text: "that was not for you", postedAt: "2026-12-07 23:58:50" },
    ],
  },
  turns: {
    elements: [
      { ownerMessageIndex: 0, trigger: "MENTION", decidedBy: "MENTION", rightsAccountId: 8, aiModelNames: ["OPENAI.GPT6_LUNA"], toolNames: ["findCampaigns", "load_skills", "load_skills"], durationSeconds: 14, costInUSD: 0.0075, permalink: "https://team.slack.com/archives/C1/p1" },
      { ownerMessageIndex: 13, trigger: "CORRECTION", decidedBy: "CLASSIFIER", addressedProbability: 0.31, rightsAccountId: 8, aiModelNames: ["OPENAI.GPT6_LUNA"], toolNames: [], durationSeconds: 2, costInUSD: 0.0036 },
    ],
  },
};

const renderPanel = (
  chatConversations = vi.fn((_arg: AgentConnectionChatConversationsArg) => conversations),
  { chatConversation = conversation, renderRoundTrace }: { chatConversation?: AgentConnectionChatConversationResponse; renderRoundTrace?: (args: { aiConversationId: number; turnNumber: number }) => ReactNode } = {},
) =>
  render(
    withProviders(
      <AgentConnectionsPanel
        accountId={7}
        texts={{ agentName: "Ada" }}
        buildConversationHref={(aiConversationId) => `/agent/conversations/${aiConversationId}`}
        renderRoundTrace={renderRoundTrace}
        selectedSlackConnectionId={9}
        slackTab="conversations"
        api={createStaticAgentConnectionsApi({
          list: () => ({ connections: [slackBot], connectableProviders: ["SLACK"], mayManageSystemConnections: true, shareableAgentSpaceIds: [5] }),
          detail: () => ({ connection: slackBot, addresses: { elements: [{ id: 301, externalAddress: "C1", displayName: "#support", behaviour: "ALWAYS", postingUse: "NONE", audience: "INTERNAL" }] } }),
          slackChannels: () => ({ channels: { elements: [{ channelId: "C1", name: "support", memberCount: 4, botIsMember: true, addressId: 301 }] }, workspaceRead: { status: "READ" }, botName: "helper" }),
          chatConversations: chatConversations,
          chatChannelConversations: () => conversations,
          chatConversation: () => chatConversation,
        })}
      />,
    ),
  );

describe("the Slack conversations", () => {
  it("says in words that the database changes are missing, with the server's note only as a tooltip", () => {
    const note = "The chat conversations need the database changes of this version: missing table AgentConnectionThreadMessages";
    renderPanel(vi.fn((_arg: AgentConnectionChatConversationsArg) => ({ ...conversations, conversations: { elements: [] }, schemaMissingNote: note })));
    expect(screen.getByText("The conversations need the database changes of this version")).toBeTruthy();
    expect(screen.queryByText(note)).toBeNull();
    expect(screen.getByText("Until the database changes are applied, no conversation is shown here.").getAttribute("title")).toBe(note);
  });

  it("lists every conversation with its head numbers and asks the server for the filters", () => {
    const chatConversations = vi.fn((_arg: AgentConnectionChatConversationsArg) => conversations);
    renderPanel(chatConversations);
    const tab = within(screen.getByTestId("agent-connection-chat-conversations-tab"));
    const table = within(screen.getByTestId("agent-connection-chat-conversations"));
    expect(table.getByText("Who fetches coffee?")).toBeTruthy();
    expect(table.getByText("How many campaigns run?")).toBeTruthy();
    // below md the same conversations as cards
    expect(within(screen.getByTestId("agent-connection-chat-conversation-cards")).getByText("Who fetches coffee?")).toBeTruthy();
    expect(tab.getByText("14")).toBeTruthy();
    expect(table.getByText("one conversation for the channel")).toBeTruthy();
    expect(table.getByText("2 files", { exact: false })).toBeTruthy();
    expect(chatConversations.mock.calls.some(([arg]) => arg.limit === 200 && typeof arg.from === "string")).toBe(true);
  });

  it("opens one conversation with a mark per message and the trace of the selected message", () => {
    renderPanel();
    fireEvent.click(within(screen.getByTestId("agent-connection-chat-conversations")).getByText("How many campaigns run?"));
    const view = within(screen.getByTestId("agent-connection-chat-conversation"));
    expect(view.getByText("@ mention")).toBeTruthy();
    expect(view.getByText("read along · silent")).toBeTruthy();
    expect(view.getByText("correction")).toBeTruthy();
    expect(view.getByText("rights of Tim · GPT6 LUNA")).toBeTruthy();

    // the newest trigger (the correction) is selected; picking the mention shows its tools and silent reads
    fireEvent.click(view.getByText("@helper how many campaigns run?"));
    const trace = within(screen.getByTestId("agent-connection-chat-trace"));
    expect(trace.getByText("findCampaigns")).toBeTruthy();
    expect(trace.getByText("×2")).toBeTruthy();
    expect(trace.getAllByText("Tim", { exact: false }).length).toBeGreaterThan(0);
    expect(trace.getByRole("link", { name: /Whole run/ }).getAttribute("href")).toBe("/agent/conversations/297");
    expect(trace.getByRole("link", { name: /Message in Slack/ }).getAttribute("href")).toBe("https://team.slack.com/archives/C1/p1");

    // the silent message has no turn
    fireEvent.click(view.getByText("Jana, will you call BARMER?"));
    expect(within(screen.getByTestId("agent-connection-chat-trace")).getByText("No turn ran: Ada read the message and stayed silent.")).toBeTruthy();

    // the transcript filter
    fireEvent.click(view.getByRole("radio", { name: "Corrections" }));
    expect(view.queryByText("11 campaigns run right now.")).toBeNull();
    expect(view.getByText("that was not for you")).toBeTruthy();
  });
});

describe("the Slack conversation and its analysis", () => {
  const withRounds: AgentConnectionChatConversationResponse = {
    ...conversation,
    conversation: { ...conversation.conversation, state: "RUNNING", endedAt: null },
    turns: {
      elements: [
        { ownerMessageIndex: 0, trigger: "MENTION", decidedBy: "MENTION", rightsAccountId: 8, aiModelNames: ["OPENAI.GPT6_LUNA"], toolNames: ["findCampaigns"], durationSeconds: 14, costInUSD: 0.0075, turnNumber: 1 },
        { ownerMessageIndex: 13, trigger: "CORRECTION", decidedBy: "CLASSIFIER", rightsAccountId: 8, aiModelNames: ["OPENAI.GPT6_LUNA"], toolNames: [], durationSeconds: 2, costInUSD: 0.0036, turnNumber: 2 },
      ],
    },
    link: null,
    isLinkHidden: true,
    watchedUntil: "2026-12-08T00:40:00+00:00",
    peerConversations: { elements: [{ agentConnectionThreadId: 12, aiConversationId: 330, channelId: "C1", scope: "THREAD", state: "RUNNING", authorName: "Jana Kraus" }] },
  };

  it("follows a round with the analysis' round block, links each answer to its round and names the others of the thread", async () => {
    const renderRoundTrace = vi.fn(({ turnNumber }: { aiConversationId: number; turnNumber: number }) => <p>round block {turnNumber}</p>);
    renderPanel(undefined, { chatConversation: withRounds, renderRoundTrace });
    fireEvent.click(within(screen.getByTestId("agent-connection-chat-conversations")).getByText("How many campaigns run?"));
    const view = within(screen.getByTestId("agent-connection-chat-conversation"));
    // a picked message shows its round as the analysis does; the raw trace with tool names is not shown
    fireEvent.click(view.getByText("that was not for you"));
    expect(within(await screen.findByTestId("agent-connection-chat-round")).getByText("round block 2")).toBeTruthy();
    expect(screen.queryByTestId("agent-connection-chat-trace")).toBeNull();
    // under the answer of round 1: follow it here, or open it in the analysis
    const roundLinks = within(view.getByTestId("agent-connection-chat-round-links"));
    expect(roundLinks.getByRole("link", { name: /Round 1 in the analysis/ }).getAttribute("href")).toBe("/agent/conversations/297?round=1");
    fireEvent.click(roundLinks.getByText("Follow round 1"));
    expect(within(screen.getByTestId("agent-connection-chat-round")).getByText("round block 1")).toBeTruthy();
    expect(renderRoundTrace).toHaveBeenCalledWith({ aiConversationId: 297, turnNumber: 1 });
    // the head: analysis, the locked Slack link of a reader who is not in the channel, the watch
    expect(view.getByTestId("agent-connection-chat-analysis").getAttribute("href")).toBe("/agent/conversations/297");
    expect(view.getByTestId("agent-connection-chat-slack-locked")).toBeTruthy();
    expect(view.getByTestId("agent-connection-chat-watch").textContent).toContain("Thread watched until");
    // another person of the same thread: a conversation of their own
    expect(within(view.getByTestId("agent-connection-chat-peers")).getByText("Jana")).toBeTruthy();
  });

  it("keeps the facts of the turn where the host binds no round block", async () => {
    renderPanel(undefined, { chatConversation: withRounds });
    fireEvent.click(within(screen.getByTestId("agent-connection-chat-conversations")).getByText("How many campaigns run?"));
    fireEvent.click(within(screen.getByTestId("agent-connection-chat-conversation")).getByText("that was not for you"));
    expect(await screen.findByTestId("agent-connection-chat-trace")).toBeTruthy();
    expect(screen.queryByTestId("agent-connection-chat-round")).toBeNull();
  });
});
