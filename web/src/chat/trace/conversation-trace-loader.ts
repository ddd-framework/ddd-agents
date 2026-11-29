import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationTraceLevel, ConversationTurnTrace, ConversationTurnTraces } from "../../contract/conversation-trace";

/**
 * The loader of one conversation's turn trace: every turn trace a screen shows reads through it, so the turns on screen
 * share their requests. It holds the turns it read (by turn number), reads the newest window first, walks back one
 * window at a time while a wanted turn is older than what it holds, follows a running turn with reads of the changed
 * turns only, and reads again when the conversation changed. One request runs at a time; a failed read is tried again
 * at the next change, never in a loop, and never throws into the component that asked.
 */

/** The part of the conversation client the loader reads through. */
export type ConversationTraceClient = Pick<AgentsConversationClient, "getTurnTraces">;

export interface ConversationTraceLoaderOptions {
  /** The level asked for; the server answers at most the level the reader is allowed. Default `STEPS`. */
  level?: ConversationTraceLevel;
  /** Turns of one read. Default 20 (the server's default window). */
  pageSize?: number;
}

/** What the loader holds of a conversation at one moment; a new object after every change. */
export interface ConversationTraceState {
  /** The turns read so far, oldest first; without gaps from the oldest one read to the newest. */
  turns: ConversationTurnTrace[];
  /** `idle` before the first read, `loading` while that read runs, `ready` after it, `failed` when it failed. */
  status: "idle" | "loading" | "ready" | "failed";
  /** The level the server answered; null before the first answer. */
  level: ConversationTraceLevel | null;
  /** A turn runs in the conversation, as the newest read saw it. */
  isRunLive: boolean;
  /** Turns older than the oldest one read exist, as the page read that holds the oldest turn said. */
  hasOlderTurns: boolean;
  /** Turns of the whole conversation, as the newest read counted them; null before the first answer. */
  totalTurnCount: number | null;
}

const DEFAULT_PAGE_SIZE = 20;
const DEFAULT_POLL_INTERVAL_MS = 1500;
const EMPTY_STATE: ConversationTraceState = { turns: [], status: "idle", level: null, isRunLive: false, hasOlderTurns: false, totalTurnCount: null };

type TraceRead = { kind: "newest" } | { kind: "follow"; afterMessageIndex: number } | { kind: "older"; fromTurnNumber: number; limit: number };

export class ConversationTraceLoader {
  protected readonly level: ConversationTraceLevel;
  protected readonly pageSize: number;
  protected readonly turnsByNumber = new Map<number, ConversationTurnTrace>();
  protected readonly listeners = new Set<() => void>();
  /** The turns a component waits for, by the id of the message that started them, with how many wait. */
  protected readonly wantedTurnMessageIds = new Map<number, number>();
  /** The turns that run right now, with how many components follow each. */
  protected readonly liveTurnMessageIds = new Map<number, number>();
  /** Turns that ended since the last follow read: that read returns them whole once more. */
  protected readonly endedTurnMessageIds = new Set<number>();
  /** The revision at which a wanted turn newer than everything held was last looked for. */
  protected readonly lookedForAtRevision = new Map<number, number>();
  protected state: ConversationTraceState = EMPTY_STATE;
  protected newestMessageIndex: number | null = null;
  protected hasReadNewest = false;
  protected wantsNewest = false;
  protected needsFollowRead = false;
  protected isReading = false;
  protected isPumpScheduled = false;
  /** Counts what could have changed the trace: a changed conversation, a poll tick. A failed read waits for the next. */
  protected revision = 0;
  protected failedAtRevision: number | null = null;
  protected conversationRevision: string | number | null = null;
  protected followerCount = 0;
  protected pollTimer: ReturnType<typeof setInterval> | null = null;
  protected pollIntervalMs = DEFAULT_POLL_INTERVAL_MS;

  constructor(
    protected readonly client: ConversationTraceClient,
    protected readonly conversationId: number,
    options: ConversationTraceLoaderOptions = {},
  ) {
    this.level = options.level ?? "STEPS";
    this.pageSize = Math.max(1, options.pageSize ?? DEFAULT_PAGE_SIZE);
  }

  subscribe = (listener: () => void): (() => void) => {
    this.listeners.add(listener);
    return () => {
      this.listeners.delete(listener);
    };
  };

