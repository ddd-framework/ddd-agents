import type { AgentConnectionCapability, AgentConnectionChoiceEntry, AgentConnectionChoiceRow, AgentConnectionLevel, AgentConnectionPermissionProfile, AgentConnectionPermissionRow, AgentConnectionSummary } from "../agent-connections-types";
import { wireElementsOf } from "../../wire/admin-wire";
import { type AgentConnectionPermissionsLocation, isAgentConnectionPermissionLevel, isAgentConnectionPlaceKey } from "../permissions/agent-connection-permissions-values";

/*
 * The pure rules of the account page and the list (connections redesign): the tabs of an account, the
 * address of the page (`<base>/<connectionId>/<tab>`), the notice a refusal link opens, the redirect of the old query
 * links, and the steps a level picker offers per capability. No texts, no React.
 */

/** The tabs of one account page, in their order. Which ones an account has: `agentConnectionAccountTabsOf`. */
export type AgentConnectionAccountTab = "rights" | "channels" | "people" | "folders" | "signature" | "history";

export const AGENT_CONNECTION_ACCOUNT_TABS: readonly AgentConnectionAccountTab[] = ["rights", "channels", "people", "folders", "signature", "history"];

export const isAgentConnectionAccountTab = (value: unknown): value is AgentConnectionAccountTab => typeof value === "string" && (AGENT_CONNECTION_ACCOUNT_TABS as readonly string[]).includes(value);

/** The tabs of the list page: the accounts, "Standard-Accounts" (only while there is a choice), the history of all. */
export type AgentConnectionsListTab = "accounts" | "standard" | "history";

export const AGENT_CONNECTIONS_LIST_TABS: readonly AgentConnectionsListTab[] = ["accounts", "standard", "history"];

export const isAgentConnectionsListTab = (value: unknown): value is AgentConnectionsListTab => typeof value === "string" && (AGENT_CONNECTIONS_LIST_TABS as readonly string[]).includes(value);

/** The list's tab in the address (`?tab=`): `accounts` is the default and not written. */
export const AGENT_CONNECTIONS_LIST_TAB_PARAMETER = "tab";

/**
 * Builds the address of an account page or of a list tab. A host passes its own (route without basePath); the package
 * builds every link with it.
 */
export interface AgentConnectionsHrefs {
  /** `/agent/connections/<id>/<tab>` with the query; `tab` null = the account's first tab. */
  account: (connectionId: number, tab?: AgentConnectionAccountTab | null, query?: Readonly<Record<string, string>> | null) => string;
  /** The list, on one of its tabs. */
  list: (tab?: AgentConnectionsListTab | null) => string;
}

const queryStringOf = (query: Readonly<Record<string, string>> | null | undefined): string => {
  const search = new URLSearchParams();
  for (const [name, value] of Object.entries(query ?? {})) if (value !== "") search.set(name, value);
  const text = search.toString();
  return text === "" ? "" : `?${text}`;
};

/** The default hrefs below a base path (`/agent/connections`): the shape the package's own links have (`AgentConnectionsConfiguration::getConnectionPagePath()`). */
export const buildAgentConnectionsHrefs = (basePath: string): AgentConnectionsHrefs => {
  const base = basePath.replace(/\/+$/, "");
  return {
    account: (connectionId, tab, query) => `${base}/${encodeURIComponent(String(connectionId))}${tab != null && tab !== "rights" ? `/${tab}` : ""}${queryStringOf(query)}`,
    list: (tab) => (tab != null && tab !== "accounts" ? `${base}?${AGENT_CONNECTIONS_LIST_TAB_PARAMETER}=${tab}` : base),
  };
};

/** The tab of a path segment (`[[...tab]]`); an unknown or missing one is `rights`. */
export const agentConnectionAccountTabOf = (segment: string | null | undefined): AgentConnectionAccountTab => (isAgentConnectionAccountTab(segment) ? segment : "rights");

/** Whether the account is the agent's Slack bot (channels and people). */
const isSlackBot = (connection: Pick<AgentConnectionSummary, "provider" | "ownership"> | null | undefined): boolean =>
  (connection?.provider ?? "").toUpperCase() === "SLACK" && connection?.ownership === "AGENT_OWNED";

