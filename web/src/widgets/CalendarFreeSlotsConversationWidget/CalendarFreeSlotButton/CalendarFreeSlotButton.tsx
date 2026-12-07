import { Icon, InteractiveSurface, LoadingSpinner, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import styles from "./CalendarFreeSlotButton.module.scss";

export interface CalendarFreeSlotButtonProps {
  /** The slot as the pill reads it ("Tue, 8 Dec · 13:00 – 14:00"). */
  label: string;
  /** The tool's suggestion: outlined in the accent colour. */
  isRecommended: boolean;
  isPicked: boolean;
  /** Another slot was picked: this one fades. */
  isFaded: boolean;
  isPending: boolean;
  /** No pick is possible now (picked, not interactive, another pick under way, the connection must be connected again). */
  isDisabled: boolean;
  onPick: () => void;
  testId: string;
}

/** One free slot as a pill with its day and time (board CWG-05): the recommended one outlined, the picked one filled with a check. */
export const CalendarFreeSlotButton = (props: CalendarFreeSlotButtonProps) => {
  const { label, isRecommended, isPicked, isFaded, isPending, isDisabled, onPick, testId } = props;
  return (
    <li className={styles.item} data-picked={isPicked} data-recommended={isRecommended || undefined} data-faded={isFaded || undefined} data-testid={testId}>
      <InteractiveSurface hoverable={!isDisabled} className={styles.surface}>
        <button type="button" className={styles.button} onClick={onPick} disabled={isDisabled} aria-pressed={isPicked} data-testid={`${testId}-button`}>
          {isPicked ? <Icon name="check" size="small" /> : null}
          <Text role="help" weight="medium" color={isPicked ? "var(--agents-fg-on-accent)" : undefined} translate={false}>
            {escapePlainTextForText(label)}
          </Text>
          {isPending ? <LoadingSpinner /> : null}
        </button>
      </InteractiveSurface>
    </li>
  );
};
