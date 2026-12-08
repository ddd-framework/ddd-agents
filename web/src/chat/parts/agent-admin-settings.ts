import { useSyncExternalStore } from "react";
import type { ConversationAdminDriveOverrides } from "../../contract/conversation";

/**
 * The admin settings of the agent chat, kept per browser (localStorage) and read by the side pane's `admin` tab, the
 * turn trace and the chat's drive requests:
 * - the DISPLAY toggles (`show*`) decide what the trace of a turn renders (tool calls, sub-agents, tokens, cost, the
 *   links to what the model was sent); they change nothing on the server;
 * - the DRIVE overrides ride on every start and posted message (`ConversationAdminDriveOverrides`); the server
 *   honours them only while a validated admin operates the session and ignores them for everybody else.
 *
 * Every read and write of the storage is guarded: without storage (a private window, blocked site data, a server
 * render) the settings live in memory with their defaults. A stored value that is not one of a row's values reads as
 * the row's default (`inherit`), so old and foreign data never break the chat.
 */

/** A decision row with two values: `inherit` sends nothing (the conversation keeps its row). */
export type AgentAdminOnOffSetting = "inherit" | "on" | "off";

/** The turn-closing row: who judges the final text of a turn; `inherit` sends nothing. */
export type AgentAdminTurnClosingSetting = "inherit" | "off" | "deterministicCounter" | "decisionModel" | "counterThenDecisionModel";

/** The reasoning-effort row: a pinned floor the decision may raise; `off` = the model's configured effort. */
export type AgentAdminReasoningEffortSetting = "inherit" | "off" | "low" | "medium" | "high";

/** The plan-dynamics rows (is the decision model asked the plan question; does the chat model receive the verdict). */
export type AgentAdminYesNoSetting = "inherit" | "yes" | "no";

/** The admin settings of the chat (`useAgentAdminSettings`). */
export interface AgentAdminSettings {
  /** The trace shows the tool calls of a turn. Default true. */
  showToolCalls: boolean;
  /** The trace shows the sub-agents (delegations) of a turn. Default true. */
  showDelegations: boolean;
  /** The trace shows the tokens of a turn (verbose). Default true. */
  showTokens: boolean;
  /** The trace shows the cost of a turn (verbose). Default true. */
  showCost: boolean;
  /** The trace offers "What the model saw" (the request a model call was sent). Default true. */
  showRequestSnapshot: boolean;
  /** Lift the account's budget for the conversation (sent as `budgetBypass: true`). Default false. */
  budgetBypass: boolean;
  /** The model to run on (`aiModelName`); empty = the agent's default. */
  modelName: string;
  decisionModelSkillPreload: AgentAdminOnOffSetting;
  decisionModelTurnClosing: AgentAdminTurnClosingSetting;
  decisionModelReasoningEffort: AgentAdminReasoningEffortSetting;
  decisionModelStallRecovery: AgentAdminOnOffSetting;
  decisionModelReplyLanguage: AgentAdminOnOffSetting;
  planDynamicsAskDecisionModel: AgentAdminYesNoSetting;
  planDynamicsModelReceivesVerdict: AgentAdminYesNoSetting;
  /** The kill switch: every decision site off for the conversation (only an ON switch is sent). Default false. */
  decisionModelOff: boolean;
}

/** The name of one admin setting (what `hiddenSettings` of the admin tab names). */
export type AgentAdminSettingName = keyof AgentAdminSettings;

/** The storage key of the settings (one per browser and origin). */
export const AGENT_ADMIN_SETTINGS_STORAGE_KEY = "ddd-agents.admin-settings";

/** The most characters a stored model name may have; a longer one reads as the agent's default. */
const MAX_MODEL_NAME_CHARS = 200;

