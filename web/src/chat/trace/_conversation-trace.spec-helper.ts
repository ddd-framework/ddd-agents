import type {
  ConversationTraceStep,
  ConversationTurnTrace,
  ConversationTurnTraces,
  ConversationTurnTracesOptions,
} from "../../contract/conversation-trace";
import type { ConversationTraceClient } from "./conversation-trace-loader";

// A trace server for the specs of the loader and of the turn trace: it holds turns, windows them like the module's
// trace route (the newest window, a window from a turn number, the turns that hold a row after a position) and
// records every read.

export const buildSpecStep = (messageId: number, overrides: Partial<ConversationTraceStep> = {}): ConversationTraceStep => ({
  key: `${messageId}:TOOL_CALL:call-${messageId}`,
  stepId: null,
  turnNumber: null,
  kind: "TOOL_CALL",
  messageId,
  toolName: "findActivities",
  deliveredThroughCallTool: false,
  effect: "READ",
  status: "COMPLETED",
  startedAt: "2026-11-28 15:31:02",
  durationMs: 420,
  line: `Looked up the rides (${messageId})`,
  toolNameInWords: "find activities",
  toolSkillNames: [],
  modelLabel: null,
  entityReferences: [],
  isHeldForConsent: false,
  isRefused: false,
  errorText: null,
  errorCode: null,
  wasRetried: false,
  widgetType: null,
  widget: null,
  decision: null,
  compaction: null,
  signal: null,
  skillLoad: null,
  taskPlanItems: [],
  taskPlanTitle: null,
  taskPlanItemCount: null,
  taskPlanOpenItemCount: null,
  terminal: null,
  fileChanges: [],
  subAgent: null,
  argumentsJson: null,
  isArgumentsCut: false,
  result: null,
  resultChars: null,
  isResultCut: false,
  modelCall: null,
  loadedSkills: null,
  loadedSkillNames: [],
  assistantText: null,
  assistantTextChars: null,
  isAssistantTextCut: false,
  ...overrides,
});

export interface SpecTurnOptions {
  isRunning?: boolean;
  stepCount?: number;
  steps?: ConversationTraceStep[];
}

/** A turn whose rows start at `turnMessageIndex` (the initiator), one row per step after it. */
export const buildSpecTurn = (turnNumber: number, turnMessageId: number, turnMessageIndex: number, options: SpecTurnOptions = {}): ConversationTurnTrace => {
  const steps = options.steps ?? Array.from({ length: options.stepCount ?? 1 }, (_, position) => buildSpecStep(turnMessageId + position + 1));
  return {
    turnNumber,
    turnMessageId,
    turnMessageIndex,
    startedAt: "2026-11-28 15:31:00",
    isRunning: options.isRunning === true,
    isStoppedByOwner: false,
    initiatorMessage: null,
    answerMessages: [],
    steps,
    totals: {
      durationMs: options.isRunning ? null : 16_800,
      inputTokens: null,
      outputTokens: null,
      cachedInputTokens: null,
      cachePercent: null,
      costInUsd: null,
      stepCount: steps.length,
      commandCount: 0,
      fileCount: 0,
      linesAdded: 0,
      linesRemoved: 0,
      modelName: null,
      effort: null,
      outcome: options.isRunning ? null : "answered",
    },
  };
};

export interface SpecTraceServer {
  client: ConversationTraceClient & { getTurnTraces: NonNullable<ConversationTraceClient["getTurnTraces"]> };
  /** The options of every read, in order. */
  requests: ConversationTurnTracesOptions[];
  turns: ConversationTurnTrace[];
  turnMessageIdOf: (turnNumber: number) => number;
  newestMessageIndex: () => number;
  /** Adds a turn after the newest one; returns the id of its initiator message. */
  addTurn: (turnMessageId?: number, options?: SpecTurnOptions) => number;
  /** Adds a step (a row) to a turn. */
  addStep: (turnNumber: number, overrides?: Partial<ConversationTraceStep>) => void;
  /** Ends a running turn: its answer row arrives and its totals are final. */
  endTurn: (turnNumber: number) => void;
  /** Lets the next reads fail. */
  failNextReads: (count: number) => void;
  /** The level the server answers (the reader's right). */
  setAnsweredLevel: (level: "STEPS" | "DEBUG") => void;
}

