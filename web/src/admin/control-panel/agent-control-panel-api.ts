import {
  type ApiMutationHook,
  type ApiQueryHook,
  type InjectableBaseApi,
  type InjectedEndpointDefinition,
  type InjectedRequest,
  injectEndpointsOnce,
  staticMutationHook,
  type StaticQueryFailure,
  staticQueryHook,
  toQueryString,
  trimApiPrefix,
} from "@mgamadeus/ddd-admin-ui/logic/pure";
import type {
  AgentBudgetsResponse,
  AgentControlPanelSpacesArg,
  AgentControlPanelSpacesResponse,
  AgentControlPanelStatisticsArg,
  AgentControlPanelStatisticsResponse,
  AgentRuntimeSettingsResponse,
  AgentRuntimeSettingsValues,
  AgentToolResponseSamplesArg,
  AgentToolResponseSamplesResponse,
} from "./agent-control-panel-types";

/** The cache tag type of the control panel reads (ids `STATISTICS`, `TOOL_SAMPLES`, `SETTINGS`, `SPACES`, `BUDGETS`). */
export const AGENT_CONTROL_PANEL_TAG = "AdminUiAgentControlPanel";

/** The hooks `createAgentControlPanelApi` returns; `AgentControlPanelScreen` takes them as `api`. */
export interface AgentControlPanelApi {
  /** `GET /statistics?from&to&granularity&excludeTestUsers&topConversationsOrderBy`. */
  useControlPanelStatisticsQuery: ApiQueryHook<AgentControlPanelStatisticsArg, AgentControlPanelStatisticsResponse>;
  /** `GET /statistics/toolResponseSamples?toolName&from&to&limit`: the largest responses of one tool. */
  useToolResponseSamplesQuery: ApiQueryHook<AgentToolResponseSamplesArg, AgentToolResponseSamplesResponse>;
  /** `GET /settings`: the stored runtime settings, the defaults, what may be chosen, the newest changes. */
  useRuntimeSettingsQuery: ApiQueryHook<void, AgentRuntimeSettingsResponse>;
  /** `POST /settings`: stores all six settings as sent (null = back to the default); answers like the read. */
  useUpdateRuntimeSettingsMutation: ApiMutationHook<AgentRuntimeSettingsValues, AgentRuntimeSettingsResponse>;
  /** `GET /spaces?from&to&limit`: the agent spaces conversations were started for. */
  useControlPanelSpacesQuery: ApiQueryHook<AgentControlPanelSpacesArg, AgentControlPanelSpacesResponse>;
  /** `GET /budgets`: the budget meters of the current period. */
  useBudgetsQuery: ApiQueryHook<void, AgentBudgetsResponse>;
}