/** The settings nobody changed: every display on, every override inherited. */
export const DEFAULT_AGENT_ADMIN_SETTINGS: Readonly<AgentAdminSettings> = Object.freeze({
  showToolCalls: true,
  showDelegations: true,
  showTokens: true,
  showCost: true,
  showRequestSnapshot: true,
  budgetBypass: false,
  modelName: "",
  decisionModelSkillPreload: "inherit",
  decisionModelTurnClosing: "inherit",
  decisionModelReasoningEffort: "inherit",
  decisionModelStallRecovery: "inherit",
  decisionModelReplyLanguage: "inherit",
  planDynamicsAskDecisionModel: "inherit",
  planDynamicsModelReceivesVerdict: "inherit",
  decisionModelOff: false,
});

/** The values of every row with a choice, `inherit` first. */
export const AGENT_ADMIN_SETTING_CHOICES = Object.freeze({
  decisionModelSkillPreload: ["inherit", "on", "off"] as const,
  decisionModelTurnClosing: ["inherit", "deterministicCounter", "decisionModel", "counterThenDecisionModel", "off"] as const,
  decisionModelReasoningEffort: ["inherit", "off", "low", "medium", "high"] as const,
  decisionModelStallRecovery: ["inherit", "on", "off"] as const,
  decisionModelReplyLanguage: ["inherit", "on", "off"] as const,
  planDynamicsAskDecisionModel: ["inherit", "yes", "no"] as const,
  planDynamicsModelReceivesVerdict: ["inherit", "yes", "no"] as const,
});

type ChoiceSettingName = keyof typeof AGENT_ADMIN_SETTING_CHOICES;

const BOOLEAN_SETTING_NAMES = [
  "showToolCalls",
  "showDelegations",
  "showTokens",
  "showCost",
  "showRequestSnapshot",
  "budgetBypass",
  "decisionModelOff",
] as const satisfies readonly AgentAdminSettingName[];

/**
 * Any value (a stored JSON document, an older or foreign shape) as settings: a known field with a valid value is
 * kept, everything else takes its default. Never throws.
 */
export const normalizeAgentAdminSettings = (value: unknown): AgentAdminSettings => {
  const settings: AgentAdminSettings = { ...DEFAULT_AGENT_ADMIN_SETTINGS };
  if (value === null || typeof value !== "object" || Array.isArray(value)) return settings;
  const stored = value as Record<string, unknown>;
  for (const name of BOOLEAN_SETTING_NAMES) {
    if (typeof stored[name] === "boolean") settings[name] = stored[name];
  }
  const modelName = stored.modelName;
  if (typeof modelName === "string" && modelName.trim().length <= MAX_MODEL_NAME_CHARS) settings.modelName = modelName.trim();
  for (const name of Object.keys(AGENT_ADMIN_SETTING_CHOICES) as ChoiceSettingName[]) {
    const choices: readonly string[] = AGENT_ADMIN_SETTING_CHOICES[name];
    const storedValue = stored[name];
    if (typeof storedValue === "string" && choices.includes(storedValue)) {
      (settings as unknown as Record<string, string>)[name] = storedValue;
    }
  }
  return settings;
};

/** The storage of the page, or null where there is none or it may not be touched. */
const findStorage = (): Storage | null => {
  try {
    return typeof window !== "undefined" && window.localStorage ? window.localStorage : null;
  } catch {
    return null;
  }
};

const readStoredSettings = (): AgentAdminSettings => {
  try {
    const raw = findStorage()?.getItem(AGENT_ADMIN_SETTINGS_STORAGE_KEY);
    return raw ? normalizeAgentAdminSettings(JSON.parse(raw)) : { ...DEFAULT_AGENT_ADMIN_SETTINGS };
  } catch {
    return { ...DEFAULT_AGENT_ADMIN_SETTINGS };
  }
};

const writeStoredSettings = (settings: AgentAdminSettings): void => {
  try {
    findStorage()?.setItem(AGENT_ADMIN_SETTINGS_STORAGE_KEY, JSON.stringify(settings));
  } catch {
    // no storage (private window, quota): the settings stay in memory for this page
  }
};

// One store per page: read lazily on first use (a server render never touches the storage).
let currentSettings: AgentAdminSettings | null = null;
const listeners = new Set<() => void>();

const notifyListeners = (): void => {
  for (const listener of listeners) listener();
};

