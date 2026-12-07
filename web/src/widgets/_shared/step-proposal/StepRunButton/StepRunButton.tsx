import type { AgentsIconName } from "../../../../provider/components";
import { Button } from "../../../../provider/components";
import styles from "./StepRunButton.module.scss";

export interface StepRunButtonProps {
  /** The label, a text key named by the kind of step ("Rename", "Move to the trash"). */
  label: string;
  icon: AgentsIconName;
  /** The step removes something: the button is drawn in the danger tone with the warning icon. */
  isDestructive: boolean;
  isRunning: boolean;
  disabled: boolean;
  onRun: () => void;
  testId: string;
}

/**
 * The Run button of a stored step (`StepProposalShell`, `OwnerStepConfirmation`): the label of its kind, "Running…"
 * while it runs, and the danger tone for a step that removes something (a cancel, a delete, a move to the trash).
 */
export const StepRunButton = (props: StepRunButtonProps) => {
  const { label, icon, isDestructive, isRunning, disabled, onRun, testId } = props;
  return (
    <span className={isDestructive ? styles.destructive : styles.plain} data-destructive={isDestructive}>
      <Button size="small" variant="primary" icon={isDestructive ? "warning" : icon} onClick={onRun} disabled={disabled} isLoading={isRunning} testId={testId}>
        {isRunning ? "Running…" : label}
      </Button>
    </span>
  );
};
