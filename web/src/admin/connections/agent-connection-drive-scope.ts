import { wireElementsOf } from "../wire/admin-wire";
import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { parseAgentConnectionLevels } from "./agent-connection-format";
import type {
  AgentConnectionDriveItemsSearchArg,
  AgentConnectionDriveRoot,
  AgentConnectionDriveRootRuleKind,
  AgentConnectionDriveRootRuleResolution,
  AgentConnectionDriveRootsResponse,
  AgentConnectionLevel,
  AgentConnectionSummary,
  AgentConnectionVisibility,
} from "./agent-connections-types";

/**
 * What the agent may see of a drive connection (the dialog "What may the agent see?") and the extended search of the
 * picker, pure. The one typed place of both server capabilities: the rule kinds a root may be added as
 * (`supportedRootKinds` of every drive answer) and the filters the item search applies (`supportedSearchFilters`). A
 * capability the server does not list is shown off ("comes soon") and never sent.
 */

// ---- rule roots ----------------------------------------------------------------------------------------------------

/** The rule kinds, in the order the dialog offers them (`AdminAgentConnectionDriveRootPostRequestDto::RULE_ROOT_KINDS`). */
export const AGENT_CONNECTION_DRIVE_RULE_KINDS: readonly AgentConnectionDriveRootRuleKind[] = ["ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "MY_DRIVE"];

export const isAgentConnectionDriveRuleKind = (value: string | null | undefined): value is AgentConnectionDriveRootRuleKind => AGENT_CONNECTION_DRIVE_RULE_KINDS.some((kind) => kind === value);

/** Whether a root is a rule (no item) rather than one folder, shared drive or file. */
export const isAgentConnectionDriveRuleRoot = (root: Pick<AgentConnectionDriveRoot, "rootKind">): boolean => isAgentConnectionDriveRuleKind(root.rootKind);

/** The name of a rule root (the server's `itemName` of a rule is the same key). */
export const AGENT_CONNECTION_DRIVE_RULE_LABEL: Readonly<Record<AgentConnectionDriveRootRuleKind, string>> = {
  ALL_SHARED_DRIVES: m("All shared drives", {
    context: "agent-connection-drive",
  }),
  WHOLE_ACCOUNT: m("Whole account", { context: "agent-connection-drive" }),
  MY_DRIVE: m("My Drive", { context: "agent-connection-drive" }),
};

/**
 * The name of a rule root with the account it belongs to: "My Drive" alone says nothing about whose drive it is, so the
 * screens show it as "My Drive · <account>" (`account` = the connection's address; left out when unknown).
 */
export const AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL = m("%name% · %account%", { context: "agent-connection-drive" });

/** The spaces a share may keep the whole My Drive in (`myDriveRootShareableAgentSpaceIds` of the drive answer); absent = none. */
export const myDriveRootShareableAgentSpaceIdsOf = (response: Pick<AgentConnectionDriveRootsResponse, "myDriveRootShareableAgentSpaceIds"> | null | undefined): number[] =>
  (response?.myDriveRootShareableAgentSpaceIds ?? []).map(Number).filter((agentSpaceId) => Number.isFinite(agentSpaceId));

/** The rule kinds a drive answer says the connection supports; absent = none. */
export const supportedAgentConnectionDriveRuleKindsOf = (response: Pick<AgentConnectionDriveRootsResponse, "supportedRootKinds"> | null | undefined): AgentConnectionDriveRootRuleKind[] =>
  AGENT_CONNECTION_DRIVE_RULE_KINDS.filter((kind) => (response?.supportedRootKinds ?? []).includes(kind));

/** What an active rule root covers now (`driveRootRuleResolutions` of the drive answer), `null` without an answer for it. */
export const agentConnectionDriveRuleResolutionOf = (
  response: Pick<AgentConnectionDriveRootsResponse, "driveRootRuleResolutions"> | null | undefined,
  root: Pick<AgentConnectionDriveRoot, "id">,
): AgentConnectionDriveRootRuleResolution | null => {
  const driveRootId = typeof root.id === "string" ? Number(root.id) : root.id;
  return wireElementsOf(response?.driveRootRuleResolutions).find((resolution) => Number(resolution.agentConnectionDriveRootId) === driveRootId) ?? null;
};

/** The active rule root of a kind, `null` without one (one active rule per kind and connection). */
export const findActiveAgentConnectionDriveRuleRoot = <TRoot extends Pick<AgentConnectionDriveRoot, "rootKind" | "status">>(
  roots: readonly TRoot[],
  kind: AgentConnectionDriveRootRuleKind,
): TRoot | null => roots.find((root) => root.rootKind === kind && root.status === "ACTIVE") ?? null;

// ---- the dialog "What may the agent see?" -------------------------------------------------------------------------

/** The choices of the dialog: certain areas (picked next), a rule, or nothing now. */
export type AgentConnectionDriveScopeChoice = "AREAS" | AgentConnectionDriveRootRuleKind | "LATER";

export const AGENT_CONNECTION_DRIVE_SCOPE_CHOICES: readonly AgentConnectionDriveScopeChoice[] = ["AREAS", "MY_DRIVE", "ALL_SHARED_DRIVES", "WHOLE_ACCOUNT", "LATER"];

/** The levels of the capability Files the dialog offers, lowest first (`AgentConnectionPermission::LEVELS` of a drive). */
export const AGENT_CONNECTION_DRIVE_FILES_LEVELS: readonly AgentConnectionLevel[] = ["OFF", "READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL"];

/** The choice the dialog opens with: the active rule (the whole account first, then My Drive), else certain areas (the default). */
export const agentConnectionDriveScopeChoiceOf = (roots: readonly Pick<AgentConnectionDriveRoot, "rootKind" | "status">[]): AgentConnectionDriveScopeChoice =>
  findActiveAgentConnectionDriveRuleRoot(roots, "WHOLE_ACCOUNT") !== null
    ? "WHOLE_ACCOUNT"
    : findActiveAgentConnectionDriveRuleRoot(roots, "MY_DRIVE") !== null
      ? "MY_DRIVE"
      : findActiveAgentConnectionDriveRuleRoot(roots, "ALL_SHARED_DRIVES") !== null
        ? "ALL_SHARED_DRIVES"
        : "AREAS";

/**
 * Why a choice cannot be taken, `null` when it can: `comingSoon` = the server does not support the rule kind for this
 * connection yet; `onlyMe` = the whole account only while the connection is visible to its owner alone (never a
 * system connection of the agent); the same for My Drive unless the application allows it for the share
 * (`isMyDriveShareable`).
 */
export type AgentConnectionDriveScopeBlocker = "comingSoon" | "onlyMe";

export const agentConnectionDriveScopeBlockerOf = (
  choice: AgentConnectionDriveScopeChoice,
  facts: {
    supportedRuleKinds: readonly AgentConnectionDriveRootRuleKind[];
    visibility: AgentConnectionVisibility;
    isAgentOwned: boolean;
    /** The application lets a share of this connection keep the whole My Drive (`myDriveRootShareableAgentSpaceIds`). */
    isMyDriveShareable?: boolean;
  },
): AgentConnectionDriveScopeBlocker | null => {
  if (choice === "AREAS" || choice === "LATER") return null;
  if (!facts.supportedRuleKinds.includes(choice)) return "comingSoon";
  const isShared = facts.isAgentOwned || facts.visibility !== "OWNER_ONLY";
  if (choice === "WHOLE_ACCOUNT" && isShared) return "onlyMe";
  if (choice === "MY_DRIVE" && isShared && facts.isMyDriveShareable !== true) return "onlyMe";
  return null;
};

/**
 * Whether a share may keep the whole My Drive as a root, as the server decides it: EVERY space the whole connection is
 * shared with (`connectionAgentSpaceIds` of the drive answer) and, for a person's connection, the space the dialog shares
 * with is one the application allows it for. A system connection with no listed space, or a person's connection without
 * a target, is not shareable.
 */
export const isAgentConnectionMyDriveShareable = (facts: {
  shareableAgentSpaceIds: readonly number[];
  sharedAgentSpaceId: number | null;
  isAgentOwned: boolean;
  /** The spaces the whole connection is shared with now (`connectionAgentSpaceIds`); absent = none. */
  connectionAgentSpaceIds?: readonly number[] | null;
}): boolean => {
  const requiredAgentSpaceIds = new Set((facts.connectionAgentSpaceIds ?? []).map(Number));
  if (!facts.isAgentOwned) {
    if (facts.sharedAgentSpaceId === null) return false;
    requiredAgentSpaceIds.add(facts.sharedAgentSpaceId);
  }
  return requiredAgentSpaceIds.size > 0 && [...requiredAgentSpaceIds].every((agentSpaceId) => facts.shareableAgentSpaceIds.includes(agentSpaceId));
};

/** What saving the dialog does, in this order (removals, visibility, level, rule, picker); a step is left out when nothing changes. */
export interface AgentConnectionDriveScopePlan {
  /** `POST settings` with the new visibility. */
  visibility: AgentConnectionVisibility | null;
  /** `POST level` (or the provider's consent, when the grant does not cover it) for Files. */
  filesLevel: AgentConnectionLevel | null;
  /**
   * `POST driveRoots/remove` with these rule kinds, first of all: the active rules the choice ends (certain areas end
   * every rule; a rule ends the other rules: everything ends My Drive and all shared drives, each of those ends
   * everything)
   */
  removeRuleKinds: AgentConnectionDriveRootRuleKind[];
  /** `POST driveRoots` with this rule kind and no item (`releaseWay` as the connection's own roots). */
  ruleKind: AgentConnectionDriveRootRuleKind | null;
  /** Open the picker of "Drives and folders" afterwards. */
  pickAreas: boolean;
}

export const planAgentConnectionDriveScope = (input: {
  choice: AgentConnectionDriveScopeChoice;
  visibility: AgentConnectionVisibility;
  savedVisibility: AgentConnectionVisibility;
  filesLevel: AgentConnectionLevel;
  savedFilesLevel: AgentConnectionLevel;
  roots: readonly Pick<AgentConnectionDriveRoot, "rootKind" | "status">[];
}): AgentConnectionDriveScopePlan => ({
  removeRuleKinds: input.choice === "LATER" ? [] : AGENT_CONNECTION_DRIVE_RULE_KINDS.filter((kind) => kind !== input.choice && findActiveAgentConnectionDriveRuleRoot(input.roots, kind) !== null),
  visibility: input.visibility !== input.savedVisibility ? input.visibility : null,
  filesLevel: input.filesLevel !== input.savedFilesLevel ? input.filesLevel : null,
  ruleKind: isAgentConnectionDriveRuleKind(input.choice) && findActiveAgentConnectionDriveRuleRoot(input.roots, input.choice) === null ? input.choice : null,
  pickAreas: input.choice === "AREAS" && input.filesLevel !== "OFF",
});

/** Whether the dialog opens by itself after a connect: a new connection of a drive provider that lists Files. */
export const isAgentConnectionDriveScopeAsked = (connection: Pick<AgentConnectionSummary, "levels" | "status"> | null | undefined): boolean =>
  connection != null && connection.status !== "REVOKED" && parseAgentConnectionLevels(connection.levels).some((entry) => entry.capability === "FILES");

/** The saved level of Files of a connection; OFF when it lists none. */
export const agentConnectionFilesLevelOf = (connection: Pick<AgentConnectionSummary, "levels"> | null | undefined): AgentConnectionLevel =>
  parseAgentConnectionLevels(connection?.levels).find((entry) => entry.capability === "FILES")?.level ?? "OFF";

// ---- the extended search of the picker ----------------------------------------------------------------------------

/** The filters of the item search (`AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTERS`). */
export type AgentConnectionDriveSearchFilterName = "modifiedFrom" | "modifiedTo" | "createdFrom" | "createdTo" | "types" | "minSizeBytes" | "maxSizeBytes" | "inFolderId";

export const AGENT_CONNECTION_DRIVE_SEARCH_FILTER_NAMES: readonly AgentConnectionDriveSearchFilterName[] = [
  "modifiedFrom",
  "modifiedTo",
  "createdFrom",
  "createdTo",
  "types",
  "minSizeBytes",
  "maxSizeBytes",
  "inFolderId",
];

/** The kinds `types` names (`AdminAgentConnectionDriveItemsSearchGetRequestDto::TYPES`). */
export type AgentConnectionDriveSearchType = "FOLDER" | "SHARED_DRIVE" | "PDF" | "DOCUMENT" | "SPREADSHEET" | "PRESENTATION" | "IMAGE" | "TEXT" | "GOOGLE_DOC" | "GOOGLE_SHEET" | "GOOGLE_SLIDES";

export const AGENT_CONNECTION_DRIVE_SEARCH_TYPES: readonly AgentConnectionDriveSearchType[] = [
  "FOLDER",
  "SHARED_DRIVE",
  "PDF",
  "DOCUMENT",
  "SPREADSHEET",
  "PRESENTATION",
  "IMAGE",
  "TEXT",
  "GOOGLE_DOC",
  "GOOGLE_SHEET",
  "GOOGLE_SLIDES",
];

/** The kinds the picker offers: only folders and shared drives become roots there. */
export const AGENT_CONNECTION_DRIVE_PICKER_SEARCH_TYPES: readonly AgentConnectionDriveSearchType[] = ["FOLDER", "SHARED_DRIVE"];

export const AGENT_CONNECTION_DRIVE_SEARCH_TYPE_LABEL: Readonly<Record<AgentConnectionDriveSearchType, string>> = {
  FOLDER: m("Folder", { context: "agent-connection-drive" }),
  SHARED_DRIVE: m("Shared drive", { context: "agent-connection-drive" }),
  PDF: m("PDF", { context: "agent-connection-drive-type" }),
  DOCUMENT: m("Text document", { context: "agent-connection-drive-type" }),
  SPREADSHEET: m("Spreadsheet", { context: "agent-connection-drive-type" }),
  PRESENTATION: m("Presentation", { context: "agent-connection-drive-type" }),
  IMAGE: m("Image", { context: "agent-connection-drive-type" }),
  TEXT: m("Plain text", { context: "agent-connection-drive-type" }),
  GOOGLE_DOC: m("Google Doc", { context: "agent-connection-drive-type" }),
  GOOGLE_SHEET: m("Google Sheet", { context: "agent-connection-drive-type" }),
  GOOGLE_SLIDES: m("Google Slides", { context: "agent-connection-drive-type" }),
};

/** The filter values as the controls hold them: days `YYYY-MM-DD`, sizes in megabytes as typed, `""` = not set. */
export interface AgentConnectionDriveSearchFilters {
  modifiedFrom: string;
  modifiedTo: string;
  createdFrom: string;
  createdTo: string;
  types: readonly AgentConnectionDriveSearchType[];
  minSizeMegabytes: string;
  maxSizeMegabytes: string;
  /** The folder or shared drive the search stays below, `null` = everywhere. */
  inFolderId: string | null;
}

export const EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS: AgentConnectionDriveSearchFilters = {
  modifiedFrom: "",
  modifiedTo: "",
  createdFrom: "",
  createdTo: "",
  types: [],
  minSizeMegabytes: "",
  maxSizeMegabytes: "",
  inFolderId: null,
};

/** The groups of controls; each is on when the server applies at least one of its filters. */
export type AgentConnectionDriveSearchFilterField = "modified" | "created" | "types" | "size" | "location";

const FILTERS_OF_FIELD: Readonly<Record<AgentConnectionDriveSearchFilterField, readonly AgentConnectionDriveSearchFilterName[]>> = {
  modified: ["modifiedFrom", "modifiedTo"],
  created: ["createdFrom", "createdTo"],
  types: ["types"],
  size: ["minSizeBytes", "maxSizeBytes"],
  location: ["inFolderId"],
};

export const AGENT_CONNECTION_DRIVE_SEARCH_FILTER_FIELDS: readonly AgentConnectionDriveSearchFilterField[] = ["modified", "created", "types", "size", "location"];

/** The filters a drive answer says the search applies; absent = none. */
export const supportedAgentConnectionDriveSearchFiltersOf = (response: Pick<AgentConnectionDriveRootsResponse, "supportedSearchFilters"> | null | undefined): AgentConnectionDriveSearchFilterName[] =>
  AGENT_CONNECTION_DRIVE_SEARCH_FILTER_NAMES.filter((name) => (response?.supportedSearchFilters ?? []).includes(name));

/** The controls of the picker's search: its items are folders and shared drives, which have no size. */
export const AGENT_CONNECTION_DRIVE_PICKER_SEARCH_FILTER_FIELDS: readonly AgentConnectionDriveSearchFilterField[] = ["modified", "created", "types", "location"];

/**
 * Whether the search leaves shared drives out (`AgentConnectionDriveSearchFilters::allowsSharedDrives()`): a day range, a
 * place or a size, since the provider answers neither dates nor a parent folder for a shared drive.
 */
export const isAgentConnectionDriveSearchLeavingSharedDrivesOut = (args: Pick<AgentConnectionDriveItemsSearchArg, AgentConnectionDriveSearchFilterName>): boolean =>
  args.modifiedFrom != null || args.modifiedTo != null || args.createdFrom != null || args.createdTo != null || args.inFolderId != null || args.minSizeBytes != null || args.maxSizeBytes != null;

export const isAgentConnectionDriveSearchFilterFieldSupported = (field: AgentConnectionDriveSearchFilterField, supported: readonly AgentConnectionDriveSearchFilterName[]): boolean =>
  FILTERS_OF_FIELD[field].some((name) => supported.includes(name));

const BYTES_PER_MEGABYTE = 1024 * 1024;

/** Megabytes as typed (a comma counts as the decimal point) in bytes, `null` for nothing or no number of zero or more. */
export const agentConnectionDriveSizeBytesOf = (megabytes: string): number | null => {
  const text = megabytes.trim().replace(",", ".");
  if (text === "" || !/^\d+(\.\d+)?$/.test(text)) return null;
  return Math.round(Number(text) * BYTES_PER_MEGABYTE);
};

const DAY = /^\d{4}-\d{2}-\d{2}$/;
const dayOrNull = (value: string): string | null => (DAY.test(value) ? value : null);

/**
 * The request fields of the filters: only the ones the server applies and that hold a value (the route refuses the
 * others); the kinds as the given list in their fixed order.
 */
export const agentConnectionDriveSearchFilterArgsOf = (
  filters: AgentConnectionDriveSearchFilters,
  supported: readonly AgentConnectionDriveSearchFilterName[],
): Pick<AgentConnectionDriveItemsSearchArg, AgentConnectionDriveSearchFilterName> => {
  const values: Record<AgentConnectionDriveSearchFilterName, string | number | readonly string[] | null> = {
    modifiedFrom: dayOrNull(filters.modifiedFrom),
    modifiedTo: dayOrNull(filters.modifiedTo),
    createdFrom: dayOrNull(filters.createdFrom),
    createdTo: dayOrNull(filters.createdTo),
    types: filters.types.length > 0 ? AGENT_CONNECTION_DRIVE_SEARCH_TYPES.filter((type) => filters.types.includes(type)) : null,
    minSizeBytes: agentConnectionDriveSizeBytesOf(filters.minSizeMegabytes),
    maxSizeBytes: agentConnectionDriveSizeBytesOf(filters.maxSizeMegabytes),
    inFolderId: filters.inFolderId !== null && filters.inFolderId !== "" ? filters.inFolderId : null,
  };
  const args: Pick<AgentConnectionDriveItemsSearchArg, AgentConnectionDriveSearchFilterName> = {};
  for (const name of AGENT_CONNECTION_DRIVE_SEARCH_FILTER_NAMES) {
    const value = values[name];
    if (value === null || !supported.includes(name)) continue;
    Object.assign(args, { [name]: value });
  }
  return args;
};

/** How many groups of controls hold a value the search sends. */
export const countActiveAgentConnectionDriveSearchFilters = (filters: AgentConnectionDriveSearchFilters, supported: readonly AgentConnectionDriveSearchFilterName[]): number => {
  const args = agentConnectionDriveSearchFilterArgsOf(filters, supported);
  return AGENT_CONNECTION_DRIVE_SEARCH_FILTER_FIELDS.filter((field) => FILTERS_OF_FIELD[field].some((name) => args[name] != null)).length;
};

/** A range whose start lies after its end (days compare as text; sizes as numbers): the control says so, the search still runs. */
export const isAgentConnectionDriveSearchRangeReversed = (from: string, to: string, kind: "day" | "size"): boolean => {
  if (kind === "day") return dayOrNull(from) !== null && dayOrNull(to) !== null && from > to;
  const fromBytes = agentConnectionDriveSizeBytesOf(from);
  const toBytes = agentConnectionDriveSizeBytesOf(to);
  return fromBytes !== null && toBytes !== null && fromBytes > toBytes;
};
