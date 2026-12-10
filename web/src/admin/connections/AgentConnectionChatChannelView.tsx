import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Clock, ExternalLink, Eye, Pencil } from "lucide-react";
import { useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  type AgentConnectionChatTimeline,
  agentConnectionChatCooldownEndOf,
  agentConnectionChatLastMomentOf,
  agentConnectionSlackChannelHref,
  buildAgentConnectionChatTimeline,
  isAgentConnectionChatToday,
  sortAgentConnectionChatConversations,
} from "./agent-connection-chat";
import {
  AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL,
  AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT,
  AGENT_CONNECTION_ADDRESS_POSTING_TEXT,
  AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES,
  agentConnectionEffectiveBehaviourOf,
  agentConnectionSlackChannelLabel,
  agentConnectionWatchCooldownOf,
  findAgentConnectionAddressOf,
  isAgentConnectionAddressPostingUse,
} from "./agent-connection-slack";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionAddressBehaviour, AgentConnectionChatConversationSummary, AgentConnectionSlackChannelsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AGENT_CONNECTION_CHAT_LIST_LIMIT, AGENT_CONNECTION_CHAT_POLLING_MS, useAgentConnectionChatStateNote } from "./AgentConnectionChatConversationsTab";
import { AgentConnectionChatChannelChip, AgentConnectionChatConversationsTable, useAgentConnectionChatTimeFormat } from "./AgentConnectionChatParts";
import { AgentConnectionSlackChannelDrawer } from "./AgentConnectionSlackChannelDrawer";
import { NO_SLACK_WORKSPACE_QUERY } from "./AgentConnectionSlackChannelsTab";
import { ProviderMark } from "./connection-logos";

/** Stands in for the channel conversations of an api object without them. */
const NO_CHANNEL_CONVERSATIONS_QUERY: NonNullable<AgentConnectionsApi["useAgentConnectionChatChannelConversationsQuery"]> = () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/** How many earlier conversations show before "Show all". */
const EARLIER_PREVIEW_COUNT = 5;

/** A cooldown in words: a choice of the form ("1 h"), else the minutes. */
export const useAgentConnectionCooldownLabel = (): ((minutes: number) => string) => {
  const { t } = useTranslate();
  return (minutes) => {
    const choice = AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES.find((candidate) => candidate.minutes === minutes);
    return choice !== undefined ? t(choice.label, { context: "agent-connection-slack" }) : t("%minutes% min", { context: "agent-connection-slack", replacements: { minutes } });
  };
};

/** The behaviour of a channel as a badge (eye or clock, the cooldown after a WATCH). */
export const AgentConnectionBehaviourBadge = ({ behaviour, cooldownMinutes }: { behaviour: AgentConnectionAddressBehaviour; cooldownMinutes: number }) => {
  const { t } = useTranslate();
  const cooldownLabel = useAgentConnectionCooldownLabel();
  const Icon = behaviour === "WATCH" ? Clock : Eye;
  return (
    <span
      className={cn(
        "inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap",
        behaviour === "ALWAYS" ? "bg-primary/15 text-primary-emphasis" : behaviour === "WATCH" ? "bg-info/10 text-info" : "bg-muted text-muted-foreground",
      )}
    >
      <Icon aria-hidden className="size-3.5" />
      {t(AGENT_CONNECTION_ADDRESS_BEHAVIOUR_TEXT[behaviour].label, { context: "agent-connection-slack" })}
      {behaviour === "WATCH" && <span className="font-normal">· {cooldownLabel(cooldownMinutes)}</span>}
    </span>
  );
};

