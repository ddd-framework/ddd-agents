import { describe, expect, it } from "vitest";
import {
  activeAgentConnectionDriveRootReleasesOf,
  agentConnectionDriveItemKindOf,
  agentConnectionDriveItemsSectionsOf,
  agentConnectionDriveLabelOf,
  agentConnectionDriveReleaseTargetsOf,
  agentConnectionDriveRootActionsOf,
  agentConnectionDriveRootAttachWayOf,
  agentConnectionDriveRootGroupsOf,
  agentConnectionDriveRootIdOf,
  agentConnectionDriveRootSpaceStateOf,
  agentConnectionDriveSearchQueryOf,
  agentConnectionDrivePlaceFilesLevelChoiceOf,
  agentConnectionDrivePlaceFilesLevelsUnder,
  agentConnectionDriveTeamShareFilesLevelChoicesUnder,
  isAgentConnectionDriveTeamShareAsConnection,
  canSetAgentConnectionDrivePlaceFilesLevel,
  attachableAgentConnectionDriveItemsOf,
  canReleaseAgentConnectionDriveItemToAgent,
  canRevokeAgentConnectionDriveRootRelease,
  canShareAgentConnectionDriveItem,
  findAgentConnectionDriveRootOfItem,
  isAgentConnectionDriveFolder,
  isAgentConnectionDriveItemAttachable,
  isAgentConnectionDriveRootEnded,
  releasableAgentSpaceIdsOfDriveRoot,
} from "./agent-connection-drives";
import type { AgentConnectionDriveRoot, AgentConnectionDriveRootRelease, AgentConnectionSummary } from "./agent-connections-types";

const OWN: AgentConnectionSummary = { connectionId: 1, provider: "GOOGLE", ownership: "ACCOUNT_GRANTED", ownerAccountId: 7, status: "CONNECTED", levels: "FILES=READ", externalAddress: "person@example.com" };
const AGENT: AgentConnectionSummary = { connectionId: 2, provider: "GOOGLE", ownership: "AGENT_OWNED", ownerAccountId: null, status: "CONNECTED", levels: "FILES=WRITE_WITH_APPROVAL", externalAddress: "agent@example.com" };
const OWNER = { accountId: 7, mayManageSystemConnections: false };
const SYSTEM_MANAGER = { accountId: 9, mayManageSystemConnections: true };

const root = (further: Partial<AgentConnectionDriveRoot>): AgentConnectionDriveRoot => ({ id: 31, agentConnectionId: 1, itemId: "folder-a", itemName: "Projects", releaseWay: "PERSON_ROOT", status: "ACTIVE", ...further });
const release = (further: Partial<AgentConnectionDriveRootRelease>): AgentConnectionDriveRootRelease => ({ id: 61, agentConnectionDriveRootId: 31, agentConnectionId: 1, agentSpaceId: 5, grantedByAccountId: 7, revokedAt: null, ...further });