/** The settings as they are now; for a read at action time (a drive), not for rendering. */
export const getAgentAdminSettings = (): AgentAdminSettings => {
  currentSettings ??= readStoredSettings();
  return currentSettings;
};

/** Changes settings (the fields given), stores them and tells every reader (the admin tab, the trace, the drives). */
export const updateAgentAdminSettings = (changes: Partial<AgentAdminSettings>): void => {
  currentSettings = normalizeAgentAdminSettings({ ...getAgentAdminSettings(), ...changes });
  writeStoredSettings(currentSettings);
  notifyListeners();
};

/** Sets the named settings back to their defaults; without names every setting. */
export const resetAgentAdminSettings = (names?: readonly AgentAdminSettingName[]): void => {
  const resetNames = names ?? (Object.keys(DEFAULT_AGENT_ADMIN_SETTINGS) as AgentAdminSettingName[]);
  const changes: Record<string, unknown> = {};
  for (const name of resetNames) {
    if (getAgentAdminSettings()[name] !== DEFAULT_AGENT_ADMIN_SETTINGS[name]) changes[name] = DEFAULT_AGENT_ADMIN_SETTINGS[name];
  }
  if (Object.keys(changes).length > 0) updateAgentAdminSettings(changes as Partial<AgentAdminSettings>);
};

const subscribe = (listener: () => void): (() => void) => {
  listeners.add(listener);
  // another tab wrote the settings: read them again
  const onStorage = (event: StorageEvent): void => {
    if (event.key !== AGENT_ADMIN_SETTINGS_STORAGE_KEY && event.key !== null) return;
    currentSettings = readStoredSettings();
    notifyListeners();
  };
  if (typeof window !== "undefined") window.addEventListener("storage", onStorage);
  return () => {
    listeners.delete(listener);
    if (typeof window !== "undefined") window.removeEventListener("storage", onStorage);
  };
};

const readServerSnapshot = (): AgentAdminSettings => DEFAULT_AGENT_ADMIN_SETTINGS;

/** The admin settings, re-rendering on every change (in this tab and in another tab of the same origin). */
export const useAgentAdminSettings = (): AgentAdminSettings => useSyncExternalStore(subscribe, getAgentAdminSettings, readServerSnapshot);

/**
 * The drive overrides of the settings, as the chat sends them with a start or a posted message; null when every
 * override inherits (nothing is sent).
 */
export const agentAdminDriveOverridesOf = (settings: AgentAdminSettings): ConversationAdminDriveOverrides | null => {
  const overrides: ConversationAdminDriveOverrides = {};
  if (settings.modelName !== "") overrides.aiModelName = settings.modelName;
  if (settings.budgetBypass) overrides.budgetBypass = true;
  if (settings.decisionModelOff) overrides.decisionModelOff = true;
  if (settings.decisionModelSkillPreload !== "inherit") overrides.decisionModelSkillPreload = settings.decisionModelSkillPreload;
  if (settings.decisionModelTurnClosing !== "inherit") overrides.decisionModelTurnClosing = settings.decisionModelTurnClosing;
  if (settings.decisionModelReasoningEffort !== "inherit") overrides.decisionModelReasoningEffort = settings.decisionModelReasoningEffort;
  if (settings.decisionModelStallRecovery !== "inherit") overrides.decisionModelStallRecovery = settings.decisionModelStallRecovery;
  if (settings.decisionModelReplyLanguage !== "inherit") overrides.decisionModelReplyLanguage = settings.decisionModelReplyLanguage;
  if (settings.planDynamicsAskDecisionModel !== "inherit") overrides.planDynamicsAskDecisionModel = settings.planDynamicsAskDecisionModel;
  if (settings.planDynamicsModelReceivesVerdict !== "inherit") {
    overrides.planDynamicsModelReceivesVerdict = settings.planDynamicsModelReceivesVerdict;
  }
  return Object.keys(overrides).length > 0 ? overrides : null;
};

/** How many drive overrides are active: the number beside the `admin` tab and on a host's "Admin" pill. */
export const countAgentAdminActiveOverrides = (settings: AgentAdminSettings): number =>
  Object.keys(agentAdminDriveOverridesOf(settings) ?? {}).length;
