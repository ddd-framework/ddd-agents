import { useCallback, useEffect, useState } from "react";
import type { AgentsConversationClient } from "../../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../../client/AgentsConversationClientContext";
import type { ConversationConnectionStatus } from "../../../contract/conversation";
import { useConversationWidgetContext } from "../../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";

/** The states whose owner must connect again (`AgentConnection::RECONNECT_NEEDED_STATUSES`). */
export const SNAPSHOT_RECONNECT_STATUSES: readonly string[] = ["EXPIRED", "GRANT_REVOKED"];

/** How long one live read of a connection serves every snapshot of the same conversation, in milliseconds. */
export const SNAPSHOT_CONNECTION_READ_REUSE_MS = 60_000;

interface SnapshotConnectionRead {
  readAt: number;
  status: Promise<ConversationConnectionStatus | null>;
}

/** The reads in flight or just done, by `<conversationId>:<connectionId>`: a chat of many snapshots reads each connection once. */
const snapshotConnectionReads = new Map<string, SnapshotConnectionRead>();

/** Forgets the reads (a test starts clean). */
export const forgetSnapshotConnectionReads = (): void => snapshotConnectionReads.clear();

const readConnectionStatus = (client: AgentsConversationClient, conversationId: number, connectionId: number, isFresh: boolean): Promise<ConversationConnectionStatus | null> => {
  const readKey = `${conversationId}:${connectionId}`;
  const earlierRead = snapshotConnectionReads.get(readKey);
  if (!isFresh && earlierRead !== undefined && Date.now() - earlierRead.readAt < SNAPSHOT_CONNECTION_READ_REUSE_MS) return earlierRead.status;
  const status = Promise.resolve(client.getConversationConnections?.(conversationId, [connectionId]) ?? [])
    .then((connections) => connections.find((connection) => connection.connectionId === connectionId) ?? null)
    .catch(() => null);
  snapshotConnectionReads.set(readKey, { readAt: Date.now(), status });
  return status;
};

/** The live state of the connection a snapshot was read through, and how to read it again. */
export interface SnapshotConnectionState {
  /** The connection as read now; null before the read, without the port, in an email or when it cannot be read. */
  connection: ConversationConnectionStatus | null;
  /** The owner must connect it again before the agent reads through it (expired, the grant revoked). */
  needsReconnect: boolean;
  /** Reads the connection again, past the shared read; resolves it (null when it cannot be read). */
  reloadConnection: () => Promise<ConversationConnectionStatus | null>;
}

/**
 * Reads the live state of a snapshot's connection once (`getConversationConnections`, shared by every snapshot of the
 * conversation for {@link SNAPSHOT_CONNECTION_READ_REUSE_MS}). The snapshot itself stays as read; the state only says
 * whether its connection still works. Nothing is read in an email, without the port or without a connection id.
 */
export const useSnapshotConnection = (connectionId: number | null): SnapshotConnectionState => {
  const client = useOptionalAgentsConversationClient();
  const { conversationId } = useConversationWidgetContext();
  const isEmailRender = useIsEmailWidgetRender();
  const [connection, setConnection] = useState<ConversationConnectionStatus | null>(null);
  const canRead = client !== null && client.getConversationConnections !== undefined && conversationId !== undefined && connectionId !== null && !isEmailRender;

  const readConnection = useCallback(
    async (isFresh: boolean): Promise<ConversationConnectionStatus | null> => {
      if (!canRead || client === null || conversationId === undefined || connectionId === null) return null;
      return readConnectionStatus(client, conversationId, connectionId, isFresh);
    },
    [canRead, client, conversationId, connectionId],
  );

  useEffect(() => {
    let isCurrent = true;
    void readConnection(false).then((readStatus) => {
      if (isCurrent) setConnection(readStatus);
    });
    return () => {
      isCurrent = false;
    };
  }, [readConnection]);

  const reloadConnection = useCallback(async () => {
    const readStatus = await readConnection(true);
    setConnection(readStatus);
    return readStatus;
  }, [readConnection]);

  return { connection, needsReconnect: connection !== null && SNAPSHOT_RECONNECT_STATUSES.includes(connection.status), reloadConnection };
};