/** The day of a channel as a bar: done conversations, the running one and its cooldown, three times under it. */
const ChannelTimeline = ({ timeline }: { timeline: AgentConnectionChatTimeline }) => {
  const { t } = useTranslate();
  const { time } = useAgentConnectionChatTimeFormat();
  const span = timeline.end.getTime() - timeline.start.getTime();
  const position = (date: Date) => Math.min(100, Math.max(0, ((date.getTime() - timeline.start.getTime()) / span) * 100));
  const middle = new Date(timeline.start.getTime() + span / 2);
  return (
    <div className="mt-4" data-testid="agent-connection-chat-timeline">
      <div className="relative h-8 overflow-hidden rounded-lg bg-muted/60" role="img" aria-label={t("The conversations of today on a time line", { context: "agent-connection-chat" })}>
        {timeline.segments.map((segment) => {
          const left = position(segment.start);
          const width = Math.max(1.5, position(segment.end) - left);
          const label =
            segment.kind === "cooldown"
              ? t("cooldown until %time%", { context: "agent-connection-chat", replacements: { time: time(segment.end) } })
              : `${segment.kind === "running" ? t("since %time%", { context: "agent-connection-chat", replacements: { time: time(segment.start) } }) : `${time(segment.start)} – ${time(segment.end)}`}${segment.summary.title ? ` · ${segment.summary.title}` : ""}`;
          return (
            <span
              key={`${segment.kind}-${segment.summary.agentConnectionThreadId}`}
              title={label}
              className={cn(
                "absolute top-1 bottom-1 flex items-center overflow-hidden rounded-md px-2 text-[11px] font-medium whitespace-nowrap",
                segment.kind === "done" && "bg-muted-foreground/20 text-foreground",
                segment.kind === "running" && "bg-primary text-primary-foreground",
                segment.kind === "cooldown" && "border border-dashed border-primary/60 bg-primary/10 text-primary-emphasis",
              )}
              style={{ left: `${left}%`, width: `${width}%` }}
            >
              <span className="truncate">{label}</span>
            </span>
          );
        })}
      </div>
      <div className="mt-1 flex justify-between text-[11px] text-muted-foreground">
        <span>{time(timeline.start)}</span>
        <span>{time(middle)}</span>
        <span>{time(timeline.end)}</span>
      </div>
    </div>
  );
};

export interface AgentConnectionChatChannelViewProps {
  connection: AgentConnectionSummary;
  channelId: string;
  onOpenConversation: (conversationId: number) => void;
}

/**
 * The conversations of one channel: the channel's head ("Open in Slack", "Settings" opens its release), the
 * rule the agent follows there (behaviour with cooldown, what it posts on its own, who reads along) with today's
 * timeline (done conversations, the running one, its cooldown), then today's conversations and the earlier ones, threads
 * indented under their channel. Refreshes every half minute.
 */
