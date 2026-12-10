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
import { type AgentInspectContextApi, createAgentInspectContextApi, createStaticAgentInspectContextApi, type StaticAgentInspectContextData } from "../context/agent-inspect-context-api";
import type {
  AgentInspectBackgroundJobsResponse,
  AgentInspectCompactionNodesResponse,
  AgentInspectConversationArg,
  AgentInspectConversationResponse,
  AgentInspectConversationsResponse,
  AgentInspectDelegationsResponse,
  AgentInspectDriveArg,
  AgentInspectDriveResponse,
  AgentInspectFileChangeArg,
  AgentInspectFileChangeDiffResponse,
  AgentInspectFileChangesResponse,
  AgentInspectListArg,
  AgentInspectMessageRouteArg,
  AgentInspectMessageTextResponse,
  AgentInspectMetricsResponse,
  AgentInspectRealtimeTokenResponse,
  AgentInspectStepConfirmationArg,
  AgentInspectActivityArg,
  AgentInspectStepConfirmationResponse,
  AgentInspectRunControlResponse,
  AgentInspectRunSettingsArg,
  AgentInspectRunSettingsResponse,
  AgentInspectSandboxResponse,
  AgentInspectToolCallReplayResponse,
  AgentInspectToolCallResultResponse,
  AgentInspectTraceArg,
  AgentInspectTraceResponse,
  AgentInspectTruncateArg,
  AgentInspectTruncateResponse,
  AgentInspectWorkedSubjectsArg,
  AgentInspectWorkedSubjectsResponse,
  AgentInspectRunsArg,
  AgentInspectRunsResponse,
  AgentInspectWorkspaceFilesArg,
  AgentInspectWorkspaceFilesResponse,
} from "./agent-inspect-types";

/** The cache tag type of the inspection reads (ids `LIST`, `METRICS`, `CONVERSATION`). */
export const AGENT_INSPECT_TAG = "AdminUiAgentInspect";

/**
 * The hooks `createAgentInspectApi` returns; the conversation screens take them as `api`. Every read of one
 * conversation carries the tag `CONVERSATION`, so an admin action (drive, truncate, run settings, cancel, stop)
 * refreshes the open detail, the list and the metrics.
 */
