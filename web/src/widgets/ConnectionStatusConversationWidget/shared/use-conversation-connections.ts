import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useOptionalAgentsConversationClient } from "../../../client/AgentsConversationClientContext";
import type { ConversationConnectionStatus } from "../../../contract/conversation";

/** The live state of the named connections, and how to read it again. */
export interface ConversationConnectionsState {
  /** The connections as last read, in the order named; null before the first read or without the port. */
  connections: ConversationConnectionStatus[] | null;
  isLoading: boolean;
  /** The last read failed. */
  hasFailed: boolean;
  /** The binding cannot read connections (`getConversationConnections` missing) or the chat names no conversation. */
  isUnavailable: boolean;
  /** Reads again; resolves the connections read (null when the read failed or is unavailable). */
  reload: () => Promise<ConversationConnectionStatus[] | null>;
}

/** Reads the named connections of a conversation live through the port (`getConversationConnections`). */
export const useConversationConnections = (conversationId: number | undefined, connectionIds: readonly number[]): ConversationConnectionsState => {
  const client = useOptionalAgentsConversationClient();
  const readConnections = useMemo(() => client?.getConversationConnections?.bind(client) ?? null, [client]);
  const connectionIdsKey = connectionIds.join(",");
  const [connections, setConnections] = useState<ConversationConnectionStatus[] | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [hasFailed, setHasFailed] = useState(false);
  const isMountedRef = useRef(true);
  const isUnavailable = readConnections === null || conversationId === undefined;

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  const reload = useCallback(async (): Promise<ConversationConnectionStatus[] | null> => {
    if (readConnections === null || conversationId === undefined) {
      setIsLoading(false);
      return null;
    }
    try {
      const readStatuses = await readConnections(conversationId, connectionIdsKey.split(",").map(Number));
      if (!isMountedRef.current) return null;
      setConnections(readStatuses);
      setHasFailed(false);
      return readStatuses;
    } catch {
      if (isMountedRef.current) setHasFailed(true);
      return null;
    } finally {
      if (isMountedRef.current) setIsLoading(false);
    }
  }, [readConnections, conversationId, connectionIdsKey]);

  useEffect(() => {
    setIsLoading(true);
    void reload();
  }, [reload]);

  return { connections, isLoading, hasFailed, isUnavailable, reload };
};
