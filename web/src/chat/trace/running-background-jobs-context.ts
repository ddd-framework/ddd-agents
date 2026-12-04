import { createContext, useContext } from "react";
import type { ConversationBackgroundJob, ConversationBackgroundJobStop } from "../../contract/conversation";

/**
 * What the chat knows about the conversation's background jobs, for the trace of a turn: the jobs whose end is not
 * reported yet (from the activity read) and where their lines stand. The chat controller provides it; the turn trace
 * shows the lines under the turn the context names. Without a provider no line is shown.
 */
export interface RunningBackgroundJobsContextValue {
  conversationId: number;
  /** The message that started the newest turn of the thread: the lines stand under the trace of that turn. */
  anchorTurnMessageId: number | string | null;
  /** The jobs whose end is not reported yet, oldest first. */
  backgroundJobs: ConversationBackgroundJob[];
  /** Stops one job (`stopBackgroundJob` of the client); without it the lines offer no Stop. */
  stopBackgroundJob?: (backgroundJobId: number) => Promise<ConversationBackgroundJobStop>;
  /** Reads the activity again at once (after a stop). */
  refresh: () => void;
}

export const RunningBackgroundJobsContext = createContext<RunningBackgroundJobsContextValue | null>(null);

/** The background jobs of the chat around, or null outside a chat that provides them. */
export const useRunningBackgroundJobs = (): RunningBackgroundJobsContextValue | null => useContext(RunningBackgroundJobsContext);
