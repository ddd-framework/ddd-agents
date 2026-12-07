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
import { ConnectionWidgetMessage } from "../_shared/connections/ConnectionWidgetMessage";
import { ConnectionStatusRow } from "./ConnectionStatusRow/ConnectionStatusRow";
import { connectionFootnoteOf, formatConnectionClockTime } from "./shared/connection-status-lines";
import { buildConnectionReconnectedSentence, type ConnectionStatusPayload, parseConnectionStatusPayload } from "./shared/connection-status-payload";
import { useConversationConnections } from "./shared/use-conversation-connections";
import styles from "./ConnectionStatusConversationWidget.module.scss";

const TEST_ID = "connection-status-widget";

/**
 * `ConnectionStatus` (written by a tool, never by the model): the live state of agent connections, the one connection
 * widget that reads its data itself (`getConversationConnections`). Written by the connection gate where a connection
 * blocks a step (expired, paused, failing, disconnected) and by `showConnections` as the overview. Its owner gets
 * "Reconnect" (the app's `reconnectConnection`) and "Settings" (`openConnectionSettings`); once a reconnect started
 * here is seen connected, the widget posts the stored sentence as the owner's widget click and the agent continues the
 * step.
 *
 * A blocked step shows each named connection as its own head (mark, name over address, status chip), one line why and
 * what the agent cannot do, and the buttons its status allows; the overview ("Your connections" with one Settings)
 * shows a row per connection with its chips, address and visibility and its level per capability, then a footnote for a
 * connection whose levels are lower in this conversation.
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
      const reconnectedAt = formatConnectionClockTime(Date.now(), dateLocale || locale || undefined, timeZone || undefined);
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
  // the overview's one Settings opens the settings of the first connection the viewer manages
  const settingsConnectionId =
    isOverview && canAct && canOpenConnectionSettings() ? (connections?.find((connection) => connection.mayManage)?.connectionId ?? null) : null;
  const footnotes = isOverview
    ? (connections ?? []).flatMap((connection) => {
        const footnoteKey = connectionFootnoteOf(connection);
        return footnoteKey === null ? [] : [{ connectionId: connection.connectionId, text: texts.translate(footnoteKey, { name: connection.name }) }];
      })
    : [];
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root} data-reason={status.reason ?? "OVERVIEW"}>
        {isOverview ? (
          <div className={styles.head}>
            <Text role="body" weight="medium" testId={`${TEST_ID}-title`}>
              Your connections
            </Text>
            {settingsConnectionId !== null ? (
              <Button size="small" variant="default" icon="settings" onClick={() => openConnectionSettings(settingsConnectionId)} testId={`${TEST_ID}-settings`}>
                Settings
              </Button>
            ) : null}
          </div>
        ) : null}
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
                canReconnect={!isOverview && canAct && connection.mayManage && canReconnectConnection()}
                canOpenSettings={!isOverview && canAct && connection.mayManage && canOpenConnectionSettings()}
                isReconnecting={reconnectingConnectionId === connection.connectionId}
                reconnectedAt={reconnectedAtById[connection.connectionId] ?? null}
                onReconnect={() => void startReconnect(connection)}
                onOpenSettings={() => openConnectionSettings(connection.connectionId)}
                testId={`${TEST_ID}-connection-${connection.connectionId}`}
              />
            ))}
          </ul>
        )}
        {footnotes.length > 0 ? (
          <div className={styles.footnotes} data-testid={`${TEST_ID}-footnote`}>
            {footnotes.map((footnote) => (
              <Text key={footnote.connectionId} role="caption" color="var(--agents-fg-light)" translate={false} testId={`${TEST_ID}-footnote-${footnote.connectionId}`}>
                {escapePlainTextForText(footnote.text)}
              </Text>
            ))}
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
