import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityTabs } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, ChevronRight, Pause, Play, Settings2 } from "lucide-react";
import { useMemo, useState } from "react";
import { wireCreatedTimeOf, wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_OPERATION_CONTEXT,
  AGENT_CONNECTION_OUTCOME_CONTEXT,
  agentConnectionNameOf,
  agentConnectionOperationLabelOf,
  agentConnectionOutcomeLabelOf,
  AGENT_CONNECTION_LAST_ERROR_CONTEXT,
  agentConnectionLastErrorSummaryOf,
} from "./agent-connection-format";
import { agentConnectionSlackChannelLabel } from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionSlackChannelsResponse, AgentConnectionSlackChatView, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionChatChannelView } from "./AgentConnectionChatChannelView";
import { AGENT_CONNECTION_CHAT_LIST_LIMIT, AgentConnectionChatConversationsTab, NO_CHAT_CONVERSATIONS_QUERY } from "./AgentConnectionChatConversationsTab";
import { AgentConnectionChatConversationView } from "./AgentConnectionChatConversationView";
import { AgentConnectionSlackAccountsTab } from "./AgentConnectionSlackAccountsTab";
import { AgentConnectionSlackChannelsTab, NO_SLACK_WORKSPACE_QUERY } from "./AgentConnectionSlackChannelsTab";
import { ProviderMark } from "./connection-logos";
import { AgentConnectionRelativeTime, AgentConnectionStatusBadge } from "./connection-parts";

/** The tabs of the Slack connection's view. */
export type AgentConnectionSlackTab = "channels" | "conversations" | "accounts" | "log";

export const AGENT_CONNECTION_SLACK_TABS: readonly AgentConnectionSlackTab[] = ["channels", "conversations", "accounts", "log"];

export const isAgentConnectionSlackTab = (value: unknown): value is AgentConnectionSlackTab => typeof value === "string" && (AGENT_CONNECTION_SLACK_TABS as readonly string[]).includes(value);

export type { AgentConnectionSlackChatView } from "./agent-connections-types";

export interface AgentConnectionSlackDetailProps {
  connection: AgentConnectionSummary;
  /** The open tab when the host keeps it (the URL); with it pass `onTabChange`. Default: the view's own, starting with "channels". */
  tab?: AgentConnectionSlackTab;
  onTabChange?: (tab: AgentConnectionSlackTab) => void;
  /** The channel or conversation open in place of the tabs when the host keeps it (the URL); with it pass `onChatViewChange`. */
  chatView?: AgentConnectionSlackChatView | null;
  onChatViewChange?: (view: AgentConnectionSlackChatView | null) => void;
  /** Back to the list of connections; absent on the Slack page (no back button). */
  onBack?: () => void;
  /**
   * `connection` (default): the connection opened from the list, with back, status and pause. `page`: the Slack page of
   * the menu ("Slack" under the agent), headed by the workspace and the bot, with a link to the connection.
   */
  variant?: "connection" | "page";
  /** The route of the connection itself (its account page, tab "Channels") for the page's "Settings" link; null: no link. */
  connectionHref?: string | null;
  /** The settings of one channel on the account page (its channel drawer), for the channel view of the page. */
  channelSettingsHref?: (channelId: string) => string | null;
}

