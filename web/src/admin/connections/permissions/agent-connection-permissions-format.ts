import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import type { AgentConnectionApproverRule, AgentConnectionPurpose, AgentConnectionReadBoundaryKind } from "../agent-connections-types";
import type { AgentConnectionPermissionChangeKind, AgentConnectionPermissionGroup } from "./agent-connection-permissions-values";

export * from "./agent-connection-permissions-values";

/*
 * The words of the permission screens as English text keys with their contexts (translated with `t(KEY, { context })`).
 * A text that names the agent carries `%agentName%`: the screens replace it with the host's agent name
 * (`AgentConnectionsTexts.agentName`), never a fixed name.
 */

/** Translation context of the permission screens. */
export const AGENT_CONNECTION_PERMISSIONS_CONTEXT = "agent-connection-permissions";

/** Translation context of the purposes. */
export const AGENT_CONNECTION_PURPOSE_CONTEXT = "agent-connection-purpose";

/** The purpose as a short label on a chip ("For the agent"). */
export const AGENT_CONNECTION_PURPOSE_LABEL: Readonly<Record<AgentConnectionPurpose, string>> = {
  PERSONAL: m("Personal", { context: "agent-connection-purpose" }),
  AGENT: m("For %agentName%", { context: "agent-connection-purpose" }),
  TEAM: m("Team", { context: "agent-connection-purpose" }),
};

/** The purpose as a choice at connect time: title, what it means, what its preset does. */
export const AGENT_CONNECTION_PURPOSE_CHOICE: Readonly<Record<AgentConnectionPurpose, { title: string; text: string; preset: string }>> = {
  PERSONAL: {
    title: m("My personal account", { context: "agent-connection-purpose" }),
    text: m("Your own mailbox, your calendar, your files. %agentName% uses it only for you.", { context: "agent-connection-purpose" }),
    preset: m("Preset: only for you, spaces get nothing.", { context: "agent-connection-purpose" }),
  },
  AGENT: {
    title: m("An account for %agentName%", { context: "agent-connection-purpose" }),
    text: m("You set it up for %agentName%. %agentName% works with it directly, also in spaces and channels.", { context: "agent-connection-purpose" }),
    preset: m("Preset: generous, usable in spaces.", { context: "agent-connection-purpose" }),
  },
  TEAM: {
    title: m("Account of a space or team", { context: "agent-connection-purpose" }),
    text: m("A shared mailbox or a bot. The members of the space work with it through %agentName%.", { context: "agent-connection-purpose" }),
    preset: m("Preset: its space, with approval.", { context: "agent-connection-purpose" }),
  },
};

/** The heading and the line under it of each group of the list. */
export const AGENT_CONNECTION_PERMISSION_GROUP_TEXT: Readonly<Record<AgentConnectionPermissionGroup, { title: string; text: string }>> = {
  UNSORTED: {
    title: m("Not chosen yet", { context: "agent-connection-permission-group" }),
    text: m("Choose what each account is for. Until then %agentName% does not use it.", { context: "agent-connection-permission-group" }),
  },
  AGENT: {
    title: m("For %agentName%", { context: "agent-connection-purpose" }),
    text: m("Sorted so by you: %agentName% works with these accounts directly, also in spaces and channels.", { context: "agent-connection-permission-group" }),
  },
  PERSONAL: {
    title: m("Personal", { context: "agent-connection-purpose" }),
    text: m("Your own accounts: %agentName% uses them for you.", { context: "agent-connection-permission-group" }),
  },
  TEAM: {
    title: m("Team", { context: "agent-connection-purpose" }),
    text: m("Accounts of a space: its members work with them through %agentName%.", { context: "agent-connection-permission-group" }),
  },
  SHARED_WITH_VIEWER: {
    title: m("Shared with you by others", { context: "agent-connection-permission-group" }),
    text: m("You see the profile, only its owner can change it.", { context: "agent-connection-permission-group" }),
  },
};

/** The translation context of a group's title: the purposes keep their own labels. */
export const agentConnectionPermissionGroupTitleContextOf = (group: AgentConnectionPermissionGroup): string =>
  group === "AGENT" || group === "PERSONAL" || group === "TEAM" ? AGENT_CONNECTION_PURPOSE_CONTEXT : "agent-connection-permission-group";

