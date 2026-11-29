import { describeTraceModelName } from "../../chat/trace/trace-format";
import type { AgentInspectStep, AgentInspectTrace, AgentInspectTurn } from "./agent-inspect-types";

// How the turns of a long conversation are held: the newest window first, older windows on demand, and the turns a
// follow-up read of a running conversation returns laid over them. Pure, so the merge is covered by tests.

/** Turns loaded per window (the newest ones first, then each "load earlier turns"). */
export const AGENT_INSPECT_TURN_PAGE_SIZE = 10;

/** A window of turns of the trace read. */
export interface AgentInspectTurnWindow {
  fromTurnNumber: number;
  limit: number;
}

/**
 * The turns of two reads as one list, oldest first: a turn of `incoming` replaces the loaded turn of the same number
 * (a polled running turn carries more steps than the one loaded before), every other turn stays.
 */
export const mergeAgentInspectTurns = (loaded: readonly AgentInspectTurn[], incoming: readonly AgentInspectTurn[]): AgentInspectTurn[] => {
  if (incoming.length === 0) return [...loaded];
  const turnByNumber = new Map<number, AgentInspectTurn>();
  for (const turn of loaded) turnByNumber.set(turn.turnNumber, turn);
  for (const turn of incoming) turnByNumber.set(turn.turnNumber, turn);
  return [...turnByNumber.values()].sort((first, second) => first.turnNumber - second.turnNumber);
};

/** What a page read of older turns answered: its turns and the paging facts of that page. */
export type AgentInspectTurnPage = Pick<AgentInspectTrace, "turns" | "firstTurnNumber" | "hasOlderTurns">;

/**
 * The trace a screen shows: the page of the newest turns with the pages of older turns before it and the follow-up
 * read of a running conversation over it.
 *
 * - `hasOlderTurns` is the fact of the page that reaches furthest back (the server says whether turns exist before
 *   the first turn of a page); a follow-up read is no page and never changes it.
 * - `hasNewerTurns` stays the newest page's (false: it ends at the newest turn, and the follow-up read reads through
 *   the newest turn).
 * - The run facts (`isRunLive`, `runState`, `newestMessageIndex`) and the turn count are those of the follow-up read
 *   when there is one, since it is the newer look at the conversation.
 */
export const mergeAgentInspectTraces = (
  newest: AgentInspectTrace,
  olderPages: readonly AgentInspectTurnPage[],
  followUp: AgentInspectTrace | null,
): AgentInspectTrace => {
  const olderTurns = olderPages.reduce<AgentInspectTurn[]>((turns, page) => mergeAgentInspectTurns(turns, page.turns), []);
  const turns = mergeAgentInspectTurns(mergeAgentInspectTurns(olderTurns, newest.turns), followUp?.turns ?? []);
  // The page that starts at the lowest turn number knows whether anything is older.
  let oldestPage: AgentInspectTurnPage = newest;
  for (const page of olderPages) {
    if (page.firstTurnNumber !== null && (oldestPage.firstTurnNumber === null || page.firstTurnNumber < oldestPage.firstTurnNumber)) oldestPage = page;
  }
  return {
    ...newest,
    turns,
    totalTurnCount: Math.max(followUp?.totalTurnCount ?? newest.totalTurnCount, turns[turns.length - 1]?.turnNumber ?? 0),
    firstTurnNumber: turns[0]?.turnNumber ?? null,
    lastTurnNumber: turns[turns.length - 1]?.turnNumber ?? null,
    hasOlderTurns: oldestPage.hasOlderTurns,
    hasNewerTurns: newest.hasNewerTurns,
    newestMessageIndex: followUp?.newestMessageIndex ?? newest.newestMessageIndex,
    isRunLive: followUp ? followUp.isRunLive : newest.isRunLive,
    runState: followUp?.runState ?? newest.runState,
  };
};

/**
 * The page before the first loaded turn: null when the trace says nothing is older (`hasOlderTurns`), else the
 * `pageSize` turns that end right before `firstTurnNumber` (turn numbers are positions among all turns, from 1).
 */
