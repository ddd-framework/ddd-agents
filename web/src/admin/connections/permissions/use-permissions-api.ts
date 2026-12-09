import type { ApiMutationHook, ApiQueryHook } from "@mgamadeus/ddd-admin-ui/logic/pure";
import type { AgentConnectionsApi } from "../agent-connections-api";
import { useAgentConnectionsContext } from "../agent-connections-context";

/** What a hook answers that the api object does not have: an error the screens show as "not available here". */
const UNAVAILABLE_ERROR = { status: 501, data: { message: "The permission routes are not mounted here." } } as const;

const unavailableQuery =
  <TArg, TData>(): ApiQueryHook<TArg, TData> =>
  () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: true, error: UNAVAILABLE_ERROR, refetch: () => undefined });

const unavailableMutation =
  <TArg, TData>(): ApiMutationHook<TArg, TData> =>
  () =>
  [
    () => ({
      unwrap: () => Promise.reject(UNAVAILABLE_ERROR),
      abort: () => undefined,
    }),
    { isLoading: false },
  ] as const;

/** Whether the host's api has the permission hooks (`AdminAgentConnectionPermissionsTrait`, since the permissions release). */
export const hasAgentConnectionPermissionsApi = (api: AgentConnectionsApi): boolean => api.useAgentConnectionPermissionsQuery !== undefined;

/** The permission hooks under short names, each present. */
export interface PermissionsApiHooks {
  usePermissionsQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPermissionsQuery"]>;
  useProfileQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPermissionProfileQuery"]>;
  usePurposePreviewQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPurposePreviewQuery"]>;
  useSetPurposeMutation: NonNullable<AgentConnectionsApi["useSetAgentConnectionPurposeMutation"]>;
  usePlaceLevelPreviewQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPlaceLevelPreviewQuery"]>;
  useSetPlaceLevelMutation: NonNullable<AgentConnectionsApi["useSetAgentConnectionPlaceLevelMutation"]>;
  useSetApproverMutation: NonNullable<AgentConnectionsApi["useSetAgentConnectionApproverMutation"]>;
  useSetOwnerRequestMutation: NonNullable<AgentConnectionsApi["useSetAgentConnectionOwnerRequestMutation"]>;
  useExplanationQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPermissionExplanationQuery"]>;
  useChangesQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPermissionChangesQuery"]>;
  useRevertMutation: NonNullable<AgentConnectionsApi["useRevertAgentConnectionPermissionChangeMutation"]>;
  useCeilingsQuery: NonNullable<AgentConnectionsApi["useAgentConnectionCeilingsQuery"]>;
  useExportChangesMutation: NonNullable<AgentConnectionsApi["useExportAgentConnectionPermissionChangesMutation"]>;
  usePresetsQuery: NonNullable<AgentConnectionsApi["useAgentConnectionPresetsQuery"]>;
  useChoiceQuery: NonNullable<AgentConnectionsApi["useAgentConnectionChoiceQuery"]>;
  useSetReadBoundaryMutation: NonNullable<AgentConnectionsApi["useSetAgentConnectionReadBoundaryMutation"]>;
  useReadBoundaryChoicesQuery: NonNullable<AgentConnectionsApi["useAgentConnectionReadBoundaryChoicesQuery"]>;
}

/**
 * The permission hooks of the panel's api; a hook the api object lacks answers "not available" (an error), so the
 * screens call every hook in the same order whatever the host passed.
 */
export const usePermissionsApi = (): PermissionsApiHooks => {
  const { api } = useAgentConnectionsContext();
  return {
    usePermissionsQuery: api.useAgentConnectionPermissionsQuery ?? unavailableQuery(),
    useProfileQuery: api.useAgentConnectionPermissionProfileQuery ?? unavailableQuery(),
    usePurposePreviewQuery: api.useAgentConnectionPurposePreviewQuery ?? unavailableQuery(),
    useSetPurposeMutation: api.useSetAgentConnectionPurposeMutation ?? unavailableMutation(),
    usePlaceLevelPreviewQuery: api.useAgentConnectionPlaceLevelPreviewQuery ?? unavailableQuery(),
    useSetPlaceLevelMutation: api.useSetAgentConnectionPlaceLevelMutation ?? unavailableMutation(),
    useSetApproverMutation: api.useSetAgentConnectionApproverMutation ?? unavailableMutation(),
    useSetOwnerRequestMutation: api.useSetAgentConnectionOwnerRequestMutation ?? unavailableMutation(),
    useExplanationQuery: api.useAgentConnectionPermissionExplanationQuery ?? unavailableQuery(),
    useChangesQuery: api.useAgentConnectionPermissionChangesQuery ?? unavailableQuery(),
    useRevertMutation: api.useRevertAgentConnectionPermissionChangeMutation ?? unavailableMutation(),
    useCeilingsQuery: api.useAgentConnectionCeilingsQuery ?? unavailableQuery(),
    useExportChangesMutation: api.useExportAgentConnectionPermissionChangesMutation ?? unavailableMutation(),
    usePresetsQuery: api.useAgentConnectionPresetsQuery ?? unavailableQuery(),
    useChoiceQuery: api.useAgentConnectionChoiceQuery ?? unavailableQuery(),
    useSetReadBoundaryMutation: api.useSetAgentConnectionReadBoundaryMutation ?? unavailableMutation(),
    useReadBoundaryChoicesQuery: api.useAgentConnectionReadBoundaryChoicesQuery ?? unavailableQuery(),
  };
};

/** The HTTP status of a failed request (RTK Query's `{ status }`), `null` without one. */
export const failedStatusOf = (error: unknown): number | null =>
  error !== null && typeof error === "object" && typeof (error as { status?: unknown }).status === "number" ? (error as { status: number }).status : null;
