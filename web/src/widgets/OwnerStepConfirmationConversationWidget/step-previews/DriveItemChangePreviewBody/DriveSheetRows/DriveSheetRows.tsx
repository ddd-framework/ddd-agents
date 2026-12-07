import { Text } from "../../../../../provider/components";
import { escapePlainTextForText } from "../../../../../provider/environment";
import type { DriveSheetCell } from "../drive-item-change-preview";
import styles from "./DriveSheetRows.module.scss";

export interface DriveSheetRowsProps {
  /** The range the write names (A1 notation), shown as it is. */
  range: string | null;
  rows: DriveSheetCell[][];
  /** The rows of the whole write; more than shown adds a line. */
  rowCount: number | null;
  /** The table's test id (`<body testId>-rows`). */
  testId: string;
}

const cellText = (cell: DriveSheetCell): string => (typeof cell === "boolean" ? (cell ? "TRUE" : "FALSE") : String(cell));

/** The cells a sheet write puts in, as plain values in a small scrollable table, with its range. */
export const DriveSheetRows = (props: DriveSheetRowsProps) => {
  const { range, rows, rowCount, testId } = props;
  if (rows.length === 0) return null;
  const moreRowCount = rowCount !== null ? rowCount - rows.length : 0;
  return (
    <div className={styles.rows} data-testid={testId}>
      {range !== null ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false} testId={`${testId}-range`}>
          {escapePlainTextForText(range)}
        </Text>
      ) : null}
      <div className={styles.scroller}>
        <table className={styles.table}>
          <tbody>
            {rows.map((row, rowIndex) => (
              <tr key={rowIndex} data-testid={`${testId}-row-${rowIndex}`}>
                {row.map((cell, cellIndex) => (
                  <td key={cellIndex} className={styles.cell}>
                    <Text role="caption" translate={false}>
                      {escapePlainTextForText(cellText(cell))}
                    </Text>
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {moreRowCount > 0 ? (
        <Text
          role="caption"
          color="var(--agents-fg-light)"
          replacements={{ count: moreRowCount }}
          context={moreRowCount === 1 ? "one" : "other"}
          testId={`${testId}-more`}
        >
          {"and %count% more row"}
        </Text>
      ) : null}
    </div>
  );
};
