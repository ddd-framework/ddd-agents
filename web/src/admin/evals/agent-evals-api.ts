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
import { useEffect, useState } from "react";
import { AGENT_QUALITY_TAG } from "../quality/agent-quality-api";
import { evalRunPollingIntervalOf } from "./agent-evals-format";
import type {
  AgentEvalActiveRunResponse,
  AgentEvalEstimateArg,
  AgentEvalEstimateResponse,
  AgentEvalFollowUpSelectionArg,
  AgentEvalFollowUpSelectionResponse,
  AgentEvalRun,
  AgentEvalRunArg,
  AgentEvalRunResponse,
  AgentEvalRunStartArg,
  AgentEvalSuitesResponse,
} from "./agent-evals-types";

/** The cache tag type of the eval-run reads (ids `SUITES`, `ACTIVE_RUN`, `RUN_PROGRESS`, `FOLLOW_UP`). */
export const AGENT_EVALS_TAG = "AdminUiAgentEvals";

/** The hooks `createAgentEvalsApi` returns; the eval screens take them as `evalsApi`. */
export interface AgentEvalsApi {
  /** `GET /suites`: the suites with their cases, the facts of the stage and the active run. */
  useEvalSuitesQuery: ApiQueryHook<void, AgentEvalSuitesResponse>;
  /** `POST /estimates`: the estimate of a selection now. Writes nothing. */
  useEvalEstimateMutation: ApiMutationHook<AgentEvalEstimateArg, AgentEvalEstimateResponse>;
  /** `POST /runs`: starts a run (201); refused with 422 or 409. Refreshes the active run and the quality's run list. */
  useStartEvalRunMutation: ApiMutationHook<AgentEvalRunStartArg, AgentEvalRunResponse>;
  /** `GET /runs/active`: the run holding the stage's run slot, or null. Polls on its own while that run is active. */
  useActiveEvalRunQuery: ApiQueryHook<void, AgentEvalActiveRunResponse>;
  /** `GET /runs/{evalRunId}/progress`: one run as stored now. Polls on its own while the run is active (`EVAL_RUN_POLLING_INTERVAL_MS`), stops at an end state. */
  useEvalRunProgressQuery: ApiQueryHook<AgentEvalRunArg, AgentEvalRunResponse>;
  /** `POST /runs/{evalRunId}/stop`: cancels a start or stops a running run. Refreshes the run and the quality's lists. */
  useStopEvalRunMutation: ApiMutationHook<AgentEvalRunArg, AgentEvalRunResponse>;
  /** `GET /runs/{evalRunId}/followUpSelection?kind` or `GET /cases/{evalCaseId}/followUpSelection`: the selection of a rest run, a repeat or one case. */
  useEvalFollowUpSelectionQuery: ApiQueryHook<AgentEvalFollowUpSelectionArg, AgentEvalFollowUpSelectionResponse>;
}

