import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { useMemo } from "react";
import { canManageAgentConnection } from "./agent-connection-format";
import { isAgentConnectionSlackBot } from "./agent-connection-slack";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { type AgentConnectionsChatBindings, AgentConnectionsProvider, type AgentConnectionsTexts } from "./agent-connections-context";
import type { AgentConnectionSlackChatView, AgentConnectionSummary } from "./agent-connections-types";
import { type AgentConnectionSlackTab, AgentConnectionSlackDetail, isAgentConnectionSlackTab } from "./AgentConnectionSlackDetail";
import type { AgentConnectionLogos } from "./connection-logos";

export interface AgentSlackScreenProps {
  /** `createAgentConnectionsApi(…)` of the host. */
  api: AgentConnectionsApi;
  /** The signed-in account. */
  accountId: number | string | null;
  /** False: every control that changes something is off. Default true. */
  writesAllowed?: boolean;
  texts?: AgentConnectionsTexts;
  logos?: AgentConnectionLogos;
  /** The links and the transcript of the conversations (the analysis route, the round block, the read client). */
  chat?: AgentConnectionsChatBindings;
  /** The open tab when the host keeps it (the URL); with it pass `onTabChange`. */
  tab?: AgentConnectionSlackTab;
  onTabChange?: (tab: AgentConnectionSlackTab) => void;
  /** The channel or conversation (with its round) open in place of the tabs, when the host keeps it. */
  chatView?: AgentConnectionSlackChatView | null;
  onChatViewChange?: (view: AgentConnectionSlackChatView | null) => void;
  /** The account page of the connection (tab "Channels"; with a channel its drawer): the page's "Settings"; null: no link. */
  buildConnectionHref?: (connectionId: number, channelId?: string) => string | null;
}

/** The agent's Slack bot among the connections the reader may manage; the first one when there are several. */
export const findAgentSlackConnection = (
  connections: readonly AgentConnectionSummary[],
  viewer: { accountId: number | string | null; mayManageSystemConnections: boolean },
): AgentConnectionSummary | null => connections.find((connection) => isAgentConnectionSlackBot(connection) && canManageAgentConnection(connection, viewer)) ?? null;

/**
 * The Slack page of the agent (its own menu item): where the agent reads along, who it talks to there and what it did,
 * in the tabs Channels · Conversations · Accounts · Log; a channel's conversations and one conversation (its transcript
 * with "Follow it", the round block of the analysis) open in place of the tabs. The connection itself (levels, pause,
 * its log) stays under the connections; the page links to it. Without a Slack bot the reader may manage, the page
 * says so.
 */
export const AgentSlackScreen = ({ api, accountId, writesAllowed = true, texts, logos, chat, tab, onTabChange, chatView, onChatViewChange, buildConnectionHref }: AgentSlackScreenProps) => {
  const { t } = useTranslate();
  const query = api.useAgentConnectionsQuery();
  const viewer = useMemo(() => ({ accountId, mayManageSystemConnections: query.data?.mayManageSystemConnections ?? false }), [accountId, query.data?.mayManageSystemConnections]);
  const slackConnection = useMemo(() => findAgentSlackConnection(query.data?.connections ?? [], viewer), [query.data?.connections, viewer]);
  let body;
  if (query.isLoading) {
    body = <Skeleton className="h-64 w-full rounded-2xl" />;
  } else if (query.isError) {
    body = <StatusCallout tone="warning" title={t("The connections could not be loaded")} />;
  } else if (slackConnection === null) {
    body = (
      <StatusCallout
        tone="info"
        title={t("No Slack connection", { context: "agent-slack-page" })}
        description={t("Connect the Slack bot under the connections; its channels and conversations then show here.", { context: "agent-slack-page" })}
      />
    );
  } else {
    body = (
      <AgentConnectionSlackDetail
        connection={slackConnection}
        variant="page"
        connectionHref={buildConnectionHref?.(slackConnection.connectionId) ?? null}
        channelSettingsHref={buildConnectionHref !== undefined ? (channelId) => buildConnectionHref(slackConnection.connectionId, channelId) : undefined}
        tab={tab}
        onTabChange={onTabChange}
        chatView={chatView}
        onChatViewChange={onChatViewChange}
      />
    );
  }
  return (
    <AgentConnectionsProvider
      api={api}
      writesAllowed={writesAllowed}
      viewer={viewer}
      sharedAgentSpaceId={query.data?.shareableAgentSpaceIds?.[0] ?? null}
      texts={texts}
      logos={logos}
      oauth={null}
      surface="slack"
      chat={chat}
    >
      <div data-testid="agent-slack-screen">{body}</div>
    </AgentConnectionsProvider>
  );
};

/** The search parameters of the Slack page: the tab, a channel's conversations, one conversation and its round. */
export const AGENT_SLACK_PAGE_PARAMETERS = ["tab", "channel", "conversation", "round"] as const;

/** Where the Slack page stands: its tab and what is open in place of the tabs. */
export interface AgentSlackPageLocation {
  tab: AgentConnectionSlackTab | null;
  chatView: AgentConnectionSlackChatView | null;
}

/** The place of the Slack page in its search parameters (`?tab=`, `?channel=`, `?conversation=&round=`); anything else is left out. */
export const readAgentSlackPageLocation = (parameters: Pick<URLSearchParams, "get">): AgentSlackPageLocation => {
  const tab = parameters.get("tab");
  const conversation = parameters.get("conversation");
  const channel = parameters.get("channel");
  const round = parameters.get("round");
  const turnNumber = round !== null && /^\d{1,6}$/.test(round) && Number(round) >= 1 ? Number(round) : null;
  const chatView: AgentConnectionSlackChatView | null =
    conversation !== null && /^\d+$/.test(conversation)
      ? { kind: "conversation", conversationId: Number(conversation), turnNumber }
      : channel !== null && /^[A-Za-z0-9]{1,64}$/.test(channel)
        ? { kind: "channel", channelId: channel }
        : null;
  return { tab: tab !== null && isAgentConnectionSlackTab(tab) ? tab : null, chatView };
};

/** The search parameters of a place of the Slack page, every one of `AGENT_SLACK_PAGE_PARAMETERS` named (null = removed). */
export const agentSlackPageParametersOf = (location: AgentSlackPageLocation): Record<(typeof AGENT_SLACK_PAGE_PARAMETERS)[number], string | null> => ({
  tab: location.chatView === null ? location.tab : null,
  channel: location.chatView?.kind === "channel" ? location.chatView.channelId : null,
  conversation: location.chatView?.kind === "conversation" ? String(location.chatView.conversationId) : null,
  round: location.chatView?.kind === "conversation" && location.chatView.turnNumber ? String(location.chatView.turnNumber) : null,
});

/** The query (without `?`) of a place of the Slack page: what a link to a conversation at a round carries. */
export const buildAgentSlackPageQuery = (location: AgentSlackPageLocation): string => {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(agentSlackPageParametersOf(location))) if (value !== null) query.set(key, value);
  return query.toString();
};
