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
  AgentConnectionAccountLinkArg,
  AgentConnectionAddressArg,
  AgentConnectionApprovalAnswerArg,
  AgentConnectionApprovalsArg,
  AgentConnectionApprovalsResponse,
  AgentConnectionDetailResponse,
  AgentConnectionDriveItemsArg,
  AgentConnectionDriveItemsSearchArg,
  AgentConnectionDriveRootAddArg,
  AgentConnectionDriveRootItemArg,
  AgentConnectionDriveRootReleaseArg,
  AgentConnectionDriveRootReleaseRevokeArg,
  AgentConnectionDriveRootReleasesArg,
  AgentConnectionDriveRootRevokeArg,
  AgentConnectionDriveRootsArg,
  AgentConnectionDriveRootsResponse,
  AgentConnectionIdArg,
  AgentConnectionImapArg,
  AgentConnectionLevelArg,
  AgentConnectionOAuthStartArg,
  AgentConnectionOAuthStartResponse,
  AgentConnectionReleaseArg,
  AgentConnectionReleaseToAgentArg,
  AgentConnectionSettingsArg,
  AgentConnectionSlackArg,
  AgentConnectionsResponse,
} from "./agent-connections-types";

/** The cache tag type of the connection operations (ids `LIST`, `DETAIL`, `DRIVES`, `APPROVALS`). */
export const AGENT_CONNECTIONS_TAG = "AdminUiAgentConnections";

/**
 * The hooks `createAgentConnectionsApi` returns: every route of `AdminAgentConnectionsTrait` a browser calls with the
 * session, and the drive routes of `AdminAgentConnectionDrivesTrait` (a host that does not mount that trait answers
 * 404 there: the panel then shows no drive section, see `AgentConnectionsPanelProps.driveRoots`). The OAuth callback
 * (`GET /oauth/{provider}/callback`) is opened by the provider's redirect, never by a hook.
 */
export interface AgentConnectionsApi {
  /** `GET /connections`: the connections the account sees, the connectable providers, the system right, the share targets. */
  useAgentConnectionsQuery: ApiQueryHook<void, AgentConnectionsResponse>;
  /** `GET /connections/{connectionId}`: levels, releases, channels, account links, granted scopes and levels, audit rows. */
  useAgentConnectionQuery: ApiQueryHook<AgentConnectionIdArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/level`. */
  useSetAgentConnectionLevelMutation: ApiMutationHook<AgentConnectionLevelArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/settings`: name, visibility, boundaries, default flag, pause. */
  useUpdateAgentConnectionSettingsMutation: ApiMutationHook<AgentConnectionSettingsArg, AgentConnectionDetailResponse>;
  /** `POST /connections/{connectionId}/release`: to an agent space, with ceilings and boundaries. */
  useReleaseAgentConnectionMutation: ApiMutationHook<AgentConnectionReleaseArg, AgentConnectionDetailResponse>;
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
}

