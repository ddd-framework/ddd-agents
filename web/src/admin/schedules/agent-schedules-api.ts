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
  AgentScheduleActionResponse,
  AgentScheduleApproveArg,
  AgentScheduleApproveResponse,
  AgentScheduleIdArg,
  AgentScheduleOrderDraftResponse,
  AgentScheduleRunsArg,
  AgentScheduleRunsResponse,
  AgentSchedulesArg,
  AgentSchedulesResponse,
  AgentScheduleUpdateArg,
} from "./agent-schedules-types";

/** The cache tag type of the schedule operations (ids `LIST`, `RUNS`, `DRAFT`). */
export const AGENT_SCHEDULES_TAG = "AdminUiAgentSchedules";

/** The hooks `createAgentSchedulesApi` returns; `AgentSchedulesPanel` takes them as `api`. */
export interface AgentSchedulesApi {
  /** `GET /list?placeKind&recordId&scope`: the schedules with their place, newest run and allowed actions; `scope=all` lists every account's. */
  useAgentSchedulesQuery: ApiQueryHook<AgentSchedulesArg, AgentSchedulesResponse>;
  /** `GET /{scheduleId}/runs?limit&beforeConversationId`: the runs of one schedule, newest first. */
  useAgentScheduleRunsQuery: ApiQueryHook<AgentScheduleRunsArg, AgentScheduleRunsResponse>;
  /** `POST /{scheduleId}/pause`. */
  usePauseAgentScheduleMutation: ApiMutationHook<AgentScheduleIdArg, AgentScheduleActionResponse>;
  /** `POST /{scheduleId}/resume`. */
  useResumeAgentScheduleMutation: ApiMutationHook<AgentScheduleIdArg, AgentScheduleActionResponse>;
  /** `POST /{scheduleId}/runNow`: starts a run now; answers its conversation. */
  useRunAgentScheduleNowMutation: ApiMutationHook<AgentScheduleIdArg, AgentScheduleActionResponse>;
  /** `POST /{scheduleId}/update`: title, task, cron expression or one-time moment. */
  useUpdateAgentScheduleMutation: ApiMutationHook<AgentScheduleUpdateArg, AgentScheduleActionResponse>;
  /** `DELETE /{scheduleId}`: removes, archives or keeps the schedule as history (`actionTaken`). */
  useDeleteAgentScheduleMutation: ApiMutationHook<AgentScheduleIdArg, AgentScheduleActionResponse>;
  /** `GET /{scheduleId}/draft`: what the approval shows — the hashed fields, the waiting draft and its hash, the order in force. */
  useAgentScheduleOrderDraftQuery: ApiQueryHook<AgentScheduleIdArg, AgentScheduleOrderDraftResponse>;
  /**
   * `POST /{scheduleId}/approve { draftHash }`: the owner approves exactly the draft shown. A draft that changed since
   * is refused (`refusalReason` `DRAFT_CHANGED`, the answer carries the draft as it stands now); never approve a newer one.
   */
  useApproveAgentScheduleMutation: ApiMutationHook<AgentScheduleApproveArg, AgentScheduleApproveResponse>;
}

export interface CreateAgentSchedulesApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentSchedulesTrait`, without a trailing slash (`/api/admin/ai/agentSchedules`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentSchedulesRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  const scheduleUrl = (scheduleId: number, action?: string) => `${prefix}/${encodeURIComponent(String(scheduleId))}${action !== undefined ? `/${action}` : ""}`;
  return {
    list: (arg: AgentSchedulesArg = {}): InjectedRequest => ({ url: `${prefix}/list${toQueryString({ placeKind: arg.placeKind, recordId: arg.recordId, scope: arg.scope === "all" ? "all" : undefined })}` }),
    runs: ({ scheduleId, limit, beforeConversationId }: AgentScheduleRunsArg): InjectedRequest => ({ url: `${scheduleUrl(scheduleId, "runs")}${toQueryString({ limit, beforeConversationId })}` }),
    pause: ({ scheduleId }: AgentScheduleIdArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "pause"), method: "POST" }),
    resume: ({ scheduleId }: AgentScheduleIdArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "resume"), method: "POST" }),
    runNow: ({ scheduleId }: AgentScheduleIdArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "runNow"), method: "POST" }),
    update: ({ scheduleId, ...changes }: AgentScheduleUpdateArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "update"), method: "POST", body: changes }),
    remove: ({ scheduleId }: AgentScheduleIdArg): InjectedRequest => ({ url: scheduleUrl(scheduleId), method: "DELETE" }),
    draft: ({ scheduleId }: AgentScheduleIdArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "draft") }),
    approve: ({ scheduleId, draftHash }: AgentScheduleApproveArg): InjectedRequest => ({ url: scheduleUrl(scheduleId, "approve"), method: "POST", body: { draftHash } }),
  };
};

const LIST = { type: AGENT_SCHEDULES_TAG, id: "LIST" } as const;
const RUNS = { type: AGENT_SCHEDULES_TAG, id: "RUNS" } as const;
const DRAFT = { type: AGENT_SCHEDULES_TAG, id: "DRAFT" } as const;

/** The operations as injected. */
export const agentSchedulesEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentSchedulesRequests(apiPrefix);
  return {
    adminUiAgentSchedules: { kind: "query", request: requests.list, providesTags: [LIST] },
    adminUiAgentScheduleRuns: { kind: "query", request: requests.runs, providesTags: [RUNS] },
    adminUiAgentSchedulePause: { kind: "mutation", request: requests.pause, invalidatesTags: [LIST] },
    adminUiAgentScheduleResume: { kind: "mutation", request: requests.resume, invalidatesTags: [LIST] },
    adminUiAgentScheduleRunNow: { kind: "mutation", request: requests.runNow, invalidatesTags: [LIST, RUNS] },
    adminUiAgentScheduleUpdate: { kind: "mutation", request: requests.update, invalidatesTags: [LIST, DRAFT] },
    adminUiAgentScheduleDelete: { kind: "mutation", request: requests.remove, invalidatesTags: [LIST, DRAFT] },
    adminUiAgentScheduleOrderDraft: { kind: "query", request: requests.draft, providesTags: [DRAFT] },
    adminUiAgentScheduleApprove: { kind: "mutation", request: requests.approve, invalidatesTags: [LIST, DRAFT] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the schedule operations into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentSchedulesApi = createAgentSchedulesApi({ baseApi, apiPrefix: "/api/admin/ai/agentSchedules" });`
 */
