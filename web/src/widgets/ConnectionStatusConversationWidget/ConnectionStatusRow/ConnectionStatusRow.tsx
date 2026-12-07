import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Button, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import type { ConversationConnectionStatus } from "../../../contract/conversation";
import { WidgetStatusChip } from "../../_shared/modern";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { connectionStatusLookOf } from "../../_shared/connections/connection-values";
import { ConnectionCapabilityLevelList } from "../ConnectionCapabilityLevelList/ConnectionCapabilityLevelList";
import styles from "./ConnectionStatusRow.module.scss";

export interface ConnectionStatusRowProps {
  connection: ConversationConnectionStatus;
  /** The overview shows the levels per capability, the default and who sees the connection; a blocked step does not. */
  isOverview: boolean;
  /** The reconnect button is offered (the app can reconnect, the viewer manages the connection, it is not connected). */
  canReconnect: boolean;
  /** The settings button is offered (the app can open a connection's settings, the viewer manages it). */
  canOpenSettings: boolean;
  isReconnecting: boolean;
  /** When the connection was seen connected again after a reconnect this widget started (formatted), else null. */
  reconnectedAt: string | null;
  onReconnect: () => void;
  onOpenSettings: () => void;
  testId: string;
}

/** What the state means for the owner, one line per status. */
const STATE_LINES: Readonly<Record<string, string>> = {
  EXPIRED: "The access to this account has ended. Connect it again so the agent can continue.",
  GRANT_REVOKED: "The provider revoked the access to this account. Connect it again so the agent can continue.",
  PAUSED: "This connection is paused: nothing is read or written until it is resumed.",
  ERROR: "The provider keeps failing for this connection.",
  REVOKED: "This connection was disconnected. Connecting it again starts a new connection.",
  IN_PROGRESS: "This connection is still being set up.",
};

/** One connection's live state: the account, the status, what it means, and Reconnect / Settings for its owner. */
export const ConnectionStatusRow = (props: ConnectionStatusRowProps) => {
  const { connection, isOverview, canReconnect, canOpenSettings, isReconnecting, reconnectedAt, onReconnect, onOpenSettings, testId } = props;
  const texts = useAgentsTexts();
  const statusLook = connectionStatusLookOf(connection.status);
  const stateLine = STATE_LINES[connection.status] ?? null;
  return (
    <li className={styles.row} data-status={connection.status} data-testid={testId}>
      <div className={styles.head}>
        <ConnectionChip name={connection.name} provider={connection.provider} address={connection.externalAddress} testId={`${testId}-chip`} />
        <span className={styles.chips}>
          {isOverview && connection.isDefault ? (
            <WidgetStatusChip tone="info" compact>
              Default
            </WidgetStatusChip>
          ) : null}
          <span data-testid={`${testId}-status`}>
            <WidgetStatusChip tone={statusLook.tone} compact translate={false}>
              {escapePlainTextForText(texts.translate(statusLook.label))}
            </WidgetStatusChip>
          </span>
        </span>
      </div>
      {reconnectedAt !== null ? (
        <Text role="help" replacements={{ reconnectedAt }} testId={`${testId}-reconnected`}>
          {"Connected again at %reconnectedAt%. The agent continues."}
        </Text>
      ) : stateLine !== null ? (
        <Text role="help" color="var(--agents-fg-light)" testId={`${testId}-state`}>
          {stateLine}
        </Text>
      ) : null}
      {connection.status === "ERROR" && connection.lastErrorText !== null && connection.lastErrorText.trim() !== "" ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-last-error`}>
          {escapePlainTextForText(connection.lastErrorText)}
        </Text>
      ) : null}
      {isOverview ? (
        <>
          <ConnectionCapabilityLevelList provider={connection.provider} levels={connection.levels} testId={`${testId}-levels`} />
          <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-visibility`}>
            {connection.visibility === "AGENT_SPACE" ? "Shared in this space" : "Only for its owner"}
          </Text>
          {connection.lowerLevelNote !== null && connection.lowerLevelNote.trim() !== "" ? (
            <div className={styles.note} data-testid={`${testId}-lower-level-note`}>
              <Text role="caption" translate={false}>
                {escapePlainTextForText(connection.lowerLevelNote)}
              </Text>
            </div>
          ) : null}
        </>
      ) : null}
      {canReconnect || canOpenSettings ? (
        <div className={styles.actions}>
          {canOpenSettings ? (
            <Button size="small" variant="default" icon="settings" onClick={onOpenSettings} testId={`${testId}-settings`}>
              Settings
            </Button>
          ) : null}
          {canReconnect ? (
            <Button
              size="small"
              variant="primary"
              icon="refresh"
              onClick={onReconnect}
              disabled={isReconnecting}
              isLoading={isReconnecting}
              testId={`${testId}-reconnect`}
            >
              {connection.status === "PAUSED" ? "Resume" : "Connect again"}
            </Button>
          ) : null}
        </div>
      ) : null}
    </li>
  );
};
