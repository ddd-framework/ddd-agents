import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { InteractiveSurface, LoadingSpinner, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import { CONNECTION_LEVEL_NAME, isConnectionLevel } from "../../_shared/connections/connection-values";
import type { ConnectionPickerOption } from "../shared/connection-picker-payload";
import styles from "./ConnectionPickerOptionRow.module.scss";

export interface ConnectionPickerOptionRowProps {
  option: ConnectionPickerOption;
  /** Why the option cannot do the step (translated), or null for a usable one. */
  unusableReason: string | null;
  isPicked: boolean;
  isPending: boolean;
  /** No pick is possible now (sent, not interactive, another pick under way). */
  isDisabled: boolean;
  onPick: () => void;
  testId: string;
}

/**
 * One connection of the picker: a full-width button with the account chip, its level for the capability and the
 * default mark; an option that cannot do the step is greyed, says why and cannot be pressed.
 */
export const ConnectionPickerOptionRow = (props: ConnectionPickerOptionRowProps) => {
  const { option, unusableReason, isPicked, isPending, isDisabled, onPick, testId } = props;
  const texts = useAgentsTexts();
  const levelName = isConnectionLevel(option.level) ? texts.translate(CONNECTION_LEVEL_NAME[option.level]) : option.level;
  const isPickable = unusableReason === null && !isDisabled;
  return (
    <li className={styles.item} data-picked={isPicked} data-usable={unusableReason === null} data-testid={testId}>
      <InteractiveSurface hoverable={isPickable} className={styles.surface}>
        <button type="button" className={styles.button} onClick={onPick} disabled={!isPickable} aria-pressed={isPicked} data-testid={`${testId}-button`}>
          <span className={styles.main}>
            <ConnectionChip name={option.name} provider={option.provider} address={option.externalAddress} testId={`${testId}-chip`} />
            <span className={styles.facts}>
              <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-level`}>
                {escapePlainTextForText(levelName)}
              </Text>
              {option.isDefault ? (
                <Text role="caption" weight="medium" testId={`${testId}-default`}>
                  Default
                </Text>
              ) : null}
            </span>
            {unusableReason !== null ? (
              <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-reason`}>
                {escapePlainTextForText(unusableReason)}
              </Text>
            ) : null}
          </span>
          {isPending ? <LoadingSpinner /> : null}
        </button>
      </InteractiveSurface>
    </li>
  );
};
