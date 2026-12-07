import {
  type ApiQueryHook,
  type InjectableBaseApi,
  type InjectedEndpointDefinition,
  type InjectedRequest,
  injectEndpointsOnce,
  type StaticQueryFailure,
  staticQueryHook,
  trimApiPrefix,
} from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { AgentContextCompositionResponse, AgentInspectMessageArg, AgentSentPayloadResponse } from "../../context-composition/agent-inspect-context-types";

/** The cache tag type of the context reads (ids `COMPOSITION`, `PAYLOAD`). */
export const AGENT_INSPECT_CONTEXT_TAG = "AdminUiAgentInspectContext";

/** The hooks `createAgentInspectContextApi` returns; `ContextCompositionPanel` and `SentPayloadPanel` take them as `api`. */
export interface AgentInspectContextApi {
  /** `GET /{conversationId}/messages/{messageId}/contextComposition`: the segments of that message's model call. */
  useContextCompositionQuery: ApiQueryHook<AgentInspectMessageArg, AgentContextCompositionResponse>;
  /** `GET /{conversationId}/messages/{messageId}/sentPayload`: the request body of that message's model call. */
  useSentPayloadQuery: ApiQueryHook<AgentInspectMessageArg, AgentSentPayloadResponse>;
}

export interface CreateAgentInspectContextApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts the conversation inspection routes, without a trailing slash (`/api/admin/ai/conversations`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentInspectContextRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  const messagePath = ({ conversationId, messageId }: AgentInspectMessageArg): string =>
    `${prefix}/${encodeURIComponent(String(conversationId))}/messages/${encodeURIComponent(String(messageId))}`;
  return {
    contextComposition: (arg: AgentInspectMessageArg): InjectedRequest => ({ url: `${messagePath(arg)}/contextComposition` }),
    sentPayload: (arg: AgentInspectMessageArg): InjectedRequest => ({ url: `${messagePath(arg)}/sentPayload` }),
  };
};

const COMPOSITION = { type: AGENT_INSPECT_CONTEXT_TAG, id: "COMPOSITION" } as const;
const PAYLOAD = { type: AGENT_INSPECT_CONTEXT_TAG, id: "PAYLOAD" } as const;

/** The operations as injected. */
export const agentInspectContextEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentInspectContextRequests(apiPrefix);
  return {
    adminUiAgentContextComposition: { kind: "query", request: requests.contextComposition, providesTags: [COMPOSITION] },
    adminUiAgentSentPayload: { kind: "query", request: requests.sentPayload, providesTags: [PAYLOAD] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the context reads into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentInspectContextApi = createAgentInspectContextApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/conversations" });`
 */
export const createAgentInspectContextApi = ({ baseApi, apiPrefix }: CreateAgentInspectContextApiOptions): AgentInspectContextApi =>
  injectEndpointsOnce(
    baseApi,
    `agentInspectContext:${trimApiPrefix(apiPrefix)}`,
    [AGENT_INSPECT_CONTEXT_TAG],
    agentInspectContextEndpointDefinitions(apiPrefix),
    (hookOf) => ({
      useContextCompositionQuery: hookOf("adminUiAgentContextComposition") as AgentInspectContextApi["useContextCompositionQuery"],
      useSentPayloadQuery: hookOf("adminUiAgentSentPayload") as AgentInspectContextApi["useSentPayloadQuery"],
    }),
  );

/** Fixed answers of a `createStaticAgentInspectContextApi`; a query without one stays loading. */
export interface StaticAgentInspectContextData {
  contextComposition?: (arg: AgentInspectMessageArg) => AgentContextCompositionResponse | StaticQueryFailure | undefined;
  sentPayload?: (arg: AgentInspectMessageArg) => AgentSentPayloadResponse | StaticQueryFailure | undefined;
}

/** An `AgentInspectContextApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentInspectContextApi = (data: StaticAgentInspectContextData): AgentInspectContextApi => ({
  useContextCompositionQuery: staticQueryHook((arg) => data.contextComposition?.(arg)),
  useSentPayloadQuery: staticQueryHook((arg) => data.sentPayload?.(arg)),
});
