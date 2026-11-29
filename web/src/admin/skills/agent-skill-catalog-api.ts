import {
  type ApiQueryHook,
  type InjectableBaseApi,
  type InjectedEndpointDefinition,
  type InjectedRequest,
  injectEndpointsOnce,
  type StaticQueryFailure,
  staticQueryHook,
  toQueryString,
  trimApiPrefix,
} from "@mgamadeus/ddd-admin-ui/logic/pure";
import type {
  AgentSkillCatalogResponse,
  AgentSkillLoadCountsResponse,
  AgentSkillLoadSourcesResponse,
  AgentSkillPurposesResponse,
  AgentSkillSharedBlocksResponse,
  AgentSkillToolArg,
  AgentSkillToolDocumentationResponse,
  AgentSkillUsageArg,
} from "./agent-skill-catalog-types";

/** The cache tag type of the skill catalog reads (ids `CATALOG`, `TOOL`, `SHARED_BLOCKS`, `PURPOSES`, `LOAD_COUNTS`, `LOAD_SOURCES`). */
export const AGENT_SKILL_CATALOG_TAG = "AdminUiAgentSkillCatalog";

/** The hooks `createAgentSkillCatalogApi` returns; `AgentSkillCatalogScreen` takes them as `api`. */
export interface AgentSkillCatalogApi {
  /** `GET /skills`: totals, every skill with its packages and tools, the namespace and purpose groups. */
  useSkillCatalogQuery: ApiQueryHook<void, AgentSkillCatalogResponse>;
  /** `GET /tools/{toolName}`: one tool's wire schema and where its tokens sit. */
  useSkillToolDocumentationQuery: ApiQueryHook<AgentSkillToolArg, AgentSkillToolDocumentationResponse>;
  /** `GET /sharedBlocks`: the blocks the system prompt carries once per turn. */
  useSkillSharedBlocksQuery: ApiQueryHook<void, AgentSkillSharedBlocksResponse>;
  /** `GET /purposes?from&to`: the registered purposes with their run count and finish rate in a period. */
  useSkillPurposesQuery: ApiQueryHook<AgentSkillUsageArg, AgentSkillPurposesResponse>;
  /** `GET /skillLoadCounts?from&to`: how often the model asked for each skill in a period. */
  useSkillLoadCountsQuery: ApiQueryHook<AgentSkillUsageArg, AgentSkillLoadCountsResponse>;
  /** `GET /skillLoadSources?from&to`: the loads of each skill by source (preload, follow-up pass, the model) and the preload outcomes. */
  useSkillLoadSourcesQuery: ApiQueryHook<AgentSkillUsageArg, AgentSkillLoadSourcesResponse>;
}

export interface CreateAgentSkillCatalogApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts the skill catalog routes, without a trailing slash (`/api/admin/ai/skillCatalog`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentSkillCatalogRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  return {
    skills: (): InjectedRequest => ({ url: `${prefix}/skills` }),
    tool: ({ toolName }: AgentSkillToolArg): InjectedRequest => ({ url: `${prefix}/tools/${encodeURIComponent(toolName)}` }),
    sharedBlocks: (): InjectedRequest => ({ url: `${prefix}/sharedBlocks` }),
    purposes: (arg: AgentSkillUsageArg = {}): InjectedRequest => ({ url: `${prefix}/purposes${toQueryString({ from: arg.from, to: arg.to })}` }),
    skillLoadCounts: (arg: AgentSkillUsageArg = {}): InjectedRequest => ({ url: `${prefix}/skillLoadCounts${toQueryString({ from: arg.from, to: arg.to })}` }),
    skillLoadSources: (arg: AgentSkillUsageArg = {}): InjectedRequest => ({ url: `${prefix}/skillLoadSources${toQueryString({ from: arg.from, to: arg.to })}` }),
  };
};

const CATALOG = { type: AGENT_SKILL_CATALOG_TAG, id: "CATALOG" } as const;
const TOOL = { type: AGENT_SKILL_CATALOG_TAG, id: "TOOL" } as const;
const SHARED_BLOCKS = { type: AGENT_SKILL_CATALOG_TAG, id: "SHARED_BLOCKS" } as const;
const PURPOSES = { type: AGENT_SKILL_CATALOG_TAG, id: "PURPOSES" } as const;
const LOAD_COUNTS = { type: AGENT_SKILL_CATALOG_TAG, id: "LOAD_COUNTS" } as const;
const LOAD_SOURCES = { type: AGENT_SKILL_CATALOG_TAG, id: "LOAD_SOURCES" } as const;

