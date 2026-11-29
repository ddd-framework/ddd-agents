import { describeTraceModelName } from "../../chat/trace/trace-format";
import type { AgentInspectTrace, AgentInspectTurn } from "./agent-inspect-types";
import type { AgentInspectTurnWindow } from "./turn-paging";

// The model calls of a conversation as the rows of a table, with their totals, and which page of turns to read next.
// Pure, so the rows, the sums and the paging are covered by tests.

/** Turns read per page of the requests table (the trace route answers at most 100). */
export const AGENT_INSPECT_REQUESTS_PAGE_SIZE = 50;

/** One model call of the conversation. */
export interface AgentInspectModelCallRow {
  /** Unique among the rows: the step's id. */
  key: string;
  stepId: string;
  turnNumber: number;
  /** The number of the call within its turn, from 1: the server's, else its position among the turn's calls. */
  callNumber: number;
  /** The message of the call; null for a call without a stored message. */
  messageId: number | null;
  /** The message whose context composition and payload are this call's; null when neither can be read. */
  contextMessageId: number | null;
  /** The model in words ("GPT6 LUNA"), and its stored name. */
  modelLabel: string | null;
  modelName: string | null;
  effort: string | null;
  startedAt: string | null;
  inputTokens: number | null;
  outputTokens: number | null;
  cachedInputTokens: number | null;
  /** The share of the input tokens read from the cache, 0–100. */
  cachePercent: number | null;
  costInUsd: number | null;
  /** How long the call took: the step's duration, else the provider's time. */
  durationMs: number | null;
  providerCallMs: number | null;
  loopOverheadMs: number | null;
  /** How the call ended (`toolCalls`, `answer`, `empty`), as the server derives it. */
  stopReason: string | null;
  /** The tools the model called in this call, in order. */
  toolNames: string[];
  retryCount: number;
  /** The request of the call is stored as sent; false: it can only be rebuilt. */
  hasStoredPayload: boolean;
  /** The call belongs to a branch an admin truncated. */
  isTruncated: boolean;
}

/** The cached share of input tokens, 0–100 with one decimal; null without both counts. */
const cachePercentOf = (inputTokens: number | null, cachedInputTokens: number | null): number | null =>
  inputTokens === null || cachedInputTokens === null || inputTokens <= 0 ? null : Math.round((cachedInputTokens / inputTokens) * 1000) / 10;

/**
 * The model calls of the turns, oldest first: the `MODEL_CALL` steps, and a `THINKING` step that carries the facts of
 * a call no `MODEL_CALL` step of its turn stands for. A read below the debug level has no such steps and no rows.
 */
export const buildAgentInspectModelCallRows = (turns: readonly AgentInspectTurn[]): AgentInspectModelCallRow[] => {
  const rows: AgentInspectModelCallRow[] = [];
  for (const turn of [...turns].sort((first, second) => first.turnNumber - second.turnNumber)) {
    const modelCallMessageIds = new Set(turn.steps.filter((step) => step.kind === "MODEL_CALL" && step.messageId !== null).map((step) => step.messageId));
    let positionInTurn = 0;
    for (const step of turn.steps) {
      const isModelCall = step.kind === "MODEL_CALL";
      const isThinkingWithFacts = step.kind === "THINKING" && step.modelCall !== null && !modelCallMessageIds.has(step.messageId);
      if (!isModelCall && !isThinkingWithFacts) continue;
      positionInTurn += 1;
      const modelCall = step.modelCall;
      const modelName = modelCall?.modelName ?? null;
      rows.push({
        key: step.stepId,
        stepId: step.stepId,
        turnNumber: turn.turnNumber,
        callNumber: modelCall?.callNumberInTurn ?? positionInTurn,
        messageId: step.messageId,
        contextMessageId: step.contextMessageId ?? step.messageId,
        modelLabel: step.modelLabel ?? describeTraceModelName(modelName),
        modelName,
        effort: modelCall?.effort ?? null,
        startedAt: step.startedAt,
        inputTokens: modelCall?.inputTokens ?? null,
        outputTokens: modelCall?.outputTokens ?? null,
        cachedInputTokens: modelCall?.cachedInputTokens ?? null,
        cachePercent: modelCall?.cachePercent ?? cachePercentOf(modelCall?.inputTokens ?? null, modelCall?.cachedInputTokens ?? null),
        costInUsd: modelCall?.costInUsd ?? null,
        durationMs: step.durationMs ?? modelCall?.providerCallMs ?? null,
        providerCallMs: modelCall?.providerCallMs ?? null,
        loopOverheadMs: modelCall?.loopOverheadMs ?? null,
        stopReason: modelCall?.stopReason ?? null,
        toolNames: modelCall?.toolNames ?? [],
        retryCount: modelCall?.retryCount ?? 0,
        hasStoredPayload: step.modelCallFacts?.hasStoredPayload ?? modelCall?.hasStoredPayload ?? false,
        isTruncated: step.isTruncated,
      });
    }
  }
  return rows;
};