/** Translation context of the limit marks of a cell. */
export const AGENT_CONNECTION_CELL_LIMIT_CONTEXT = "agent-connection-cell-limit";

/** Why a cell holds what it holds, as a short mark under its level (`AgentConnectionPermissionCell::LIMIT_*`). */
export const AGENT_CONNECTION_CELL_LIMIT_LABEL: Readonly<Record<string, string>> = {
  SAME: m("as the connection", { context: "agent-connection-cell-limit" }),
  RELEASE: m("release caps it", { context: "agent-connection-cell-limit" }),
  NOT_RELEASED: m("not released", { context: "agent-connection-cell-limit" }),
  APPLICATION_CEILING: m("ceiling", { context: "agent-connection-cell-limit" }),
  OWNER_ONLY: m("only in your chats", { context: "agent-connection-cell-limit" }),
  PROVIDER_CONSENT: m("consent missing", { context: "agent-connection-cell-limit" }),
  RESTING: m("rests", { context: "agent-connection-cell-limit" }),
  OWN_FOLDER_RELEASE: m("own release", { context: "agent-connection-cell-limit" }),
  PERSONAL_IN_SPACE: m("never on its own in spaces", { context: "agent-connection-cell-limit" }),
  NOT_APPLICABLE: m("only applies in spaces", { context: "agent-connection-cell-limit" }),
  STAYS_WITH_OWNER: m("stays with you", { context: "agent-connection-cell-limit" }),
};

/** The tone of a limit mark: a cap a person can lift (warning), a fixed cap (strong), the plain case (muted). */
export const agentConnectionCellLimitToneOf = (limitKind: string | null | undefined): "muted" | "warning" | "strong" => {
  switch (limitKind) {
    case "RELEASE":
    case "NOT_RELEASED":
    case "OWNER_ONLY":
    case "PROVIDER_CONSENT":
    case "PERSONAL_IN_SPACE":
      return "warning";
    case "APPLICATION_CEILING":
    case "OWN_FOLDER_RELEASE":
      return "strong";
    default:
      return "muted";
  }
};

/** Translation context of the place modes. */
export const AGENT_CONNECTION_PLACE_MODE_CONTEXT = "agent-connection-place-mode";

/** How a place reaches the connection (`AgentConnectionPermissionPlace::MODE_*`). */
export const AGENT_CONNECTION_PLACE_MODE_LABEL: Readonly<Record<string, string>> = {
  ALWAYS: m("always", { context: "agent-connection-place-mode" }),
  FOLLOWS: m("follows the connection", { context: "agent-connection-place-mode" }),
  LIMITED: m("own limits", { context: "agent-connection-place-mode" }),
  NOT_RELEASED: m("not released", { context: "agent-connection-place-mode" }),
  NOT_APPLICABLE: m("only applies in spaces", { context: "agent-connection-place-mode" }),
};

/** Translation context of the approver rules. */
export const AGENT_CONNECTION_APPROVER_CONTEXT = "agent-connection-approver";

/** Who approves, as the profile names it; the owner's words depend on who looks. */
export const AGENT_CONNECTION_APPROVER_TEXT: Readonly<Record<AgentConnectionApproverRule, { title: string; titleForOwner: string; text: string }>> = {
  OWNER: {
    title: m("The owner, %owner%", { context: "agent-connection-approver" }),
    titleForOwner: m("You, as the owner", { context: "agent-connection-approver" }),
    text: m("Also when someone else asks %agentName%: the yes stays with the owner.", { context: "agent-connection-approver" }),
  },
  ASKER: {
    title: m("Whoever asks %agentName%", { context: "agent-connection-approver" }),
    titleForOwner: m("Whoever asks %agentName%", { context: "agent-connection-approver" }),
    text: m("The account belongs to no single person. Whoever asks approves their own request. With “On its own” %agentName% does not ask.", { context: "agent-connection-approver" }),
  },
};

/** Translation context of the history. */
export const AGENT_CONNECTION_CHANGE_KIND_CONTEXT = "agent-connection-change-kind";

