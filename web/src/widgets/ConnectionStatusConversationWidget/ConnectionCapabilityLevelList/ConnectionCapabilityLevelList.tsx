import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import type { ConversationConnectionCapabilityLevel } from "../../../contract/conversation";
import { CapabilityMark } from "../../_shared/connections/CapabilityMark";
import { CONNECTION_CAPABILITY_NAME, CONNECTION_LEVEL_NAME, isConnectionLevel } from "../../_shared/connections/connection-values";
import styles from "./ConnectionCapabilityLevelList.module.scss";

export interface ConnectionCapabilityLevelListProps {
  provider: string;
  levels: ConversationConnectionCapabilityLevel[];
  testId: string;
}

/** The level per capability of one connection, one line each: the capability's mark and name, then its level ("Mail: Drafts"). */
export const ConnectionCapabilityLevelList = (props: ConnectionCapabilityLevelListProps) => {
  const { provider, levels, testId } = props;
  const texts = useAgentsTexts();
  if (levels.length === 0) return null;
  return (
    <ul className={styles.list} data-testid={testId}>
      {levels.map((capabilityLevel) => (
        <li key={capabilityLevel.capability} className={styles.item} data-level={capabilityLevel.level} data-testid={`${testId}-${capabilityLevel.capability}`}>
          <CapabilityMark provider={provider} capability={capabilityLevel.capability} />
          <Text
            role="caption"
            translate={false}
          >
            {escapePlainTextForText(
              `${texts.translate(CONNECTION_CAPABILITY_NAME[capabilityLevel.capability] ?? capabilityLevel.capability)}: ${
                isConnectionLevel(capabilityLevel.level) ? texts.translate(CONNECTION_LEVEL_NAME[capabilityLevel.level]) : capabilityLevel.level
              }`,
            )}
          </Text>
        </li>
      ))}
    </ul>
  );
};
