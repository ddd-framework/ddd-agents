import { describe, expect, it } from "vitest";
import { SERIES_FILL_CLASS_NAMES } from "../admin/blocks/series-fill-classes";
import { AGENT_CONTEXT_SEGMENT_TYPES, type AgentContextSegment } from "./agent-inspect-context-types";
import {
  agentContextSegmentViewsToText,
  buildAgentContextCompositionEntries,
  buildAgentContextEntrySegmentViews,
  buildAgentContextSegmentViews,
  orderedAgentContextSegmentsOf,
  summarizeAgentContextComposition,
} from "./context-composition-grouping";
import { sampleContextCompositionResponse } from "./context-composition.spec-helper";
import {
  AGENT_CONTEXT_FAMILY_FILL_SLOTS,
  AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES,
  agentContextFamilyFillClassNameOf,
  agentContextSegmentFamilyOf,
} from "./context-segment-families";
import {
  AGENT_CONTEXT_SEGMENT_TYPE_LABELS,
  agentContextSegmentLabelOf,
  agentContextSegmentVariantsOf,
  buildAgentContextSegmentFallbackLabel,
  isKnownAgentContextSegmentType,
} from "./context-segment-labels";

/** The cases of the backend's segment type enum, written out here: the maps below must cover exactly these. */
const BACKEND_SEGMENT_TYPES = [
  "BASE_PROMPT",
  "SUB_AGENT_DIRECTIVE",
  "PURPOSE_DIRECTIVE",
  "CONVERSATION_SUBJECT",
  "SCHEDULED_RUN_DIRECTIVE",
  "TIME_RULE",
  "OWNER_PRESENCE",
  "MEMORY_DIRECTIVES",
  "EPISODIC_HISTORY",
  "DAY_CONTEXT",
  "LOCAL_SITUATION",
  "PRODUCT_CAPABILITIES",
  "RESTRICTED_CAPABILITIES",
  "AI_BUDGET_AWARENESS",
  "SKILL_CATALOG",
  "LOADED_SKILLS",
  "QUERY_OPTIONS_SYNTAX",
  "SHARED_PARAMS",
  "ALREADY_FETCHED_READS",
  "TASK_PLAN",
  "ANSWER_CONTRACT",
  "COMPACTION_SUMMARY",
  "META_TOOL_SCHEMAS",
  "TOOL_SCHEMAS",
  "USER_MESSAGE",
  "ASSISTANT_MESSAGE",
  "TOOL_CALL",
  "TOOL_RESULT",
  "SIGNAL",
  "REPLY_LANGUAGE_CUE",
];