/** The kind of a history entry (`AgentConnectionPermissionChange::KIND_*`). */
export const AGENT_CONNECTION_CHANGE_KIND_LABEL: Readonly<Record<AgentConnectionPermissionChangeKind, string>> = {
  PURPOSE: m("Purpose", { context: "agent-connection-change-kind" }),
  PRESET: m("Preset", { context: "agent-connection-change-kind" }),
  LEVEL: m("Level", { context: "agent-connection-change-kind" }),
  RELEASE: m("Release", { context: "agent-connection-change-kind" }),
  FOLDER_RELEASE: m("Folder", { context: "agent-connection-change-kind" }),
  MAIN_CONNECTION: m("Main connection", { context: "agent-connection-change-kind" }),
  APPROVER: m("Approver", { context: "agent-connection-change-kind" }),
  OWNER_REQUEST_SWITCH: m("On your request", { context: "agent-connection-change-kind" }),
  APPLICATION_CEILING: m("Ceiling", { context: "agent-connection-change-kind" }),
  ACCESS: m("Access", { context: "agent-connection-change-kind" }),
  REFUSED: m("Stopped", { context: "agent-connection-change-kind" }),
  ON_REQUEST: m("On request", { context: "agent-connection-change-kind" }),
  READ_BOUNDARY: m("Narrowed reading", { context: "agent-connection-change-kind" }),
};

/** Translation context of the read boundary ("narrow the reading"). */
export const AGENT_CONNECTION_READ_BOUNDARY_CONTEXT = "agent-connection-read-boundary";

/** What the values of a read boundary are, per kind: "Label", "Calendar", "Contact group", "Folder", "Channel". */
export const AGENT_CONNECTION_READ_BOUNDARY_KIND_LABEL: Readonly<Record<AgentConnectionReadBoundaryKind, string>> = {
  LABEL: m("Label", { context: "agent-connection-read-boundary" }),
  CALENDAR: m("Calendar", { context: "agent-connection-read-boundary" }),
  CONTACT_LABEL: m("Contact group", { context: "agent-connection-read-boundary" }),
  FOLDER: m("Folder", { context: "agent-connection-read-boundary" }),
  CHANNEL: m("Channel", { context: "agent-connection-read-boundary" }),
};

/** "All" of a read boundary, per kind: "all mails", "all calendars", … */
export const AGENT_CONNECTION_READ_BOUNDARY_ALL_LABEL: Readonly<Record<AgentConnectionReadBoundaryKind, string>> = {
  LABEL: m("all mails", { context: "agent-connection-read-boundary" }),
  CALENDAR: m("all calendars", { context: "agent-connection-read-boundary" }),
  CONTACT_LABEL: m("all contacts", { context: "agent-connection-read-boundary" }),
  FOLDER: m("all released folders", { context: "agent-connection-read-boundary" }),
  CHANNEL: m("all channels", { context: "agent-connection-read-boundary" }),
};

/** Where a preset releases the connection (`AgentConnectionPurposePreset::PLACES_*`). */
export const AGENT_CONNECTION_PRESET_PLACES_LABEL: Readonly<Record<string, string>> = {
  NONE: m("Only its owner", { context: "agent-connection-presets" }),
  SHAREABLE_SPACES: m("Every shareable space", { context: "agent-connection-presets" }),
  OWNING_SPACE: m("Its team's space", { context: "agent-connection-presets" }),
};

/** Whether a preset makes the connection the main one (`AgentConnectionPurposePreset::MAIN_*`). */
export const AGENT_CONNECTION_PRESET_MAIN_LABEL: Readonly<Record<string, string>> = {
  NEVER: m("never", { context: "agent-connection-presets" }),
  ALWAYS: m("always", { context: "agent-connection-presets" }),
  IF_NO_AGENT_MAIN: m("if no account for %agentName% is the main one", { context: "agent-connection-presets" }),
};

/** Translation context of the triggers. */
export const AGENT_CONNECTION_CHANGE_TRIGGER_CONTEXT = "agent-connection-change-trigger";

/** What led to a history entry (`AgentConnectionPermissionChange::TRIGGER_*`). */
export const AGENT_CONNECTION_CHANGE_TRIGGER_LABEL: Readonly<Record<string, string>> = {
  SETTINGS: m("Settings", { context: "agent-connection-change-trigger" }),
  CONNECT: m("Connecting", { context: "agent-connection-change-trigger" }),
  AGENT_PROPOSAL: m("Proposal of %agentName%", { context: "agent-connection-change-trigger" }),
  CHAT: m("Chat", { context: "agent-connection-change-trigger" }),
  TOOL_CALL: m("Step of %agentName%", { context: "agent-connection-change-trigger" }),
  PROVIDER: m("Provider", { context: "agent-connection-change-trigger" }),
  CONFIGURATION: m("Configuration", { context: "agent-connection-change-trigger" }),
  REVERT: m("Reverted", { context: "agent-connection-change-trigger" }),
  PURPOSE_CHANGE: m("Purpose change", { context: "agent-connection-change-trigger" }),
  PURPOSE_BACKFILL: m("Taken from the ownership when the permissions arrived", { context: "agent-connection-change-trigger" }),
};