describe("agentConnectionDriveRootActionsOf", () => {
  it("lets whoever manages the connection remove a picked root, nobody else", () => {
    expect(agentConnectionDriveRootActionsOf(root({}), OWN, OWNER)).toMatchObject({ canRemove: true, canAssign: false, canRevokeRelease: false });
    expect(agentConnectionDriveRootActionsOf(root({}), OWN, { accountId: 8, mayManageSystemConnections: false })).toEqual({
      canRemove: false,
      canAssign: false,
      canRevokeRelease: false,
      canAttachAgain: false,
      canReleaseToSpace: false,
      canRestrict: false,
      canFollowConnection: false,
    });
  });

  it("assigns an unassigned share of the agent's identity only with the system right", () => {
    const unassigned = root({ agentConnectionId: 2, releaseWay: "OWN_IDENTITY", status: "UNASSIGNED" });
    expect(agentConnectionDriveRootActionsOf(unassigned, AGENT, SYSTEM_MANAGER)).toMatchObject({ canRemove: true, canAssign: true, canRevokeRelease: false, canReleaseToSpace: false });
    expect(agentConnectionDriveRootActionsOf(unassigned, AGENT, OWNER)).toMatchObject({ canRemove: false, canAssign: false, canRevokeRelease: false });
  });

  it("takes a release back through its own route: the releasing person or the system right, never a plain remove", () => {
    const released = root({ agentConnectionId: 2, releaseWay: "RELEASED_TO_AGENT", grantedByAccountId: 7, sourceAgentConnectionId: 1 });
    expect(agentConnectionDriveRootActionsOf(released, AGENT, OWNER)).toMatchObject({ canRemove: false, canAssign: false, canRevokeRelease: true });
    expect(agentConnectionDriveRootActionsOf(released, AGENT, SYSTEM_MANAGER)).toMatchObject({ canRemove: false, canAssign: false, canRevokeRelease: true });
    expect(agentConnectionDriveRootActionsOf(released, AGENT, { accountId: 8, mayManageSystemConnections: false }).canRevokeRelease).toBe(false);
    expect(agentConnectionDriveRootActionsOf({ ...released, id: null }, AGENT, OWNER).canRevokeRelease).toBe(false);
  });
});

describe("ended roots", () => {
  it("counts a revoked and a lost root as ended, nothing else", () => {
    expect(isAgentConnectionDriveRootEnded({ status: "REVOKED" })).toBe(true);
    expect(isAgentConnectionDriveRootEnded({ status: "LOST" })).toBe(true);
    expect(isAgentConnectionDriveRootEnded({ status: "ACTIVE" })).toBe(false);
    expect(isAgentConnectionDriveRootEnded({ status: "UNASSIGNED" })).toBe(false);
  });

  it("lets whoever manages the connection attach an ended root again and offers nothing else on it", () => {
    for (const status of ["REVOKED", "LOST"]) {
      expect(agentConnectionDriveRootActionsOf(root({ status }), OWN, OWNER)).toEqual({
        canRemove: false,
        canAssign: false,
        canRevokeRelease: false,
        canAttachAgain: true,
        canReleaseToSpace: false,
        canRestrict: false,
        canFollowConnection: false,
      });
      expect(agentConnectionDriveRootActionsOf(root({ status }), OWN, { accountId: 8, mayManageSystemConnections: true }).canAttachAgain).toBe(false);
    }
    expect(agentConnectionDriveRootActionsOf(root({ status: "ACTIVE" }), OWN, OWNER).canAttachAgain).toBe(false);
    expect(agentConnectionDriveRootActionsOf(root({ status: "LOST", itemId: "" }), OWN, OWNER).canAttachAgain).toBe(false);
  });

  it("attaches a share of the agent's own account again only with the system right, a release to the agent never", () => {
    const ownIdentity = root({ agentConnectionId: 2, releaseWay: "OWN_IDENTITY", status: "LOST" });
    expect(agentConnectionDriveRootActionsOf(ownIdentity, AGENT, SYSTEM_MANAGER).canAttachAgain).toBe(true);
    const released = root({ agentConnectionId: 2, releaseWay: "RELEASED_TO_AGENT", grantedByAccountId: 7, status: "REVOKED" });
    expect(agentConnectionDriveRootActionsOf(released, AGENT, SYSTEM_MANAGER)).toMatchObject({ canAttachAgain: false, canRevokeRelease: false, canRemove: false });
  });

  it("attaches again by the way the root came, a picked root by default", () => {
    expect(agentConnectionDriveRootAttachWayOf({ releaseWay: "PICKER" })).toBe("PICKER");
    expect(agentConnectionDriveRootAttachWayOf({ releaseWay: "OWN_IDENTITY" })).toBe("OWN_IDENTITY");
    expect(agentConnectionDriveRootAttachWayOf({ releaseWay: "PERSON_ROOT" })).toBe("PERSON_ROOT");
    expect(agentConnectionDriveRootAttachWayOf({ releaseWay: null })).toBe("PERSON_ROOT");
  });
});

