import type { ConversationConnectionStatus } from "../../../contract/conversation";
import { textKey } from "../../../provider/text-key";
import { connectionLevelRank } from "../../_shared/connections/connection-values";

/**
 * The explanation under a blocked connection's head, one per status: why, and what the agent cannot do until the state
 * changes. `%agentName%` is the host's name of the agent (`getAgentDisplayName()`), `%provider%` the provider's name.
 */
export const CONNECTION_STATUS_EXPLANATIONS: Readonly<Record<string, string>> = {
  EXPIRED: textKey("The access to this account has expired. Until you reconnect, %agentName% cannot read or write anything through it."),
  GRANT_REVOKED: textKey(
    "%provider% ended access, for example after a password change. Until you reconnect, %agentName% cannot read or write anything through it.",
  ),
  PAUSED: textKey("This connection is paused. Until it is resumed in the settings, %agentName% cannot read or write anything through it."),
  ERROR: textKey("The provider keeps failing for this connection. Until it works again, %agentName% cannot read or write anything through it."),
  REVOKED: textKey("This connection was disconnected. Until you connect it again, %agentName% cannot read or write anything through it."),
  IN_PROGRESS: textKey("This connection is still being set up. Until it is finished, %agentName% cannot use it."),
};

/** The line that replaces the explanation and the buttons once a reconnect started here is seen connected. */
export const CONNECTION_RECONNECTED_LINE = textKey("Reconnected at %reconnectedAt%. %agentName% continues.");

/** Who sees a connection, after its address in the overview. */
export const CONNECTION_VISIBILITY_LINES = {
  ownerOnlyForViewer: textKey("only for you"),
  ownerOnlyForOthers: textKey("only for its owner"),
  agentSpace: textKey("for the whole space"),
} as const;

/** The footnote of the overview for a connection whose levels are lower in this conversation than in its settings. */
export const CONNECTION_FOOTNOTE_READ_ONLY = textKey("%name% is read-only in this conversation.");

export const CONNECTION_FOOTNOTE_LOWER_LEVELS = textKey("%name% has lower levels in this conversation than in its settings.");

/** Which buttons a blocked connection offers its owner. */
export interface ConnectionStatusActions {
  offersReconnect: boolean;
  offersSettings: boolean;
}

/**
 * The buttons of a blocked connection by its status: Reconnect (primary) and Settings by default; a paused or failing
 * connection is resumed or checked in the settings (Settings only); a revoked grant or a disconnected connection is
 * connected again (Reconnect only); a connected one needs no reconnect.
 */
export const connectionStatusActionsOf = (status: string): ConnectionStatusActions => {
  switch (status) {
    case "PAUSED":
    case "ERROR":
    case "CONNECTED":
      return { offersReconnect: false, offersSettings: true };
    case "GRANT_REVOKED":
    case "REVOKED":
      return { offersReconnect: true, offersSettings: false };
    default:
      return { offersReconnect: true, offersSettings: true };
  }
};

/** The key of the visibility line of a connection for its viewer. */
export const connectionVisibilityLineOf = (connection: Pick<ConversationConnectionStatus, "visibility" | "mayManage">): string => {
  if (connection.visibility === "AGENT_SPACE") return CONNECTION_VISIBILITY_LINES.agentSpace;
  return connection.mayManage ? CONNECTION_VISIBILITY_LINES.ownerOnlyForViewer : CONNECTION_VISIBILITY_LINES.ownerOnlyForOthers;
};

/**
 * The footnote key of a connection in the overview, or null: a connection with a lower level here than in its settings
 * (`lowerLevelNote`) reads as read-only when no capability is above READ here, else as lowered.
 */
export const connectionFootnoteOf = (connection: Pick<ConversationConnectionStatus, "levels" | "lowerLevelNote">): string | null => {
  if (connection.lowerLevelNote === null || connection.lowerLevelNote.trim() === "") return null;
  const isReadOnlyHere = connection.levels.length > 0 && connection.levels.every((capabilityLevel) => connectionLevelRank(capabilityLevel.level) <= connectionLevelRank("READ"));
  return isReadOnlyHere ? CONNECTION_FOOTNOTE_READ_ONLY : CONNECTION_FOOTNOTE_LOWER_LEVELS;
};

/** The clock time (HH:MM) of a moment in the owner's locale and zone. */
export const formatConnectionClockTime = (moment: number, locale: string | undefined, timeZone: string | undefined): string => {
  try {
    return new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit", timeZone }).format(moment);
  } catch {
    return new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit" }).format(moment);
  }
};

/** A text with its first letter upper case (the host's agent name or a line that starts a sentence). */
export const withUpperCaseFirstLetter = (text: string, locale?: string): string =>
  text === "" ? text : text.charAt(0).toLocaleUpperCase(locale) + text.slice(1);
