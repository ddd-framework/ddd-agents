import { MetricGrid, MetricTile } from "@mgamadeus/ddd-admin-ui/data";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FilterSelect, SearchField } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { MessagesSquare } from "lucide-react";
import { type ReactNode, useCallback, useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_CHAT_RANGE_LABEL,
  AGENT_CONNECTION_CHAT_RANGES,
  AGENT_CONNECTION_CHAT_SCOPE_LABEL,
  AGENT_CONNECTION_CHAT_SCOPES,
  AGENT_CONNECTION_CHAT_STATE,
  AGENT_CONNECTION_CHAT_STATES,
  type AgentConnectionChatRange,
  agentConnectionChatCooldownEndOf,
  agentConnectionChatFilterChoicesOf,
  agentConnectionChatRangeFromOf,
  filterAgentConnectionChatConversations,
  isAgentConnectionChatRange,
  isAgentConnectionChatScope,
  isAgentConnectionChatState,
  sortAgentConnectionChatConversations,
} from "./agent-connection-chat";
import { agentConnectionSlackChannelLabel, agentConnectionWatchCooldownOf, findAgentConnectionAddressOf } from "./agent-connection-slack";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionAddress, AgentConnectionChatConversationSummary, AgentConnectionSlackChannelsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionChatConversationsTable, useAgentConnectionChatTimeFormat } from "./AgentConnectionChatParts";
import { AgentConnectionRelativeTime } from "./connection-parts";
import { NO_SLACK_WORKSPACE_QUERY } from "./AgentConnectionSlackChannelsTab";

/** The most conversations one list asks for. */
export const AGENT_CONNECTION_CHAT_LIST_LIMIT = 200;

/** Refreshes running conversations every half minute while a list or a conversation is open. */
export const AGENT_CONNECTION_CHAT_POLLING_MS = 30_000;

/** Stands in for the chat list of an api object without it: nothing to show. */
export const NO_CHAT_CONVERSATIONS_QUERY: NonNullable<AgentConnectionsApi["useAgentConnectionChatConversationsQuery"]> = () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/**
 * The quiet line under a conversation's state: when a WATCH channel conversation ends without a new mention, that a
 * thread lives, when one ended, that an ALWAYS channel keeps one conversation.
 */
export const useAgentConnectionChatStateNote = (addresses: readonly AgentConnectionAddress[]): ((summary: AgentConnectionChatConversationSummary) => ReactNode) => {
  const { t } = useTranslate();
  const { time } = useAgentConnectionChatTimeFormat();
  return useCallback(
    (summary: AgentConnectionChatConversationSummary): ReactNode => {
      if (summary.state === "LASTING") return t("one conversation for the channel", { context: "agent-connection-chat" });
      if (summary.state === "ENDED") {
        return (
          <>
            {t("ended", { context: "agent-connection-chat-note" })} <AgentConnectionRelativeTime value={summary.endedAt ?? summary.lastAgentActivityAt} fallback="" />
          </>
        );
      }
      if (summary.scope === "THREAD") return t("the thread lives", { context: "agent-connection-chat" });
      const address = findAgentConnectionAddressOf(addresses, summary.channelId);
      const end = agentConnectionChatCooldownEndOf(summary, address, agentConnectionWatchCooldownOf(address));
      return end !== null ? t("ends %time% without a new mention", { context: "agent-connection-chat", replacements: { time: time(end) } }) : null;
    },
    [addresses, t, time],
  );
};

export interface AgentConnectionChatConversationsTabProps {
  connection: AgentConnectionSummary;
  /** Opens one conversation (`agentConnectionThreadId`). */
  onOpenConversation: (conversationId: number) => void;
}

/**
 * Every chat conversation of the agent's Slack bot: search over what it is about, the channel and the person;
 * filters channel, kind, state, person, model and time range (the server filters, the search is the browser's); the
 * head numbers of the listed conversations (running, today, answers today, read silently, "not for you", cost today);
 * the table, newest first, a row opens the conversation. Running conversations refresh every half minute.
 */
