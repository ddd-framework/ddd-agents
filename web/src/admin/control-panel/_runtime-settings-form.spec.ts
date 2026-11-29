import { describe, expect, it } from "vitest";
import {
  diffRuntimeSettings,
  isRuntimeSettingName,
  isRuntimeSettingSwitch,
  parseCompactionTriggerText,
  runtimeSettingsFormValuesOf,
  runtimeSettingValueAsText,
  usesRuntimeSettingDefault,
  validateRuntimeSettings,
} from "./runtime-settings-form";
import { buildAgentRuntimeSettingsBody } from "./agent-control-panel-api";

const LIMITS = { minCompactionTriggerTokens: 8_000, maxCompactionTriggerTokens: 2_000_000, selectableReasoningEfforts: ["low", "medium", "high"] };

describe("runtime settings form", () => {
  it("reads absent values and empty texts as “uses the default”", () => {
    // how the server answers when nothing is stored: an object without the six keys
    const empty = runtimeSettingsFormValuesOf({});
    expect(empty).toEqual({ defaultModelName: null, defaultReasoningEffort: null, reasoningEffortCeiling: null, compactionTriggerTokens: null, storeRequestSnapshot: null, decisionModelEnabled: null });
    expect(runtimeSettingsFormValuesOf(null)).toEqual(empty);
    expect(runtimeSettingsFormValuesOf({ defaultModelName: "  " }).defaultModelName).toBeNull();
    expect(usesRuntimeSettingDefault(empty, "defaultModelName")).toBe(true);
  });

  it("keeps a stored false apart from “uses the default”", () => {
    const values = runtimeSettingsFormValuesOf({ storeRequestSnapshot: false, decisionModelEnabled: true, compactionTriggerTokens: 120_000 });
    expect(values.storeRequestSnapshot).toBe(false);
    expect(usesRuntimeSettingDefault(values, "storeRequestSnapshot")).toBe(false);
    expect(usesRuntimeSettingDefault(values, "decisionModelEnabled")).toBe(false);
    expect(usesRuntimeSettingDefault(values, "defaultReasoningEffort")).toBe(true);
    expect(values.compactionTriggerTokens).toBe(120_000);
  });

  it("names nothing as changed when the form equals the stored values", () => {
    const stored = runtimeSettingsFormValuesOf({ defaultModelName: "PROVIDER.MODEL_A", storeRequestSnapshot: false });
    expect(diffRuntimeSettings(stored, { ...stored })).toEqual([]);
  });

  it("names every changed setting with its old and new value, in display order", () => {
    const stored = runtimeSettingsFormValuesOf({ defaultModelName: "PROVIDER.MODEL_A", storeRequestSnapshot: false });
    const edited = { ...stored, storeRequestSnapshot: true, defaultModelName: null, compactionTriggerTokens: 90_000 };
    expect(diffRuntimeSettings(stored, edited)).toEqual([
      { name: "defaultModelName", from: "PROVIDER.MODEL_A", to: null },
      { name: "compactionTriggerTokens", from: null, to: 90_000 },
      { name: "storeRequestSnapshot", from: false, to: true },
    ]);
  });

  it("treats a switch set to the value of its default as a change: it then no longer follows the default", () => {
    const stored = runtimeSettingsFormValuesOf({});
    expect(diffRuntimeSettings(stored, { ...stored, decisionModelEnabled: true })).toEqual([{ name: "decisionModelEnabled", from: null, to: true }]);
  });

  it("refuses a compaction trigger outside the allowed range or with a fraction", () => {
    const base = runtimeSettingsFormValuesOf({});
    expect(validateRuntimeSettings(base, LIMITS)).toEqual({});
    expect(validateRuntimeSettings({ ...base, compactionTriggerTokens: 8_000 }, LIMITS)).toEqual({});
    expect(validateRuntimeSettings({ ...base, compactionTriggerTokens: 7_999 }, LIMITS)).toEqual({ compactionTriggerTokens: "compactionTriggerTooSmall" });
    expect(validateRuntimeSettings({ ...base, compactionTriggerTokens: 2_000_001 }, LIMITS)).toEqual({ compactionTriggerTokens: "compactionTriggerTooLarge" });
    expect(validateRuntimeSettings({ ...base, compactionTriggerTokens: Number.NaN }, LIMITS)).toEqual({ compactionTriggerTokens: "compactionTriggerNotWhole" });
  });

  it("refuses a default effort above the ceiling, and judges only efforts it knows", () => {
    const base = runtimeSettingsFormValuesOf({});
    expect(validateRuntimeSettings({ ...base, defaultReasoningEffort: "high", reasoningEffortCeiling: "medium" }, LIMITS)).toEqual({ defaultReasoningEffort: "effortAboveCeiling" });
    expect(validateRuntimeSettings({ ...base, defaultReasoningEffort: "medium", reasoningEffortCeiling: "medium" }, LIMITS)).toEqual({});
    expect(validateRuntimeSettings({ ...base, defaultReasoningEffort: "high" }, LIMITS)).toEqual({});
    expect(validateRuntimeSettings({ ...base, defaultReasoningEffort: "extreme", reasoningEffortCeiling: "low" }, LIMITS)).toEqual({});
  });

  it("parses a typed compaction trigger", () => {
    expect(parseCompactionTriggerText("")).toBeNull();
    expect(parseCompactionTriggerText("  ")).toBeNull();
    expect(parseCompactionTriggerText(" 120000 ")).toBe(120_000);
    expect(parseCompactionTriggerText("120.5")).toBeNaN();
    expect(parseCompactionTriggerText("12k")).toBeNaN();
  });

  it("writes a value as the change log stores it", () => {
    expect(runtimeSettingValueAsText(true)).toBe("true");
    expect(runtimeSettingValueAsText(false)).toBe("false");
    expect(runtimeSettingValueAsText(120_000)).toBe("120000");
    expect(runtimeSettingValueAsText("high")).toBe("high");
    expect(runtimeSettingValueAsText(null)).toBeNull();
    expect(runtimeSettingValueAsText("")).toBeNull();
  });

  it("knows the six settings and which of them are switches", () => {
    expect(isRuntimeSettingName("defaultModelName")).toBe(true);
    expect(isRuntimeSettingName("somethingElse")).toBe(false);
    expect(isRuntimeSettingName(null)).toBe(false);
    expect(isRuntimeSettingSwitch("storeRequestSnapshot")).toBe(true);
    expect(isRuntimeSettingSwitch("compactionTriggerTokens")).toBe(false);
  });

  it("sends all six settings, a reset one as null", () => {
    const body = buildAgentRuntimeSettingsBody({ defaultModelName: "PROVIDER.MODEL_A", storeRequestSnapshot: false });
    expect(body).toEqual({ defaultModelName: "PROVIDER.MODEL_A", defaultReasoningEffort: null, reasoningEffortCeiling: null, compactionTriggerTokens: null, storeRequestSnapshot: false, decisionModelEnabled: null });
  });
});