export interface AgentInspectApi {
  /** `GET /list`: a page of conversations with the labels of their accounts and spaces. */
  useConversationsQuery: ApiQueryHook<AgentInspectListArg, AgentInspectConversationsResponse>;
  /** `GET /metrics`: the figures of the period and of the period before. */
  useMetricsQuery: ApiQueryHook<AgentInspectListArg, AgentInspectMetricsResponse>;
  /** `GET /{id}`: the header of one conversation. */
  useConversationQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectConversationResponse>;
  /** `GET /{id}/trace`: a window of turns with their steps (`mapAgentInspectTrace` reads the answer). */
  useTraceQuery: ApiQueryHook<AgentInspectTraceArg, AgentInspectTraceResponse>;
  /** `GET /{id}/delegations` (`mapAgentInspectDelegationTree`). */
  useDelegationsQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectDelegationsResponse>;
  /** `GET /{id}/fileChanges` (`mapAgentInspectFileChanges`). */
  useFileChangesQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectFileChangesResponse>;
  /** `GET /{id}/workedSubjects`: the records the run worked on (`mapAgentInspectWorkedSubjects`); empty at trace level RESULT. */
  useWorkedSubjectsQuery: ApiQueryHook<AgentInspectWorkedSubjectsArg, AgentInspectWorkedSubjectsResponse>;
  /** `GET /{id}/backgroundJobs`: the background jobs of the conversation's tree (`mapAgentInspectBackgroundJobs`); empty at trace level RESULT. */
  useBackgroundJobsQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectBackgroundJobsResponse>;
  /** `GET /{id}/fileChanges/{fileChangeId}/diff`: the whole diff of one change. */
  useFileChangeDiffQuery: ApiQueryHook<AgentInspectFileChangeArg, AgentInspectFileChangeDiffResponse>;
  /** `GET /{id}/sandbox` (`mapAgentInspectSandboxChronicle`). */
  useSandboxQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectSandboxResponse>;
  /** `GET /{id}/compactionNodes`. */
  useCompactionNodesQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectCompactionNodesResponse>;
  /** `GET /{id}/toolCalls/{messageId}/result`: the whole stored result of a tool call. */
  useToolCallResultQuery: ApiQueryHook<AgentInspectMessageRouteArg, AgentInspectToolCallResultResponse>;
  /** `GET /{id}/messages/{messageId}/text`: the whole text of a message the trace cut (`mapAgentInspectMessageText`). */
  useMessageTextQuery: ApiQueryHook<AgentInspectMessageRouteArg, AgentInspectMessageTextResponse>;
  /** `GET /{id}/stepConfirmations/{stepConfirmationId}`: a stored step as it is, read-only (`mapWireStepConfirmation`). */
  useStepConfirmationQuery: ApiQueryHook<AgentInspectStepConfirmationArg, AgentInspectStepConfirmationResponse>;
  /** `GET /{id}/realtimeToken`: the read grant of the conversation's change signal (404 without the host's transport). */
  useRealtimeTokenQuery: ApiQueryHook<AgentInspectConversationArg, AgentInspectRealtimeTokenResponse>;
  /**
   * `GET /{id}/workspaceFiles`: the files of the conversation for the tab "Workspace", downloads included, with the
   * drive's state for the reader and the counts per round. Optional: a host whose server has no such route leaves it
   * out and the tab shows the recorded file changes.
   */
  useWorkspaceFilesQuery?: ApiQueryHook<AgentInspectWorkspaceFilesArg, AgentInspectWorkspaceFilesResponse>;
  /** `GET /{id}/runs`: every run of the background-job tools, detached or in its step; optional like the files. */
  useRunsQuery?: ApiQueryHook<AgentInspectRunsArg, AgentInspectRunsResponse>;
  /** `POST /{id}/drive`: writes a message as admin and runs a turn. */
  useDriveMutation: ApiMutationHook<AgentInspectDriveArg, AgentInspectDriveResponse>;
  /** `POST /{id}/truncate`: truncates from a position. */
  useTruncateMutation: ApiMutationHook<AgentInspectTruncateArg, AgentInspectTruncateResponse>;
  /** `POST /{id}/runSettings`: sets run settings on the conversation. */
  useRunSettingsMutation: ApiMutationHook<AgentInspectRunSettingsArg, AgentInspectRunSettingsResponse>;
  /** `POST /{id}/toolCalls/{messageId}/replay`: runs a reading tool again with the stored arguments. */
  useReplayToolCallMutation: ApiMutationHook<AgentInspectMessageRouteArg, AgentInspectToolCallReplayResponse>;
  /** `POST /{id}/cancel`: asks the running turn to end at its next step. */
  useCancelRunMutation: ApiMutationHook<AgentInspectConversationArg, AgentInspectRunControlResponse>;
  /** `POST /{id}/stop`: ends the run at once. */
  useStopRunMutation: ApiMutationHook<AgentInspectConversationArg, AgentInspectRunControlResponse>;
  /** The context composition and the sent payload of a message's model call, for the context panels. */
  context: AgentInspectContextApi;
}

export interface CreateAgentInspectApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts the inspection and drive traits, without a trailing slash (`/api/admin/ai/agentInspect`). */
  apiPrefix: string;
}

const joined = (values: readonly (string | number)[] | undefined): string | undefined =>
  values !== undefined && values.length > 0 ? values.join(",") : undefined;