export const createAgentSchedulesApi = ({ baseApi, apiPrefix }: CreateAgentSchedulesApiOptions): AgentSchedulesApi =>
  injectEndpointsOnce(
    baseApi,
    `agentSchedules:${trimApiPrefix(apiPrefix)}`,
    [AGENT_SCHEDULES_TAG],
    agentSchedulesEndpointDefinitions(apiPrefix),
    (hookOf) => ({
      useAgentSchedulesQuery: hookOf("adminUiAgentSchedules") as AgentSchedulesApi["useAgentSchedulesQuery"],
      useAgentScheduleRunsQuery: hookOf("adminUiAgentScheduleRuns") as AgentSchedulesApi["useAgentScheduleRunsQuery"],
      usePauseAgentScheduleMutation: hookOf("adminUiAgentSchedulePause") as AgentSchedulesApi["usePauseAgentScheduleMutation"],
      useResumeAgentScheduleMutation: hookOf("adminUiAgentScheduleResume") as AgentSchedulesApi["useResumeAgentScheduleMutation"],
      useRunAgentScheduleNowMutation: hookOf("adminUiAgentScheduleRunNow") as AgentSchedulesApi["useRunAgentScheduleNowMutation"],
      useUpdateAgentScheduleMutation: hookOf("adminUiAgentScheduleUpdate") as AgentSchedulesApi["useUpdateAgentScheduleMutation"],
      useDeleteAgentScheduleMutation: hookOf("adminUiAgentScheduleDelete") as AgentSchedulesApi["useDeleteAgentScheduleMutation"],
      useAgentScheduleOrderDraftQuery: hookOf("adminUiAgentScheduleOrderDraft") as AgentSchedulesApi["useAgentScheduleOrderDraftQuery"],
      useApproveAgentScheduleMutation: hookOf("adminUiAgentScheduleApprove") as AgentSchedulesApi["useApproveAgentScheduleMutation"],
    }),
  );

/** Fixed answers of a `createStaticAgentSchedulesApi`; a query without one stays loading, an action without one answers empty. */
export interface StaticAgentSchedulesData {
  list?: (arg: AgentSchedulesArg) => AgentSchedulesResponse | StaticQueryFailure | undefined;
  runs?: (arg: AgentScheduleRunsArg) => AgentScheduleRunsResponse | StaticQueryFailure | undefined;
  pause?: (arg: AgentScheduleIdArg) => AgentScheduleActionResponse | Promise<AgentScheduleActionResponse>;
  resume?: (arg: AgentScheduleIdArg) => AgentScheduleActionResponse | Promise<AgentScheduleActionResponse>;
  runNow?: (arg: AgentScheduleIdArg) => AgentScheduleActionResponse | Promise<AgentScheduleActionResponse>;
  update?: (arg: AgentScheduleUpdateArg) => AgentScheduleActionResponse | Promise<AgentScheduleActionResponse>;
  remove?: (arg: AgentScheduleIdArg) => AgentScheduleActionResponse | Promise<AgentScheduleActionResponse>;
  draft?: (arg: AgentScheduleIdArg) => AgentScheduleOrderDraftResponse | StaticQueryFailure | undefined;
  approve?: (arg: AgentScheduleApproveArg) => AgentScheduleApproveResponse | Promise<AgentScheduleApproveResponse>;
}

/** An `AgentSchedulesApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentSchedulesApi = (data: StaticAgentSchedulesData): AgentSchedulesApi => ({
  useAgentSchedulesQuery: staticQueryHook((arg) => data.list?.(arg ?? {})),
  useAgentScheduleRunsQuery: staticQueryHook((arg) => data.runs?.(arg)),
  usePauseAgentScheduleMutation: staticMutationHook((arg) => data.pause?.(arg) ?? {}),
  useResumeAgentScheduleMutation: staticMutationHook((arg) => data.resume?.(arg) ?? {}),
  useRunAgentScheduleNowMutation: staticMutationHook((arg) => data.runNow?.(arg) ?? {}),
  useUpdateAgentScheduleMutation: staticMutationHook((arg) => data.update?.(arg) ?? {}),
  useDeleteAgentScheduleMutation: staticMutationHook((arg) => data.remove?.(arg) ?? {}),
  useAgentScheduleOrderDraftQuery: staticQueryHook((arg) => data.draft?.(arg)),
  useApproveAgentScheduleMutation: staticMutationHook((arg) => data.approve?.(arg) ?? {}),
});
