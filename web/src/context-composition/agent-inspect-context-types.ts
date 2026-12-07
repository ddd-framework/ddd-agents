/**
 * Every kind of segment a model call's context is made of, as the backend names them
 * (`AgentContextSegmentType`): the parts of the composed system message in compose order, the two tool-schema blocks,
 * then the kinds of the wire message array.
 */
export const AGENT_CONTEXT_SEGMENT_TYPES = [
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
] as const;

export type AgentContextSegmentType = (typeof AGENT_CONTEXT_SEGMENT_TYPES)[number];

/** A compaction cover node as far as a segment's label reads it; the node carries more. */
export interface AgentContextCompactionNode {
  level?: number | null;
  coveredFromMessageIndex?: number | null;
  coveredToMessageIndex?: number | null;
  [property: string]: unknown;
}

/**
 * One labelled piece of a model call's context (`AgentContextSegment`). `type` is one of
 * `AGENT_CONTEXT_SEGMENT_TYPES`; a newer backend may send a type this version does not know, which is shown with a
 * neutral colour and its own label.
 */
export interface AgentContextSegment {
  type: AgentContextSegmentType | (string & {});
  /** The backend's label of the segment (type plus provenance); older backends do not send it. */
  label?: string | null;
  /** The segment's content: a slice of the system text, or the wire JSON of a tool block or a message. */
  text?: string | null;
  tokenCount?: number | null;
  /** True: `tokenCount` is a characters / 4 estimate, shown with `≈`. */
  tokenCountIsEstimate?: boolean | null;
  /** Loaded skills: the conditional skill sections rendered (`Skill.Name[dimension=value]`). */
  skillSectionIds?: string[] | null;
  /** Loaded skills: the variants the sections were selected by (`dimension → value(provenance)`); `[]` when empty. */
  variants?: Record<string, string> | unknown[] | null;
  /** The skills (or tools) the segment carries: loaded skills, offered skills, the tools of a schema block. */
  skillNames?: string[] | null;
  /** Compaction summary: the cover nodes it was rendered from, as a set (`elements`) or a plain list. */
  compactionNodes?: { elements?: AgentContextCompactionNode[] | null } | AgentContextCompactionNode[] | null;
  /** A wire message or an already fetched read: the index of the conversation message it comes from. */
  sourceMessageIndex?: number | null;
  /** Purpose directive: the purpose name. */
  purposeName?: string | null;
  /** Purpose directive: the purpose this one inherits its plan from. */
  purposeInheritsFromName?: string | null;
}

/** The whole breakdown of one model call (`ModelCallComposition`). */
export interface AgentModelCallComposition {
  systemSegments?: AgentContextSegment[] | null;
  toolSchemaSegments?: AgentContextSegment[] | null;
  messageSegments?: AgentContextSegment[] | null;
  /** True: the message made no model call (no request snapshot), so there is nothing to show. */
  isUnavailable?: boolean | null;
  /**
   * True: rebuilt from the stored rows and the current prompt, skills and memory, so it may differ from what was sent.
   * False: as sent. Null when unavailable.
   */
  isReconstructed?: boolean | null;
}

/** Where a conversation's compaction threshold comes from (`CompactionThresholdBreakdown::SOURCE_*`). */
export type AgentCompactionThresholdSource = "conversationOverride" | "purposeContextBudget" | "modelEffective" | "defaultFallback";

/** The compaction threshold in effect for a conversation and how full the context is (`CompactionThresholdBreakdown`). */
export interface AgentCompactionThreshold {
  thresholdTokens?: number | null;
  source?: AgentCompactionThresholdSource | (string & {}) | null;
  latestContextInputTokens?: number | null;
  isDue?: boolean | null;
  modelName?: string | null;
  modelEffectiveContextTokens?: number | null;
  conversationTriggerTokens?: number | null;
  defaultFallbackTokens?: number | null;
  purposeName?: string | null;
  purposeContextBudgetTokens?: number | null;
  compactionNodeCount?: number | null;
}

/** The arguments of both reads: one message of one conversation. */
export interface AgentInspectMessageArg {
  conversationId: number | string;
  messageId: number | string;
}

/**
 * `GET {prefix}/{conversationId}/messages/{messageId}/contextComposition`. The module's routes answer the breakdown as
 * `composition` with the reconstruction mark beside it; an answer that names it `contextComposition` (the mark inside)
 * is read alike. Read the breakdown with `agentContextCompositionOf`, never by field name.
 */
export interface AgentContextCompositionResponse {
  contextComposition?: AgentModelCallComposition | null;
  composition?: AgentModelCallComposition | null;
  /** The reconstruction mark of an answer that carries it beside `composition`. */
  isReconstructed?: boolean | null;
  compactionThreshold?: AgentCompactionThreshold | null;
}

/** `GET {prefix}/{conversationId}/messages/{messageId}/sentPayload`. */
export interface AgentSentPayloadResponse {
  /** The request body of the model call: an object, or its JSON text. */
  payload?: unknown;
  /** True: the payload stored when the call was made. False: rebuilt from the stored rows and the current state. */
  isStoredPayload?: boolean | null;
}
