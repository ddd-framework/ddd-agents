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
  AgentQualityEvalCaseDraftArg,
  AgentQualityEvalCaseDraftResponse,
  AgentQualityEvalRunArg,
  AgentQualityEvalRunResponse,
  AgentQualityEvalRunsArg,
  AgentQualityEvalRunsResponse,
  AgentQualityFailuresResponse,
  AgentQualityRangeArg,
  AgentQualitySummaryResponse,
} from "./agent-quality-types";

/** The cache tag type of the quality reads (ids `SUMMARY`, `FAILURES`, `EVAL_RUNS`, `EVAL_RUN`). */
export const AGENT_QUALITY_TAG = "AdminUiAgentQuality";

/** The hooks `createAgentQualityApi` returns; the quality screens and `SaveAsEvalCaseDialog` take them as `api`. */
export interface AgentQualityApi {
  /** `GET /summary?from&to`: the figures of the period and of the period before, the newest evaluation run. */
  useQualitySummaryQuery: ApiQueryHook<AgentQualityRangeArg, AgentQualitySummaryResponse>;
  /** `GET /failures?from&to`: the failures of the period, grouped by kind and tool or model. */
  useQualityFailuresQuery: ApiQueryHook<AgentQualityRangeArg, AgentQualityFailuresResponse>;
  /** `GET /evalRuns?limit&offset`: the recorded evaluation runs, the newest first. */
  useQualityEvalRunsQuery: ApiQueryHook<AgentQualityEvalRunsArg, AgentQualityEvalRunsResponse>;
  /** `GET /evalRuns/{evalRunId}?verdicts&top&skip`: one run with a page of its cases. */
  useQualityEvalRunQuery: ApiQueryHook<AgentQualityEvalRunArg, AgentQualityEvalRunResponse>;
  /** `POST /evalCases`: drafts an evaluation case from a stored turn. Answers a document; nothing is written. */
  useDraftEvalCaseMutation: ApiMutationHook<AgentQualityEvalCaseDraftArg, AgentQualityEvalCaseDraftResponse>;
}

export interface CreateAgentQualityApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentQualityTrait`, without a trailing slash (`/api/admin/ai/agentQuality`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentQualityRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  return {
    summary: (arg: AgentQualityRangeArg = {}): InjectedRequest => ({ url: `${prefix}/summary${toQueryString({ from: arg.from, to: arg.to })}` }),
    failures: (arg: AgentQualityRangeArg = {}): InjectedRequest => ({ url: `${prefix}/failures${toQueryString({ from: arg.from, to: arg.to })}` }),
    evalRuns: (arg: AgentQualityEvalRunsArg = {}): InjectedRequest => ({ url: `${prefix}/evalRuns${toQueryString({ limit: arg.limit, offset: arg.offset })}` }),
    evalRun: ({ evalRunId, verdicts, top, skip }: AgentQualityEvalRunArg): InjectedRequest => ({
      url: `${prefix}/evalRuns/${encodeURIComponent(String(evalRunId))}${toQueryString({ verdicts: verdicts !== undefined && verdicts.length > 0 ? verdicts.join(",") : undefined, top, skip })}`,
    }),
    draftEvalCase: ({ conversationId, messageId, messageIndex }: AgentQualityEvalCaseDraftArg): InjectedRequest => ({
      url: `${prefix}/evalCases`,
      method: "POST",
      body: { conversationId, ...(messageId !== undefined ? { messageId } : {}), ...(messageId === undefined && messageIndex !== undefined ? { messageIndex } : {}) },
    }),
  };
};

const SUMMARY = { type: AGENT_QUALITY_TAG, id: "SUMMARY" } as const;
const FAILURES = { type: AGENT_QUALITY_TAG, id: "FAILURES" } as const;
const EVAL_RUNS = { type: AGENT_QUALITY_TAG, id: "EVAL_RUNS" } as const;
const EVAL_RUN = { type: AGENT_QUALITY_TAG, id: "EVAL_RUN" } as const;

/** The operations as injected. The draft is a mutation without tags: it writes nothing. */
export const agentQualityEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentQualityRequests(apiPrefix);
  return {
    adminUiAgentQualitySummary: { kind: "query", request: requests.summary, providesTags: [SUMMARY] },
    adminUiAgentQualityFailures: { kind: "query", request: requests.failures, providesTags: [FAILURES] },
    adminUiAgentQualityEvalRuns: { kind: "query", request: requests.evalRuns, providesTags: [EVAL_RUNS] },
    adminUiAgentQualityEvalRun: { kind: "query", request: requests.evalRun, providesTags: [EVAL_RUN] },
    adminUiAgentQualityDraftEvalCase: { kind: "mutation", request: requests.draftEvalCase },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the quality operations into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentQualityApi = createAgentQualityApi({ baseApi, apiPrefix: "/api/admin/ai/agentQuality" });`
 */
export const createAgentQualityApi = ({ baseApi, apiPrefix }: CreateAgentQualityApiOptions): AgentQualityApi =>
  injectEndpointsOnce(
    baseApi,
    `agentQuality:${trimApiPrefix(apiPrefix)}`,
    [AGENT_QUALITY_TAG],
    agentQualityEndpointDefinitions(apiPrefix),
    (hookOf) => ({
      useQualitySummaryQuery: hookOf("adminUiAgentQualitySummary") as AgentQualityApi["useQualitySummaryQuery"],
      useQualityFailuresQuery: hookOf("adminUiAgentQualityFailures") as AgentQualityApi["useQualityFailuresQuery"],
      useQualityEvalRunsQuery: hookOf("adminUiAgentQualityEvalRuns") as AgentQualityApi["useQualityEvalRunsQuery"],
      useQualityEvalRunQuery: hookOf("adminUiAgentQualityEvalRun") as AgentQualityApi["useQualityEvalRunQuery"],
      useDraftEvalCaseMutation: hookOf("adminUiAgentQualityDraftEvalCase") as AgentQualityApi["useDraftEvalCaseMutation"],
    }),
  );

/** Fixed answers of a `createStaticAgentQualityApi`; a query without one stays loading. */
export interface StaticAgentQualityData {
  summary?: (arg: AgentQualityRangeArg) => AgentQualitySummaryResponse | StaticQueryFailure | undefined;
  failures?: (arg: AgentQualityRangeArg) => AgentQualityFailuresResponse | StaticQueryFailure | undefined;
  evalRuns?: (arg: AgentQualityEvalRunsArg) => AgentQualityEvalRunsResponse | StaticQueryFailure | undefined;
  evalRun?: (arg: AgentQualityEvalRunArg) => AgentQualityEvalRunResponse | StaticQueryFailure | undefined;
  /** The answer of a draft; default an empty draft. A thrown error is the failed request. */
  draftEvalCase?: (arg: AgentQualityEvalCaseDraftArg) => AgentQualityEvalCaseDraftResponse | Promise<AgentQualityEvalCaseDraftResponse>;
}

/** An `AgentQualityApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentQualityApi = (data: StaticAgentQualityData): AgentQualityApi => ({
  useQualitySummaryQuery: staticQueryHook((arg) => data.summary?.(arg ?? {})),
  useQualityFailuresQuery: staticQueryHook((arg) => data.failures?.(arg ?? {})),
  useQualityEvalRunsQuery: staticQueryHook((arg) => data.evalRuns?.(arg ?? {})),
  useQualityEvalRunQuery: staticQueryHook((arg) => data.evalRun?.(arg)),
  useDraftEvalCaseMutation: staticMutationHook((arg) => data.draftEvalCase?.(arg) ?? { evalCase: null }),
});
