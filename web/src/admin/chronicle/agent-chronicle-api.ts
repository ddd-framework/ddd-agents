import {
  type ApiQueryHook,
  type InjectableBaseApi,
  type InjectedEndpointDefinition,
  type InjectedRequest,
  injectEndpointsOnce,
  staticQueryHook,
  toQueryString,
  trimApiPrefix,
} from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { ChronicleAreasResponse, ChronicleNodeArg, ChronicleNodeResponse, ChronicleNodesArg, ChronicleNodesResponse } from "./agent-chronicle-types";

/** The cache tag type of the chronicle reads (ids `AREAS`, `LIST`, `ENTRY`). */
export const AGENT_CHRONICLE_TAG = "AdminUiAgentChronicle";

/** The hooks `createAgentChronicleApi` returns; the chronicle screens take them as `api`. */
export interface AgentChronicleApi {
  /** `GET /areas`: the areas the account reads, OVERALL first, and the zone of the calendar. */
  useChronicleAreasQuery: ApiQueryHook<void, ChronicleAreasResponse>;
  /** `GET /list?filters&orderBy&top&skip`: entries of an area and interval, newest period first. */
  useChronicleNodesQuery: ApiQueryHook<ChronicleNodesArg, ChronicleNodesResponse>;
  /** `GET /{chronicleNodeId}`: one entry with its text, attention items, numbers and records. */
  useChronicleNodeQuery: ApiQueryHook<ChronicleNodeArg, ChronicleNodeResponse>;
}

export interface CreateAgentChronicleApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `ChronicleNodesControllerTrait`, without a trailing slash (`/api/admin/ai/chronicleNodes`). */
  apiPrefix: string;
}

/** A text value of a QueryOptions filter: in single quotes, a single quote doubled. */
const quotedFilterValue = (value: string): string => `'${value.replace(/'/g, "''")}'`;

/** The query options of a list read: the area (none = every readable one), the interval, newest first, the window. */
export const chronicleNodesQueryOptionsOf = ({ area, interval, top, skip }: ChronicleNodesArg): Record<string, string | number> => {
  const filters = [area ? `area eq ${quotedFilterValue(area)}` : null, `periodType eq ${quotedFilterValue(interval)}`].filter((filter): filter is string => filter !== null);
  return { filters: filters.join(" and "), orderBy: "periodFrom desc,id desc", top, skip };
};

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentChronicleRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  return {
    areas: (): InjectedRequest => ({ url: `${prefix}/areas` }),
    list: (arg: ChronicleNodesArg): InjectedRequest => ({ url: `${prefix}/list${toQueryString(chronicleNodesQueryOptionsOf(arg))}` }),
    entry: ({ chronicleNodeId }: ChronicleNodeArg): InjectedRequest => ({ url: `${prefix}/${encodeURIComponent(String(chronicleNodeId))}` }),
  };
};

/** The operations as injected. */
export const agentChronicleEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentChronicleRequests(apiPrefix);
  return {
    adminUiAgentChronicleAreas: { kind: "query", request: requests.areas, providesTags: [{ type: AGENT_CHRONICLE_TAG, id: "AREAS" }] },
    adminUiAgentChronicleNodes: { kind: "query", request: requests.list, providesTags: [{ type: AGENT_CHRONICLE_TAG, id: "LIST" }] },
    adminUiAgentChronicleNode: { kind: "query", request: requests.entry, providesTags: [{ type: AGENT_CHRONICLE_TAG, id: "ENTRY" }] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the chronicle reads into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentChronicleApi = createAgentChronicleApi({ baseApi, apiPrefix: "/api/admin/ai/chronicleNodes" });`
 */
export const createAgentChronicleApi = ({ baseApi, apiPrefix }: CreateAgentChronicleApiOptions): AgentChronicleApi =>
  injectEndpointsOnce(baseApi, `agentChronicle:${trimApiPrefix(apiPrefix)}`, [AGENT_CHRONICLE_TAG], agentChronicleEndpointDefinitions(apiPrefix), (hookOf) => ({
    useChronicleAreasQuery: hookOf("adminUiAgentChronicleAreas") as AgentChronicleApi["useChronicleAreasQuery"],
    useChronicleNodesQuery: hookOf("adminUiAgentChronicleNodes") as AgentChronicleApi["useChronicleNodesQuery"],
    useChronicleNodeQuery: hookOf("adminUiAgentChronicleNode") as AgentChronicleApi["useChronicleNodeQuery"],
  }));

/** Fixed answers of a `createStaticAgentChronicleApi`; a query without one stays loading. */
export interface StaticAgentChronicleData {
  areas?: () => ChronicleAreasResponse | undefined;
  list?: (arg: ChronicleNodesArg) => ChronicleNodesResponse | undefined;
  entry?: (arg: ChronicleNodeArg) => ChronicleNodeResponse | undefined;
}

/** The chronicle api with fixed answers (previews, tests). */
export const createStaticAgentChronicleApi = (data: StaticAgentChronicleData): AgentChronicleApi => ({
  useChronicleAreasQuery: staticQueryHook(() => data.areas?.()),
  useChronicleNodesQuery: staticQueryHook((arg) => data.list?.(arg)),
  useChronicleNodeQuery: staticQueryHook((arg) => data.entry?.(arg)),
});
