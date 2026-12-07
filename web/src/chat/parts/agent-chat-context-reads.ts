import { useEffect, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { AgentContextQueryState, AgentContextReads } from "../../context-composition/agent-context-reads";
import type { AgentContextCompositionResponse, AgentContextSegment, AgentInspectMessageArg } from "../../context-composition/agent-inspect-context-types";
import type { ConversationContextComposition } from "../../contract/conversation-trace";

/** The client read the chat's context panel takes its breakdown from. */
export type AgentChatContextClient = Pick<AgentsConversationClient, "getMessageContextComposition">;

const TOOL_SCHEMA_TYPES = new Set(["META_TOOL_SCHEMAS", "TOOL_SCHEMAS"]);
const MESSAGE_TYPES = new Set(["USER_MESSAGE", "ASSISTANT_MESSAGE", "TOOL_CALL", "TOOL_RESULT", "SIGNAL", "REPLY_LANGUAGE_CUE"]);

/** The segment type a flat segment's key names (`TOOL_RESULT:12` → `TOOL_RESULT`). */
const segmentTypeOfFlatKey = (key: string): string => {
  const separatorIndex = key.lastIndexOf(":");
  return separatorIndex > 0 ? key.slice(0, separatorIndex) : key;
};

/**
 * The breakdown of a client composition: the whole one the binding read (`breakdown`), else one built from the flat
 * segments (type, label and tokens, no texts), so a binding without the breakdown still draws the bar.
 */
export const agentContextCompositionResponseOfClient = (composition: ConversationContextComposition): AgentContextCompositionResponse => {
  if (composition.breakdown) return composition.breakdown;
  const systemSegments: AgentContextSegment[] = [];
  const toolSchemaSegments: AgentContextSegment[] = [];
  const messageSegments: AgentContextSegment[] = [];
  for (const flatSegment of composition.segments) {
    const type = segmentTypeOfFlatKey(flatSegment.key);
    const segment: AgentContextSegment = { type, label: flatSegment.label, tokenCount: flatSegment.tokens };
    (TOOL_SCHEMA_TYPES.has(type) ? toolSchemaSegments : MESSAGE_TYPES.has(type) ? messageSegments : systemSegments).push(segment);
  }
  return { composition: { systemSegments, toolSchemaSegments, messageSegments, isUnavailable: composition.segments.length === 0, isReconstructed: null } };
};

interface ClientReadState {
  key: string;
  data?: AgentContextCompositionResponse;
  error?: unknown;
}

const IDLE_STATE: AgentContextQueryState<AgentContextCompositionResponse> = { isLoading: false, isError: false };

const readsByClient = new WeakMap<AgentChatContextClient, AgentContextReads>();

/**
 * The context reads of a conversation client, for `AgentChatContextPanel` and `AgentChatContextDialog` in a host
 * without the admin UI: the breakdown through `getMessageContextComposition` (the read of the context ring), no sent
 * payload. One object per client, so its hooks stay the same between renders.
 */
export const agentChatContextReadsOfClient = (client: AgentChatContextClient): AgentContextReads => {
  const known = readsByClient.get(client);
  if (known) return known;
  const useContextCompositionQuery = (arg: AgentInspectMessageArg, options?: { skip?: boolean }): AgentContextQueryState<AgentContextCompositionResponse> => {
    const key = `${arg.conversationId}:${arg.messageId}`;
    const isSkipped = options?.skip === true || !client.getMessageContextComposition;
    const [state, setState] = useState<ClientReadState | null>(null);
    useEffect(() => {
      const readComposition = client.getMessageContextComposition;
      if (isSkipped || !readComposition) return undefined;
      let isCurrent = true;
      readComposition(Number(arg.conversationId), Number(arg.messageId))
        .then((composition) => {
          if (isCurrent) setState({ key, data: agentContextCompositionResponseOfClient(composition) });
        })
        .catch((error: unknown) => {
          if (isCurrent) setState({ key, error: error ?? new Error("The context composition could not be read") });
        });
      return () => {
        isCurrent = false;
      };
      // the key carries both ids
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key, isSkipped]);
    if (isSkipped) return IDLE_STATE;
    if (state === null || state.key !== key) return { isLoading: true, isError: false };
    return state.error !== undefined ? { isLoading: false, isError: true, error: state.error } : { isLoading: false, isError: false, data: state.data };
  };
  const reads: AgentContextReads = { useContextCompositionQuery };
  readsByClient.set(client, reads);
  return reads;
};
