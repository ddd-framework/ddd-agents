import { setTranslations, translateText, translationKeyOf } from "@mgamadeus/ddd-admin-ui/i18n";
import { afterEach, describe, expect, it } from "vitest";
import { AGENT_CONTEXT_SEGMENT_TYPES } from "./agent-inspect-context-types";
import { buildAgentContextCompositionEntries } from "./context-composition-grouping";
import { sampleContextCompositionResponse } from "./context-composition.spec-helper";
import {
  AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT,
  AGENT_CONTEXT_SEGMENT_TYPE_TEXTS,
  translateAgentContextEntryLabel,
  translateAgentContextSegmentLabel,
} from "./context-segment-label-texts";

afterEach(() => setTranslations("en", "INFORMAL", {}));

/** The names of the context segments are text keys of the web, built from the type and its provenance, never the backend's English label. */
describe("the translated names of the context segments", () => {
  it("has a text for every segment type", () => {
    expect(Object.keys(AGENT_CONTEXT_SEGMENT_TYPE_TEXTS).sort()).toEqual([...AGENT_CONTEXT_SEGMENT_TYPES].sort());
  });

  it("reads in English from the type alone, the backend's label left aside", () => {
    expect(translateAgentContextSegmentLabel({ type: "TIME_RULE", label: "Time rule (platform zone)" }, translateText)).toBe("Time rule (time zone)");
    expect(translateAgentContextSegmentLabel({ type: "OWNER_PRESENCE" }, translateText)).toBe("Owner presence (who the agent is talking to)");
  });

  it("fills the counts as ICU plurals", () => {
    const names = Array.from({ length: 29 }, (_, index) => `Skill${index}`);
    expect(translateAgentContextSegmentLabel({ type: "SKILL_CATALOG", skillNames: names }, translateText)).toBe("Skill catalog (29 skills offered)");
    expect(translateAgentContextSegmentLabel({ type: "SKILL_CATALOG", skillNames: ["A"] }, translateText)).toBe("Skill catalog (1 skill offered)");
    expect(translateAgentContextSegmentLabel({ type: "META_TOOL_SCHEMAS", skillNames: names.slice(0, 10) }, translateText)).toBe("Meta tool schemas (10 tools)");
    expect(translateAgentContextSegmentLabel({ type: "TOOL_SCHEMAS" }, translateText)).toBe("Skill tool schemas (0 tools)");
  });

  it("keeps the provenance as it is", () => {
    expect(translateAgentContextSegmentLabel({ type: "PURPOSE_DIRECTIVE", purposeName: "Reports.Daily", purposeInheritsFromName: "Reports.Base" }, translateText)).toBe(
      "Conversation purpose directive: Reports.Daily (inherits Reports.Base)",
    );
    expect(translateAgentContextSegmentLabel({ type: "LOADED_SKILLS", skillNames: ["Reports.Overview"], skillSectionIds: ["Reports.Overview[plan=pro]"] }, translateText)).toBe(
      "Loaded skills: Reports.Overview · sections: Reports.Overview[plan=pro]",
    );
    const nodes = [{ level: 2, coveredFromMessageIndex: 0, coveredToMessageIndex: 11 }];
    expect(translateAgentContextSegmentLabel({ type: "COMPACTION_SUMMARY", compactionNodes: nodes }, translateText)).toBe("Compaction summary · L2 [0–11]");
  });

  it("keeps the backend's label for a type it does not know", () => {
    expect(translateAgentContextSegmentLabel({ type: "FUTURE_SEGMENT", label: "Future part" }, translateText)).toBe("Future part");
  });

  it("translates through the store with the segment context", () => {
    const pluralKey = AGENT_CONTEXT_SEGMENT_TYPE_TEXTS.SKILL_CATALOG;
    setTranslations("de", "INFORMAL", {
      [translationKeyOf("System prompt", AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT)]: "Systemprompt",
      [translationKeyOf(pluralKey, AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT)]: "{count, plural, one {Skill-Katalog (# Skill angeboten)} other {Skill-Katalog (# Skills angeboten)}}",
      [translationKeyOf("Tool calls", "agent-context")]: "Tool-Aufrufe",
    });
    expect(translateAgentContextSegmentLabel({ type: "BASE_PROMPT", label: "System prompt" }, translateText)).toBe("Systemprompt");
    expect(translateAgentContextSegmentLabel({ type: "SKILL_CATALOG", skillNames: ["A", "B"] }, translateText)).toBe("Skill-Katalog (2 Skills angeboten)");
    const entries = buildAgentContextCompositionEntries(sampleContextCompositionResponse().contextComposition);
    const toolCalls = entries.find((entry) => entry.key === "tail-TOOL_CALL");
    expect(toolCalls && translateAgentContextEntryLabel(toolCalls, translateText)).toBe("Tool-Aufrufe");
    expect(translateAgentContextEntryLabel(entries[0], translateText)).toBe("Systemprompt");
  });
});