/** The sums of the listed model calls. A figure no call carries is null, never 0. */
export interface AgentInspectModelCallTotals {
  callCount: number;
  /** Turns that hold at least one of the calls. */
  turnCount: number;
  inputTokens: number | null;
  outputTokens: number | null;
  cachedInputTokens: number | null;
  /** The cached share of the input tokens over the calls that carry both counts, 0–100. */
  cachePercent: number | null;
  costInUsd: number | null;
  durationMs: number | null;
  retryCount: number;
}

const sumOrNull = (values: readonly (number | null)[]): number | null => {
  const numbers = values.filter((value): value is number => value !== null);
  return numbers.length === 0 ? null : numbers.reduce((sum, value) => sum + value, 0);
};

/** The totals of the rows. */
export const summarizeAgentInspectModelCalls = (rows: readonly AgentInspectModelCallRow[]): AgentInspectModelCallTotals => {
  const rowsWithBothCounts = rows.filter((row) => row.inputTokens !== null && row.cachedInputTokens !== null);
  return {
    callCount: rows.length,
    turnCount: new Set(rows.map((row) => row.turnNumber)).size,
    inputTokens: sumOrNull(rows.map((row) => row.inputTokens)),
    outputTokens: sumOrNull(rows.map((row) => row.outputTokens)),
    cachedInputTokens: sumOrNull(rows.map((row) => row.cachedInputTokens)),
    cachePercent: cachePercentOf(sumOrNull(rowsWithBothCounts.map((row) => row.inputTokens)), sumOrNull(rowsWithBothCounts.map((row) => row.cachedInputTokens))),
    costInUsd: sumOrNull(rows.map((row) => row.costInUsd)),
    durationMs: sumOrNull(rows.map((row) => row.durationMs)),
    retryCount: rows.reduce((sum, row) => sum + row.retryCount, 0),
  };
};

/** The paging facts of one page read of the trace. */
export type AgentInspectTracePage = Pick<AgentInspectTrace, "firstTurnNumber" | "lastTurnNumber" | "hasOlderTurns">;

/** Which turns the pages read so far cover, and whether older turns exist before them. */
export interface AgentInspectTraceCoverage {
  firstTurnNumber: number | null;
  lastTurnNumber: number | null;
  /** Turns exist before `firstTurnNumber`, as the oldest page read says. */
  hasOlderTurns: boolean;
}

/**
 * What the page reads cover together. Whether older turns exist is the fact of the page that starts first; a page
 * without turns (asked beyond what the conversation holds) covers nothing and ends the paging before it.
 */
export const readAgentInspectTraceCoverage = (pages: readonly AgentInspectTracePage[]): AgentInspectTraceCoverage => {
  const pagesWithTurns = pages.filter((page): page is AgentInspectTracePage & { firstTurnNumber: number } => page.firstTurnNumber !== null);
  if (pagesWithTurns.length === 0) return { firstTurnNumber: null, lastTurnNumber: null, hasOlderTurns: false };
  const oldestPage = pagesWithTurns.reduce((oldest, page) => (page.firstTurnNumber < oldest.firstTurnNumber ? page : oldest));
  const hasEmptyPage = pages.some((page) => page.firstTurnNumber === null);
  return {
    firstTurnNumber: oldestPage.firstTurnNumber,
    lastTurnNumber: pagesWithTurns.reduce((last, page) => Math.max(last, page.lastTurnNumber ?? page.firstTurnNumber), 0),
    hasOlderTurns: oldestPage.hasOlderTurns && oldestPage.firstTurnNumber > 1 && !hasEmptyPage,
  };
};

/** The page before the covered turns; null when the first turn is covered. */
export const previousAgentInspectTracePage = (
  coverage: AgentInspectTraceCoverage,
  pageSize: number = AGENT_INSPECT_REQUESTS_PAGE_SIZE,
): AgentInspectTurnWindow | null => {
  if (!coverage.hasOlderTurns || coverage.firstTurnNumber === null || coverage.firstTurnNumber <= 1) return null;
  const fromTurnNumber = Math.max(1, coverage.firstTurnNumber - Math.max(1, pageSize));
  return { fromTurnNumber, limit: coverage.firstTurnNumber - fromTurnNumber };
};