const capabilitiesOf = (connection: Pick<AgentConnectionSummary, "levels" | "capabilityLevels"> | null | undefined): string[] => {
  const fromData = wireElementsOf(connection?.capabilityLevels).map((entry) => entry.capability ?? "");
  if (fromData.length > 0) return fromData;
  return (connection?.levels ?? "")
    .split(";")
    .map((part) => part.split("=")[0]?.trim() ?? "")
    .filter((capability) => capability !== "");
};

/**
 * Whether the list offers "Standard-Accounts": only while a choice exists, i.e. two connected accounts offer the same
 * capability (a level above OFF). One account per capability leaves nothing to choose.
 */
export const agentConnectionsHaveStandardChoice = (
  connections: readonly Pick<AgentConnectionSummary, "status" | "levels" | "capabilityLevels">[],
): boolean => {
  const accountsPerCapability = new Map<string, number>();
  for (const connection of connections) {
    if (connection.status !== "CONNECTED") continue;
    const fromData = wireElementsOf(connection.capabilityLevels);
    const offered =
      fromData.length > 0
        ? fromData.filter((entry) => (entry.level ?? "OFF") !== "OFF").map((entry) => entry.capability ?? "")
        : capabilitiesOf(connection);
    for (const capability of new Set(offered.filter((value) => value !== ""))) {
      const count = (accountsPerCapability.get(capability) ?? 0) + 1;
      if (count > 1) return true;
      accountsPerCapability.set(capability, count);
    }
  }
  return false;
};

/**
 * The tabs of one account: "Rechte" always; the Slack bot "Kanäle" and "Personen"; an account with files "Ordner"; an
 * account with mail "Signatur"; "Verlauf" always.
 */
export const agentConnectionAccountTabsOf = (connection: Pick<AgentConnectionSummary, "provider" | "ownership" | "levels" | "capabilityLevels"> | null | undefined): AgentConnectionAccountTab[] => {
  const tabs: AgentConnectionAccountTab[] = ["rights"];
  if (isSlackBot(connection)) tabs.push("channels", "people");
  const capabilities = capabilitiesOf(connection);
  const provider = (connection?.provider ?? "").toUpperCase();
  if (provider === "GOOGLE" && capabilities.includes("FILES")) tabs.push("folders");
  if ((provider === "GOOGLE" || provider === "IMAP") && capabilities.includes("MAIL")) tabs.push("signature");
  tabs.push("history");
  return tabs;
};

/** The parameters an account page reads besides its tab: the notice of a refusal link, a preselected cell, a channel, a folder, a reconnect. */
export const AGENT_CONNECTION_ACCOUNT_LINK_PARAMETERS = ["capability", "place", "needed", "cell", "refusal", "channel", "folder", "reconnect"] as const;

/**
 * What a link into the account asks for: the notice "Why may the agent not do this here?" (a refusal id or a capability
 * and place, with the level the step needed), the row to open with the step preselected (`cell=edit`).
 */
export interface AgentConnectionAccountNotice {
  capability: string | null;
  placeKey: string | null;
  neededLevel: AgentConnectionLevel | null;
  /** The id of the REFUSED change the link carries. */
  refusalChangeId: number | null;
  /** The link asks for the row's picker with the step preselected. */
  opensPicker: boolean;
}

const idOf = (value: string | null): number | null => (value !== null && /^\d{1,12}$/.test(value) ? Number(value) : null);

/** The notice of an account address, `null` when the link names nothing. */
export const readAgentConnectionAccountNotice = (parameters: Pick<URLSearchParams, "get">): AgentConnectionAccountNotice | null => {
  const capability = parameters.get("capability");
  const placeKey = parameters.get("place");
  const needed = parameters.get("needed");
  const refusalChangeId = idOf(parameters.get("refusal"));
  const validCapability = capability !== null && /^[A-Z_]{1,20}$/.test(capability) ? capability : null;
  const validPlace = isAgentConnectionPlaceKey(placeKey) ? placeKey : null;
  if (validCapability === null && refusalChangeId === null) return null;
  return {
    capability: validCapability,
    placeKey: validPlace,
    neededLevel: isAgentConnectionPermissionLevel(needed) ? needed : null,
    refusalChangeId,
    opensPicker: parameters.get("cell") === "edit",
  };
};

