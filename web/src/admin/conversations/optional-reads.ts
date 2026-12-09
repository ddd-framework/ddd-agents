import type { ApiQueryOptions, ApiQueryResult } from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { AgentInspectApi } from "./agent-inspect-api";
import type { AgentInspectRunsArg, AgentInspectRunsResponse, AgentInspectWorkspaceFilesArg, AgentInspectWorkspaceFilesResponse } from "./agent-inspect-types";

// The reads of the workspace view a host's api may lack (an older host binding, a static api without them): the
// screens then fall back to the reads every api has. Whether an api has a read does not change while it is mounted.

const NO_READ: ApiQueryResult<never> = { data: undefined, currentData: undefined, isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined };

const noRead = (): ApiQueryResult<never> => NO_READ;

/** `GET /{id}/workspaceFiles` when the api has it; otherwise an answer without data. */
export const useWorkspaceFilesRead = (api: AgentInspectApi, arg: AgentInspectWorkspaceFilesArg, options?: ApiQueryOptions): ApiQueryResult<AgentInspectWorkspaceFilesResponse> =>
  (api.useWorkspaceFilesQuery ?? noRead)(arg, options);

/** `GET /{id}/runs` when the api has it; otherwise an answer without data. */
export const useRunsRead = (api: AgentInspectApi, arg: AgentInspectRunsArg, options?: ApiQueryOptions): ApiQueryResult<AgentInspectRunsResponse> =>
  (api.useRunsQuery ?? noRead)(arg, options);