describe("releases to agent spaces", () => {
  it("offers release and restrict on an active root that follows the connection, release and follow on a restricted one", () => {
    expect(agentConnectionDriveRootActionsOf(root({}), OWN, OWNER)).toMatchObject({ canReleaseToSpace: true, canRestrict: true, canFollowConnection: false });
    expect(agentConnectionDriveRootActionsOf(root({ restrictedToAgentSpaces: true }), OWN, OWNER)).toMatchObject({ canReleaseToSpace: true, canRestrict: false, canFollowConnection: true });
    expect(agentConnectionDriveRootActionsOf(root({ id: null }), OWN, OWNER)).toMatchObject({ canReleaseToSpace: false, canRestrict: false, canFollowConnection: false });
    expect(agentConnectionDriveRootActionsOf(root({ restrictedToAgentSpaces: true }), OWN, SYSTEM_MANAGER)).toMatchObject({ canReleaseToSpace: false, canFollowConnection: false });
  });

  it("reads the three states of a root from its flag and its active releases", () => {
    const releases = [release({}), release({ id: 62, agentSpaceId: 6, revokedAt: "2026-11-20 10:00:00" }), release({ id: 63, agentConnectionDriveRootId: 99, agentSpaceId: 8 })];
    expect(agentConnectionDriveRootSpaceStateOf(root({}), releases)).toBe("connection");
    expect(agentConnectionDriveRootSpaceStateOf(root({ restrictedToAgentSpaces: true }), releases)).toBe("spaces");
    expect(agentConnectionDriveRootSpaceStateOf(root({ id: 32, restrictedToAgentSpaces: true }), releases)).toBe("none");
    expect(activeAgentConnectionDriveRootReleasesOf(root({}), releases).map((entry) => entry.id)).toEqual([61]);
    expect(activeAgentConnectionDriveRootReleasesOf(root({ id: "31" }), releases).map((entry) => entry.id)).toEqual([61]);
  });

  it("offers only the releasable spaces the root is not released to yet", () => {
    const releases = [release({}), release({ id: 62, agentSpaceId: 6, revokedAt: "2026-11-20 10:00:00" })];
    expect(releasableAgentSpaceIdsOfDriveRoot(root({}), releases, [5, 6, 7])).toEqual([6, 7]);
    expect(releasableAgentSpaceIdsOfDriveRoot(root({}), releases, [])).toEqual([]);
  });

  it("takes a release back: the person who released or the system right, never a release already taken back", () => {
    expect(canRevokeAgentConnectionDriveRootRelease(release({}), OWNER)).toBe(true);
    expect(canRevokeAgentConnectionDriveRootRelease(release({}), SYSTEM_MANAGER)).toBe(true);
    expect(canRevokeAgentConnectionDriveRootRelease(release({}), { accountId: 8, mayManageSystemConnections: false })).toBe(false);
    expect(canRevokeAgentConnectionDriveRootRelease(release({ revokedAt: "2026-11-20 10:00:00" }), OWNER)).toBe(false);
    expect(canRevokeAgentConnectionDriveRootRelease(release({ id: null }), SYSTEM_MANAGER)).toBe(false);
  });

  it("names a space or account by the host's label, null without one", () => {
    const labels = [{ id: 5, label: "Marketing" }, { id: 6, label: "  " }];
    expect(agentConnectionDriveLabelOf(labels, 5)).toBe("Marketing");
    expect(agentConnectionDriveLabelOf(labels, 6)).toBeNull();
    expect(agentConnectionDriveLabelOf(labels, 9)).toBeNull();
    expect(agentConnectionDriveLabelOf(null, 5)).toBeNull();
    expect(agentConnectionDriveLabelOf(labels, null)).toBeNull();
  });
});

