import { wireElementsOf } from "../../wire/admin-wire";
import type {
  AgentConnectionApproverRule,
  AgentConnectionReadBoundary,
  AgentConnectionReadBoundaryKind,
  AgentConnectionLevel,
  AgentConnectionPermissionCell,
  AgentConnectionPermissionChange,
  AgentConnectionPermissionPlace,
  AgentConnectionPermissionProfile,
  AgentConnectionPermissionRow,
  AgentConnectionPlaceLevel,
  AgentConnectionPurpose,
} from "../agent-connections-types";

/*
 * The values and pure rules of the permission screens (since the permissions release), without texts or icons: the purposes, the place
 * keys, the levels a place may get, the groups of the list, the history's kinds and filters, the read boundary kinds,
 * the comparison's selection, and the address of every view of the page "Connections" (`?profile=`, `?compare=`,
 * `?view=history`, `?view=ceilings`, `?view=presets`, `?view=choice`, the explainer's cell). A host
 * without the screens reads the same rules.
 */

/** What an account can be for, in the order the connect step offers them (`AgentConnection::PURPOSES`). */
export const AGENT_CONNECTION_PURPOSES: readonly AgentConnectionPurpose[] = ["PERSONAL", "AGENT", "TEAM"];

export const isAgentConnectionPurpose = (value: unknown): value is AgentConnectionPurpose => AGENT_CONNECTION_PURPOSES.some((purpose) => purpose === value);

/** Who approves a step another person asked for (`AgentConnection::APPROVER_RULES`). */
export const AGENT_CONNECTION_APPROVER_RULES: readonly AgentConnectionApproverRule[] = ["OWNER", "ASKER"];

export const isAgentConnectionApproverRule = (value: unknown): value is AgentConnectionApproverRule => AGENT_CONNECTION_APPROVER_RULES.some((rule) => rule === value);

/** A release that stores no cap: the space follows the connection's level up and down. */
export const AGENT_CONNECTION_FOLLOWS_CONNECTION = "FOLLOWS_CONNECTION";

/** The place "only me": the owner's own conversations. */
export const AGENT_CONNECTION_OWNER_PLACE_KEY = "owner";

/** The place key of an agent space (`space-<id>`). */
export const agentConnectionPlaceKeyOfAgentSpace = (agentSpaceId: number): `space-${number}` => `space-${agentSpaceId}`;

/** The agent space of a place key; `null` for `owner` and anything that is no place key. */
export const agentSpaceIdOfAgentConnectionPlaceKey = (placeKey: string | null | undefined): number | null => {
  const match = /^space-(\d+)$/.exec(placeKey ?? "");
  return match === null ? null : Number(match[1]);
};

/** Whether a text is a place key: `owner` or `space-<id>`. */
export const isAgentConnectionPlaceKey = (value: string | null | undefined): boolean => value === AGENT_CONNECTION_OWNER_PLACE_KEY || agentSpaceIdOfAgentConnectionPlaceKey(value) !== null;