export const AgentConnectionChatConversationsTab = ({ connection, onOpenConversation }: AgentConnectionChatConversationsTabProps) => {
  const { t } = useTranslate();
  const { api, chat } = useAgentConnectionsContext();
  const connectionId = connection.connectionId;
  const { money } = useAgentConnectionChatTimeFormat();
  const [searchTerm, setSearchTerm] = useState("");
  const [channelId, setChannelId] = useState("");
  const [scope, setScope] = useState("");
  const [state, setState] = useState("");
  const [accountId, setAccountId] = useState("");
  const [aiModelName, setAiModelName] = useState("");
  const [range, setRange] = useState<AgentConnectionChatRange>("7");
  const from = useMemo(() => agentConnectionChatRangeFromOf(range), [range]);

  const useConversations = api.useAgentConnectionChatConversationsQuery ?? NO_CHAT_CONVERSATIONS_QUERY;
  const query = useConversations(
    {
      connectionId,
      channelId: channelId || null,
      scope: isAgentConnectionChatScope(scope) ? scope : null,
      state: isAgentConnectionChatState(state) ? state : null,
      accountId: accountId === "" ? null : Number(accountId),
      aiModelName: aiModelName || null,
      from,
      limit: AGENT_CONNECTION_CHAT_LIST_LIMIT,
    },
    { pollingInterval: AGENT_CONNECTION_CHAT_POLLING_MS },
  );
  // the choices of person and model come from the unfiltered conversations of the range (one shared cache entry)
  const choicesQuery = useConversations({ connectionId, from, limit: AGENT_CONNECTION_CHAT_LIST_LIMIT });
  const useChannels = api.useAgentConnectionSlackChannelsQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackChannelsResponse>;
  const { currentData: channelsRead } = useChannels({ connectionId });
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const addresses = useMemo(() => wireElementsOf(detail?.addresses), [detail]);
  const stateNoteOf = useAgentConnectionChatStateNote(addresses);

  const conversations = useMemo(
    () => sortAgentConnectionChatConversations(filterAgentConnectionChatConversations(wireElementsOf(query.data?.conversations), searchTerm)),
    [query.data, searchTerm],
  );
  const choices = useMemo(() => agentConnectionChatFilterChoicesOf(wireElementsOf(choicesQuery.data?.conversations), chat.describeModelName), [choicesQuery.data, chat.describeModelName]);
  const channelChoices = useMemo(() => {
    const released = wireElementsOf(channelsRead?.channels).filter((channel) => (channel.addressId ?? null) !== null);
    const named = released.length > 0 ? released.map((channel) => ({ value: channel.channelId, label: agentConnectionSlackChannelLabel(channel.name) })) : addresses.map((address) => ({ value: String(address.externalAddress ?? ""), label: agentConnectionSlackChannelLabel(address.displayName ?? address.externalAddress) }));
    return named.filter((choice) => choice.value !== "").sort((left, right) => left.label.localeCompare(right.label));
  }, [channelsRead, addresses]);
  const metrics = query.data?.metrics ?? null;
  const isFiltered = searchTerm !== "" || channelId !== "" || scope !== "" || state !== "" || accountId !== "" || aiModelName !== "" || range !== "7";
  const resetFilters = () => {
    setSearchTerm("");
    setChannelId("");
    setScope("");
    setState("");
    setAccountId("");
    setAiModelName("");
    setRange("7");
  };

  if (api.useAgentConnectionChatConversationsQuery === undefined) {
    return <p className="text-sm text-muted-foreground">{t("This server does not list the conversations yet.", { context: "agent-connection-chat" })}</p>;
  }

  return (
    <div className="space-y-4" data-testid="agent-connection-chat-conversations-tab">
      <div className="flex flex-wrap items-end gap-2">
        <SearchField
          className="w-full sm:w-72"
          value={searchTerm}
          onChange={setSearchTerm}
          placeholder={t("Search in conversations", { context: "agent-connection-chat" })}
          aria-label={t("Search in conversations", { context: "agent-connection-chat" })}
        />
        <FilterSelect label={t("Channel", { context: "agent-connection-slack" })} value={channelId} onChange={setChannelId} options={channelChoices} allLabel={t("all", { context: "agent-connection-chat-filter" })} />
        <FilterSelect
          label={t("Kind", { context: "agent-connection-chat" })}
          value={scope}
          onChange={setScope}
          options={AGENT_CONNECTION_CHAT_SCOPES.map((value) => ({ value, label: t(AGENT_CONNECTION_CHAT_SCOPE_LABEL[value], { context: "agent-connection-chat" }) }))}
          allLabel={t("all", { context: "agent-connection-chat-filter" })}
        />
        <FilterSelect
          label={t("Status", { context: "agent-connection-chat" })}
          value={state}
          onChange={setState}
          options={AGENT_CONNECTION_CHAT_STATES.map((value) => ({ value, label: t(AGENT_CONNECTION_CHAT_STATE[value].label, { context: "agent-connection-chat-state" }) }))}
          allLabel={t("all", { context: "agent-connection-chat-filter" })}
        />
        <FilterSelect label={t("Person", { context: "agent-connection-chat" })} value={accountId} onChange={setAccountId} options={choices.people} allLabel={t("all", { context: "agent-connection-chat-filter" })} />
        <FilterSelect label={t("Model", { context: "agent-connection-chat" })} value={aiModelName} onChange={setAiModelName} options={choices.models} allLabel={t("all", { context: "agent-connection-chat-filter" })} />
        <FilterSelect
          label={t("Range", { context: "agent-connection-chat" })}
          value={range === "all" ? "" : range}
          onChange={(value) => setRange(isAgentConnectionChatRange(value) ? value : "all")}
          options={AGENT_CONNECTION_CHAT_RANGES.filter((value) => value !== "all").map((value) => ({ value, label: t(AGENT_CONNECTION_CHAT_RANGE_LABEL[value], { context: "agent-connection-chat-range" }) }))}
          allLabel={t("All time", { context: "agent-connection-chat-range" })}
        />
        {isFiltered && (
          <Button type="button" variant="link" size="sm" className="ml-auto" onClick={resetFilters}>
            {t("Reset filters", { context: "agent-connection-chat" })}
          </Button>
        )}
      </div>

      <MetricGrid>
        <MetricTile size="compact" label={t("running now", { context: "agent-connection-chat-metric" })} value={metrics?.running ?? 0} isLoading={query.isLoading} />
        <MetricTile size="compact" label={t("conversations today", { context: "agent-connection-chat-metric" })} value={metrics?.today ?? 0} isLoading={query.isLoading} />
        <MetricTile size="compact" label={t("answers today", { context: "agent-connection-chat-metric" })} value={metrics?.answersToday ?? 0} isLoading={query.isLoading} />
        <MetricTile size="compact" label={t("read along silently", { context: "agent-connection-chat-metric" })} value={metrics?.silentlyReadToday ?? 0} isLoading={query.isLoading} />
        <MetricTile size="compact" label={t("“not for you”", { context: "agent-connection-chat-metric" })} value={metrics?.correctionsToday ?? 0} isLoading={query.isLoading} />
        <MetricTile size="compact" label={t("cost today", { context: "agent-connection-chat-metric" })} value={money(metrics?.costTodayInUSD)} isLoading={query.isLoading} />
      </MetricGrid>

      {query.data?.schemaMissingNote ? (
        <StatusCallout
          tone="warning"
          title={t("The conversations need the database changes of this version", { context: "agent-connection-chat" })}
          description={
            <span title={query.data.schemaMissingNote}>
              {t("Until the database changes are applied, no conversation is shown here.", { context: "agent-connection-chat" })}
            </span>
          }
        />
      ) : query.isError ? (
        <StatusCallout tone="warning" title={t("The conversations could not be loaded", { context: "agent-connection-chat" })} />
      ) : query.isLoading ? (
        <p className="text-sm text-muted-foreground">{t("Loading conversations", { context: "agent-connection-chat" })}</p>
      ) : conversations.length === 0 ? (
        <div className="flex flex-col items-center gap-2 rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
          <MessagesSquare aria-hidden className="size-6" />
          {isFiltered ? t("No conversation matches.", { context: "agent-connection-chat" }) : t("No conversation in this range yet.", { context: "agent-connection-chat" })}
        </div>
      ) : (
        <AgentConnectionChatConversationsTable
          aria-label={t("Conversations", { context: "agent-connection-chat" })}
          conversations={conversations}
          stateNoteOf={stateNoteOf}
          workspaceUrl={query.data?.workspaceUrl ?? null}
          describeModelName={chat.describeModelName}
          onOpenConversation={(summary) => onOpenConversation(summary.agentConnectionThreadId)}
        />
      )}
      {conversations.length >= AGENT_CONNECTION_CHAT_LIST_LIMIT && (
        <p className="text-xs text-muted-foreground">{t("The newest %count% conversations; narrow the filters to see older ones.", { context: "agent-connection-chat", replacements: { count: AGENT_CONNECTION_CHAT_LIST_LIMIT } })}</p>
      )}
    </div>
  );
};
