import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { agentSlackPageParametersOf, buildAgentSlackPageQuery, readAgentSlackPageLocation } from "../connections/AgentSlackScreen";
import { agentConnectionSlackChannelHref } from "../connections/agent-connection-chat";
import { AgentChatPlaceChip, buildAgentInspectRoundHref, ChatRoundLinks, describeChatWatch, readAgentInspectRound } from "./chat-links";

const t = (key: string, options?: { replacements?: Record<string, string | number> }) =>
  Object.entries(options?.replacements ?? {}).reduce((text, [name, value]) => text.replace(`%${name}%`, String(value)), key);

describe("the links between a Slack conversation and its analysis", () => {
  it("opens the analysis at a round and reads the round back", () => {
    expect(buildAgentInspectRoundHref("/agent/conversations/19", 2)).toBe("/agent/conversations/19?round=2");
    expect(buildAgentInspectRoundHref("/agent/conversations/19?tab=files", 3)).toBe("/agent/conversations/19?tab=files&round=3");
    expect(buildAgentInspectRoundHref("/agent/conversations/19", null)).toBe("/agent/conversations/19");
    expect(buildAgentInspectRoundHref(null, 2)).toBeNull();
    expect(readAgentInspectRound("4")).toBe(4);
    expect(readAgentInspectRound("0")).toBeNull();
    expect(readAgentInspectRound("x")).toBeNull();
  });

  it("keeps the Slack page's place in its address, round included", () => {
    const location = readAgentSlackPageLocation(new URLSearchParams("conversation=6&round=2&tab=log"));
    expect(location).toEqual({ tab: "log", chatView: { kind: "conversation", conversationId: 6, turnNumber: 2 } });
    expect(buildAgentSlackPageQuery(location)).toBe("conversation=6&round=2");
    expect(agentSlackPageParametersOf({ tab: "channels", chatView: null })).toEqual({ tab: "channels", channel: null, conversation: null, round: null });
    expect(readAgentSlackPageLocation(new URLSearchParams("tab=overview&channel=C1"))).toEqual({ tab: null, chatView: { kind: "channel", channelId: "C1" } });
  });

  it("opens a channel in its own workspace, never through app_redirect", () => {
    expect(agentConnectionSlackChannelHref("https://team-one.slack.com/", "C0123")).toBe("https://team-one.slack.com/archives/C0123");
    expect(agentConnectionSlackChannelHref(null, "C0123")).toBeNull();
    expect(agentConnectionSlackChannelHref("https://evil.example.com/", "C0123")).toBeNull();
  });

  it("names the watch of a thread and its end", () => {
    const thread = { state: "RUNNING", scope: "THREAD", watchedUntil: "2026-12-09T15:12:00Z", endedAt: null };
    expect(describeChatWatch(thread, "en-GB", t)).toMatch(/^Thread watched until \d{2}:\d{2}$/);
    expect(describeChatWatch({ ...thread, scope: "CHANNEL" }, "en-GB", t)).toMatch(/^Channel watched until/);
    expect(describeChatWatch({ ...thread, state: "ENDED", endedAt: "2026-12-09T15:20:00Z" }, "en-GB", t)).toMatch(/^Watching ended/);
    expect(describeChatWatch({ ...thread, watchedUntil: null }, "en-GB", t)).toBeNull();
    // a stored time comes without an offset and is UTC: the same moment as with the offset
    expect(describeChatWatch({ ...thread, watchedUntil: "2026-12-09 15:12:00" }, "en-GB", t)).toBe(describeChatWatch(thread, "en-GB", t));
  });

  it("locks the way into Slack for a reader who is not in the channel", () => {
    render(<ChatRoundLinks chatViewHref="/agent/slack?conversation=6&round=1" channelHref={null} isLinkHidden />);
    expect(screen.getByTestId("agent-chat-round-view").getAttribute("href")).toBe("/agent/slack?conversation=6&round=1");
    expect(screen.getByTestId("agent-chat-round-channel-locked")).toBeTruthy();
    expect(screen.queryByTestId("agent-chat-round-channel")).toBeNull();
  });

  it("drops a link into Slack that does not leave for the web", () => {
    render(<ChatRoundLinks chatViewHref={null} channelHref="javascript:alert(1)" />);
    expect(screen.queryByTestId("agent-chat-round-channel")).toBeNull();
  });

  it("shows where a conversation runs as a chip that opens its Slack view", () => {
    render(<AgentChatPlaceChip provider="SLACK" place="int-support" scope="THREAD" showsScope href="/agent/slack?conversation=6" />);
    const chip = screen.getByTestId("agent-chat-place-chip");
    expect(chip.getAttribute("href")).toBe("/agent/slack?conversation=6");
    expect(chip.textContent).toContain("Slack");
    expect(chip.textContent).toContain("int-support");
    expect(chip.textContent).toContain("Thread");
  });
});
