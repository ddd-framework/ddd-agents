import { Icon, Text } from "../../provider/components";
import type { AgentsIconName } from "../../provider/components/icon-names";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import styles from "./FileViewer.module.scss";

export interface FileViewerButtonProps {
  icon: AgentsIconName;
  /** The visible label, a text key; without one the button is round and `accessibleLabel` names it. */
  label?: string;
  /** The name of a round button, a text key. */
  accessibleLabel?: string;
  onClick: () => void;
  disabled?: boolean;
  /** Inside the zoom group: no fill of its own. */
  isInGroup?: boolean;
  className?: string;
  testId: string;
}

/** A control on the viewer's dark veil: a 40 px round button, or a pill with its label. */
export const FileViewerButton = (props: FileViewerButtonProps) => {
  const { icon, label, accessibleLabel, onClick, disabled = false, isInGroup = false, className, testId } = props;
  return (
    <button
      type="button"
      className={classNames(styles.button, label === undefined && styles.buttonRound, isInGroup && styles.buttonInGroup, className)}
      onClick={onClick}
      disabled={disabled}
      aria-label={label === undefined && accessibleLabel !== undefined ? translateText(accessibleLabel) : undefined}
      title={label === undefined && accessibleLabel !== undefined ? translateText(accessibleLabel) : undefined}
      data-testid={testId}
    >
      <Icon name={icon} pixelSize={18} color="var(--agents-fg-on-dark)" />
      {label !== undefined ? (
        <Text role="help" weight="bold" color="var(--agents-fg-on-dark)">
          {label}
        </Text>
      ) : null}
    </button>
  );
};
