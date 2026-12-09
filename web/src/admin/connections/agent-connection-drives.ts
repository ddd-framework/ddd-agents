import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { CircleCheck, CircleDashed, CircleMinus, CircleSlash } from "lucide-react";
import { AGENT_CONNECTION_LEVELS, type AgentConnectionsViewer, agentConnectionLevelRank, canManageAgentConnection, hasAgentConnectionDriveAccess } from "./agent-connection-format";
import type {
  AgentConnectionDriveItem,
  AgentConnectionDriveItemsSection,
  AgentConnectionDriveLabel,
  AgentConnectionDriveReleaseRole,
  AgentConnectionDriveRoot,
  AgentConnectionDriveRootKind,
  AgentConnectionDriveRootRelease,
  AgentConnectionSummary,
} from "./agent-connections-types";
import type { AgentConnectionDrivePlaceFilesLevel, AgentConnectionDriveRootsResponse, AgentConnectionLevel } from "./agent-connections-types";

/** The translation context of the drive texts that are single words. */
export const AGENT_CONNECTION_DRIVE_CONTEXT = "agent-connection-drive";

/** The status of a root (`AgentConnectionDriveRoot::STATUS_*`). */
export const AGENT_CONNECTION_DRIVE_ROOT_STATUS = defineStatusMap<string>(
  {
    ACTIVE: { label: m("Active", { context: "agent-connection-drive" }), tone: "success", icon: CircleCheck },
    UNASSIGNED: { label: m("Unassigned", { context: "agent-connection-drive" }), tone: "warning", icon: CircleDashed },
    REVOKED: { label: m("Revoked", { context: "agent-connection-drive" }), tone: "neutral", icon: CircleMinus },
    LOST: { label: m("Lost at the provider", { context: "agent-connection-drive" }), tone: "danger", icon: CircleSlash },
  },
  { context: "agent-connection-drive" },
);

/** How a root came (`AgentConnectionDriveRoot::WAY_*`), as a short phrase; `%agentName%` = the agent's name. */
export const AGENT_CONNECTION_DRIVE_ROOT_WAY_LABEL: Readonly<Record<string, string>> = {
  OWN_IDENTITY: m("Shared with %agentName%’s own account", { context: "agent-connection-drive" }),
  RELEASED_TO_AGENT: m("Released to %agentName%", { context: "agent-connection-drive" }),
  PERSON_ROOT: m("Picked on this connection", { context: "agent-connection-drive" }),
  PICKER: m("Chosen in the provider’s picker", { context: "agent-connection-drive" }),
};

/** What a root is at the provider (`AgentConnectionDriveRoot::KIND_*`); a root of unknown kind has no label. */
export const AGENT_CONNECTION_DRIVE_ROOT_KIND_LABEL: Readonly<Record<string, string>> = {
  SHARED_DRIVE: m("Shared drive", { context: "agent-connection-drive" }),
  FOLDER: m("Folder", { context: "agent-connection-drive" }),
  FILE: m("File", { context: "agent-connection-drive" }),
};

/** The part of the drive a root lies in (`AgentConnectionDriveRoot::SECTION_*`, `section` of a root). */
export const AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL: Readonly<Record<string, string>> = {
  MY_DRIVE: m("My Drive", { context: "agent-connection-drive" }),
  SHARED_DRIVE: m("Shared drive", { context: "agent-connection-drive" }),
  SHARED_WITH_ME: m("Shared with me", { context: "agent-connection-drive" }),
};

/** The kind a drive item would have as a root: a shared drive's own item carries its drive id, a folder opens, anything else is a file. */
export const agentConnectionDriveItemKindOf = (item: Pick<AgentConnectionDriveItem, "itemId" | "kind" | "driveId">): AgentConnectionDriveRootKind =>
  item.driveId != null && item.driveId !== "" && item.driveId === item.itemId ? "SHARED_DRIVE" : item.kind === "FOLDER" ? "FOLDER" : "FILE";

/** The tops of a drive the picker lists, in the order of its switch (`section` of `driveItems`). */
export const AGENT_CONNECTION_DRIVE_ITEMS_SECTIONS: readonly AgentConnectionDriveItemsSection[] = ["MY_DRIVE", "SHARED_DRIVES", "SHARED_WITH_ME"];

