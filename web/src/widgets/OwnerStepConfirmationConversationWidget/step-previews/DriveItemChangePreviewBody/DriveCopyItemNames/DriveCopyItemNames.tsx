import { Icon, Text } from "../../../../../provider/components";
import { escapePlainTextForText } from "../../../../../provider/environment";
import styles from "./DriveCopyItemNames.module.scss";

export interface DriveCopyItemNamesProps {
  /** The first names of the copy (a folder ends in `/`). */
  itemNames: string[];
  /** How many parts the copy has; more than named adds a line. */
  itemCount: number | null;
  /** The body's test id; each name is `<testId>-item-<index>`, the rest `<testId>-more`. */
  testId: string;
}

/** The files of a batch copy: the first names as rows, then how many more. */
export const DriveCopyItemNames = (props: DriveCopyItemNamesProps) => {
  const { itemNames, itemCount, testId } = props;
  const moreCount = itemCount !== null ? itemCount - itemNames.length : 0;
  if (itemNames.length === 0 && moreCount <= 0) return null;
  return (
    <div className={styles.list} data-testid={`${testId}-item`}>
      {itemNames.map((itemName, itemIndex) => (
        <div key={itemIndex} className={styles.row} data-testid={`${testId}-item-${itemIndex}`}>
          <span className={styles.icon} aria-hidden>
            <Icon name={itemName.endsWith("/") ? "folder" : "file"} size="small" />
          </span>
          <Text role="help" translate={false}>
            {escapePlainTextForText(itemName)}
          </Text>
        </div>
      ))}
      {moreCount > 0 ? (
        <Text
          role="caption"
          color="var(--agents-fg-light)"
          replacements={{ count: moreCount }}
          context={moreCount === 1 ? "one" : "other"}
          testId={`${testId}-more`}
        >
          {"and %count% more item"}
        </Text>
      ) : null}
    </div>
  );
};
