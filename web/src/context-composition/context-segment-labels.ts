import { AGENT_CONTEXT_SEGMENT_TYPES, type AgentContextCompactionNode, type AgentContextSegment, type AgentContextSegmentType } from "./agent-inspect-context-types";

/**
 * The label of every segment type for a backend that does not send `label` yet: the fixed part of what the backend's
 * `AgentContextSegment::getLabel()` writes. The types whose label carries provenance (purpose, skills, compaction
 * nodes) get it added in `agentContextSegmentLabelOf`. Technical names, like the backend's own label (the copied text
 * carries them); the screens show the translated names of `translateAgentContextSegmentLabel`.
 */
export const AGENT_CONTEXT_SEGMENT_TYPE_LABELS: Readonly<Record<AgentContextSegmentType, string>> = {
  BASE_PROMPT: "System prompt",
  SUB_AGENT_DIRECTIVE: "Sub-agent directive",
  PURPOSE_DIRECTIVE: "Conversation purpose directive",
  CONVERSATION_SUBJECT: "Record of this conversation (subject)",
  SCHEDULED_RUN_DIRECTIVE: "Scheduled run directive",
  TIME_RULE: "Time rule",
  OWNER_PRESENCE: "Owner presence (who the agent is talking to)",
  MEMORY_DIRECTIVES: "Standing instructions (memory)",
  EPISODIC_HISTORY: "Recent sessions (episodic history)",
  DAY_CONTEXT: "Day context (what the application noted for the day)",
  LOCAL_SITUATION: "Local situation (what goes on around the space)",
  PRODUCT_CAPABILITIES: "Product plan & capabilities",
  RESTRICTED_CAPABILITIES: "Restricted for this user (account rights)",
  AI_BUDGET_AWARENESS: "AI budget awareness",
  SKILL_CATALOG: "Skill catalog",
  LOADED_SKILLS: "Loaded skills",
  QUERY_OPTIONS_SYNTAX: "QueryOptions syntax",
  SHARED_PARAMS: "Shared request parameters",
  ALREADY_FETCHED_READS: "Data already fetched (reuse)",
  TASK_PLAN: "Task plan",
  ANSWER_CONTRACT: "Answer contract (completed writes)",
  COMPACTION_SUMMARY: "Compaction summary",
  META_TOOL_SCHEMAS: "Meta tool schemas",
  TOOL_SCHEMAS: "Skill tool schemas",
  USER_MESSAGE: "User message",
  ASSISTANT_MESSAGE: "Assistant reply",
  TOOL_CALL: "Tool call",
  TOOL_RESULT: "Tool result",
  SIGNAL: "Signal",
  REPLY_LANGUAGE_CUE: "Reply-language cue",
};

const KNOWN_TYPES: ReadonlySet<string> = new Set(AGENT_CONTEXT_SEGMENT_TYPES);

/** True for a type of `AGENT_CONTEXT_SEGMENT_TYPES`. */
export const isKnownAgentContextSegmentType = (type: string): type is AgentContextSegmentType => KNOWN_TYPES.has(type);

/** The cover nodes of a compaction segment, whether they arrive as a set (`elements`) or as a list. */
export const agentContextCompactionNodesOf = (segment: AgentContextSegment): AgentContextCompactionNode[] => {
  const nodes = segment.compactionNodes;
  if (Array.isArray(nodes)) return nodes;
  return nodes?.elements ?? [];
};

/** The variants of a segment as `dimension → value`; an empty list (how an empty map arrives) gives none. */
export const agentContextSegmentVariantsOf = (segment: AgentContextSegment): Record<string, string> => {
  const variants = segment.variants;
  if (variants === null || variants === undefined || Array.isArray(variants)) return {};
  return Object.fromEntries(Object.entries(variants).filter((entry): entry is [string, string] => typeof entry[1] === "string"));
};

const hasEntries = (list: readonly string[] | null | undefined): list is readonly string[] => Array.isArray(list) && list.length > 0;

/** The label built from the type and the provenance, as the backend builds it; an unknown type is its own label. */
export const buildAgentContextSegmentFallbackLabel = (segment: AgentContextSegment): string => {
  const type = segment.type;
  if (!isKnownAgentContextSegmentType(type)) return type === "" ? "Segment" : type;
  const base = AGENT_CONTEXT_SEGMENT_TYPE_LABELS[type];
  switch (type) {
    case "PURPOSE_DIRECTIVE":
      return `${base}${segment.purposeName ? `: ${segment.purposeName}` : ""}${segment.purposeInheritsFromName ? ` (inherits ${segment.purposeInheritsFromName})` : ""}`;
    case "SKILL_CATALOG":
      return `${base} (${segment.skillNames?.length ?? 0} offered)`;
    case "META_TOOL_SCHEMAS":
    case "TOOL_SCHEMAS":
      return `${base} (${segment.skillNames?.length ?? 0})`;
    case "LOADED_SKILLS":
      return `${hasEntries(segment.skillNames) ? `${base}: ${segment.skillNames.join(", ")}` : base}${hasEntries(segment.skillSectionIds) ? ` · sections: ${segment.skillSectionIds.join(", ")}` : ""}`;
    case "COMPACTION_SUMMARY": {
      const nodes = agentContextCompactionNodesOf(segment);
      if (nodes.length === 0) return base;
      return `${base} · ${nodes.map((node) => `L${node.level ?? 0} [${node.coveredFromMessageIndex ?? 0}–${node.coveredToMessageIndex ?? 0}]`).join(" · ")}`;
    }
    default:
      return base;
  }
};

/** The label of a segment: the backend's `label` when it sends one, else the label built from type and provenance. */
export const agentContextSegmentLabelOf = (segment: AgentContextSegment): string => {
  const label = typeof segment.label === "string" ? segment.label.trim() : "";
  return label !== "" ? label : buildAgentContextSegmentFallbackLabel(segment);
};
