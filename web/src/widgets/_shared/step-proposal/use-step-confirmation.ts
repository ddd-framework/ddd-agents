import { useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import type { AgentsConversationClient } from "../../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../../client/AgentsConversationClientContext";
import {
  AgentsClientError,
  type ConversationStepConfirmation,
  type ConversationStepConfirmationStatus,
} from "../../../contract/conversation";
import { StepConfirmationRefreshContext } from "./step-confirmation-refresh";
import { hashToConfirm, readShownStepStatus } from "./step-confirmation-state";

/** How often a RUNNING step is read again until it ran. */
export const RUNNING_STEP_READ_INTERVAL_MS = 3000;

/** What went wrong last; each has its own line. */
/**
 * What went wrong last; each has its own line. `bundleChanged`: the server refused the run because the bundle's list
 * changed since it was read (HTTP 409) — the list is read again and the owner reviews it and clicks again.
 */
export type StepConfirmationProblem = "loadFailed" | "runFailed" | "discardFailed" | "bundleChanged";

/** The action a click started. */
export type StepConfirmationAction = "run" | "discard";

/** The three port functions a step widget acts through, when the binding has them. */
export interface StepConfirmationPort {
  getStepConfirmation: NonNullable<AgentsConversationClient["getStepConfirmation"]>;
  executeStepConfirmation: AgentsConversationClient["executeStepConfirmation"];
  discardStepConfirmation: AgentsConversationClient["discardStepConfirmation"];
}

/** The port of a client, or null when it cannot read steps. */
export const readStepConfirmationPort = (client: AgentsConversationClient | null): StepConfirmationPort | null => {
  const getStepConfirmation = client?.getStepConfirmation;
  if (!client || !getStepConfirmation) return null;
  return {
    getStepConfirmation: getStepConfirmation.bind(client),
    executeStepConfirmation: client.executeStepConfirmation?.bind(client),
    discardStepConfirmation: client.discardStepConfirmation?.bind(client),
  };
};

/** The port of the conversation client in reach, or null. */
export const useStepConfirmationPort = (): StepConfirmationPort | null => {
  const client = useOptionalAgentsConversationClient();
  return useMemo(() => readStepConfirmationPort(client), [client]);
};

/** A refusal that means the stored step is not the one shown any more (HTTP 400: its hash changed). */
export const isChangedStepRefusal = (caught: unknown): boolean => caught instanceof AgentsClientError && caught.httpStatus === 400;

/**
 * A refusal that means the bundle's list is not the one read any more (HTTP 409: a step joined or left since the read,
 * or the server wants the list's hash). Never retried on its own: the owner reviews the list read again.
 */
export const isChangedBundleRefusal = (caught: unknown): boolean => caught instanceof AgentsClientError && caught.httpStatus === 409;

/** The state of one stored step as a widget shows it, and the owner's two actions on it. */
export interface StepConfirmationState {
  /** The step as last read; null before the first read or when it failed. */
  stepConfirmation: ConversationStepConfirmation | null;
  /** The first read is under way. */
  isLoading: boolean;
  /** The state shown (an OPEN step past its expiry reads EXPIRED); null before the first read. */
  shownStatus: ConversationStepConfirmationStatus | null;
  /** What went wrong last, or null. */
  problem: StepConfirmationProblem | null;
  /** The step changed since the block was written (the hash differs) or the server refused the run as changed. */
  isChanged: boolean;
  /** The server refused the run because the bundle's list changed since it was read (HTTP 409); the list is read again. */
  isBundleChanged: boolean;
  /** The step waits for the click and has a hash to confirm. */
  isOpen: boolean;
  /** The binding can run and discard (both port functions exist). */
  canAct: boolean;
  /** The action under way, or null. */
  busyAction: StepConfirmationAction | null;
  /** Reads the step again (the retry of a failed read). */
  reload: () => void;
  /** Runs (with the hash of the step as read) or discards the step; the state after it is read again. */
  act: (action: StepConfirmationAction) => Promise<void>;
}

/**
 * The life of one stored step a widget shows (the generic `OwnerStepConfirmation` and every proposal widget): reads it
 * through the port, reads a RUNNING step again until it ran, runs it with the hash of the step as read (never the
 * block's), discards it, and after each action reads the stored state again. When a step-state signal arrives in the
 * chat (the refresh key of {@see StepConfirmationRefreshContext} changes: the owner's typed agreement ran a step, a
 * click in another tab, a step expired), a step that still waits or runs is read again, so its card shows the server's
 * state without a reload. A step that hashes otherwise than the
 * block's `contentHash`, or that the server refuses as changed (HTTP 400), is `isChanged`: shown with a notice and
 * confirmed anew. No chat message is ever sent: the server signals the conversation.
 */
export const useStepConfirmation = (
  port: StepConfirmationPort,
  conversationId: number,
  stepConfirmationId: number,
  widgetContentHash: string,
): StepConfirmationState => {
  const [stepConfirmation, setStepConfirmation] = useState<ConversationStepConfirmation | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [problem, setProblem] = useState<StepConfirmationProblem | null>(null);
  const [wasRefusedAsChanged, setWasRefusedAsChanged] = useState(false);
  const [busyAction, setBusyAction] = useState<StepConfirmationAction | null>(null);
  /** Counts finished reads, failed ones too: a RUNNING step is read again after a failed read as well. */
  const [finishedReadCount, setFinishedReadCount] = useState(0);
  const busyActionRef = useRef<StepConfirmationAction | null>(null);
  const isMountedRef = useRef(true);

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  /** Reads the step as stored; `true` when it was read. */
  const readStep = useCallback(async (): Promise<boolean> => {
    try {
      const readStepConfirmation = await port.getStepConfirmation(conversationId, stepConfirmationId);
      if (!isMountedRef.current) return false;
      setStepConfirmation(readStepConfirmation);
      // A read that works again clears its own failure; a step that came to an end clears every earlier one (another
      // tab may have run it first).
      const readStatus = readShownStepStatus(readStepConfirmation, Date.now());
      const hasEnded = readStatus !== "OPEN" && readStatus !== "RUNNING";
      setProblem((earlierProblem) => (hasEnded || earlierProblem === "loadFailed" ? null : earlierProblem));
      return true;
    } catch {
      if (isMountedRef.current) setProblem("loadFailed");
      return false;
    } finally {
      if (isMountedRef.current) {
        setIsLoading(false);
        setFinishedReadCount((count) => count + 1);
      }
    }
  }, [port, conversationId, stepConfirmationId]);

  useEffect(() => {
    setIsLoading(true);
    setProblem(null);
    void readStep();
  }, [readStep]);

  const shownStatus = stepConfirmation === null ? null : readShownStepStatus(stepConfirmation, Date.now());

  // A RUNNING step is read again until it ran, after a failed read too: its outcome is the server's to tell. It stops
  // at an end state and on unmount.
  useEffect(() => {
    if (shownStatus !== "RUNNING" || busyAction !== null) return undefined;
    const timer = setTimeout(() => void readStep(), RUNNING_STEP_READ_INTERVAL_MS);
    return () => clearTimeout(timer);
  }, [shownStatus, busyAction, finishedReadCount, readStep]);

  // A step-state signal arrived in the chat: a card whose step still waits (or runs) reads it again — an ended step
  // never changes. Not the first render (the mount reads anyway) and not during the card's own action.
  const refreshKey = useContext(StepConfirmationRefreshContext);
  const readRefreshKeyRef = useRef(refreshKey);
  const storedStatus = stepConfirmation?.status ?? null;
  useEffect(() => {
    if (readRefreshKeyRef.current === refreshKey) return;
    readRefreshKeyRef.current = refreshKey;
    if (busyActionRef.current !== null || (storedStatus !== null && storedStatus !== "OPEN" && storedStatus !== "RUNNING")) return;
    void readStep();
  }, [refreshKey, storedStatus, readStep]);

  const reload = useCallback(() => {
    setIsLoading(true);
    setProblem(null);
    void readStep();
  }, [readStep]);

  const act = async (action: StepConfirmationAction): Promise<void> => {
    if (busyActionRef.current !== null || stepConfirmation === null) return;
    const contentHash = hashToConfirm(stepConfirmation);
    const execute = port.executeStepConfirmation;
    const discard = port.discardStepConfirmation;
    if (!execute || !discard || (action === "run" && contentHash === null)) return;
    busyActionRef.current = action;
    setBusyAction(action);
    setProblem(null);
    setWasRefusedAsChanged(false);
    try {
      const answeredStep =
        action === "run" && contentHash !== null
          ? await execute(conversationId, stepConfirmationId, contentHash, stepConfirmation.bundleHash ?? null)
          : await discard(conversationId, stepConfirmationId);
      if (isMountedRef.current) setStepConfirmation(answeredStep);
    } catch (caught) {
      if (isMountedRef.current) {
        if (isChangedStepRefusal(caught)) setWasRefusedAsChanged(true);
        else if (action === "run" && isChangedBundleRefusal(caught)) setProblem("bundleChanged");
        else setProblem(action === "run" ? "runFailed" : "discardFailed");
      }
    } finally {
      // the state after the action is the server's: read it again (a refusal for a closed step shows why)
      await readStep();
      busyActionRef.current = null;
      if (isMountedRef.current) setBusyAction(null);
    }
  };

  const isChanged =
    wasRefusedAsChanged || (stepConfirmation !== null && stepConfirmation.contentHash !== null && stepConfirmation.contentHash !== widgetContentHash);
  return {
    stepConfirmation,
    isLoading,
    shownStatus,
    problem,
    isChanged,
    isBundleChanged: problem === "bundleChanged",
    isOpen: shownStatus === "OPEN" && hashToConfirm(stepConfirmation) !== null,
    canAct: port.executeStepConfirmation !== undefined && port.discardStepConfirmation !== undefined,
    busyAction,
    reload,
    act,
  };
};
