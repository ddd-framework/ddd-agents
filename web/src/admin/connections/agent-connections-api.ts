import {
  type ApiMutationHook,
  type ApiQueryHook,
  type InjectableBaseApi,
  type InjectedEndpointDefinition,
  injectEndpointsOnce,
  staticMutationHook,
  type StaticQueryFailure,
  staticQueryHook,
  trimApiPrefix,
} from "@mgamadeus/ddd-admin-ui/logic/pure";
import { buildAgentConnectionsRequests } from "./agent-connections-requests";
import { type AgentConnectionMailSignaturesHooks, agentConnectionMailSignaturesEndpointDefinitions, agentConnectionMailSignaturesHooksOf } from "./mail-signatures/agent-connection-mail-signatures";
import type {
  AgentConnectionAccountLinkArg,
  AgentConnectionAccountLinkRemoveArg,
  AgentConnectionAddressArg,
  AgentConnectionAddressChoicesResponse,
  AgentConnectionAddressRemoveArg,
  AgentConnectionApprovalAnswerArg,
  AgentConnectionApprovalsArg,
  AgentConnectionApprovalsResponse,
  AgentConnectionApproverArg,
  AgentConnectionCeilingsResponse,
  AgentConnectionChoiceArg,
  AgentConnectionChoiceResponse,
  AgentConnectionPresetsResponse,
  AgentConnectionReadBoundaryArg,
  AgentConnectionReadBoundaryChoicesArg,
  AgentConnectionReadBoundaryChoicesResponse,
  AgentConnectionExplainArg,
  AgentConnectionExplanationResponse,
  AgentConnectionOwnerRequestArg,
  AgentConnectionPermissionChangePreviewResponse,
  AgentConnectionPermissionChangeRevertArg,
  AgentConnectionPermissionChangesArg,
  AgentConnectionPermissionChangesResponse,
  AgentConnectionPermissionProfileResponse,
  AgentConnectionPermissionsArg,
  AgentConnectionPermissionsResponse,
  AgentConnectionPlaceLevelArg,
  AgentConnectionPurposeArg,
  AgentConnectionPurposePreviewArg,
  AgentConnectionChatChannelConversationsArg,
  AgentConnectionChatConversationArg,
  AgentConnectionChatConversationResponse,
  AgentConnectionChatConversationsArg,
  AgentConnectionChatConversationsResponse,
  AgentConnectionDetailResponse,
  AgentConnectionDriveItemsArg,
  AgentConnectionDriveItemsSearchArg,
  AgentConnectionDriveRootAddArg,
  AgentConnectionDriveRootItemArg,
  AgentConnectionDriveRootReleaseArg,
  AgentConnectionDriveRootReleaseRevokeArg,
  AgentConnectionDriveRootReleasesArg,
  AgentConnectionDriveRootFilesLevelArg,
  AgentConnectionDriveRootRevokeArg,
  AgentConnectionDriveRootsArg,
  AgentConnectionDriveRootsResponse,
  AgentConnectionIdArg,
  AgentConnectionImapArg,
  AgentConnectionActionsArg,
  AgentConnectionActionsResponse,
  AgentConnectionDriveRootTeamLevelArg,
  AgentConnectionPurposesConfirmArg,
  AgentConnectionMainArg,
  AgentConnectionOAuthStartArg,
  AgentConnectionOAuthStartResponse,
  AgentConnectionReleaseArg,
  AgentConnectionAccountSpacesReleaseArg,
  AgentConnectionReleaseToAgentArg,
  AgentConnectionSettingsArg,
  AgentConnectionSlackArg,
  AgentConnectionSlackChannelsResponse,
  AgentConnectionSlackUsersResponse,
  AgentConnectionSlackWorkspaceArg,
  AgentConnectionsResponse,
} from "./agent-connections-types";

/**
 * The cache tag type of the connection operations (ids `LIST`, `DETAIL`, `DRIVES`, `APPROVALS`, `SLACK`, `CHAT`, and since
 * the permissions release `PERMISSIONS` (profiles, previews, explanations, ceilings) and `PERMISSION_HISTORY`).
 */
export const AGENT_CONNECTIONS_TAG = "AdminUiAgentConnections";

/**
 * The hooks `createAgentConnectionsApi` returns: every route of `AdminAgentConnectionsTrait` a browser calls with the
 * session, and the drive routes of `AdminAgentConnectionDrivesTrait` (a host that does not mount that trait answers
 * 404 there: the account page then shows no folders). The OAuth callback
 * (`GET /oauth/{provider}/callback`) is opened by the provider's redirect, never by a hook.
 */
