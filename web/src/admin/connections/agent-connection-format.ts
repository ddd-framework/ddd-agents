import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { CircleAlert, CircleCheck, CircleMinus, CirclePause, Clock, Loader, ShieldOff } from "lucide-react";
import type { AgentConnectionCapability, AgentConnectionLevel } from "./agent-connections-types";
import type { AgentConnectionStatusGroup } from "./agent-connection-values";

export * from "./agent-connection-values";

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

/**
 * The level names that differ per capability: what "… with approval" at the top means for a calendar
 * (inviting), files (sharing) and chat (posting). Every other level keeps its name of `AGENT_CONNECTION_LEVEL_LABEL`.
 */
export const AGENT_CONNECTION_LEVEL_LABEL_BY_CAPABILITY: Readonly<Partial<Record<AgentConnectionCapability, Partial<Record<AgentConnectionLevel, string>>>>> = {
  CALENDAR: { SEND_WITH_APPROVAL: m("Invite with approval", { context: "agent-connection-level" }) },
  FILES: { SEND_WITH_APPROVAL: m("Share with approval", { context: "agent-connection-level" }) },
  CHAT: { SEND_WITH_APPROVAL: m("Post with approval", { context: "agent-connection-level" }) },
};

/** The text key of a level's name, of the capability when it has its own (translated in the context `agent-connection-level`). */
export const agentConnectionLevelLabelKeyOf = (level: AgentConnectionLevel, capability?: string | null): string =>
  AGENT_CONNECTION_LEVEL_LABEL_BY_CAPABILITY[(capability ?? "") as AgentConnectionCapability]?.[level] ?? AGENT_CONNECTION_LEVEL_LABEL[level];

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

export const AGENT_CONNECTION_STATUS_GROUP_LABEL: Readonly<Record<AgentConnectionStatusGroup, string>> = {
  connected: m("Connected", { context: "agent-connection-status" }),
  attention: m("Needs you", { context: "agent-connection-status-group" }),
  paused: m("Paused", { context: "agent-connection-status" }),
  disconnected: m("Disconnected", { context: "agent-connection-status" }),
};

/** The translation context of a status group's label (`AGENT_CONNECTION_STATUS_GROUP_LABEL`). */
export const agentConnectionStatusGroupContextOf = (group: AgentConnectionStatusGroup): string => (group === "attention" ? "agent-connection-status-group" : "agent-connection-status");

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
    GRANT_REVOKED: { label: m("Access revoked", { context: "agent-connection-status" }), tone: "danger", icon: ShieldOff },
    PAUSED: { label: m("Paused", { context: "agent-connection-status" }), tone: "neutral", icon: CirclePause },
    REVOKED: { label: m("Disconnected", { context: "agent-connection-status" }), tone: "neutral", icon: CircleMinus },
    ERROR: { label: m("Error", { context: "agent-connection-status" }), tone: "danger", icon: CircleAlert },
  },
  { context: "agent-connection-status" },
);

/** Translation context of the operations of the connection log (`AgentConnectionAction::OPERATION_*`). */
export const AGENT_CONNECTION_OPERATION_CONTEXT = "agent-connection-operation";

/** What an audit row of a connection did (`AgentConnectionAction::OPERATION_*`; English key, translated with its context). */
export const AGENT_CONNECTION_OPERATION_LABEL: Readonly<Record<string, string>> = {
  LIST: m("Listed", { context: "agent-connection-operation" }),
  SEARCH: m("Searched", { context: "agent-connection-operation" }),
  READ: m("Read", { context: "agent-connection-operation" }),
  DRAFT: m("Drafted", { context: "agent-connection-operation" }),
  SEND: m("Sent", { context: "agent-connection-operation" }),
  CREATE: m("Created", { context: "agent-connection-operation" }),
  UPDATE: m("Changed", { context: "agent-connection-operation" }),
  DELETE: m("Deleted", { context: "agent-connection-operation" }),
  MERGE: m("Merged", { context: "agent-connection-operation" }),
  LINK: m("Linked", { context: "agent-connection-operation" }),
  UNLINK: m("Unlinked", { context: "agent-connection-operation" }),
  CONNECT: m("Connected", { context: "agent-connection-operation" }),
  DISCONNECT: m("Disconnected", { context: "agent-connection-operation" }),
  INBOUND: m("Received", { context: "agent-connection-operation" }),
  VISIBILITY: m("Sharing changed", { context: "agent-connection-operation" }),
  SETTINGS: m("Settings changed", { context: "agent-connection-operation" }),
  APPROVAL: m("Approval", { context: "agent-connection-operation" }),
};

/** The label of an operation this web does not know. */
export const AGENT_CONNECTION_OPERATION_UNKNOWN_LABEL = m("Other action", { context: "agent-connection-operation" });

