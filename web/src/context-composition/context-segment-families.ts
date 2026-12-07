import { type SeriesFillSlot, seriesFillClassNameOf } from "../admin/blocks/series-fill-classes";
import type { AgentContextSegmentType } from "./agent-inspect-context-types";
import { isKnownAgentContextSegmentType } from "./context-segment-labels";

/** The colour families of a model call's context: one hue per family, shared by the bar, the legend and the modal. */
export type AgentContextSegmentFamily =
  | "system"
  | "skills"
  | "toolSchemas"
  | "compaction"
  | "fetchedReads"
  | "user"
  | "assistant"
  | "toolCalls"
  | "toolResults"
  | "signals";

/**
 * The fill slot of every family, defined once. Eight families take the host's categorical series colours; the tool
 * schemas (a large, constant block) and the platform's own signals and cues take the two neutral slots.
 */
export const AGENT_CONTEXT_FAMILY_FILL_SLOTS: Readonly<Record<AgentContextSegmentFamily, SeriesFillSlot>> = {
  system: "series4",
  skills: "series7",
  toolSchemas: "neutral",
  compaction: "series3",
  fetchedReads: "series6",
  user: "series1",
  assistant: "series5",
  toolCalls: "series2",
  toolResults: "series8",
  signals: "ink",
};

/** The family of every segment type. */
export const AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES: Readonly<Record<AgentContextSegmentType, AgentContextSegmentFamily>> = {
  BASE_PROMPT: "system",
  SUB_AGENT_DIRECTIVE: "system",
  PURPOSE_DIRECTIVE: "system",
  CONVERSATION_SUBJECT: "system",
  SCHEDULED_RUN_DIRECTIVE: "system",
  TIME_RULE: "system",
  OWNER_PRESENCE: "system",
  MEMORY_DIRECTIVES: "system",
  EPISODIC_HISTORY: "system",
  DAY_CONTEXT: "system",
  LOCAL_SITUATION: "system",
  PRODUCT_CAPABILITIES: "system",
  RESTRICTED_CAPABILITIES: "system",
  AI_BUDGET_AWARENESS: "system",
  SKILL_CATALOG: "skills",
  LOADED_SKILLS: "skills",
  QUERY_OPTIONS_SYNTAX: "skills",
  SHARED_PARAMS: "skills",
  ALREADY_FETCHED_READS: "fetchedReads",
  TASK_PLAN: "signals",
  ANSWER_CONTRACT: "signals",
  COMPACTION_SUMMARY: "compaction",
  META_TOOL_SCHEMAS: "toolSchemas",
  TOOL_SCHEMAS: "toolSchemas",
  USER_MESSAGE: "user",
  ASSISTANT_MESSAGE: "assistant",
  TOOL_CALL: "toolCalls",
  TOOL_RESULT: "toolResults",
  SIGNAL: "signals",
  REPLY_LANGUAGE_CUE: "signals",
};

/** The family of a segment type; a type this version does not know reads as a signal (neutral). */
export const agentContextSegmentFamilyOf = (type: string): AgentContextSegmentFamily =>
  isKnownAgentContextSegmentType(type) ? AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES[type] : "signals";

/**
 * The fill class of a family for its n-th part (0-based): parts of one family that sit side by side take the family's
 * three steps in turn.
 */
export const agentContextFamilyFillClassNameOf = (family: AgentContextSegmentFamily, positionInFamily = 0): string =>
  seriesFillClassNameOf(AGENT_CONTEXT_FAMILY_FILL_SLOTS[family], positionInFamily);
