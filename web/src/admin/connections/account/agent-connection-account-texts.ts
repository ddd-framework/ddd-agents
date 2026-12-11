import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import type { AgentConnectionLevel } from "../agent-connections-types";
import type { AgentConnectionAccountTab, AgentConnectionsListTab, AgentConnectionStepGroup } from "./agent-connection-account-values";

/** Translation context of the account page and the new list (connections redesign). */
export const AGENT_CONNECTION_ACCOUNT_CONTEXT = "agent-connection-account";

/** The names of the account's tabs ("Rechte", "Kanäle", …). */
export const AGENT_CONNECTION_ACCOUNT_TAB_LABEL: Readonly<Record<AgentConnectionAccountTab, string>> = {
  rights: m("Rights", { context: "agent-connection-account" }),
  channels: m("Channels", { context: "agent-connection-account" }),
  people: m("People", { context: "agent-connection-account" }),
  folders: m("Folders", { context: "agent-connection-account" }),
  signature: m("Signature", { context: "agent-connection-account" }),
  history: m("History", { context: "agent-connection-account" }),
};

/** The names of the list's tabs. */
export const AGENT_CONNECTIONS_LIST_TAB_LABEL: Readonly<Record<AgentConnectionsListTab, string>> = {
  accounts: m("Accounts", { context: "agent-connection-account" }),
  standard: m("Standard accounts", { context: "agent-connection-account" }),
  history: m("History", { context: "agent-connection-account" }),
};

/** The headings of the picker's groups. */
export const AGENT_CONNECTION_STEP_GROUP_LABEL: Readonly<Record<Exclude<AgentConnectionStepGroup, "off">, string>> = {
  look: m("%agentName% only looks", { context: "agent-connection-account" }),
  ask: m("%agentName% asks first", { context: "agent-connection-account" }),
  alone: m("%agentName% does it alone", { context: "agent-connection-account" }),
};

/** One line per step in the picker: what it adds. */
export const AGENT_CONNECTION_STEP_HELP: Readonly<Record<AgentConnectionLevel, string>> = {
  OFF: m("%agentName% does not use it.", { context: "agent-connection-account" }),
  READ: m("Search and read. Nothing changes.", { context: "agent-connection-account" }),
  DRAFT: m("Also drafts that reach nobody.", { context: "agent-connection-account" }),
  WRITE_WITH_APPROVAL: m("Also creates, sorts and changes, each after your yes.", { context: "agent-connection-account" }),
  DELETE_WITH_APPROVAL: m("Also deletes, each after your yes.", { context: "agent-connection-account" }),
  SEND_WITH_APPROVAL: m("Also sends, after your yes to the exact text.", { context: "agent-connection-account" }),
  SEND_BY_RULE: m("Internally without asking. To the outside %agentName% still asks.", { context: "agent-connection-account" }),
};

/**
 * What the level of one capability means, one sentence under the capability in question 2. Per capability where the
 * words differ (mail sends, a calendar invites, contacts are kept, files are changed), else the generic sentence.
 */
export const AGENT_CONNECTION_LEVEL_SENTENCE: Readonly<Record<string, Partial<Record<AgentConnectionLevel, string>>>> = {
  "": {
    OFF: m("%agentName% does not use it.", { context: "agent-connection-account" }),
    READ: m("%agentName% searches and reads. Nothing changes.", { context: "agent-connection-account" }),
    DRAFT: m("%agentName% writes drafts that reach nobody.", { context: "agent-connection-account" }),
    WRITE_WITH_APPROVAL: m("%agentName% creates and changes. Before every step it asks you.", { context: "agent-connection-account" }),
    DELETE_WITH_APPROVAL: m("%agentName% changes and deletes. Before every step it asks you.", { context: "agent-connection-account" }),
    SEND_WITH_APPROVAL: m("%agentName% sends, after your yes to the exact text.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% acts internally without asking. To the outside it still asks.", { context: "agent-connection-account" }),
  },
  MAIL: {
    READ: m("%agentName% searches and reads your mail. Nothing changes.", { context: "agent-connection-account" }),
    DRAFT: m("%agentName% writes drafts in your mailbox. Nothing is sent.", { context: "agent-connection-account" }),
    WRITE_WITH_APPROVAL: m("%agentName% sorts and labels your mail, each after your yes.", { context: "agent-connection-account" }),
    DELETE_WITH_APPROVAL: m("%agentName% sorts and deletes mail, each after your yes.", { context: "agent-connection-account" }),
    SEND_WITH_APPROVAL: m("%agentName% sends mail after your yes to the exact text.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% sends internally without asking. To the outside it still asks.", { context: "agent-connection-account" }),
  },
  CALENDAR: {
    READ: m("%agentName% sees your appointments. Nothing changes.", { context: "agent-connection-account" }),
    WRITE_WITH_APPROVAL: m("%agentName% enters and moves appointments, each after your yes.", { context: "agent-connection-account" }),
    DELETE_WITH_APPROVAL: m("%agentName% enters, moves and cancels appointments, each after your yes.", { context: "agent-connection-account" }),
    SEND_WITH_APPROVAL: m("%agentName% invites others after your yes.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% plans appointments on its own. Invitations to the outside it asks for first.", { context: "agent-connection-account" }),
  },
  CONTACTS: {
    READ: m("%agentName% looks up your contacts. Nothing changes.", { context: "agent-connection-account" }),
    WRITE_WITH_APPROVAL: m("%agentName% creates and changes contacts, each after your yes.", { context: "agent-connection-account" }),
    DELETE_WITH_APPROVAL: m("%agentName% changes, merges and deletes contacts, each after your yes.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% keeps your contacts on its own. Merging and deleting it asks for first.", { context: "agent-connection-account" }),
  },
  FILES: {
    READ: m("%agentName% finds and reads files. Nothing changes.", { context: "agent-connection-account" }),
    WRITE_WITH_APPROVAL: m("%agentName% creates and changes files. Before every step it asks you.", { context: "agent-connection-account" }),
    DELETE_WITH_APPROVAL: m("%agentName% changes and deletes files. Before every step it asks you.", { context: "agent-connection-account" }),
    SEND_WITH_APPROVAL: m("%agentName% also shares files with others, after your yes.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% changes files on its own. Deleting and sharing it asks for first.", { context: "agent-connection-account" }),
  },
  CHAT: {
    READ: m("%agentName% reads along. It posts nothing.", { context: "agent-connection-account" }),
    SEND_WITH_APPROVAL: m("%agentName% answers where it is addressed and asks before posting anything else.", { context: "agent-connection-account" }),
    SEND_BY_RULE: m("%agentName% posts on its own where a rule allows it.", { context: "agent-connection-account" }),
  },
};

/** The sentence key of a level of a capability. */
export const agentConnectionLevelSentenceKeyOf = (capability: string | null | undefined, level: AgentConnectionLevel): string =>
  AGENT_CONNECTION_LEVEL_SENTENCE[capability ?? ""]?.[level] ?? AGENT_CONNECTION_LEVEL_SENTENCE[""][level] ?? "";
