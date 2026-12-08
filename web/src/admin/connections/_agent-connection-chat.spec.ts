import { describe, expect, it } from "vitest";
import {
  agentConnectionChatCooldownEndOf,
  agentConnectionChatCountsByChannel,
  agentConnectionChatFilterChoicesOf,
  agentConnectionChatInitialsOf,
  agentConnectionChatModelLabelOf,
  agentConnectionChatSilentReadsOf,
  agentConnectionChatToolCountsOf,
  buildAgentConnectionChatTimeline,
  buildAgentConnectionChatTranscript,
  filterAgentConnectionChatConversations,
  isAgentConnectionChatAgentMessage,
  isAgentConnectionChatMessageShown,
  safeAgentConnectionChatHref,
  AGENT_CONNECTION_CHAT_MARKER_LABEL,
  AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL,
} from "./agent-connection-chat";
import type { AgentConnectionChatConversationSummary, AgentConnectionChatMessage, AgentConnectionChatTurnTrace } from "./agent-connections-types";

const summary = (further: Partial<AgentConnectionChatConversationSummary>): AgentConnectionChatConversationSummary => ({
  agentConnectionThreadId: 1,
  aiConversationId: 100,
  channelId: "C1",
  channelLabel: "#support",
  scope: "CHANNEL",
  state: "RUNNING",
  ...further,
});

describe("the chat conversation helpers", () => {
  it("names models, people and links", () => {
    expect(agentConnectionChatModelLabelOf("OPENAI.GPT6_LUNA")).toBe("GPT6 LUNA");
    expect(agentConnectionChatModelLabelOf("OPENAI.GPT6_LUNA", () => "GPT-6 Luna")).toBe("GPT-6 Luna");
    expect(agentConnectionChatModelLabelOf(null)).toBeNull();
    expect(agentConnectionChatInitialsOf("Jana Kraus")).toBe("JK");
    expect(agentConnectionChatInitialsOf("marius")).toBe("MA");
    expect(agentConnectionChatInitialsOf(null)).toBe("?");
    expect(safeAgentConnectionChatHref("https://team.slack.com/archives/C1/p1")).toBe("https://team.slack.com/archives/C1/p1");
    expect(safeAgentConnectionChatHref("javascript:alert(1)")).toBeNull();
  });

  it("ends a WATCH channel conversation a cooldown after the agent's last activity, never a thread or an ALWAYS channel", () => {
    const running = summary({ lastAgentActivityAt: "2026-12-08 14:00:00" });
    expect(agentConnectionChatCooldownEndOf(running, null, 60)?.toISOString()).toBe("2026-12-08T15:00:00.000Z");
    expect(agentConnectionChatCooldownEndOf({ ...running, scope: "THREAD" }, null, 60)).toBeNull();
    expect(agentConnectionChatCooldownEndOf(running, { behaviour: "ALWAYS" }, 60)).toBeNull();
    expect(agentConnectionChatCooldownEndOf({ ...running, state: "ENDED" }, null, 60)).toBeNull();
  });

  it("counts per channel, searches and offers the people and models of the loaded conversations", () => {
    const list = [
      summary({ agentConnectionThreadId: 1, accountId: 4, authorName: "Jana", aiModelName: "OPENAI.GPT6_LUNA", title: "BARMER numbers" }),
      summary({ agentConnectionThreadId: 2, scope: "THREAD", state: "ENDED", accountId: 5, authorName: "Tim", aiModelName: "ANTHROPIC.OPUS" }),
      summary({ agentConnectionThreadId: 3, channelId: "D1", scope: "DIRECT", accountId: 4, authorName: "Jana" }),
    ];
    expect(agentConnectionChatCountsByChannel(list).get("C1")).toEqual({ total: 1, running: 1, threads: 1 });
    expect(agentConnectionChatCountsByChannel(list).has("D1")).toBe(false);
    expect(filterAgentConnectionChatConversations(list, "barmer").map((entry) => entry.agentConnectionThreadId)).toEqual([1]);
    expect(filterAgentConnectionChatConversations(list, "tim").map((entry) => entry.agentConnectionThreadId)).toEqual([2]);
    const choices = agentConnectionChatFilterChoicesOf(list);
    expect(choices.people).toEqual([
      { value: "4", label: "Jana" },
      { value: "5", label: "Tim" },
    ]);
    expect(choices.models.map((choice) => choice.label)).toEqual(["GPT6 LUNA", "OPUS"]);
  });

  it("draws today's timeline: the running conversation up to now and its cooldown after it", () => {
    const now = new Date(2026, 11, 8, 14, 30);
    const opened = new Date(2026, 11, 8, 14, 2);
    const iso = (date: Date) => date.toISOString().replace("T", " ").slice(0, 19);
    const timeline = buildAgentConnectionChatTimeline([summary({ openedAt: iso(opened), lastAgentActivityAt: iso(new Date(2026, 11, 8, 14, 20)) })], () => new Date(2026, 11, 8, 15, 20), now);
    expect(timeline?.segments.map((segment) => segment.kind)).toEqual(["running", "cooldown"]);
    expect(timeline?.end.getHours()).toBe(16);
    expect(timeline!.end.getTime() - timeline!.start.getTime()).toBeGreaterThanOrEqual(4 * 3_600_000);
    expect(buildAgentConnectionChatTimeline([summary({ scope: "THREAD", openedAt: iso(opened) })], () => null, now)).toBeNull();
  });
});