export interface CreateAgentEvalsApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentEvalsTrait`, without a trailing slash (`/api/admin/ai/agentEvals`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentEvalsRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  const runPath = (evalRunId: number) => `${prefix}/runs/${encodeURIComponent(String(evalRunId))}`;
  return {
    suites: (): InjectedRequest => ({ url: `${prefix}/suites` }),
    estimate: ({ selection }: AgentEvalEstimateArg): InjectedRequest => ({ url: `${prefix}/estimates`, method: "POST", body: { selection } }),
    startRun: ({ selection, maxCostInUSD, confirmedEstimatedCostInUSD, followUpOfEvalRunId }: AgentEvalRunStartArg): InjectedRequest => ({
      url: `${prefix}/runs`,
      method: "POST",
      body: { selection, maxCostInUSD, confirmedEstimatedCostInUSD, ...(typeof followUpOfEvalRunId === "number" ? { followUpOfEvalRunId } : {}) },
    }),
    activeRun: (): InjectedRequest => ({ url: `${prefix}/runs/active` }),
    runProgress: ({ evalRunId }: AgentEvalRunArg): InjectedRequest => ({ url: `${runPath(evalRunId)}/progress` }),
    stopRun: ({ evalRunId }: AgentEvalRunArg): InjectedRequest => ({ url: `${runPath(evalRunId)}/stop`, method: "POST" }),
    followUpSelection: (reference: AgentEvalFollowUpSelectionArg): InjectedRequest =>
      reference.kind === "CASE"
        ? { url: `${prefix}/cases/${encodeURIComponent(String(reference.evalCaseId))}/followUpSelection` }
        : { url: `${runPath(reference.evalRunId)}/followUpSelection${toQueryString({ kind: reference.kind })}` },
  };
};

const SUITES = { type: AGENT_EVALS_TAG, id: "SUITES" } as const;
const ACTIVE_RUN = { type: AGENT_EVALS_TAG, id: "ACTIVE_RUN" } as const;
const RUN_PROGRESS = { type: AGENT_EVALS_TAG, id: "RUN_PROGRESS" } as const;
const FOLLOW_UP = { type: AGENT_EVALS_TAG, id: "FOLLOW_UP" } as const;
const QUALITY_EVAL_RUNS = { type: AGENT_QUALITY_TAG, id: "EVAL_RUNS" } as const;
const QUALITY_EVAL_RUN = { type: AGENT_QUALITY_TAG, id: "EVAL_RUN" } as const;
const QUALITY_SUMMARY = { type: AGENT_QUALITY_TAG, id: "SUMMARY" } as const;

/** The operations as injected. The estimate is a mutation without tags (a POST that writes nothing); start and stop refresh the run reads and the quality's run list. */
export const agentEvalsEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentEvalsRequests(apiPrefix);
  return {
    adminUiAgentEvalsSuites: { kind: "query", request: requests.suites, providesTags: [SUITES] },
    adminUiAgentEvalsEstimate: { kind: "mutation", request: requests.estimate },
    adminUiAgentEvalsStartRun: { kind: "mutation", request: requests.startRun, invalidatesTags: [SUITES, ACTIVE_RUN, RUN_PROGRESS, FOLLOW_UP, QUALITY_EVAL_RUNS, QUALITY_SUMMARY] },
    adminUiAgentEvalsActiveRun: { kind: "query", request: requests.activeRun, providesTags: [ACTIVE_RUN] },
    adminUiAgentEvalsRunProgress: { kind: "query", request: requests.runProgress, providesTags: [RUN_PROGRESS] },
    adminUiAgentEvalsStopRun: { kind: "mutation", request: requests.stopRun, invalidatesTags: [SUITES, ACTIVE_RUN, RUN_PROGRESS, FOLLOW_UP, QUALITY_EVAL_RUNS, QUALITY_EVAL_RUN, QUALITY_SUMMARY] },
    adminUiAgentEvalsFollowUpSelection: { kind: "query", request: requests.followUpSelection, providesTags: [FOLLOW_UP] },
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * A query hook of one run that polls on its own: every `EVAL_RUN_POLLING_INTERVAL_MS` while the answered run is
 * active (PREPARING, RUNNING, STOPPING), never once it ended. A `pollingInterval` the caller passes wins.
 */
export const withEvalRunPolling = <TArg, TData>(useQuery: ApiQueryHook<TArg, TData>, runOf: (data: TData | undefined) => AgentEvalRun | null | undefined): ApiQueryHook<TArg, TData> => {
  const useEvalRunPollingQuery: ApiQueryHook<TArg, TData> = (arg, options) => {
    const [pollingInterval, setPollingInterval] = useState(0);
    const result = useQuery(arg, { ...options, pollingInterval: options?.pollingInterval ?? pollingInterval });
    const nextInterval = evalRunPollingIntervalOf(runOf(result.data));
    useEffect(() => {
      setPollingInterval(nextInterval);
    }, [nextInterval]);
    return result;
  };
  return useEvalRunPollingQuery;
};

const runOfResponse = (data: AgentEvalRunResponse | AgentEvalActiveRunResponse | undefined): AgentEvalRun | null | undefined => data?.evalRun;

/**
 * Injects the eval-run operations into the host's RTK Query api and returns their hooks. Call it once at module scope:
 * `export const agentEvalsApi = createAgentEvalsApi({ baseApi, apiPrefix: "/api/admin/ai/agentEvals" });`
 */
export const createAgentEvalsApi = ({ baseApi, apiPrefix }: CreateAgentEvalsApiOptions): AgentEvalsApi =>
  injectEndpointsOnce(baseApi, `agentEvals:${trimApiPrefix(apiPrefix)}`, [AGENT_EVALS_TAG, AGENT_QUALITY_TAG], agentEvalsEndpointDefinitions(apiPrefix), (hookOf) => ({
    useEvalSuitesQuery: hookOf("adminUiAgentEvalsSuites") as AgentEvalsApi["useEvalSuitesQuery"],
    useEvalEstimateMutation: hookOf("adminUiAgentEvalsEstimate") as AgentEvalsApi["useEvalEstimateMutation"],
    useStartEvalRunMutation: hookOf("adminUiAgentEvalsStartRun") as AgentEvalsApi["useStartEvalRunMutation"],
    useActiveEvalRunQuery: withEvalRunPolling(hookOf("adminUiAgentEvalsActiveRun") as AgentEvalsApi["useActiveEvalRunQuery"], runOfResponse),
    useEvalRunProgressQuery: withEvalRunPolling(hookOf("adminUiAgentEvalsRunProgress") as AgentEvalsApi["useEvalRunProgressQuery"], runOfResponse),
    useStopEvalRunMutation: hookOf("adminUiAgentEvalsStopRun") as AgentEvalsApi["useStopEvalRunMutation"],
    useEvalFollowUpSelectionQuery: hookOf("adminUiAgentEvalsFollowUpSelection") as AgentEvalsApi["useEvalFollowUpSelectionQuery"],
  }));

/** Fixed answers of a `createStaticAgentEvalsApi`; a query without one stays loading. */
export interface StaticAgentEvalsData {
  suites?: () => AgentEvalSuitesResponse | StaticQueryFailure | undefined;
  /** The answer of an estimate; default none (an empty answer). A thrown error is the failed request. */
  estimate?: (arg: AgentEvalEstimateArg) => AgentEvalEstimateResponse | Promise<AgentEvalEstimateResponse>;
  /** The answer of a start; a thrown `{ status, data }` is the refusal (422 / 409). */
  startRun?: (arg: AgentEvalRunStartArg) => AgentEvalRunResponse | Promise<AgentEvalRunResponse>;
  activeRun?: () => AgentEvalActiveRunResponse | StaticQueryFailure | undefined;
  runProgress?: (arg: AgentEvalRunArg) => AgentEvalRunResponse | StaticQueryFailure | undefined;
  stopRun?: (arg: AgentEvalRunArg) => AgentEvalRunResponse | Promise<AgentEvalRunResponse>;
  followUpSelection?: (arg: AgentEvalFollowUpSelectionArg) => AgentEvalFollowUpSelectionResponse | StaticQueryFailure | undefined;
}

/** An `AgentEvalsApi` answering fixed payloads, without a store or a request (previews, tests, reviews). Polls like the real one (the static hooks ignore it). */
export const createStaticAgentEvalsApi = (data: StaticAgentEvalsData): AgentEvalsApi => ({
  useEvalSuitesQuery: staticQueryHook(() => data.suites?.()),
  useEvalEstimateMutation: staticMutationHook((arg) => data.estimate?.(arg) ?? {}),
  useStartEvalRunMutation: staticMutationHook((arg) => data.startRun?.(arg) ?? { evalRun: null }),
  useActiveEvalRunQuery: withEvalRunPolling(staticQueryHook(() => data.activeRun?.()), runOfResponse),
  useEvalRunProgressQuery: withEvalRunPolling(staticQueryHook((arg) => data.runProgress?.(arg)), runOfResponse),
  useStopEvalRunMutation: staticMutationHook((arg) => data.stopRun?.(arg) ?? { evalRun: null }),
  useEvalFollowUpSelectionQuery: staticQueryHook((arg) => data.followUpSelection?.(arg)),
});