/** The name of each top as the provider's own screens call it. */
export const AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL: Readonly<Record<AgentConnectionDriveItemsSection, string>> = {
  MY_DRIVE: m("My Drive", { context: "agent-connection-drive" }),
  SHARED_DRIVES: m("Shared drives", { context: "agent-connection-drive" }),
  SHARED_WITH_ME: m("Shared with me", { context: "agent-connection-drive" }),
};

/** The tops the picker offers: "Shared drives" only when the host's backend lists them. */
export const agentConnectionDriveItemsSectionsOf = (isSharedDrivesSectionAvailable: boolean): AgentConnectionDriveItemsSection[] =>
  AGENT_CONNECTION_DRIVE_ITEMS_SECTIONS.filter((section) => section !== "SHARED_DRIVES" || isSharedDrivesSectionAvailable);

/** Whether the picker offers an item as a root: a folder or a shared drive. A single file is not picked there (a file that is a root already stays one). */
export const isAgentConnectionDriveItemAttachable = (item: Pick<AgentConnectionDriveItem, "itemId" | "kind" | "driveId">): boolean => agentConnectionDriveItemKindOf(item) !== "FILE";

/** The rows of a picker listing: the folders and shared drives of a page, in its order; the files are left out. */
export const attachableAgentConnectionDriveItemsOf = <TItem extends Pick<AgentConnectionDriveItem, "itemId" | "kind" | "driveId">>(items: readonly TItem[]): TItem[] => items.filter(isAgentConnectionDriveItemAttachable);

/** The groups the roots of a connection are listed in: the rules (no item) first. */
export type AgentConnectionDriveRootGroupKind = "RULE" | "SHARED_DRIVE" | "FOLDER" | "FILE";

/** The heading of each group of roots. */
export const AGENT_CONNECTION_DRIVE_ROOT_GROUP_LABEL: Readonly<Record<AgentConnectionDriveRootGroupKind, string>> = {
  RULE: m("Automatic", { context: "agent-connection-drive" }),
  SHARED_DRIVE: m("Shared drives", { context: "agent-connection-drive" }),
  FOLDER: m("Folders", { context: "agent-connection-drive" }),
  FILE: m("Files", { context: "agent-connection-drive" }),
};

export interface AgentConnectionDriveRootGroup<TRoot> {
  kind: AgentConnectionDriveRootGroupKind;
  roots: TRoot[];
}

/**
 * The roots of a connection by what they are at the provider: the rules first (all shared drives, the whole account, My Drive),
 * then the shared drives, the folders (a root whose kind nobody stored counts as one), then the single files; a group
 * without roots is left out. Inside a group the roots in use come first, the ended ones (revoked, lost) after them,
 * each in the order given.
 */
export const agentConnectionDriveRootGroupsOf = <TRoot extends Pick<AgentConnectionDriveRoot, "rootKind" | "status">>(roots: readonly TRoot[]): AgentConnectionDriveRootGroup<TRoot>[] => {
  const groupKindOf = (root: TRoot): AgentConnectionDriveRootGroupKind =>
    root.rootKind === "ALL_SHARED_DRIVES" || root.rootKind === "WHOLE_ACCOUNT" || root.rootKind === "MY_DRIVE" ? "RULE" : root.rootKind === "SHARED_DRIVE" ? "SHARED_DRIVE" : root.rootKind === "FILE" ? "FILE" : "FOLDER";
  const groupKinds: readonly AgentConnectionDriveRootGroupKind[] = ["RULE", "SHARED_DRIVE", "FOLDER", "FILE"];
  return groupKinds
    .map((kind) => {
      const rootsOfKind = roots.filter((root) => groupKindOf(root) === kind);
      return { kind, roots: [...rootsOfKind.filter((root) => !isAgentConnectionDriveRootEnded(root)), ...rootsOfKind.filter(isAgentConnectionDriveRootEnded)] };
    })
    .filter((group) => group.roots.length > 0);
};

