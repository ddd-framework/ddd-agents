import { type ReactNode, useState } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { FileChangesSummary } from "./FileChangesSummary";
import { FileEditBlock, type FileEditBlockProps } from "./FileEditBlock";
import { readTraceFileChangeLetter, readTraceFileChangeWord, useTraceFormat } from "./trace-format";
import { Icon } from "../../provider/components";
import { TraceLink, TraceMountChip, TracePath } from "./trace-parts";
import type { TraceFileChange, TraceLinkComponent } from "./trace-types";
import styles from "./trace-files.module.scss";

export interface ChangedFilesPaneProps
  extends Pick<
    FileEditBlockProps,
    "describeMount" | "maxLines" | "isNarrow" | "diffModesBelowHead" | "defaultDiffMode" | "onLoadFullDiff" | "onOpenInViewer" | "describeFileType"
  > {
  /** The changed files, in the order they are listed. */
  fileChanges: TraceFileChange[];
  /**
   * Controls the selected file (its position in `fileChanges`); without it the pane keeps its own, starting at
   * `defaultSelectedIndex`.
   */
  selectedIndex?: number;
  onSelectedIndexChange?: (selectedIndex: number) => void;
  /** The file selected at first when the pane keeps the selection itself. Default 0. */
  defaultSelectedIndex?: number;
  /** A title before the summary in the pane's head ("Turn 3"). */
  title?: ReactNode;
  /** Controls on the right of the pane's head (a link to the drive). */
  headerActions?: ReactNode;
  /** A small picture of a changed file, for the preview card of a binary file. */
  renderThumbnail?: (fileChange: TraceFileChange) => ReactNode;
  /** Whether the viewer of `onOpenInViewer` can show this file; "open" is offered only then. Default: every file. */
  canOpenInViewer?: (fileChange: TraceFileChange) => boolean;
  /** The route of the screen that shows a changed file in the conversation's sandbox; each row and the file's block link to it. Null: no link. */
  buildSandboxHref?: (fileChange: TraceFileChange) => string | null;
  /** The host's link (an in-app route); a plain anchor otherwise. */
  linkComponent?: TraceLinkComponent;
  className?: string;
}

const OPERATION_CLASS_NAMES: Readonly<Record<string, string | undefined>> = {
  ADDED: styles.operationAdded,
  MODIFIED: styles.operationModified,
  DELETED: styles.operationDeleted,
  RENAMED: styles.operationRenamed,
};

/**
 * The files a turn or a conversation changed: a list with the letter of each operation (A, M, D, R), the path, the
 * mount and the size of the change, and below it the file edit block of the selected file.
 */
export const ChangedFilesPane = (props: ChangedFilesPaneProps) => {
  const {
    fileChanges,
    selectedIndex,
    onSelectedIndexChange,
    defaultSelectedIndex = 0,
    title,
    headerActions,
    renderThumbnail,
    canOpenInViewer,
    buildSandboxHref,
    linkComponent,
    className,
    describeMount,
    onOpenInViewer,
    ...fileEditProps
  } = props;
  const format = useTraceFormat();
  const [ownSelectedIndex, setOwnSelectedIndex] = useState(defaultSelectedIndex);
  // A file changed twice is one file of the summary, as in the figures of a turn.
  const fileCount = new Set(fileChanges.map((fileChange) => `${fileChange.mountKind ?? ""}:${fileChange.mountName ?? ""}:${fileChange.path}`)).size;
  const shownSelectedIndex = Math.min(Math.max(selectedIndex ?? ownSelectedIndex, 0), Math.max(fileChanges.length - 1, 0));
  const selectedFileChange = fileChanges[shownSelectedIndex];
  const linesAdded = fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesAdded ?? 0), 0);
  const linesRemoved = fileChanges.reduce((sum, fileChange) => sum + (fileChange.linesRemoved ?? 0), 0);

  const select = (index: number) => {
    setOwnSelectedIndex(index);
    onSelectedIndexChange?.(index);
  };
  const describeExtra = (fileChange: TraceFileChange): ReactNode => {
    if (fileChange.linesAdded != null || fileChange.linesRemoved != null) {
      return (
        <>
          <span className={styles.added}>+{format.number(fileChange.linesAdded ?? 0)}</span>{" "}
          <span className={styles.removed}>−{format.number(fileChange.linesRemoved ?? 0)}</span>
        </>
      );
    }
    if (fileChange.changeType === "RENAMED" && fileChange.previousPath) return `← ${fileChange.previousPath.split("/").pop() ?? ""}`;
    if (fileChange.sizeAfter != null) return format.bytes(fileChange.sizeAfter);
    return null;
  };

  return (
    <div className={classNames(styles.pane, className)} data-testid="trace-changed-files">
      <div className={styles.paneHead}>
        {title !== undefined && title !== null ? <span className={styles.paneTitle}>{title}</span> : null}
        <FileChangesSummary fileCount={fileCount} linesAdded={linesAdded} linesRemoved={linesRemoved} />
        <span className={styles.grow} />
        {headerActions}
      </div>
      {fileChanges.length === 0 ? (
        <div className={styles.paneEmpty}>{translateText("No files were changed.")}</div>
      ) : (
        <ul className={styles.paneList}>
          {fileChanges.map((fileChange, index) => {
            const changeType = fileChange.changeType ?? "MODIFIED";
            const extra = describeExtra(fileChange);
            const sandboxHref = buildSandboxHref?.(fileChange) ?? null;
            return (
              <li key={`${fileChange.id ?? index}:${fileChange.path}`} className={sandboxHref !== null ? styles.paneFileRow : undefined}>
                <button
                  type="button"
                  className={classNames(styles.paneFile, index === shownSelectedIndex && styles.paneFileOn)}
                  aria-current={index === shownSelectedIndex ? "true" : undefined}
                  onClick={() => select(index)}
                >
                  <span
                    className={classNames(styles.operation, styles.operationLetter, OPERATION_CLASS_NAMES[changeType])}
                    title={readTraceFileChangeWord(changeType)}
                    aria-label={readTraceFileChangeWord(changeType)}
                  >
                    {readTraceFileChangeLetter(changeType)}
                  </span>
                  <TracePath path={fileChange.path} isMonospaced isRemoved={changeType === "DELETED"} />
                  <span className={styles.grow} />
                  <TraceMountChip
                    mountKind={fileChange.mountKind}
                    mountName={fileChange.mountName}
                    driveSpaceId={fileChange.driveSpaceId}
                    describeMount={describeMount}
                  />
                  {extra !== null ? <span className={styles.paneFileExtra}>{extra}</span> : null}
                </button>
                {sandboxHref !== null ? (
                  // Beside the row's button, never inside it: a link in a button is no valid markup.
                  <TraceLink href={sandboxHref} linkComponent={linkComponent} className={styles.paneFileLink} title={translateText("Show this file in the sandbox")}>
                    <Icon name="terminal" pixelSize={13} />
                  </TraceLink>
                ) : null}
              </li>
            );
          })}
        </ul>
      )}
      {selectedFileChange ? (
        <div className={styles.paneDetail}>
          <FileEditBlock
            {...fileEditProps}
            fileChange={selectedFileChange}
            describeMount={describeMount}
            onOpenInViewer={(canOpenInViewer?.(selectedFileChange) ?? true) ? onOpenInViewer : undefined}
            sandboxHref={buildSandboxHref?.(selectedFileChange) ?? null}
            linkComponent={linkComponent}
            thumbnail={renderThumbnail?.(selectedFileChange)}
          />
        </div>
      ) : null}
    </div>
  );
};
