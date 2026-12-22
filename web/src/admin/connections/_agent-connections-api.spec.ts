import { describe, expect, it } from "vitest";
import { agentConnectionsEndpointDefinitions, buildAgentConnectionsRequests } from "./agent-connections-api";

const requests = buildAgentConnectionsRequests("/api/admin/agent-connections/");

describe("buildAgentConnectionsRequests", () => {
  it("reads the list, one connection and the approvals on the prefix without its trailing slash", () => {
    expect(requests.list()).toEqual({ url: "/api/admin/agent-connections/connections" });
    expect(requests.detail({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12" });
    expect(requests.approvals()).toEqual({ url: "/api/admin/agent-connections/approvals" });
    expect(requests.approvals({ includeAnswered: true })).toEqual({ url: "/api/admin/agent-connections/approvals?includeAnswered=1" });
  });

  it("posts the main mark, settings, release and disconnect of a connection with the path id kept out of the body", () => {
    expect("setLevel" in requests).toBe(false);
    expect(requests.setMain({ connectionId: 12, agentSpaceId: null, capability: "MAIL", isMain: true }).body).toEqual({ agentSpaceId: null, capability: "MAIL", isMain: true });
    expect(requests.setMain({ connectionId: 12, agentSpaceId: 13, capability: "FILES", isMain: true })).toEqual({
      url: "/api/admin/agent-connections/connections/12/main",
      method: "POST",
      body: { agentSpaceId: 13, capability: "FILES", isMain: true },
    });
    expect(requests.updateSettings({ connectionId: 12, displayName: "Team" })).toEqual({ url: "/api/admin/agent-connections/connections/12/settings", method: "POST", body: { displayName: "Team" } });
    expect(requests.release({ connectionId: 12, agentSpaceId: 3 })).toEqual({ url: "/api/admin/agent-connections/connections/12/release", method: "POST", body: { agentSpaceId: 3 } });
    expect(requests.releaseToAccountSpaces({ connectionId: 12, capabilityCeilings: { elements: [{ capability: "FILES", level: "READ" }] } })).toEqual({ url: "/api/admin/agent-connections/connections/12/releaseToAccountSpaces", method: "POST", body: { capabilityCeilings: { elements: [{ capability: "FILES", level: "READ" }] } } });
    expect(requests.revokeAccountSpacesRelease({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/releaseToAccountSpaces/revoke", method: "POST" });
    expect(requests.disconnect({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/disconnect", method: "POST" });
  });

  it("starts a consent on the provider's lower-case path, for a connect and for more scopes", () => {
    expect(requests.startOAuth({ provider: "GOOGLE", displayName: "Mail", capabilities: ["MAIL"], visibility: "OWNER_ONLY" })).toEqual({
      url: "/api/admin/agent-connections/oauth/google/start",
      method: "POST",
      body: { displayName: "Mail", capabilities: ["MAIL"], visibility: "OWNER_ONLY" },
    });
    expect(requests.startOAuth({ provider: "google", connectionId: 12, requestedLevels: [{ capability: "FILES", level: "WRITE_WITH_APPROVAL" }] }).body).toEqual({ connectionId: 12, requestedLevels: [{ capability: "FILES", level: "WRITE_WITH_APPROVAL" }] });
  });

  it("connects a mailbox and the Slack bot, upserts a channel, links an account, answers an approval", () => {
    expect(requests.connectImap({ fromAddress: "a@example.com", username: "a", password: "p", imapHost: "imap", smtpHost: "smtp" }).url).toBe("/api/admin/agent-connections/connections/imap");
    expect(requests.connectSlack({ displayName: null })).toEqual({ url: "/api/admin/agent-connections/system/slack", method: "POST", body: { displayName: null } });
    expect(requests.upsertAddress({ connectionId: 12, externalAddress: "C1" })).toEqual({ url: "/api/admin/agent-connections/connections/12/addresses", method: "POST", body: { externalAddress: "C1" } });
    expect(requests.linkAccount({ connectionId: 12, externalUserId: "U1", accountId: 7 })).toEqual({ url: "/api/admin/agent-connections/connections/12/accountLinks", method: "POST", body: { externalUserId: "U1", accountId: 7 } });
    expect(requests.answerApproval({ approvalRequestId: 44, option: "APPROVE" })).toEqual({ url: "/api/admin/agent-connections/approvals/44/answer", method: "POST", body: { option: "APPROVE" } });
  });

  it("reads and changes the roots of a drive connection", () => {
    expect(requests.driveRoots({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots" });
    expect(requests.driveItems({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems" });
    expect(requests.driveItems({ connectionId: 12, folderId: "a b", pageToken: "t1" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems?folderId=a%20b&pageToken=t1" });
    // the section names a top of the drive; below it the folder alone is sent
    expect(requests.driveItems({ connectionId: 12, section: "MY_DRIVE" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems?section=MY_DRIVE" });
    expect(requests.driveItems({ connectionId: 12, section: "SHARED_DRIVES", folderId: null, pageToken: "t1" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems?section=SHARED_DRIVES&pageToken=t1" });
    expect(requests.driveItems({ connectionId: 12, section: "SHARED_WITH_ME", folderId: "f1" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems?folderId=f1" });
    expect(requests.driveItems({ connectionId: 12, section: null, folderId: "f1" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems?folderId=f1" });
    expect(requests.addDriveRoot({ connectionId: 12, itemId: "f", releaseWay: "PERSON_ROOT" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots", method: "POST", body: { itemId: "f", releaseWay: "PERSON_ROOT" } });
    expect(requests.removeDriveRoot({ connectionId: 12, itemId: "f" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots/remove", method: "POST", body: { itemId: "f" } });
    expect(requests.assignDriveRoot({ connectionId: 12, itemId: "f" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots/assign", method: "POST", body: { itemId: "f" } });
    expect(requests.discoverDriveItems({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots/discover", method: "POST" });
    expect(requests.releaseDriveItemToAgent({ connectionId: 12, itemId: "f", agentConnectionId: 2, role: "reader" })).toEqual({
      url: "/api/admin/agent-connections/connections/12/releaseToAgent",
      method: "POST",
      body: { itemId: "f", agentConnectionId: 2, role: "reader" },
    });
    expect(requests.revokeDriveRelease({ driveRootId: 31 })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/revoke", method: "POST" });
  });

  it("lists the roots with the ended ones by default and sends only the wish to leave them out", () => {
    expect(requests.driveRoots({ connectionId: 12, includeRevoked: true })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots" });
    expect(requests.driveRoots({ connectionId: 12, includeRevoked: false })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots?includeRevoked=0" });
    expect(requests.checkDriveRoots({ connectionId: 12 })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveRoots/check", method: "POST" });
  });

  it("searches the folders and shared drives of a connection by name, page by page", () => {
    expect(requests.searchDriveItems({ connectionId: 12, query: "off ers" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems/search?query=off%20ers" });
    expect(requests.searchDriveItems({ connectionId: 12, query: "off", pageToken: "t2" })).toEqual({ url: "/api/admin/agent-connections/connections/12/driveItems/search?query=off&pageToken=t2" });
  });

  it("releases a root to an agent space, takes a release back, restricts a root and lets it follow the connection again", () => {
    expect(requests.driveRootReleases({ driveRootId: 31 })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/releases" });
    expect(requests.driveRootReleases({ driveRootId: 31, includeRevoked: false })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/releases?includeRevoked=0" });
    expect(requests.releaseDriveRootToAgentSpace({ driveRootId: 31, agentSpaceId: 5 })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/releases", method: "POST", body: { agentSpaceId: 5 } });
    expect(requests.revokeDriveRootRelease({ driveRootReleaseId: 61 })).toEqual({ url: "/api/admin/agent-connections/driveRootReleases/61/revoke", method: "POST" });
    expect(requests.restrictDriveRoot({ driveRootId: 31 })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/restrict", method: "POST" });
    expect(requests.followConnectionWithDriveRoot({ driveRootId: 31 })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/followConnection", method: "POST" });
  });

  it("sets the level of a place and sends null for as the connection", () => {
    expect(requests.setDriveRootFilesLevel({ driveRootId: 31, filesLevel: "READ" })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/filesLevel", method: "POST", body: { filesLevel: "READ" } });
    expect(requests.setDriveRootFilesLevel({ driveRootId: 31, filesLevel: null })).toEqual({ url: "/api/admin/agent-connections/driveRoots/31/filesLevel", method: "POST", body: { filesLevel: null } });
  });
});

describe("the permission requests", () => {
  const base = "/api/admin/agent-connections/connections";

  it("reads the profiles, one profile, the explanation of a cell and the ceilings", () => {
    expect(requests.permissions()).toEqual({ url: `${base}/permissions` });
    expect(requests.permissions({ connectionIds: [] })).toEqual({ url: `${base}/permissions` });
    expect(requests.permissions({ connectionIds: [1, 2] })).toEqual({ url: `${base}/permissions?connectionIds=1%2C2` });
    expect(requests.permissionProfile({ connectionId: 12 })).toEqual({ url: `${base}/12/profile` });
    expect(requests.explainPermission({ connectionId: 12, capability: "MAIL", placeKey: "space-5" })).toEqual({ url: `${base}/12/explain?capability=MAIL&placeKey=space-5` });
    expect(requests.explainPermission({ connectionId: 12, capability: "MAIL", placeKey: "owner", neededLevel: "SEND_WITH_APPROVAL" })).toEqual({ url: `${base}/12/explain?capability=MAIL&placeKey=owner&neededLevel=SEND_WITH_APPROVAL` });
    expect(requests.ceilings()).toEqual({ url: `${base}/ceilings` });
  });

  it("previews and sets the purpose with only the accepted lines", () => {
    expect(requests.purposePreview({ connectionId: 12, purpose: "TEAM" })).toEqual({ url: `${base}/12/purpose/preview?purpose=TEAM` });
    expect(requests.setPurpose({ connectionId: 12, purpose: "TEAM", acceptedLineKeys: ["LEVEL:MAIL:"] })).toEqual({
      url: `${base}/12/purpose`,
      method: "POST",
      body: { purpose: "TEAM", acceptedLineKeys: ["LEVEL:MAIL:"], keepReleases: false },
    });
  });

  it("previews and sets the level of a place, the approver and the owner's per-request path", () => {
    expect(requests.placeLevelPreview({ connectionId: 12, placeKey: "space-5", capability: "FILES", level: "FOLLOWS_CONNECTION" })).toEqual({
      url: `${base}/12/placeLevel/preview?placeKey=space-5&capability=FILES&level=FOLLOWS_CONNECTION`,
    });
    expect(requests.setPlaceLevel({ connectionId: 12, placeKey: "space-5", capability: "FILES", level: "READ" })).toEqual({ url: `${base}/12/placeLevel`, method: "POST", body: { placeKey: "space-5", capability: "FILES", level: "READ" } });
    expect(requests.setApprover({ connectionId: 12, approverRule: "ASKER" })).toEqual({ url: `${base}/12/approver`, method: "POST", body: { approverRule: "ASKER" } });
    expect(requests.setOwnerRequest({ connectionId: 12, isAllowed: false })).toEqual({ url: `${base}/12/ownerRequest`, method: "POST", body: { isAllowed: false } });
  });

  it("reads the history with only the filters that have a value and reverts one entry", () => {
    expect(requests.permissionChanges()).toEqual({ url: `${base}/permissionChanges` });
    expect(requests.permissionChanges({ connectionId: 12, kinds: ["LEVEL", "RELEASE"], capability: "MAIL", agentSpaceId: 5, withoutRefusals: true, limit: 50, offset: 0 })).toEqual({
      url: `${base}/permissionChanges?connectionId=12&kinds=LEVEL%2CRELEASE&capability=MAIL&agentSpaceId=5&withoutRefusals=1&limit=50`,
    });
    expect(requests.revertPermissionChange({ permissionChangeId: 81 })).toEqual({ url: `${base}/permissionChanges/81/revert`, method: "POST" });
    // since the permissions release: the history's time range and person, its CSV export, presets, choice, read boundary
    expect(requests.permissionChanges({ since: "2030-11-09", until: "2030-12-09", accountId: 7 })).toEqual({ url: `${base}/permissionChanges?since=2030-11-09&until=2030-12-09&accountId=7` });
    expect(requests.exportPermissionChanges({ connectionId: 12, since: "2030-11-09", limit: 50 })).toEqual({ url: `${base}/permissionChanges/export?connectionId=12&since=2030-11-09`, method: "GET", responseHandler: "text" });
    expect(requests.presets()).toEqual({ url: `${base}/presets` });
    expect(requests.connectionChoice({ agentSpaceId: 5 })).toEqual({ url: `${base}/choice?agentSpaceId=5` });
    expect(requests.connectionChoice()).toEqual({ url: `${base}/choice` });
    expect(requests.connectionChoice({ ownPlace: true })).toEqual({ url: `${base}/choice?ownPlace=1` });
    // the connections redesign: purposes confirmed without a level change, "the agent's steps", a folder's team line
    expect(requests.confirmPurposes({ confirmations: [{ connectionId: 12, purpose: "PERSONAL" }] })).toEqual({ url: `${base}/purposes/confirm`, method: "POST", body: { confirmations: [{ connectionId: 12, purpose: "PERSONAL" }] } });
    expect(requests.actions({ connectionId: 12, limit: 50, offset: 100 })).toEqual({ url: `${base}/12/actions?limit=50&offset=100` });
    expect(requests.setDriveRootTeamLevel({ driveRootId: 31, agentSpaceId: 5, filesLevel: "DELETE_WITH_APPROVAL" })).toEqual({
      url: "/api/admin/agent-connections/driveRoots/31/teamLevel",
      method: "POST",
      body: { agentSpaceId: 5, filesLevel: "DELETE_WITH_APPROVAL" },
    });
    expect(requests.readBoundaryChoices({ connectionId: 12, capability: "MAIL" })).toEqual({ url: `${base}/12/readBoundary/choices?capability=MAIL` });
    expect(requests.setReadBoundary({ connectionId: 12, placeKey: "owner", capability: "MAIL", values: ["INBOX"] })).toEqual({ url: `${base}/12/readBoundary`, method: "POST", body: { placeKey: "owner", capability: "MAIL", values: ["INBOX"] } });
  });

  it("refreshes profiles and history after every permission write, the list and the connection after a purpose", () => {
    const definitions = agentConnectionsEndpointDefinitions("/api/admin/agent-connections") as Record<string, { kind: string; providesTags?: unknown; invalidatesTags?: unknown }>;
    for (const name of ["SetPurpose", "SetPlaceLevel", "SetApprover", "SetOwnerRequest", "RevertPermissionChange", "SetReadBoundary", "Disconnect", "ConfirmPurposes", "SetDriveRootTeamLevel"]) {
      expect(definitions[`adminUiAgentConnection${name}`]?.invalidatesTags).toEqual(expect.arrayContaining([{ type: "AdminUiAgentConnections", id: "PERMISSIONS" }, { type: "AdminUiAgentConnections", id: "PERMISSION_HISTORY" }]));
    }
    expect(definitions.adminUiAgentConnectionSetPurpose?.invalidatesTags).toEqual(expect.arrayContaining([{ type: "AdminUiAgentConnections", id: "LIST" }, { type: "AdminUiAgentConnections", id: "DETAIL" }]));
    expect(definitions.adminUiAgentConnectionPermissionChanges?.providesTags).toEqual([{ type: "AdminUiAgentConnections", id: "PERMISSION_HISTORY" }]);
  });
});

describe("agentConnectionsEndpointDefinitions", () => {
  it("defines one operation per route, queries for the reads only", () => {
    const definitions = agentConnectionsEndpointDefinitions("/api/admin/agent-connections");
    const queries = Object.entries(definitions).filter(([, definition]) => definition.kind === "query").map(([name]) => name);
    expect(queries.sort()).toEqual([
      "adminUiAgentConnection",
      "adminUiAgentConnectionActions",
      "adminUiAgentConnectionApprovals",
      "adminUiAgentConnectionAddressChoices",
      "adminUiAgentConnectionCeilings",
      "adminUiAgentConnectionChatActivity",
      "adminUiAgentConnectionChatChannelConversations",
      "adminUiAgentConnectionChatConversation",
      "adminUiAgentConnectionChatConversations",
      "adminUiAgentConnectionChatRealtimeToken",
      "adminUiAgentConnectionChatStepConfirmation",
      "adminUiAgentConnectionChoice",
      "adminUiAgentConnectionDriveItems",
      "adminUiAgentConnectionDriveRootReleases",
      "adminUiAgentConnectionDriveRoots",
      "adminUiAgentConnectionMailSignatures",
      "adminUiAgentConnectionPermissionChanges",
      "adminUiAgentConnectionPermissionExplanation",
      "adminUiAgentConnectionPermissionProfile",
      "adminUiAgentConnectionPermissions",
      "adminUiAgentConnectionPlaceLevelPreview",
      "adminUiAgentConnectionPresets",
      "adminUiAgentConnectionPurposePreview",
      "adminUiAgentConnectionReadBoundaryChoices",
      "adminUiAgentConnectionSearchDriveItems",
      "adminUiAgentConnectionSlackChannels",
      "adminUiAgentConnectionSlackUsers",
      "adminUiAgentConnections",
    ].sort());
    expect(Object.keys(definitions)).toHaveLength(68);
  });

  it("refreshes the roots and the connection after every write on a root, the reads carry the roots' tag", () => {
    const definitions = agentConnectionsEndpointDefinitions("/api/admin/agent-connections") as Record<string, { kind: string; providesTags?: unknown; invalidatesTags?: unknown }>;
    const driveWrites = ["CheckDriveRoots", "ReleaseDriveRootToAgentSpace", "RevokeDriveRootRelease", "RestrictDriveRoot", "FollowConnectionWithDriveRoot"];
    for (const name of driveWrites) {
      const definition = definitions[`adminUiAgentConnection${name}`];
      expect(definition?.kind).toBe("mutation");
      expect(definition?.invalidatesTags).toEqual(definitions.adminUiAgentConnectionAddDriveRoot?.invalidatesTags);
    }
    for (const name of ["SearchDriveItems", "DriveRootReleases"]) {
      expect(definitions[`adminUiAgentConnection${name}`]?.providesTags).toEqual(definitions.adminUiAgentConnectionDriveRoots?.providesTags);
    }
  });
});
