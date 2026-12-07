import type { AgentsIconName, AgentsStatusChipTone } from "../../../provider/components";
import { textKey } from "../../../provider/text-key";

/*
 * The values every connection widget shares (levels, capabilities, statuses), without any styling package: the
 * backend's constants (`AgentConnectionPermission::LEVELS`, `CAPABILITIES`, `AgentConnection::STATUSES`) and the text
 * keys the widgets translate them with (the key is the English text; a widget asks them without a context).
 */

/** The levels by power, exactly `AgentConnectionPermission::LEVELS` (each one includes everything below it). */
export const CONNECTION_LEVELS = ["OFF", "READ", "DRAFT", "WRITE_WITH_APPROVAL", "DELETE_WITH_APPROVAL", "SEND_WITH_APPROVAL", "SEND_BY_RULE"] as const;

export type ConnectionLevel = (typeof CONNECTION_LEVELS)[number];

/** Whether a string is a known level. */
export const isConnectionLevel = (value: unknown): value is ConnectionLevel =>
  typeof value === "string" && (CONNECTION_LEVELS as readonly string[]).includes(value);

/** The position of a level in the order by power; -1 for an unknown one. */
export const connectionLevelRank = (level: string | null | undefined): number =>
  isConnectionLevel(level) ? CONNECTION_LEVELS.indexOf(level) : -1;

/** The rungs of the level ladder (every level above OFF), in order. */
export const CONNECTION_LADDER_LEVELS: readonly ConnectionLevel[] = CONNECTION_LEVELS.filter((level) => level !== "OFF");

/** The full name of a level (a step needs it, a connection has it). */
export const CONNECTION_LEVEL_NAME: Readonly<Record<ConnectionLevel, string>> = {
  OFF: textKey("Off"),
  READ: textKey("Read only"),
  DRAFT: textKey("Drafts"),
  WRITE_WITH_APPROVAL: textKey("Change with approval"),
  DELETE_WITH_APPROVAL: textKey("Delete with approval"),
  SEND_WITH_APPROVAL: textKey("Send with approval"),
  SEND_BY_RULE: textKey("Send on its own by rule"),
};

/** The short name of a rung of the ladder (one word under its tick). */
export const CONNECTION_LADDER_LABEL: Readonly<Record<ConnectionLevel, string>> = {
  OFF: textKey("Off"),
  READ: textKey("Read"),
  DRAFT: textKey("Drafts"),
  WRITE_WITH_APPROVAL: textKey("Change"),
  DELETE_WITH_APPROVAL: textKey("Delete"),
  SEND_WITH_APPROVAL: textKey("Send"),
  SEND_BY_RULE: textKey("Rule"),
};

/** The capabilities, exactly `AgentConnectionPermission::CAPABILITIES`. */
export const CONNECTION_CAPABILITIES = ["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT", "MESSAGING"] as const;

export type ConnectionCapability = (typeof CONNECTION_CAPABILITIES)[number];

/** The name of a capability (the head of a widget: "Mail · Anna (Google)"). */
export const CONNECTION_CAPABILITY_NAME: Readonly<Record<string, string>> = {
  MAIL: textKey("Mail"),
  CALENDAR: textKey("Calendar"),
  CONTACTS: textKey("Contacts"),
  FILES: textKey("Files"),
  CHAT: textKey("Chat"),
  MESSAGING: textKey("Messaging"),
};

/** The neutral icon of a capability, for a provider without product marks. */
export const CONNECTION_CAPABILITY_ICON: Readonly<Record<string, AgentsIconName>> = {
  MAIL: "mail",
  CALENDAR: "calendar",
  CONTACTS: "user",
  FILES: "folder",
  CHAT: "message",
  MESSAGING: "message",
};

/** The word and the tone of a connection's status. */
export interface ConnectionStatusLook {
  label: string;
  tone: AgentsStatusChipTone;
}

/** The look of each status the backend names (`AgentConnection::STATUSES`). */
export const CONNECTION_STATUS_LOOK: Readonly<Record<string, ConnectionStatusLook>> = {
  IN_PROGRESS: { label: textKey("Connecting"), tone: "info" },
  CONNECTED: { label: textKey("Connected"), tone: "success" },
  EXPIRED: { label: textKey("Expired"), tone: "warning" },
  GRANT_REVOKED: { label: textKey("Access revoked"), tone: "danger" },
  PAUSED: { label: textKey("Paused"), tone: "neutral" },
  ERROR: { label: textKey("Connection error"), tone: "danger" },
  REVOKED: { label: textKey("Disconnected"), tone: "neutral" },
};

/** The look of a status; an unknown one reads as an error. */
export const connectionStatusLookOf = (status: string | null | undefined): ConnectionStatusLook =>
  CONNECTION_STATUS_LOOK[status ?? ""] ?? CONNECTION_STATUS_LOOK.ERROR!;

/** The provider's display name (the chip's "(Google)" when the connection's name does not say it). */
export const connectionProviderName = (provider: string | null | undefined): string => {
  switch (provider) {
    case "GOOGLE":
      return "Google";
    case "MICROSOFT":
      return "Microsoft";
    case "SLACK":
      return "Slack";
    case "IMAP":
      return "IMAP";
    case "FAKE":
      return "Test";
    default:
      return provider ?? "";
  }
};
