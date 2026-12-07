import { textKey } from "../provider/text-key";
import type { AgentContextCompositionResponse, AgentContextSegment, AgentModelCallComposition } from "./agent-inspect-context-types";
import { type AgentContextSegmentFamily, agentContextFamilyFillClassNameOf, agentContextSegmentFamilyOf } from "./context-segment-families";
import { agentContextSegmentLabelOf } from "./context-segment-labels";

/** The translation context of the role group names. */
export const AGENT_CONTEXT_TEXT_CONTEXT = "agent-context";

/**
 * The plural name of a role group of the message tail, as an English text key (the panel translates it with the
 * context `AGENT_CONTEXT_TEXT_CONTEXT`). A tail type without an entry (a cue, a task plan) keeps its segment label.
 */
export const AGENT_CONTEXT_TAIL_GROUP_LABELS: Readonly<Record<string, string>> = {
  USER_MESSAGE: textKey("User messages", "agent-context"),
  ASSISTANT_MESSAGE: textKey("Assistant replies", "agent-context"),
  TOOL_CALL: textKey("Tool calls", "agent-context"),
  TOOL_RESULT: textKey("Tool results", "agent-context"),
  SIGNAL: textKey("Signals", "agent-context"),
};

/** The fixed order of the role groups; other tail types follow in the order they first appear. */
export const AGENT_CONTEXT_TAIL_GROUP_ORDER: readonly string[] = ["USER_MESSAGE", "ASSISTANT_MESSAGE", "TOOL_CALL", "TOOL_RESULT", "SIGNAL"];

/** One part of the composition bar and its legend entry: a structural segment, or the messages of one role. */
export interface AgentContextCompositionEntry {
  key: string;
  /** The entry's name: a segment label (shown as it is), or the text key of a role group (`isTextKey`). */
  label: string;
  /** True: `label` is an English text key the view translates (a role group name). */
  isTextKey: boolean;
  /** The segment type the entry stands for. */
  type: string;
  family: AgentContextSegmentFamily;
  /** The fill class of the entry (family hue, stepped within the family). */
  colorClassName: string;
  /** The entry's place among the entries of its family (0-based): the step of the family's hue it takes. */
  positionInFamily: number;
  /** Σ of the tokens of the entry's segments. */
  tokenCount: number;
  /** True when a segment of the entry carries an estimate. */
  isEstimate: boolean;
  /** How many segments the entry holds (above 1 only for a role group of the message tail). */
  segmentCount: number;
  /** True for a part of the message tail (grouped by type). */
  isTailGroup: boolean;
  segments: AgentContextSegment[];
}

const tokenCountOf = (segment: AgentContextSegment): number =>
  typeof segment.tokenCount === "number" && Number.isFinite(segment.tokenCount) && segment.tokenCount > 0 ? segment.tokenCount : 0;

/**
 * The breakdown an answer of the composition read carries, under either of its two names (`contextComposition`, or
 * `composition` with the reconstruction mark beside it); null for an answer without one. The one place that reads the
 * answer: every panel and summary goes through it.
 */
export const agentContextCompositionOf = (response: AgentContextCompositionResponse | null | undefined): AgentModelCallComposition | null => {
  if (response?.contextComposition) return response.contextComposition;
  const composition = response?.composition ?? null;
  if (composition === null) return null;
  if (composition.isUnavailable === true) return { ...composition, isReconstructed: null };
  return typeof response?.isReconstructed === "boolean" ? { ...composition, isReconstructed: response.isReconstructed } : composition;
};

/** Every segment of the composition in the order the model reads it: system parts, tool schemas, wire messages. */
export const orderedAgentContextSegmentsOf = (composition: AgentModelCallComposition | null | undefined): AgentContextSegment[] => [
  ...(composition?.systemSegments ?? []),
  ...(composition?.toolSchemaSegments ?? []),
  ...(composition?.messageSegments ?? []),
];

/**
 * The parts of the composition bar: one entry per structural segment (system parts, tool-schema blocks) in order, then
 * the message tail grouped by type: the five message roles in their fixed order, then every other type the tail
 * carries. A long conversation therefore stays a handful of entries; a role group names how many messages it holds.
 * Entries of one family take the family's colour steps in turn.
 */
