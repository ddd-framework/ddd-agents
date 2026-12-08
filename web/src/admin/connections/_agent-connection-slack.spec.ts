import { describe, expect, it } from "vitest";
import {
  agentConnectionAddressSettingsProblemOf,
  agentConnectionChannelsOverviewOf,
  agentConnectionEffectiveBehaviourOf,
  agentConnectionWatchCooldownOf,
  agentConnectionPostingChannelsOf,
  agentConnectionPostingUseFor,
  agentConnectionSlackChannelLabel,
  agentConnectionSlackInviteCommand,
  filterAgentConnectionSlackChannels,
  filterAgentConnectionSlackUsers,
  groupAgentConnectionSlackChannels,
  isAgentConnectionSlackBot,
  isAgentConnectionSlackChannelPickable,
} from "./agent-connection-slack";
import { buildAgentConnectionsRequests } from "./agent-connections-requests";
import type { AgentConnectionSlackChannel } from "./agent-connections-types";

const channel = (further: Partial<AgentConnectionSlackChannel>): AgentConnectionSlackChannel => ({ channelId: "C1", name: "support", ...further });

describe("the channel rules of a Slack connection", () => {
  it("keeps the posting use whatever the behaviour, and reads the behaviours of older versions as WATCH", () => {
    expect(agentConnectionPostingUseFor("READ_WHEN_ASKED", "ESCALATIONS")).toBe("ESCALATIONS");
    expect(agentConnectionPostingUseFor("ALWAYS", "REPORTS")).toBe("REPORTS");
    expect(agentConnectionEffectiveBehaviourOf("MAY_POST")).toBe("WATCH");
    expect(agentConnectionEffectiveBehaviourOf("ANSWER_MENTIONS")).toBe("WATCH");
    expect(agentConnectionEffectiveBehaviourOf(null)).toBe("WATCH");
    expect(agentConnectionEffectiveBehaviourOf("ALWAYS")).toBe("ALWAYS");
  });

  it("reads the cooldown with its default and refuses ALWAYS and a space for external people", () => {
    expect(agentConnectionWatchCooldownOf(null)).toBe(60);
    expect(agentConnectionWatchCooldownOf({ watchCooldownMinutes: 0 })).toBe(1);
    expect(agentConnectionWatchCooldownOf({ watchCooldownMinutes: 240 })).toBe(240);
    expect(agentConnectionAddressSettingsProblemOf({ behaviour: "ALWAYS", audience: "EXTERNAL", agentSpaceId: null })).toBe("ALWAYS_EXTERNAL");
    expect(agentConnectionAddressSettingsProblemOf({ behaviour: "WATCH", audience: "EXTERNAL", agentSpaceId: 5 })).toBe("SPACE_EXTERNAL");
    expect(agentConnectionAddressSettingsProblemOf({ behaviour: "ALWAYS", audience: "INTERNAL", agentSpaceId: 5 })).toBeNull();
  });

  it("groups the channels: released, the bot is in them, the bot is missing; archived ones only when released", () => {
    const groups = groupAgentConnectionSlackChannels([
      channel({ channelId: "C1", addressId: 3, botIsMember: true }),
      channel({ channelId: "C2", botIsMember: true }),
      channel({ channelId: "C3", botIsMember: false }),
      channel({ channelId: "C4", botIsMember: null }),
      channel({ channelId: "C5", botIsMember: true, isArchived: true }),
      channel({ channelId: "C6", addressId: 4, isArchived: true }),
    ]);
    expect(groups.released.map((entry) => entry.channelId)).toEqual(["C1", "C6"]);
    expect(groups.joinedNotReleased.map((entry) => entry.channelId)).toEqual(["C2"]);
    expect(groups.withoutBot.map((entry) => entry.channelId)).toEqual(["C3", "C4"]);
    expect(isAgentConnectionSlackChannelPickable(channel({ botIsMember: true }))).toBe(true);
    expect(isAgentConnectionSlackChannelPickable(channel({ botIsMember: true, addressId: 1 }))).toBe(false);
    expect(isAgentConnectionSlackChannelPickable(channel({ botIsMember: null }))).toBe(false);
  });

  it("searches channels by name with or without #, and people by name or e-mail", () => {
    const channels = [channel({ channelId: "C1", name: "support" }), channel({ channelId: "C2", name: "sales-team" })];
    expect(filterAgentConnectionSlackChannels(channels, "#SUP").map((entry) => entry.channelId)).toEqual(["C1"]);
    expect(filterAgentConnectionSlackChannels(channels, " ").length).toBe(2);
    expect(filterAgentConnectionSlackUsers([{ userId: "U1", name: "Ana", email: "ana@example.com" }, { userId: "U2", name: "Ben" }], "example").map((user) => user.userId)).toEqual(["U1"]);
  });

  it("writes the invite command and the channel label", () => {
    expect(agentConnectionSlackInviteCommand("helper")).toBe("/invite @helper");
    expect(agentConnectionSlackInviteCommand("@helper")).toBe("/invite @helper");
    expect(agentConnectionSlackChannelLabel("support")).toBe("#support");
    expect(agentConnectionSlackChannelLabel("#support")).toBe("#support");
  });

  it("knows the agent's Slack bot and reads its overview from the list", () => {
    expect(isAgentConnectionSlackBot({ provider: "SLACK", ownership: "AGENT_OWNED" })).toBe(true);
    expect(isAgentConnectionSlackBot({ provider: "SLACK", ownership: "ACCOUNT_GRANTED" })).toBe(false);
    const list = {
      channelsOverviews: {
        elements: [{ agentConnectionId: 9, releasedChannelCount: 3, postingChannels: { elements: [{ externalAddress: "C1", displayName: "#support", postingUse: "REPORTS" }, { externalAddress: "C2", displayName: null, postingUse: "NONE" }] } }],
      },
    };
    const overview = agentConnectionChannelsOverviewOf(list, 9);
    expect(overview?.releasedChannelCount).toBe(3);
    expect(agentConnectionPostingChannelsOf(overview)).toEqual([{ label: "#support", postingUse: "REPORTS" }]);
    expect(agentConnectionChannelsOverviewOf(list, 8)).toBeNull();
    expect(agentConnectionChannelsOverviewOf({}, 9)).toBeNull();
  });
});