describe("release targets", () => {
  it("offers the agent's connected drive identities of the same provider to the owner of the source", () => {
    const connections = [OWN, AGENT, { ...AGENT, connectionId: 3, status: "EXPIRED" }, { ...AGENT, connectionId: 4, levels: "MAIL=READ" }, { ...AGENT, connectionId: 5, externalAddress: "" }, { ...AGENT, connectionId: 6, provider: "OTHER" }];
    expect(agentConnectionDriveReleaseTargetsOf(OWN, connections, OWNER).map((connection) => connection.connectionId)).toEqual([2]);
  });

  it("offers none for a connection of the agent or to somebody who does not manage the source", () => {
    expect(agentConnectionDriveReleaseTargetsOf(AGENT, [OWN, AGENT], SYSTEM_MANAGER)).toEqual([]);
    expect(agentConnectionDriveReleaseTargetsOf(OWN, [OWN, AGENT], SYSTEM_MANAGER)).toEqual([]);
  });
});

describe("items and roots", () => {
  it("finds the root an item already is, ignoring revoked and lost ones", () => {
    const roots = [root({ itemId: "a", status: "REVOKED" }), root({ id: 32, itemId: "b", status: "UNASSIGNED" }), root({ id: 33, itemId: "c", status: "LOST" })];
    expect(findAgentConnectionDriveRootOfItem(roots, "a")).toBeNull();
    expect(findAgentConnectionDriveRootOfItem(roots, "c")).toBeNull();
    expect(findAgentConnectionDriveRootOfItem(roots, "b")?.id).toBe(32);
  });

  it("reads the id of a root in either wire form", () => {
    expect(agentConnectionDriveRootIdOf({ id: "31" })).toBe(31);
    expect(agentConnectionDriveRootIdOf({ id: 31 })).toBe(31);
    expect(agentConnectionDriveRootIdOf({ id: null })).toBeNull();
    expect(agentConnectionDriveRootIdOf({ id: "x" })).toBeNull();
  });

  it("opens folders only and shares what the provider lets the account share", () => {
    expect(isAgentConnectionDriveFolder({ kind: "FOLDER" })).toBe(true);
    expect(isAgentConnectionDriveFolder({ kind: "GOOGLE_DOC" })).toBe(false);
    expect(canShareAgentConnectionDriveItem({ canShare: false, canManageMembers: true })).toBe(true);
    expect(canShareAgentConnectionDriveItem({ canShare: false })).toBe(false);
  });

  it("reads the kind of an item: a shared drive is its own drive, a folder opens, the rest are files", () => {
    expect(agentConnectionDriveItemKindOf({ itemId: "d1", driveId: "d1", kind: "FOLDER" })).toBe("SHARED_DRIVE");
    expect(agentConnectionDriveItemKindOf({ itemId: "f1", driveId: "d1", kind: "FOLDER" })).toBe("FOLDER");
    expect(agentConnectionDriveItemKindOf({ itemId: "f1", kind: "FOLDER" })).toBe("FOLDER");
    expect(agentConnectionDriveItemKindOf({ itemId: "x", driveId: "", kind: "GOOGLE_DOC" })).toBe("FILE");
  });

  it("leaves the release of a shared drive to the provider unless a search result says the account does not manage it", () => {
    const sharedDrive = { itemId: "d1", driveId: "d1", kind: "FOLDER", canShare: false, canManageMembers: false };
    expect(canReleaseAgentConnectionDriveItemToAgent(sharedDrive, false)).toBe(true);
    expect(canReleaseAgentConnectionDriveItemToAgent(sharedDrive, true)).toBe(false);
    expect(canReleaseAgentConnectionDriveItemToAgent({ ...sharedDrive, canManageMembers: true }, true)).toBe(true);
    expect(canReleaseAgentConnectionDriveItemToAgent({ itemId: "d1", driveId: "d1", kind: "FOLDER" }, true)).toBe(true);
    // a folder or a file keeps the provider's share capability, wherever it was listed
    expect(canReleaseAgentConnectionDriveItemToAgent({ itemId: "f1", driveId: "d1", kind: "FOLDER", canShare: false }, false)).toBe(false);
    expect(canReleaseAgentConnectionDriveItemToAgent({ itemId: "f1", driveId: "d1", kind: "FOLDER", canShare: true }, true)).toBe(true);
  });

  it("searches from two characters on, trimmed and cut to the route's length", () => {
    expect(agentConnectionDriveSearchQueryOf(" o ")).toBeNull();
    expect(agentConnectionDriveSearchQueryOf("")).toBeNull();
    expect(agentConnectionDriveSearchQueryOf("  off ")).toBe("off");
    expect(agentConnectionDriveSearchQueryOf("x".repeat(250))).toHaveLength(200);
  });
});