  getState = (): ConversationTraceState => this.state;

  /** The turn a message started, when it was read. */
  findTurn(turnMessageId: number): ConversationTurnTrace | null {
    for (const turn of this.turnsByNumber.values()) {
      if (turn.turnMessageId === turnMessageId) return turn;
    }
    return null;
  }

  /**
   * A component shows the turn of this message: the loader reads until it holds the turn or knows the message started
   * none. Returns the release (the component is gone).
   */
  requestTurn(turnMessageId: number): () => void {
    this.wantedTurnMessageIds.set(turnMessageId, (this.wantedTurnMessageIds.get(turnMessageId) ?? 0) + 1);
    this.schedulePump();
    return () => {
      const remaining = (this.wantedTurnMessageIds.get(turnMessageId) ?? 1) - 1;
      if (remaining > 0) this.wantedTurnMessageIds.set(turnMessageId, remaining);
      else {
        this.wantedTurnMessageIds.delete(turnMessageId);
        this.lookedForAtRevision.delete(turnMessageId);
      }
    };
  }

  /** A component shows the conversation's newest turns (a pane, a sub-agent's trace): the newest window is read. */
  requestNewestTurns(): void {
    this.wantsNewest = true;
    this.schedulePump();
  }

  /**
   * The turn of this message runs: the loader follows it with a read of the changed turns every `pollIntervalMs` until
   * the returned function is called (the turn ended), then reads it once more for its final figures.
   */
  followLiveTurn(turnMessageId: number, pollIntervalMs: number = DEFAULT_POLL_INTERVAL_MS): () => void {
    this.liveTurnMessageIds.set(turnMessageId, (this.liveTurnMessageIds.get(turnMessageId) ?? 0) + 1);
    const stopFollowing = this.followChanges(pollIntervalMs);
    return () => {
      const remaining = (this.liveTurnMessageIds.get(turnMessageId) ?? 1) - 1;
      if (remaining > 0) this.liveTurnMessageIds.set(turnMessageId, remaining);
      else {
        this.liveTurnMessageIds.delete(turnMessageId);
        this.endedTurnMessageIds.add(turnMessageId);
      }
      stopFollowing();
    };
  }

  /**
   * Reads the changed turns every `pollIntervalMs` until the returned function is called, then once more: for a
   * component that shows a conversation while it runs without naming a turn (a sub-agent's trace).
   */
  followChanges(pollIntervalMs: number = DEFAULT_POLL_INTERVAL_MS): () => void {
    this.followerCount += 1;
    this.pollIntervalMs = Math.max(250, pollIntervalMs);
    this.startPolling();
    this.noteChange();
    let isReleased = false;
    return () => {
      if (isReleased) return;
      isReleased = true;
      this.followerCount -= 1;
      if (this.followerCount <= 0) this.stopPolling();
      this.noteChange();
    };
  }

  /**
   * Tells the loader where the conversation stands (a value that changes with every new message, e.g. its message
   * count and newest id). A changed value makes the loader read the changed turns.
   */
  noteConversationRevision(conversationRevision: string | number): void {
    if (this.conversationRevision === conversationRevision) return;
    const isFirst = this.conversationRevision === null;
    this.conversationRevision = conversationRevision;
    // The first value only names where the conversation stood when its first read started.
    if (!isFirst) this.noteChange();
  }

  /** Reads the changed turns now (the stop of a turn was accepted, a diff was stored). */
  refresh(): void {
    this.noteChange();
  }

  /** Stops the loader's timer; the turns it holds stay readable. */
  dispose(): void {
    this.stopPolling();
    this.listeners.clear();
  }

  protected noteChange(): void {
    this.revision += 1;
    if (this.hasReadNewest) this.needsFollowRead = true;
    this.schedulePump();
  }

  protected startPolling(): void {
    this.stopPolling();
    this.pollTimer = setInterval(() => this.noteChange(), this.pollIntervalMs);
  }

  protected stopPolling(): void {
    if (this.pollTimer !== null) clearInterval(this.pollTimer);
    this.pollTimer = null;
  }

  /** Every request of one tick becomes one decision: the components of a thread mount together. */
  protected schedulePump(): void {
    if (this.isPumpScheduled) return;
    this.isPumpScheduled = true;
    queueMicrotask(() => {
      this.isPumpScheduled = false;
      this.pump();
    });
  }

