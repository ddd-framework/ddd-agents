import { textKey } from "../provider/text-key";
import type { AgentContextSegment, AgentContextSegmentType } from "./agent-inspect-context-types";
import { AGENT_CONTEXT_TEXT_CONTEXT, type AgentContextCompositionEntry } from "./context-composition-grouping";
import { agentContextCompactionNodesOf, agentContextSegmentLabelOf, isKnownAgentContextSegmentType } from "./context-segment-labels";

/**
 * A translate function as the context names take it: the English text key and its options (the admin UI's
 * `useTranslate().t`; in the chat, the host's texts with the ICU plurals filled by `formatAgentContextPluralText`).
 */
export type AgentContextTranslateFn = (
  text: string,
  options?: { context?: string; count?: number; replacements?: Record<string, string | number> },
) => string;

const ICU_PLURAL = /\{\s*count\s*,\s*plural\s*,((?:[^{}]|\{[^{}]*\})*)\}/;
const ICU_BRANCH = /(=\d+|zero|one|two|few|many|other)\s*\{([^{}]*)\}/g;

/**
 * The branch of an ICU plural message (`{count, plural, one {# skill} other {# skills}}`) for `count`, with `#` filled:
 * an exact branch (`=0`) first, then `one` for 1, else `other`. Text around the message stays; a text without one stays
 * as it is.
 */
export const formatAgentContextPluralText = (message: string, count: number): string =>
  message.replace(ICU_PLURAL, (whole, branchText: string) => {
    const branches = new Map<string, string>();
    for (const branch of branchText.matchAll(ICU_BRANCH)) branches.set(branch[1]!, branch[2]!);
    const chosen = branches.get(`=${count}`) ?? (count === 1 ? branches.get("one") : undefined) ?? branches.get("other");
    return chosen === undefined ? whole : chosen.replace(/#/g, String(count));
  });

/** The translation context of the segment names. */
export const AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT = "agent-context-segment";

/**
 * The name of every segment type as an English text key (translated with `AGENT_CONTEXT_SEGMENT_TEXT_CONTEXT`). The
 * types that name a count (offered skills, tool schemas) are ICU plural messages filled with `count`; provenance
 * (purpose, loaded skills, compaction nodes) is added in `translateAgentContextSegmentLabel`. The wire carries the
 * type and its provenance only; the backend's own `label` stays the technical name for an unknown type.
 */
export const AGENT_CONTEXT_SEGMENT_TYPE_TEXTS: Readonly<Record<AgentContextSegmentType, string>> = {
  BASE_PROMPT: textKey("System prompt", "agent-context-segment"),
  SUB_AGENT_DIRECTIVE: textKey("Sub-agent directive", "agent-context-segment"),
  PURPOSE_DIRECTIVE: textKey("Conversation purpose directive", "agent-context-segment"),
  CONVERSATION_SUBJECT: textKey("Record of this conversation (subject)", "agent-context-segment"),
  SCHEDULED_RUN_DIRECTIVE: textKey("Scheduled run directive", "agent-context-segment"),
  TIME_RULE: textKey("Time rule (time zone)", "agent-context-segment"),
  OWNER_PRESENCE: textKey("Owner presence (who the agent is talking to)", "agent-context-segment"),
  MEMORY_DIRECTIVES: textKey("Standing instructions (memory)", "agent-context-segment"),
  EPISODIC_HISTORY: textKey("Recent sessions (episodic history)", "agent-context-segment"),
  DAY_CONTEXT: textKey("Day context (what the application noted for the day)", "agent-context-segment"),
  LOCAL_SITUATION: textKey("Local situation (what goes on around the space)", "agent-context-segment"),
  PRODUCT_CAPABILITIES: textKey("Product plan & capabilities", "agent-context-segment"),
  RESTRICTED_CAPABILITIES: textKey("Restricted for this user (account rights)", "agent-context-segment"),
  AI_BUDGET_AWARENESS: textKey("AI budget awareness", "agent-context-segment"),
  SKILL_CATALOG: textKey("{count, plural, one {Skill catalog (# skill offered)} other {Skill catalog (# skills offered)}}", "agent-context-segment"),
  LOADED_SKILLS: textKey("Loaded skills", "agent-context-segment"),
  QUERY_OPTIONS_SYNTAX: textKey("QueryOptions syntax", "agent-context-segment"),
  SHARED_PARAMS: textKey("Shared request parameters", "agent-context-segment"),
  ALREADY_FETCHED_READS: textKey("Data already fetched (reuse)", "agent-context-segment"),
  TASK_PLAN: textKey("Task plan", "agent-context-segment"),
  ANSWER_CONTRACT: textKey("Answer contract (completed writes)", "agent-context-segment"),
  COMPACTION_SUMMARY: textKey("Compaction summary", "agent-context-segment"),
  META_TOOL_SCHEMAS: textKey("{count, plural, one {Meta tool schemas (# tool)} other {Meta tool schemas (# tools)}}", "agent-context-segment"),
  TOOL_SCHEMAS: textKey("{count, plural, one {Skill tool schemas (# tool)} other {Skill tool schemas (# tools)}}", "agent-context-segment"),
  USER_MESSAGE: textKey("User message", "agent-context-segment"),
  ASSISTANT_MESSAGE: textKey("Assistant reply", "agent-context-segment"),
  TOOL_CALL: textKey("Tool call", "agent-context-segment"),
  TOOL_RESULT: textKey("Tool result", "agent-context-segment"),
  SIGNAL: textKey("Signal", "agent-context-segment"),
  REPLY_LANGUAGE_CUE: textKey("Reply-language cue", "agent-context-segment"),
};

const PURPOSE_WITH_NAME = textKey("Conversation purpose directive: %purpose%", "agent-context-segment");
const PURPOSE_WITH_PARENT = textKey("Conversation purpose directive: %purpose% (inherits %parent%)", "agent-context-segment");
const LOADED_SKILLS_WITH_NAMES = textKey("Loaded skills: %skills%", "agent-context-segment");
const SKILL_SECTIONS = textKey("sections: %sections%", "agent-context-segment");

const hasEntries = (list: readonly string[] | null | undefined): list is readonly string[] => Array.isArray(list) && list.length > 0;

/**
 * The name of a segment in the viewer's language: the type's text, its count and its provenance (names stay as they
 * are). A type the admin does not know keeps the backend's label.
 */
export const translateAgentContextSegmentLabel = (segment: AgentContextSegment, t: AgentContextTranslateFn): string => {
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
export const translateAgentContextEntryLabel = (entry: AgentContextCompositionEntry, t: AgentContextTranslateFn): string => {
  if (entry.isTextKey) return t(entry.label, { context: AGENT_CONTEXT_TEXT_CONTEXT });
  const firstSegment = entry.segments[0];
  return firstSegment !== undefined ? translateAgentContextSegmentLabel(firstSegment, t) : entry.label;
};
