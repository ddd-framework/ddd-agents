import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Button, Icon, Text } from "../../../provider/components";
import { escapePlainTextForText, getAgentDisplayName } from "../../../provider/environment";
import type { ConversationConnectionStatus } from "../../../contract/conversation";
import { WidgetStatusChip } from "../../_shared/modern";
import { PROVIDER_MARKS } from "../../_shared/connections/connection-marks";
import { connectionProviderName, connectionStatusLookOf } from "../../_shared/connections/connection-values";
import { ConnectionCapabilityLevelList } from "../ConnectionCapabilityLevelList/ConnectionCapabilityLevelList";
import {
  CONNECTION_RECONNECTED_LINE,
  CONNECTION_STATUS_EXPLANATIONS,
  connectionStatusActionsOf,
  connectionVisibilityLineOf,
  withUpperCaseFirstLetter,
} from "../shared/connection-status-lines";
import styles from "./ConnectionStatusRow.module.scss";

export interface ConnectionStatusRowProps {
  connection: ConversationConnectionStatus;
  /** The overview row (name, chips, address and visibility, a line per capability) instead of a blocked connection. */
  isOverview: boolean;
  /** The app can reconnect and the viewer manages the connection (the status decides whether the button shows). */
  canReconnect: boolean;
  /** The app can open a connection's settings and the viewer manages it (the status decides whether the button shows). */
  canOpenSettings: boolean;
  isReconnecting: boolean;
  /** The clock time the connection was seen connected again after a reconnect this widget started, else null. */
  reconnectedAt: string | null;
  onReconnect: () => void;
  onOpenSettings: () => void;
  testId: string;
}

/**
 * One connection's live state. A blocked connection: the head (provider mark, name over the address, the status chip
 * on the right), one line why and what the agent cannot do until it changes, then the buttons its status allows
 * (`connectionStatusActionsOf`); once reconnected here only "Reconnected at HH:MM". An overview row: the name, the
 * Default chip and the status chip, "address · who sees it", then one line per capability with its level.
 */
export const ConnectionStatusRow = (props: ConnectionStatusRowProps) => {
  const { connection, isOverview, canReconnect, canOpenSettings, isReconnecting, reconnectedAt, onReconnect, onOpenSettings, testId } = props;
  const texts = useAgentsTexts();
  const statusLook = connectionStatusLookOf(connection.status);
  const ProviderMark = PROVIDER_MARKS[connection.provider];
  const address = connection.externalAddress !== null && connection.externalAddress.trim() !== "" ? connection.externalAddress.trim() : null;
  const statusChip = (
    <span data-testid={`${testId}-status`}>
      <WidgetStatusChip tone={statusLook.tone} compact translate={false}>
        {escapePlainTextForText(texts.translate(statusLook.label))}
      </WidgetStatusChip>
    </span>
  );

  if (isOverview) {
    const visibilityText = texts.translate(connectionVisibilityLineOf(connection));
    const addressLine = address !== null ? `${address} · ${visibilityText}` : withUpperCaseFirstLetter(visibilityText);
    return (
      <li className={styles.overviewRow} data-status={connection.status} data-testid={testId}>
        <div className={styles.overviewHead}>
          <Text role="body" weight="medium" translate={false} testId={`${testId}-name`}>
            {escapePlainTextForText(connection.name)}
          </Text>
          <span className={styles.chips}>
            {connection.isDefault ? (
              <span data-testid={`${testId}-default`}>
                <WidgetStatusChip tone="info" compact>
                  Default
                </WidgetStatusChip>
              </span>
            ) : null}
            {statusChip}
          </span>
        </div>
        <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-visibility`}>
          {escapePlainTextForText(addressLine)}
        </Text>
        <ConnectionCapabilityLevelList provider={connection.provider} levels={connection.levels} testId={`${testId}-levels`} />
      </li>
    );
  }

  const agentName = getAgentDisplayName();
  const explanation = CONNECTION_STATUS_EXPLANATIONS[connection.status] ?? null;
  const statusActions = connectionStatusActionsOf(connection.status);
  const showsReconnect = reconnectedAt === null && canReconnect && statusActions.offersReconnect;
  const showsSettings = reconnectedAt === null && canOpenSettings && statusActions.offersSettings;
  return (
    <li className={styles.row} data-status={connection.status} data-testid={testId}>
      <div className={styles.head}>
        <span className={styles.providerMark} aria-hidden>
          {ProviderMark ? <ProviderMark className={styles.markGraphic} /> : <Icon name="link" size="small" />}
        </span>
        <span className={styles.account} data-testid={`${testId}-chip`}>
          <Text role="body" weight="medium" translate={false} ellipsis testId={`${testId}-name`}>
            {escapePlainTextForText(connection.name)}
          </Text>
          {address !== null && address !== connection.name.trim() ? (
            <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis testId={`${testId}-address`}>
              {escapePlainTextForText(address)}
            </Text>
          ) : null}
        </span>
        {statusChip}
      </div>
      {reconnectedAt !== null ? (
        <Text role="help" translate={false} testId={`${testId}-reconnected`}>
          {escapePlainTextForText(texts.translate(CONNECTION_RECONNECTED_LINE, { reconnectedAt, agentName: withUpperCaseFirstLetter(agentName) }))}
        </Text>
      ) : explanation !== null ? (
        <Text role="help" color="var(--agents-fg-light)" translate={false} testId={`${testId}-state`}>
          {escapePlainTextForText(
            withUpperCaseFirstLetter(texts.translate(explanation, { agentName, provider: connectionProviderName(connection.provider) || texts.translate("The provider") })),
          )}
        </Text>
      ) : null}
      {reconnectedAt === null && connection.status === "ERROR" && connection.lastErrorText !== null && connection.lastErrorText.trim() !== "" ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-last-error`}>
          {escapePlainTextForText(connection.lastErrorText)}
        </Text>
      ) : null}
      {showsReconnect || showsSettings ? (
        <div className={styles.actions}>
          {showsReconnect ? (
            <Button
              size="small"
              variant="primary"
              icon="refresh"
              onClick={onReconnect}
              disabled={isReconnecting}
              isLoading={isReconnecting}
              testId={`${testId}-reconnect`}
            >
              Reconnect
            </Button>
          ) : null}
          {showsSettings ? (
            <Button size="small" variant="default" icon="settings" onClick={onOpenSettings} testId={`${testId}-settings`}>
              Settings
            </Button>
          ) : null}
        </div>
      ) : null}
    </li>
  );
};