describe("the label fallback of the context segments", () => {
  it("knows the 30 segment types of the backend, no more and no fewer", () => {
    expect(BACKEND_SEGMENT_TYPES).toHaveLength(30);
    expect([...AGENT_CONTEXT_SEGMENT_TYPES]).toEqual(BACKEND_SEGMENT_TYPES);
    expect(Object.keys(AGENT_CONTEXT_SEGMENT_TYPE_LABELS).sort()).toEqual([...BACKEND_SEGMENT_TYPES].sort());
    expect(Object.keys(AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES).sort()).toEqual([...BACKEND_SEGMENT_TYPES].sort());
  });

  it("has a label of its own for every type", () => {
    const labels = BACKEND_SEGMENT_TYPES.map((type) => buildAgentContextSegmentFallbackLabel({ type }));
    for (const [index, label] of labels.entries()) {
      expect(label.trim()).not.toBe("");
      expect(label).not.toBe(BACKEND_SEGMENT_TYPES[index]);
    }
    expect(new Set(AGENT_CONTEXT_SEGMENT_TYPE_LABELS ? Object.values(AGENT_CONTEXT_SEGMENT_TYPE_LABELS) : []).size).toBe(30);
  });

  it("takes the backend's label when it is sent, else builds it from type and provenance", () => {
    expect(agentContextSegmentLabelOf({ type: "TIME_RULE", label: "Time rule (business zone)" })).toBe("Time rule (business zone)");
    expect(agentContextSegmentLabelOf({ type: "TIME_RULE", label: "  " })).toBe("Time rule");
    expect(agentContextSegmentLabelOf({ type: "TIME_RULE", label: null })).toBe("Time rule");
    expect(agentContextSegmentLabelOf({ type: "BASE_PROMPT" })).toBe("System prompt");
  });

  it("adds the provenance the backend adds", () => {
    expect(buildAgentContextSegmentFallbackLabel({ type: "PURPOSE_DIRECTIVE", purposeName: "Reports.Daily", purposeInheritsFromName: "Reports.Base" })).toBe(
      "Conversation purpose directive: Reports.Daily (inherits Reports.Base)",
    );
    expect(buildAgentContextSegmentFallbackLabel({ type: "SKILL_CATALOG", skillNames: ["A", "B", "C"] })).toBe("Skill catalog (3 offered)");
    expect(buildAgentContextSegmentFallbackLabel({ type: "META_TOOL_SCHEMAS", skillNames: ["a", "b"] })).toBe("Meta tool schemas (2)");
    expect(buildAgentContextSegmentFallbackLabel({ type: "TOOL_SCHEMAS" })).toBe("Skill tool schemas (0)");
    expect(buildAgentContextSegmentFallbackLabel({ type: "LOADED_SKILLS", skillNames: ["Reports.Overview"], skillSectionIds: ["Reports.Overview[plan=pro]"] })).toBe(
      "Loaded skills: Reports.Overview · sections: Reports.Overview[plan=pro]",
    );
    expect(buildAgentContextSegmentFallbackLabel({ type: "LOADED_SKILLS", skillNames: [] })).toBe("Loaded skills");
    const nodes = [
      { level: 2, coveredFromMessageIndex: 0, coveredToMessageIndex: 11 },
      { level: 1, coveredFromMessageIndex: 12, coveredToMessageIndex: 17 },
    ];
    expect(buildAgentContextSegmentFallbackLabel({ type: "COMPACTION_SUMMARY", compactionNodes: { elements: nodes } })).toBe("Compaction summary · L2 [0–11] · L1 [12–17]");
    expect(buildAgentContextSegmentFallbackLabel({ type: "COMPACTION_SUMMARY", compactionNodes: nodes })).toBe("Compaction summary · L2 [0–11] · L1 [12–17]");
    expect(buildAgentContextSegmentFallbackLabel({ type: "COMPACTION_SUMMARY", compactionNodes: null })).toBe("Compaction summary");
  });

  it("shows a type it does not know under its own name, in the neutral family", () => {
    expect(isKnownAgentContextSegmentType("FUTURE_SEGMENT")).toBe(false);
    expect(agentContextSegmentLabelOf({ type: "FUTURE_SEGMENT" })).toBe("FUTURE_SEGMENT");
    expect(agentContextSegmentFamilyOf("FUTURE_SEGMENT")).toBe("signals");
  });

  it("reads variants as a map, and an empty list as none", () => {
    expect(agentContextSegmentVariantsOf({ type: "LOADED_SKILLS", variants: { plan: "pro(account)" } })).toEqual({ plan: "pro(account)" });
    expect(agentContextSegmentVariantsOf({ type: "LOADED_SKILLS", variants: [] })).toEqual({});
    expect(agentContextSegmentVariantsOf({ type: "LOADED_SKILLS" })).toEqual({});
  });
});

describe("the colour families of the context segments", () => {
  it("gives the ten families ten different fill slots", () => {
    const slots = Object.values(AGENT_CONTEXT_FAMILY_FILL_SLOTS);
    expect(slots).toHaveLength(10);
    expect(new Set(slots).size).toBe(10);
  });

  it("puts every type into the family of its group", () => {
    expect(agentContextSegmentFamilyOf("BASE_PROMPT")).toBe("system");
    expect(agentContextSegmentFamilyOf("LOADED_SKILLS")).toBe("skills");
    expect(agentContextSegmentFamilyOf("META_TOOL_SCHEMAS")).toBe("toolSchemas");
    expect(agentContextSegmentFamilyOf("COMPACTION_SUMMARY")).toBe("compaction");
    expect(agentContextSegmentFamilyOf("ALREADY_FETCHED_READS")).toBe("fetchedReads");
    expect(["USER_MESSAGE", "ASSISTANT_MESSAGE", "TOOL_CALL", "TOOL_RESULT", "SIGNAL"].map(agentContextSegmentFamilyOf)).toEqual(["user", "assistant", "toolCalls", "toolResults", "signals"]);
  });

  it("steps the fill within a family", () => {
    expect([0, 1, 2].map((position) => agentContextFamilyFillClassNameOf("system", position))).toEqual([...SERIES_FILL_CLASS_NAMES.series4]);
  });
});

