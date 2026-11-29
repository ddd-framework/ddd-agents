import { useEffect, useMemo, useSyncExternalStore } from "react";
import type { ConversationTraceLevel, ConversationTurnTrace } from "../../contract/conversation-trace";
import type { AgentsChatState } from "../store/agents-chat-state";
import { useAgentsChatSelector, useOptionalAgentsChatStore } from "../store/use-agents-chat-store";
import { type ConversationTraceClient, type ConversationTraceState, getConversationTraceLoader } from "./conversation-trace-loader";

// The hooks over the trace loader: one turn of a conversation, and the turns the loader holds of it.

/** Where the shown conversation stands: its message count and its newest message id, as one value. */
const selectConversationRevision = (state: AgentsChatState): string => {
  const messages = state.messages ?? [];
  return `${messages.length}:${messages[messages.length - 1]?.id ?? ""}`;
};

/**
 * Where the conversation of the chat around this component stands, for the loader's reads after a change: the given
 * value, else the message count and newest message id of the chat's own store; null outside a chat.
 */
export const useConversationTraceRevision = (conversationRevision?: string | number | null): string | number | null => {
  const chatStore = useOptionalAgentsChatStore();
  const storeRevision = useAgentsChatSelector(chatStore, selectConversationRevision, "");
  if (conversationRevision !== undefined && conversationRevision !== null) return conversationRevision;
  return chatStore === null ? null : storeRevision;
};

export interface UseConversationTurnTraceOptions {
  client: ConversationTraceClient;
  conversationId: number;
  /** The message that started the turn; null (an optimistic message without an id yet) reads nothing. */
  turnMessageId: number | null;
  level: ConversationTraceLevel;
  /** The turn runs: the loader follows it until this turns false. */
  isLive: boolean;
  pollIntervalMs?: number;
  /** A value that changes with every new message of the conversation; default: read from the chat's store. */
  conversationRevision?: string | number | null;
}

export interface ConversationTurnTraceRead {
  /** The trace of the turn; null while it is not read, when the message started none, and after a failed read. */
  turn: ConversationTurnTrace | null;
  /** The loader's state of the conversation. */
  state: ConversationTraceState;
  /** Reads the changed turns now. */
  refresh: () => void;
}

/**
 * The trace of the turn one message started, read through the conversation's shared loader: every turn on screen
 * shares the loader's reads, a live turn is followed until it ends, and a change of the conversation reads again.
 */
export const useConversationTurnTrace = (options: UseConversationTurnTraceOptions): ConversationTurnTraceRead => {
  const { client, conversationId, turnMessageId, level, isLive, pollIntervalMs } = options;
  const loader = useMemo(() => getConversationTraceLoader(client, conversationId, { level }), [client, conversationId, level]);
  const state = useSyncExternalStore(loader.subscribe, loader.getState, loader.getState);
  const conversationRevision = useConversationTraceRevision(options.conversationRevision);

  useEffect(() => {
    if (conversationRevision !== null) loader.noteConversationRevision(conversationRevision);
  }, [loader, conversationRevision]);
  useEffect(() => (turnMessageId === null ? undefined : loader.requestTurn(turnMessageId)), [loader, turnMessageId]);
  useEffect(
    () => (turnMessageId === null || !isLive ? undefined : loader.followLiveTurn(turnMessageId, pollIntervalMs)),
    [loader, turnMessageId, isLive, pollIntervalMs],
  );

  // `state` is read so the turn is looked up again after every change the loader publishes.
  const turn = useMemo(() => (turnMessageId === null ? null : loader.findTurn(turnMessageId)), [loader, turnMessageId, state]);
  return { turn, state, refresh: () => loader.refresh() };
};

export interface UseConversationTracesOptions {
  client: ConversationTraceClient;
  /** The conversation; null reads nothing. */
  conversationId: number | null;
  level: ConversationTraceLevel;
  /** Follows the conversation while a turn runs in it (a sub-agent's trace, which no chat follows). Default false. */
  followsWhileLive?: boolean;
  pollIntervalMs?: number;
  conversationRevision?: string | number | null;
}

const NO_TRACE_STATE: ConversationTraceState = { turns: [], status: "idle", level: null, isRunLive: false, hasOlderTurns: false, totalTurnCount: null };
const subscribeToNothing = () => () => undefined;
const readNoTraceState = () => NO_TRACE_STATE;

/**
 * The turns the conversation's shared loader holds, the newest window at least: for a pane beside the chat (its
 * changed files, its sub-agents) and for the trace of a sub-agent's conversation.
 */
export const useConversationTraces = (options: UseConversationTracesOptions): ConversationTraceState => {
  const { client, conversationId, level, followsWhileLive = false, pollIntervalMs } = options;
  const loader = useMemo(
    () => (conversationId === null ? null : getConversationTraceLoader(client, conversationId, { level })),
    [client, conversationId, level],
  );
  const state = useSyncExternalStore(loader?.subscribe ?? subscribeToNothing, loader?.getState ?? readNoTraceState, loader?.getState ?? readNoTraceState);
  const conversationRevision = useConversationTraceRevision(options.conversationRevision);

  useEffect(() => loader?.requestNewestTurns(), [loader]);
  useEffect(() => {
    if (loader !== null && conversationRevision !== null) loader.noteConversationRevision(conversationRevision);
  }, [loader, conversationRevision]);
  const isFollowing = followsWhileLive && state.isRunLive;
  useEffect(() => (loader !== null && isFollowing ? loader.followChanges(pollIntervalMs) : undefined), [loader, isFollowing, pollIntervalMs]);
  return state;
};
