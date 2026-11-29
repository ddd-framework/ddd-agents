import { AGENT_RUNTIME_SETTING_NAMES, type AgentRuntimeSettingName, type AgentRuntimeSettingsValues } from "./agent-control-panel-types";

/** The six settings with every value named: a string, a number, a boolean, or null for "uses the default". */
export type RuntimeSettingsFormValues = Required<{ [Name in AgentRuntimeSettingName]: NonNullable<AgentRuntimeSettingsValues[Name]> | null }>;

/** One value of the form. */
export type RuntimeSettingValue = string | number | boolean | null;

const TEXT_SETTING_NAMES: readonly AgentRuntimeSettingName[] = ["defaultModelName", "defaultReasoningEffort", "reasoningEffortCeiling"];

/** The form values of stored settings: an absent value and an empty text are "uses the default" (null). */
export const runtimeSettingsFormValuesOf = (values: AgentRuntimeSettingsValues | null | undefined): RuntimeSettingsFormValues => {
  const textOf = (value: string | null | undefined): string | null => (typeof value === "string" && value.trim() !== "" ? value.trim() : null);
  return {
    defaultModelName: textOf(values?.defaultModelName),
    defaultReasoningEffort: textOf(values?.defaultReasoningEffort),
    reasoningEffortCeiling: textOf(values?.reasoningEffortCeiling),
    compactionTriggerTokens: typeof values?.compactionTriggerTokens === "number" && Number.isFinite(values.compactionTriggerTokens) ? values.compactionTriggerTokens : null,
    storeRequestSnapshot: typeof values?.storeRequestSnapshot === "boolean" ? values.storeRequestSnapshot : null,
    decisionModelEnabled: typeof values?.decisionModelEnabled === "boolean" ? values.decisionModelEnabled : null,
  };
};

/** Whether a setting has no value of its own, so the package's or the configuration's default applies. */
export const usesRuntimeSettingDefault = (values: RuntimeSettingsFormValues, name: AgentRuntimeSettingName): boolean => values[name] === null;

/** One setting that differs between the stored values and the form. */
export interface RuntimeSettingChangeEntry {
  name: AgentRuntimeSettingName;
  /** The stored value; null = the default applied. */
  from: RuntimeSettingValue;
  /** The value to store; null = back to the default. */
  to: RuntimeSettingValue;
}

/** The settings whose form value differs from the stored one, in display order. */
export const diffRuntimeSettings = (stored: RuntimeSettingsFormValues, edited: RuntimeSettingsFormValues): RuntimeSettingChangeEntry[] =>
  AGENT_RUNTIME_SETTING_NAMES.filter((name) => stored[name] !== edited[name]).map((name) => ({ name, from: stored[name], to: edited[name] }));

/** What stops a save: a compaction trigger that is no whole number or lies outside the allowed range. */
export type RuntimeSettingsProblem = "compactionTriggerNotWhole" | "compactionTriggerTooSmall" | "compactionTriggerTooLarge" | "effortAboveCeiling";

export interface RuntimeSettingsLimits {
  minCompactionTriggerTokens?: number;
  maxCompactionTriggerTokens?: number;
  /** The efforts in rising order (`low`, `medium`, `high`). */
  selectableReasoningEfforts?: readonly string[] | null;
}

/** The problems of the form values, by setting; empty = the values can be stored. */
export const validateRuntimeSettings = (values: RuntimeSettingsFormValues, limits: RuntimeSettingsLimits): Partial<Record<AgentRuntimeSettingName, RuntimeSettingsProblem>> => {
  const problems: Partial<Record<AgentRuntimeSettingName, RuntimeSettingsProblem>> = {};
  const trigger = values.compactionTriggerTokens;
  if (trigger !== null) {
    if (!Number.isInteger(trigger)) problems.compactionTriggerTokens = "compactionTriggerNotWhole";
    else if (limits.minCompactionTriggerTokens !== undefined && trigger < limits.minCompactionTriggerTokens) problems.compactionTriggerTokens = "compactionTriggerTooSmall";
    else if (limits.maxCompactionTriggerTokens !== undefined && trigger > limits.maxCompactionTriggerTokens) problems.compactionTriggerTokens = "compactionTriggerTooLarge";
  }
  const efforts = limits.selectableReasoningEfforts ?? [];
  const defaultPosition = values.defaultReasoningEffort !== null ? efforts.indexOf(values.defaultReasoningEffort) : -1;
  const ceilingPosition = values.reasoningEffortCeiling !== null ? efforts.indexOf(values.reasoningEffortCeiling) : -1;
  if (defaultPosition >= 0 && ceilingPosition >= 0 && defaultPosition > ceilingPosition) problems.defaultReasoningEffort = "effortAboveCeiling";
  return problems;
};

/** The digits of a typed compaction trigger as a number; null for an empty field, `NaN` for anything else. */
export const parseCompactionTriggerText = (text: string): number | null => {
  const trimmed = text.trim();
  if (trimmed === "") return null;
  return /^\d+$/.test(trimmed) ? Number(trimmed) : Number.NaN;
};

/**
 * A value as the change log stores it (`AgentRuntimeSettingsValues::getValueAsText`): `true` / `false` for a switch,
 * the text of everything else, null for "uses the default".
 */
export const runtimeSettingValueAsText = (value: RuntimeSettingValue | undefined): string | null => {
  if (value === null || value === undefined || value === "") return null;
  return typeof value === "boolean" ? (value ? "true" : "false") : String(value);
};

/** Whether a setting is a switch (its change-log text is `true` or `false`). */
export const isRuntimeSettingSwitch = (name: string): boolean => name === "storeRequestSnapshot" || name === "decisionModelEnabled";

/** Whether a name is one of the six settings. */
export const isRuntimeSettingName = (name: string | null | undefined): name is AgentRuntimeSettingName => AGENT_RUNTIME_SETTING_NAMES.includes(name as AgentRuntimeSettingName);

/** Whether a setting holds a text (a model name, an effort). */
export const isRuntimeSettingText = (name: AgentRuntimeSettingName): boolean => TEXT_SETTING_NAMES.includes(name);
