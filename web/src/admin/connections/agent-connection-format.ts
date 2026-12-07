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