/** The levels by power, `AgentConnectionPermission::LEVELS`; repeated here so this file needs no other value module. */
const LEVELS_BY_POWER: readonly AgentConnectionLevel[] = ["OFF", "READ", "DRAFT", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"];

/** Whether a wire value is a level this web knows. */
export const isAgentConnectionPermissionLevel = (value: unknown): value is AgentConnectionLevel => LEVELS_BY_POWER.some((level) => level === value);

/** The level of a wire value, `OFF` for anything unknown. */
export const agentConnectionPermissionLevelOf = (value: string | null | undefined): AgentConnectionLevel => (isAgentConnectionPermissionLevel(value) ? value : "OFF");

/** The rank of a level or of "follows the connection" (as high as the connection goes); -1 for anything else. */
export const agentConnectionPlaceLevelRank = (value: string | null | undefined): number =>
  value === AGENT_CONNECTION_FOLLOWS_CONNECTION ? LEVELS_BY_POWER.length - 1 : LEVELS_BY_POWER.indexOf(value as AgentConnectionLevel);

/** The levels up to and including `highest`, lowest first (`OFF` always). */
export const agentConnectionLevelsUpTo = (highest: string | null | undefined): AgentConnectionLevel[] => {
  const highestRank = Math.max(0, LEVELS_BY_POWER.indexOf(agentConnectionPermissionLevelOf(highest)));
  return LEVELS_BY_POWER.slice(0, highestRank + 1);
};

/** What a place gets of a capability as the cell editor starts with it: "follows", the release's own ceiling, or the level. */
export const agentConnectionPlaceLevelOfCell = (cell: AgentConnectionPermissionCell | null | undefined, placeKey: string): AgentConnectionPlaceLevel => {
  if (cell == null) return "OFF";
  if (placeKey !== AGENT_CONNECTION_OWNER_PLACE_KEY && cell.isFollowing === true) return "FOLLOWS_CONNECTION";
  if (placeKey !== AGENT_CONNECTION_OWNER_PLACE_KEY && isAgentConnectionPermissionLevel(cell.releaseCeiling)) return cell.releaseCeiling;
  return agentConnectionPermissionLevelOf(cell.effectiveLevel);
};

/** The places of a profile, in its order. */
export const agentConnectionPlacesOf = (profile: Pick<AgentConnectionPermissionProfile, "places"> | null | undefined): AgentConnectionPermissionPlace[] => wireElementsOf(profile?.places);

/** The capability rows of a profile (without the drive roots with a release of their own). */
export const agentConnectionCapabilityRowsOf = (profile: Pick<AgentConnectionPermissionProfile, "rows"> | null | undefined): AgentConnectionPermissionRow[] =>
  wireElementsOf(profile?.rows).filter((row) => row.driveRootId == null);

/** The drive roots with a release of their own of one capability (sub-rows under FILES). */
export const agentConnectionFolderRowsOf = (profile: Pick<AgentConnectionPermissionProfile, "rows"> | null | undefined, capability: string): AgentConnectionPermissionRow[] =>
  wireElementsOf(profile?.rows).filter((row) => row.driveRootId != null && row.capability === capability);

/** The cell of a row in one place. */
export const agentConnectionCellOf = (row: Pick<AgentConnectionPermissionRow, "cells"> | null | undefined, placeKey: string): AgentConnectionPermissionCell | null =>
  wireElementsOf(row?.cells).find((cell) => cell.placeKey === placeKey) ?? null;

/** The capability row of a profile, `null` when the connection has no such capability. */
export const agentConnectionRowOf = (profile: Pick<AgentConnectionPermissionProfile, "rows"> | null | undefined, capability: string): AgentConnectionPermissionRow | null =>
  agentConnectionCapabilityRowsOf(profile).find((row) => row.capability === capability) ?? null;

/** The agent spaces and capabilities in which the connection is the main one, from its cells. */
export const agentConnectionMainMarksOf = (profile: AgentConnectionPermissionProfile | null | undefined): { capability: string; place: AgentConnectionPermissionPlace }[] => {
  const places = agentConnectionPlacesOf(profile);
  return agentConnectionCapabilityRowsOf(profile).flatMap((row) =>
    wireElementsOf(row.cells)
      .filter((cell) => cell.isMain === true)
      .flatMap((cell) => {
        const place = places.find((candidate) => candidate.placeKey === cell.placeKey);
        return place !== undefined ? [{ capability: row.capability ?? "", place }] : [];
      }),
  );
};

/** The groups of the list of connections: not chosen yet first, then by purpose, then the ones others released to the viewer. */
export type AgentConnectionPermissionGroup = "UNSORTED" | AgentConnectionPurpose | "SHARED_WITH_VIEWER";

export const AGENT_CONNECTION_PERMISSION_GROUPS: readonly AgentConnectionPermissionGroup[] = ["UNSORTED", "AGENT", "PERSONAL", "TEAM", "SHARED_WITH_VIEWER"];

/**
 * The group of a profile: a connection the viewer may not change (someone else's, reaching the viewer through a
 * release) is read-only and stands apart; a connection without a purpose waits for its choice; the others by their
 * purpose (an unknown purpose as personal, the server's default of rows of before).
 */
export const agentConnectionPermissionGroupOf = (profile: Pick<AgentConnectionPermissionProfile, "purpose" | "mayChange">): AgentConnectionPermissionGroup => {
  if (profile.mayChange !== true) return "SHARED_WITH_VIEWER";
  if (profile.purpose == null || profile.purpose === "") return "UNSORTED";
  return isAgentConnectionPurpose(profile.purpose) ? profile.purpose : "PERSONAL";
};

/** The profiles by group, each group in the order of the list (groups without a profile are left out). */
export const groupAgentConnectionPermissionProfiles = <TProfile extends AgentConnectionPermissionProfile>(profiles: readonly TProfile[]): { group: AgentConnectionPermissionGroup; profiles: TProfile[] }[] =>
  AGENT_CONNECTION_PERMISSION_GROUPS.map((group) => ({ group, profiles: profiles.filter((profile) => agentConnectionPermissionGroupOf(profile) === group) })).filter((entry) => entry.profiles.length > 0);

/** The connection was sorted by nobody yet: a row of before, or a prefilled purpose ("not sorted yet"). */
export const isAgentConnectionPurposeUnconfirmed = (profile: Pick<AgentConnectionPermissionProfile, "purpose" | "isPurposeConfirmed">): boolean => profile.purpose != null && profile.isPurposeConfirmed !== true;

/** The kinds of a history entry (`AgentConnectionPermissionChange::KINDS`). */
export const AGENT_CONNECTION_PERMISSION_CHANGE_KINDS = [
  "PURPOSE",
  "PRESET",
  "LEVEL",
  "RELEASE",
  "FOLDER_RELEASE",
  "MAIN_CONNECTION",
  "APPROVER",
  "OWNER_REQUEST_SWITCH",
  "APPLICATION_CEILING",
  "ACCESS",
  "REFUSED",
  "ON_REQUEST",
  "READ_BOUNDARY",
] as const;

export type AgentConnectionPermissionChangeKind = (typeof AGENT_CONNECTION_PERMISSION_CHANGE_KINDS)[number];

/** The kinds a person can revert from the history (`AgentConnectionPermissionChange::REVERTIBLE_KINDS`). */
export const AGENT_CONNECTION_REVERTIBLE_CHANGE_KINDS: readonly AgentConnectionPermissionChangeKind[] = ["PURPOSE", "LEVEL", "RELEASE", "MAIN_CONNECTION", "APPROVER", "OWNER_REQUEST_SWITCH", "READ_BOUNDARY"];

/** The value of a READ_BOUNDARY entry without values: everything the level allows. */
export const AGENT_CONNECTION_READ_BOUNDARY_ALL = "ALL";

/**
 * The boundary kind that narrows what the agent reads of a capability (`AgentConnectionReadBoundary::KIND_BY_CAPABILITY`);
 * a capability without one (MESSAGING) has no read boundary.
 */
export const AGENT_CONNECTION_READ_BOUNDARY_KIND_BY_CAPABILITY: Readonly<Partial<Record<string, AgentConnectionReadBoundaryKind>>> = {
  MAIL: "LABEL",
  CALENDAR: "CALENDAR",
  CONTACTS: "CONTACT_LABEL",
  FILES: "FOLDER",
  CHAT: "CHANNEL",
};

/** The most values one read boundary holds (`AgentConnectionReadBoundary::MAXIMUM_VALUES`). */
export const AGENT_CONNECTION_READ_BOUNDARY_MAXIMUM_VALUES = 25;

/** The boundary kind of a capability, `null` without one. */
export const agentConnectionReadBoundaryKindOf = (capability: string | null | undefined): AgentConnectionReadBoundaryKind | null =>
  AGENT_CONNECTION_READ_BOUNDARY_KIND_BY_CAPABILITY[capability ?? ""] ?? null;

/** The values of a read boundary as plain ids (empty = all). */
export const agentConnectionReadBoundaryValuesOf = (readBoundary: AgentConnectionReadBoundary | null | undefined): string[] =>
  wireElementsOf(readBoundary?.values)
    .map((boundaryValue) => boundaryValue.value ?? "")
    .filter((value) => value !== "");

/** The connections a comparison may hold: at least two, at most four. */
export const AGENT_CONNECTION_COMPARE_MINIMUM = 2;

/** Adds or removes one connection of the comparison's selection, never more than the maximum (the oldest pick stays). */
export const toggleAgentConnectionCompareSelection = (selection: readonly number[], connectionId: number): number[] =>
  selection.includes(connectionId) ? selection.filter((id) => id !== connectionId) : selection.length >= AGENT_CONNECTION_COMPARE_MAXIMUM ? [...selection] : [...selection, connectionId];

/** The comparison can open: two to four connections picked. */
export const isAgentConnectionCompareSelectionComplete = (selection: readonly number[]): boolean => selection.length >= AGENT_CONNECTION_COMPARE_MINIMUM && selection.length <= AGENT_CONNECTION_COMPARE_MAXIMUM;

/** A day `YYYY-MM-DD` of a history filter, `null` for anything else (the server reads the same form). */
export const agentConnectionHistoryDayOf = (value: string | null | undefined): string | null => (value != null && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : null);

/** The day `days` before `today` (`YYYY-MM-DD`, local calendar): the start of a range "the last 30 days". */
export const agentConnectionHistoryDayBefore = (today: Date, days: number): string => {
  const day = new Date(today.getFullYear(), today.getMonth(), today.getDate() - days);
  return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, "0")}-${String(day.getDate()).padStart(2, "0")}`;
};

/** The file name of a history export: `permission-history-<from>-<to>.csv` (`all` for an open end). */
export const agentConnectionHistoryExportFileName = (since: string | null, until: string | null): string => `permission-history-${since ?? "all"}-${until ?? "all"}.csv`;

/** Whether an entry can be reverted (`AgentConnectionPermissionChange::isRevertible()`): a revertible kind, not reverted yet, of a connection. */
export const isAgentConnectionPermissionChangeRevertible = (change: Pick<AgentConnectionPermissionChange, "kind" | "revertedAt" | "agentConnectionId">): boolean =>
  AGENT_CONNECTION_REVERTIBLE_CHANGE_KINDS.some((kind) => kind === change.kind) && (change.revertedAt ?? null) === null && change.agentConnectionId != null;

// ---- the address of the views -------------------------------------------------------------------------------------

/**
 * The search parameters of the permission views of the page "Connections": `profile=<id>` opens a connection's profile
 * (with `capability`, `place` and optionally `needed` the explainer of one cell, the deep link of a refusal; with
 * `cell=edit` the cell's editor instead, for a person who may change it: "View in the admin" of a direct message card);
 * `compare=<id>,<id>` the comparison; `view=history` the history (with `profile=<id>` of one connection);
 * `view=ceilings` the application's ceilings; `view=presets` the starting profiles of the purposes; `view=choice` which
 * connection the agent takes per space (with `space=<id>` that space). `capability` is shared with the levels link
 * (`AGENT_CONNECTION_LEVELS_LINK_PARAMETERS`); that link is read only with its `levels` parameter.
 */
export const AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS = ["profile", "compare", "view", "capability", "place", "needed", "space", "cell"] as const;

/** The value of the link parameter `cell` that opens the cell's editor (the backend's `LINK_CELL_EDITOR`). */
export const AGENT_CONNECTION_CELL_EDITOR_LINK_VALUE = "edit";

/** The cell whose explainer (or, with `opensEditor`, editor) is open: capability, place and, from a refusal, the level the step needed. */
export interface AgentConnectionPermissionsCell {
  capability: string;
  placeKey: string;
  neededLevel: string | null;
  /** True: the link asks for the cell's editor (the explainer where the person may not change the cell). */
  opensEditor?: boolean;
}

/** Which permission view is open in place of the list. */
export type AgentConnectionPermissionsLocation =
  | { view: "profile"; connectionId: number; cell: AgentConnectionPermissionsCell | null }
  | { view: "compare"; connectionIds: number[] }
  | { view: "history"; connectionId: number | null }
  | { view: "ceilings" }
  | { view: "presets" }
  | { view: "choice"; agentSpaceId: number | null };

/** The comparison shows two to four profiles; the address keeps at most four. */
export const AGENT_CONNECTION_COMPARE_MAXIMUM = 4;

const idOf = (value: string | null): number | null => (value !== null && /^\d+$/.test(value) ? Number(value) : null);

/** The view of an address, `null` for the list (no or no valid parameters). */
export const readAgentConnectionPermissionsLocation = (parameters: Pick<URLSearchParams, "get">): AgentConnectionPermissionsLocation | null => {
  const view = parameters.get("view");
  const profileId = idOf(parameters.get("profile"));
  if (view === "history") return { view: "history", connectionId: profileId };
  if (view === "ceilings") return { view: "ceilings" };
  if (view === "presets") return { view: "presets" };
  if (view === "choice") return { view: "choice", agentSpaceId: idOf(parameters.get("space")) };
  const compare = parameters.get("compare");
  if (compare !== null) {
    const connectionIds = [...new Set(compare.split(",").map((part) => idOf(part.trim())).filter((id): id is number => id !== null))].slice(0, AGENT_CONNECTION_COMPARE_MAXIMUM);
    if (connectionIds.length > 0) return { view: "compare", connectionIds };
  }
  if (profileId === null) return null;
  const capability = parameters.get("capability");
  const placeKey = parameters.get("place");
  const needed = parameters.get("needed");
  const cell =
    capability !== null && /^[A-Z_]{1,20}$/.test(capability) && isAgentConnectionPlaceKey(placeKey)
      ? { capability, placeKey: placeKey as string, neededLevel: isAgentConnectionPermissionLevel(needed) ? needed : null, ...(parameters.get("cell") === AGENT_CONNECTION_CELL_EDITOR_LINK_VALUE ? { opensEditor: true } : {}) }
      : null;
  return { view: "profile", connectionId: profileId, cell };
};

/** The parameters of a view, every one of `AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS` named (`null` = remove), for a host's write. */
export const agentConnectionPermissionsParametersOf = (location: AgentConnectionPermissionsLocation | null): Record<(typeof AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS)[number], string | null> => {
  const parameters: Record<(typeof AGENT_CONNECTION_PERMISSIONS_LINK_PARAMETERS)[number], string | null> = { profile: null, compare: null, view: null, capability: null, place: null, needed: null, space: null, cell: null };
  if (location === null) return parameters;
  switch (location.view) {
    case "profile":
      parameters.profile = String(location.connectionId);
      if (location.cell !== null) {
        parameters.capability = location.cell.capability;
        parameters.place = location.cell.placeKey;
        parameters.needed = location.cell.neededLevel;
        parameters.cell = location.cell.opensEditor === true ? AGENT_CONNECTION_CELL_EDITOR_LINK_VALUE : null;
      }
      return parameters;
    case "compare":
      parameters.compare = location.connectionIds.slice(0, AGENT_CONNECTION_COMPARE_MAXIMUM).join(",");
      return parameters;
    case "history":
      parameters.view = "history";
      parameters.profile = location.connectionId !== null ? String(location.connectionId) : null;
      return parameters;
    case "ceilings":
      parameters.view = "ceilings";
      return parameters;
    case "presets":
      parameters.view = "presets";
      return parameters;
    case "choice":
      parameters.view = "choice";
      parameters.space = location.agentSpaceId !== null ? String(location.agentSpaceId) : null;
      return parameters;
  }
};

/** The query string (without `?`) of a view: `profile=12&capability=MAIL&place=space-3&needed=SEND_WITH_APPROVAL`, `compare=1,2`, `view=history`. */
export const buildAgentConnectionPermissionsSearch = (location: AgentConnectionPermissionsLocation): string => {
  const search = new URLSearchParams();
  for (const [name, value] of Object.entries(agentConnectionPermissionsParametersOf(location))) {
    if (value !== null) search.set(name, value);
  }
  return search.toString();
};

/** Whether two views are the same (a host writes the address only on a change). */
export const isSameAgentConnectionPermissionsLocation = (first: AgentConnectionPermissionsLocation | null, second: AgentConnectionPermissionsLocation | null): boolean =>
  (first === null ? "" : buildAgentConnectionPermissionsSearch(first)) === (second === null ? "" : buildAgentConnectionPermissionsSearch(second));
