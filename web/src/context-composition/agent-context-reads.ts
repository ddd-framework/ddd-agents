import type { AgentContextCompositionResponse, AgentInspectMessageArg, AgentSentPayloadResponse } from "./agent-inspect-context-types";

/** What a context read answers to the panel that renders it: the fields of a query result the panels read. */
export interface AgentContextQueryState<TData> {
  data?: TData;
  isLoading: boolean;
  isError: boolean;
  error?: unknown;
}

/** A query hook of a context read: one message of one conversation in, its state out. `skip` reads nothing. */
export type AgentContextQueryHook<TArg, TData> = (arg: TArg, options?: { skip?: boolean }) => AgentContextQueryState<TData>;

/**
 * The context reads a breakdown panel renders from, without any store: the admin entry's `AgentInspectContextApi`
 * (`createAgentInspectContextApi`, RTK Query) is one, the chat's `agentChatContextReadsOfClient` (the conversation
 * client) another. Without `useSentPayloadQuery` the chat's panel offers no sent payload.
 */
export interface AgentContextReads {
  /** The breakdown of one model call (`GET …/{conversationId}/messages/{messageId}/contextComposition`). */
  useContextCompositionQuery: AgentContextQueryHook<AgentInspectMessageArg, AgentContextCompositionResponse>;
  /** The request body of that model call (`GET …/sentPayload`). Optional. */
  useSentPayloadQuery?: AgentContextQueryHook<AgentInspectMessageArg, AgentSentPayloadResponse>;
}
