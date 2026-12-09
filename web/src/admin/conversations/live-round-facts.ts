import { createContext, useContext } from "react";
import type { ActivityFacts } from "../../chat/controller/use-conversation-activity";

/**
 * The live facts of the running round as the live strip reads them (phase, step, waits), handed to the round's
 * summary below ("Now: step 7 captures the page …") so the view reads the activity once. Null while no round
 * runs or before the first read.
 */
export const LiveRoundFactsContext = createContext<ActivityFacts | null>(null);

/** The live facts of the running round; null outside a running round. */
export const useLiveRoundFacts = (): ActivityFacts | null => useContext(LiveRoundFactsContext);