export interface AgentConnectionsApi extends AgentConnectionMailSignaturesHooks {
  /** `GET /connections`: the connections the account sees, the connectable providers, the system right, the share targets. */
  useAgentConnectionsQuery: ApiQueryHook<void, AgentConnectionsResponse>;
  /** `GET /connections/{connectionId}`: levels, releases, channels, account links, granted scopes and levels, audit rows. */
  useAgentConnectionQuery: ApiQueryHook<AgentConnectionIdArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/settings`: name and pause only (since 2.0.0). */
  useUpdateAgentConnectionSettingsMutation: ApiMutationHook<AgentConnectionSettingsArg, AgentConnectionDetailResponse>;
  /**
   * `POST /connections/{connectionId}/main`: the main connection of a capability in a space it is shared with (since
   * 0.25.0). Optional for an api object a host builds itself: without it the screens offer no main-connection switch.
   */
  useSetAgentConnectionMainMutation?: ApiMutationHook<AgentConnectionMainArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/release`: to an agent space, with ceilings and boundaries. */
  useReleaseAgentConnectionMutation: ApiMutationHook<AgentConnectionReleaseArg, AgentConnectionDetailResponse>;
  /**
   * `POST /connections/{connectionId}/releaseToAccountSpaces`: to every space the signed-in account may share the
   * connection with, those created later included. Optional for an api object a host builds itself: without it the
   * screens offer no "all spaces".
   */
  useReleaseAgentConnectionToAccountSpacesMutation?: ApiMutationHook<AgentConnectionAccountSpacesReleaseArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/releaseToAccountSpaces/revoke`: the releases to single spaces stay. Optional like the release. */
  useRevokeAgentConnectionAccountSpacesReleaseMutation?: ApiMutationHook<AgentConnectionIdArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/disconnect`. */
  useDisconnectAgentConnectionMutation: ApiMutationHook<AgentConnectionIdArg, AgentConnectionDetailResponse>;
  /** `POST /oauth/{provider}/start`: answers the consent URL and sets the browser nonce cookie. */
  useStartAgentConnectionOAuthMutation: ApiMutationHook<AgentConnectionOAuthStartArg, AgentConnectionOAuthStartResponse>;
  /** `POST /connections/imap`. */
  useConnectAgentConnectionImapMutation: ApiMutationHook<AgentConnectionImapArg, AgentConnectionDetailResponse>;
  /** `POST /system/slack`. */
  useConnectAgentConnectionSlackMutation: ApiMutationHook<AgentConnectionSlackArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/addresses`. */
  useUpsertAgentConnectionAddressMutation: ApiMutationHook<AgentConnectionAddressArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/accountLinks`. */
  useLinkAgentConnectionAccountMutation: ApiMutationHook<AgentConnectionAccountLinkArg, AgentConnectionDetailResponse>;
  /** `GET /approvals?includeAnswered`. */
  useAgentConnectionApprovalsQuery: ApiQueryHook<AgentConnectionApprovalsArg | void, AgentConnectionApprovalsResponse>;
  /** `POST /approvals/{approvalRequestId}/answer`. */
  useAnswerAgentConnectionApprovalMutation: ApiMutationHook<AgentConnectionApprovalAnswerArg, AgentConnectionApprovalsResponse>;
  /** `GET /connections/{connectionId}/driveRoots?includeRevoked`: the roots (the ended ones too by default) and their releases to agent spaces. */
  useAgentConnectionDriveRootsQuery: ApiQueryHook<AgentConnectionDriveRootsArg, AgentConnectionDriveRootsResponse>;
  /** `GET /connections/{connectionId}/driveItems?section&folderId&pageToken`: a top of the drive or the items of a folder, to pick roots. */
  useAgentConnectionDriveItemsQuery: ApiQueryHook<AgentConnectionDriveItemsArg, AgentConnectionDriveRootsResponse>;
  /** `GET /connections/{connectionId}/driveItems/search?query&pageToken`: folders and shared drives by name, to pick roots. */
  useSearchDriveItemsQuery: ApiQueryHook<AgentConnectionDriveItemsSearchArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/driveRoots`. */
  useAddAgentConnectionDriveRootMutation: ApiMutationHook<AgentConnectionDriveRootAddArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/driveRoots/remove`. */
  useRemoveAgentConnectionDriveRootMutation: ApiMutationHook<AgentConnectionDriveRootItemArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/driveRoots/assign`. */
  useAssignAgentConnectionDriveRootMutation: ApiMutationHook<AgentConnectionDriveRootItemArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/driveRoots/discover`. */
  useDiscoverAgentConnectionDriveItemsMutation: ApiMutationHook<AgentConnectionIdArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/releaseToAgent`. */
  useReleaseAgentConnectionDriveItemToAgentMutation: ApiMutationHook<AgentConnectionReleaseToAgentArg, AgentConnectionDriveRootsResponse>;
  /** `POST /driveRoots/{driveRootId}/revoke`. */
  useRevokeAgentConnectionDriveReleaseMutation: ApiMutationHook<AgentConnectionDriveRootRevokeArg, AgentConnectionDriveRootsResponse>;
  /** `POST /connections/{connectionId}/driveRoots/check`: asks the provider; a root it no longer has becomes `LOST`. */
  useCheckAgentConnectionDriveRootsMutation: ApiMutationHook<AgentConnectionIdArg, AgentConnectionDriveRootsResponse>;
  /** `GET /driveRoots/{driveRootId}/releases?includeRevoked`: the releases of one root to agent spaces. */
  useAgentConnectionDriveRootReleasesQuery: ApiQueryHook<AgentConnectionDriveRootReleasesArg, AgentConnectionDriveRootsResponse>;
  /** `POST /driveRoots/{driveRootId}/releases`: to one agent space; the first release restricts the root to its released spaces. */
  useReleaseAgentConnectionDriveRootToAgentSpaceMutation: ApiMutationHook<AgentConnectionDriveRootReleaseArg, AgentConnectionDriveRootsResponse>;
  /** `POST /driveRootReleases/{driveRootReleaseId}/revoke`. */
  useRevokeAgentConnectionDriveRootReleaseMutation: ApiMutationHook<AgentConnectionDriveRootReleaseRevokeArg, AgentConnectionDriveRootsResponse>;
  /** `POST /driveRoots/{driveRootId}/restrict`: no agent space uses the root until it is released to one. */
  useRestrictAgentConnectionDriveRootMutation: ApiMutationHook<AgentConnectionDriveRootRevokeArg, AgentConnectionDriveRootsResponse>;
  /** `POST /driveRoots/{driveRootId}/followConnection`: the root follows the connection's sharing again. */
  useFollowAgentConnectionSharingWithDriveRootMutation: ApiMutationHook<AgentConnectionDriveRootRevokeArg, AgentConnectionDriveRootsResponse>;
  /**
   * `POST /driveRoots/{driveRootId}/filesLevel`: the FILES level of one place, null = as the connection. Optional for an
   * api object a host builds itself: without it the drives screen shows each place's level without the control.
   */
  useSetAgentConnectionDriveRootFilesLevelMutation?: ApiMutationHook<AgentConnectionDriveRootFilesLevelArg, AgentConnectionDriveRootsResponse>;
  /**
   * `GET /connections/{connectionId}/slack/channels?refresh`: the channels of the bot's workspace with the releases
   * (since 0.32.0). Optional for an api object a host builds itself, like the four below: without them the Slack
   * connection offers no channel screen.
   */
  useAgentConnectionSlackChannelsQuery?: ApiQueryHook<AgentConnectionSlackWorkspaceArg, AgentConnectionSlackChannelsResponse>;
  /** `GET /connections/{connectionId}/slack/users?refresh`: the people of the bot's workspace with their links (since 0.32.0). */
  useAgentConnectionSlackUsersQuery?: ApiQueryHook<AgentConnectionSlackWorkspaceArg, AgentConnectionSlackUsersResponse>;
  /** `GET /connections/{connectionId}/addressChoices`: the host's rights, purposes and accounts of the forms (since 0.32.0). */
  useAgentConnectionAddressChoicesQuery?: ApiQueryHook<AgentConnectionIdArg, AgentConnectionAddressChoicesResponse>;
  /** `POST /connections/{connectionId}/addresses/remove`: takes the release of a channel back (since 0.32.0). */
  useRemoveAgentConnectionAddressMutation?: ApiMutationHook<AgentConnectionAddressRemoveArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/accountLinks/remove`: unlinks a chat user (since 0.32.0). */
  useUnlinkAgentConnectionAccountMutation?: ApiMutationHook<AgentConnectionAccountLinkRemoveArg, AgentConnectionDetailResponse>;
  /**
   * `GET /connections/{connectionId}/chatConversations?channelId&scope&state&accountId&aiModelName&from&to&limit`: the
   * chat conversations of a connection with head numbers (`AdminAgentConnectionChatConversationsTrait`). Optional like
   * the two below: without them the Slack connection offers no conversation screens.
   */
  useAgentConnectionChatConversationsQuery?: ApiQueryHook<AgentConnectionChatConversationsArg, AgentConnectionChatConversationsResponse>;
  /** `GET /connections/{connectionId}/chatChannels/{channelId}/conversations?limit`: one channel's conversations and threads. */
  useAgentConnectionChatChannelConversationsQuery?: ApiQueryHook<AgentConnectionChatChannelConversationsArg, AgentConnectionChatConversationsResponse>;
  /** `GET /connections/{connectionId}/chatConversations/{conversationId}`: messages with markers and a trace per turn. */
  useAgentConnectionChatConversationQuery?: ApiQueryHook<AgentConnectionChatConversationArg, AgentConnectionChatConversationResponse>;
  /**
   * `GET /connections/permissions?connectionIds`: the permission profiles of the connections the account sees, or of the
   * named ones (the comparison; `AdminAgentConnectionPermissionsTrait`, since the permissions release). Optional like every permission hook
   * below: an api object without them shows no purpose groups, profile, comparison, history or ceilings.
   */
  useAgentConnectionPermissionsQuery?: ApiQueryHook<AgentConnectionPermissionsArg | void, AgentConnectionPermissionsResponse>;
  /** `GET /connections/{connectionId}/profile`. */
  useAgentConnectionPermissionProfileQuery?: ApiQueryHook<AgentConnectionIdArg, AgentConnectionPermissionProfileResponse>;
  /** `GET /connections/{connectionId}/purpose/preview?purpose`: what a purpose (or the reset to its preset) would do, line by line. */
  useAgentConnectionPurposePreviewQuery?: ApiQueryHook<AgentConnectionPurposePreviewArg, AgentConnectionPermissionChangePreviewResponse>;
  /** `POST /connections/{connectionId}/purpose`: the purpose with the ticked raises (every lowering applies). */
  useSetAgentConnectionPurposeMutation?: ApiMutationHook<AgentConnectionPurposeArg, AgentConnectionPermissionChangePreviewResponse>;
  /** `GET /connections/{connectionId}/placeLevel/preview?placeKey&capability&level`: the approvals that lapse, the schedules that stop. */
  useAgentConnectionPlaceLevelPreviewQuery?: ApiQueryHook<AgentConnectionPlaceLevelArg, AgentConnectionPermissionChangePreviewResponse>;
  /** `POST /connections/{connectionId}/placeLevel`: one capability in one place. */
  useSetAgentConnectionPlaceLevelMutation?: ApiMutationHook<AgentConnectionPlaceLevelArg, AgentConnectionPermissionProfileResponse>;
  /** `POST /connections/{connectionId}/approver`. */
  useSetAgentConnectionApproverMutation?: ApiMutationHook<AgentConnectionApproverArg, AgentConnectionPermissionProfileResponse>;
  /** `POST /connections/{connectionId}/ownerRequest`: the switch "on your explicit request". */
  useSetAgentConnectionOwnerRequestMutation?: ApiMutationHook<AgentConnectionOwnerRequestArg, AgentConnectionPermissionProfileResponse>;
  /** `GET /connections/{connectionId}/explain?capability&placeKey&neededLevel`: the three limits, who changes it, the ways out. */
  useAgentConnectionPermissionExplanationQuery?: ApiQueryHook<AgentConnectionExplainArg, AgentConnectionExplanationResponse>;
  /** `GET /connections/permissionChanges?connectionId&kinds&capability&agentSpaceId&withoutRefusals&limit&offset`. */
  useAgentConnectionPermissionChangesQuery?: ApiQueryHook<AgentConnectionPermissionChangesArg | void, AgentConnectionPermissionChangesResponse>;
  /** `POST /connections/permissionChanges/{permissionChangeId}/revert`. */
  useRevertAgentConnectionPermissionChangeMutation?: ApiMutationHook<AgentConnectionPermissionChangeRevertArg, AgentConnectionPermissionProfileResponse>;
  /** `GET /connections/ceilings`: the application's ceilings and what they cap (read-only). */
  useAgentConnectionCeilingsQuery?: ApiQueryHook<void, AgentConnectionCeilingsResponse>;
  /** `GET /connections/permissionChanges/export?…`: the history with the same filters as a CSV text (a GET sent as a mutation: no cache). */
  useExportAgentConnectionPermissionChangesMutation?: ApiMutationHook<AgentConnectionPermissionChangesArg | void, string>;
  /** `GET /connections/presets`: the starting profile of every purpose and the level names per capability. */
  useAgentConnectionPresetsQuery?: ApiQueryHook<void, AgentConnectionPresetsResponse>;
  /** `GET /connections/choice?agentSpaceId`: which connection the agent takes per capability in one space. */
  useAgentConnectionChoiceQuery?: ApiQueryHook<AgentConnectionChoiceArg | void, AgentConnectionChoiceResponse>;
  /** `POST /connections/{connectionId}/readBoundary`: what the agent may read of one capability in one place. */
  useSetAgentConnectionReadBoundaryMutation?: ApiMutationHook<AgentConnectionReadBoundaryArg, AgentConnectionPermissionProfileResponse>;
  /** `GET /connections/{connectionId}/readBoundary/choices?capability`: what can be picked, with names. */
  useAgentConnectionReadBoundaryChoicesQuery?: ApiQueryHook<AgentConnectionReadBoundaryChoicesArg, AgentConnectionReadBoundaryChoicesResponse>;
  /** `POST /connections/purposes/confirm`: stores what old accounts are for, no level changes (since the connections redesign). */
  useConfirmAgentConnectionPurposesMutation?: ApiMutationHook<AgentConnectionPurposesConfirmArg, AgentConnectionsResponse>;
  /** `GET /connections/{id}/actions`: "the agent's steps", paged (since the connections redesign). */
  useAgentConnectionActionsQuery?: ApiQueryHook<AgentConnectionActionsArg, AgentConnectionActionsResponse>;
  /** `POST /driveRoots/{id}/teamLevel`: a folder's own step for one team (since the connections redesign). */
  useSetAgentConnectionDriveRootTeamLevelMutation?: ApiMutationHook<AgentConnectionDriveRootTeamLevelArg, AgentConnectionDriveRootsResponse>;
}