describe("the requests of the Slack routes", () => {
  const requests = buildAgentConnectionsRequests("/api/admin/agent-connections/");

  it("reads the workspace, cached unless asked to refresh", () => {
    expect(requests.slackChannels({ connectionId: 9 })).toEqual({ url: "/api/admin/agent-connections/connections/9/slack/channels" });
    expect(requests.slackChannels({ connectionId: 9, refresh: true })).toEqual({ url: "/api/admin/agent-connections/connections/9/slack/channels?refresh=1" });
    expect(requests.slackUsers({ connectionId: 9, refresh: true })).toEqual({ url: "/api/admin/agent-connections/connections/9/slack/users?refresh=1" });
    expect(requests.addressChoices({ connectionId: 9 })).toEqual({ url: "/api/admin/agent-connections/connections/9/addressChoices" });
  });

  it("reads the chat conversations with the filters that have a value", () => {
    expect(requests.chatConversations({ connectionId: 9, channelId: "C1", scope: "THREAD", state: null, accountId: 4, aiModelName: "", from: "2026-12-01T00:00:00.000Z", limit: 200 })).toEqual({
      url: "/api/admin/agent-connections/connections/9/chatConversations?channelId=C1&scope=THREAD&accountId=4&from=2026-12-01T00%3A00%3A00.000Z&limit=200",
    });
    expect(requests.chatChannelConversations({ connectionId: 9, channelId: "C1" })).toEqual({ url: "/api/admin/agent-connections/connections/9/chatChannels/C1/conversations" });
    expect(requests.chatConversation({ connectionId: 9, conversationId: 35 })).toEqual({ url: "/api/admin/agent-connections/connections/9/chatConversations/35" });
  });

  it("takes a release back and unlinks a person with a POST", () => {
    expect(requests.removeAddress({ connectionId: 9, externalAddress: "C1" })).toEqual({ url: "/api/admin/agent-connections/connections/9/addresses/remove", method: "POST", body: { externalAddress: "C1" } });
    expect(requests.unlinkAccount({ connectionId: 9, externalUserId: "U1" })).toEqual({ url: "/api/admin/agent-connections/connections/9/accountLinks/remove", method: "POST", body: { externalUserId: "U1" } });
  });
});
