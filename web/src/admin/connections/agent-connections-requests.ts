// The request of every connection operation, as plain data (path with query string, method, body), and nothing else:
// no React, no RTK, no `@mgamadeus/ddd-admin-ui`. `createAgentConnectionsApi` injects these builders into the host's
// RTK Query api; the UI-free entry `./connections/pure` hands them out to a host that sends the requests itself (its own
// client, a worker, server code, a test) and installs no admin-ui.
import type {
  AgentConnectionAccountLinkArg,
  AgentConnectionAccountLinkRemoveArg,
  AgentConnectionAddressArg,
  AgentConnectionAddressRemoveArg,
  AgentConnectionApprovalAnswerArg,
  AgentConnectionApprovalsArg,
  AgentConnectionChatChannelConversationsArg,
  AgentConnectionChatConversationArg,
  AgentConnectionChatConversationsArg,
  AgentConnectionChatStepConfirmationArg,
  AgentConnectionChatActivityArg,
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
  AgentConnectionIdArg,
  AgentConnectionImapArg,
  AgentConnectionLevelArg,
  AgentConnectionMainArg,
  AgentConnectionOAuthStartArg,
  AgentConnectionReleaseArg,
  AgentConnectionReleaseToAgentArg,
  AgentConnectionSettingsArg,
  AgentConnectionSlackArg,
  AgentConnectionSlackWorkspaceArg,
} from "./agent-connections-types";

/**
 * One request of a connection operation: the shape of `InjectedRequest` of `@mgamadeus/ddd-admin-ui/logic/pure`,
 * declared here so this file loads without it.
 */
export interface AgentConnectionsRequest {
  url: string;
  method?: "GET" | "POST" | "PATCH" | "PUT" | "DELETE";
  body?: unknown;
}

/** The prefix without trailing slashes (`/api/x/` → `/api/x`); the rule of admin-ui's `trimApiPrefix`. */
export const trimAgentConnectionsApiPrefix = (apiPrefix: string): string => apiPrefix.replace(/\/+$/, "");

/** A query string of the defined, non-empty parameters in their order, or `""`; the rule of admin-ui's `toQueryString`. */
const agentConnectionsQueryStringOf = (parameters: Readonly<Record<string, string | number | boolean | null | undefined>>): string => {
  const parts: string[] = [];
  for (const [name, value] of Object.entries(parameters)) {
    if (value === undefined || value === null || value === "") continue;
    parts.push(`${encodeURIComponent(name)}=${encodeURIComponent(String(value))}`);
  }
  return parts.length > 0 ? `?${parts.join("&")}` : "";
};