/** The channel whose drawer the "Kanäle" tab opens (`?channel=`), e.g. "Einstellungen" of the agent's Slack screen. */
export const readAgentConnectionAccountChannel = (parameters: Pick<URLSearchParams, "get">): string | null => {
  const channel = parameters.get("channel");
  return channel !== null && /^[A-Za-z0-9]{1,64}$/.test(channel) ? channel : null;
};

/** The folder whose drawer the "Ordner" tab opens (`?folder=<driveRootId>`). */
export const readAgentConnectionAccountFolder = (parameters: Pick<URLSearchParams, "get">): number | null => idOf(parameters.get("folder"));

/** Where an old query link of the list page leads now. */
export type AgentConnectionsRedirect =
  | { kind: "account"; connectionId: number; tab: AgentConnectionAccountTab; query: Record<string, string> }
  | { kind: "list"; tab: AgentConnectionsListTab };

/**
 * The new address of an old link of the list page (before the redesign), `null` when the address is no old link:
 * `?profile=<id>` (with `capability`, `place`, `needed`, `cell`) → the account's "Rechte" with the notice;
 * `?levels=<id>&capability=&level=` → "Rechte" with the row's picker; `?connection=<id>&driveRoot=<id>` → "Ordner";
 * `?connection=<id>&reconnect=1` → "Rechte" with the reconnect; `?slack=<id>&slackTab=` → "Kanäle" / "Personen";
 * `?view=history[&profile=]` → the history; `?view=choice` → "Standard-Accounts"; `?view=ceilings|presets`,
 * `?compare=` → the list.
 */
export const agentConnectionsRedirectOf = (parameters: Pick<URLSearchParams, "get">): AgentConnectionsRedirect | null => {
  const view = parameters.get("view");
  const profileId = idOf(parameters.get("profile"));
  if (view === "history") return profileId !== null ? { kind: "account", connectionId: profileId, tab: "history", query: {} } : { kind: "list", tab: "history" };
  if (view === "choice") return { kind: "list", tab: "standard" };
  if (view === "ceilings" || view === "presets" || view === "compare" || parameters.get("compare") !== null) return { kind: "list", tab: "accounts" };
  const pick = (names: readonly string[]): Record<string, string> => {
    const query: Record<string, string> = {};
    for (const name of names) {
      const value = parameters.get(name);
      if (value !== null && value !== "") query[name] = value;
    }
    return query;
  };
  if (profileId !== null) return { kind: "account", connectionId: profileId, tab: "rights", query: pick(["capability", "place", "needed", "cell", "refusal"]) };
  const levelsId = idOf(parameters.get("levels"));
  if (levelsId !== null) {
    const capability = parameters.get("capability");
    const level = parameters.get("level");
    const query: Record<string, string> = {};
    if (capability !== null) {
      query.capability = capability;
      query.place = "owner";
      query.cell = "edit";
      if (level !== null) query.needed = level;
    }
    return { kind: "account", connectionId: levelsId, tab: "rights", query };
  }
  const slackId = idOf(parameters.get("slack"));
  if (slackId !== null) {
    const slackTab = parameters.get("slackTab");
    return { kind: "account", connectionId: slackId, tab: slackTab === "accounts" ? "people" : slackTab === "log" ? "history" : "channels", query: {} };
  }
  const connectionId = idOf(parameters.get("connection"));
  if (connectionId !== null) {
    if (parameters.get("reconnect") === "1") return { kind: "account", connectionId, tab: "rights", query: { reconnect: "1" } };
    const driveRootId = idOf(parameters.get("driveRoot"));
    return { kind: "account", connectionId, tab: "folders", query: driveRootId !== null ? { folder: String(driveRootId) } : {} };
  }
  return null;
};

