import { m, type TranslateFn } from "@mgamadeus/ddd-admin-ui/i18n";
import type { AgentContextSegment, AgentContextSegmentType } from "./agent-inspect-context-types";
import { AGENT_CONTEXT_TEXT_CONTEXT, type AgentContextCompositionEntry } from "./context-composition-grouping";
import { agentContextCompactionNodesOf, agentContextSegmentLabelOf, isKnownAgentContextSegmentType } from "./context-segment-labels";

/** The translation context of the segment names. */
export const AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT = "agent-context-segment";

/**
 * The name of every segment type as an English text key (translated with `AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT`). The
 * types that name a count (offered skills, tool schemas) are ICU plural messages filled with `count`; provenance
 * (purpose, loaded skills, compaction nodes) is added in `translateAgentContextSegmentLabel`. The wire carries the
 * type and its provenance only; the backend's own `label` stays the technical name for an unknown type.
 */
export const AGENT_CONTEXT_SEGMENT_TYPE_TEXTS: Readonly<Record<AgentContextSegmentType, string>> = {
  BASE_PROMPT: m("System prompt", { context: "agent-context-segment" }),
  SUB_AGENT_DIRECTIVE: m("Sub-agent directive", { context: "agent-context-segment" }),
  PURPOSE_DIRECTIVE: m("Conversation purpose directive", { context: "agent-context-segment" }),
  CONVERSATION_SUBJECT: m("Record of this conversation (subject)", { context: "agent-context-segment" }),
  SCHEDULED_RUN_DIRECTIVE: m("Scheduled run directive", { context: "agent-context-segment" }),
  TIME_RULE: m("Time rule (time zone)", { context: "agent-context-segment" }),
  OWNER_PRESENCE: m("Owner presence (who the agent is talking to)", { context: "agent-context-segment" }),
  MEMORY_DIRECTIVES: m("Standing instructions (memory)", { context: "agent-context-segment" }),
  EPISODIC_HISTORY: m("Recent sessions (episodic history)", { context: "agent-context-segment" }),
  DAY_CONTEXT: m("Day context (what the application noted for the day)", { context: "agent-context-segment" }),
  LOCAL_SITUATION: m("Local situation (what goes on around the space)", { context: "agent-context-segment" }),
  PRODUCT_CAPABILITIES: m("Product plan & capabilities", { context: "agent-context-segment" }),
  RESTRICTED_CAPABILITIES: m("Restricted for this user (account rights)", { context: "agent-context-segment" }),
  AI_BUDGET_AWARENESS: m("AI budget awareness", { context: "agent-context-segment" }),
  SKILL_CATALOG: m("{count, plural, one {Skill catalog (# skill offered)} other {Skill catalog (# skills offered)}}", { context: "agent-context-segment" }),
  LOADED_SKILLS: m("Loaded skills", { context: "agent-context-segment" }),
  QUERY_OPTIONS_SYNTAX: m("QueryOptions syntax", { context: "agent-context-segment" }),
  SHARED_PARAMS: m("Shared request parameters", { context: "agent-context-segment" }),
  ALREADY_FETCHED_READS: m("Data already fetched (reuse)", { context: "agent-context-segment" }),
  TASK_PLAN: m("Task plan", { context: "agent-context-segment" }),
  ANSWER_CONTRACT: m("Answer contract (completed writes)", { context: "agent-context-segment" }),
  COMPACTION_SUMMARY: m("Compaction summary", { context: "agent-context-segment" }),
  META_TOOL_SCHEMAS: m("{count, plural, one {Meta tool schemas (# tool)} other {Meta tool schemas (# tools)}}", { context: "agent-context-segment" }),
  TOOL_SCHEMAS: m("{count, plural, one {Skill tool schemas (# tool)} other {Skill tool schemas (# tools)}}", { context: "agent-context-segment" }),
  USER_MESSAGE: m("User message", { context: "agent-context-segment" }),
  ASSISTANT_MESSAGE: m("Assistant reply", { context: "agent-context-segment" }),
  TOOL_CALL: m("Tool call", { context: "agent-context-segment" }),
  TOOL_RESULT: m("Tool result", { context: "agent-context-segment" }),
  SIGNAL: m("Signal", { context: "agent-context-segment" }),
  REPLY_LANGUAGE_CUE: m("Reply-language cue", { context: "agent-context-segment" }),
};

const PURPOSE_WITH_NAME = m("Conversation purpose directive: %purpose%", { context: "agent-context-segment" });
const PURPOSE_WITH_PARENT = m("Conversation purpose directive: %purpose% (inherits %parent%)", { context: "agent-context-segment" });
const LOADED_SKILLS_WITH_NAMES = m("Loaded skills: %skills%", { context: "agent-context-segment" });
const SKILL_SECTIONS = m("sections: %sections%", { context: "agent-context-segment" });

const hasEntries = (list: readonly string[] | null | undefined): list is readonly string[] => Array.isArray(list) && list.length > 0;

/**
 * The name of a segment in the viewer's language: the type's text, its count and its provenance (names stay as they
 * are). A type the admin does not know keeps the backend's label.
 */
export const translateAgentContextSegmentLabel = (segment: AgentContextSegment, t: TranslateFn): string => {
  const type = segment.type;
  if (!isKnownAgentContextSegmentType(type)) return agentContextSegmentLabelOf(segment);
  const context = AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT;
  const text = AGENT_CONTEXT_SEGMENT_TYPE_TEXTS[type];
  switch (type) {
    case "PURPOSE_DIRECTIVE": {
      if (!segment.purposeName) return t(text, { context });
      return segment.purposeInheritsFromName
        ? t(PURPOSE_WITH_PARENT, { context, replacements: { purpose: segment.purposeName, parent: segment.purposeInheritsFromName } })
        : t(PURPOSE_WITH_NAME, { context, replacements: { purpose: segment.purposeName } });
    }
    case "SKILL_CATALOG":
    case "META_TOOL_SCHEMAS":
    case "TOOL_SCHEMAS":
      return t(text, { context, count: segment.skillNames?.length ?? 0 });
    case "LOADED_SKILLS": {
      const base = hasEntries(segment.skillNames) ? t(LOADED_SKILLS_WITH_NAMES, { context, replacements: { skills: segment.skillNames.join(", ") } }) : t(text, { context });
      return hasEntries(segment.skillSectionIds) ? `${base} · ${t(SKILL_SECTIONS, { context, replacements: { sections: segment.skillSectionIds.join(", ") } })}` : base;
    }
    case "COMPACTION_SUMMARY": {
      const nodes = agentContextCompactionNodesOf(segment);
      const base = t(text, { context });
      if (nodes.length === 0) return base;
      return `${base} · ${nodes.map((node) => `L${node.level ?? 0} [${node.coveredFromMessageIndex ?? 0}–${node.coveredToMessageIndex ?? 0}]`).join(" · ")}`;
    }
    default:
      return t(text, { context });
  }
};

/** The name of a bar entry in the viewer's language: a role group's text key, else the name of its first segment. */
export const translateAgentContextEntryLabel = (entry: AgentContextCompositionEntry, t: TranslateFn): string => {
  if (entry.isTextKey) return t(entry.label, { context: AGENT_CONTEXT_TEXT_CONTEXT });
  const firstSegment = entry.segments[0];
  return firstSegment !== undefined ? translateAgentContextSegmentLabel(firstSegment, t) : entry.label;
};
