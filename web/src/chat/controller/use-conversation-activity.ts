import { useCallback, useEffect, useRef, useState } from "react";

import { useAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { ConversationActivity, ConversationBackgroundJob } from "../../contract/conversation";
import { ActivityElement, isDifferentTurn, mergeActivityElements } from "./merge-activity-elements";

/** At most one activity request per this many milliseconds per conversation, whatever the tick rate. */
export const ACTIVITY_REQUEST_WINDOW_MS = 3000;
/** While a turn runs, a request also fires on this cadence: the floor for a dead signal. */
export const RUNNING_FLOOR_MS = 4000;
/**
 * Once the signal no longer says "running", this many failed requests in a row end the turn on screen: an endpoint that
 * keeps failing must not keep the face working and ask again every {@link RUNNING_FLOOR_MS} while the chat is open.
 */
export const MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED = 3;

type Params = {
  conversationId: number;
  /** The signal's run status: "running" while a turn drives, "idle" / "failed" when it ended, null before the first read. */
  runStatus: string | null;
  /** Advances on every signal tick the host acts on (its message refetch); each advance asks for the activity too. */
  signalVersion: number;
  enabled?: boolean;
  /** At most one request per this many milliseconds. Default {@link ACTIVITY_REQUEST_WINDOW_MS}. */
  activityRequestWindowMs?: number;
  /** The request cadence while a turn runs. Default {@link RUNNING_FLOOR_MS}. */
  runningFloorMs?: number;
};

type Result = {
  /** The rows of the stack in row order; empty before the first turn of this mount. */
  elements: ActivityElement[];
  /** Whether the narrated turn is still in flight. */
  running: boolean;
  /** The message that started the narrated turn, as the endpoint named it; null before its first answer. */
  turnMessageId: number | null;
  /** The background jobs of the conversation whose end is not reported yet, as the newest answer named them. */
  runningBackgroundJobs: ConversationBackgroundJob[];
  /** Asks for the activity at once (after the owner stopped a job), past the throttle. */
  refresh: () => void;
  /**
   * The facts of the newest answer beside its lines (a reader's read: the phases of the running calls, the turn's
   * start, its steps, the files in the scan, the task plan); null before the first answer.
   */
  facts: ActivityFacts | null;
};

/** The facts of an activity answer beside its lines and jobs. */
export type ActivityFacts = Pick<
  ConversationActivity,
  "livePhases" | "turnStartedAt" | "stepCount" | "pendingScanFileCount" | "taskPlanItemCount" | "taskPlanDoneItemCount" | "taskPlanCurrentItemTitle"
>;

/**
 * What the agent is doing for the customer right now: pulls the conversation client's
 * `getConversationActivity` (`AgentsConversationClientProvider`) while the customer watches a running turn and merges the answer into the stack. Frontend-driven on purpose: nothing is
 * generated for a hidden tab or a closed chat. The turn is pinned when it starts (`turnMessageId` from the first
 * answer), so a message the customer sends mid-turn does not move the window. Debounced to one request per
 * {@link ACTIVITY_REQUEST_WINDOW_MS} (or the host's `activityRequestWindowMs`) with one trailing request after a burst; a terminal status fires one request for
 * the finished lines, and the requests go on until the endpoint answers that the turn ended — then the stack rests
 * until the next turn. A failed run ends the turn with that last request, whatever it answers, and so do
 * {@link MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED} failed requests in a row once the signal stopped saying "running"
 * (those also drop the background jobs of the last answer, so the floor rests).
 * The answer also names the conversation's background jobs whose end is not reported yet: while it names any, the
 * requests go on at the floor's cadence and on every signal tick, whatever the turn does (a job runs on after the turn
 * that started it answered).
 * Opening a conversation (a new `conversationId`, or `enabled` turning on) reads once at once — on tab return when the
 * tab is hidden — so a job that runs while the conversation rests shows its line without waiting for a signal; with no
 * job and no turn in flight that read is the only one until the next trigger.
 */
export const useConversationActivity = ({
  conversationId,
  runStatus,
  signalVersion,
  enabled = true,
  activityRequestWindowMs = ACTIVITY_REQUEST_WINDOW_MS,
  runningFloorMs = RUNNING_FLOOR_MS,
}: Params): Result => {
  const conversationClient = useAgentsConversationClient();
  const [elements, setElements] = useState<ActivityElement[]>([]);
  const [running, setRunning] = useState(false);
  const [turnMessageId, setTurnMessageId] = useState<number | null>(null);
  const [runningBackgroundJobs, setRunningBackgroundJobs] = useState<ConversationBackgroundJob[]>([]);
  const [facts, setFacts] = useState<ActivityFacts | null>(null);
  // Whether the newest answer named a background job: the requests go on while one runs, without a turn.
  const hasRunningBackgroundJobsRef = useRef(false);
  const turnMessageIdRef = useRef<number | null>(null);
  const elementsRef = useRef<ActivityElement[]>([]);
  const inFlightRef = useRef(false);
  // The conversation the request in flight reads, and the one shown: an answer for another conversation is dropped.
  const inFlightConversationIdRef = useRef<number | null>(null);
  const conversationIdRef = useRef(conversationId);
  // The conversation the read on opening was made for; null while disabled, so turning on reads again.
  const openedConversationIdRef = useRef<number | null>(null);
  const trailingRef = useRef(false);
  const lastRequestAtRef = useRef(0);
  const trailingTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const runningRef = useRef(false);
  // What the endpoint said last about the pinned turn: still running or ended. The signal reports the parent
  // conversation IDLE while its helpers run, so a signal "running" after "idle" is not by itself a new turn.
  const answeredRunningRef = useRef(false);
  // The signal's run status as the answers read it: they land after the status may have changed.
  const runStatusRef = useRef<string | null>(runStatus);
  const consecutiveFailedRequestsRef = useRef(0);
  // The throttled entry, reachable from the request's own trailing call without a dependency cycle.
  const requestActivityRef = useRef<((immediate?: boolean) => void) | null>(null);

  useEffect(() => {
    elementsRef.current = elements;
  }, [elements]);

  const performRequest = useCallback(async () => {
    if (!enabled || !Number.isFinite(conversationId) || conversationId <= 0) return;
    if (inFlightRef.current) {
      trailingRef.current = true;
      return;
    }
    inFlightRef.current = true;
    inFlightConversationIdRef.current = conversationId;
    lastRequestAtRef.current = Date.now();
    try {
      const response = await conversationClient.getConversationActivity(conversationId, turnMessageIdRef.current);
      // The viewer switched conversations while this read was out: its answer belongs to the old one.
      if (conversationIdRef.current !== conversationId) return;
      const answeredTurn = response.turnMessageId;
      // A new turn started since the stack was pinned: the rows of the old turn fall away, the new turn starts clean.
      const newTurn = isDifferentTurn(turnMessageIdRef.current, answeredTurn);
      turnMessageIdRef.current = answeredTurn;
      setTurnMessageId(answeredTurn);
      const merged = mergeActivityElements(newTurn ? [] : elementsRef.current, response.elements);
      elementsRef.current = merged;
      setElements(merged);
      const answeredBackgroundJobs = response.runningBackgroundJobs ?? [];
      hasRunningBackgroundJobsRef.current = answeredBackgroundJobs.length > 0;
      setRunningBackgroundJobs(answeredBackgroundJobs);
      setFacts({
        livePhases: response.livePhases ?? [],
        turnStartedAt: response.turnStartedAt ?? null,
        stepCount: response.stepCount ?? null,
        pendingScanFileCount: response.pendingScanFileCount ?? null,
        taskPlanItemCount: response.taskPlanItemCount ?? null,
        taskPlanDoneItemCount: response.taskPlanDoneItemCount ?? null,
        taskPlanCurrentItemTitle: response.taskPlanCurrentItemTitle ?? null,
      });
      consecutiveFailedRequestsRef.current = 0;
      // A failed run has ended, whatever its steps say: a tool call the failure left open answers "running" forever.
      answeredRunningRef.current = response.turnRunning && runStatusRef.current !== "failed";
      setRunning(answeredRunningRef.current);
    } catch {
      if (conversationIdRef.current !== conversationId) return;
      // best-effort: the states of the next answer replace whatever is missing now — unless the turn is known to have
      // ended (the run failed) or the endpoint keeps failing after the signal stopped saying "running".
      consecutiveFailedRequestsRef.current += 1;
      const keepsFailingAfterSignalEnded =
        runStatusRef.current !== "running" && consecutiveFailedRequestsRef.current >= MAX_FAILED_REQUESTS_AFTER_SIGNAL_ENDED;
      if (runStatusRef.current === "failed" || keepsFailingAfterSignalEnded) {
        answeredRunningRef.current = false;
        setRunning(false);
      }
      if (keepsFailingAfterSignalEnded) {
        // the jobs of the last answer would keep the floor asking and their lines with clock and stop button standing:
        // they go too; the next signal tick or opening reads them again
        hasRunningBackgroundJobsRef.current = false;
        setRunningBackgroundJobs([]);
      }
    } finally {
      inFlightRef.current = false;
      inFlightConversationIdRef.current = null;
      if (trailingRef.current) {
        trailingRef.current = false;
        // held back behind a read of the previous conversation: the opened one reads at once, not after the window
        requestActivityRef.current?.(conversationIdRef.current !== conversationId);
      }
    }
  }, [conversationId, conversationClient, enabled]);

  // The one throttle every trigger goes through: at most one request per window, one trailing call for a burst.
  const requestActivity = useCallback(
    (immediate = false) => {
      if (typeof document !== "undefined" && document.hidden) return;
      if (immediate) {
        if (trailingTimerRef.current !== null) {
          clearTimeout(trailingTimerRef.current);
          trailingTimerRef.current = null;
        }
        void performRequest();
        return;
      }
      const sinceLast = Date.now() - lastRequestAtRef.current;
      if (sinceLast >= activityRequestWindowMs) {
        void performRequest();
        return;
      }
      if (trailingTimerRef.current === null) {
        trailingTimerRef.current = setTimeout(() => {
          trailingTimerRef.current = null;
          void performRequest();
        }, activityRequestWindowMs - sinceLast);
      }
    },
    [performRequest, activityRequestWindowMs],
  );
  useEffect(() => {
    requestActivityRef.current = requestActivity;
  }, [requestActivity]);

  // Turn start: drop whatever the previous (already rested) turn left on screen BEFORE asking again — otherwise the
  // first response for the new turn would merge its rows into the old ones still sitting in state (the bug: sending
  // a new message while the previous turn's stack is still shown left the old rows in place with the new ones
  // appended). Unpin, clear the stack, mark it running so the UI switches to the live ticker at once, then request.
  // Turn end: one last request for the finished lines (the response's own `turnRunning` flips `running` false once
  // that lands, not this effect — so the ticker keeps whatever it has until the terminal answer is in).
  useEffect(() => {
    runStatusRef.current = runStatus;
    const isRunning = runStatus === "running";
    const wasRunning = runningRef.current;
    runningRef.current = isRunning;
    if (isRunning && !wasRunning) {
      consecutiveFailedRequestsRef.current = 0;
      // A fresh turn only when the endpoint said the pinned one had ended; while helpers run the parent's signal
      // flips idle and back, and the ticker must keep its rows (a different answered turn resets it anyway).
      if (!answeredRunningRef.current) {
        turnMessageIdRef.current = null;
        setTurnMessageId(null);
        elementsRef.current = [];
        setElements([]);
      }
      setRunning(true);
      requestActivity(true);
    } else if (!isRunning && wasRunning) {
      requestActivity(true);
    }
  }, [runStatus, requestActivity]);

  // Every signal tick the host acts on asks for the activity too (throttled above).
  useEffect(() => {
    if (signalVersion > 0 && (runningRef.current || hasRunningBackgroundJobsRef.current)) {
      requestActivity();
    }
  }, [signalVersion, requestActivity]);

  // The floor while the turn is in flight (a dead signal, a long tool) and the catch-up on tab return. In flight until
  // the endpoint itself answers that the turn ended, not only while the signal says "running": the signal reports the
  // parent idle while its helpers work, a turn can end while the tab is hidden (the terminal request above is then
  // skipped), and that request can fail. Stopping at the signal would leave `running` true until the next turn. The
  // catch in performRequest bounds it: a failed run, or failed requests in a row, set `running` false.
  useEffect(() => {
    if (!enabled || (runStatus !== "running" && !running && runningBackgroundJobs.length === 0)) return;
    const interval = setInterval(() => requestActivity(), runningFloorMs);
    const onVisibilityChange = () => {
      if (!document.hidden) requestActivity(true);
    };
    document.addEventListener("visibilitychange", onVisibilityChange);
    return () => {
      clearInterval(interval);
      document.removeEventListener("visibilitychange", onVisibilityChange);
    };
  }, [enabled, runStatus, running, runningBackgroundJobs.length, requestActivity, runningFloorMs]);

  // A different conversation: nothing of the old one is shown.
  useEffect(() => {
    conversationIdRef.current = conversationId;
    turnMessageIdRef.current = null;
    setTurnMessageId(null);
    elementsRef.current = [];
    setElements([]);
    setRunning(false);
    hasRunningBackgroundJobsRef.current = false;
    setRunningBackgroundJobs([]);
    consecutiveFailedRequestsRef.current = 0;
    return () => {
      if (trailingTimerRef.current !== null) {
        clearTimeout(trailingTimerRef.current);
        trailingTimerRef.current = null;
      }
    };
  }, [conversationId]);

  // Opening a conversation reads once: the route names the running background jobs on every read, also while the
  // conversation rests, so a job that does not wake the agent shows its line at once instead of after the next signal.
  // A hidden tab reads when it shows again. A read already out for this conversation (a turn that runs on opening)
  // counts as this read.
  useEffect(() => {
    if (!enabled || !Number.isFinite(conversationId) || conversationId <= 0) {
      openedConversationIdRef.current = null;
      return;
    }
    if (openedConversationIdRef.current === conversationId) return;
    const readOnOpening = () => {
      openedConversationIdRef.current = conversationId;
      if (inFlightRef.current && inFlightConversationIdRef.current === conversationId) return;
      requestActivity(true);
    };
    if (typeof document === "undefined" || !document.hidden) {
      readOnOpening();
      return;
    }
    const onVisibilityChange = () => {
      if (!document.hidden && openedConversationIdRef.current !== conversationId) readOnOpening();
    };
    document.addEventListener("visibilitychange", onVisibilityChange);
    return () => document.removeEventListener("visibilitychange", onVisibilityChange);
  }, [conversationId, enabled, requestActivity]);

  const refresh = useCallback(() => requestActivity(true), [requestActivity]);

  return { elements, running, turnMessageId, runningBackgroundJobs, refresh, facts };
};