/** Translation context of the three limits of the explainer. */
export const AGENT_CONNECTION_LIMIT_CONTEXT = "agent-connection-limit";

/** The three limits in the gate's order (`AgentConnectionPermissionLimit::KIND_*`): title and what it is. */
export const AGENT_CONNECTION_LIMIT_TEXT: Readonly<Record<string, { title: string; text: string }>> = {
  CONNECTION_LEVEL: {
    title: m("Level of the connection", { context: "agent-connection-limit" }),
    text: m("The most you allow %agentName% with this account", { context: "agent-connection-limit" }),
  },
  RELEASE: {
    title: m("Release for the place", { context: "agent-connection-limit" }),
    text: m("What of it a space and its channels get", { context: "agent-connection-limit" }),
  },
  APPLICATION_CEILING: {
    title: m("Ceiling of the application", { context: "agent-connection-limit" }),
    text: m("The cap for everyone, set in the configuration", { context: "agent-connection-limit" }),
  },
};

/** Translation context of the ways out. */
export const AGENT_CONNECTION_WAY_OUT_CONTEXT = "agent-connection-way-out";

/** One way out of a refusal as the explainer offers it (`AgentConnectionPermissionWayOut::KIND_*`). */
export const AGENT_CONNECTION_WAY_OUT_TEXT: Readonly<Record<string, { title: string; text: string }>> = {
  USE_AGENT_CONNECTION: {
    title: m("Use the account for %agentName%: %connection%", { context: "agent-connection-way-out" }),
    text: m("Sorted as “For %agentName%” and allowed here. Nobody looks into your mailbox, and it comes from that account’s address.", { context: "agent-connection-way-out" }),
  },
  RELEASE: {
    title: m("Release it for this place: %level%", { context: "agent-connection-way-out" }),
    text: m("Everyone working there can have %agentName% use this account, reading included.", { context: "agent-connection-way-out" }),
  },
  OWNER_REQUEST: {
    title: m("Ask for it yourself: just this one step", { context: "agent-connection-way-out" }),
    text: m("Write “send it with my account” in the conversation. %agentName% does exactly this one step, you confirm it. The release stays as it is.", { context: "agent-connection-way-out" }),
  },
  CONTINUE_PERSONAL: {
    title: m("Continue in your personal chat", { context: "agent-connection-way-out" }),
    text: m("There nobody else reads along, so %agentName% may use the account.", { context: "agent-connection-way-out" }),
  },
  ASK_OWNER: {
    title: m("Ask the owner", { context: "agent-connection-way-out" }),
    text: m("Only %owner% can release it or ask for a single step.", { context: "agent-connection-way-out" }),
  },
  PROVIDER_CONSENT: {
    title: m("Consent at the provider", { context: "agent-connection-way-out" }),
    text: m("After the consent the chosen level applies at once.", { context: "agent-connection-way-out" }),
  },
  VIEW_CEILINGS: {
    title: m("View the ceilings", { context: "agent-connection-way-out" }),
    text: m("Only the operator changes them, with a release of the application.", { context: "agent-connection-way-out" }),
  },
  RAISE_LEVEL: {
    title: m("Raise the level of the connection: %level%", { context: "agent-connection-way-out" }),
    text: m("Applies wherever the connection is used.", { context: "agent-connection-way-out" }),
  },
};

/** The operations of the owner's per-request path in a cell (`DRAFT`, `SEND`, `CREATE`). */
export const AGENT_CONNECTION_REQUEST_OPERATION_LABEL: Readonly<Record<string, string>> = {
  DRAFT: m("draft", { context: "agent-connection-request-operation" }),
  SEND: m("send", { context: "agent-connection-request-operation" }),
  CREATE: m("create", { context: "agent-connection-request-operation" }),
};
