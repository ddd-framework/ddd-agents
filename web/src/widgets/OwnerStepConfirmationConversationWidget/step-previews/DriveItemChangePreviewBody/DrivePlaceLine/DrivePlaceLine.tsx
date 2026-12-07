import { Icon, Text } from "../../../../../provider/components";
import { escapePlainTextForText } from "../../../../../provider/environment";
import styles from "./DrivePlaceLine.module.scss";

export interface DrivePlaceLineProps {
  /** Where the item is now (a move, a trash), as the owner reads it; null when not known. */
  fromPlace: string | null;
  /** Where the item lands (a move, a new item, a copy); null when the change has no target. */
  toPlace: string | null;
  /** Where the item lies and stays (a rename, an edit); shown when neither from nor to is set. */
  place: string | null;
  /** The body's test id; the parts are `<testId>-from`, `<testId>-to` and `<testId>-place`. */
  testId: string;
}

/** The folder line of a drive change: `from → to`, the target alone, or the place the item stays in. */
export const DrivePlaceLine = (props: DrivePlaceLineProps) => {
  const { fromPlace, toPlace, place, testId } = props;
  if (fromPlace === null && toPlace === null && place === null) return null;
  return (
    <div className={styles.line}>
      <span className={styles.icon} aria-hidden>
        <Icon name="folder" size="small" />
      </span>
      {fromPlace !== null ? (
        <span className={styles.place} data-testid={`${testId}-from`}>
          <Text role="caption" color="var(--agents-fg-light)" translate={false}>
            {escapePlainTextForText(fromPlace)}
          </Text>
        </span>
      ) : null}
      {fromPlace !== null && toPlace !== null ? (
        <span className={styles.icon} aria-hidden>
          <Icon name="arrowRight" size="small" />
        </span>
      ) : null}
      {toPlace !== null ? (
        <span className={styles.place} data-testid={`${testId}-to`}>
          <Text role="caption" weight="medium" translate={false}>
            {escapePlainTextForText(toPlace)}
          </Text>
        </span>
      ) : null}
      {fromPlace === null && toPlace === null && place !== null ? (
        <span className={styles.place} data-testid={`${testId}-place`}>
          <Text role="caption" color="var(--agents-fg-light)" translate={false}>
            {escapePlainTextForText(place)}
          </Text>
        </span>
      ) : null}
    </div>
  );
};
