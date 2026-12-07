import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { wireElementsOf } from "../wire/admin-wire";
import type {
  AgentConnectionAddress,
  AgentConnectionAddressAudience,
  AgentConnectionAddressBehaviour,
  AgentConnectionAddressPostingUse,
  AgentConnectionChannelsOverview,
  AgentConnectionsResponse,
  AgentConnectionSlackChannel,
  AgentConnectionSlackUser,
  AgentConnectionSummary,
} from "./agent-connections-types";

/** The translation context of the channel and people screens of a Slack connection. */
export const AGENT_CONNECTION_SLACK_CONTEXT = "agent-connection-slack";

/** The behaviours of a released channel, in the order of the form's cards. */
export const AGENT_CONNECTION_ADDRESS_BEHAVIOURS: readonly AgentConnectionAddressBehaviour[] = ["READ_WHEN_ASKED", "ANSWER_MENTIONS", "MAY_POST"];

/** What the agent posts on its own, in the order of the form's cards. */
export const AGENT_CONNECTION_ADDRESS_POSTING_USES: readonly AgentConnectionAddressPostingUse[] = ["NONE", "REPORTS", "APPROVALS", "ESCALATIONS"];

export const AGENT_CONNECTION_ADDRESS_AUDIENCES: readonly AgentConnectionAddressAudience[] = ["INTERNAL", "EXTERNAL"];

/** The name of a behaviour and what it means (`%botName%`: the bot's name in the workspace). */
export const AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT: Readonly<Record<AgentConnectionAddressBehaviour, { label: string; hint: string }>> = {
  READ_WHEN_ASKED: {
    label: m("Reads only when asked", { context: "agent-connection-slack" }),
    hint: m("Reads the channel when someone asks for it elsewhere. Never writes there.", { context: "agent-connection-slack" }),
  },
  ANSWER_MENTIONS: {
    label: m("Answers when mentioned", { context: "agent-connection-slack" }),
    hint: m("Answers in the thread when a linked admin mentions @%botName%.", { context: "agent-connection-slack" }),
  },
  MAY_POST: {
    label: m("Answers and posts", { context: "agent-connection-slack" }),
    hint: m("Answers mentions and may also post there on its own.", { context: "agent-connection-slack" }),
  },
};

/** The name of a posting use and what lands in the channel. */
export const AGENT_CONNECTION_ADDRESS_POSTING_TEXT: Readonly<Record<AgentConnectionAddressPostingUse, { label: string; hint: string }>> = {
  NONE: { label: m("Nothing", { context: "agent-connection-slack" }), hint: m("Posts nothing on its own.", { context: "agent-connection-slack" }) },
  REPORTS: { label: m("Reports", { context: "agent-connection-slack" }), hint: m("Results of scheduled runs.", { context: "agent-connection-slack" }) },
  APPROVALS: { label: m("Approvals", { context: "agent-connection-slack" }), hint: m("Requests to approve a step, with buttons.", { context: "agent-connection-slack" }) },
  ESCALATIONS: { label: m("Escalations", { context: "agent-connection-slack" }), hint: m("Cases a person has to take over.", { context: "agent-connection-slack" }) },
};

export const AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL: Readonly<Record<AgentConnectionAddressAudience, string>> = {
  INTERNAL: m("Only our team", { context: "agent-connection-slack" }),
  EXTERNAL: m("Also external people", { context: "agent-connection-slack" }),
};

/** How an account link came about (`verificationMethod`), and the label of a person without one. */
export const AGENT_CONNECTION_LINK_KIND_LABEL = {
  EMAIL_MATCH: m("Via e-mail", { context: "agent-connection-slack" }),
  ADMIN: m("By hand", { context: "agent-connection-slack" }),
  NONE: m("Not linked", { context: "agent-connection-slack" }),
} as const;

export const isAgentConnectionAddressBehaviour = (value: unknown): value is AgentConnectionAddressBehaviour =>
  typeof value === "string" && (AGENT_CONNECTION_ADDRESS_BEHAVIOURS as readonly string[]).includes(value);

export const isAgentConnectionAddressPostingUse = (value: unknown): value is AgentConnectionAddressPostingUse =>
  typeof value === "string" && (AGENT_CONNECTION_ADDRESS_POSTING_USES as readonly string[]).includes(value);

/** The agent posts on its own only in a channel where it may post: any other behaviour posts nothing. */
export const isAgentConnectionPostingAllowed = (behaviour: AgentConnectionAddressBehaviour): boolean => behaviour === "MAY_POST";