  protected pump(): void {
    if (this.isReading) return;
    const read = this.chooseNextRead();
    if (read === null) return;
    this.isReading = true;
    if (!this.hasReadNewest) this.publish({ status: "loading" });
    const revisionAtStart = this.revision;
    void this.runRead(read)
      .then(
        (traces) => {
          this.failedAtRevision = null;
          this.acceptRead(read, traces);
        },
        () => {
          // The trace is an addition to the thread: a failed read shows nothing and waits for the next change.
          this.failedAtRevision = revisionAtStart;
          if (read.kind === "follow") this.needsFollowRead = false;
          if (!this.hasReadNewest) this.publish({ status: "failed" });
        },
      )
      .finally(() => {
        this.isReading = false;
        this.pump();
      });
  }

  protected runRead(read: TraceRead): Promise<ConversationTurnTraces> {
    const getTurnTraces = this.client.getTurnTraces;
    if (!getTurnTraces) return Promise.reject(new Error("The conversation client reads no turn traces."));
    if (read.kind === "newest") return getTurnTraces(this.conversationId, { level: this.level, limit: this.pageSize });
    if (read.kind === "follow") return getTurnTraces(this.conversationId, { level: this.level, afterMessageIndex: read.afterMessageIndex });
    return getTurnTraces(this.conversationId, { level: this.level, fromTurnNumber: read.fromTurnNumber, limit: read.limit });
  }

  /** The one read to run next, or null when the loader holds everything that is wanted. */
  protected chooseNextRead(): TraceRead | null {
    // A failed read is tried again only after something changed.
    if (this.failedAtRevision !== null && this.failedAtRevision === this.revision) return null;
    const hasWishes = this.wantedTurnMessageIds.size > 0 || this.wantsNewest || this.followerCount > 0;
    if (!this.hasReadNewest) return hasWishes ? { kind: "newest" } : null;

    const sortedTurns = this.state.turns;
    const initiatorIds = sortedTurns.map((turn) => turn.turnMessageId).filter((id): id is number => id !== null);
    const newestInitiatorId = initiatorIds.length > 0 ? initiatorIds[initiatorIds.length - 1] : null;
    const oldestInitiatorId = initiatorIds.length > 0 ? initiatorIds[0] : null;
    const oldestTurnNumber = sortedTurns.length > 0 ? sortedTurns[0].turnNumber : null;

    let smallestMissingOlderId: number | null = null;
    for (const turnMessageId of this.wantedTurnMessageIds.keys()) {
      if (this.findTurn(turnMessageId) !== null) continue;
      if (newestInitiatorId === null || turnMessageId > newestInitiatorId) {
        // Newer than everything held: its turn may have started since the last read. Looked for once per change.
        if (this.lookedForAtRevision.get(turnMessageId) !== this.revision) {
          this.lookedForAtRevision.set(turnMessageId, this.revision);
          this.needsFollowRead = true;
        }
      } else if (oldestInitiatorId !== null && turnMessageId < oldestInitiatorId && this.state.hasOlderTurns) {
        smallestMissingOlderId = smallestMissingOlderId === null ? turnMessageId : Math.min(smallestMissingOlderId, turnMessageId);
      }
      // A message between two held turns started none.
    }

    if (this.needsFollowRead) {
      const afterMessageIndex = this.readFollowPosition();
      return afterMessageIndex === null ? { kind: "newest" } : { kind: "follow", afterMessageIndex };
    }
    if (smallestMissingOlderId !== null && oldestTurnNumber !== null && oldestTurnNumber > 1) {
      const fromTurnNumber = Math.max(1, oldestTurnNumber - this.pageSize);
      return { kind: "older", fromTurnNumber, limit: oldestTurnNumber - fromTurnNumber };
    }
    return null;
  }

  /**
   * The position a follow read asks after: the newest row read, moved back before the first row of every turn that
   * runs or just ended, so those turns come back whole (a step's status changes without a new row).
   */
  protected readFollowPosition(): number | null {
    if (this.newestMessageIndex === null) return null;
    let position = this.newestMessageIndex;
    for (const turn of this.turnsByNumber.values()) {
      const isFollowed =
        turn.isRunning ||
        (turn.turnMessageId !== null && (this.liveTurnMessageIds.has(turn.turnMessageId) || this.endedTurnMessageIds.has(turn.turnMessageId)));
      if (isFollowed && turn.turnMessageIndex !== null) position = Math.min(position, turn.turnMessageIndex - 1);
    }
    return position;
  }