export interface CreateAgentControlPanelApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentControlPanelTrait`, without a trailing slash (`/api/admin/ai/agentControlPanel`). */
  apiPrefix: string;
}

/** The six settings as the store route takes them: every one named, an unset one as null. */
export const buildAgentRuntimeSettingsBody = (values: AgentRuntimeSettingsValues): Required<AgentRuntimeSettingsValues> => ({
  defaultModelName: values.defaultModelName ?? null,
  defaultReasoningEffort: values.defaultReasoningEffort ?? null,
  reasoningEffortCeiling: values.reasoningEffortCeiling ?? null,
  compactionTriggerTokens: values.compactionTriggerTokens ?? null,
  storeRequestSnapshot: values.storeRequestSnapshot ?? null,
  decisionModelEnabled: values.decisionModelEnabled ?? null,
});

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentControlPanelRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  return {
    statistics: (arg: AgentControlPanelStatisticsArg = {}): InjectedRequest => ({
      url: `${prefix}/statistics${toQueryString({
        from: arg.from,
        to: arg.to,
        granularity: arg.granularity,
        excludeTestUsers: arg.excludeTestUsers === true ? 1 : undefined,
        topConversationsOrderBy: arg.topConversationsOrderBy,
      })}`,
    }),
    toolResponseSamples: (arg: AgentToolResponseSamplesArg): InjectedRequest => ({
      url: `${prefix}/statistics/toolResponseSamples${toQueryString({ toolName: arg.toolName, from: arg.from, to: arg.to, limit: arg.limit })}`,
    }),
    settings: (): InjectedRequest => ({ url: `${prefix}/settings` }),
    updateSettings: (values: AgentRuntimeSettingsValues): InjectedRequest => ({ url: `${prefix}/settings`, method: "POST", body: buildAgentRuntimeSettingsBody(values) }),
    spaces: (arg: AgentControlPanelSpacesArg = {}): InjectedRequest => ({ url: `${prefix}/spaces${toQueryString({ from: arg.from, to: arg.to, limit: arg.limit })}` }),
    budgets: (): InjectedRequest => ({ url: `${prefix}/budgets` }),
  };
};

const STATISTICS = { type: AGENT_CONTROL_PANEL_TAG, id: "STATISTICS" } as const;
const TOOL_SAMPLES = { type: AGENT_CONTROL_PANEL_TAG, id: "TOOL_SAMPLES" } as const;
const SETTINGS = { type: AGENT_CONTROL_PANEL_TAG, id: "SETTINGS" } as const;
const SPACES = { type: AGENT_CONTROL_PANEL_TAG, id: "SPACES" } as const;
const BUDGETS = { type: AGENT_CONTROL_PANEL_TAG, id: "BUDGETS" } as const;

/** The operations as injected. */
export const agentControlPanelEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentControlPanelRequests(apiPrefix);
  return {
    adminUiAgentControlPanelStatistics: { kind: "query", request: requests.statistics, providesTags: [STATISTICS] },
    adminUiAgentControlPanelToolResponseSamples: { kind: "query", request: requests.toolResponseSamples, providesTags: [TOOL_SAMPLES] },
    adminUiAgentControlPanelSettings: { kind: "query", request: requests.settings, providesTags: [SETTINGS] },
    adminUiAgentControlPanelUpdateSettings: { kind: "mutation", request: requests.updateSettings, invalidatesTags: [SETTINGS] },
    adminUiAgentControlPanelSpaces: { kind: "query", request: requests.spaces, providesTags: [SPACES] },
    adminUiAgentControlPanelBudgets: { kind: "query", request: requests.budgets, providesTags: [BUDGETS] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the control panel operations into the host's RTK Query api and returns their hooks. Call it once at module
 * scope: `export const agentControlPanelApi = createAgentControlPanelApi({ baseApi, apiPrefix: "/api/admin/ai/agentControlPanel" });`
 */
export const createAgentControlPanelApi = ({ baseApi, apiPrefix }: CreateAgentControlPanelApiOptions): AgentControlPanelApi =>
  injectEndpointsOnce(
    baseApi,
    `agentControlPanel:${trimApiPrefix(apiPrefix)}`,
    [AGENT_CONTROL_PANEL_TAG],
    agentControlPanelEndpointDefinitions(apiPrefix),
    (hookOf) => ({
      useControlPanelStatisticsQuery: hookOf("adminUiAgentControlPanelStatistics") as AgentControlPanelApi["useControlPanelStatisticsQuery"],
      useToolResponseSamplesQuery: hookOf("adminUiAgentControlPanelToolResponseSamples") as AgentControlPanelApi["useToolResponseSamplesQuery"],
      useRuntimeSettingsQuery: hookOf("adminUiAgentControlPanelSettings") as AgentControlPanelApi["useRuntimeSettingsQuery"],
      useUpdateRuntimeSettingsMutation: hookOf("adminUiAgentControlPanelUpdateSettings") as AgentControlPanelApi["useUpdateRuntimeSettingsMutation"],
      useControlPanelSpacesQuery: hookOf("adminUiAgentControlPanelSpaces") as AgentControlPanelApi["useControlPanelSpacesQuery"],
      useBudgetsQuery: hookOf("adminUiAgentControlPanelBudgets") as AgentControlPanelApi["useBudgetsQuery"],
    }),
  );

/** Fixed answers of a `createStaticAgentControlPanelApi`; a query without one stays loading. */
export interface StaticAgentControlPanelData {
  statistics?: (arg: AgentControlPanelStatisticsArg) => AgentControlPanelStatisticsResponse | StaticQueryFailure | undefined;
  toolResponseSamples?: (arg: AgentToolResponseSamplesArg) => AgentToolResponseSamplesResponse | StaticQueryFailure | undefined;
  settings?: () => AgentRuntimeSettingsResponse | StaticQueryFailure | undefined;
  /** The answer of a store; default: the read's answer with the sent values as `settings`. */
  updateSettings?: (values: AgentRuntimeSettingsValues) => AgentRuntimeSettingsResponse | Promise<AgentRuntimeSettingsResponse>;
  spaces?: (arg: AgentControlPanelSpacesArg) => AgentControlPanelSpacesResponse | StaticQueryFailure | undefined;
  budgets?: () => AgentBudgetsResponse | StaticQueryFailure | undefined;
}

/** An `AgentControlPanelApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentControlPanelApi = (data: StaticAgentControlPanelData): AgentControlPanelApi => ({
  useControlPanelStatisticsQuery: staticQueryHook((arg) => data.statistics?.(arg ?? {})),
  useToolResponseSamplesQuery: staticQueryHook((arg) => data.toolResponseSamples?.(arg)),
  useRuntimeSettingsQuery: staticQueryHook(() => data.settings?.()),
  useUpdateRuntimeSettingsMutation: staticMutationHook((values) => data.updateSettings?.(values) ?? { settings: buildAgentRuntimeSettingsBody(values) }),
  useControlPanelSpacesQuery: staticQueryHook((arg) => data.spaces?.(arg ?? {})),
  useBudgetsQuery: staticQueryHook(() => data.budgets?.()),
});