describe("the transcript of a chat conversation", () => {
  const messages: AgentConnectionChatMessage[] = [
    { id: 1, authorName: "Jana", marker: "MENTION", decidedBy: "MENTION", triggersTurn: true, conversationMessageIndex: 0, text: "@bot numbers?" },
    { id: 2, marker: "AGENT_POST", text: "184 new riders." },
    { id: 3, authorName: "Tim", marker: "READ_SILENT", decidedBy: "CLASSIFIER", addressedProbability: 0.04, conversationMessageIndex: 6, text: "nice" },
    { id: 4, authorName: "Tim", marker: "FILE_TAKEN", files: { elements: [{ fileId: "F1", name: "clicks.png", declaredContentType: "image/png" }] } },
    { id: 5, authorName: "Marius", marker: "MENTION", decidedBy: "MENTION", triggersTurn: true, conversationMessageIndex: 9, text: "switch to Opus" },
    { id: 6, marker: "AGENT_POST", text: "On Opus now." },
  ];
  const turns: AgentConnectionChatTurnTrace[] = [
    { ownerMessageIndex: 0, trigger: "MENTION", aiModelNames: ["OPENAI.GPT6_LUNA"], toolNames: ["findWorlds", "accountStatistics", "accountStatistics"] },
    { ownerMessageIndex: 9, trigger: "MENTION", aiModelNames: ["OPENAI.GPT6_LUNA", "ANTHROPIC.OPUS"], toolNames: ["switchConversationModel"] },
  ];
  const entries = buildAgentConnectionChatTranscript(messages, turns);

  it("gives every trigger its turn and every post the turn it answered; silent reads have none", () => {
    expect(entries.map((entry) => entry.turn?.ownerMessageIndex ?? null)).toEqual([0, 0, null, null, 9, 9]);
  });

  it("marks the model switch of a turn and lists the silent reads and the tools of a turn", () => {
    expect(entries[4].modelSwitch).toEqual({ from: "OPENAI.GPT6_LUNA", to: "ANTHROPIC.OPUS" });
    expect(entries[0].modelSwitch).toBeNull();
    expect(agentConnectionChatSilentReadsOf(entries, turns[0]).map((message) => message.id)).toEqual([3, 4]);
    expect(agentConnectionChatToolCountsOf(turns[0])).toEqual([
      { name: "findWorlds", count: 1 },
      { name: "accountStatistics", count: 2 },
    ]);
  });

  it("filters the transcript", () => {
    expect(messages.filter((message) => isAgentConnectionChatMessageShown(message, "answers")).map((message) => message.id)).toEqual([1, 2, 5, 6]);
    expect(messages.filter((message) => isAgentConnectionChatMessageShown(message, "silent")).map((message) => message.id)).toEqual([3, 4]);
    expect(messages.filter((message) => isAgentConnectionChatMessageShown(message, "files")).map((message) => message.id)).toEqual([4]);
  });
});

describe("the approval of a step in the chat", () => {
  it("shows the card as the agent's message and names how a step was answered", () => {
    expect(isAgentConnectionChatAgentMessage({ marker: "STEP_CARD" })).toBe(true);
    expect(isAgentConnectionChatAgentMessage({ marker: "AGENT_POST" })).toBe(true);
    expect(isAgentConnectionChatAgentMessage({ marker: "STEP_APPROVED" })).toBe(false);
    expect(AGENT_CONNECTION_CHAT_MARKER_LABEL.STEP_APPROVED).toContain("%via%");
    expect(AGENT_CONNECTION_CHAT_MARKER_LABEL.STEP_CANCELLED).toContain("%via%");
    expect(Object.keys(AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL)).toEqual(["BUTTON", "TEXT"]);
  });
});