export const buildAgentContextCompositionEntries = (composition: AgentModelCallComposition | null | undefined): AgentContextCompositionEntry[] => {
  const positionsByFamily = new Map<AgentContextSegmentFamily, number>();
  const nextPositionOf = (family: AgentContextSegmentFamily): number => {
    const position = positionsByFamily.get(family) ?? 0;
    positionsByFamily.set(family, position + 1);
    return position;
  };

  const structuralSegments = [...(composition?.systemSegments ?? []), ...(composition?.toolSchemaSegments ?? [])];
  const structuralEntries = structuralSegments.map((segment, index): AgentContextCompositionEntry => {
    const family = agentContextSegmentFamilyOf(segment.type);
    const positionInFamily = nextPositionOf(family);
    return {
      key: `segment-${index}`,
      label: agentContextSegmentLabelOf(segment),
      isTextKey: false,
      type: segment.type,
      family,
      colorClassName: agentContextFamilyFillClassNameOf(family, positionInFamily),
      positionInFamily,
      tokenCount: tokenCountOf(segment),
      isEstimate: segment.tokenCountIsEstimate === true,
      segmentCount: 1,
      isTailGroup: false,
      segments: [segment],
    };
  });

  const tailSegmentsByType = new Map<string, AgentContextSegment[]>();
  for (const segment of composition?.messageSegments ?? []) {
    const segmentsOfType = tailSegmentsByType.get(segment.type);
    if (segmentsOfType) segmentsOfType.push(segment);
    else tailSegmentsByType.set(segment.type, [segment]);
  }
  const tailTypes = [
    ...AGENT_CONTEXT_TAIL_GROUP_ORDER.filter((type) => tailSegmentsByType.has(type)),
    ...[...tailSegmentsByType.keys()].filter((type) => !AGENT_CONTEXT_TAIL_GROUP_ORDER.includes(type)),
  ];
  const tailEntries = tailTypes.map((type): AgentContextCompositionEntry => {
    const segments = tailSegmentsByType.get(type) ?? [];
    const family = agentContextSegmentFamilyOf(type);
    const groupLabel = AGENT_CONTEXT_TAIL_GROUP_LABELS[type];
    const firstSegment = segments[0];
    const positionInFamily = nextPositionOf(family);
    return {
      key: `tail-${type}`,
      label: groupLabel ?? (firstSegment ? agentContextSegmentLabelOf(firstSegment) : type),
      isTextKey: groupLabel !== undefined,
      type,
      family,
      colorClassName: agentContextFamilyFillClassNameOf(family, positionInFamily),
      positionInFamily,
      tokenCount: segments.reduce((sum, segment) => sum + tokenCountOf(segment), 0),
      isEstimate: segments.some((segment) => segment.tokenCountIsEstimate === true),
      segmentCount: segments.length,
      isTailGroup: true,
      segments,
    };
  });
  return [...structuralEntries, ...tailEntries];
};

/** The figures of the line under the bar. */
export interface AgentContextCompositionSummary {
  /** Every segment: structural ones plus each wire message. */
  segmentCount: number;
  /** The wire messages among them. */
  messageSegmentCount: number;
  totalTokens: number;
  /** True when any segment's count is an estimate (the total is then one too). */
  isEstimate: boolean;
}

export const summarizeAgentContextComposition = (composition: AgentModelCallComposition | null | undefined): AgentContextCompositionSummary => {
  const segments = orderedAgentContextSegmentsOf(composition);
  return {
    segmentCount: segments.length,
    messageSegmentCount: (composition?.messageSegments ?? []).length,
    totalTokens: segments.reduce((sum, segment) => sum + tokenCountOf(segment), 0),
    isEstimate: segments.some((segment) => segment.tokenCountIsEstimate === true),
  };
};

/** A segment as the detail modal lists it: label, colour, tokens, the text. */
export interface AgentContextSegmentView {
  key: string;
  label: string;
  colorClassName: string;
  /** The family of the bar entry the segment belongs to, and that entry's place in it (the colour without classes). */
  family: AgentContextSegmentFamily;
  positionInFamily: number;
  tokenCount: number | null;
  isEstimate: boolean;
  text: string;
  segment: AgentContextSegment;
}

/**
 * The segments of the whole composition in reading order, each with the colour of the bar entry it belongs to (a wire
 * message takes its role group's colour), for "View whole context".
 */
export const buildAgentContextSegmentViews = (
  composition: AgentModelCallComposition | null | undefined,
  entries: readonly AgentContextCompositionEntry[] = buildAgentContextCompositionEntries(composition),
): AgentContextSegmentView[] => {
  const entryBySegment = new Map<AgentContextSegment, AgentContextCompositionEntry>();
  for (const entry of entries) for (const segment of entry.segments) entryBySegment.set(segment, entry);
  return orderedAgentContextSegmentsOf(composition).map((segment, index) => ({
    key: `view-${index}`,
    label: agentContextSegmentLabelOf(segment),
    colorClassName: entryBySegment.get(segment)?.colorClassName ?? agentContextFamilyFillClassNameOf(agentContextSegmentFamilyOf(segment.type)),
    family: entryBySegment.get(segment)?.family ?? agentContextSegmentFamilyOf(segment.type),
    positionInFamily: entryBySegment.get(segment)?.positionInFamily ?? 0,
    tokenCount: typeof segment.tokenCount === "number" ? segment.tokenCount : null,
    isEstimate: segment.tokenCountIsEstimate === true,
    text: segment.text ?? "",
    segment,
  }));
};

/** The segments of one bar entry as the detail modal lists them, in order. */
export const buildAgentContextEntrySegmentViews = (entry: AgentContextCompositionEntry): AgentContextSegmentView[] =>
  entry.segments.map((segment, index) => ({
    key: `${entry.key}-${index}`,
    label: agentContextSegmentLabelOf(segment),
    colorClassName: entry.colorClassName,
    family: entry.family,
    positionInFamily: entry.positionInFamily,
    tokenCount: typeof segment.tokenCount === "number" ? segment.tokenCount : null,
    isEstimate: segment.tokenCountIsEstimate === true,
    text: segment.text ?? "",
    segment,
  }));

/** The text Copy writes for a list of segments: one segment as it is, several under a heading line each. */
export const agentContextSegmentViewsToText = (views: readonly AgentContextSegmentView[]): string =>
  views.length === 1 ? (views[0]?.text ?? "") : views.map((view) => `===== ${view.label} =====\n${view.text}`).join("\n\n");