/** The request of every operation, on `apiPrefix`. Pure: no RTK runtime. */
export const buildAgentConnectionsRequests = (apiPrefix: string) => {
  const prefix = trimAgentConnectionsApiPrefix(apiPrefix);
  const connectionUrl = (connectionId: number, action?: string) => `${prefix}/connections/${encodeURIComponent(String(connectionId))}${action !== undefined ? `/${action}` : ""}`;
  const driveRootUrl = (driveRootId: number, action: string) => `${prefix}/driveRoots/${encodeURIComponent(String(driveRootId))}/${action}`;
  const post = (url: string, body?: unknown): AgentConnectionsRequest => (body === undefined ? { url, method: "POST" } : { url, method: "POST", body });
  return {
    list: (): AgentConnectionsRequest => ({ url: `${prefix}/connections` }),
    detail: ({ connectionId }: AgentConnectionIdArg): AgentConnectionsRequest => ({ url: connectionUrl(connectionId) }),
    setLevel: ({ connectionId, ...body }: AgentConnectionLevelArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "level"), body),
    updateSettings: ({ connectionId, ...body }: AgentConnectionSettingsArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "settings"), body),
    setMain: ({ connectionId, ...body }: AgentConnectionMainArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "main"), body),
    release: ({ connectionId, ...body }: AgentConnectionReleaseArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "release"), body),
    disconnect: ({ connectionId }: AgentConnectionIdArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "disconnect")),
    startOAuth: ({ provider, ...body }: AgentConnectionOAuthStartArg): AgentConnectionsRequest => post(`${prefix}/oauth/${encodeURIComponent(provider.toLowerCase())}/start`, body),
    connectImap: (body: AgentConnectionImapArg): AgentConnectionsRequest => post(`${prefix}/connections/imap`, body),
    connectSlack: (body: AgentConnectionSlackArg): AgentConnectionsRequest => post(`${prefix}/system/slack`, body),
    upsertAddress: ({ connectionId, ...body }: AgentConnectionAddressArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "addresses"), body),
    linkAccount: ({ connectionId, ...body }: AgentConnectionAccountLinkArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "accountLinks"), body),
    removeAddress: ({ connectionId, externalAddress }: AgentConnectionAddressRemoveArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "addresses/remove"), { externalAddress }),
    unlinkAccount: ({ connectionId, externalUserId }: AgentConnectionAccountLinkRemoveArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "accountLinks/remove"), { externalUserId }),
    // a read of the last minutes unless `refresh` (after an /invite)
    slackChannels: ({ connectionId, refresh }: AgentConnectionSlackWorkspaceArg): AgentConnectionsRequest => ({ url: `${connectionUrl(connectionId, "slack/channels")}${agentConnectionsQueryStringOf({ refresh: refresh === true ? 1 : undefined })}` }),
    slackUsers: ({ connectionId, refresh }: AgentConnectionSlackWorkspaceArg): AgentConnectionsRequest => ({ url: `${connectionUrl(connectionId, "slack/users")}${agentConnectionsQueryStringOf({ refresh: refresh === true ? 1 : undefined })}` }),
    addressChoices: ({ connectionId }: AgentConnectionIdArg): AgentConnectionsRequest => ({ url: connectionUrl(connectionId, "addressChoices") }),
    // the chat conversations of a connection: every filter sent only with a value
    chatConversations: ({ connectionId, channelId, scope, state, accountId, aiModelName, from, to, limit }: AgentConnectionChatConversationsArg): AgentConnectionsRequest => ({
      url: `${connectionUrl(connectionId, "chatConversations")}${agentConnectionsQueryStringOf({ channelId, scope, state, accountId, aiModelName, from, to, limit })}`,
    }),
    chatChannelConversations: ({ connectionId, channelId, limit }: AgentConnectionChatChannelConversationsArg): AgentConnectionsRequest => ({
      url: `${connectionUrl(connectionId, `chatChannels/${encodeURIComponent(channelId)}/conversations`)}${agentConnectionsQueryStringOf({ limit })}`,
    }),
    chatConversation: ({ connectionId, conversationId }: AgentConnectionChatConversationArg): AgentConnectionsRequest => ({
      url: connectionUrl(connectionId, `chatConversations/${encodeURIComponent(String(conversationId))}`),
    }),
    chatStepConfirmation: ({ connectionId, conversationId, stepConfirmationId }: AgentConnectionChatStepConfirmationArg): AgentConnectionsRequest => ({
      url: connectionUrl(connectionId, `chatConversations/${encodeURIComponent(String(conversationId))}/stepConfirmations/${encodeURIComponent(String(stepConfirmationId))}`),
    }),
    chatRealtimeToken: ({ connectionId, conversationId }: AgentConnectionChatConversationArg): AgentConnectionsRequest => ({
      url: connectionUrl(connectionId, `chatConversations/${encodeURIComponent(String(conversationId))}/realtimeToken`),
    }),
    chatActivity: ({ connectionId, conversationId, turnMessageId }: AgentConnectionChatActivityArg): AgentConnectionsRequest => ({
      url: `${connectionUrl(connectionId, `chatConversations/${encodeURIComponent(String(conversationId))}/activity`)}${agentConnectionsQueryStringOf({ turnMessageId })}`,
    }),
    approvals: (arg: AgentConnectionApprovalsArg | void): AgentConnectionsRequest => ({ url: `${prefix}/approvals${agentConnectionsQueryStringOf({ includeAnswered: arg?.includeAnswered === true ? 1 : undefined })}` }),
    answerApproval: ({ approvalRequestId, option }: AgentConnectionApprovalAnswerArg): AgentConnectionsRequest => post(`${prefix}/approvals/${encodeURIComponent(String(approvalRequestId))}/answer`, { option }),
    driveRoots: ({ connectionId, includeRevoked }: AgentConnectionDriveRootsArg): AgentConnectionsRequest => ({
      // the server's default is true: only "without the ended ones" is sent
      url: `${connectionUrl(connectionId, "driveRoots")}${agentConnectionsQueryStringOf({ includeRevoked: includeRevoked === false ? 0 : undefined })}`,
    }),
    // a filter is sent only with a value (the caller sends only the ones the server applies); the kinds as one list
    searchDriveItems: ({ connectionId, query, pageToken, modifiedFrom, modifiedTo, createdFrom, createdTo, types, minSizeBytes, maxSizeBytes, inFolderId }: AgentConnectionDriveItemsSearchArg): AgentConnectionsRequest => ({
      url: `${connectionUrl(connectionId, "driveItems/search")}${agentConnectionsQueryStringOf({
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
    driveItems: ({ connectionId, section, folderId, pageToken }: AgentConnectionDriveItemsArg): AgentConnectionsRequest => ({
      url: `${connectionUrl(connectionId, "driveItems")}${agentConnectionsQueryStringOf({ section: (folderId ?? "") === "" ? (section ?? undefined) : undefined, folderId: folderId ?? undefined, pageToken: pageToken ?? undefined })}`,
    }),
    addDriveRoot: ({ connectionId, ...body }: AgentConnectionDriveRootAddArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "driveRoots"), body),
    // a rule root is named by its kind, an item by its id
    removeDriveRoot: ({ connectionId, itemId, rootKind }: AgentConnectionDriveRootItemArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "driveRoots/remove"), rootKind !== undefined ? { rootKind } : { itemId }),
    assignDriveRoot: ({ connectionId, itemId }: AgentConnectionDriveRootItemArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "driveRoots/assign"), { itemId }),
    discoverDriveItems: ({ connectionId }: AgentConnectionIdArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "driveRoots/discover")),
    releaseDriveItemToAgent: ({ connectionId, ...body }: AgentConnectionReleaseToAgentArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "releaseToAgent"), body),
    revokeDriveRelease: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): AgentConnectionsRequest => post(driveRootUrl(driveRootId, "revoke")),
    checkDriveRoots: ({ connectionId }: AgentConnectionIdArg): AgentConnectionsRequest => post(connectionUrl(connectionId, "driveRoots/check")),
    driveRootReleases: ({ driveRootId, includeRevoked }: AgentConnectionDriveRootReleasesArg): AgentConnectionsRequest => ({
      url: `${driveRootUrl(driveRootId, "releases")}${agentConnectionsQueryStringOf({ includeRevoked: includeRevoked === false ? 0 : undefined })}`,
    }),
    releaseDriveRootToAgentSpace: ({ driveRootId, agentSpaceId }: AgentConnectionDriveRootReleaseArg): AgentConnectionsRequest => post(driveRootUrl(driveRootId, "releases"), { agentSpaceId }),
    revokeDriveRootRelease: ({ driveRootReleaseId }: AgentConnectionDriveRootReleaseRevokeArg): AgentConnectionsRequest => post(`${prefix}/driveRootReleases/${encodeURIComponent(String(driveRootReleaseId))}/revoke`),
    restrictDriveRoot: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): AgentConnectionsRequest => post(driveRootUrl(driveRootId, "restrict")),
    followConnectionWithDriveRoot: ({ driveRootId }: AgentConnectionDriveRootRevokeArg): AgentConnectionsRequest => post(driveRootUrl(driveRootId, "followConnection")),
    // null is sent: the place is as its connection again
    setDriveRootFilesLevel: ({ driveRootId, filesLevel }: AgentConnectionDriveRootFilesLevelArg): AgentConnectionsRequest => post(driveRootUrl(driveRootId, "filesLevel"), { filesLevel }),
  };
};

/** The request builders of every connection operation, as `buildAgentConnectionsRequests` returns them. */
export type AgentConnectionsRequests = ReturnType<typeof buildAgentConnectionsRequests>;