export interface CreateAgentConnectionsApiOptions {
  /** The host's RTK Query api (`createApi` with the React hooks module). */
  baseApi: InjectableBaseApi;
  /** Where the host mounts `AdminAgentConnectionsTrait`, without a trailing slash (`/api/admin/agent-connections`). */
  apiPrefix: string;
}

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentConnectionsRequests = (apiPrefix: string) => {
  const prefix = trimApiPrefix(apiPrefix);
  const connectionUrl = (connectionId: number, action?: string) => `${prefix}/connections/${encodeURIComponent(String(connectionId))}${action !== undefined ? `/${action}` : ""}`;
  const driveRootUrl = (driveRootId: number, action: string) => `${prefix}/driveRoots/${encodeURIComponent(String(driveRootId))}/${action}`;
  const post = (url: string, body?: unknown): InjectedRequest => (body === undefined ? { url, method: "POST" } : { url, method: "POST", body });
  return {
    list: (): InjectedRequest => ({ url: `${prefix}/connections` }),
    detail: ({ connectionId }: AgentConnectionIdArg): InjectedRequest => ({ url: connectionUrl(connectionId) }),
    setLevel: ({ connectionId, ...body }: AgentConnectionLevelArg): InjectedRequest => post(connectionUrl(connectionId, "level"), body),
    updateSettings: ({ connectionId, ...body }: AgentConnectionSettingsArg): InjectedRequest => post(connectionUrl(connectionId, "settings"), body),
    release: ({ connectionId, ...body }: AgentConnectionReleaseArg): InjectedRequest => post(connectionUrl(connectionId, "release"), body),
    disconnect: ({ connectionId }: AgentConnectionIdArg): InjectedRequest => post(connectionUrl(connectionId, "disconnect")),
    startOAuth: ({ provider, ...body }: AgentConnectionOAuthStartArg): InjectedRequest => post(`${prefix}/oauth/${encodeURIComponent(provider.toLowerCase())}/start`, body),
    connectImap: (body: AgentConnectionImapArg): InjectedRequest => post(`${prefix}/connections/imap`, body),
    connectSlack: (body: AgentConnectionSlackArg): InjectedRequest => post(`${prefix}/system/slack`, body),
    upsertAddress: ({ connectionId, ...body }: AgentConnectionAddressArg): InjectedRequest => post(connectionUrl(connectionId, "addresses"), body),
    linkAccount: ({ connectionId, ...body }: AgentConnectionAccountLinkArg): InjectedRequest => post(connectionUrl(connectionId, "accountLinks"), body),
    approvals: (arg: AgentConnectionApprovalsArg | void): InjectedRequest => ({ url: `${prefix}/approvals${toQueryString({ includeAnswered: arg?.includeAnswered === true ? 1 : undefined })}` }),
    answerApproval: ({ approvalRequestId, option }: AgentConnectionApprovalAnswerArg): InjectedRequest => post(`${prefix}/approvals/${encodeURIComponent(String(approvalRequestId))}/answer`, { option }),
    driveRoots: ({ connectionId, includeRevoked }: AgentConnectionDriveRootsArg): InjectedRequest => ({
      // the server's default is true: only "without the ended ones" is sent
      url: `${connectionUrl(connectionId, "driveRoots")}${toQueryString({ includeRevoked: includeRevoked === false ? 0 : undefined })}`,
    }),
    // a filter is sent only with a value (the caller sends only the ones the server applies); the kinds as one list
    searchDriveItems: ({ connectionId, query, pageToken, modifiedFrom, modifiedTo, createdFrom, createdTo, types, minSizeBytes, maxSizeBytes, inFolderId }: AgentConnectionDriveItemsSearchArg): InjectedRequest => ({
      url: `${connectionUrl(connectionId, "driveItems/search")}${toQueryString({
        query,
        pageToken: pageToken ?? undefined,
        modifiedFrom: modifiedFrom || undefined,
        modifiedTo: modifiedTo || undefined,
        createdFrom: createdFrom || undefined,
        createdTo: createdTo || undefined,
        types: types != null && types.length > 0 ? types.join(",") : undefined,
        minSizeBytes: minSizeBytes ?? undefined,
        maxSizeBytes: maxSizeBytes ?? undefined,
        inFolderId: inFolderId || undefined,
      })}`,
    }),
    // the section names a top of the drive: a folder's children are asked for by the folder alone
    driveItems: ({ connectionId, section, folderId, pageToken }: AgentConnectionDriveItemsArg): InjectedRequest => ({
      url: `${connectionUrl(connectionId, "driveItems")}${toQueryString({ section: (folderId ?? "") === "" ? (section ?? undefined) : undefined, folderId: folderId ?? undefined, pageToken: pageToken ?? undefined })}`,
    }),
    addDriveRoot: ({ connectionId, ...body }: AgentConnectionDriveRootAddArg): InjectedRequest => post(connectionUrl(connectionId, "driveRoots"), body),
    // a rule root is named by its kind, an item by its id
    removeDriveRoot: ({ connectionId, itemId, rootKind }: AgentConnectionDriveRootItemArg): InjectedRequest => post(connectionUrl(connectionId, "driveRoots/remove"), rootKind !== undefined ? { rootKind } : { itemId }),
    assignDriveRoot: ({ connectionId, itemId }: AgentConnectionDriveRootItemArg): InjectedRequest => post(connectionUrl(connectionId, "driveRoots/assign"), { itemId }),
    discoverDriveItems: ({ connectionId }: AgentConnectionIdArg): InjectedRequest => post(connectionUrl(connectionId, "driveRoots/discover")),
    releaseDriveItemToAgent: ({ connectionId, ...body }: AgentConnectionReleaseToAgentArg): InjectedRequest => post(connectionUrl(connectionId, "releaseToAgent"), body),
    revokeDriveRelease: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): InjectedRequest => post(driveRootUrl(driveRootId, "revoke")),
    checkDriveRoots: ({ connectionId }: AgentConnectionIdArg): InjectedRequest => post(connectionUrl(connectionId, "driveRoots/check")),
    driveRootReleases: ({ driveRootId, includeRevoked }: AgentConnectionDriveRootReleasesArg): InjectedRequest => ({
      url: `${driveRootUrl(driveRootId, "releases")}${toQueryString({ includeRevoked: includeRevoked === false ? 0 : undefined })}`,
    }),
    releaseDriveRootToAgentSpace: ({ driveRootId, agentSpaceId }: AgentConnectionDriveRootReleaseArg): InjectedRequest => post(driveRootUrl(driveRootId, "releases"), { agentSpaceId }),
    revokeDriveRootRelease: ({ driveRootReleaseId }: AgentConnectionDriveRootReleaseRevokeArg): InjectedRequest => post(`${prefix}/driveRootReleases/${encodeURIComponent(String(driveRootReleaseId))}/revoke`),
    restrictDriveRoot: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): InjectedRequest => post(driveRootUrl(driveRootId, "restrict")),
    followConnectionWithDriveRoot: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): InjectedRequest => post(driveRootUrl(driveRootId, "followConnection")),
  };
};