/** The query string of the list and the metrics: the filters as the request DTO names them, lists comma-separated. */
export const buildAgentInspectListQuery = (arg: AgentInspectListArg = {}, withPaging = true): string =>
  toQueryString({
    from: arg.from,
    to: arg.to,
    accountIds: joined(arg.accountIds),
    agentSpaceIds: joined(arg.agentSpaceIds),
    runStates: joined(arg.runStates),
    purposeName: arg.purposeName,
    origin: arg.origin,
    chatChannelId: arg.chatChannelId,
    modelName: arg.modelName,
    toolName: arg.toolName,
    loadedSkillName: arg.loadedSkillName,
    minimumCostInUSD: arg.minimumCostInUSD,
    search: arg.search,
    segment: arg.segment,
    sortBy: withPaging ? arg.sortBy : undefined,
    includeEvalRuns: arg.includeEvalRuns === true ? 1 : undefined,
    limit: withPaging ? arg.limit : undefined,
    offset: withPaging ? arg.offset : undefined,
  });

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentInspectRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  const conversationPath = ({ conversationId }: AgentInspectConversationArg): string => `${prefix}/${encodeURIComponent(String(conversationId))}`;
  const post = (url: string, body?: unknown): InjectedRequest => ({ url, method: "POST", body: body ?? {} });
  return {
    conversations: (arg: AgentInspectListArg = {}): InjectedRequest => ({ url: `${prefix}/list${buildAgentInspectListQuery(arg)}` }),
    metrics: (arg: AgentInspectListArg = {}): InjectedRequest => ({ url: `${prefix}/metrics${buildAgentInspectListQuery(arg, false)}` }),
    conversation: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: conversationPath(arg) }),
    trace: (arg: AgentInspectTraceArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/trace${toQueryString({
        detailLevel: arg.detailLevel,
        fromTurnNumber: arg.fromTurnNumber,
        limit: arg.limit,
        afterMessageIndex: arg.afterMessageIndex,
        includeTruncated: arg.includeTruncated === true ? 1 : undefined,
        onlySubjectEntityClass: arg.onlySubjectEntityClass,
        onlySubjectEntityId: arg.onlySubjectEntityId,
      })}`,
    }),
    delegations: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/delegations` }),
    fileChanges: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/fileChanges` }),
    workedSubjects: (arg: AgentInspectWorkedSubjectsArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/workedSubjects${toQueryString({ afterId: arg.afterId, limit: arg.limit })}`,
    }),
    backgroundJobs: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/backgroundJobs` }),
    fileChangeDiff: (arg: AgentInspectFileChangeArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/fileChanges/${encodeURIComponent(String(arg.fileChangeId))}/diff`,
    }),
    sandbox: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/sandbox` }),
    compactionNodes: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/compactionNodes` }),
    toolCallResult: (arg: AgentInspectMessageRouteArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/toolCalls/${encodeURIComponent(String(arg.messageId))}/result`,
    }),
    messageText: (arg: AgentInspectMessageRouteArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/messages/${encodeURIComponent(String(arg.messageId))}/text`,
    }),
    stepConfirmation: (arg: AgentInspectStepConfirmationArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/stepConfirmations/${encodeURIComponent(String(arg.stepConfirmationId))}`,
    }),
    realtimeToken: (arg: AgentInspectConversationArg): InjectedRequest => ({ url: `${conversationPath(arg)}/realtimeToken` }),
    workspaceFiles: (arg: AgentInspectWorkspaceFilesArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/workspaceFiles${toQueryString({
        turnNumber: arg.turnNumber,
        changeTypes: joined(arg.changeTypes),
        states: joined(arg.states),
        onlyPosted: arg.onlyPosted === true ? 1 : undefined,
        onlyShown: arg.onlyShown === true ? 1 : undefined,
        agentBackgroundJobId: arg.agentBackgroundJobId,
        stepId: arg.stepId,
        limit: arg.limit,
        offset: arg.offset,
      })}`,
    }),
    runs: (arg: AgentInspectRunsArg): InjectedRequest => ({ url: `${conversationPath(arg)}/runs${toQueryString({ turnNumber: arg.turnNumber })}` }),
    activity: (arg: AgentInspectActivityArg): InjectedRequest => ({
      url: `${conversationPath(arg)}/activity${arg.turnMessageId != null ? `?turnMessageId=${encodeURIComponent(String(arg.turnMessageId))}` : ""}`,
    }),
    drive: ({ conversationId, ...body }: AgentInspectDriveArg): InjectedRequest => post(`${conversationPath({ conversationId })}/drive`, body),
    truncate: ({ conversationId, fromIndex }: AgentInspectTruncateArg): InjectedRequest =>
      post(`${conversationPath({ conversationId })}/truncate`, { fromIndex }),
    runSettings: ({ conversationId, runSettingsOverride }: AgentInspectRunSettingsArg): InjectedRequest =>
      post(`${conversationPath({ conversationId })}/runSettings`, { runSettingsOverride }),
    replayToolCall: (arg: AgentInspectMessageRouteArg): InjectedRequest =>
      post(`${conversationPath(arg)}/toolCalls/${encodeURIComponent(String(arg.messageId))}/replay`),
    cancelRun: (arg: AgentInspectConversationArg): InjectedRequest => post(`${conversationPath(arg)}/cancel`),
    stopRun: (arg: AgentInspectConversationArg): InjectedRequest => post(`${conversationPath(arg)}/stop`),
  };
};