/** The operations as injected. */
export const agentSkillCatalogEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentSkillCatalogRequests(apiPrefix);
  return {
    adminUiAgentSkillCatalog: { kind: "query", request: requests.skills, providesTags: [CATALOG] },
    adminUiAgentSkillToolDocumentation: { kind: "query", request: requests.tool, providesTags: [TOOL] },
    adminUiAgentSkillSharedBlocks: { kind: "query", request: requests.sharedBlocks, providesTags: [SHARED_BLOCKS] },
    adminUiAgentSkillPurposes: { kind: "query", request: requests.purposes, providesTags: [PURPOSES] },
    adminUiAgentSkillLoadCounts: { kind: "query", request: requests.skillLoadCounts, providesTags: [LOAD_COUNTS] },
    adminUiAgentSkillLoadSources: { kind: "query", request: requests.skillLoadSources, providesTags: [LOAD_SOURCES] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the skill catalog reads into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentSkillCatalogApi = createAgentSkillCatalogApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/skillCatalog" });`
 */
export const createAgentSkillCatalogApi = ({ baseApi, apiPrefix }: CreateAgentSkillCatalogApiOptions): AgentSkillCatalogApi =>
  injectEndpointsOnce(
    baseApi,
    `agentSkillCatalog:${trimApiPrefix(apiPrefix)}`,
    [AGENT_SKILL_CATALOG_TAG],
    agentSkillCatalogEndpointDefinitions(apiPrefix),
    (hookOf) => ({
      useSkillCatalogQuery: hookOf("adminUiAgentSkillCatalog") as AgentSkillCatalogApi["useSkillCatalogQuery"],
      useSkillToolDocumentationQuery: hookOf("adminUiAgentSkillToolDocumentation") as AgentSkillCatalogApi["useSkillToolDocumentationQuery"],
      useSkillSharedBlocksQuery: hookOf("adminUiAgentSkillSharedBlocks") as AgentSkillCatalogApi["useSkillSharedBlocksQuery"],
      useSkillPurposesQuery: hookOf("adminUiAgentSkillPurposes") as AgentSkillCatalogApi["useSkillPurposesQuery"],
      useSkillLoadCountsQuery: hookOf("adminUiAgentSkillLoadCounts") as AgentSkillCatalogApi["useSkillLoadCountsQuery"],
      useSkillLoadSourcesQuery: hookOf("adminUiAgentSkillLoadSources") as AgentSkillCatalogApi["useSkillLoadSourcesQuery"],
    }),
  );

/** Fixed answers of a `createStaticAgentSkillCatalogApi`; a query without one stays loading. */
export interface StaticAgentSkillCatalogData {
  skills?: () => AgentSkillCatalogResponse | StaticQueryFailure | undefined;
  tool?: (arg: AgentSkillToolArg) => AgentSkillToolDocumentationResponse | StaticQueryFailure | undefined;
  sharedBlocks?: () => AgentSkillSharedBlocksResponse | StaticQueryFailure | undefined;
  purposes?: (arg: AgentSkillUsageArg) => AgentSkillPurposesResponse | StaticQueryFailure | undefined;
  skillLoadCounts?: (arg: AgentSkillUsageArg) => AgentSkillLoadCountsResponse | StaticQueryFailure | undefined;
  skillLoadSources?: (arg: AgentSkillUsageArg) => AgentSkillLoadSourcesResponse | StaticQueryFailure | undefined;
}

/** An `AgentSkillCatalogApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentSkillCatalogApi = (data: StaticAgentSkillCatalogData): AgentSkillCatalogApi => ({
  useSkillCatalogQuery: staticQueryHook(() => data.skills?.()),
  useSkillToolDocumentationQuery: staticQueryHook((arg) => data.tool?.(arg)),
  useSkillSharedBlocksQuery: staticQueryHook(() => data.sharedBlocks?.()),
  useSkillPurposesQuery: staticQueryHook((arg) => data.purposes?.(arg ?? {})),
  useSkillLoadCountsQuery: staticQueryHook((arg) => data.skillLoadCounts?.(arg ?? {})),
  useSkillLoadSourcesQuery: staticQueryHook((arg) => data.skillLoadSources?.(arg ?? {})),
});
