import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { Archive, ChevronRight, Globe, Lock, MessagesSquare, Plus, RefreshCw, Users } from "lucide-react";
import { useAgentConnectionTeamNameOf } from "./account/use-team-names";
import { type ReactNode, useEffect, useMemo, useRef, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import { agentConnectionChatCountsByChannel } from "./agent-connection-chat";
import {
  AGENT_CONNECTION_ADDRESS_AUDIENCE_SHORT_LABEL,
  AGENT_CONNECTION_ADDRESS_POSTING_TEXT,
  agentConnectionEffectiveBehaviourOf,
  agentConnectionSlackChannelLabel,
  agentConnectionWatchCooldownOf,
  findAgentConnectionAddressOf,
  groupAgentConnectionSlackChannels,
  isAgentConnectionAddressPostingUse,
} from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionsApi } from "./agent-connections-api";
import type { AgentConnectionAddress, AgentConnectionSlackChannelsResponse, AgentConnectionSlackWorkspaceArg, AgentConnectionSlackWorkspaceRead, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionBehaviourBadge } from "./AgentConnectionChatChannelView";
import { AgentConnectionSlackChannelDrawer, AgentConnectionSlackInviteHint } from "./AgentConnectionSlackChannelDrawer";
import { AgentConnectionRelativeTime } from "./connection-parts";

/** Stands in for a workspace query of an api object without it: nothing to show. */
export const NO_SLACK_WORKSPACE_QUERY = <TResponse,>(_arg: AgentConnectionSlackWorkspaceArg, _options?: { skip?: boolean }) =>
  ({ currentData: undefined as TResponse | undefined, isLoading: false, isFetching: false, isError: false, error: undefined as unknown, refetch: () => undefined }) as const;

/**
 * How a workspace read went, when it is not a plain read: the scopes the Slack app needs (install it again), Slack
 * asked to wait, Slack unavailable; and that the rows are of an earlier read. Nothing for a fresh read.
 */
export const AgentConnectionSlackWorkspaceNotice = ({ workspaceRead, onRefresh, refreshing }: { workspaceRead: AgentConnectionSlackWorkspaceRead | undefined; onRefresh?: () => void; refreshing?: boolean }) => {
  const { t } = useTranslate();
  if (workspaceRead === undefined || workspaceRead.status === "READ") return null;
  if (workspaceRead.status === "MISSING_SCOPE") {
    const scopes = (workspaceRead.missingScopes ?? []).join(", ");
    return (
      <StatusCallout
        tone="warning"
        title={t("The Slack app needs more permissions", { context: "agent-connection-slack" })}
        description={t("Add %scopes% to the Slack app and install it again. Until then you only see what is released or linked here.", { replacements: { scopes } })}
      />
    );
  }
  const retry = onRefresh !== undefined ? <StatusCalloutAction onClick={onRefresh} disabled={refreshing === true}>{t("Try again")}</StatusCalloutAction> : undefined;
  if (workspaceRead.status === "RATE_LIMITED") {
    return (
      <StatusCallout
        tone="info"
        title={t("Slack asked us to wait", { context: "agent-connection-slack" })}
        description={
          workspaceRead.isStale === true
            ? t("You see the last read. Try again in %seconds% seconds.", { replacements: { seconds: workspaceRead.retryAfterSeconds ?? 30 } })
            : t("Try again in %seconds% seconds.", { replacements: { seconds: workspaceRead.retryAfterSeconds ?? 30 } })
        }
        actions={retry}
      />
    );
  }
  return (
    <StatusCallout
      tone="warning"
      title={t("Slack could not be read", { context: "agent-connection-slack" })}
      description={workspaceRead.isStale === true ? t("You see the last read.", { context: "agent-connection-slack" }) : t("You only see what is released or linked here.", { context: "agent-connection-slack" })}
      actions={retry}
    />
  );
};

/** The release of a drawer: a channel to release, or a release to edit. */
type ChannelDrawerState = { kind: "release"; channelId: string | null } | { kind: "edit"; address: AgentConnectionAddress };

