import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { CircleAlert, CircleCheck, CircleMinus, CirclePause, Clock, Loader } from "lucide-react";
import type { AgentConnectionCapability, AgentConnectionCapabilityLevel, AgentConnectionLevel, AgentConnectionSummary, AgentConnectionVisibility } from "./agent-connections-types";

/** The levels by power, exactly `AgentConnectionPermission::LEVELS` (each one includes everything below it). */
export const AGENT_CONNECTION_LEVELS: readonly AgentConnectionLevel[] = ["OFF", "READ", "DRAFT", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"];

export const AGENT_CONNECTION_CAPABILITIES: readonly AgentConnectionCapability[] = ["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT", "MESSAGING"];

/** Translation context of the level names. */
export const AGENT_CONNECTION_LEVEL_CONTEXT = "agent-connection-level";

/** Translation context of the capability names. */
export const AGENT_CONNECTION_CAPABILITY_CONTEXT = "agent-connection-capability";

/** Translation context of the level explanations; they name the agent as `%agentName%`. */
export const AGENT_CONNECTION_LEVEL_HELP_CONTEXT = "agent-connection-level-help";

/** What the agent may do with one capability, as a short name (English key, translated with its context). */
export const AGENT_CONNECTION_LEVEL_LABEL: Readonly<Record<AgentConnectionLevel, string>> = {
  OFF: m("Off", { context: "agent-connection-level" }),
  READ: m("Read", { context: "agent-connection-level" }),
  DRAFT: m("Drafts", { context: "agent-connection-level" }),
  WRITE_WITH_APPROVAL: m("Change with approval", { context: "agent-connection-level" }),
  DELETE_WITH_APPROVAL: m("Delete with approval", { context: "agent-connection-level" }),
  SEND_WITH_APPROVAL: m("Send with approval", { context: "agent-connection-level" }),
  SEND_BY_RULE: m("On its own", { context: "agent-connection-level" }),
};

/** The capability's name (English key, translated with its context). */
export const AGENT_CONNECTION_CAPABILITY_LABEL: Readonly<Record<AgentConnectionCapability, string>> = {
  MAIL: m("Mail", { context: "agent-connection-capability" }),
  CALENDAR: m("Calendar", { context: "agent-connection-capability" }),
  CONTACTS: m("Contacts", { context: "agent-connection-capability" }),
  FILES: m("Files", { context: "agent-connection-capability" }),
  CHAT: m("Chat", { context: "agent-connection-capability" }),
  MESSAGING: m("Messaging", { context: "agent-connection-capability" }),
};

/** What a level allows, one line under the level choice (English key, `%agentName%` = the agent's name). */
export const AGENT_CONNECTION_LEVEL_HELP: Readonly<Record<AgentConnectionLevel, string>> = {
  OFF: m("%agentName% does not use it.", { context: "agent-connection-level-help" }),
  READ: m("%agentName% reads, searches and lists. Nothing changes.", { context: "agent-connection-level-help" }),
  DRAFT: m("Also drafts that reach nobody.", { context: "agent-connection-level-help" }),
  WRITE_WITH_APPROVAL: m("Also creates and changes, each after your yes.", { context: "agent-connection-level-help" }),
  DELETE_WITH_APPROVAL: m("Also deletes, each after your yes.", { context: "agent-connection-level-help" }),
  SEND_WITH_APPROVAL: m("Also sends to people, each after your yes to the exact text.", { context: "agent-connection-level-help" }),
  SEND_BY_RULE: m("Sends without asking where a rule allows it, otherwise %agentName% asks.", { context: "agent-connection-level-help" }),
};

/** The level's text colour on a chip: read plain, "with approval" in the warning tone, "on its own" in the brand tone. */
export const agentConnectionLevelToneClass = (level: AgentConnectionLevel): string => {
  switch (level) {
    case "OFF":
      return "text-muted-foreground";
    case "READ":
      return "text-foreground";
    case "SEND_BY_RULE":
      return "text-brand-emphasis";
    default:
      return "text-warning";
  }
};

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

export const isAgentConnectionStatusGroup = (value: string): value is AgentConnectionStatusGroup => AGENT_CONNECTION_STATUS_GROUPS.some((group) => group === value);

export const AGENT_CONNECTION_STATUS_GROUP_LABEL: Readonly<Record<AgentConnectionStatusGroup, string>> = {
  connected: m("Connected", { context: "agent-connection-status" }),
  attention: m("Needs you", { context: "agent-connection-status-group" }),
  paused: m("Paused", { context: "agent-connection-status" }),
  disconnected: m("Disconnected", { context: "agent-connection-status" }),
};

/** The translation context of a status group's label (`AGENT_CONNECTION_STATUS_GROUP_LABEL`). */
export const agentConnectionStatusGroupContextOf = (group: AgentConnectionStatusGroup): string => (group === "attention" ? "agent-connection-status-group" : "agent-connection-status");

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

export const isAgentConnectionVisibility = (value: string | null | undefined): value is AgentConnectionVisibility => value === "OWNER_ONLY" || value === "AGENT_SPACE";

/** The visibility of a connection as the dialogs start with it: `OWNER_ONLY` for anything unknown. */
export const agentConnectionVisibilityOf = (connection: Pick<AgentConnectionSummary, "visibility"> | null | undefined): AgentConnectionVisibility =>
  isAgentConnectionVisibility(connection?.visibility) ? connection.visibility : "OWNER_ONLY";

/** The translation context of the visibility names. */
export const AGENT_CONNECTION_VISIBILITY_CONTEXT = "agent-connection-visibility";

/** The name of the visibility `OWNER_ONLY`; the name of `AGENT_SPACE` is the host's (`AgentConnectionsTexts.sharedVisibilityLabel`). */
export const AGENT_CONNECTION_OWNER_ONLY_LABEL = m("Just for me", { context: "agent-connection-visibility" });

/** The status of a connection (`AgentConnection::STATUS_*`); an unknown value shows as a neutral badge. */
export const AGENT_CONNECTION_STATUS = defineStatusMap<string>(
  {
    IN_PROGRESS: { label: m("Connecting", { context: "agent-connection-status" }), tone: "warning", icon: Loader },
    CONNECTED: { label: m("Connected", { context: "agent-connection-status" }), tone: "success", icon: CircleCheck },
    EXPIRED: { label: m("Expired", { context: "agent-connection-status" }), tone: "warning", icon: Clock },
    PAUSED: { label: m("Paused", { context: "agent-connection-status" }), tone: "neutral", icon: CirclePause },
    REVOKED: { label: m("Disconnected", { context: "agent-connection-status" }), tone: "neutral", icon: CircleMinus },
    ERROR: { label: m("Error", { context: "agent-connection-status" }), tone: "danger", icon: CircleAlert },
  },
  { context: "agent-connection-status" },
);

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

/** The server refused a level whose scopes the provider has not granted (409, `consent_required: CAP at LEVEL`). */
export const isAgentConnectionConsentRequiredMessage = (message: string | null | undefined): boolean => (message ?? "").startsWith("consent_required:");

/** A port of a mail server from a form field: 1 to 5 digits, else `undefined`. */
export const agentConnectionPortOf = (value: string): number | undefined => (/^\d{1,5}$/.test(value.trim()) ? Number(value.trim()) : undefined);
