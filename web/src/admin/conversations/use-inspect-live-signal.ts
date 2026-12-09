import { useEffect, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import type { ConversationChangeSignal } from "../../contract/conversation";

/** `off`: the client has no change signal (the screen reads at an interval); `live`: subscribed; `disconnected`: the signal ended. */
export type InspectLiveState = "off" | "live" | "disconnected";

/** The shortest time between two reads a burst of signals starts. */
export const INSPECT_LIVE_SIGNAL_THROTTLE_MS = 1200;

/** The parts of a signal that mean new content; an equal signal again reads nothing. */
const keyOfSignal = (signal: ConversationChangeSignal): string =>
  JSON.stringify([signal.changeCounter ?? null, signal.lastMessageId ?? null, signal.runStatus ?? null, (signal as { activityUpdatedAt?: unknown }).activityUpdatedAt ?? null]);

/**
 * The inspection's subscription to a conversation's change signal, read-only (the reader's client,
 * `subscribeToConversationChanges`): the signal carries ids and a status only, so each new signal only counts up —
 * the screen reads the head and the turns again through its own routes. Bursts are thinned to one read per
 * {@see INSPECT_LIVE_SIGNAL_THROTTLE_MS} (the last one always reads).
 */
export const useInspectLiveSignal = (client: AgentsConversationClient, conversationId: number): { liveState: InspectLiveState; signalCount: number } => {
  const [liveState, setLiveState] = useState<InspectLiveState>(client.subscribeToConversationChanges ? "live" : "off");
  const [signalCount, setSignalCount] = useState(0);
  useEffect(() => {
    const subscribe = client.subscribeToConversationChanges;
    if (!subscribe) {
      setLiveState("off");
      return undefined;
    }
    setLiveState("live");
    let lastKey: string | null = null;
    let lastReadAt = 0;
    let trailingTimer: ReturnType<typeof setTimeout> | null = null;
    const countUp = () => {
      lastReadAt = Date.now();
      setSignalCount((count) => count + 1);
    };
    const unsubscribe = subscribe.call(
      client,
      conversationId,
      (signal) => {
        const key = keyOfSignal(signal);
        if (key === lastKey) return;
        const isFirst = lastKey === null;
        lastKey = key;
        if (isFirst) return; // the first signal tells the state the screen just read
        const waitMs = INSPECT_LIVE_SIGNAL_THROTTLE_MS - (Date.now() - lastReadAt);
        if (waitMs <= 0) {
          countUp();
          return;
        }
        if (trailingTimer === null) {
          trailingTimer = setTimeout(() => {
            trailingTimer = null;
            countUp();
          }, waitMs);
        }
      },
      () => setLiveState("disconnected"),
    );
    return () => {
      if (trailingTimer !== null) clearTimeout(trailingTimer);
      unsubscribe();
    };
  }, [client, conversationId]);
  return { liveState, signalCount };
};