/** The log: the latest audit rows of the connection (what was done, by whom, the outcome). */
const LogTab = ({ connection }: { connection: AgentConnectionSummary }) => {
  const { t } = useTranslate();
  const { api } = useAgentConnectionsContext();
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId: connection.connectionId });
  const actions = useMemo(() => wireElementsOf(detail?.actions), [detail]);
  if (actions.length === 0) return <p className="text-sm text-muted-foreground">{t("Nothing logged yet.", { context: "agent-connection-slack" })}</p>;
  return (
    <ul className="divide-y rounded-xl border" data-testid="agent-connection-slack-log">
      {actions.map((action, index) => (
        <li key={String(action.id ?? index)} className="flex flex-wrap gap-x-3 gap-y-0.5 p-3 text-sm">
          <span className="w-28 shrink-0 text-xs text-muted-foreground">
            <AgentConnectionRelativeTime value={wireCreatedTimeOf(action)} fallback="—" />
          </span>
          <span className="font-medium" data-operation={action.operation ?? undefined}>
            {t(agentConnectionOperationLabelOf(action.operation), { context: AGENT_CONNECTION_OPERATION_CONTEXT })}
          </span>
          <span className="min-w-0 flex-1 text-muted-foreground" title={action.outcomeText ?? undefined} data-outcome={action.outcome ?? undefined}>
            {t(agentConnectionOutcomeLabelOf(action.outcome), { context: AGENT_CONNECTION_OUTCOME_CONTEXT })}
          </span>
        </li>
      ))}
    </ul>
  );
};

/** The host of a workspace address (`example.slack.com`); null without one. */
const workspaceHostOf = (workspaceUrl: string | null | undefined): string | null => {
  const match = typeof workspaceUrl === "string" ? /^https:\/\/([^/]+)\/?$/.exec(workspaceUrl.trim()) : null;
  return match !== null ? match[1] : null;
};

/**
 * The agent's Slack connection opened from the list: header with status and "Pause" / "Resume"
 * (`POST connections/{id}/settings` `paused`), and the tabs Channels · Conversations · Accounts · Log
 * with their counts. The channels and the people come from the bot's workspace (`GET connections/{id}/slack/channels`,
 * `…/slack/users`); the conversations from `GET connections/{id}/chatConversations`; the log from
 * the connection's detail. A channel's conversations and one conversation open in place of the
 * tabs, with a trail back.
 */