describe("grouping a context composition", () => {
  const composition = sampleContextCompositionResponse().contextComposition;

  it("keeps the structural segments single and groups the message tail by role, in the fixed order", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    expect(entries.map((entry) => [entry.label, entry.segmentCount, entry.tokenCount])).toEqual([
      ["System prompt", 1, 11_361],
      ["Time rule (space zone)", 1, 15],
      ["Skill catalog (2 offered)", 1, 300],
      ["Loaded skills: Reports.Overview", 1, 1_032],
      ["Compaction summary · L1 [0–11]", 1, 640],
      ["Meta tool schemas (9)", 1, 6_557],
      ["Skill tool schemas (8)", 1, 6_934],
      ["User messages", 1, 34],
      ["Assistant replies", 1, 80],
      ["Tool calls", 2, 230],
      ["Tool results", 2, 1_600],
      ["Signals", 1, 60],
      ["Reply-language cue", 1, 132],
    ]);
    expect(entries.filter((entry) => entry.isTailGroup).map((entry) => entry.key)).toEqual([
      "tail-USER_MESSAGE",
      "tail-ASSISTANT_MESSAGE",
      "tail-TOOL_CALL",
      "tail-TOOL_RESULT",
      "tail-SIGNAL",
      "tail-REPLY_LANGUAGE_CUE",
    ]);
  });

  it("marks a role group name as a text key and keeps a segment label as it is", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    expect(entries.find((entry) => entry.key === "tail-TOOL_CALL")).toMatchObject({ isTextKey: true, label: "Tool calls", type: "TOOL_CALL" });
    expect(entries.find((entry) => entry.key === "tail-REPLY_LANGUAGE_CUE")).toMatchObject({ isTextKey: false, label: "Reply-language cue" });
    expect(entries[0]).toMatchObject({ isTextKey: false, isTailGroup: false });
  });

  it("holds the messages of a role in their order", () => {
    const toolCalls = buildAgentContextCompositionEntries(composition).find((entry) => entry.key === "tail-TOOL_CALL");
    expect(toolCalls?.segments.map((segment) => segment.sourceMessageIndex)).toEqual([13, 17]);
  });

  it("marks a group as an estimate when one of its messages is one", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    // one tool result is exact, the other an estimate
    expect(entries.find((entry) => entry.key === "tail-TOOL_RESULT")?.isEstimate).toBe(true);
    const exact = buildAgentContextCompositionEntries({ messageSegments: [{ type: "TOOL_RESULT", tokenCount: 5, tokenCountIsEstimate: false }] });
    expect(exact[0]?.isEstimate).toBe(false);
  });

  it("colours by family and steps neighbours of one family", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    // system prompt and time rule are both of the system family
    expect(entries.slice(0, 2).map((entry) => entry.colorClassName)).toEqual([SERIES_FILL_CLASS_NAMES.series4[0], SERIES_FILL_CLASS_NAMES.series4[1]]);
    expect(entries.slice(5, 7).map((entry) => entry.colorClassName)).toEqual([SERIES_FILL_CLASS_NAMES.neutral[0], SERIES_FILL_CLASS_NAMES.neutral[1]]);
    // signals and the reply-language cue share the signals family
    expect(entries.slice(-2).map((entry) => entry.colorClassName)).toEqual([SERIES_FILL_CLASS_NAMES.ink[0], SERIES_FILL_CLASS_NAMES.ink[1]]);
  });

  it("counts segments, raw messages and tokens for the summary line", () => {
    expect(summarizeAgentContextComposition(composition)).toEqual({ segmentCount: 15, messageSegmentCount: 8, totalTokens: 28_975, isEstimate: true });
    expect(summarizeAgentContextComposition(null)).toEqual({ segmentCount: 0, messageSegmentCount: 0, totalTokens: 0, isEstimate: false });
  });

  it("lists the whole context in reading order, each wire message in its group's colour", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    const views = buildAgentContextSegmentViews(composition, entries);
    expect(views).toHaveLength(15);
    expect(views.map((view) => view.segment)).toEqual(orderedAgentContextSegmentsOf(composition));
    const toolCallColor = entries.find((entry) => entry.key === "tail-TOOL_CALL")?.colorClassName;
    expect(views.filter((view) => view.segment.type === "TOOL_CALL").map((view) => view.colorClassName)).toEqual([toolCallColor, toolCallColor]);
    expect(views[7]).toMatchObject({ label: "User message", text: "Show me the report." });
  });

  it("copies one segment as it is and several under a heading each", () => {
    const entries = buildAgentContextCompositionEntries(composition);
    const first = entries[0];
    const toolCalls = entries.find((entry) => entry.key === "tail-TOOL_CALL");
    expect(first && agentContextSegmentViewsToText(buildAgentContextEntrySegmentViews(first))).toBe("# Agent\n\nYou are the assistant.");
    expect(toolCalls && agentContextSegmentViewsToText(buildAgentContextEntrySegmentViews(toolCalls))).toBe(
      '===== Tool call =====\n{"name":"readReport","arguments":{"id":4}}\n\n===== Tool call =====\n{"name":"readReport","arguments":{"id":5}}',
    );
  });

  it("gives no entries for a composition without segments, and ignores counts that are not numbers", () => {
    expect(buildAgentContextCompositionEntries({ isUnavailable: true })).toEqual([]);
    const odd: AgentContextSegment[] = [{ type: "USER_MESSAGE", tokenCount: null }, { type: "USER_MESSAGE", tokenCount: -3 }];
    expect(buildAgentContextCompositionEntries({ messageSegments: odd })[0]).toMatchObject({ tokenCount: 0, segmentCount: 2 });
  });
});
