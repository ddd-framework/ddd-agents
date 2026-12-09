import { wireElementsOf } from "../wire/admin-wire";
import type { AgentConnectionCapability, AgentConnectionCapabilityLevel, AgentConnectionLevel, AgentConnectionSummary, AgentConnectionVisibility } from "./agent-connections-types";

/*
 * The values and pure rules of connections, without texts or icons: what a host without the screens (its own UI, a
 * worker, a test) needs beside the API. `agent-connection-format` re-exports all of them.
 */

/** The levels by power, exactly `AgentConnectionPermission::LEVELS` (each one includes everything below it). */
export const AGENT_CONNECTION_LEVELS: readonly AgentConnectionLevel[] = ["OFF", "READ", "DRAFT", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"];

export const AGENT_CONNECTION_CAPABILITIES: readonly AgentConnectionCapability[] = ["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT", "MESSAGING"];

/** The position of a level in the order by power; -1 for an unknown one. */
export const agentConnectionLevelRank = (level: AgentConnectionLevel): number => AGENT_CONNECTION_LEVELS.indexOf(level);

/** The capabilities a Google connect can ask for, in the order of the consent screen. */
export const GOOGLE_CONNECT_CAPABILITIES: readonly AgentConnectionCapability[] = ["MAIL", "CALENDAR", "CONTACTS", "FILES"];

/** The quick filters of the list: connected, needs the viewer, paused, disconnected. */
export type AgentConnectionStatusGroup = "connected" | "attention" | "paused" | "disconnected";

export const AGENT_CONNECTION_STATUS_GROUPS: readonly AgentConnectionStatusGroup[] = ["connected", "attention", "paused", "disconnected"];

export const agentConnectionStatusGroupOf = (status: string | null | undefined): AgentConnectionStatusGroup => {
  switch (status) {
    case "CONNECTED":
      return "connected";
    case "PAUSED":
      return "paused";
    case "REVOKED":
      return "disconnected";
    default:
      return "attention";
  }
};

/** The states whose owner must connect again (`AgentConnection::RECONNECT_NEEDED_STATUSES`): expired, or the grant revoked at the provider. */
export const AGENT_CONNECTION_RECONNECT_STATUSES: readonly string[] = ["EXPIRED", "GRANT_REVOKED"];

/** Whether the connection's owner must connect it again before the agent can use it (a reconnect is offered). */
export const needsAgentConnectionReconnect = (status: string | null | undefined): boolean => AGENT_CONNECTION_RECONNECT_STATUSES.includes(status ?? "");

export const isAgentConnectionStatusGroup = (value: string): value is AgentConnectionStatusGroup => AGENT_CONNECTION_STATUS_GROUPS.some((group) => group === value);

export const isAgentConnectionLevel = (value: string): value is AgentConnectionLevel => AGENT_CONNECTION_LEVELS.some((level) => level === value);

export const isAgentConnectionCapability = (value: string): value is AgentConnectionCapability => AGENT_CONNECTION_CAPABILITIES.some((capability) => capability === value);

/**
 * The levels of a connection from the summary's `levels` text (`"MAIL=DRAFT (draft); CALENDAR=READ (read, free/busy)"`);
 * a part with a capability or level this web does not know is left out.
 */
export const parseAgentConnectionLevels = (levels: string | null | undefined): AgentConnectionCapabilityLevel[] =>
  (levels ?? "")
    .split(";")
    .map((part) => /^\s*([A-Z_]+)=([A-Z_]+)/.exec(part))
    .flatMap((match) => {
      if (match === null) return [];
      const capability = match[1] ?? "";
      const level = match[2] ?? "";
      return isAgentConnectionCapability(capability) && isAgentConnectionLevel(level) ? [{ capability, level }] : [];
    });

/** One capability of a connection with the level usable here and its cap (`AgentConnectionCapabilityLevel`). */
export interface AgentConnectionLevelWithCeiling extends AgentConnectionCapabilityLevel {
  /** The cap of the level here: the application's ceilings and the share's ceiling; the level itself when not known. */
  ceiling: AgentConnectionLevel;
}

/**
 * The levels of a connection with their caps: from `capabilityLevels` (since 0.25.0), else from the `levels` text of
 * an older server (each capped at its own level); an entry with a capability or level this web does not know is left out.
 */
export const agentConnectionLevelsWithCeilingsOf = (connection: Pick<AgentConnectionSummary, "levels" | "capabilityLevels"> | null | undefined): AgentConnectionLevelWithCeiling[] => {
  const entries = wireElementsOf(connection?.capabilityLevels);
  if (entries.length === 0) return parseAgentConnectionLevels(connection?.levels).map((entry) => ({ ...entry, ceiling: entry.level }));
  return entries.flatMap((entry) => {
    const capability = entry.capability ?? "";
    const level = entry.level ?? "";
    const ceiling = entry.ceiling ?? level;
    return isAgentConnectionCapability(capability) && isAgentConnectionLevel(level) ? [{ capability, level, ceiling: isAgentConnectionLevel(ceiling) ? ceiling : level }] : [];
  });
};

/** The capabilities for which the connection is the main connection in the agent space (`mainInAgentSpaces`). */
export const agentConnectionMainCapabilitiesIn = (connection: Pick<AgentConnectionSummary, "mainInAgentSpaces"> | null | undefined, agentSpaceId: number): string[] =>
  wireElementsOf(connection?.mainInAgentSpaces)
    .filter((mark) => mark.agentSpaceId === agentSpaceId && typeof mark.capability === "string")
    .map((mark) => mark.capability as string);

export const isAgentConnectionVisibility = (value: string | null | undefined): value is AgentConnectionVisibility => value === "OWNER_ONLY" || value === "AGENT_SPACE";

/** The visibility of a connection as the dialogs start with it: `OWNER_ONLY` for anything unknown. */
export const agentConnectionVisibilityOf = (connection: Pick<AgentConnectionSummary, "visibility"> | null | undefined): AgentConnectionVisibility =>
  isAgentConnectionVisibility(connection?.visibility) ? connection.visibility : "OWNER_ONLY";

/** The provider's name; provider names are brands and stay untranslated. */
export const agentConnectionProviderName = (provider: string | null | undefined): string => {
  switch (provider) {
    case "GOOGLE":
      return "Google";
    case "IMAP":
      return "IMAP/SMTP";
    case "SLACK":
      return "Slack";
    case "FAKE":
      return "Test";
    default:
      return provider ?? "";
  }
};

/** The connection's shown name: its own, else the provider's. */
export const agentConnectionNameOf = (connection: Pick<AgentConnectionSummary, "name" | "provider"> | null | undefined): string => connection?.name || agentConnectionProviderName(connection?.provider);

/** Who looks at the connections: the signed-in account and whether it holds the system right. */
export interface AgentConnectionsViewer {
  accountId: number | string | null;
  mayManageSystemConnections: boolean;
}

/**
 * Whether the viewer may change a connection, as the server decides it (`requireManageableConnection`): the owner of
 * an account's own connection, a holder of the system right for a connection of the agent. The screens only hide what
 * the server would refuse.
 */
export const canManageAgentConnection = (connection: Pick<AgentConnectionSummary, "ownership" | "ownerAccountId">, viewer: AgentConnectionsViewer): boolean =>
  connection.ownership === "AGENT_OWNED"
    ? viewer.mayManageSystemConnections
    : viewer.accountId !== null && connection.ownerAccountId != null && String(connection.ownerAccountId) === String(viewer.accountId);

/** Which connections a panel lists: all the account sees, or only the ones it may change. */
export type AgentConnectionsScope = "all" | "manageable";

export interface AgentConnectionsFilter {
  scope: AgentConnectionsScope;
  /** A status group, `""` = every status. */
  statusGroup: AgentConnectionStatusGroup | "";
  /** Matched against name, account and provider name, case-insensitively. */
  searchTerm: string;
}

/** The connections of a scope (before status and search): the base of the quick filter counts. */
export const agentConnectionsOfScope = <TConnection extends AgentConnectionSummary>(connections: readonly TConnection[], scope: AgentConnectionsScope, viewer: AgentConnectionsViewer): TConnection[] =>
  scope === "manageable" ? connections.filter((connection) => canManageAgentConnection(connection, viewer)) : [...connections];

/** The connections a filter keeps (client side: an account has a handful of connections). */
export const filterAgentConnections = <TConnection extends AgentConnectionSummary>(connections: readonly TConnection[], filter: AgentConnectionsFilter, viewer: AgentConnectionsViewer): TConnection[] => {
  const searchTerm = filter.searchTerm.trim().toLowerCase();
  return agentConnectionsOfScope(connections, filter.scope, viewer).filter((connection) => {
    if (filter.statusGroup !== "" && agentConnectionStatusGroupOf(connection.status) !== filter.statusGroup) return false;
    if (searchTerm === "") return true;
    return [connection.name, connection.externalAddress, agentConnectionProviderName(connection.provider)].some((text) => (text ?? "").toLowerCase().includes(searchTerm));
  });
};

/** How many connections each status group holds. */
export const countAgentConnectionsByStatusGroup = (connections: readonly Pick<AgentConnectionSummary, "status">[]): Record<AgentConnectionStatusGroup, number> => {
  const counts: Record<AgentConnectionStatusGroup, number> = { connected: 0, attention: 0, paused: 0, disconnected: 0 };
  for (const connection of connections) counts[agentConnectionStatusGroupOf(connection.status)] += 1;
  return counts;
};

/** Whether a connection lists the capability FILES at a level above OFF: it can carry drive roots. */
export const hasAgentConnectionDriveAccess = (connection: Pick<AgentConnectionSummary, "levels" | "status"> | null | undefined): boolean =>
  connection != null && connection.status !== "REVOKED" && parseAgentConnectionLevels(connection.levels).some((entry) => entry.capability === "FILES" && entry.level !== "OFF");

/** The connection reads or writes mail (a level above OFF for MAIL): it has signatures (since 0.41.0). */
export const hasAgentConnectionMailAccess = (connection: Pick<AgentConnectionSummary, "levels" | "status"> | null | undefined): boolean =>
  connection != null && connection.status !== "REVOKED" && parseAgentConnectionLevels(connection.levels).some((entry) => entry.capability === "MAIL" && entry.level !== "OFF");

/** The server refused a level whose scopes the provider has not granted (409, `consent_required: CAP at LEVEL`). */
export const isAgentConnectionConsentRequiredMessage = (message: string | null | undefined): boolean => (message ?? "").startsWith("consent_required:");

/** A port of a mail server from a form field: 1 to 5 digits, else `undefined`. */
export const agentConnectionPortOf = (value: string): number | undefined => (/^\d{1,5}$/.test(value.trim()) ? Number(value.trim()) : undefined);