  /**
   * Whether turns older than the held ones exist after `traces` was read. Only a page read knows (the newest page, a
   * page of older turns), and only the page that reaches back at least as far as the oldest held turn decides; a
   * follow-up read is no page and leaves the fact as it is.
   */
  protected readHasOlderTurns(read: TraceRead, traces: ConversationTurnTraces): boolean {
    if (read.kind === "follow") return this.state.hasOlderTurns;
    const oldestHeldTurnNumber = this.state.turns.length > 0 ? this.state.turns[0].turnNumber : null;
    const firstTurnNumberOfPage = traces.firstTurnNumber ?? (traces.turns.length > 0 ? traces.turns[0].turnNumber : null);
    if (oldestHeldTurnNumber === null) return traces.hasOlderTurns;
    if (firstTurnNumberOfPage === null) return this.state.hasOlderTurns;
    return firstTurnNumberOfPage <= oldestHeldTurnNumber ? traces.hasOlderTurns : this.state.hasOlderTurns;
  }

  protected acceptRead(read: TraceRead, traces: ConversationTurnTraces): void {
    let hasChanged = !this.hasReadNewest;
    const hasOlderTurns = this.readHasOlderTurns(read, traces);
    const totalTurnCount = traces.totalTurnCount ?? this.state.totalTurnCount;
    if (read.kind !== "older") {
      this.hasReadNewest = true;
      this.needsFollowRead = false;
      this.endedTurnMessageIds.clear();
      if (traces.newestMessageIndex !== null) this.newestMessageIndex = traces.newestMessageIndex;
    }
    for (const turn of traces.turns) {
      const heldTurn = this.turnsByNumber.get(turn.turnNumber);
      // An unchanged turn keeps its object, so its rows do not render again.
      if (heldTurn !== undefined && JSON.stringify(heldTurn) === JSON.stringify(turn)) continue;
      this.turnsByNumber.set(turn.turnNumber, turn);
      hasChanged = true;
    }
    const isRunLive = read.kind === "older" ? this.state.isRunLive : traces.isRunLive;
    const level = traces.level;
    if (
      !hasChanged &&
      isRunLive === this.state.isRunLive &&
      level === this.state.level &&
      hasOlderTurns === this.state.hasOlderTurns &&
      totalTurnCount === this.state.totalTurnCount &&
      this.state.status === "ready"
    ) {
      return;
    }
    const turns = [...this.turnsByNumber.values()].sort((first, second) => first.turnNumber - second.turnNumber);
    this.publish({ turns, status: "ready", level, isRunLive, hasOlderTurns, totalTurnCount });
  }

  protected publish(change: Partial<ConversationTraceState>): void {
    this.state = { ...this.state, ...change };
    for (const listener of [...this.listeners]) listener();
  }
}

const loadersByClient = new WeakMap<object, Map<string, ConversationTraceLoader>>();

/**
 * The loader of a conversation's trace at one level: one per client, conversation and level, so every component that
 * shows a turn of that conversation shares its reads and what it holds.
 */
export const getConversationTraceLoader = (
  client: ConversationTraceClient,
  conversationId: number,
  options: ConversationTraceLoaderOptions = {},
): ConversationTraceLoader => {
  let loaders = loadersByClient.get(client);
  if (loaders === undefined) {
    loaders = new Map();
    loadersByClient.set(client, loaders);
  }
  const key = `${conversationId}:${options.level ?? "STEPS"}:${options.pageSize ?? DEFAULT_PAGE_SIZE}`;
  let loader = loaders.get(key);
  if (loader === undefined) {
    loader = new ConversationTraceLoader(client, conversationId, options);
    loaders.set(key, loader);
  }
  return loader;
};

/** Drops the loaders of a client (a test, a sign-out): their timers stop and the next read starts over. */
export const releaseConversationTraceLoaders = (client: ConversationTraceClient): void => {
  const loaders = loadersByClient.get(client);
  if (loaders === undefined) return;
  for (const loader of loaders.values()) loader.dispose();
  loadersByClient.delete(client);
};