/** Whether a root ended: revoked by a person or lost at the provider. It stays listed and is used by nobody. */
export const isAgentConnectionDriveRootEnded = (root: Pick<AgentConnectionDriveRoot, "status">): boolean => root.status === "REVOKED" || root.status === "LOST";

/** The shortest and longest name search the drive search route takes (`driveItems/search?query`). */
export const AGENT_CONNECTION_DRIVE_SEARCH_MIN_LENGTH = 2;
export const AGENT_CONNECTION_DRIVE_SEARCH_MAX_LENGTH = 200;

/** The query a typed search text sends: trimmed and cut to the route's length, `null` while it is too short to search. */
export const agentConnectionDriveSearchQueryOf = (text: string): string | null => {
  const query = text.trim().slice(0, AGENT_CONNECTION_DRIVE_SEARCH_MAX_LENGTH);
  return query.length >= AGENT_CONNECTION_DRIVE_SEARCH_MIN_LENGTH ? query : null;
};

/** The roles a release to the agent may grant, weakest first (`AgentConnectionDriveReleasesService::RELEASE_ROLES`). */
export const AGENT_CONNECTION_DRIVE_RELEASE_ROLES: readonly AgentConnectionDriveReleaseRole[] = ["reader", "commenter", "writer", "fileOrganizer"];

/** The provider's role as people know it from its share dialog. */
export const AGENT_CONNECTION_DRIVE_ROLE_LABEL: Readonly<Record<string, string>> = {
  reader: m("Viewer", { context: "agent-connection-drive" }),
  commenter: m("Commenter", { context: "agent-connection-drive" }),
  writer: m("Editor", { context: "agent-connection-drive" }),
  fileOrganizer: m("Content manager", { context: "agent-connection-drive" }),
};

export const isAgentConnectionDriveReleaseRole = (value: string): value is AgentConnectionDriveReleaseRole => AGENT_CONNECTION_DRIVE_RELEASE_ROLES.some((role) => role === value);

/** Whether an item of a drive listing can be opened (a folder; a shared drive is listed as one). */
export const isAgentConnectionDriveFolder = (item: Pick<AgentConnectionDriveItem, "kind">): boolean => item.kind === "FOLDER";

/** Whether the provider lets the listing account share the item (a release to the agent needs it). */
export const canShareAgentConnectionDriveItem = (item: Pick<AgentConnectionDriveItem, "canShare" | "canManageMembers">): boolean => item.canShare === true || item.canManageMembers === true;

/**
 * Whether "release to the agent" is offered for an item. A folder or file: when the provider lets the account share it
 * (`canShareAgentConnectionDriveItem`). A shared drive: the provider decides at the share, because a row of the tree
 * never carries the drive's capability; only a search result does, and one that says the account does not manage the
 * drive's members is refused here already.
 */
export const canReleaseAgentConnectionDriveItemToAgent = (item: Pick<AgentConnectionDriveItem, "itemId" | "kind" | "driveId" | "canShare" | "canManageMembers">, isSearchResult: boolean): boolean =>
  agentConnectionDriveItemKindOf(item) === "SHARED_DRIVE" ? !(isSearchResult && item.canManageMembers === false) : canShareAgentConnectionDriveItem(item);

/** The root an item already is on the connection (ACTIVE or UNASSIGNED; never an ended one), else `null`. */
export const findAgentConnectionDriveRootOfItem = (roots: readonly AgentConnectionDriveRoot[], itemId: string): AgentConnectionDriveRoot | null =>
  roots.find((root) => root.itemId === itemId && !isAgentConnectionDriveRootEnded(root)) ?? null;

/** The numeric id of a root row, `null` for a row without one. */
export const agentConnectionDriveRootIdOf = (root: Pick<AgentConnectionDriveRoot, "id">): number | null => {
  const id = typeof root.id === "string" ? Number(root.id) : root.id;
  return typeof id === "number" && Number.isFinite(id) ? id : null;
};

