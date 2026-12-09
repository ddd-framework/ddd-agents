import type { InjectableBaseApi } from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { mapWireConversationActivity, mapWireStepConfirmation } from "../../client/http/agents-http-mappers";
import type { WireConversationActivityResponse, WireStepConfirmationResponse } from "../../client/http/agents-http-wire";
import { createReadOnlyConversationClient } from "../../chat/transcript/read-only-conversation-client";
import { AgentsClientError, type ConversationActivity, type ConversationStepConfirmation } from "../../contract/conversation";
import type { AgentInspectRealtimeTokenResponse } from "../conversations/agent-inspect-types";
import { type InjectedQueryDispatch, readInjectedQuery } from "../wire/injected-query-read";
import { createAgentConnectionsApi } from "./agent-connections-api";
import type { AgentConnectionChatMessage, AgentConnectionChatMessageRendering } from "./agent-connections-types";

export interface CreateAgentConnectionChatReadClientOptions {
  /** The host's RTK Query api (the one `createAgentConnectionsApi` injected into). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentConnectionsTrait` (`/api/admin/agent-connections`). */
  apiPrefix: string;
  /** The host store's dispatch: the reads run through the host's base query (session, headers). */
  dispatch: InjectedQueryDispatch;
  connectionId: number;
  /** The chat conversation (`agentConnectionThreadId`). */
  conversationId: number;
  /** The change signal of the agent conversation behind it (the host's transport over `readAgentConnectionChatRealtimeToken`). */
  subscribeToConversationChanges?: AgentsConversationClient["subscribeToConversationChanges"];
  /**
   * Words how a step was answered in the chat (the route's `answeredVia`: `BUTTON` / `TEXT`, null when answered
   * elsewhere) for the card's outcome line; without it the card names no way.
   */
  describeAnswerVia?: (answeredVia: string | null) => string | null;
}

/**
 * The read-only conversation client of one chat conversation's transcript: a stored step reads through the
 * connection's own route (behind its access hook), the change signal is the host's; every write refuses.
 */
export const createAgentConnectionChatReadClient = ({
  baseApi,
  apiPrefix,
  dispatch,
  connectionId,
  conversationId,
  subscribeToConversationChanges,
  describeAnswerVia,
}: CreateAgentConnectionChatReadClientOptions): AgentsConversationClient => {
  createAgentConnectionsApi({ baseApi, apiPrefix });
  return createReadOnlyConversationClient({
    getStepConfirmation: async (_aiConversationId: number, stepConfirmationId: number): Promise<ConversationStepConfirmation> => {
      const response = await readInjectedQuery<WireStepConfirmationResponse>(baseApi, dispatch, "adminUiAgentConnectionChatStepConfirmation", { connectionId, conversationId, stepConfirmationId });
      const stepConfirmation = mapWireStepConfirmation(response);
      if (stepConfirmation === null) throw new AgentsClientError("notFound", { httpStatus: 404 });
      const answeredVia = describeAnswerVia?.(typeof response.answeredVia === "string" ? response.answeredVia : null) ?? null;
      return answeredVia !== null ? { ...stepConfirmation, answeredVia } : stepConfirmation;
    },
    // the running turn's step lines without a narrator call (the connection's own route): looking costs no model call
    getConversationActivity: async (_aiConversationId: number, turnMessageId?: number | null): Promise<ConversationActivity> =>
      mapWireConversationActivity(
        await readInjectedQuery<WireConversationActivityResponse>(baseApi, dispatch, "adminUiAgentConnectionChatActivity", { connectionId, conversationId, turnMessageId: turnMessageId ?? null }),
      ),
    subscribeToConversationChanges,
  });
};

/** The reader's grant of the change signal of a chat conversation's agent conversation (`GET …/realtimeToken`). */
export const readAgentConnectionChatRealtimeToken = (
  { baseApi, apiPrefix, dispatch }: Pick<CreateAgentConnectionChatReadClientOptions, "baseApi" | "apiPrefix" | "dispatch">,
  connectionId: number,
  conversationId: number,
): Promise<AgentInspectRealtimeTokenResponse> => {
  createAgentConnectionsApi({ baseApi, apiPrefix });
  return readInjectedQuery<AgentInspectRealtimeTokenResponse>(baseApi, dispatch, "adminUiAgentConnectionChatRealtimeToken", { connectionId, conversationId });
};

/**
 * A chat answer of an approval card (`STEP_APPROVED` / `STEP_CANCELLED`) whose row names nobody: the card's outcome
 * line names the stored answer (who, when, how), so the row adds nothing and is left out of the transcript.
 */
export const isAgentConnectionChatAnswerFoldedIntoCard = (message: AgentConnectionChatMessage, rendering: AgentConnectionChatMessageRendering | null): boolean =>
  (message.marker === "STEP_APPROVED" || message.marker === "STEP_CANCELLED") && !message.authorName && (rendering?.answersStepConfirmationId != null || message.authorAccountId != null);
