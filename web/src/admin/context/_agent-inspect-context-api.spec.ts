import { describe, expect, it } from "vitest";
import {
  AGENT_INSPECT_CONTEXT_TAG,
  agentInspectContextEndpointDefinitions,
  buildAgentInspectContextRequests,
  createAgentInspectContextApi,
  createStaticAgentInspectContextApi,
} from "./agent-inspect-context-api";
import { sampleContextCompositionResponse } from "../../context-composition/context-composition.spec-helper";

interface InjectedQueryDefinition {
  query: (arg: unknown) => { url: string };
  providesTags: unknown[];
}

/** The part of an RTK Query api `injectEndpointsOnce` uses: records the tags and the endpoints, answers hooks by name. */
class FakeBaseApi {
  reducerPath = "api";
  addedTagTypes: string[] = [];
  endpoints: Record<string, InjectedQueryDefinition> = {};
  injectCount = 0;

  enhanceEndpoints({ addTagTypes }: { addTagTypes: string[] }) {
    this.addedTagTypes.push(...addTagTypes);
    return this;
  }

  injectEndpoints({ endpoints }: { endpoints: (build: { query: (definition: InjectedQueryDefinition) => InjectedQueryDefinition }) => Record<string, InjectedQueryDefinition> }) {
    this.injectCount += 1;
    this.endpoints = endpoints({ query: (definition) => definition });
    const hooks: Record<string, unknown> = {};
    for (const endpointName of Object.keys(this.endpoints)) {
      hooks[`use${endpointName.charAt(0).toUpperCase()}${endpointName.slice(1)}Query`] = (arg: unknown) => ({ hookOf: endpointName, arg });
    }
    return hooks;
  }
}

describe("the api of the context reads", () => {
  it("builds both routes below the conversation and the message", () => {
    const requests = buildAgentInspectContextRequests("/api/admin/ai/conversations/");
    expect(requests.contextComposition({ conversationId: 4711, messageId: 15 })).toEqual({ url: "/api/admin/ai/conversations/4711/messages/15/contextComposition" });
    expect(requests.sentPayload({ conversationId: 4711, messageId: 15 })).toEqual({ url: "/api/admin/ai/conversations/4711/messages/15/sentPayload" });
    expect(requests.sentPayload({ conversationId: "a/b", messageId: "1 2" }).url).toBe("/api/admin/ai/conversations/a%2Fb/messages/1%202/sentPayload");
  });

  it("declares two queries with their tags", () => {
    const definitions = agentInspectContextEndpointDefinitions("/prefix");
    expect(Object.keys(definitions)).toEqual(["adminUiAgentContextComposition", "adminUiAgentSentPayload"]);
    expect(definitions.adminUiAgentContextComposition.providesTags).toEqual([{ type: AGENT_INSPECT_CONTEXT_TAG, id: "COMPOSITION" }]);
    expect(definitions.adminUiAgentSentPayload.kind).toBe("query");
  });

  it("injects the operations once per base api and prefix and hands out their hooks", () => {
    const baseApi = new FakeBaseApi();
    const api = createAgentInspectContextApi({ baseApi: baseApi as never, apiPrefix: "/api/admin/ai/conversations" });
    const again = createAgentInspectContextApi({ baseApi: baseApi as never, apiPrefix: "/api/admin/ai/conversations/" });
    expect(baseApi.injectCount).toBe(1);
    expect(again).toBe(api);
    expect(baseApi.addedTagTypes).toContain(AGENT_INSPECT_CONTEXT_TAG);
    expect(api.useContextCompositionQuery({ conversationId: 1, messageId: 2 })).toMatchObject({ hookOf: "adminUiAgentContextComposition" });
    expect(api.useSentPayloadQuery({ conversationId: 1, messageId: 2 })).toMatchObject({ hookOf: "adminUiAgentSentPayload" });
    expect(baseApi.endpoints.adminUiAgentSentPayload?.query({ conversationId: 1, messageId: 2 }).url).toBe("/api/admin/ai/conversations/1/messages/2/sentPayload");
  });

  it("answers fixed data from the static variant, and stays loading without an answer", () => {
    const api = createStaticAgentInspectContextApi({ contextComposition: () => sampleContextCompositionResponse() });
    expect(api.useContextCompositionQuery({ conversationId: 1, messageId: 2 }).data?.contextComposition?.systemSegments).toHaveLength(5);
    expect(api.useSentPayloadQuery({ conversationId: 1, messageId: 2 })).toMatchObject({ isLoading: true, data: undefined });
  });
});
