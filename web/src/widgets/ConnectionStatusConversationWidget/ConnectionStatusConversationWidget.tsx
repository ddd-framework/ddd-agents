import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useAgentsOwnerSettings, useAgentsTexts } from "../../provider/AgentsProvider";
import { Button, Text } from "../../provider/components";
import {
  canOpenConnectionSettings,
  canReconnectConnection,
  escapePlainTextForText,
  openConnectionSettings,
  reconnectConnection,
} from "../../provider/environment";
import type { ConversationConnectionStatus } from "../../contract/conversation";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useIsEmailWidgetRender } from "../../renderer/ConversationWidgetRenderContext";
import type { PayloadConversationWidgetProps } from "../../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../../renderer/render-report/widget-render-report";
import { WidgetSurface, WidgetSurfaceSkeleton } from "../_shared/modern";
import { CapabilityMark } from "../_shared/connections/CapabilityMark";
import { ConnectionWidgetMessage } from "../_shared/connections/ConnectionWidgetMessage";
import { formatSnapshotMoment } from "../_shared/connections/SnapshotAsOf";
import { CONNECTION_CAPABILITY_NAME } from "../_shared/connections/connection-values";
import { ConnectionStatusRow } from "./ConnectionStatusRow/ConnectionStatusRow";
import { buildConnectionReconnectedSentence, type ConnectionStatusPayload, parseConnectionStatusPayload } from "./shared/connection-status-payload";
import { useConversationConnections } from "./shared/use-conversation-connections";
import styles from "./ConnectionStatusConversationWidget.module.scss";

const TEST_ID = "connection-status-widget";

/**
 * `ConnectionStatus` (written by a tool, never by the model): the live state of agent connections, the one connection
 * widget that reads its data itself (`getConversationConnections`). Written by the connection gate where a connection
 * blocks a step (expired, paused, failing, disconnected) and by `showConnections` as the overview. Its owner gets
 * "Connect again" (the app's `reconnectConnection`) and "Settings" (`openConnectionSettings`); once a reconnect started
 * here is seen connected, the widget posts the stored sentence as the owner's widget click and the agent continues the
 * step.
 */
export const ConnectionStatusConversationWidget = (props: PayloadConversationWidgetProps) => {
  const { payload, interactive = false } = props;
  const parsedPayload = useMemo(() => parseConnectionStatusPayload(payload), [payload]);
  useReportWidgetRenderStatus(
    parsedPayload === null ? "failed" : "mounted",
    parsedPayload === null ? "INVALID_PROP" : undefined,
    parsedPayload === null ? "the block names no connection" : undefined,
  );
  if (parsedPayload === null) return null;
  return <ConnectionStatusBody status={parsedPayload} interactive={interactive} />;
};

interface ConnectionStatusBodyProps {
  status: ConnectionStatusPayload;
  interactive: boolean;
}