export interface CreateAgentConnectionsApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentConnectionsTrait`, without a trailing slash (`/api/admin/agent-connections`). */
  apiPrefix: string;
}

export { buildAgentConnectionsRequests };

const LIST = { type: AGENT_CONNECTIONS_TAG, id: "LIST" } as const;
const DETAIL = { type: AGENT_CONNECTIONS_TAG, id: "DETAIL" } as const;
const DRIVES = { type: AGENT_CONNECTIONS_TAG, id: "DRIVES" } as const;
const APPROVALS = { type: AGENT_CONNECTIONS_TAG, id: "APPROVALS" } as const;
const SLACK = { type: AGENT_CONNECTIONS_TAG, id: "SLACK" } as const;
const CHAT = { type: AGENT_CONNECTIONS_TAG, id: "CHAT" } as const;
const PERMISSIONS = { type: AGENT_CONNECTIONS_TAG, id: "PERMISSIONS" } as const;
const PERMISSION_HISTORY = { type: AGENT_CONNECTIONS_TAG, id: "PERMISSION_HISTORY" } as const;

/**
 * The operations as injected. A write on a connection refreshes the list and every open detail; a drive write the roots;
 * every write that can change what the agent may do also the permission profiles and their history.
 */
export const agentConnectionsEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentConnectionsRequests(apiPrefix);
  return {
    adminUiAgentConnections: { kind: "query", request: requests.list, providesTags: [LIST] },
    adminUiAgentConnection: { kind: "query", request: requests.detail, providesTags: [DETAIL] },
    adminUiAgentConnectionConfirmPurposes: { kind: "mutation", request: requests.confirmPurposes, invalidatesTags: [LIST, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionActions: { kind: "query", request: requests.actions, providesTags: [DETAIL] },
    adminUiAgentConnectionUpdateSettings: { kind: "mutation", request: requests.updateSettings, invalidatesTags: [LIST, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSetMain: { kind: "mutation", request: requests.setMain, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRelease: { kind: "mutation", request: requests.release, invalidatesTags: [LIST, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionReleaseToAccountSpaces: { kind: "mutation", request: requests.releaseToAccountSpaces, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRevokeAccountSpacesRelease: { kind: "mutation", request: requests.revokeAccountSpacesRelease, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionDisconnect: { kind: "mutation", request: requests.disconnect, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionStartOAuth: { kind: "mutation", request: requests.startOAuth, invalidatesTags: [LIST, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionConnectImap: { kind: "mutation", request: requests.connectImap, invalidatesTags: [LIST, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionConnectSlack: { kind: "mutation", request: requests.connectSlack, invalidatesTags: [LIST, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionUpsertAddress: { kind: "mutation", request: requests.upsertAddress, invalidatesTags: [LIST, DETAIL, SLACK, CHAT] },
    adminUiAgentConnectionLinkAccount: { kind: "mutation", request: requests.linkAccount, invalidatesTags: [DETAIL, SLACK] },
    adminUiAgentConnectionRemoveAddress: { kind: "mutation", request: requests.removeAddress, invalidatesTags: [LIST, DETAIL, SLACK] },
    adminUiAgentConnectionUnlinkAccount: { kind: "mutation", request: requests.unlinkAccount, invalidatesTags: [DETAIL, SLACK] },
    adminUiAgentConnectionSlackChannels: { kind: "query", request: requests.slackChannels, providesTags: [SLACK] },
    adminUiAgentConnectionSlackUsers: { kind: "query", request: requests.slackUsers, providesTags: [SLACK] },
    adminUiAgentConnectionAddressChoices: { kind: "query", request: requests.addressChoices, providesTags: [DETAIL] },
    adminUiAgentConnectionChatConversations: { kind: "query", request: requests.chatConversations, providesTags: [CHAT] },
    adminUiAgentConnectionChatChannelConversations: { kind: "query", request: requests.chatChannelConversations, providesTags: [CHAT] },
    adminUiAgentConnectionChatConversation: { kind: "query", request: requests.chatConversation, providesTags: [CHAT] },
    adminUiAgentConnectionChatStepConfirmation: { kind: "query", request: requests.chatStepConfirmation, providesTags: [CHAT] },
    adminUiAgentConnectionChatRealtimeToken: { kind: "query", request: requests.chatRealtimeToken },
    adminUiAgentConnectionChatActivity: { kind: "query", request: requests.chatActivity },
    adminUiAgentConnectionApprovals: { kind: "query", request: requests.approvals, providesTags: [APPROVALS] },
    adminUiAgentConnectionAnswerApproval: { kind: "mutation", request: requests.answerApproval, invalidatesTags: [APPROVALS, DETAIL] },
    adminUiAgentConnectionDriveRoots: { kind: "query", request: requests.driveRoots, providesTags: [DRIVES] },
    adminUiAgentConnectionDriveItems: { kind: "query", request: requests.driveItems, providesTags: [DRIVES] },
    adminUiAgentConnectionAddDriveRoot: { kind: "mutation", request: requests.addDriveRoot, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRemoveDriveRoot: { kind: "mutation", request: requests.removeDriveRoot, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionAssignDriveRoot: { kind: "mutation", request: requests.assignDriveRoot, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionDiscoverDriveItems: { kind: "mutation", request: requests.discoverDriveItems, invalidatesTags: [DRIVES] },
    adminUiAgentConnectionReleaseDriveItemToAgent: { kind: "mutation", request: requests.releaseDriveItemToAgent, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRevokeDriveRelease: { kind: "mutation", request: requests.revokeDriveRelease, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSearchDriveItems: { kind: "query", request: requests.searchDriveItems, providesTags: [DRIVES] },
    adminUiAgentConnectionCheckDriveRoots: { kind: "mutation", request: requests.checkDriveRoots, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionDriveRootReleases: { kind: "query", request: requests.driveRootReleases, providesTags: [DRIVES] },
    adminUiAgentConnectionReleaseDriveRootToAgentSpace: { kind: "mutation", request: requests.releaseDriveRootToAgentSpace, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRevokeDriveRootRelease: { kind: "mutation", request: requests.revokeDriveRootRelease, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionRestrictDriveRoot: { kind: "mutation", request: requests.restrictDriveRoot, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionFollowConnectionWithDriveRoot: { kind: "mutation", request: requests.followConnectionWithDriveRoot, invalidatesTags: [DRIVES, DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSetDriveRootFilesLevel: { kind: "mutation", request: requests.setDriveRootFilesLevel, invalidatesTags: [DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSetDriveRootTeamLevel: { kind: "mutation", request: requests.setDriveRootTeamLevel, invalidatesTags: [DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionPermissions: { kind: "query", request: requests.permissions, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionPermissionProfile: { kind: "query", request: requests.permissionProfile, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionPurposePreview: { kind: "query", request: requests.purposePreview, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionSetPurpose: { kind: "mutation", request: requests.setPurpose, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionPlaceLevelPreview: { kind: "query", request: requests.placeLevelPreview, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionSetPlaceLevel: { kind: "mutation", request: requests.setPlaceLevel, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSetApprover: { kind: "mutation", request: requests.setApprover, invalidatesTags: [DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionSetOwnerRequest: { kind: "mutation", request: requests.setOwnerRequest, invalidatesTags: [DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionPermissionExplanation: { kind: "query", request: requests.explainPermission, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionPermissionChanges: { kind: "query", request: requests.permissionChanges, providesTags: [PERMISSION_HISTORY] },
    adminUiAgentConnectionRevertPermissionChange: { kind: "mutation", request: requests.revertPermissionChange, invalidatesTags: [LIST, DETAIL, DRIVES, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionCeilings: { kind: "query", request: requests.ceilings, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionExportPermissionChanges: { kind: "mutation", request: requests.exportPermissionChanges, invalidatesTags: [] },
    adminUiAgentConnectionPresets: { kind: "query", request: requests.presets, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionChoice: { kind: "query", request: requests.connectionChoice, providesTags: [PERMISSIONS] },
    adminUiAgentConnectionSetReadBoundary: { kind: "mutation", request: requests.setReadBoundary, invalidatesTags: [DETAIL, PERMISSIONS, PERMISSION_HISTORY] },
    adminUiAgentConnectionReadBoundaryChoices: { kind: "query", request: requests.readBoundaryChoices, providesTags: [PERMISSIONS] },
    ...agentConnectionMailSignaturesEndpointDefinitions(apiPrefix, AGENT_CONNECTIONS_TAG),
  } as const satisfies Record<string, InjectedEndpointDefinition<never>>;
};

/**
 * Injects the connection operations into the host's RTK Query api and returns their hooks. Call it once at module
 * scope: `export const agentConnectionsApi = createAgentConnectionsApi({ baseApi, apiPrefix: "/api/admin/agent-connections" });`
 */
export const createAgentConnectionsApi = ({ baseApi, apiPrefix }: CreateAgentConnectionsApiOptions): AgentConnectionsApi =>
  injectEndpointsOnce(baseApi, `agentConnections:${trimApiPrefix(apiPrefix)}`, [AGENT_CONNECTIONS_TAG], agentConnectionsEndpointDefinitions(apiPrefix), (hookOf) => ({
    useAgentConnectionsQuery: hookOf("adminUiAgentConnections") as AgentConnectionsApi["useAgentConnectionsQuery"],
    useAgentConnectionQuery: hookOf("adminUiAgentConnection") as AgentConnectionsApi["useAgentConnectionQuery"],
    useConfirmAgentConnectionPurposesMutation: hookOf("adminUiAgentConnectionConfirmPurposes") as NonNullable<AgentConnectionsApi["useConfirmAgentConnectionPurposesMutation"]>,
    useAgentConnectionActionsQuery: hookOf("adminUiAgentConnectionActions") as NonNullable<AgentConnectionsApi["useAgentConnectionActionsQuery"]>,
    useSetAgentConnectionDriveRootTeamLevelMutation: hookOf("adminUiAgentConnectionSetDriveRootTeamLevel") as NonNullable<AgentConnectionsApi["useSetAgentConnectionDriveRootTeamLevelMutation"]>,
    useUpdateAgentConnectionSettingsMutation: hookOf("adminUiAgentConnectionUpdateSettings") as AgentConnectionsApi["useUpdateAgentConnectionSettingsMutation"],
    useSetAgentConnectionMainMutation: hookOf("adminUiAgentConnectionSetMain") as AgentConnectionsApi["useSetAgentConnectionMainMutation"],
    useReleaseAgentConnectionMutation: hookOf("adminUiAgentConnectionRelease") as AgentConnectionsApi["useReleaseAgentConnectionMutation"],
    useReleaseAgentConnectionToAccountSpacesMutation: hookOf("adminUiAgentConnectionReleaseToAccountSpaces") as NonNullable<AgentConnectionsApi["useReleaseAgentConnectionToAccountSpacesMutation"]>,
    useRevokeAgentConnectionAccountSpacesReleaseMutation: hookOf("adminUiAgentConnectionRevokeAccountSpacesRelease") as NonNullable<AgentConnectionsApi["useRevokeAgentConnectionAccountSpacesReleaseMutation"]>,
    useDisconnectAgentConnectionMutation: hookOf("adminUiAgentConnectionDisconnect") as AgentConnectionsApi["useDisconnectAgentConnectionMutation"],
    useStartAgentConnectionOAuthMutation: hookOf("adminUiAgentConnectionStartOAuth") as AgentConnectionsApi["useStartAgentConnectionOAuthMutation"],
    useConnectAgentConnectionImapMutation: hookOf("adminUiAgentConnectionConnectImap") as AgentConnectionsApi["useConnectAgentConnectionImapMutation"],
    useConnectAgentConnectionSlackMutation: hookOf("adminUiAgentConnectionConnectSlack") as AgentConnectionsApi["useConnectAgentConnectionSlackMutation"],
    useUpsertAgentConnectionAddressMutation: hookOf("adminUiAgentConnectionUpsertAddress") as AgentConnectionsApi["useUpsertAgentConnectionAddressMutation"],
    useLinkAgentConnectionAccountMutation: hookOf("adminUiAgentConnectionLinkAccount") as AgentConnectionsApi["useLinkAgentConnectionAccountMutation"],
    useAgentConnectionApprovalsQuery: hookOf("adminUiAgentConnectionApprovals") as AgentConnectionsApi["useAgentConnectionApprovalsQuery"],
    useAnswerAgentConnectionApprovalMutation: hookOf("adminUiAgentConnectionAnswerApproval") as AgentConnectionsApi["useAnswerAgentConnectionApprovalMutation"],
    useAgentConnectionDriveRootsQuery: hookOf("adminUiAgentConnectionDriveRoots") as AgentConnectionsApi["useAgentConnectionDriveRootsQuery"],
    useAgentConnectionDriveItemsQuery: hookOf("adminUiAgentConnectionDriveItems") as AgentConnectionsApi["useAgentConnectionDriveItemsQuery"],
    useAddAgentConnectionDriveRootMutation: hookOf("adminUiAgentConnectionAddDriveRoot") as AgentConnectionsApi["useAddAgentConnectionDriveRootMutation"],
    useRemoveAgentConnectionDriveRootMutation: hookOf("adminUiAgentConnectionRemoveDriveRoot") as AgentConnectionsApi["useRemoveAgentConnectionDriveRootMutation"],
    useAssignAgentConnectionDriveRootMutation: hookOf("adminUiAgentConnectionAssignDriveRoot") as AgentConnectionsApi["useAssignAgentConnectionDriveRootMutation"],
    useDiscoverAgentConnectionDriveItemsMutation: hookOf("adminUiAgentConnectionDiscoverDriveItems") as AgentConnectionsApi["useDiscoverAgentConnectionDriveItemsMutation"],
    useReleaseAgentConnectionDriveItemToAgentMutation: hookOf("adminUiAgentConnectionReleaseDriveItemToAgent") as AgentConnectionsApi["useReleaseAgentConnectionDriveItemToAgentMutation"],
    useRevokeAgentConnectionDriveReleaseMutation: hookOf("adminUiAgentConnectionRevokeDriveRelease") as AgentConnectionsApi["useRevokeAgentConnectionDriveReleaseMutation"],
    useSearchDriveItemsQuery: hookOf("adminUiAgentConnectionSearchDriveItems") as AgentConnectionsApi["useSearchDriveItemsQuery"],
    useCheckAgentConnectionDriveRootsMutation: hookOf("adminUiAgentConnectionCheckDriveRoots") as AgentConnectionsApi["useCheckAgentConnectionDriveRootsMutation"],
    useAgentConnectionDriveRootReleasesQuery: hookOf("adminUiAgentConnectionDriveRootReleases") as AgentConnectionsApi["useAgentConnectionDriveRootReleasesQuery"],
    useReleaseAgentConnectionDriveRootToAgentSpaceMutation: hookOf("adminUiAgentConnectionReleaseDriveRootToAgentSpace") as AgentConnectionsApi["useReleaseAgentConnectionDriveRootToAgentSpaceMutation"],
    useRevokeAgentConnectionDriveRootReleaseMutation: hookOf("adminUiAgentConnectionRevokeDriveRootRelease") as AgentConnectionsApi["useRevokeAgentConnectionDriveRootReleaseMutation"],
    useRestrictAgentConnectionDriveRootMutation: hookOf("adminUiAgentConnectionRestrictDriveRoot") as AgentConnectionsApi["useRestrictAgentConnectionDriveRootMutation"],
    useFollowAgentConnectionSharingWithDriveRootMutation: hookOf("adminUiAgentConnectionFollowConnectionWithDriveRoot") as AgentConnectionsApi["useFollowAgentConnectionSharingWithDriveRootMutation"],
    useSetAgentConnectionDriveRootFilesLevelMutation: hookOf("adminUiAgentConnectionSetDriveRootFilesLevel") as NonNullable<AgentConnectionsApi["useSetAgentConnectionDriveRootFilesLevelMutation"]>,
    useAgentConnectionSlackChannelsQuery: hookOf("adminUiAgentConnectionSlackChannels") as NonNullable<AgentConnectionsApi["useAgentConnectionSlackChannelsQuery"]>,
    useAgentConnectionSlackUsersQuery: hookOf("adminUiAgentConnectionSlackUsers") as NonNullable<AgentConnectionsApi["useAgentConnectionSlackUsersQuery"]>,
    useAgentConnectionAddressChoicesQuery: hookOf("adminUiAgentConnectionAddressChoices") as NonNullable<AgentConnectionsApi["useAgentConnectionAddressChoicesQuery"]>,
    useRemoveAgentConnectionAddressMutation: hookOf("adminUiAgentConnectionRemoveAddress") as NonNullable<AgentConnectionsApi["useRemoveAgentConnectionAddressMutation"]>,
    useUnlinkAgentConnectionAccountMutation: hookOf("adminUiAgentConnectionUnlinkAccount") as NonNullable<AgentConnectionsApi["useUnlinkAgentConnectionAccountMutation"]>,
    useAgentConnectionChatConversationsQuery: hookOf("adminUiAgentConnectionChatConversations") as NonNullable<AgentConnectionsApi["useAgentConnectionChatConversationsQuery"]>,
    useAgentConnectionChatChannelConversationsQuery: hookOf("adminUiAgentConnectionChatChannelConversations") as NonNullable<AgentConnectionsApi["useAgentConnectionChatChannelConversationsQuery"]>,
    useAgentConnectionChatConversationQuery: hookOf("adminUiAgentConnectionChatConversation") as NonNullable<AgentConnectionsApi["useAgentConnectionChatConversationQuery"]>,
    useAgentConnectionPermissionsQuery: hookOf("adminUiAgentConnectionPermissions") as NonNullable<AgentConnectionsApi["useAgentConnectionPermissionsQuery"]>,
    useAgentConnectionPermissionProfileQuery: hookOf("adminUiAgentConnectionPermissionProfile") as NonNullable<AgentConnectionsApi["useAgentConnectionPermissionProfileQuery"]>,
    useAgentConnectionPurposePreviewQuery: hookOf("adminUiAgentConnectionPurposePreview") as NonNullable<AgentConnectionsApi["useAgentConnectionPurposePreviewQuery"]>,
    useSetAgentConnectionPurposeMutation: hookOf("adminUiAgentConnectionSetPurpose") as NonNullable<AgentConnectionsApi["useSetAgentConnectionPurposeMutation"]>,
    useAgentConnectionPlaceLevelPreviewQuery: hookOf("adminUiAgentConnectionPlaceLevelPreview") as NonNullable<AgentConnectionsApi["useAgentConnectionPlaceLevelPreviewQuery"]>,
    useSetAgentConnectionPlaceLevelMutation: hookOf("adminUiAgentConnectionSetPlaceLevel") as NonNullable<AgentConnectionsApi["useSetAgentConnectionPlaceLevelMutation"]>,
    useSetAgentConnectionApproverMutation: hookOf("adminUiAgentConnectionSetApprover") as NonNullable<AgentConnectionsApi["useSetAgentConnectionApproverMutation"]>,
    useSetAgentConnectionOwnerRequestMutation: hookOf("adminUiAgentConnectionSetOwnerRequest") as NonNullable<AgentConnectionsApi["useSetAgentConnectionOwnerRequestMutation"]>,
    useAgentConnectionPermissionExplanationQuery: hookOf("adminUiAgentConnectionPermissionExplanation") as NonNullable<AgentConnectionsApi["useAgentConnectionPermissionExplanationQuery"]>,
    useAgentConnectionPermissionChangesQuery: hookOf("adminUiAgentConnectionPermissionChanges") as NonNullable<AgentConnectionsApi["useAgentConnectionPermissionChangesQuery"]>,
    useRevertAgentConnectionPermissionChangeMutation: hookOf("adminUiAgentConnectionRevertPermissionChange") as NonNullable<AgentConnectionsApi["useRevertAgentConnectionPermissionChangeMutation"]>,
    useAgentConnectionCeilingsQuery: hookOf("adminUiAgentConnectionCeilings") as NonNullable<AgentConnectionsApi["useAgentConnectionCeilingsQuery"]>,
    useExportAgentConnectionPermissionChangesMutation: hookOf("adminUiAgentConnectionExportPermissionChanges") as NonNullable<AgentConnectionsApi["useExportAgentConnectionPermissionChangesMutation"]>,
    useAgentConnectionPresetsQuery: hookOf("adminUiAgentConnectionPresets") as NonNullable<AgentConnectionsApi["useAgentConnectionPresetsQuery"]>,
    useAgentConnectionChoiceQuery: hookOf("adminUiAgentConnectionChoice") as NonNullable<AgentConnectionsApi["useAgentConnectionChoiceQuery"]>,
    useSetAgentConnectionReadBoundaryMutation: hookOf("adminUiAgentConnectionSetReadBoundary") as NonNullable<AgentConnectionsApi["useSetAgentConnectionReadBoundaryMutation"]>,
    useAgentConnectionReadBoundaryChoicesQuery: hookOf("adminUiAgentConnectionReadBoundaryChoices") as NonNullable<AgentConnectionsApi["useAgentConnectionReadBoundaryChoicesQuery"]>,
    ...agentConnectionMailSignaturesHooksOf(hookOf),
  }));

type Answer<TResponse> = TResponse | Promise<TResponse>;

/** Fixed answers of a `createStaticAgentConnectionsApi`; a query without one stays loading, a write without one answers empty. */
export interface StaticAgentConnectionsData {
  list?: () => AgentConnectionsResponse | StaticQueryFailure | undefined;
  detail?: (arg: AgentConnectionIdArg) => AgentConnectionDetailResponse | StaticQueryFailure | undefined;
  confirmPurposes?: (arg: AgentConnectionPurposesConfirmArg) => Answer<AgentConnectionsResponse>;
  actions?: (arg: AgentConnectionActionsArg) => AgentConnectionActionsResponse | StaticQueryFailure | undefined;
  setDriveRootTeamLevel?: (arg: AgentConnectionDriveRootTeamLevelArg) => Answer<AgentConnectionDriveRootsResponse>;
  updateSettings?: (arg: AgentConnectionSettingsArg) => Answer<AgentConnectionDetailResponse>;
  setMain?: (arg: AgentConnectionMainArg) => Answer<AgentConnectionDetailResponse>;
  release?: (arg: AgentConnectionReleaseArg) => Answer<AgentConnectionDetailResponse>;
  releaseToAccountSpaces?: (arg: AgentConnectionAccountSpacesReleaseArg) => Answer<AgentConnectionDetailResponse>;
  revokeAccountSpacesRelease?: (arg: AgentConnectionIdArg) => Answer<AgentConnectionDetailResponse>;
  disconnect?: (arg: AgentConnectionIdArg) => Answer<AgentConnectionDetailResponse>;
  startOAuth?: (arg: AgentConnectionOAuthStartArg) => Answer<AgentConnectionOAuthStartResponse>;
  connectImap?: (arg: AgentConnectionImapArg) => Answer<AgentConnectionDetailResponse>;
  connectSlack?: (arg: AgentConnectionSlackArg) => Answer<AgentConnectionDetailResponse>;
  upsertAddress?: (arg: AgentConnectionAddressArg) => Answer<AgentConnectionDetailResponse>;
  linkAccount?: (arg: AgentConnectionAccountLinkArg) => Answer<AgentConnectionDetailResponse>;
  approvals?: (arg: AgentConnectionApprovalsArg) => AgentConnectionApprovalsResponse | StaticQueryFailure | undefined;
  answerApproval?: (arg: AgentConnectionApprovalAnswerArg) => Answer<AgentConnectionApprovalsResponse>;
  driveRoots?: (arg: AgentConnectionDriveRootsArg) => AgentConnectionDriveRootsResponse | StaticQueryFailure | undefined;
  searchDriveItems?: (arg: AgentConnectionDriveItemsSearchArg) => AgentConnectionDriveRootsResponse | StaticQueryFailure | undefined;
  driveRootReleases?: (arg: AgentConnectionDriveRootReleasesArg) => AgentConnectionDriveRootsResponse | StaticQueryFailure | undefined;
  checkDriveRoots?: (arg: AgentConnectionIdArg) => Answer<AgentConnectionDriveRootsResponse>;
  releaseDriveRootToAgentSpace?: (arg: AgentConnectionDriveRootReleaseArg) => Answer<AgentConnectionDriveRootsResponse>;
  revokeDriveRootRelease?: (arg: AgentConnectionDriveRootReleaseRevokeArg) => Answer<AgentConnectionDriveRootsResponse>;
  restrictDriveRoot?: (arg: AgentConnectionDriveRootRevokeArg) => Answer<AgentConnectionDriveRootsResponse>;
  followConnectionWithDriveRoot?: (arg: AgentConnectionDriveRootRevokeArg) => Answer<AgentConnectionDriveRootsResponse>;
  setDriveRootFilesLevel?: (arg: AgentConnectionDriveRootFilesLevelArg) => Answer<AgentConnectionDriveRootsResponse>;
  driveItems?: (arg: AgentConnectionDriveItemsArg) => AgentConnectionDriveRootsResponse | StaticQueryFailure | undefined;
  addDriveRoot?: (arg: AgentConnectionDriveRootAddArg) => Answer<AgentConnectionDriveRootsResponse>;
  removeDriveRoot?: (arg: AgentConnectionDriveRootItemArg) => Answer<AgentConnectionDriveRootsResponse>;
  assignDriveRoot?: (arg: AgentConnectionDriveRootItemArg) => Answer<AgentConnectionDriveRootsResponse>;
  discoverDriveItems?: (arg: AgentConnectionIdArg) => Answer<AgentConnectionDriveRootsResponse>;
  releaseDriveItemToAgent?: (arg: AgentConnectionReleaseToAgentArg) => Answer<AgentConnectionDriveRootsResponse>;
  revokeDriveRelease?: (arg: AgentConnectionDriveRootRevokeArg) => Answer<AgentConnectionDriveRootsResponse>;
  slackChannels?: (arg: AgentConnectionSlackWorkspaceArg) => AgentConnectionSlackChannelsResponse | StaticQueryFailure | undefined;
  slackUsers?: (arg: AgentConnectionSlackWorkspaceArg) => AgentConnectionSlackUsersResponse | StaticQueryFailure | undefined;
  addressChoices?: (arg: AgentConnectionIdArg) => AgentConnectionAddressChoicesResponse | StaticQueryFailure | undefined;
  removeAddress?: (arg: AgentConnectionAddressRemoveArg) => Answer<AgentConnectionDetailResponse>;
  unlinkAccount?: (arg: AgentConnectionAccountLinkRemoveArg) => Answer<AgentConnectionDetailResponse>;
  chatConversations?: (arg: AgentConnectionChatConversationsArg) => AgentConnectionChatConversationsResponse | StaticQueryFailure | undefined;
  chatChannelConversations?: (arg: AgentConnectionChatChannelConversationsArg) => AgentConnectionChatConversationsResponse | StaticQueryFailure | undefined;
  chatConversation?: (arg: AgentConnectionChatConversationArg) => AgentConnectionChatConversationResponse | StaticQueryFailure | undefined;
  /** The profiles (`GET …/permissions`); with it the static api offers every permission hook, without it none. */
  permissions?: (arg: AgentConnectionPermissionsArg) => AgentConnectionPermissionsResponse | StaticQueryFailure | undefined;
  permissionProfile?: (arg: AgentConnectionIdArg) => AgentConnectionPermissionProfileResponse | StaticQueryFailure | undefined;
  purposePreview?: (arg: AgentConnectionPurposePreviewArg) => AgentConnectionPermissionChangePreviewResponse | StaticQueryFailure | undefined;
  setPurpose?: (arg: AgentConnectionPurposeArg) => Answer<AgentConnectionPermissionChangePreviewResponse>;
  placeLevelPreview?: (arg: AgentConnectionPlaceLevelArg) => AgentConnectionPermissionChangePreviewResponse | StaticQueryFailure | undefined;
  setPlaceLevel?: (arg: AgentConnectionPlaceLevelArg) => Answer<AgentConnectionPermissionProfileResponse>;
  setApprover?: (arg: AgentConnectionApproverArg) => Answer<AgentConnectionPermissionProfileResponse>;
  setOwnerRequest?: (arg: AgentConnectionOwnerRequestArg) => Answer<AgentConnectionPermissionProfileResponse>;
  explainPermission?: (arg: AgentConnectionExplainArg) => AgentConnectionExplanationResponse | StaticQueryFailure | undefined;
  permissionChanges?: (arg: AgentConnectionPermissionChangesArg) => AgentConnectionPermissionChangesResponse | StaticQueryFailure | undefined;
  revertPermissionChange?: (arg: AgentConnectionPermissionChangeRevertArg) => Answer<AgentConnectionPermissionProfileResponse>;
  ceilings?: () => AgentConnectionCeilingsResponse | StaticQueryFailure | undefined;
  exportPermissionChanges?: (arg: AgentConnectionPermissionChangesArg) => Answer<string>;
  presets?: () => AgentConnectionPresetsResponse | StaticQueryFailure | undefined;
  connectionChoice?: (arg: AgentConnectionChoiceArg) => AgentConnectionChoiceResponse | StaticQueryFailure | undefined;
  setReadBoundary?: (arg: AgentConnectionReadBoundaryArg) => Answer<AgentConnectionPermissionProfileResponse>;
  readBoundaryChoices?: (arg: AgentConnectionReadBoundaryChoicesArg) => AgentConnectionReadBoundaryChoicesResponse | StaticQueryFailure | undefined;
}

const EMPTY_DETAIL = (connectionId: number): AgentConnectionDetailResponse => ({ connection: { connectionId } });

/** An `AgentConnectionsApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentConnectionsApi = (data: StaticAgentConnectionsData): AgentConnectionsApi => ({
  useAgentConnectionsQuery: staticQueryHook(() => data.list?.()),
  useAgentConnectionQuery: staticQueryHook((arg) => data.detail?.(arg)),
  useConfirmAgentConnectionPurposesMutation: staticMutationHook((arg) => data.confirmPurposes?.(arg) ?? { connections: [], connectableProviders: [], mayManageSystemConnections: false, shareableAgentSpaceIds: [] }),
  useAgentConnectionActionsQuery: staticQueryHook((arg) => data.actions?.(arg)),
  useSetAgentConnectionDriveRootTeamLevelMutation: staticMutationHook((arg) => data.setDriveRootTeamLevel?.(arg) ?? {}),
  useUpdateAgentConnectionSettingsMutation: staticMutationHook((arg) => data.updateSettings?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useSetAgentConnectionMainMutation: staticMutationHook((arg) => data.setMain?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useReleaseAgentConnectionMutation: staticMutationHook((arg) => data.release?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useReleaseAgentConnectionToAccountSpacesMutation: staticMutationHook((arg) => data.releaseToAccountSpaces?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useRevokeAgentConnectionAccountSpacesReleaseMutation: staticMutationHook((arg) => data.revokeAccountSpacesRelease?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useDisconnectAgentConnectionMutation: staticMutationHook((arg) => data.disconnect?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useStartAgentConnectionOAuthMutation: staticMutationHook((arg) => data.startOAuth?.(arg) ?? { connectionId: arg.connectionId ?? 0, authorizationUrl: "", redirectUri: "" }),
  useConnectAgentConnectionImapMutation: staticMutationHook((arg) => data.connectImap?.(arg) ?? EMPTY_DETAIL(0)),
  useConnectAgentConnectionSlackMutation: staticMutationHook((arg) => data.connectSlack?.(arg) ?? EMPTY_DETAIL(0)),
  useUpsertAgentConnectionAddressMutation: staticMutationHook((arg) => data.upsertAddress?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useLinkAgentConnectionAccountMutation: staticMutationHook((arg) => data.linkAccount?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useAgentConnectionApprovalsQuery: staticQueryHook((arg) => data.approvals?.(arg ?? {})),
  useAnswerAgentConnectionApprovalMutation: staticMutationHook((arg) => data.answerApproval?.(arg) ?? {}),
  useAgentConnectionDriveRootsQuery: staticQueryHook((arg) => data.driveRoots?.(arg)),
  useAgentConnectionDriveItemsQuery: staticQueryHook((arg) => data.driveItems?.(arg)),
  useAddAgentConnectionDriveRootMutation: staticMutationHook((arg) => data.addDriveRoot?.(arg) ?? {}),
  useRemoveAgentConnectionDriveRootMutation: staticMutationHook((arg) => data.removeDriveRoot?.(arg) ?? {}),
  useAssignAgentConnectionDriveRootMutation: staticMutationHook((arg) => data.assignDriveRoot?.(arg) ?? {}),
  useDiscoverAgentConnectionDriveItemsMutation: staticMutationHook((arg) => data.discoverDriveItems?.(arg) ?? {}),
  useReleaseAgentConnectionDriveItemToAgentMutation: staticMutationHook((arg) => data.releaseDriveItemToAgent?.(arg) ?? {}),
  useRevokeAgentConnectionDriveReleaseMutation: staticMutationHook((arg) => data.revokeDriveRelease?.(arg) ?? {}),
  useSearchDriveItemsQuery: staticQueryHook((arg) => data.searchDriveItems?.(arg)),
  useCheckAgentConnectionDriveRootsMutation: staticMutationHook((arg) => data.checkDriveRoots?.(arg) ?? {}),
  useAgentConnectionDriveRootReleasesQuery: staticQueryHook((arg) => data.driveRootReleases?.(arg)),
  useReleaseAgentConnectionDriveRootToAgentSpaceMutation: staticMutationHook((arg) => data.releaseDriveRootToAgentSpace?.(arg) ?? {}),
  useRevokeAgentConnectionDriveRootReleaseMutation: staticMutationHook((arg) => data.revokeDriveRootRelease?.(arg) ?? {}),
  useRestrictAgentConnectionDriveRootMutation: staticMutationHook((arg) => data.restrictDriveRoot?.(arg) ?? {}),
  useFollowAgentConnectionSharingWithDriveRootMutation: staticMutationHook((arg) => data.followConnectionWithDriveRoot?.(arg) ?? {}),
  useSetAgentConnectionDriveRootFilesLevelMutation: staticMutationHook((arg) => data.setDriveRootFilesLevel?.(arg) ?? {}),
  useAgentConnectionSlackChannelsQuery: staticQueryHook((arg) => data.slackChannels?.(arg)),
  useAgentConnectionSlackUsersQuery: staticQueryHook((arg) => data.slackUsers?.(arg)),
  useAgentConnectionAddressChoicesQuery: staticQueryHook((arg) => data.addressChoices?.(arg)),
  useRemoveAgentConnectionAddressMutation: staticMutationHook((arg) => data.removeAddress?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useUnlinkAgentConnectionAccountMutation: staticMutationHook((arg) => data.unlinkAccount?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useAgentConnectionChatConversationsQuery: staticQueryHook((arg) => data.chatConversations?.(arg)),
  useAgentConnectionChatChannelConversationsQuery: staticQueryHook((arg) => data.chatChannelConversations?.(arg)),
  useAgentConnectionChatConversationQuery: staticQueryHook((arg) => data.chatConversation?.(arg)),
  // the permission hooks only with permission data: without them the static api is a host without the permission routes
  ...(data.permissions !== undefined
    ? {
      useAgentConnectionPermissionsQuery: staticQueryHook((arg) => data.permissions?.(arg ?? {})),
      useAgentConnectionPermissionProfileQuery: staticQueryHook((arg) => data.permissionProfile?.(arg)),
      useAgentConnectionPurposePreviewQuery: staticQueryHook((arg) => data.purposePreview?.(arg)),
      useSetAgentConnectionPurposeMutation: staticMutationHook((arg) => data.setPurpose?.(arg) ?? {}),
      useAgentConnectionPlaceLevelPreviewQuery: staticQueryHook((arg) => data.placeLevelPreview?.(arg)),
      useSetAgentConnectionPlaceLevelMutation: staticMutationHook((arg) => data.setPlaceLevel?.(arg) ?? {}),
      useSetAgentConnectionApproverMutation: staticMutationHook((arg) => data.setApprover?.(arg) ?? {}),
      useSetAgentConnectionOwnerRequestMutation: staticMutationHook((arg) => data.setOwnerRequest?.(arg) ?? {}),
      useAgentConnectionPermissionExplanationQuery: staticQueryHook((arg) => data.explainPermission?.(arg)),
      useAgentConnectionPermissionChangesQuery: staticQueryHook((arg) => data.permissionChanges?.(arg ?? {})),
      useRevertAgentConnectionPermissionChangeMutation: staticMutationHook((arg) => data.revertPermissionChange?.(arg) ?? {}),
      useAgentConnectionCeilingsQuery: staticQueryHook(() => data.ceilings?.()),
      useExportAgentConnectionPermissionChangesMutation: staticMutationHook((arg) => data.exportPermissionChanges?.(arg ?? {}) ?? ""),
      useAgentConnectionPresetsQuery: staticQueryHook(() => data.presets?.()),
      useAgentConnectionChoiceQuery: staticQueryHook((arg) => data.connectionChoice?.(arg ?? {})),
      useSetAgentConnectionReadBoundaryMutation: staticMutationHook((arg) => data.setReadBoundary?.(arg) ?? {}),
      useAgentConnectionReadBoundaryChoicesQuery: staticQueryHook((arg) => data.readBoundaryChoices?.(arg)),
      }
    : {}),
});