/** What the viewer may do with one root, as the server decides it; the screens only hide what it would refuse. */
export interface AgentConnectionDriveRootActions {
  /** `POST driveRoots/remove`: whoever manages the connection. */
  canRemove: boolean;
  /** `POST driveRoots/assign`: an unassigned share of the agent's identity, the system right. */
  canAssign: boolean;
  /** `POST /driveRoots/{id}/revoke`: a release to the agent, by the person who released it or the system right. */
  canRevokeRelease: boolean;
  /** `POST driveRoots` with the ended root's item: whoever manages the connection (a share of the agent's own account: the system right). */
  canAttachAgain: boolean;
  /** `POST /driveRoots/{id}/releases`: an active root, whoever manages the connection. */
  canReleaseToSpace: boolean;
  /** `POST /driveRoots/{id}/restrict`: an active root that still follows the connection, whoever manages it. */
  canRestrict: boolean;
  /** `POST /driveRoots/{id}/followConnection`: an active restricted root, whoever manages the connection. */
  canFollowConnection: boolean;
}

export const agentConnectionDriveRootActionsOf = (root: AgentConnectionDriveRoot, connection: Pick<AgentConnectionSummary, "ownership" | "ownerAccountId">, viewer: AgentConnectionsViewer): AgentConnectionDriveRootActions => {
  const canManage = canManageAgentConnection(connection, viewer);
  const isReleasedToAgent = root.releaseWay === "RELEASED_TO_AGENT" && root.status === "ACTIVE";
  const isReleasedByViewer = viewer.accountId !== null && root.grantedByAccountId != null && String(root.grantedByAccountId) === String(viewer.accountId);
  const canRevokeRelease = isReleasedToAgent && agentConnectionDriveRootIdOf(root) !== null && (isReleasedByViewer || viewer.mayManageSystemConnections);
  const hasEnded = isAgentConnectionDriveRootEnded(root);
  // a rule (all shared drives, the whole account, My Drive) follows the sharing of its connection: never released to single spaces
  const isRule = root.rootKind === "ALL_SHARED_DRIVES" || root.rootKind === "WHOLE_ACCOUNT" || root.rootKind === "MY_DRIVE";
  const canChangeSpaces = canManage && !isRule && root.status === "ACTIVE" && agentConnectionDriveRootIdOf(root) !== null;
  const isRestricted = root.restrictedToAgentSpaces === true;
  return {
    canRevokeRelease,
    canAssign: root.status === "UNASSIGNED" && canManage && viewer.mayManageSystemConnections,
    // a release is taken back (the share at the provider goes with it), never just removed
    canRemove: canManage && !isReleasedToAgent && !hasEnded,
    // a release to the agent comes back by releasing it again (the share at the provider is gone); a rule by its kind
    canAttachAgain: canManage && hasEnded && (isRule || (root.itemId ?? "") !== "") && root.releaseWay !== "RELEASED_TO_AGENT" && (root.releaseWay !== "OWN_IDENTITY" || viewer.mayManageSystemConnections),
    canReleaseToSpace: canChangeSpaces,
    canRestrict: canChangeSpaces && !isRestricted,
    canFollowConnection: canChangeSpaces && isRestricted,
  };
};

/** The way an ended root is attached again (`POST driveRoots`): the way it came, a picked root by default. */
export const agentConnectionDriveRootAttachWayOf = (root: Pick<AgentConnectionDriveRoot, "releaseWay">): "PERSON_ROOT" | "PICKER" | "OWN_IDENTITY" =>
  root.releaseWay === "PICKER" ? "PICKER" : root.releaseWay === "OWN_IDENTITY" ? "OWN_IDENTITY" : "PERSON_ROOT";

/** The numeric id of a release row, `null` for a row without one. */
export const agentConnectionDriveRootReleaseIdOf = (release: Pick<AgentConnectionDriveRootRelease, "id">): number | null => agentConnectionDriveRootIdOf(release);

/** The active releases of one root to agent spaces, oldest first (the releases taken back are the audit). */
export const activeAgentConnectionDriveRootReleasesOf = (root: Pick<AgentConnectionDriveRoot, "id">, releases: readonly AgentConnectionDriveRootRelease[]): AgentConnectionDriveRootRelease[] => {
  const driveRootId = agentConnectionDriveRootIdOf(root);
  if (driveRootId === null) return [];
  return releases.filter((release) => release.agentConnectionDriveRootId === driveRootId && (release.revokedAt ?? null) === null && release.agentSpaceId != null);
};