/** The posting use that is saved: the chosen one with `MAY_POST`, else `NONE`. */
export const agentConnectionPostingUseFor = (behaviour: AgentConnectionAddressBehaviour, postingUse: AgentConnectionAddressPostingUse): AgentConnectionAddressPostingUse =>
  isAgentConnectionPostingAllowed(behaviour) ? postingUse : "NONE";

/** `#name` of a channel (a name without `#`; one with it is kept). */
export const agentConnectionSlackChannelLabel = (name: string | null | undefined): string => {
  const trimmed = (name ?? "").trim();
  return trimmed.startsWith("#") ? trimmed : `#${trimmed}`;
};

/** The Slack command that invites the bot into a channel: `/invite @<bot name>`. */
export const agentConnectionSlackInviteCommand = (botName: string): string => `/invite @${botName.replace(/^@/, "")}`;

/** Whether a connection gets the channel and people screens: the agent's own Slack bot. */
export const isAgentConnectionSlackBot = (connection: Pick<AgentConnectionSummary, "provider" | "ownership">): boolean =>
  connection.provider === "SLACK" && connection.ownership === "AGENT_OWNED";

/** A channel that can be released now: the bot is in it, it is not archived and not released yet. */
export const isAgentConnectionSlackChannelPickable = (channel: AgentConnectionSlackChannel): boolean =>
  channel.botIsMember === true && channel.isArchived !== true && (channel.addressId ?? null) === null;

/** The channels of a read, split the way the channel tab shows them. */
export interface AgentConnectionSlackChannelGroups {
  /** Released (an address), by name. */
  released: AgentConnectionSlackChannel[];
  /** The bot is in them, not released yet: "Release" right there. */
  joinedNotReleased: AgentConnectionSlackChannel[];
  /** The bot is not in them (it has to be invited first). */
  withoutBot: AgentConnectionSlackChannel[];
}

export const groupAgentConnectionSlackChannels = (channels: readonly AgentConnectionSlackChannel[]): AgentConnectionSlackChannelGroups => {
  const groups: AgentConnectionSlackChannelGroups = { released: [], joinedNotReleased: [], withoutBot: [] };
  for (const channel of channels) {
    if ((channel.addressId ?? null) !== null) groups.released.push(channel);
    else if (isAgentConnectionSlackChannelPickable(channel)) groups.joinedNotReleased.push(channel);
    else if (channel.isArchived !== true) groups.withoutBot.push(channel);
  }
  return groups;
};

/** The channels whose name holds the search (case-insensitive, `#` ignored); all for an empty search. */
export const filterAgentConnectionSlackChannels = (channels: readonly AgentConnectionSlackChannel[], searchTerm: string): AgentConnectionSlackChannel[] => {
  const needle = searchTerm.trim().replace(/^#/, "").toLocaleLowerCase();
  if (needle === "") return [...channels];
  return channels.filter((channel) => channel.name.toLocaleLowerCase().includes(needle) || channel.channelId.toLocaleLowerCase() === needle);
};

/** The people whose name or e-mail holds the search; all for an empty search. */
export const filterAgentConnectionSlackUsers = (users: readonly AgentConnectionSlackUser[], searchTerm: string): AgentConnectionSlackUser[] => {
  const needle = searchTerm.trim().toLocaleLowerCase();
  if (needle === "") return [...users];
  return users.filter((user) => user.name.toLocaleLowerCase().includes(needle) || (user.email ?? "").toLocaleLowerCase().includes(needle));
};

/** The stored release of a channel among the connection's addresses (by channel id). */
export const findAgentConnectionAddressOf = (addresses: readonly AgentConnectionAddress[], channelId: string): AgentConnectionAddress | null =>
  addresses.find((address) => address.externalAddress === channelId) ?? null;

/** The overview of a connection in the list answer (`channelsOverviews`); `null` from an older server or for another connection. */
export const agentConnectionChannelsOverviewOf = (list: Pick<AgentConnectionsResponse, "channelsOverviews"> | null | undefined, connectionId: number): AgentConnectionChannelsOverview | null =>
  wireElementsOf(list?.channelsOverviews).find((overview) => overview.agentConnectionId === connectionId) ?? null;

/** The channel names the agent posts to, each with its posting use (`#support` → REPORTS), in the server's order. */
export const agentConnectionPostingChannelsOf = (overview: AgentConnectionChannelsOverview | null): { label: string; postingUse: AgentConnectionAddressPostingUse }[] =>
  wireElementsOf(overview?.postingChannels).flatMap((address) =>
    isAgentConnectionAddressPostingUse(address.postingUse) && address.postingUse !== "NONE"
      ? [{ label: agentConnectionSlackChannelLabel(address.displayName ?? address.externalAddress), postingUse: address.postingUse }]
      : [],
  );
