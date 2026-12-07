import { type ReactNode, useEffect, useState } from "react";
import { Button, Icon, Text } from "../../../provider/components";
import { canReconnectConnection, escapePlainTextForText, reconnectConnection } from "../../../provider/environment";
import { textKey } from "../../../provider/text-key";
import type { SnapshotConnectionState } from "./use-snapshot-connection";
import styles from "./connections.module.scss";

export interface SnapshotBodyProps {
  /** The snapshot's connection needs a reconnect: the stored rows are dimmed and take no click. */
  isStale: boolean;
  children: ReactNode;
  testId: string;
}

/** The stored part of a snapshot (its rows): dimmed and inert while its connection must be connected again. */
export const SnapshotBody = (props: SnapshotBodyProps) => {
  const { isStale, children, testId } = props;
  return (
    <div className={styles.snapshotBody} data-stale={isStale || undefined} inert={isStale || undefined} data-testid={testId}>
      {children}
    </div>
  );
};

/** The line per state that needs a reconnect. */
const RECONNECT_NOTICES: Readonly<Record<string, string>> = {
  EXPIRED: textKey("The connection to %account% has expired. What you see here was read before; it is read again once you connect it again."),
  GRANT_REVOKED: textKey("The provider revoked the access to %account%. What you see here was read before; it is read again once you connect it again."),
};

export interface SnapshotReconnectNoticeProps {
  /** The live state of the snapshot's connection (`useSnapshotConnection`). */
  snapshotConnection: SnapshotConnectionState;
  testId: string;
}

/**
 * Under a stored snapshot whose connection expired or lost its grant: the notice and, for the connection's owner while
 * the app can reconnect, "Connect again". The list keeps what was read; once the connection works again the notice
 * goes and the rows take clicks again. A reconnect that leaves the page is read again when the page gets the focus.
 */
export const SnapshotReconnectNotice = (props: SnapshotReconnectNoticeProps) => {
  const { snapshotConnection, testId } = props;
  const { connection, needsReconnect, reloadConnection } = snapshotConnection;
  const [isReconnecting, setIsReconnecting] = useState(false);
  const [isAwaitingFocus, setIsAwaitingFocus] = useState(false);

  useEffect(() => {
    if (!isAwaitingFocus) return undefined;
    const readAgain = () => {
      setIsAwaitingFocus(false);
      void reloadConnection();
    };
    window.addEventListener("focus", readAgain, { once: true });
    return () => window.removeEventListener("focus", readAgain);
  }, [isAwaitingFocus, reloadConnection]);

  if (!needsReconnect || connection === null) return null;
  const startReconnect = async () => {
    if (isReconnecting) return;
    setIsReconnecting(true);
    try {
      const reconnectOutcome = await reconnectConnection({ connectionId: connection.connectionId, provider: connection.provider, status: connection.status });
      if (reconnectOutcome === false) return;
      const readStatus = await reloadConnection();
      if (readStatus === null || readStatus.status !== "CONNECTED") setIsAwaitingFocus(true);
    } catch {
      setIsAwaitingFocus(true);
    } finally {
      setIsReconnecting(false);
    }
  };
  const account = connection.externalAddress ?? connection.name;
  return (
    <div className={styles.reconnectNotice} role="status" data-testid={`${testId}-reconnect-needed`}>
      <Icon name="warning" size="small" />
      <div className={styles.messageText}>
        <Text role="help" replacements={{ account: escapePlainTextForText(account) }}>
          {RECONNECT_NOTICES[connection.status] ?? RECONNECT_NOTICES.EXPIRED}
        </Text>
      </div>
      {canReconnectConnection() && connection.mayManage ? (
        <Button
          size="small"
          variant="default"
          icon="refresh"
          onClick={() => void startReconnect()}
          disabled={isReconnecting}
          isLoading={isReconnecting}
          testId={`${testId}-reconnect`}
        >
          Connect again
        </Button>
      ) : null}
    </div>
  );
};