/** A server holding `turnCount` finished turns of one step each; turn N starts at message id N * 100. */
export const createSpecTraceServer = (turnCount: number, buildTurn?: (turnNumber: number, turnMessageId: number, turnMessageIndex: number) => ConversationTurnTrace): SpecTraceServer => {
  const turns: ConversationTurnTrace[] = [];
  /** The number of rows each turn holds (the initiator, its steps, the answer of a finished turn). */
  const rowCounts: number[] = [];
  const requests: ConversationTurnTracesOptions[] = [];
  let failuresLeft = 0;
  let answeredLevel: "STEPS" | "DEBUG" | null = null;

  const firstIndexOf = (position: number): number => rowCounts.slice(0, position).reduce((sum, count) => sum + count, 0);
  const newestMessageIndex = (): number => rowCounts.reduce((sum, count) => sum + count, 0) - 1;
  const addTurn = (turnMessageId?: number, options: SpecTurnOptions = {}): number => {
    const turnNumber = turns.length + 1;
    const id = turnMessageId ?? turnNumber * 100;
    const turnMessageIndex = firstIndexOf(turns.length);
    const turn = buildTurn && options.steps === undefined && options.stepCount === undefined && options.isRunning === undefined
      ? buildTurn(turnNumber, id, turnMessageIndex)
      : buildSpecTurn(turnNumber, id, turnMessageIndex, options);
    turns.push(turn);
    rowCounts.push(1 + turn.steps.length + (turn.isRunning ? 0 : 1));
    return id;
  };
  for (let turnNumber = 1; turnNumber <= turnCount; turnNumber += 1) addTurn();

  const getTurnTraces = async (_conversationId: number, options: ConversationTurnTracesOptions = {}): Promise<ConversationTurnTraces> => {
    requests.push({ ...options });
    if (failuresLeft > 0) {
      failuresLeft -= 1;
      throw new Error("the trace read failed");
    }
    let window: ConversationTurnTrace[];
    const isFollowUp = options.afterMessageIndex !== undefined;
    if (options.afterMessageIndex !== undefined) {
      const afterMessageIndex = options.afterMessageIndex;
      const firstPosition = turns.findIndex((_turn, position) => firstIndexOf(position) + rowCounts[position] - 1 > afterMessageIndex);
      window = firstPosition === -1 ? [] : turns.slice(firstPosition);
    } else if (options.fromTurnNumber !== undefined) {
      window = turns.slice(options.fromTurnNumber - 1, options.fromTurnNumber - 1 + (options.limit ?? 20));
    } else {
      window = turns.slice(Math.max(0, turns.length - (options.limit ?? 20)));
    }
    return {
      conversationId: 7,
      level: answeredLevel ?? options.level ?? "STEPS",
      // a copy, as a read over the wire answers one
      turns: structuredClone(window),
      windowMode: isFollowUp ? "FOLLOW_UP" : options.fromTurnNumber !== undefined ? "FROM_TURN" : "NEWEST",
      totalTurnCount: turns.length,
      firstTurnNumber: window[0]?.turnNumber ?? null,
      lastTurnNumber: window[window.length - 1]?.turnNumber ?? null,
      // As the server answers: the two paging facts are those of a page read; a follow-up read is no page.
      hasOlderTurns: !isFollowUp && (window.length > 0 ? window[0].turnNumber > 1 : turns.length > 0 && options.fromTurnNumber !== undefined),
      hasNewerTurns: !isFollowUp && window.length > 0 && window[window.length - 1].turnNumber < turns.length,
      newestMessageIndex: turns.length > 0 ? newestMessageIndex() : null,
      isRunLive: turns.some((turn) => turn.isRunning),
    };
  };

  return {
    client: { getTurnTraces },
    requests,
    turns,
    turnMessageIdOf: (turnNumber) => turns[turnNumber - 1].turnMessageId ?? 0,
    newestMessageIndex,
    addTurn,
    addStep: (turnNumber, overrides) => {
      const turn = turns[turnNumber - 1];
      turn.steps = [...turn.steps, buildSpecStep((turn.turnMessageId ?? 0) + turn.steps.length + 1, overrides)];
      turn.totals = { ...turn.totals, stepCount: turn.steps.length };
      rowCounts[turnNumber - 1] += 1;
    },
    endTurn: (turnNumber) => {
      const turn = turns[turnNumber - 1];
      turn.isRunning = false;
      turn.totals = { ...turn.totals, durationMs: 16_800, outcome: "answered" };
      rowCounts[turnNumber - 1] += 1;
    },
    failNextReads: (count) => {
      failuresLeft = count;
    },
    setAnsweredLevel: (level) => {
      answeredLevel = level;
    },
  };
};
