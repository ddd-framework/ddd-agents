import type { AgentUIState } from "../../ui/agent-ui-state";
import type { AgentUIClientBinding } from "../../ui/AgentUIClient";
import type { ClientToolAnswer } from "../../ui/client-tools";
import { acceptArrivedRealtimeMessage, type AgentRealtimeMessageDelivery } from "../../ui/realtime-arrival";
import { readWireSetElements } from "./agents-http-mappers";
import type { WireConversationRunStateResponse } from "./agents-http-wire";

/**
 * The `Agent.UI` part of the HTTP binding, as functions a host's own `AgentsConversationClient` calls over the same
 * routes: the client id and UI state on every write and run-state read, the client tool request a run-state read
 * delivers, and the answer post. `createAgentsHttpConversationClient` is built from these; a binding of its own that
 * calls them behaves the same.
 */

/** The query parameters of the run-state read (`GET /{id}/runState`): `clientId` and `uiStateJson`; none without a UI client. */
export interface AgentUIRunStateQuery {
  clientId?: string;
  uiStateJson?: string;
}

/** The body fields of a write (start, posted message, injected signal): `clientId` and `uiState`; none without a UI client. */
export interface AgentUIWriteBodyFields {
  clientId?: string;
  uiState?: AgentUIState;
}

/** The body of `POST /{conversationId}/clientToolRequests/{requestId}/answer` (`AgentClientToolRequestAnswerPostRequestDto`). */
export interface WireClientToolRequestAnswerBody {
  clientId: string;
  outcome: string;
  text: string;
  detailsJson: string;
  pictureBase64?: string;
  uiStateJson?: string;
}

/** Posts the answer of a client tool request; the binding's own request function. */
export type ClientToolRequestAnswerPoster = (conversationId: number, requestId: number, answer: ClientToolAnswer) => Promise<void>;

/** The query of the run-state read: the UI client's id and its UI state now. Empty without a UI client. */
export const buildAgentUIRunStateQuery = (uiClient: AgentUIClientBinding | null | undefined): AgentUIRunStateQuery => {
  if (!uiClient) return {};
  const uiState = uiClient.readUIState();
  return uiState ? { clientId: uiClient.clientId, uiStateJson: JSON.stringify(uiState) } : { clientId: uiClient.clientId };
};

/** The body fields of a write: the UI client's id and its UI state now. Empty without a UI client. */
export const buildAgentUIWriteBodyFields = (uiClient: AgentUIClientBinding | null | undefined): AgentUIWriteBodyFields => {
  if (!uiClient) return {};
  const uiState = uiClient.readUIState();
  return uiState ? { clientId: uiClient.clientId, uiState } : { clientId: uiClient.clientId };
};

/** The path of the answer post, below the binding's base URL. */
export const buildClientToolRequestAnswerPath = (conversationId: number, requestId: number): string =>
  `/${conversationId}/clientToolRequests/${requestId}/answer`;

/**
 * The body of the answer post: the answer, and the UI state read after the request was carried out (so the server's
 * `[SIGNAL:ui]` note is current at once). The client id is empty without a UI client.
 */
export const buildClientToolRequestAnswerBody = (
  uiClient: AgentUIClientBinding | null | undefined,
  answer: ClientToolAnswer,
): WireClientToolRequestAnswerBody => {
  const uiState = uiClient?.readUIState() ?? null;
  return {
    clientId: uiClient?.clientId ?? "",
    outcome: answer.outcome,
    text: answer.text,
    detailsJson: JSON.stringify(answer.details ?? {}),
    pictureBase64: answer.pictureBase64,
    uiStateJson: uiState ? JSON.stringify(uiState) : undefined,
  };
};

/**
 * Hands what a run-state read delivers to the UI client: the client tool request (`clientToolRequest`) and the open
 * realtime messages (`realtimeMessages`; a client tool request among them goes to the UI client, any other type to
 * `onRealtimeMessage`). The UI client runs a request once and answers it through `postAnswer`. Without a UI client
 * every realtime message goes to `onRealtimeMessage` and a request is dropped.
 */
export const acceptAgentUIRunStateDeliveries = (
  conversationId: number,
  response: Pick<WireConversationRunStateResponse, "clientToolRequest" | "realtimeMessages">,
  uiClient: AgentUIClientBinding | null | undefined,
  postAnswer: ClientToolRequestAnswerPoster,
  onRealtimeMessage?: (conversationId: number, message: AgentRealtimeMessageDelivery) => void,
): void => {
  const sendAnswer = (requestId: number, answer: ClientToolAnswer): Promise<void> => postAnswer(conversationId, requestId, answer);
  if (uiClient && response.clientToolRequest) {
    uiClient.acceptClientToolRequest(conversationId, response.clientToolRequest, sendAnswer);
  }
  for (const message of readWireSetElements(response.realtimeMessages)) {
    if (uiClient) acceptArrivedRealtimeMessage(conversationId, message, uiClient, sendAnswer, onRealtimeMessage);
    else onRealtimeMessage?.(conversationId, message);
  }
};
