import type { InjectableBaseApi } from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { mapWireConversationActivity, mapWireStepConfirmation } from "../../client/http/agents-http-mappers";
import type { WireConversationActivityResponse } from "../../client/http/agents-http-wire";
import { createReadOnlyConversationClient } from "../../chat/transcript/read-only-conversation-client";
import { AgentsClientError, type AgentsConversation, type ConversationActivity, type ConversationStepConfirmation } from "../../contract/conversation";
import { type InjectedQueryDispatch, readInjectedQuery } from "../wire/injected-query-read";
import { createAgentInspectApi } from "./agent-inspect-api";
import type { AgentInspectConversationResponse, AgentInspectRealtimeTokenResponse, AgentInspectStepConfirmationResponse } from "./agent-inspect-types";

export interface CreateAgentInspectReadClientOptions {
  /** The host's RTK Query api (the one `createAgentInspectApi` injected into). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts the inspection trait (`/api/admin/ai/agentInspect`). */
  apiPrefix: string;
  /** The host store's dispatch: the client's reads run through the host's base query (session, headers). */
  dispatch: InjectedQueryDispatch;
  /**
   * The change signal of a conversation for the inspector (the host's realtime transport over
   * `readAgentInspectRealtimeToken`); without it the inspection reads at an interval while a turn runs.
   */
  subscribeToConversationChanges?: AgentsConversationClient["subscribeToConversationChanges"];
}

/**
 * The read-only conversation client of the inspection (`ConversationTranscriptScope` of the "Conversation" tab): the
 * widgets of the transcript read a stored step through the inspection's own route (`GET /{id}/stepConfirmations/{id}`,
 * behind the inspection's access hook, with who answered it) and follow the change signal of the inspector's grant;
 * every write refuses, no owner route is used.
 */
export const createAgentInspectReadClient = ({ baseApi, apiPrefix, dispatch, subscribeToConversationChanges }: CreateAgentInspectReadClientOptions): AgentsConversationClient => {
  // injects the inspection's operations (once per api and prefix) so their endpoints can be run
  createAgentInspectApi({ baseApi, apiPrefix });
  return createReadOnlyConversationClient({
    getStepConfirmation: async (conversationId: number, stepConfirmationId: number): Promise<ConversationStepConfirmation> => {
      const response = await readInjectedQuery<AgentInspectStepConfirmationResponse>(baseApi, dispatch, "adminUiAgentInspectStepConfirmation", { conversationId, stepConfirmationId });
      const stepConfirmation = mapWireStepConfirmation(response);
      if (stepConfirmation === null) throw new AgentsClientError("notFound", { httpStatus: 404 });
      return stepConfirmation;
    },
    // the running turn's step lines without a narrator call (the inspection's own route): looking costs no model call
    getConversationActivity: async (conversationId: number, turnMessageId?: number | null): Promise<ConversationActivity> =>
      mapWireConversationActivity(await readInjectedQuery<WireConversationActivityResponse>(baseApi, dispatch, "adminUiAgentInspectActivity", { conversationId, turnMessageId: turnMessageId ?? null })),
    subscribeToConversationChanges,
  });
};

/**
 * The run state of an inspected conversation as the chat's live updates read it (`AgentsConversation`), from the
 * inspection's header read: the fallback reader of a host's realtime transport and its poller.
 */
export const readAgentInspectRunState = async (
  { baseApi, apiPrefix, dispatch }: Pick<CreateAgentInspectReadClientOptions, "baseApi" | "apiPrefix" | "dispatch">,
  conversationId: number,
): Promise<AgentsConversation> => {
  createAgentInspectApi({ baseApi, apiPrefix });
  const response = await readInjectedQuery<AgentInspectConversationResponse>(baseApi, dispatch, "adminUiAgentInspectConversation", { conversationId });
  const header = response?.header ?? null;
  if (header === null) throw new AgentsClientError("notFound", { httpStatus: 404 });
  return {
    id: conversationId,
    agentSpaceKey: header.agentSpaceId ?? null,
    runState: (header.runState ?? null) as AgentsConversation["runState"],
    agentTurnOwedAt: null,
    title: header.title ?? null,
    titleManuallyEdited: false,
    summary: null,
    created: null,
    updated: null,
    purposeName: null,
    initiatorType: null,
    scheduleId: null,
    entryPointKey: null,
    progressSteps: [],
  };
};

/** The inspector's read grant of a conversation's change signal (`GET /{id}/realtimeToken`), for the host's transport. */
export const readAgentInspectRealtimeToken = (
  { baseApi, apiPrefix, dispatch }: Pick<CreateAgentInspectReadClientOptions, "baseApi" | "apiPrefix" | "dispatch">,
  conversationId: number,
): Promise<AgentInspectRealtimeTokenResponse> => {
  createAgentInspectApi({ baseApi, apiPrefix });
  return readInjectedQuery<AgentInspectRealtimeTokenResponse>(baseApi, dispatch, "adminUiAgentInspectRealtimeToken", { conversationId });
};
