import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { Archive, Globe, Lock, Pencil, Plus, RefreshCw } from "lucide-react";
import { useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL,
  AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT,
  AGENT_CONNECTION_ADDRESS_POSTING_TEXT,
  agentConnectionSlackChannelLabel,
  findAgentConnectionAddressOf,
  groupAgentConnectionSlackChannels,
  isAgentConnectionAddressBehaviour,
  isAgentConnectionAddressPostingUse,
} from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionAddress, AgentConnectionSlackChannelsResponse, AgentConnectionSlackWorkspaceArg, AgentConnectionSlackWorkspaceRead, AgentConnectionSummary } from "./agent-connections-types";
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
}

/**
 * The channels of the agent's Slack bot: the released ones as a table (channel with private mark and members, what the
 * bot does there, what it posts on its own, whom it answers, the right a linked admin needs, last activity, edit); below
 * them the channels the bot is in but that are not released yet, each with "Release", and how to invite the bot into
 * another one (`/invite @<bot>`). The workspace read is cached on the server; "Refresh" asks Slack again.
 */
export const AgentConnectionSlackChannelsTab = ({ connection }: AgentConnectionSlackChannelsTabProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed } = useAgentConnectionsContext();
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

  const askSlackAgain = () => {
    if (!refresh) setRefresh(true);
    else void channelsQuery.refetch();
  };

  const rightLabelOf = (address: AgentConnectionAddress | null) =>
    address?.requiredAccountRight ? address.requiredAccountRight : t("All linked admins", { context: "agent-connection-slack" });

  return (
    <div className="space-y-4" data-testid="agent-connection-slack-channels">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-muted-foreground">{t("Where %botName% answers and posts.", { replacements: { botName } })}</p>
        <div className="flex gap-2">
          <Button type="button" variant="outline" size="sm" onClick={askSlackAgain} disabled={channelsQuery.isFetching}>
            <RefreshCw aria-hidden className={channelsQuery.isFetching ? "animate-spin" : undefined} />
            {t("Refresh")}
          </Button>
          <Button type="button" size="sm" onClick={() => setDrawer({ kind: "release", channelId: null })} disabled={!writesAllowed || channelsQuery.currentData === undefined}>
            <Plus aria-hidden />
            {t("Release a channel", { context: "agent-connection-slack" })}
          </Button>
        </div>
      </div>

      <AgentConnectionSlackWorkspaceNotice workspaceRead={channelsQuery.currentData?.workspaceRead} onRefresh={askSlackAgain} refreshing={channelsQuery.isFetching} />

      {isLoading ? (
        <p className="text-sm text-muted-foreground">{t("Loading channels")}</p>
      ) : groups.released.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("No channel is released yet.", { context: "agent-connection-slack" })}</p>
      ) : (
        <div className="overflow-x-auto rounded-xl border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("Channel", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("What %botName% does here", { replacements: { botName } })}</TableHead>
                <TableHead>{t("Posts on its own", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Answers", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Right", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>{t("Last active", { context: "agent-connection-slack" })}</TableHead>
                <TableHead>
                  <span className="sr-only">{t("Actions")}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {groups.released.map((channel) => {
                const address = findAgentConnectionAddressOf(addresses, channel.channelId);
                const behaviour = isAgentConnectionAddressBehaviour(address?.behaviour) ? address.behaviour : null;
                const postingUse = isAgentConnectionAddressPostingUse(address?.postingUse) ? address.postingUse : "NONE";
                const label = agentConnectionSlackChannelLabel(channel.name);
                return (
                  <TableRow key={channel.channelId} data-channel-id={channel.channelId}>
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
                    <TableCell className="text-sm">{behaviour !== null ? t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[behaviour].label, { context: "agent-connection-slack" }) : "—"}</TableCell>
                    <TableCell className="text-sm">{t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[postingUse].label, { context: "agent-connection-slack" })}</TableCell>
                    <TableCell className="text-sm">{t(AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL[address?.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL"], { context: "agent-connection-slack" })}</TableCell>
                    <TableCell className="text-sm text-muted-foreground">{rightLabelOf(address)}</TableCell>
                    <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                      <AgentConnectionRelativeTime value={channel.lastActiveAt} fallback="—" />
                    </TableCell>
                    <TableCell className="text-right">
                      {address !== null && (
                        <Button type="button" variant="ghost" size="icon-sm" aria-label={t("Edit %channel%", { replacements: { channel: label } })} onClick={() => setDrawer({ kind: "edit", address })} disabled={!writesAllowed}>
                          <Pencil />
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
          <h3 id={`slack-joined-${connectionId}`} className="text-sm font-semibold">
            {t("%botName% is in these channels, not released yet", { replacements: { botName } })}
          </h3>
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
                  {t("Release", { context: "agent-connection-slack" })}
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}

      {botName !== "" && (
        <StatusCallout
          tone="info"
          size="compact"
          title={t("Missing a channel?", { context: "agent-connection-slack" })}
          description={
            <span>
              {t("Invite %botName% into it first:", { replacements: { botName } })} <AgentConnectionSlackInviteHint botName={botName} />
            </span>
          }
        />
      )}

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
