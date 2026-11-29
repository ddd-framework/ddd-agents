import { type ReactNode, useEffect, useMemo, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { buildSideBySideDiffRows, parseUnifiedDiff, type SideBySideDiffRow, type UnifiedDiffLine } from "./parse-unified-diff";
import { describeHiddenLineCount } from "./trace-counts";
import { formatShortSha256, readTraceFileChangeIcon, readTraceFileChangeWord, readTraceFileName, useTraceFormat } from "./trace-format";
import { TraceLink, TraceMountChip, TracePath } from "./trace-parts";
import type { TraceDescribeMount, TraceFileChange, TraceLinkComponent } from "./trace-types";
import styles from "./trace-files.module.scss";

export type FileEditDiffMode = "unified" | "sideBySide";

export interface FileEditBlockProps {
  fileChange: TraceFileChange;
  /** Names the mount of the file (its label and tint). Default: the mount's name. */
  describeMount?: TraceDescribeMount;
  /** Rows of the diff shown before "… n more lines". Default: all, 12 in the narrow variant. */
  maxLines?: number;
  /** The narrow variant (a floating panel): unified only, no toggle, fewer facts in the head. */
  isNarrow?: boolean;
  /**
   * The layout toggle (unified / side by side) on its own row under the head: for a pane that is narrow for the head
   * (`isNarrow`) yet wide enough for two columns, such as the pane beside a full-screen chat.
   */
  diffModesBelowHead?: boolean;
  /** Controls the diff's layout; without it the block keeps its own, starting at `defaultDiffMode`. */
  diffMode?: FileEditDiffMode;
  defaultDiffMode?: FileEditDiffMode;
  onDiffModeChange?: (diffMode: FileEditDiffMode) => void;
  /** Loads the whole diff of a change whose preview is cut (`diffState` `STORED`): resolves to unified diff text. */
  onLoadFullDiff?: (fileChange: TraceFileChange) => Promise<string>;
  /** Opens the file in the host's viewer (the preview card of a binary file, the head of every other). */
  onOpenInViewer?: (fileChange: TraceFileChange) => void;
  /** The route of the screen that shows this file in the conversation's sandbox; the head links to it. */
  sandboxHref?: string | null;
  /** The host's link (an in-app route) for `sandboxHref`; a plain anchor otherwise. */
  linkComponent?: TraceLinkComponent;
  /** A small picture of the file for the preview card of a binary file. Default: a drawn page. */
  thumbnail?: ReactNode;
  /** The words for the file's type on the preview card ("Word document"). Default: its extension. */
  describeFileType?: (fileChange: TraceFileChange) => string | null;
  className?: string;
}

type DiffRow = { kind: "hunk"; key: string; text: string } | { kind: "line"; key: string; line: UnifiedDiffLine };
type SideRow = { kind: "hunk"; key: string; text: string } | { kind: "pair"; key: string; pair: SideBySideDiffRow };

const SIGNS: Readonly<Record<UnifiedDiffLine["kind"], string>> = { context: " ", added: "+", removed: "−" };

const lineClassName = (line: UnifiedDiffLine | null): string =>
  classNames(
    styles.line,
    line === null && styles.lineEmpty,
    line?.kind === "added" && styles.lineAdded,
    line?.kind === "removed" && styles.lineRemoved,
  );

const renderLineText = (line: UnifiedDiffLine): ReactNode => (
  <span className={styles.lineText}>
    {line.text === "" ? " " : line.text}
    {line.hasNoNewlineAtEnd ? <span className={styles.noNewline}> {translateText("(no line break at the end)")}</span> : null}
  </span>
);

/** The extension of a path in capitals ("DOCX"), or null without one. */
const readExtensionWord = (path: string): string | null => {
  const name = readTraceFileName(path);
  const dot = name.lastIndexOf(".");
  return dot > 0 && dot < name.length - 1 ? name.slice(dot + 1).toUpperCase() : null;
};

/**
 * One file operation of the agent (an edit, a new file, a deletion, a rename, a new folder): a head with the path, the
 * mount, the added and removed lines, the size before and after and the short sha256, and a body by what the change
 * carries — a diff with old and new line numbers (unified, or side by side through the toggle), cut at `maxLines` with
 * "… n more lines" and "Load the full diff" for a stored one; a preview card for a binary file; a note when the diff
 * is unavailable or the file too large; nothing for an operation without content.
 */
export const FileEditBlock = (props: FileEditBlockProps) => {
  const {
    fileChange,
    describeMount,
    isNarrow = false,
    diffModesBelowHead = false,
    maxLines = isNarrow ? 12 : undefined,
    diffMode,
    defaultDiffMode = "unified",
    onDiffModeChange,
    onLoadFullDiff,
    onOpenInViewer,
    sandboxHref,
    linkComponent,
    thumbnail,
    describeFileType,
    className,
  } = props;
  const format = useTraceFormat();
  const [ownDiffMode, setOwnDiffMode] = useState<FileEditDiffMode>(defaultDiffMode);
  const shownDiffMode: FileEditDiffMode = isNarrow && !diffModesBelowHead ? "unified" : (diffMode ?? ownDiffMode);
  const [isExpanded, setIsExpanded] = useState(false);
  const [fullDiff, setFullDiff] = useState<string | null>(null);
  const [fullDiffState, setFullDiffState] = useState<"idle" | "loading" | "failed">("idle");
  // Another file in the same block (a file list that swaps the change): nothing of the last one stays.
  const fileChangeKey = `${fileChange.id ?? ""}:${fileChange.path}:${fileChange.sha256After ?? ""}`;
  useEffect(() => {
    setIsExpanded(false);
    setFullDiff(null);
    setFullDiffState("idle");
  }, [fileChangeKey]);

  const changeType = fileChange.changeType ?? "MODIFIED";
  const diffState = fileChange.diffState ?? (fileChange.diffPreview ? "INLINE" : "NONE");
  const isBinary = diffState === "BINARY" || (fileChange.isBinary === true && !fileChange.diffPreview);
  const diffText = fullDiff ?? fileChange.diffPreview ?? null;
  const diff = useMemo(() => (isBinary ? null : parseUnifiedDiff(diffText)), [diffText, isBinary]);
  const hasDiff = diff !== null && diff.hunks.length > 0;

  const unifiedRows = useMemo<DiffRow[]>(
    () =>
      (diff?.hunks ?? []).flatMap((hunk, hunkPosition): DiffRow[] => [
        { kind: "hunk", key: `hunk-${hunkPosition}`, text: hunk.header },
        ...hunk.lines.map((line, linePosition): DiffRow => ({ kind: "line", key: `line-${hunkPosition}-${linePosition}`, line })),
      ]),
    [diff],
  );
  const sideRows = useMemo<SideRow[]>(
    () =>
      (diff?.hunks ?? []).flatMap((hunk, hunkPosition): SideRow[] => [
        { kind: "hunk", key: `hunk-${hunkPosition}`, text: hunk.header },
        ...buildSideBySideDiffRows(hunk.lines).map((pair, pairPosition): SideRow => ({ kind: "pair", key: `pair-${hunkPosition}-${pairPosition}`, pair })),
      ]),
    [diff],
  );
  const rowCount = shownDiffMode === "sideBySide" ? sideRows.length : unifiedRows.length;
  // A cut that would hide no more than two rows shows them: the "more" row costs as much as it saves.
  const shownRowCount = isExpanded || maxLines === undefined || rowCount <= maxLines + 2 ? rowCount : maxLines;
  const hiddenRowCount = rowCount - shownRowCount;
  // The whole diff can be asked for when only its start is here (`STORED`), and when a read at the level of steps
  // left the diff of a change out altogether (`INLINE` without a preview).
  const canLoadFullDiff =
    fullDiff === null && onLoadFullDiff !== undefined && (diffState === "STORED" || (diffState === "INLINE" && !fileChange.diffPreview));

  const handleDiffModeChange = (nextDiffMode: FileEditDiffMode) => {
    setOwnDiffMode(nextDiffMode);
    onDiffModeChange?.(nextDiffMode);
  };
  const handleLoadFullDiff = async () => {
    if (!onLoadFullDiff) return;
    setFullDiffState("loading");
    try {
      const loadedDiff = await onLoadFullDiff(fileChange);
      setFullDiff(loadedDiff);
      setIsExpanded(true);
      setFullDiffState("idle");
    } catch {
      setFullDiffState("failed");
    }
  };

  const linesAdded = fileChange.linesAdded ?? (hasDiff && fullDiff !== null ? (diff?.linesAdded ?? null) : null);
  const linesRemoved = fileChange.linesRemoved ?? (hasDiff && fullDiff !== null ? (diff?.linesRemoved ?? null) : null);
  const sizes =
    fileChange.sizeBefore != null && fileChange.sizeAfter != null && changeType === "MODIFIED"
      ? `${format.bytes(fileChange.sizeBefore)} → ${format.bytes(fileChange.sizeAfter)}`
      : fileChange.sizeAfter != null
        ? format.bytes(fileChange.sizeAfter)
        : fileChange.sizeBefore != null
          ? format.bytes(fileChange.sizeBefore)
          : null;
  const shortSha256 = formatShortSha256(fileChange.sha256After ?? fileChange.sha256Before);
  const fileTypeWord = describeFileType?.(fileChange) ?? readExtensionWord(fileChange.path);
  const hasStats = linesAdded != null || linesRemoved != null || ((sizes !== null || (shortSha256 !== null && !isNarrow)) && !isBinary);
  const showsOpenButton = onOpenInViewer !== undefined && !isBinary && changeType !== "DELETED" && changeType !== "DIRECTORY_CREATED";
  const showsDiffModes = hasDiff && (!isNarrow || diffModesBelowHead);
  const diffModeSwitch = (
    <span className={styles.diffModes} role="radiogroup" aria-label={translateText("Layout of the diff")}>
      {(["unified", "sideBySide"] as const).map((mode) => (
        <button
          key={mode}
          type="button"
          role="radio"
          aria-checked={shownDiffMode === mode}
          className={classNames(styles.diffMode, shownDiffMode === mode && styles.diffModeOn)}
          onClick={() => handleDiffModeChange(mode)}
        >
          {mode === "unified" ? translateText("Unified") : translateText("Side by side")}
        </button>
      ))}
    </span>
  );

  const body = isBinary ? (
    <div className={styles.preview} data-testid="trace-file-preview">
      {thumbnail ? (
        <div className={classNames(styles.thumbnail, styles.thumbnailHost)}>{thumbnail}</div>
      ) : (
        <div className={styles.thumbnail} aria-hidden>
          <span className={styles.thumbnailBand} />
          <span className={styles.thumbnailLine} />
          <span className={classNames(styles.thumbnailLine, styles.thumbnailLineShort)} />
          <span className={styles.thumbnailLine} />
          <span className={classNames(styles.thumbnailLine, styles.thumbnailLineShort)} />
          <span className={styles.thumbnailLine} />
        </div>
      )}
      <div className={styles.previewFacts}>
        <span className={styles.previewName} title={fileChange.path}>
          {readTraceFileName(fileChange.path)}
        </span>
        <span className={styles.previewMeta}>
          {[fileTypeWord, sizes, shortSha256 ? `sha256 ${shortSha256}` : null].filter(Boolean).join(" · ")}
        </span>
        {onOpenInViewer ? (
          <button type="button" className={styles.previewLink} onClick={() => onOpenInViewer(fileChange)}>
            <Icon name="preview" pixelSize={13} />
            {translateText("Open in the viewer")}
          </button>
        ) : null}
        <span className={styles.previewMeta}>{translateText("A preview instead of a diff (binary file)")}</span>
      </div>
    </div>
  ) : hasDiff ? (
    <>
      {shownDiffMode === "sideBySide" ? (
        <div className={styles.sideBySide} data-testid="trace-file-diff" data-diff-mode="sideBySide">
          {sideRows.slice(0, shownRowCount).map((row) =>
            row.kind === "hunk" ? (
              <div key={row.key} className={styles.hunk}>
                {row.text}
              </div>
            ) : (
              [
                <div key={`${row.key}-left`} className={classNames(lineClassName(row.pair.left), styles.sideLeft)} data-line-kind={row.pair.left?.kind ?? "empty"}>
                  <span className={styles.lineNumber}>{row.pair.left?.oldLineNumber ?? ""}</span>
                  <span className={styles.sign}>{row.pair.left?.kind === "removed" ? SIGNS.removed : " "}</span>
                  {row.pair.left ? renderLineText(row.pair.left) : <span className={styles.lineText}> </span>}
                </div>,
                <div key={`${row.key}-right`} className={lineClassName(row.pair.right)} data-line-kind={row.pair.right?.kind ?? "empty"}>
                  <span className={styles.lineNumber}>{row.pair.right?.newLineNumber ?? ""}</span>
                  <span className={styles.sign}>{row.pair.right?.kind === "added" ? SIGNS.added : " "}</span>
                  {row.pair.right ? renderLineText(row.pair.right) : <span className={styles.lineText}> </span>}
                </div>,
              ]
            ),
          )}
        </div>
      ) : (
        <div className={styles.diffScroll} data-testid="trace-file-diff" data-diff-mode="unified" tabIndex={0}>
          <div className={styles.diffTable}>
            {unifiedRows.slice(0, shownRowCount).map((row) =>
              row.kind === "hunk" ? (
                <div key={row.key} className={styles.hunk}>
                  {row.text}
                </div>
              ) : (
                <div key={row.key} className={lineClassName(row.line)} data-line-kind={row.line.kind}>
                  <span className={styles.lineNumber}>{row.line.oldLineNumber ?? ""}</span>
                  <span className={styles.lineNumber}>{row.line.newLineNumber ?? ""}</span>
                  <span className={styles.sign}>{SIGNS[row.line.kind]}</span>
                  {renderLineText(row.line)}
                </div>
              ),
            )}
          </div>
        </div>
      )}
      {hiddenRowCount > 0 ? (
        <button type="button" className={styles.moreLines} onClick={() => setIsExpanded(true)}>
          {describeHiddenLineCount(hiddenRowCount, format)}
        </button>
      ) : null}
      {hiddenRowCount === 0 && canLoadFullDiff ? (
        <button type="button" className={styles.moreLines} disabled={fullDiffState === "loading"} onClick={() => void handleLoadFullDiff()}>
          {fullDiffState === "loading" ? translateText("Loading the full diff…") : translateText("This is the start of the diff. Load the full diff")}
        </button>
      ) : null}
      {fullDiffState === "failed" ? <div className={classNames(styles.note, styles.noteDanger)}>{translateText("The full diff could not be loaded.")}</div> : null}
    </>
  ) : diffState === "TOO_LARGE" ? (
    <div className={styles.note}>{translateText("The file is too large for a diff.")}</div>
  ) : diffState === "UNAVAILABLE" ? (
    <div className={styles.note}>{translateText("No diff was recorded for this change.")}</div>
  ) : canLoadFullDiff ? (
    <>
      <button type="button" className={styles.moreLines} disabled={fullDiffState === "loading"} onClick={() => void handleLoadFullDiff()}>
        {fullDiffState === "loading" ? translateText("Loading the full diff…") : translateText("Load the full diff")}
      </button>
      {fullDiffState === "failed" ? <div className={classNames(styles.note, styles.noteDanger)}>{translateText("The full diff could not be loaded.")}</div> : null}
    </>
  ) : null;

  return (
    <div className={classNames(styles.fileBlock, className)} data-testid="trace-file-edit" data-change-type={changeType} data-narrow={isNarrow || undefined}>
      <div className={classNames(styles.fileHead, body !== null && styles.fileHeadWithBody)}>
        <div className={styles.fileHeadMain}>
          <span className={styles.fileTitle}>
            <Icon name={readTraceFileChangeIcon(changeType)} pixelSize={14} className={styles.fileIcon} />
            {changeType === "RENAMED" && fileChange.previousPath ? (
              <>
                <TracePath path={fileChange.previousPath} isRemoved />
                <span className={styles.pathArrow} aria-hidden>
                  →
                </span>
              </>
            ) : null}
            <TracePath path={fileChange.path} isRemoved={changeType === "DELETED"} />
          </span>
          <TraceMountChip
            mountKind={fileChange.mountKind}
            mountName={fileChange.mountName}
            driveSpaceId={fileChange.driveSpaceId}
            describeMount={describeMount}
          />
          {changeType !== "MODIFIED" ? (
            <span
              className={classNames(
                styles.operation,
                changeType === "ADDED" && styles.operationAdded,
                changeType === "DELETED" && styles.operationDeleted,
                changeType === "RENAMED" && styles.operationRenamed,
              )}
            >
              {readTraceFileChangeWord(changeType)}
            </span>
          ) : null}
          {hasStats ? (
            <span className={styles.fileStats}>
              {linesAdded != null ? <span className={styles.added}>+{format.number(linesAdded)}</span> : null}
              {linesRemoved != null ? <span className={styles.removed}>−{format.number(linesRemoved)}</span> : null}
              {sizes !== null && !isBinary ? <span className={styles.fileFact}>{sizes}</span> : null}
              {shortSha256 !== null && !isBinary && !isNarrow ? (
                <span className={styles.sha} title={fileChange.sha256After ?? fileChange.sha256Before ?? undefined}>
                  {shortSha256}
                </span>
              ) : null}
            </span>
          ) : null}
          {fileChange.externalRevisionId && !isNarrow ? (
            <span className={styles.fileFact}>{translateText("Revision %revision%", { revision: formatShortSha256(fileChange.externalRevisionId) ?? "" })}</span>
          ) : null}
        </div>
        {showsOpenButton || showsDiffModes || sandboxHref ? (
          <div className={styles.fileHeadActions}>
            {sandboxHref ? (
              <TraceLink href={sandboxHref} linkComponent={linkComponent} className={styles.previewLink} title={translateText("Show this file in the sandbox")}>
                <Icon name="terminal" pixelSize={13} />
                {isNarrow ? null : translateText("Sandbox")}
              </TraceLink>
            ) : null}
            {showsOpenButton ? (
              <button
                type="button"
                className={styles.previewLink}
                title={translateText("Open in the viewer")}
                aria-label={isNarrow ? translateText("Open in the viewer") : undefined}
                onClick={() => onOpenInViewer?.(fileChange)}
              >
                <Icon name="preview" pixelSize={13} />
                {isNarrow ? null : translateText("Open", undefined, "open-file")}
              </button>
            ) : null}
            {showsDiffModes && !diffModesBelowHead ? diffModeSwitch : null}
          </div>
        ) : null}
      </div>
      {showsDiffModes && diffModesBelowHead ? <div className={styles.diffModesRow}>{diffModeSwitch}</div> : null}
      {body}
    </div>
  );
};