const LIST = { type: AGENT_CONNECTIONS_TAG, id: "LIST" } as const;
const DETAIL = { type: AGENT_CONNECTIONS_TAG, id: "DETAIL" } as const;
const DRIVES = { type: AGENT_CONNECTIONS_TAG, id: "DRIVES" } as const;
const APPROVALS = { type: AGENT_CONNECTIONS_TAG, id: "APPROVALS" } as const;

/** The operations as injected. A write on a connection refreshes the list and every open detail; a drive write the roots. */
export const agentConnectionsEndpointDefinitions = (apiPrefix: string) => {
  const requests = buildAgentConnectionsRequests(apiPrefix);
  return {
    adminUiAgentConnections: { kind: "query", request: requests.list, providesTags: [LIST] },
    adminUiAgentConnection: { kind: "query", request: requests.detail, providesTags: [DETAIL] },
    adminUiAgentConnectionSetLevel: { kind: "mutation", request: requests.setLevel, invalidatesTags: [LIST, DETAIL] },
    adminUiAgentConnectionUpdateSettings: { kind: "mutation", request: requests.updateSettings, invalidatesTags: [LIST, DETAIL] },
    adminUiAgentConnectionRelease: { kind: "mutation", request: requests.release, invalidatesTags: [LIST, DETAIL] },
    adminUiAgentConnectionDisconnect: { kind: "mutation", request: requests.disconnect, invalidatesTags: [LIST, DETAIL, DRIVES] },
    adminUiAgentConnectionStartOAuth: { kind: "mutation", request: requests.startOAuth, invalidatesTags: [LIST] },
    adminUiAgentConnectionConnectImap: { kind: "mutation", request: requests.connectImap, invalidatesTags: [LIST] },
    adminUiAgentConnectionConnectSlack: { kind: "mutation", request: requests.connectSlack, invalidatesTags: [LIST] },
    adminUiAgentConnectionUpsertAddress: { kind: "mutation", request: requests.upsertAddress, invalidatesTags: [DETAIL] },
    adminUiAgentConnectionLinkAccount: { kind: "mutation", request: requests.linkAccount, invalidatesTags: [DETAIL] },
    adminUiAgentConnectionApprovals: { kind: "query", request: requests.approvals, providesTags: [APPROVALS] },
    adminUiAgentConnectionAnswerApproval: { kind: "mutation", request: requests.answerApproval, invalidatesTags: [APPROVALS, DETAIL] },
    adminUiAgentConnectionDriveRoots: { kind: "query", request: requests.driveRoots, providesTags: [DRIVES] },
    adminUiAgentConnectionDriveItems: { kind: "query", request: requests.driveItems, providesTags: [DRIVES] },
    adminUiAgentConnectionAddDriveRoot: { kind: "mutation", request: requests.addDriveRoot, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionRemoveDriveRoot: { kind: "mutation", request: requests.removeDriveRoot, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionAssignDriveRoot: { kind: "mutation", request: requests.assignDriveRoot, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionDiscoverDriveItems: { kind: "mutation", request: requests.discoverDriveItems, invalidatesTags: [DRIVES] },
    adminUiAgentConnectionReleaseDriveItemToAgent: { kind: "mutation", request: requests.releaseDriveItemToAgent, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionRevokeDriveRelease: { kind: "mutation", request: requests.revokeDriveRelease, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionSearchDriveItems: { kind: "query", request: requests.searchDriveItems, providesTags: [DRIVES] },
    adminUiAgentConnectionCheckDriveRoots: { kind: "mutation", request: requests.checkDriveRoots, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionDriveRootReleases: { kind: "query", request: requests.driveRootReleases, providesTags: [DRIVES] },
    adminUiAgentConnectionReleaseDriveRootToAgentSpace: { kind: "mutation", request: requests.releaseDriveRootToAgentSpace, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionRevokeDriveRootRelease: { kind: "mutation", request: requests.revokeDriveRootRelease, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionRestrictDriveRoot: { kind: "mutation", request: requests.restrictDriveRoot, invalidatesTags: [DRIVES, DETAIL] },
    adminUiAgentConnectionFollowConnectionWithDriveRoot: { kind: "mutation", request: requests.followConnectionWithDriveRoot, invalidatesTags: [DRIVES, DETAIL] },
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
    useSetAgentConnectionLevelMutation: hookOf("adminUiAgentConnectionSetLevel") as AgentConnectionsApi["useSetAgentConnectionLevelMutation"],
    useUpdateAgentConnectionSettingsMutation: hookOf("adminUiAgentConnectionUpdateSettings") as AgentConnectionsApi["useUpdateAgentConnectionSettingsMutation"],
    useReleaseAgentConnectionMutation: hookOf("adminUiAgentConnectionRelease") as AgentConnectionsApi["useReleaseAgentConnectionMutation"],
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
  }));

type Answer<TResponse> = TResponse | Promise<TResponse>;

/** Fixed answers of a `createStaticAgentConnectionsApi`; a query without one stays loading, a write without one answers empty. */
export interface StaticAgentConnectionsData {
  list?: () => AgentConnectionsResponse | StaticQueryFailure | undefined;
  detail?: (arg: AgentConnectionIdArg) => AgentConnectionDetailResponse | StaticQueryFailure | undefined;
  setLevel?: (arg: AgentConnectionLevelArg) => Answer<AgentConnectionDetailResponse>;
  updateSettings?: (arg: AgentConnectionSettingsArg) => Answer<AgentConnectionDetailResponse>;
  release?: (arg: AgentConnectionReleaseArg) => Answer<AgentConnectionDetailResponse>;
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
  driveItems?: (arg: AgentConnectionDriveItemsArg) => AgentConnectionDriveRootsResponse | StaticQueryFailure | undefined;
  addDriveRoot?: (arg: AgentConnectionDriveRootAddArg) => Answer<AgentConnectionDriveRootsResponse>;
  removeDriveRoot?: (arg: AgentConnectionDriveRootItemArg) => Answer<AgentConnectionDriveRootsResponse>;
  assignDriveRoot?: (arg: AgentConnectionDriveRootItemArg) => Answer<AgentConnectionDriveRootsResponse>;
  discoverDriveItems?: (arg: AgentConnectionIdArg) => Answer<AgentConnectionDriveRootsResponse>;
  releaseDriveItemToAgent?: (arg: AgentConnectionReleaseToAgentArg) => Answer<AgentConnectionDriveRootsResponse>;
  revokeDriveRelease?: (arg: AgentConnectionDriveRootRevokeArg) => Answer<AgentConnectionDriveRootsResponse>;
}

const EMPTY_DETAIL = (connectionId: number): AgentConnectionDetailResponse => ({ connection: { connectionId } });

/** An `AgentConnectionsApi` answering fixed payloads, without a store or a request (previews, tests, reviews). */
export const createStaticAgentConnectionsApi = (data: StaticAgentConnectionsData): AgentConnectionsApi => ({
  useAgentConnectionsQuery: staticQueryHook(() => data.list?.()),
  useAgentConnectionQuery: staticQueryHook((arg) => data.detail?.(arg)),
  useSetAgentConnectionLevelMutation: staticMutationHook((arg) => data.setLevel?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useUpdateAgentConnectionSettingsMutation: staticMutationHook((arg) => data.updateSettings?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
  useReleaseAgentConnectionMutation: staticMutationHook((arg) => data.release?.(arg) ?? EMPTY_DETAIL(arg.connectionId)),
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
});