/** `POST /driveRootReleases/{id}/revoke`: the person who released the root to the space, or the system right. */
export const canRevokeAgentConnectionDriveRootRelease = (release: Pick<AgentConnectionDriveRootRelease, "id" | "grantedByAccountId" | "revokedAt">, viewer: AgentConnectionsViewer): boolean => {
  if ((release.revokedAt ?? null) !== null || agentConnectionDriveRootReleaseIdOf(release) === null) return false;
  const isReleasedByViewer = viewer.accountId !== null && release.grantedByAccountId != null && String(release.grantedByAccountId) === String(viewer.accountId);
  return isReleasedByViewer || viewer.mayManageSystemConnections;
};

/**
 * Which agent spaces use an active root: `connection` = it follows the connection's sharing (every space the
 * connection is shared with), `spaces` = only the spaces of its active releases, `none` = restricted with no space
 * (only the owner's own use is left).
 */
export type AgentConnectionDriveRootSpaceState = "connection" | "spaces" | "none";

export const agentConnectionDriveRootSpaceStateOf = (root: Pick<AgentConnectionDriveRoot, "id" | "restrictedToAgentSpaces">, releases: readonly AgentConnectionDriveRootRelease[]): AgentConnectionDriveRootSpaceState =>
  root.restrictedToAgentSpaces !== true ? "connection" : activeAgentConnectionDriveRootReleasesOf(root, releases).length > 0 ? "spaces" : "none";

/** The spaces a root can still be released to: the viewer's releasable ones it is not released to yet. */
export const releasableAgentSpaceIdsOfDriveRoot = (root: Pick<AgentConnectionDriveRoot, "id">, releases: readonly AgentConnectionDriveRootRelease[], releasableAgentSpaceIds: readonly number[]): number[] => {
  const releasedIds = new Set(activeAgentConnectionDriveRootReleasesOf(root, releases).map((release) => release.agentSpaceId));
  return releasableAgentSpaceIds.filter((agentSpaceId) => !releasedIds.has(agentSpaceId));
};

/** The host's label of an agent space or account by id; `null` when the host supplied none (the screen then names the id). */
export const agentConnectionDriveLabelOf = (labels: readonly AgentConnectionDriveLabel[] | null | undefined, id: number | null | undefined): string | null => {
  if (id == null) return null;
  const label = labels?.find((entry) => Number(entry.id) === Number(id))?.label?.trim() ?? "";
  return label !== "" ? label : null;
};

/**
 * The agent's own drive identities an item of `source` can be released to: connected system connections of the same
 * provider with an address and drive access, never `source` itself. Empty for a system connection (only a person's
 * own connection releases its items, with that person's token).
 */
export const agentConnectionDriveReleaseTargetsOf = <TConnection extends AgentConnectionSummary>(source: AgentConnectionSummary, connections: readonly TConnection[], viewer: AgentConnectionsViewer): TConnection[] => {
  if (source.ownership === "AGENT_OWNED" || !canManageAgentConnection(source, viewer)) return [];
  return connections.filter(
    (connection) =>
      connection.connectionId !== source.connectionId &&
      connection.ownership === "AGENT_OWNED" &&
      connection.provider === source.provider &&
      connection.status === "CONNECTED" &&
      (connection.externalAddress ?? "") !== "" &&
      hasAgentConnectionDriveAccess(connection),
  );
};

/** The FILES levels a team share of released roots may be fixed at, read only first; "as the connection" is the absence of one. */
export const AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS: readonly AgentConnectionLevel[] = ["READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL"];

/** The choice of the release dialog that stands for "as the connection" (the request leaves `filesLevel` out). */
export const AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION = "AS_CONNECTION";

/**
 * The choices of a team share's FILES level under the connection's FILES level: every fixed level below it, then "as
 * the connection" (a level equal to the connection's is stored as the connection, one above is refused). At `OFF` only
 * "as the connection" (the share then works once the connection has FILES). Without the connection's level (an older
 * server) every fixed level is offered and the server decides.
 */
