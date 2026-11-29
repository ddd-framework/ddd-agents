import type { AgentInspectMessage, AgentInspectStep, AgentInspectTurn } from "./agent-inspect-types";

// How a turn reads as a conversation: the steps in order, cut where the assistant wrote a text between two steps (an
// interim text: the model call that wrote it also called tools), and the answers after them. Pure, covered by tests.

/** A stretch of a turn's steps; one that starts at a model call with an interim text carries that step. */
export interface AgentInspectTurnSegment {
  key: string;
  /** The step whose model call wrote a text before its tools ran; null for the stretch before the first such text. */
  interimStep: AgentInspectStep | null;
  /** The steps of the stretch in order, the interim step first. */
  steps: AgentInspectStep[];
}

/**
 * The steps of a turn as stretches: a new stretch starts at every step that carries an interim text
 * (`assistantText`), so the text stands where it was written — after the steps before it and before the steps its
 * model call issued. A turn without such a text is one stretch; a turn without steps is one empty stretch.
 */
export const splitAgentInspectTurnAtInterimTexts = (steps: readonly AgentInspectStep[]): AgentInspectTurnSegment[] => {
  const segments: AgentInspectTurnSegment[] = [{ key: "start", interimStep: null, steps: [] }];
  for (const step of steps) {
    if (step.assistantText) segments.push({ key: `interim:${step.key}`, interimStep: step, steps: [step] });
    else segments[segments.length - 1].steps.push(step);
  }
  // A turn that starts with an interim text has no stretch before it.
  return segments.length > 1 && segments[0].steps.length === 0 ? segments.slice(1) : segments;
};

/** A widget block an answer's text carries, read from its fence. */
export interface AgentInspectWidgetFence {
  type: string | null;
  title: string | null;
  /** The JSON of the block as the text holds it. */
  json: string;
}

/** A ```widget fence: its info string (a space before the language is allowed) and the JSON up to the closing fence. */
const WIDGET_FENCE_PATTERN = /```[ \t]*widget[ \t]*\r?\n([\s\S]*?)\r?\n?[ \t]*```/g;

const readFenceText = (record: Record<string, unknown>, key: string): string | null => {
  const value = record[key];
  return typeof value === "string" && value.trim() !== "" ? value.trim() : null;
};

/**
 * An answer's text without its widget blocks, and the blocks it held. The admin view shows a widget by its title (and
 * its fields behind a fold at the debug level), never as the raw JSON the model wrote. A block whose JSON does not
 * parse still leaves the text; its type and title are then unknown.
 */
export const splitAgentInspectWidgetFences = (text: string): { text: string; fences: AgentInspectWidgetFence[] } => {
  const fences: AgentInspectWidgetFence[] = [];
  const shownText = text.replace(WIDGET_FENCE_PATTERN, (_whole, json: string) => {
    let parsed: unknown = null;
    try {
      parsed = JSON.parse(json);
    } catch {
      // a block the model wrote broken is still a widget block: it leaves the text, its fields stay unknown
      parsed = null;
    }
    const record = parsed !== null && typeof parsed === "object" && !Array.isArray(parsed) ? (parsed as Record<string, unknown>) : {};
    fences.push({ type: readFenceText(record, "type"), title: readFenceText(record, "title"), json: json.trim() });
    return "";
  });
  return { text: fences.length > 0 ? shownText.replace(/\n{3,}/g, "\n\n").trim() : text, fences };
};

/**
 * The texts of the assistant that stand below the steps of a turn: every answer, and an interim text only when none
 * of the turn's steps carries it (the steps of a truncated branch were left out, an older read).
 */
export const readAgentInspectTurnAnswers = (turn: Pick<AgentInspectTurn, "answerMessages" | "steps">): AgentInspectMessage[] => {
  const interimMessageIds = new Set<number>();
  for (const step of turn.steps) if (step.assistantText && step.messageId !== null) interimMessageIds.add(step.messageId);
  return turn.answerMessages.filter((message) => !(message.isInterim && message.messageId !== null && interimMessageIds.has(message.messageId)));
};
