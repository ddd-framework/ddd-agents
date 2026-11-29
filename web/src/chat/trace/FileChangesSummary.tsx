import { classNames } from "../../provider/class-names";
import { describeCommandCount, describeFileCount } from "./trace-counts";
import { useTraceFormat } from "./trace-format";
import styles from "./trace-files.module.scss";

export interface FileChangesSummaryProps {
  /** Shell commands of the turn. */
  commandCount?: number | null;
  /** Files the turn changed. */
  fileCount?: number | null;
  linesAdded?: number | null;
  linesRemoved?: number | null;
  className?: string;
}

/**
 * What a turn did to files, in one line: "3 commands · 4 files · +3 −1". A part without a figure (or with 0) is left
 * out; nothing is rendered when no part is left.
 */
export const FileChangesSummary = (props: FileChangesSummaryProps) => {
  const { commandCount, fileCount, linesAdded, linesRemoved, className } = props;
  const format = useTraceFormat();
  const parts: string[] = [];
  if (commandCount) {
    parts.push(describeCommandCount(commandCount, format));
  }
  if (fileCount) {
    parts.push(describeFileCount(fileCount, format));
  }
  const hasLines = (linesAdded ?? 0) > 0 || (linesRemoved ?? 0) > 0;
  if (parts.length === 0 && !hasLines) return null;
  return (
    <span className={classNames(styles.summary, className)} data-testid="trace-file-changes-summary">
      {parts.length > 0 ? <span className={styles.summaryPart}>{parts.join(" · ")}</span> : null}
      {hasLines ? (
        <>
          {parts.length > 0 ? <span aria-hidden>·</span> : null}
          <span className={styles.added}>+{format.number(linesAdded ?? 0)}</span>
          <span className={styles.removed}>−{format.number(linesRemoved ?? 0)}</span>
        </>
      ) : null}
    </span>
  );
};