export const AgentConnectionSlackDetail = ({ connection, tab: hostTab, onTabChange, chatView: hostChatView, onChatViewChange, onBack, variant = "connection", connectionHref = null, channelSettingsHref }: AgentConnectionSlackDetailProps) => {
  const Link = useLinkComponent();
  const { t } = useTranslate();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const [ownTab, setOwnTab] = useState<AgentConnectionSlackTab>("channels");
  const hasChatHooks = api.useAgentConnectionChatConversationsQuery !== undefined;
  // the Slack page keeps the conversations only: channels, people and log live on the account page
  const tab: AgentConnectionSlackTab = variant === "page" && hasChatHooks ? "conversations" : (hostTab ?? ownTab);
  const [ownChatView, setOwnChatView] = useState<AgentConnectionSlackChatView | null>(null);
  const chatView = hostChatView !== undefined ? hostChatView : ownChatView;
  const setChatView = (next: AgentConnectionSlackChatView | null) => {
    setOwnChatView(next);
    onChatViewChange?.(next);
  };
  const setTab = (next: AgentConnectionSlackTab) => {
    setOwnTab(next);
    onTabChange?.(next);
    if (chatView !== null) setChatView(null);
  };
  const hasChat = api.useAgentConnectionChatConversationsQuery !== undefined;
  const connectionId = connection.connectionId;
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const useChannels = api.useAgentConnectionSlackChannelsQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackChannelsResponse>;
  const { currentData: channelsRead } = useChannels({ connectionId });
  const useConversations = api.useAgentConnectionChatConversationsQuery ?? NO_CHAT_CONVERSATIONS_QUERY;
  const { data: allConversations } = useConversations({ connectionId, limit: AGENT_CONNECTION_CHAT_LIST_LIMIT }, { skip: !hasChat });
  const botName = channelsRead?.botName ?? texts.agentName;
  const releasedCount = wireElementsOf(detail?.addresses).length;
  const linkedCount = wireElementsOf(detail?.accountLinks).length;
  const conversationCount = hasChat ? wireElementsOf(allConversations?.conversations).length : null;
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();
  const isPaused = connection.status === "PAUSED";
  const name = agentConnectionNameOf(connection);

  const togglePause = async () => {
    if (!writesAllowed) return;
    try {
      await saveSettings({ connectionId: connection.connectionId, paused: !isPaused }).unwrap();
      notify.success(isPaused ? t("%name% works again", { replacements: { name } }) : t("%name% is paused", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The connection could not be changed")));
    }
  };

  const openConversation = (conversationId: number) => setChatView({ kind: "conversation", conversationId });
  const workspaceHost = workspaceHostOf(allConversations?.workspaceUrl);
  const openChannel = (channelId: string) => setChatView({ kind: "channel", channelId });

  if (chatView !== null && hasChat) {
    const channelOfConversation = chatView.kind === "channel" ? chatView.channelId : null;
    const channel = channelOfConversation !== null ? (wireElementsOf(channelsRead?.channels).find((candidate) => candidate.channelId === channelOfConversation) ?? null) : null;
    const crumbButton = "rounded-sm text-muted-foreground underline-offset-2 outline-none hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring";
    return (
      <Card className="gap-0 py-0" data-testid="agent-connection-slack-detail" data-connection-id={connectionId}>
        <CardContent className="space-y-5 p-4 sm:p-5">
          <nav aria-label={t("Where you are", { context: "agent-connection-chat" })} className="flex flex-wrap items-center gap-1.5 text-sm">
            <Button type="button" variant="ghost" size="icon-sm" onClick={() => setChatView(null)} aria-label={t("Back", { context: "agent-connection-chat" })}>
              <ArrowLeft />
            </Button>
            <button type="button" className={crumbButton} onClick={() => setTab(tab)}>
              {name}
            </button>
            <ChevronRight aria-hidden className="size-3.5 text-muted-foreground" />
            <button type="button" className={crumbButton} onClick={() => setTab(chatView.kind === "channel" ? "channels" : "conversations")}>
              {chatView.kind === "channel" ? t("Channels", { context: "agent-connection-slack" }) : t("Conversations", { context: "agent-connection-slack" })}
            </button>
            {chatView.kind === "channel" && (
              <>
                <ChevronRight aria-hidden className="size-3.5 text-muted-foreground" />
                <span className="font-medium text-foreground">{agentConnectionSlackChannelLabel(channel?.name ?? chatView.channelId)}</span>
                {(channelSettingsHref?.(chatView.channelId) ?? null) !== null && (
                  <Button asChild variant="outline" size="sm" className="ml-auto">
                    <Link href={channelSettingsHref?.(chatView.channelId) ?? ""} data-testid="agent-slack-channel-settings">
                      <Settings2 aria-hidden />
                      {t("Settings", { context: "agent-slack-page" })}
                    </Link>
                  </Button>
                )}
              </>
            )}
          </nav>
          {chatView.kind === "channel" ? (
            <AgentConnectionChatChannelView connection={connection} channelId={chatView.channelId} onOpenConversation={openConversation} />
          ) : (
            <AgentConnectionChatConversationView
              connection={connection}
              conversationId={chatView.conversationId}
              onOpenConversation={openConversation}
              turnNumber={chatView.turnNumber ?? null}
              onTurnNumberChange={(turnNumber) => setChatView({ kind: "conversation", conversationId: chatView.conversationId, turnNumber })}
            />
          )}
        </CardContent>
      </Card>
    );
  }

  return (
    <Card className="gap-0 py-0" data-testid="agent-connection-slack-detail" data-connection-id={connection.connectionId}>
      <CardContent className="space-y-5 p-4 sm:p-5">
        {variant === "page" ? (
          <div className="flex flex-wrap items-center gap-3" data-testid="agent-slack-page-head">
            <ProviderMark provider={connection.provider} />
            <div className="min-w-0 flex-1 basis-56">
              <p className="text-sm break-words text-muted-foreground">
                {workspaceHost !== null || connection.externalAddress
                  ? t("Workspace %workspace% · bot “%botName%”. Where %agentName% reads along, who it talks to there and what it did.", {
                      context: "agent-slack-page",
                      replacements: { workspace: workspaceHost ?? connection.externalAddress ?? "", botName, agentName: texts.agentName },
                    })
                  : t("Bot “%botName%”. Where %agentName% reads along, who it talks to there and what it did.", { context: "agent-slack-page", replacements: { botName, agentName: texts.agentName } })}
              </p>
            </div>
            <AgentConnectionStatusBadge status={connection.status} />
            {connectionHref !== null ? (
              <Button asChild variant="outline" size="sm">
                <Link href={connectionHref} data-testid="agent-slack-page-connection">
                  <Settings2 aria-hidden />
                  {t("Settings", { context: "agent-slack-page" })}
                </Link>
              </Button>
            ) : null}
          </div>
        ) : (
        <div className="flex flex-wrap items-center gap-3">
          {onBack ? (
            <Button type="button" variant="ghost" size="icon-sm" onClick={onBack} aria-label={t("Back to the connections")}>
              <ArrowLeft />
            </Button>
          ) : null}
          <ProviderMark provider={connection.provider} />
          <div className="min-w-0 flex-1 basis-56">
            <h2 className="truncate text-lg font-semibold">{name}</h2>
            <p className="text-sm break-words text-muted-foreground sm:truncate">
              {connection.externalAddress
                ? t("Bot “%botName%” in %workspace% · system connection · space per channel", { context: "agent-connection-slack", replacements: { botName, workspace: connection.externalAddress } })
                : t("Bot “%botName%” · system connection · space per channel", { context: "agent-connection-slack", replacements: { botName } })}
            </p>
          </div>
          <AgentConnectionStatusBadge status={connection.status} />
          {(connection.status === "CONNECTED" || isPaused) && (
            <Button type="button" variant="outline" size="sm" onClick={() => void togglePause()} disabled={!writesAllowed || settingsState.isLoading}>
              {isPaused ? <Play aria-hidden /> : <Pause aria-hidden />}
              {isPaused ? t("Resume", { context: "agent-connection-slack" }) : t("Pause", { context: "agent-connection-slack" })}
            </Button>
          )}
        </div>
        )}
        {connection.lastErrorText && (
          <div className="space-y-1 text-sm" data-testid="agent-connection-slack-last-error" data-last-error-kind={connection.lastErrorKind ?? undefined}>
            <p className="text-destructive">{t(agentConnectionLastErrorSummaryOf(connection.lastErrorKind), { context: AGENT_CONNECTION_LAST_ERROR_CONTEXT })}</p>
            <details className="text-xs text-muted-foreground">
              <summary className="cursor-pointer">{t("Details", { context: "agent-connection-last-error" })}</summary>
              <p className="mt-1 break-words">{connection.lastErrorText}</p>
            </details>
          </div>
        )}
        {variant !== "page" && <EntityTabs
          aria-label={t("Sections of the Slack connection")}
          variant="pill"
          activeId={tab}
          onSelect={(id) => {
            if (isAgentConnectionSlackTab(id)) setTab(id);
          }}
          tabs={[
            { id: "channels", label: m("Channels", { context: "agent-connection-slack" }), context: "agent-connection-slack", count: detail !== undefined ? releasedCount : null },
            ...(hasChat ? [{ id: "conversations", label: m("Conversations", { context: "agent-connection-slack" }), context: "agent-connection-slack", count: conversationCount }] : []),
            { id: "accounts", label: m("Accounts", { context: "agent-connection-slack" }), context: "agent-connection-slack", count: detail !== undefined ? linkedCount : null },
            { id: "log", label: m("Log", { context: "agent-connection-slack" }), context: "agent-connection-slack" },
          ]}
        />}
        {tab === "channels" && <AgentConnectionSlackChannelsTab connection={connection} onOpenChannel={hasChat ? openChannel : undefined} />}
        {tab === "conversations" && hasChat && <AgentConnectionChatConversationsTab connection={connection} onOpenConversation={openConversation} />}
        {tab === "accounts" && <AgentConnectionSlackAccountsTab connection={connection} />}
        {tab === "log" && <LogTab connection={connection} />}
      </CardContent>
    </Card>
  );
};