export const previousAgentInspectTurnWindow = (
  trace: Pick<AgentInspectTrace, "hasOlderTurns" | "firstTurnNumber">,
  pageSize: number = AGENT_INSPECT_TURN_PAGE_SIZE,
): AgentInspectTurnWindow | null => {
  if (!trace.hasOlderTurns || trace.firstTurnNumber === null || trace.firstTurnNumber <= 1) return null;
  const fromTurnNumber = Math.max(1, trace.firstTurnNumber - pageSize);
  return { fromTurnNumber, limit: trace.firstTurnNumber - fromTurnNumber };
};

/**
 * The position (`indexInConversation`) the follow-up read of a live conversation asks after: the newest row the page
 * of the newest turns saw, moved back before the first row of every turn that runs — a running turn comes back whole
 * with every poll, because a step changes its status without a new row. Null when the page saw no row.
 */
export const followUpPositionOfAgentInspectTrace = (trace: Pick<AgentInspectTrace, "newestMessageIndex" | "turns">): number | null => {
  if (trace.newestMessageIndex === null) return null;
  let position = trace.newestMessageIndex;
  for (const turn of trace.turns) {
    if (turn.isRunning && turn.turnMessageIndex !== null) position = Math.min(position, turn.turnMessageIndex - 1);
  }
  return Math.max(-1, position);
};

/** The step a link names (`?step=<id>`) among the loaded turns; null when none of them holds it. */
export const findAgentInspectStep = (turns: readonly AgentInspectTurn[], stepId: string | null): AgentInspectStep | null => {
  if (stepId === null) return null;
  for (const turn of turns) {
    const step = turn.steps.find((candidate) => candidate.stepId === stepId);
    if (step) return step;
  }
  return null;
};

/** A model call of the conversation, as a picker names it. */
export interface AgentInspectModelCallReference {
  messageId: number;
  turnNumber: number;
  /** The number of the call within its turn, from 1. */
  callNumber: number;
  /** The model of the call in words ("GPT6 LUNA"). */
  modelName: string | null;
}

/**
 * The model calls of the loaded turns, oldest first. At debug level they are the `MODEL_CALL` steps; at the level of
 * steps (no such steps) the assistant's text messages stand for them, since each of them came out of a model call.
 */
export const collectAgentInspectModelCalls = (turns: readonly AgentInspectTurn[]): AgentInspectModelCallReference[] => {
  const modelCalls: AgentInspectModelCallReference[] = [];
  for (const turn of turns) {
    const callSteps = turn.steps.filter((step) => step.kind === "MODEL_CALL" && step.messageId !== null);
    if (callSteps.length > 0) {
      callSteps.forEach((step, position) => {
        modelCalls.push({
          messageId: step.messageId as number,
          turnNumber: turn.turnNumber,
          callNumber: position + 1,
          modelName: step.modelLabel ?? describeTraceModelName(step.modelCall?.modelName),
        });
      });
      continue;
    }
    turn.answerMessageIds.forEach((messageId, position) => {
      const answerMessage = turn.answerMessages.find((message) => message.messageId === messageId);
      modelCalls.push({ messageId, turnNumber: turn.turnNumber, callNumber: position + 1, modelName: answerMessage?.modelLabel ?? describeTraceModelName(turn.totals.modelName) });
    });
  }
  // A message that carries a call and an answer is one call.
  const seenMessageIds = new Set<number>();
  return modelCalls.filter((modelCall) => (seenMessageIds.has(modelCall.messageId) ? false : (seenMessageIds.add(modelCall.messageId), true)));
};

/** The message whose model call is the newest of the loaded turns; null without one. */
export const newestAgentInspectModelCallMessageId = (turns: readonly AgentInspectTurn[]): number | null => {
  const modelCalls = collectAgentInspectModelCalls(turns);
  return modelCalls[modelCalls.length - 1]?.messageId ?? null;
};