const LIST = { type: AGENT_INSPECT_TAG, id: "LIST" } as const;
const METRICS = { type: AGENT_INSPECT_TAG, id: "METRICS" } as const;
const CONVERSATION = { type: AGENT_INSPECT_TAG, id: "CONVERSATION" } as const;
/** What an admin action changes: the open conversation, its row in the list and the figures. */
const CHANGED_BY_AN_ACTION = [CONVERSATION, LIST, METRICS] as const;

/** The operations as injected. */
export const agentInspectEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentInspectRequests(apiPrefix);
  return {
    adminUiAgentInspectConversations: { kind: "query", request: requests.conversations, providesTags: [LIST] },
    adminUiAgentInspectMetrics: { kind: "query", request: requests.metrics, providesTags: [METRICS] },
    adminUiAgentInspectConversation: { kind: "query", request: requests.conversation, providesTags: [CONVERSATION] },
    adminUiAgentInspectTrace: { kind: "query", request: requests.trace, providesTags: [CONVERSATION] },
    adminUiAgentInspectDelegations: { kind: "query", request: requests.delegations, providesTags: [CONVERSATION] },
    adminUiAgentInspectFileChanges: { kind: "query", request: requests.fileChanges, providesTags: [CONVERSATION] },
    adminUiAgentInspectWorkedSubjects: { kind: "query", request: requests.workedSubjects, providesTags: [CONVERSATION] },
    adminUiAgentInspectBackgroundJobs: { kind: "query", request: requests.backgroundJobs, providesTags: [CONVERSATION] },
    adminUiAgentInspectFileChangeDiff: { kind: "query", request: requests.fileChangeDiff },
    adminUiAgentInspectSandbox: { kind: "query", request: requests.sandbox, providesTags: [CONVERSATION] },
    adminUiAgentInspectCompactionNodes: { kind: "query", request: requests.compactionNodes, providesTags: [CONVERSATION] },
    adminUiAgentInspectToolCallResult: { kind: "query", request: requests.toolCallResult },
    adminUiAgentInspectMessageText: { kind: "query", request: requests.messageText },
    adminUiAgentInspectStepConfirmation: { kind: "query", request: requests.stepConfirmation, providesTags: [CONVERSATION] },
    adminUiAgentInspectRealtimeToken: { kind: "query", request: requests.realtimeToken },
    adminUiAgentInspectActivity: { kind: "query", request: requests.activity },
    adminUiAgentInspectWorkspaceFiles: { kind: "query", request: requests.workspaceFiles, providesTags: [CONVERSATION] },
    adminUiAgentInspectRuns: { kind: "query", request: requests.runs, providesTags: [CONVERSATION] },
    adminUiAgentInspectDrive: { kind: "mutation", request: requests.drive, invalidatesTags: CHANGED_BY_AN_ACTION },
    adminUiAgentInspectTruncate: { kind: "mutation", request: requests.truncate, invalidatesTags: CHANGED_BY_AN_ACTION },
    adminUiAgentInspectRunSettings: { kind: "mutation", request: requests.runSettings, invalidatesTags: CHANGED_BY_AN_ACTION },
    adminUiAgentInspectReplayToolCall: { kind: "mutation", request: requests.replayToolCall },
    adminUiAgentInspectCancelRun: { kind: "mutation", request: requests.cancelRun, invalidatesTags: CHANGED_BY_AN_ACTION },
    adminUiAgentInspectStopRun: { kind: "mutation", request: requests.stopRun, invalidatesTags: CHANGED_BY_AN_ACTION },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the inspection and drive operations into the host's RTK Query api and returns their hooks. Call it once at
 * module scope:
 * `export const agentInspectApi = createAgentInspectApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/agentInspect" });`
 */
export const createAgentInspectApi = ({ baseApi, apiPrefix }: CreateAgentInspectApiOptions): AgentInspectApi => {
  const hooks = injectEndpointsOnce(
    baseApi,
    `agentInspect:${trimApiPrefix(apiPrefix)}`,
    [AGENT_INSPECT_TAG],
    agentInspectEndpointDefinitions(apiPrefix),
    (hookOf): Omit<AgentInspectApi, "context"> => ({
      useConversationsQuery: hookOf("adminUiAgentInspectConversations") as AgentInspectApi["useConversationsQuery"],
      useMetricsQuery: hookOf("adminUiAgentInspectMetrics") as AgentInspectApi["useMetricsQuery"],
      useConversationQuery: hookOf("adminUiAgentInspectConversation") as AgentInspectApi["useConversationQuery"],
      useTraceQuery: hookOf("adminUiAgentInspectTrace") as AgentInspectApi["useTraceQuery"],
      useDelegationsQuery: hookOf("adminUiAgentInspectDelegations") as AgentInspectApi["useDelegationsQuery"],
      useFileChangesQuery: hookOf("adminUiAgentInspectFileChanges") as AgentInspectApi["useFileChangesQuery"],
      useWorkedSubjectsQuery: hookOf("adminUiAgentInspectWorkedSubjects") as AgentInspectApi["useWorkedSubjectsQuery"],
      useBackgroundJobsQuery: hookOf("adminUiAgentInspectBackgroundJobs") as AgentInspectApi["useBackgroundJobsQuery"],
      useFileChangeDiffQuery: hookOf("adminUiAgentInspectFileChangeDiff") as AgentInspectApi["useFileChangeDiffQuery"],
      useSandboxQuery: hookOf("adminUiAgentInspectSandbox") as AgentInspectApi["useSandboxQuery"],
      useCompactionNodesQuery: hookOf("adminUiAgentInspectCompactionNodes") as AgentInspectApi["useCompactionNodesQuery"],
      useToolCallResultQuery: hookOf("adminUiAgentInspectToolCallResult") as AgentInspectApi["useToolCallResultQuery"],
      useMessageTextQuery: hookOf("adminUiAgentInspectMessageText") as AgentInspectApi["useMessageTextQuery"],
      useStepConfirmationQuery: hookOf("adminUiAgentInspectStepConfirmation") as AgentInspectApi["useStepConfirmationQuery"],
      useRealtimeTokenQuery: hookOf("adminUiAgentInspectRealtimeToken") as AgentInspectApi["useRealtimeTokenQuery"],
      useWorkspaceFilesQuery: hookOf("adminUiAgentInspectWorkspaceFiles") as AgentInspectApi["useWorkspaceFilesQuery"],
      useRunsQuery: hookOf("adminUiAgentInspectRuns") as AgentInspectApi["useRunsQuery"],
      useDriveMutation: hookOf("adminUiAgentInspectDrive") as AgentInspectApi["useDriveMutation"],
      useTruncateMutation: hookOf("adminUiAgentInspectTruncate") as AgentInspectApi["useTruncateMutation"],
      useRunSettingsMutation: hookOf("adminUiAgentInspectRunSettings") as AgentInspectApi["useRunSettingsMutation"],
      useReplayToolCallMutation: hookOf("adminUiAgentInspectReplayToolCall") as AgentInspectApi["useReplayToolCallMutation"],
      useCancelRunMutation: hookOf("adminUiAgentInspectCancelRun") as AgentInspectApi["useCancelRunMutation"],
      useStopRunMutation: hookOf("adminUiAgentInspectStopRun") as AgentInspectApi["useStopRunMutation"],
    }),
  );
  return { ...hooks, context: createAgentInspectContextApi({ baseApi, apiPrefix }) };
};

type StaticAnswer<TArg, TData> = (arg: TArg) => TData | StaticQueryFailure | undefined;

/** Fixed answers of a `createStaticAgentInspectApi`; a query without one stays loading, a mutation without one answers `{}`. */
export interface StaticAgentInspectData extends StaticAgentInspectContextData {
  conversations?: StaticAnswer<AgentInspectListArg, AgentInspectConversationsResponse>;
  metrics?: StaticAnswer<AgentInspectListArg, AgentInspectMetricsResponse>;
  conversation?: StaticAnswer<AgentInspectConversationArg, AgentInspectConversationResponse>;
  trace?: StaticAnswer<AgentInspectTraceArg, AgentInspectTraceResponse>;
  delegations?: StaticAnswer<AgentInspectConversationArg, AgentInspectDelegationsResponse>;
  fileChanges?: StaticAnswer<AgentInspectConversationArg, AgentInspectFileChangesResponse>;
  workedSubjects?: StaticAnswer<AgentInspectWorkedSubjectsArg, AgentInspectWorkedSubjectsResponse>;
  backgroundJobs?: StaticAnswer<AgentInspectConversationArg, AgentInspectBackgroundJobsResponse>;
  fileChangeDiff?: StaticAnswer<AgentInspectFileChangeArg, AgentInspectFileChangeDiffResponse>;
  sandbox?: StaticAnswer<AgentInspectConversationArg, AgentInspectSandboxResponse>;
  compactionNodes?: StaticAnswer<AgentInspectConversationArg, AgentInspectCompactionNodesResponse>;
  toolCallResult?: StaticAnswer<AgentInspectMessageRouteArg, AgentInspectToolCallResultResponse>;
  messageText?: StaticAnswer<AgentInspectMessageRouteArg, AgentInspectMessageTextResponse>;
  stepConfirmation?: StaticAnswer<AgentInspectStepConfirmationArg, AgentInspectStepConfirmationResponse>;
  realtimeToken?: StaticAnswer<AgentInspectConversationArg, AgentInspectRealtimeTokenResponse>;
  /** Without it the static api has no workspace read (the tab shows the recorded file changes). */
  workspaceFiles?: StaticAnswer<AgentInspectWorkspaceFilesArg, AgentInspectWorkspaceFilesResponse>;
  /** Without it the static api has no runs read (the tab shows the background jobs). */
  runs?: StaticAnswer<AgentInspectRunsArg, AgentInspectRunsResponse>;
  drive?: (arg: AgentInspectDriveArg) => AgentInspectDriveResponse;
  truncate?: (arg: AgentInspectTruncateArg) => AgentInspectTruncateResponse;
  runSettings?: (arg: AgentInspectRunSettingsArg) => AgentInspectRunSettingsResponse;
  replayToolCall?: (arg: AgentInspectMessageRouteArg) => AgentInspectToolCallReplayResponse;
  cancelRun?: (arg: AgentInspectConversationArg) => AgentInspectRunControlResponse;
  stopRun?: (arg: AgentInspectConversationArg) => AgentInspectRunControlResponse;
}

/** An `AgentInspectApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentInspectApi = (data: StaticAgentInspectData): AgentInspectApi => ({
  useConversationsQuery: staticQueryHook((arg) => data.conversations?.(arg ?? {})),
  useMetricsQuery: staticQueryHook((arg) => data.metrics?.(arg ?? {})),
  useConversationQuery: staticQueryHook((arg) => data.conversation?.(arg)),
  useTraceQuery: staticQueryHook((arg) => data.trace?.(arg)),
  useDelegationsQuery: staticQueryHook((arg) => data.delegations?.(arg)),
  useFileChangesQuery: staticQueryHook((arg) => data.fileChanges?.(arg)),
  useWorkedSubjectsQuery: staticQueryHook((arg) => data.workedSubjects?.(arg)),
  useBackgroundJobsQuery: staticQueryHook((arg) => data.backgroundJobs?.(arg)),
  useFileChangeDiffQuery: staticQueryHook((arg) => data.fileChangeDiff?.(arg)),
  useSandboxQuery: staticQueryHook((arg) => data.sandbox?.(arg)),
  useCompactionNodesQuery: staticQueryHook((arg) => data.compactionNodes?.(arg)),
  useToolCallResultQuery: staticQueryHook((arg) => data.toolCallResult?.(arg)),
  useMessageTextQuery: staticQueryHook((arg) => data.messageText?.(arg)),
  useStepConfirmationQuery: staticQueryHook((arg) => data.stepConfirmation?.(arg)),
  useRealtimeTokenQuery: staticQueryHook((arg) => data.realtimeToken?.(arg)),
  ...(data.workspaceFiles ? { useWorkspaceFilesQuery: staticQueryHook((arg: AgentInspectWorkspaceFilesArg) => data.workspaceFiles?.(arg)) } : {}),
  ...(data.runs ? { useRunsQuery: staticQueryHook((arg: AgentInspectRunsArg) => data.runs?.(arg)) } : {}),
  useDriveMutation: staticMutationHook((arg) => data.drive?.(arg) ?? {}),
  useTruncateMutation: staticMutationHook((arg) => data.truncate?.(arg) ?? {}),
  useRunSettingsMutation: staticMutationHook((arg) => data.runSettings?.(arg) ?? {}),
  useReplayToolCallMutation: staticMutationHook((arg) => data.replayToolCall?.(arg) ?? {}),
  useCancelRunMutation: staticMutationHook((arg) => data.cancelRun?.(arg) ?? {}),
  useStopRunMutation: staticMutationHook((arg) => data.stopRun?.(arg) ?? {}),
  context: createStaticAgentInspectContextApi(data),
});