describe("picker sections", () => {
  it("offers the shared drives only when the host's backend lists them", () => {
    expect(agentConnectionDriveItemsSectionsOf(true)).toEqual(["MY_DRIVE", "SHARED_DRIVES", "SHARED_WITH_ME"]);
    expect(agentConnectionDriveItemsSectionsOf(false)).toEqual(["MY_DRIVE", "SHARED_WITH_ME"]);
  });

  it("files are not attachable: the picker offers folders and shared drives only", () => {
    const sharedDrive = { itemId: "d1", driveId: "d1", kind: "FOLDER" };
    const folder = { itemId: "f1", driveId: "d1", kind: "FOLDER" };
    expect(isAgentConnectionDriveItemAttachable(sharedDrive)).toBe(true);
    expect(isAgentConnectionDriveItemAttachable(folder)).toBe(true);
    expect(isAgentConnectionDriveItemAttachable({ itemId: "x", kind: "FILE" })).toBe(false);
    expect(isAgentConnectionDriveItemAttachable({ itemId: "y", kind: "GOOGLE_DOC" })).toBe(false);
    expect(isAgentConnectionDriveItemAttachable({ itemId: "z" })).toBe(false);
    const page = [{ itemId: "x", kind: "FILE" }, folder, { itemId: "y", kind: "GOOGLE_SHEET" }, sharedDrive];
    expect(attachableAgentConnectionDriveItemsOf(page).map((item) => item.itemId)).toEqual(["f1", "d1"]);
    expect(attachableAgentConnectionDriveItemsOf([{ itemId: "x", kind: "FILE" }])).toEqual([]);
  });
});

describe("groups of roots", () => {
  it("lists the shared drives first, then the folders, then the files, the ended ones last in their group", () => {
    const roots = [
      root({ id: 1, rootKind: "FOLDER", status: "REVOKED" }),
      root({ id: 2, rootKind: "FILE" }),
      root({ id: 3, rootKind: "FOLDER" }),
      root({ id: 4, rootKind: "SHARED_DRIVE", status: "LOST" }),
      root({ id: 5, rootKind: "SHARED_DRIVE" }),
      root({ id: 6, rootKind: "UNKNOWN" }),
      root({ id: 7, rootKind: null, status: "UNASSIGNED" }),
    ];
    const groups = agentConnectionDriveRootGroupsOf(roots);
    expect(groups.map((group) => group.kind)).toEqual(["SHARED_DRIVE", "FOLDER", "FILE"]);
    expect(groups.map((group) => group.roots.map((entry) => entry.id))).toEqual([[5, 4], [3, 6, 7, 1], [2]]);
  });

  it("leaves a group without roots out", () => {
    expect(agentConnectionDriveRootGroupsOf([root({ rootKind: "FOLDER" })]).map((group) => group.kind)).toEqual(["FOLDER"]);
    expect(agentConnectionDriveRootGroupsOf([])).toEqual([]);
  });
});

