import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Button, Text } from "../../../provider/components";
import { escapePlainTextForText, openConnectionPermissions } from "../../../provider/environment";
import { AgentProposalEyebrow } from "../../_shared/AgentProposalEyebrow/AgentProposalEyebrow";
import { WidgetSurface } from "../../_shared/modern";
import { CapabilityMark } from "../../_shared/connections/CapabilityMark";
import { ConnectionLevelLadder } from "../../_shared/connections/ConnectionLevelLadder";
import { CONNECTION_CAPABILITY_NAME, CONNECTION_LEVEL_NAME, isConnectionLevel } from "../../_shared/connections/connection-values";
import type { ExtendConnectionPermissionPayload } from "../extend-connection-permission-payload";
import styles from "./ExtendConnectionPermissionLadder.module.scss";

const TEST_ID = "extend-connection-permission-widget";

export interface ExtendConnectionPermissionLadderProps {
  permission: ExtendConnectionPermissionPayload;
  /** The app can open the connection's permissions (`openConnectionPermissions`). */
  canOpen: boolean;
  interactive: boolean;
}

/**
 * The ladder form of the offer: the line naming the agent as the one suggesting it (`AgentProposalEyebrow`), the
 * capability and the connection in the head, the level now and the level the step needs as words and as a ladder, then
 * "Extend the permission" (the app's settings with the level preselected) and the note that the provider may ask for
 * consent again. A level the application does not offer is stated as a fact, with no button.
 */
export const ExtendConnectionPermissionLadder = (props: ExtendConnectionPermissionLadderProps) => {
  const { permission, canOpen, interactive } = props;
  const texts = useAgentsTexts();
  const { capability, level } = permission.target;
  const capabilityName = texts.translate(CONNECTION_CAPABILITY_NAME[capability] ?? capability);
  const translateLevel = (levelName: string): string => (isConnectionLevel(levelName) ? texts.translate(CONNECTION_LEVEL_NAME[levelName]) : levelName);
  const isOffered = permission.isAllowedByApplication !== false;
  return (
    <WidgetSurface testId={TEST_ID}>
      <div className={styles.root}>
        <AgentProposalEyebrow testId={`${TEST_ID}-eyebrow`} />
        <div className={styles.head}>
          <CapabilityMark provider={null} capability={capability} testId={`${TEST_ID}-capability`} />
          <Text role="body" weight="medium" translate={false} testId={`${TEST_ID}-title`}>
            {escapePlainTextForText(permission.connectionName !== null ? `${capabilityName} · ${permission.connectionName}` : capabilityName)}
          </Text>
        </div>
        <Text
          role="help"
          replacements={{ currentLevel: translateLevel(permission.currentLevel ?? "OFF"), neededLevel: translateLevel(level) }}
          testId={`${TEST_ID}-levels`}
        >
          {"Now: %currentLevel% · needed for this step: %neededLevel%"}
        </Text>
        <ConnectionLevelLadder
          currentLevel={permission.currentLevel ?? "OFF"}
          neededLevel={level}
          highestAllowedLevel={isOffered ? null : permission.currentLevel}
          testId={`${TEST_ID}-ladder`}
        />
        {!isOffered ? (
          <Text role="help" color="var(--agents-fg-light)" testId={`${TEST_ID}-not-offered`}>
            This application does not offer this level for the connection.
          </Text>
        ) : canOpen ? (
          <div className={styles.footer}>
            <Text role="caption" color="var(--agents-fg-light)" testId={`${TEST_ID}-consent-note`}>
              The provider may ask for your consent once more.
            </Text>
            <Button
              size="small"
              variant="primary"
              icon="lockOpen"
              onClick={() => openConnectionPermissions(permission.target)}
              disabled={!interactive}
              testId={`${TEST_ID}-button`}
            >
              Extend the permission
            </Button>
          </div>
        ) : null}
      </div>
    </WidgetSurface>
  );
};