/** The English key of an audit row's operation; a value this web does not know gets the generic label, never the raw value. */
export const agentConnectionOperationLabelOf = (operation: string | null | undefined): string =>
  AGENT_CONNECTION_OPERATION_LABEL[operation ?? ""] ?? AGENT_CONNECTION_OPERATION_UNKNOWN_LABEL;

/** Translation context of the outcomes of the connection log (`AgentConnectionAction::OUTCOME_*`). */
export const AGENT_CONNECTION_OUTCOME_CONTEXT = "agent-connection-outcome";

/** How an audit row of a connection ended (`AgentConnectionAction::OUTCOME_*`; English key, translated with its context). */
export const AGENT_CONNECTION_OUTCOME_LABEL: Readonly<Record<string, string>> = {
  DONE: m("Done", { context: "agent-connection-outcome" }),
  REFUSED_BY_GUARD: m("Refused by a rule", { context: "agent-connection-outcome" }),
  REFUSED_BY_LIMIT: m("Refused: limit reached", { context: "agent-connection-outcome" }),
  AWAITING_APPROVAL: m("Waiting for approval", { context: "agent-connection-outcome" }),
  FAILED: m("Failed", { context: "agent-connection-outcome" }),
};

/** The label of an outcome this web does not know. */
export const AGENT_CONNECTION_OUTCOME_UNKNOWN_LABEL = m("Other outcome", { context: "agent-connection-outcome" });

/** The English key of an audit row's outcome; the server's own text (`outcomeText`) is a detail, never the label. */
export const agentConnectionOutcomeLabelOf = (outcome: string | null | undefined): string =>
  AGENT_CONNECTION_OUTCOME_LABEL[outcome ?? ""] ?? AGENT_CONNECTION_OUTCOME_UNKNOWN_LABEL;

/** Translation context of the summaries of a connection's last error. */
export const AGENT_CONNECTION_LAST_ERROR_CONTEXT = "agent-connection-last-error";

/** A connection's last error in words, per kind (`AgentConnection::LAST_ERROR_KIND_*`; English key, translated with its context). */
export const AGENT_CONNECTION_LAST_ERROR_SUMMARY: Readonly<Record<string, string>> = {
  GRANT_REVOKED: m("The provider no longer accepts this connection.", { context: "agent-connection-last-error" }),
  EXPIRED: m("The access to this account has expired.", { context: "agent-connection-last-error" }),
  MERGED: m("This connection was merged into another connection of the same account.", { context: "agent-connection-last-error" }),
  AUTHORIZATION: m("The provider did not accept the sign-in of this connection.", { context: "agent-connection-last-error" }),
  MISSING_SCOPE: m("The app at the provider is missing a permission.", { context: "agent-connection-last-error" }),
  RATE_LIMITED: m("The provider asked to wait before the next call.", { context: "agent-connection-last-error" }),
  ITEM_NOT_FOUND: m("The provider did not find an item it was asked for.", { context: "agent-connection-last-error" }),
  PROVIDER_ERROR: m("A call to the provider failed.", { context: "agent-connection-last-error" }),
};

/** The English key of a connection's last error: by its kind (since 0.33.2), else the generic summary (an older server). */
export const agentConnectionLastErrorSummaryOf = (lastErrorKind: string | null | undefined): string =>
  AGENT_CONNECTION_LAST_ERROR_SUMMARY[lastErrorKind ?? ""] ?? (AGENT_CONNECTION_LAST_ERROR_SUMMARY.PROVIDER_ERROR as string);

/** The translation context of a day with its time ("today, 14:02"). */
export const AGENT_CONNECTION_DAY_TIME_CONTEXT = "agent-connection-day-time";

/** "today, %time%" and "yesterday, %time%" of a time in a list. */
export const AGENT_CONNECTION_DAY_TIME_LABEL = {
  today: m("today, %time%", { context: "agent-connection-day-time" }),
  yesterday: m("yesterday, %time%", { context: "agent-connection-day-time" }),
} as const;

/**
 * Which day a moment is to the person reading, in their own time zone: today, yesterday, a day of this year, or a day of
 * another year (then the year is named too).
 */
export const agentConnectionDayKindOf = (date: Date, now: Date): "today" | "yesterday" | "thisYear" | "otherYear" => {
  const dayOf = (value: Date) => new Date(value.getFullYear(), value.getMonth(), value.getDate()).getTime();
  const days = Math.round((dayOf(now) - dayOf(date)) / 86_400_000);
  if (days === 0) return "today";
  if (days === 1) return "yesterday";
  return date.getFullYear() === now.getFullYear() ? "thisYear" : "otherYear";
};