const ConnectionStatusBody = ({ status, interactive }: ConnectionStatusBodyProps) => {
  const texts = useAgentsTexts();
  const { dateLocale, locale, timeZone } = useAgentsOwnerSettings();
  const isEmailRender = useIsEmailWidgetRender();
  const { conversationId, injectSignal } = useConversationWidgetContext();
  const { connections, isLoading, hasFailed, isUnavailable, reload } = useConversationConnections(conversationId, status.connectionIds);
  const [reconnectingConnectionId, setReconnectingConnectionId] = useState<number | null>(null);
  const [awaitedConnectionId, setAwaitedConnectionId] = useState<number | null>(null);
  const [reconnectedAtById, setReconnectedAtById] = useState<Record<number, string>>({});
  const announcedConnectionIdsRef = useRef<Set<number>>(new Set());
  const isOverview = status.reason === null;
  const canAct = interactive && !isEmailRender;

  /** After a reconnect started here: once connected, show when and tell the agent (once per connection). */
  const confirmReconnected = useCallback(
    (readConnections: ConversationConnectionStatus[] | null, connectionId: number) => {
      const reconnected = readConnections?.find((connection) => connection.connectionId === connectionId);
      if (!reconnected || reconnected.status !== "CONNECTED") return false;
      const reconnectedAt = formatSnapshotMoment(Date.now(), dateLocale || locale || undefined, timeZone || undefined);
      setReconnectedAtById((earlier) => ({ ...earlier, [connectionId]: reconnectedAt }));
      setAwaitedConnectionId(null);
      if (!isOverview && !announcedConnectionIdsRef.current.has(connectionId)) {
        announcedConnectionIdsRef.current.add(connectionId);
        void injectSignal(buildConnectionReconnectedSentence(connectionId));
      }
      return true;
    },
    [dateLocale, locale, timeZone, isOverview, injectSignal],
  );

  // A reconnect that left the page (the provider's consent screen) is read again when the page gets the focus back.
  useEffect(() => {
    if (awaitedConnectionId === null) return undefined;
    const readAgain = () => {
      void reload().then((readConnections) => confirmReconnected(readConnections, awaitedConnectionId));
    };
    window.addEventListener("focus", readAgain);
    return () => window.removeEventListener("focus", readAgain);
  }, [awaitedConnectionId, reload, confirmReconnected]);

  const startReconnect = async (connection: ConversationConnectionStatus) => {
    if (reconnectingConnectionId !== null) return;
    setReconnectingConnectionId(connection.connectionId);
    try {
      const reconnectOutcome = await reconnectConnection({ connectionId: connection.connectionId, provider: connection.provider, status: connection.status });
      if (reconnectOutcome === false) return;
      const readConnections = await reload();
      if (!confirmReconnected(readConnections, connection.connectionId)) setAwaitedConnectionId(connection.connectionId);
    } catch {
      setAwaitedConnectionId(connection.connectionId);
    } finally {
      setReconnectingConnectionId(null);
    }
  };

  if (isLoading && connections === null) {
    return <WidgetSurfaceSkeleton rowCount={Math.min(3, status.connectionIds.length)} testId={`${TEST_ID}-loading`} />;
  }
  const capabilityName = status.capability !== null ? texts.translate(CONNECTION_CAPABILITY_NAME[status.capability] ?? status.capability) : null;
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root} data-reason={status.reason ?? "OVERVIEW"}>
        <div className={styles.head}>
          {status.capability !== null ? (
            <CapabilityMark provider={connections?.[0]?.provider} capability={status.capability} testId={`${TEST_ID}-capability`} />
          ) : null}
          {isOverview ? (
            <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
              Your connections
            </Text>
          ) : capabilityName !== null ? (
            <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
              {escapePlainTextForText(texts.translate("This step cannot use the account for %capability% right now", { capability: capabilityName }))}
            </Text>
          ) : (
            <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
              This step cannot use the account right now
            </Text>
          )}
        </div>
        {isUnavailable ? (
          <ConnectionWidgetMessage kind="info" testId={`${TEST_ID}-unavailable`}>
            <Text role="help">The state of the connection cannot be read here. Open the connection settings to check it.</Text>
          </ConnectionWidgetMessage>
        ) : hasFailed && connections === null ? (
          <ConnectionWidgetMessage
            kind="error"
            testId={`${TEST_ID}-problem`}
            action={
              <Button size="small" variant="default" icon="refresh" onClick={() => void reload()} testId={`${TEST_ID}-retry`}>
                Try again
              </Button>
            }
          >
            <Text role="help">The state of the connection could not be loaded.</Text>
          </ConnectionWidgetMessage>
        ) : connections !== null && connections.length === 0 ? (
          <ConnectionWidgetMessage kind="empty" testId={`${TEST_ID}-empty`}>
            <Text role="help">You do not reach this connection here.</Text>
          </ConnectionWidgetMessage>
        ) : (
          <ul className={styles.rows}>
            {(connections ?? []).map((connection) => (
              <ConnectionStatusRow
                key={connection.connectionId}
                connection={connection}
                isOverview={isOverview}
                canReconnect={canAct && connection.mayManage && connection.status !== "CONNECTED" && canReconnectConnection()}
                canOpenSettings={canAct && connection.mayManage && canOpenConnectionSettings()}
                isReconnecting={reconnectingConnectionId === connection.connectionId}
                reconnectedAt={reconnectedAtById[connection.connectionId] ?? null}
                onReconnect={() => void startReconnect(connection)}
                onOpenSettings={() => openConnectionSettings(connection.connectionId)}
                testId={`${TEST_ID}-connection-${connection.connectionId}`}
              />
            ))}
          </ul>
        )}
      </div>
    </WidgetSurface>
  );
};
