import type { UrlStateAdapter } from "@mgamadeus/ddd-admin-ui/logic";
import { useMemo, useRef } from "react";
import { AgentConversationDetailScreen, type AgentConversationDetailScreenProps } from "./AgentConversationDetailScreen";

export interface AgentConversationRoundTraceProps extends Omit<AgentConversationDetailScreenProps, "urlStateAdapter" | "onlyTurnNumber" | "isDebugAllowed" | "isDriveAllowed" | "back" | "headerActions"> {
  /** The round to show (numbered from 1, as the analysis numbers them). */
  turnNumber: number;
  /** Where the open step drawer is kept; default in memory (the chat view keeps its own URL). */
  urlStateAdapter?: UrlStateAdapter;
}

/** An adapter that keeps the values in memory: the round block keeps its open step for itself. */
const useMemoryUrlStateAdapter = (): UrlStateAdapter => {
  const valuesRef = useRef(new Map<string, string>());
  return useMemo(
    () => ({
      get: (key: string) => valuesRef.current.get(key) ?? null,
      replace: (updates: Readonly<Record<string, string | null>>) => {
        for (const [key, value] of Object.entries(updates)) {
          if (value === null || value === "") valuesRef.current.delete(key);
          else valuesRef.current.set(key, value);
        }
      },
    }),
    [],
  );
};

/**
 * One round of a conversation as its analysis shows it, narrow: the summary (request in the person's words, outcome,
 * duration, cost, files, runs, notable marks), the readable steps with their runs and the strip "Workspace of this
 * round", without the head, the tabs and Debug. The chat view ("Follow it") shows it beside a transcript; it reads
 * through the same routes as the analysis (the inspection API of the host).
 */
export const AgentConversationRoundTrace = ({ turnNumber, urlStateAdapter, ...props }: AgentConversationRoundTraceProps) => {
  const memoryAdapter = useMemoryUrlStateAdapter();
  return <AgentConversationDetailScreen {...props} urlStateAdapter={urlStateAdapter ?? memoryAdapter} onlyTurnNumber={turnNumber} isDebugAllowed={false} isDriveAllowed={false} />;
};