/** The groups of the level picker: off, "the agent only looks", "the agent asks first", "the agent does it alone". */
export type AgentConnectionStepGroup = "off" | "look" | "ask" | "alone";

export const agentConnectionStepGroupOf = (level: string | null | undefined): AgentConnectionStepGroup => {
  switch (level) {
    case "READ":
    case "DRAFT":
      return "look";
    case "WRITE_WITH_APPROVAL":
    case "DELETE_WITH_APPROVAL":
    case "SEND_WITH_APPROVAL":
      return "ask";
    case "SEND_BY_RULE":
      return "alone";
    default:
      return "off";
  }
};

/**
 * The steps of a capability when the server sends none (an older server): one per distinct meaning, lowest first. The
 * server's `capabilitySteps` win (M7).
 */
export const AGENT_CONNECTION_FALLBACK_STEPS: Readonly<Record<AgentConnectionCapability, readonly AgentConnectionLevel[]>> = {
  MAIL: ["OFF", "READ", "DRAFT", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"],
  CALENDAR: ["OFF", "READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"],
  CONTACTS: ["OFF", "READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_BY_RULE"],
  FILES: ["OFF", "READ", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"],
  CHAT: ["OFF", "READ", "SEND_WITH_APPROVAL", "SEND_BY_RULE"],
  MESSAGING: ["OFF", "READ", "SEND_WITH_APPROVAL", "SEND_BY_RULE"],
};

/** The steps a picker offers for one capability: the row's `steps`, else the fallback. */
export const agentConnectionStepsOf = (row: Pick<AgentConnectionPermissionRow, "steps"> | null | undefined, capability: string): AgentConnectionLevel[] => {
  const levels = (row?.steps ?? []).filter(isAgentConnectionPermissionLevel);
  // "Aus" always heads the steps, also when the server lists only the steps above it
  if (levels.length > 0) return levels.includes("OFF") ? levels : ["OFF", ...levels];
  return [...(AGENT_CONNECTION_FALLBACK_STEPS[capability as AgentConnectionCapability] ?? AGENT_CONNECTION_FALLBACK_STEPS.MAIL)];
};

/** The account's capabilities shown on the page, in a fixed order. */
export const AGENT_CONNECTION_CAPABILITY_ORDER: readonly string[] = ["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT", "MESSAGING"];

export const sortAgentConnectionCapabilities = <T extends { capability?: string | null }>(rows: readonly T[]): T[] =>
  [...rows].sort((first, second) => AGENT_CONNECTION_CAPABILITY_ORDER.indexOf(first.capability ?? "") - AGENT_CONNECTION_CAPABILITY_ORDER.indexOf(second.capability ?? ""));

/** An account the agent may not take in a place, with every capability it may not take there for the same reason. */
export interface AgentConnectionNotAllowedGroup {
  entry: AgentConnectionChoiceEntry;
  capabilities: string[];
  /** A personal account: only on its owner's request (else: not shared here). */
  isOwnerRequestOnly: boolean;
}

/**
 * The footnote of the Standard-Accounts table: the accounts that may not, one entry per account and reason with its
 * capabilities in the table's order (an account not shared for Mail, Calendar and Contacts is one entry, not three).
 */
export const agentConnectionNotAllowedGroupsOf = (rows: readonly AgentConnectionChoiceRow[]): AgentConnectionNotAllowedGroup[] => {
  const groups = new Map<string, AgentConnectionNotAllowedGroup>();
  for (const row of sortAgentConnectionCapabilities(rows)) {
    for (const entry of wireElementsOf(row.notAllowedConnections)) {
      const isOwnerRequestOnly = entry.isOwnerRequestOnly === true;
      const key = `${entry.agentConnectionId ?? entry.label ?? ""}|${isOwnerRequestOnly ? "request" : "not-shared"}`;
      const group = groups.get(key) ?? { entry, capabilities: [], isOwnerRequestOnly };
      if (row.capability != null && !group.capabilities.includes(row.capability)) group.capabilities.push(row.capability);
      groups.set(key, group);
    }
  }
  return [...groups.values()];
};

/**
 * The capabilities a team has no standard for and this account is the only one that can do there: the agent takes it
 * first anyway (step 3 of the order, "the only one that can"). In the table's order.
 */
export const agentConnectionOnlyAccountCapabilitiesOf = (rows: readonly AgentConnectionChoiceRow[], connectionId: number): string[] =>
  sortAgentConnectionCapabilities(rows).flatMap((row) => {
    if (row.capability == null || row.mainConnection != null) return [];
    const allowed = wireElementsOf(row.allowedConnections);
    return allowed.length === 1 && allowed[0]?.agentConnectionId === connectionId ? [row.capability] : [];
  });

/** "Whose account": the purpose shown on a tile and in question 1. */
export type AgentConnectionWhose = "AGENT" | "OWN" | "TEAM" | "SHARED_BY_COLLEAGUE" | "OPEN";

/** Whose an account is from the viewer's side (tile head and order: the agent's, own, team, shared, then open). */
export const agentConnectionWhoseOf = (profile: Pick<AgentConnectionPermissionProfile, "purpose" | "isPurposeConfirmed" | "isViewerOwner" | "mayChange" | "ownership"> | null | undefined, connection?: Pick<AgentConnectionSummary, "ownership"> | null): AgentConnectionWhose => {
  if (profile == null) return connection?.ownership === "AGENT_OWNED" ? "AGENT" : "OWN";
  if (profile.purpose == null || profile.isPurposeConfirmed === false) return "OPEN";
  if (profile.purpose === "AGENT") return "AGENT";
  if (profile.purpose === "TEAM") return "TEAM";
  if (profile.isViewerOwner === false && profile.mayChange !== true) return "SHARED_BY_COLLEAGUE";
  return "OWN";
};

const WHOSE_ORDER: readonly AgentConnectionWhose[] = ["AGENT", "OWN", "TEAM", "SHARED_BY_COLLEAGUE", "OPEN"];

export const agentConnectionWhoseRank = (whose: AgentConnectionWhose): number => WHOSE_ORDER.indexOf(whose);

/** The purpose an old account is suggested to be: the agent's own = AGENT, an account with an owner = PERSONAL. */
export const suggestedAgentConnectionPurposeOf = (profile: Pick<AgentConnectionPermissionProfile, "ownership" | "purpose">): "PERSONAL" | "AGENT" | "TEAM" => {
  const purpose = profile.purpose;
  if (purpose === "PERSONAL") return "PERSONAL";
  if (purpose === "AGENT") return "AGENT";
  if (purpose === "TEAM") return "TEAM";
  return profile.ownership === "AGENT_OWNED" ? "AGENT" : "PERSONAL";
};

/** The accounts whose purpose waits for a confirmation (connected before purposes existed). */
export const agentConnectionsToConfirmOf = <TProfile extends Pick<AgentConnectionPermissionProfile, "purpose" | "isPurposeConfirmed" | "mayChange" | "status">>(profiles: readonly TProfile[]): TProfile[] =>
  profiles.filter((profile) => profile.mayChange === true && profile.isPurposeConfirmed !== true && profile.status !== "REVOKED" && profile.status !== "IN_PROGRESS");

/**
 * The address of a permission view a reused part asks for (the "Why?" of the history, the history of one account, the
 * choice table): the account page or the list tab that holds it now. `null` = the list.
 */
export const agentConnectionHrefOfPermissionsLocation = (location: AgentConnectionPermissionsLocation | null, hrefs: AgentConnectionsHrefs): string => {
  if (location === null) return hrefs.list();
  switch (location.view) {
    case "profile": {
      const cell = location.cell;
      const query: Record<string, string> = {};
      if (cell !== null) {
        query.capability = cell.capability;
        query.place = cell.placeKey;
        if (cell.neededLevel != null) query.needed = cell.neededLevel;
      }
      return hrefs.account(location.connectionId, "rights", query);
    }
    case "history":
      return location.connectionId !== null ? hrefs.account(location.connectionId, "history") : hrefs.list("history");
    case "choice":
      return hrefs.list("standard");
    default:
      return hrefs.list();
  }
};