export const agentConnectionDriveTeamShareFilesLevelChoicesUnder = (connectionFilesLevel: string | null | undefined): string[] => {
  if (connectionFilesLevel == null) return [...AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS, AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION];
  const connectionLevel = AGENT_CONNECTION_LEVELS.find((level) => level === connectionFilesLevel) ?? "OFF";
  const fixedLevels = AGENT_CONNECTION_DRIVE_TEAM_SHARE_FILES_LEVELS.filter((level) => agentConnectionLevelRank(level) < agentConnectionLevelRank(connectionLevel));
  return [...fixedLevels, AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION];
};

/**
 * Whether the share of a released root follows the connection: an active release in a space where a release of the
 * connection stands (`effectiveTeamFilesLevel` sent and not `OFF`) whose `teamFilesLevel` is null. False from an older
 * server that sends neither.
 */
export const isAgentConnectionDriveTeamShareAsConnection = (release: Pick<AgentConnectionDriveRootRelease, "teamFilesLevel" | "effectiveTeamFilesLevel" | "revokedAt">): boolean =>
  (release.revokedAt ?? null) === null && (release.teamFilesLevel ?? null) === null && release.effectiveTeamFilesLevel != null && release.effectiveTeamFilesLevel !== "OFF";

/** The levels a place of a connected drive may take, read only first; "as the connection" is the absence of one. */
export const AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS: readonly AgentConnectionDrivePlaceFilesLevel[] = ["READ", "WRITE_WITH_APPROVAL", "SEND_BY_RULE"];

/** The choice of the level control that stands for "as the connection" (the request sends null). */
export const AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT = "INHERIT";

/** The name of a place level in the control (English key, translated in the drive context). */
export const AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_LABEL: Readonly<Record<AgentConnectionDrivePlaceFilesLevel | typeof AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT, string>> = {
  INHERIT: m("As the connection", { context: "agent-connection-drive" }),
  READ: m("Read only", { context: "agent-connection-drive" }),
  WRITE_WITH_APPROVAL: m("Write with consent", { context: "agent-connection-drive" }),
  SEND_BY_RULE: m("Write without consent", { context: "agent-connection-drive" }),
};

/** True for a value the place level control offers as a level. */
export const isAgentConnectionDrivePlaceFilesLevel = (value: string): value is AgentConnectionDrivePlaceFilesLevel => AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS.some((level) => level === value);

/**
 * The place levels the server accepts under the connection's FILES level: never above it (`SEND_BY_RULE` only for a
 * connection at `SEND_BY_RULE`, `WRITE_WITH_APPROVAL` from `WRITE_WITH_APPROVAL` up, `READ` from `READ` up; none at `OFF`).
 */
export const agentConnectionDrivePlaceFilesLevelsUnder = (connectionFilesLevel: string | null | undefined): AgentConnectionDrivePlaceFilesLevel[] => {
  const connectionLevel = AGENT_CONNECTION_LEVELS.find((level) => level === connectionFilesLevel) ?? "OFF";
  return AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVELS.filter((level) => agentConnectionLevelRank(level) <= agentConnectionLevelRank(connectionLevel));
};

/** The value of the level control for one place: its level, or the inherit choice for none. */
export const agentConnectionDrivePlaceFilesLevelChoiceOf = (root: Pick<AgentConnectionDriveRoot, "filesLevel">): string =>
  root.filesLevel != null && isAgentConnectionDrivePlaceFilesLevel(root.filesLevel) ? root.filesLevel : AGENT_CONNECTION_DRIVE_PLACE_FILES_LEVEL_INHERIT;

/**
 * Whether the level of a place can be changed here: an active root of a connection the viewer manages, once the
 * database has the column (`placeFilesLevelsAvailable`).
 */
export const canSetAgentConnectionDrivePlaceFilesLevel = (
  root: Pick<AgentConnectionDriveRoot, "id" | "status">,
  canManage: boolean,
  response: Pick<AgentConnectionDriveRootsResponse, "placeFilesLevelsAvailable"> | null | undefined,
): boolean => canManage && root.status === "ACTIVE" && agentConnectionDriveRootIdOf(root) !== null && response?.placeFilesLevelsAvailable === true;