export const AgentConnectionChatChannelView = ({ connection, channelId, onOpenConversation }: AgentConnectionChatChannelViewProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, chat, texts } = useAgentConnectionsContext();
  const connectionId = connection.connectionId;
  const useChannelConversations = api.useAgentConnectionChatChannelConversationsQuery ?? NO_CHANNEL_CONVERSATIONS_QUERY;
  const query = useChannelConversations({ connectionId, channelId, limit: AGENT_CONNECTION_CHAT_LIST_LIMIT }, { pollingInterval: AGENT_CONNECTION_CHAT_POLLING_MS });
  const useChannels = api.useAgentConnectionSlackChannelsQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackChannelsResponse>;
  const { currentData: channelsRead } = useChannels({ connectionId });
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const addresses = useMemo(() => wireElementsOf(detail?.addresses), [detail]);
  const channels = useMemo(() => wireElementsOf(channelsRead?.channels), [channelsRead]);
  const address = findAgentConnectionAddressOf(addresses, channelId);
  const channel = channels.find((candidate) => candidate.channelId === channelId) ?? null;
  const botName = channelsRead?.botName ?? texts.agentName;
  const stateNoteOf = useAgentConnectionChatStateNote(addresses);
  const cooldownLabel = useAgentConnectionCooldownLabel();
  const [showAllEarlier, setShowAllEarlier] = useState(false);
  const [isEditing, setIsEditing] = useState(false);

  const behaviour = agentConnectionEffectiveBehaviourOf(address?.behaviour);
  const cooldownMinutes = agentConnectionWatchCooldownOf(address);
  const postingUse = isAgentConnectionAddressPostingUse(address?.postingUse) ? address.postingUse : "NONE";
  const label = agentConnectionSlackChannelLabel(channel?.name ?? address?.displayName ?? channelId);

  const conversations = useMemo(() => sortAgentConnectionChatConversations(wireElementsOf(query.data?.conversations)), [query.data]);
  const channelHref = agentConnectionSlackChannelHref(query.data?.workspaceUrl, channelId);
  const { today, earlier } = useMemo(() => {
    const now = new Date();
    const groups: { today: AgentConnectionChatConversationSummary[]; earlier: AgentConnectionChatConversationSummary[] } = { today: [], earlier: [] };
    for (const summary of conversations) {
      if (summary.state !== "ENDED" || isAgentConnectionChatToday(agentConnectionChatLastMomentOf(summary), now)) groups.today.push(summary);
      else groups.earlier.push(summary);
    }
    return groups;
  }, [conversations]);
  const timeline = useMemo(() => buildAgentConnectionChatTimeline(conversations, (summary) => agentConnectionChatCooldownEndOf(summary, address, cooldownMinutes)), [conversations, address, cooldownMinutes]);
  const countLine = (summaries: readonly AgentConnectionChatConversationSummary[]) => {
    const threads = summaries.filter((summary) => summary.scope === "THREAD").length;
    const channelConversations = summaries.length - threads;
    const parts: string[] = [];
    if (channelConversations > 0)
      parts.push(channelConversations === 1 ? t("1 channel conversation", { context: "agent-connection-chat" }) : t("%count% channel conversations", { context: "agent-connection-chat", replacements: { count: channelConversations } }));
    if (threads > 0) parts.push(threads === 1 ? t("1 thread", { context: "agent-connection-chat" }) : t("%count% threads", { context: "agent-connection-chat", replacements: { count: threads } }));
    return parts.join(" · ");
  };

  const ruleSentence =
    behaviour === "WATCH"
      ? t("A conversation starts with @%botName% or a reply to %botName% and ends %cooldown% after its last message or mention.", { context: "agent-connection-chat", replacements: { botName, cooldown: cooldownLabel(cooldownMinutes) } })
      : behaviour === "ALWAYS"
        ? t("%botName% reads every message and stays in one lasting conversation. A thread with %botName% is a conversation of its own.", { context: "agent-connection-chat", replacements: { botName } })
        : t("%botName% never answers here and does not read along.", { context: "agent-connection-chat", replacements: { botName } });

  return (
    <div className="space-y-4" data-testid="agent-connection-chat-channel" data-channel-id={channelId}>
      <div className="flex flex-wrap items-center gap-3">
        <ProviderMark provider={connection.provider} />
        <div className="min-w-0 flex-1 basis-48">
          <h2 className="text-lg font-semibold">
            <AgentConnectionChatChannelChip label={label} channelId={channelId} isPrivate={channel?.isPrivate === true} />
          </h2>
          <p className="truncate text-sm text-muted-foreground">
            {channel?.memberCount != null && <>{t("%count% members", { replacements: { count: channel.memberCount } })} · </>}
            {connection.name ?? connection.externalAddress ?? ""}
          </p>
        </div>
        {channelHref !== null ? (
          <Button asChild variant="outline" size="sm">
            <a href={channelHref} target="_blank" rel="noreferrer noopener">
              <ExternalLink aria-hidden />
              {t("Open in Slack", { context: "agent-connection-chat" })}
            </a>
          </Button>
        ) : null}
        {address !== null && (
          <Button type="button" variant="outline" size="sm" onClick={() => setIsEditing(true)} disabled={!writesAllowed}>
            <Pencil aria-hidden />
            {t("Settings", { context: "agent-connection-chat" })}
          </Button>
        )}
      </div>

      <section className="rounded-xl border p-4 sm:px-5" aria-label={t("What %botName% does here", { replacements: { botName } })}>
        <div className="flex flex-wrap items-center gap-3">
          {address !== null ? (
            <AgentConnectionBehaviourBadge behaviour={behaviour} cooldownMinutes={cooldownMinutes} />
          ) : detail !== undefined ? (
            <span className="text-sm text-muted-foreground">{t("Not released", { context: "agent-connection-chat" })}</span>
          ) : null}
          <span className="min-w-0 flex-1 basis-64 text-sm text-muted-foreground">{address !== null ? ruleSentence : null}</span>
          {address !== null && (
            <span className="inline-flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
              <span className="rounded-full border px-2 py-0.5">
                {postingUse === "NONE"
                  ? t("Posts nothing on its own", { context: "agent-connection-chat" })
                  : t("Posts: %use%", { context: "agent-connection-chat", replacements: { use: t(AGENT_CONNECTION_ADDRESS_POSTING_TEXT[postingUse].label, { context: "agent-connection-slack" }) } })}
              </span>
              <span>{t(AGENT_CONNECTION_ADDRESS_AUDIENCE_LABEL[address.audience === "EXTERNAL" ? "EXTERNAL" : "INTERNAL"], { context: "agent-connection-slack" })}</span>
            </span>
          )}
        </div>
        {timeline !== null && <ChannelTimeline timeline={timeline} />}
      </section>

      {query.isError ? (
        <StatusCallout tone="warning" title={t("The conversations could not be loaded", { context: "agent-connection-chat" })} />
      ) : query.isLoading ? (
        <p className="text-sm text-muted-foreground">{t("Loading conversations", { context: "agent-connection-chat" })}</p>
      ) : conversations.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("No conversation in this channel yet.", { context: "agent-connection-chat" })}</p>
      ) : (
        <>
          {today.length > 0 && (
            <section className="space-y-2">
              <div className="flex flex-wrap items-baseline gap-x-3">
                <h3 className="text-base font-semibold">{t("Today", { context: "agent-connection-chat-group" })}</h3>
                <span className="text-sm text-muted-foreground">{countLine(today)}</span>
              </div>
              <AgentConnectionChatConversationsTable
                aria-label={t("Today", { context: "agent-connection-chat-group" })}
                conversations={today}
                showChannel={false}
                stateNoteOf={stateNoteOf}
          workspaceUrl={query.data?.workspaceUrl ?? null}
                describeModelName={chat.describeModelName}
                onOpenConversation={(summary) => onOpenConversation(summary.agentConnectionThreadId)}
              />
            </section>
          )}
          {earlier.length > 0 && (
            <section className="space-y-2">
              <div className="flex flex-wrap items-baseline gap-x-3">
                <h3 className="text-base font-semibold">{t("Earlier", { context: "agent-connection-chat-group" })}</h3>
                <span className="text-sm text-muted-foreground">{countLine(earlier)}</span>
                {earlier.length > EARLIER_PREVIEW_COUNT && !showAllEarlier && (
                  <Button type="button" variant="link" size="sm" className="ml-auto" onClick={() => setShowAllEarlier(true)}>
                    {t("Show all", { context: "agent-connection-chat" })}
                  </Button>
                )}
              </div>
              <AgentConnectionChatConversationsTable
                aria-label={t("Earlier", { context: "agent-connection-chat-group" })}
                conversations={showAllEarlier ? earlier : earlier.slice(0, EARLIER_PREVIEW_COUNT)}
                showChannel={false}
                stateNoteOf={stateNoteOf}
          workspaceUrl={query.data?.workspaceUrl ?? null}
                describeModelName={chat.describeModelName}
                onOpenConversation={(summary) => onOpenConversation(summary.agentConnectionThreadId)}
              />
            </section>
          )}
        </>
      )}

      <AgentConnectionSlackChannelDrawer connection={isEditing ? connection : null} channels={channels} botName={botName} address={isEditing ? address : null} onClose={() => setIsEditing(false)} />
    </div>
  );
};