describe("team share levels", () => {
  it("offers the fixed levels below the connection's and as the connection", () => {
    expect(agentConnectionDriveTeamShareFilesLevelChoicesUnder("OFF")).toEqual(["AS_CONNECTION"]);
    expect(agentConnectionDriveTeamShareFilesLevelChoicesUnder("READ")).toEqual(["AS_CONNECTION"]);
    expect(agentConnectionDriveTeamShareFilesLevelChoicesUnder("WRITE_WITH_APPROVAL")).toEqual(["READ", "AS_CONNECTION"]);
    expect(agentConnectionDriveTeamShareFilesLevelChoicesUnder("SEND_BY_RULE")).toEqual(["READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "AS_CONNECTION"]);
    expect(agentConnectionDriveTeamShareFilesLevelChoicesUnder(null)).toEqual(["READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "AS_CONNECTION"]);
  });

  it("reads a share as the connection only when the server says so", () => {
    expect(isAgentConnectionDriveTeamShareAsConnection({ teamFilesLevel: null, effectiveTeamFilesLevel: "WRITE_WITH_APPROVAL", revokedAt: null })).toBe(true);
    expect(isAgentConnectionDriveTeamShareAsConnection({ teamFilesLevel: "READ", effectiveTeamFilesLevel: "READ", revokedAt: null })).toBe(false);
    expect(isAgentConnectionDriveTeamShareAsConnection({ teamFilesLevel: null, effectiveTeamFilesLevel: "OFF", revokedAt: null })).toBe(false);
    expect(isAgentConnectionDriveTeamShareAsConnection({ revokedAt: null })).toBe(false);
    expect(isAgentConnectionDriveTeamShareAsConnection({ teamFilesLevel: null, effectiveTeamFilesLevel: "READ", revokedAt: "2026-11-22 10:00:00" })).toBe(false);
  });
});

describe("place levels", () => {
  it("offers no level above the connection's", () => {
    expect(agentConnectionDrivePlaceFilesLevelsUnder("OFF")).toEqual([]);
    expect(agentConnectionDrivePlaceFilesLevelsUnder(null)).toEqual([]);
    expect(agentConnectionDrivePlaceFilesLevelsUnder("READ")).toEqual(["READ"]);
    expect(agentConnectionDrivePlaceFilesLevelsUnder("DRAFT")).toEqual(["READ"]);
    expect(agentConnectionDrivePlaceFilesLevelsUnder("DELETE_WITH_APPROVAL")).toEqual(["READ", "WRITE_WITH_APPROVAL"]);
    expect(agentConnectionDrivePlaceFilesLevelsUnder("SEND_BY_RULE")).toEqual(["READ", "WRITE_WITH_APPROVAL", "SEND_BY_RULE"]);
  });

  it("reads a place without a known level as the connection", () => {
    expect(agentConnectionDrivePlaceFilesLevelChoiceOf({ filesLevel: null })).toBe("INHERIT");
    expect(agentConnectionDrivePlaceFilesLevelChoiceOf({ filesLevel: "DRAFT" })).toBe("INHERIT");
    expect(agentConnectionDrivePlaceFilesLevelChoiceOf({ filesLevel: "WRITE_WITH_APPROVAL" })).toBe("WRITE_WITH_APPROVAL");
  });

  it("changes a level only on an active place of a managed connection once the database has the column", () => {
    const active = { id: 31, status: "ACTIVE" };
    expect(canSetAgentConnectionDrivePlaceFilesLevel(active, true, { placeFilesLevelsAvailable: true })).toBe(true);
    expect(canSetAgentConnectionDrivePlaceFilesLevel(active, false, { placeFilesLevelsAvailable: true })).toBe(false);
    expect(canSetAgentConnectionDrivePlaceFilesLevel(active, true, { placeFilesLevelsAvailable: false })).toBe(false);
    expect(canSetAgentConnectionDrivePlaceFilesLevel(active, true, undefined)).toBe(false);
    expect(canSetAgentConnectionDrivePlaceFilesLevel({ id: 31, status: "REVOKED" }, true, { placeFilesLevelsAvailable: true })).toBe(false);
  });
});