export interface AgentConnectionSlackChannelsTabProps {
  connection: AgentConnectionSummary;
  /** Opens the conversations of a released channel; without it the table has no conversation column and no link. */
  onOpenChannel?: (channelId: string) => void;
  /** A channel whose drawer opens once the channels are there (the deep link `?channel=` of the account page). */
  openChannelId?: string | null;
  /** Below the tables (the account page: where the conversations are). */
  footer?: ReactNode;
}

/** Stands in for the chat list of an api object without it. */
const NO_CHANNEL_CHAT_QUERY: NonNullable<AgentConnectionsApi["useAgentConnectionChatConversationsQuery"]> = () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/**
 * The channels of the agent's Slack bot: the released ones as a table (channel with private mark and
 * members, what the bot does there with its cooldown, what it posts on its own, who reads along, its conversations
 * (running, how many, threads), last activity, "Conversations" and edit); below them the channels the bot is in but
 * that are not released yet, each with "Release", and how to invite the bot into another one (`/invite @<bot>`). The
 * workspace read is cached on the server; "Refresh" asks Slack again.
 */
export const AgentConnectionSlackChannelsTab = ({ connection, onOpenChannel, openChannelId = null, footer }: AgentConnectionSlackChannelsTabProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const teamNameOf = useAgentConnectionTeamNameOf();
  const connectionId = connection.connectionId;
  const [refresh, setRefresh] = useState(false);
  const useChannels = api.useAgentConnectionSlackChannelsQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackChannelsResponse>;
  const channelsQuery = useChannels({ connectionId, refresh: refresh || undefined });
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const channels = useMemo(() => wireElementsOf(channelsQuery.currentData?.channels), [channelsQuery.currentData]);
  const addresses = useMemo(() => wireElementsOf(detail?.addresses), [detail]);
  const groups = useMemo(() => groupAgentConnectionSlackChannels(channels), [channels]);
  const botName = channelsQuery.currentData?.botName ?? connection.name ?? "";
  const [drawer, setDrawer] = useState<ChannelDrawerState | null>(null);
  const isLoading = channelsQuery.isLoading || (channelsQuery.currentData === undefined && channelsQuery.isFetching);
  const useConversations = api.useAgentConnectionChatConversationsQuery ?? NO_CHANNEL_CHAT_QUERY;
  const { data: conversations } = useConversations({ connectionId, limit: 200 }, { skip: onOpenChannel === undefined });
  const countsByChannel = useMemo(() => agentConnectionChatCountsByChannel(wireElementsOf(conversations?.conversations)), [conversations]);

  // the deep link: the channel's drawer once, when its address (or the channel) is known
  const openedChannel = useRef<string | null>(null);
  useEffect(() => {
    if (openChannelId === null || openedChannel.current === openChannelId || channelsQuery.currentData === undefined || detail === undefined) return;
    openedChannel.current = openChannelId;
    const address = findAgentConnectionAddressOf(addresses, openChannelId);
    setDrawer(address !== null ? { kind: "edit", address } : { kind: "release", channelId: openChannelId });
  }, [openChannelId, channelsQuery.currentData, detail, addresses]);

  const askSlackAgain = () => {
    if (!refresh) setRefresh(true);
    else void channelsQuery.refetch();
  };

  const conversationsCell = (channelId: string) => {
    const counts = countsByChannel.get(channelId);
    if (counts === undefined || counts.total + counts.threads === 0) return <span className="text-muted-foreground">—</span>;
    return (
      <span className="inline-flex flex-wrap items-center gap-1.5 text-sm">
        {counts.running > 0 && <span className="rounded-full bg-success/15 px-2 py-0.5 text-xs font-semibold text-success">{t("running", { context: "agent-connection-chat-state" })}</span>}
        <span className="text-muted-foreground">
          {counts.total === 1 ? t("1 conversation", { context: "agent-connection-slack" }) : t("%count% conversations", { context: "agent-connection-slack", replacements: { count: counts.total } })}
          {counts.threads > 0 && <> · {counts.threads === 1 ? t("1 thread", { context: "agent-connection-slack" }) : t("%count% threads", { context: "agent-connection-slack", replacements: { count: counts.threads } })}</>}
        </span>
      </span>
    );
  };

  return (
    <div className="space-y-4" data-testid="agent-connection-slack-channels">
      <div className="flex flex-wrap items-start gap-3">
        {/* one line of explanation: where the agent is, and how a new channel comes in */}
        <div className="grid min-w-0 flex-1 basis-80 gap-0.5 text-sm">
          <p className="font-semibold">{t("%agentName% is only in these channels.", { context: "agent-connection-slack", replacements: { agentName: texts.agentName } })}</p>
          <p className="flex flex-wrap items-center gap-x-1 text-muted-foreground">
            {t("New channel: invite it first, then add it here:", { context: "agent-connection-slack" })}
            {botName !== "" && <AgentConnectionSlackInviteHint botName={botName} />}
          </p>
        </div>
        <div className="flex gap-2">
          <Button type="button" variant="outline" size="sm" onClick={askSlackAgain} disabled={channelsQuery.isFetching}>
            <RefreshCw aria-hidden className={channelsQuery.isFetching ? "animate-spin" : undefined} />
            {t("Refresh")}
          </Button>
          <Button type="button" size="sm" onClick={() => setDrawer({ kind: "release", channelId: null })} disabled={!writesAllowed || channelsQuery.currentData === undefined}>
            <Plus aria-hidden />
            {t("Add channel", { context: "agent-connection-slack" })}
          </Button>
        </div>
      </div>

      <AgentConnectionSlackWorkspaceNotice workspaceRead={channelsQuery.currentData?.workspaceRead} onRefresh={askSlackAgain} refreshing={channelsQuery.isFetching} />

      {isLoading ? (
        <p className="text-sm text-muted-foreground">{t("Loading channels")}</p>
      ) : groups.released.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("No channel added yet.", { context: "agent-connection-slack" })}</p>
      ) : (
        <div className="overflow-x-auto rounded-xl border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("Channel", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("How %botName% takes part", { context: "agent-connection-slack", replacements: { botName: texts.agentName } })}</TableHead>
                <TableHead>{t("Posts on its own", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Who writes", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Team", { context: "agent-connection-slack" })}</TableHead>
                {onOpenChannel !== undefined && <TableHead>{t("Conversations", { context: "agent-connection-slack" })}</TableHead>}
                <TableHead>{t("Last active", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>
                  <span className="sr-only">{t("Actions")}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {groups.released.map((channel) => {
                const address = findAgentConnectionAddressOf(addresses, channel.channelId);
                const behaviour = address !== null ? agentConnectionEffectiveBehaviourOf(address.behaviour) : null;
                const postingUse = isAgentConnectionAddressPostingUse(address?.postingUse) ? address.postingUse : "NONE";
                const label = agentConnectionSlackChannelLabel(channel.name);
                return (
                  <TableRow
                    key={channel.channelId}
                    data-channel-id={channel.channelId}
                    className={address !== null ? "cursor-pointer" : undefined}
                    onClick={(event) => {
                      if (address === null || (event.target as HTMLElement).closest("button,a") !== null) return;
                      setDrawer({ kind: "edit", address });
                    }}
                  >
                    <TableCell>
                      <span className="flex items-center gap-1.5 font-medium">
                        {label}
                        {channel.isPrivate === true && <Lock aria-label={t("Private channel")} className="size-3.5 text-muted-foreground" />}
                        {channel.isExternallyShared === true && <Globe aria-label={t("Shared with another organisation")} className="size-3.5 text-muted-foreground" />}
                        {channel.isArchived === true && (
                          <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                            <Archive aria-hidden className="size-3.5" />
                            {t("Archived", { context: "agent-connection-slack" })}
                          </span>
                        )}
                      </span>
                      {channel.memberCount != null && <span className="block text-xs text-muted-foreground">{t("%count% members", { replacements: { count: channel.memberCount } })}</span>}
                    </TableCell>
                    <TableCell className="text-sm">{behaviour !== null ? <AgentConnectionBehaviourBadge behaviour={behaviour} cooldownMinutes={agentConnectionWatchCooldownOf(address)} /> : "—"}</TableCell>
                    <TableCell className="text-sm">
                      {postingUse === "NONE" ? <span className="text-muted-foreground">—</span> : <span className="rounded-full border px-2 py-0.5 text-xs font-medium">{t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[postingUse].label, { context: "agent-connection-slack" })}</span>}
                    </TableCell>
                    <TableCell className="text-sm text-muted-foreground">{t(AGENT_CONNECTION_ADDRESS_AUDIENCE_SHORT_LABEL[address?.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL"], { context: "agent-connection-slack" })}</TableCell>
                    <TableCell className="text-sm whitespace-nowrap">
                      {teamNameOf(address?.agentSpaceId) !== null ? (
                        <span className="inline-flex items-center gap-1.5 font-medium">
                          <Users aria-hidden className="size-3.5 text-muted-foreground" />
                          {teamNameOf(address?.agentSpaceId)}
                        </span>
                      ) : (
                        <span className="text-muted-foreground">—</span>
                      )}
                    </TableCell>
                    {onOpenChannel !== undefined && <TableCell className="whitespace-nowrap">{conversationsCell(channel.channelId)}</TableCell>}
                    <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                      <AgentConnectionRelativeTime value={channel.lastActiveAt} fallback="—" />
                    </TableCell>
                    <TableCell className="text-right whitespace-nowrap">
                      {onOpenChannel !== undefined && address !== null && (
                        <Button type="button" variant="ghost" size="icon-sm" aria-label={t("Conversations in %channel%", { replacements: { channel: label } })} title={t("Conversations", { context: "agent-connection-slack" })} onClick={() => onOpenChannel(channel.channelId)}>
                          <MessagesSquare />
                        </Button>
                      )}
                      {address !== null && (
                        <Button type="button" variant="ghost" size="icon-sm" aria-label={t("Edit %channel%", { replacements: { channel: label } })} onClick={() => setDrawer({ kind: "edit", address })} disabled={!writesAllowed}>
                          <ChevronRight />
                        </Button>
                      )}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}

      {groups.joinedNotReleased.length > 0 && (
        <section className="space-y-2" aria-labelledby={`slack-joined-${connectionId}`} data-testid="agent-connection-slack-joined">
          <div className="flex flex-wrap items-baseline gap-x-3">
            <h3 id={`slack-joined-${connectionId}`} className="text-sm font-semibold">
              {t("Invited, but not added yet", { context: "agent-connection-slack" })}
            </h3>
            <span className="text-sm text-muted-foreground">{t("%botName% reads nothing here and does not answer", { replacements: { botName } })}</span>
          </div>
          <ul className="divide-y rounded-xl border">
            {groups.joinedNotReleased.map((channel) => (
              <li key={channel.channelId} className="flex flex-wrap items-center gap-3 p-3" data-channel-id={channel.channelId}>
                <span className="min-w-0 flex-1">
                  <span className="flex items-center gap-1.5 text-sm font-medium">
                    {agentConnectionSlackChannelLabel(channel.name)}
                    {channel.isPrivate === true && <Lock aria-label={t("Private channel")} className="size-3.5 text-muted-foreground" />}
                  </span>
                  {channel.botJoinedAt != null && (
                    <span className="block text-xs text-muted-foreground">
                      {t("Invited", { context: "agent-connection-slack" })} <AgentConnectionRelativeTime value={channel.botJoinedAt} fallback="" />
                    </span>
                  )}
                </span>
                <Button type="button" variant="outline" size="sm" onClick={() => setDrawer({ kind: "release", channelId: channel.channelId })} disabled={!writesAllowed}>
                  {t("Add", { context: "agent-connection-slack" })}
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {footer}

      <AgentConnectionSlackChannelDrawer
        connection={drawer !== null ? connection : null}
        channels={channels}
        botName={botName}
        address={drawer?.kind === "edit" ? drawer.address : null}
        initialChannelId={drawer?.kind === "release" ? drawer.channelId : null}
        onClose={() => setDrawer(null)}
      />
    </div>
  );
};
