import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { codeLanguageOfExtension, CodeText, extensionOf } from "@mgamadeus/ddd-admin-ui/files";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, cn, SegmentedControl, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronDown, ChevronRight, File, Folder, HardDrive, History } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useMemo, useState } from "react";
import { readContentFromUnifiedDiff } from "../../chat/trace/content-from-unified-diff";
import { FileEditBlock } from "../../chat/trace/FileEditBlock";
import { TerminalBlock } from "../../chat/trace/TerminalBlock";
import {
  createTraceFormat,
  describeTraceMount,
  formatShortSha256,
  readTraceFileChangeLetter,
  readTraceFileName,
  readTraceMoment,
  readTraceStateOfStatus,
} from "../../chat/trace/trace-format";
import type { TraceMountDescription } from "../../chat/trace/trace-types";
import { mapAgentInspectFileChanges, mapAgentInspectSandboxChronicle } from "./agent-inspect-mappers";
import type { AgentInspectFileChange, AgentInspectSandboxEntry } from "./agent-inspect-types";
import { AgentTraceFrame } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";
import { buildTouchedFilesTree, findTouchedFile, flattenTouchedFilesNodes, touchedFileKeyOf, touchedMountKeyOf } from "./touched-files-tree";

const CHANGE_CONTEXT = "agent-file-change";

/** The operations of a file change in words. */
const CHANGE_LABELS: Readonly<Record<string, string>> = {
  ADDED: m("added", { context: "agent-file-change" }),
  MODIFIED: m("edited", { context: "agent-file-change" }),
  DELETED: m("deleted", { context: "agent-file-change" }),
  RENAMED: m("renamed", { context: "agent-file-change" }),
  DIRECTORY_CREATED: m("new folder", { context: "agent-file-change" }),
  DOWNLOADED: m("downloaded", { context: "agent-file-change" }),
};

const CHANGE_LETTER_CLASS_NAMES: Readonly<Record<string, string>> = {
  A: "bg-success/15 text-success",
  M: "bg-info/15 text-info",
  D: "bg-destructive/15 text-destructive",
  R: "bg-warning/15 text-warning",
  "+": "bg-muted text-muted-foreground",
};

const MOUNT_TONE_CLASS_NAMES: Readonly<Record<NonNullable<TraceMountDescription["tone"]>, string>> = {
  own: "bg-brand-light text-brand-ink",
  shared: "bg-info/15 text-info",
  external: "bg-warning/15 text-warning",
  neutral: "bg-muted text-muted-foreground",
};

/** The one-letter mark of a file operation (A, M, D, R, +). */
export const FileChangeLetter = ({ changeType }: { changeType: string | null | undefined }) => {
  const { t } = useTranslate();
  const letter = readTraceFileChangeLetter(changeType);
  const word = changeType && Object.hasOwn(CHANGE_LABELS, changeType) ? t(CHANGE_LABELS[changeType], { context: CHANGE_CONTEXT }) : undefined;
  return (
    <span
      className={cn("inline-flex size-5 shrink-0 items-center justify-center rounded-md text-[11px] font-bold", CHANGE_LETTER_CLASS_NAMES[letter] ?? CHANGE_LETTER_CLASS_NAMES.M)}
      title={word}
      aria-label={word}
    >
      {letter}
    </span>
  );
};

/** The chip of a mount: the host's label and tint, else the mount's name. Nothing without a label. */
export const MountTag = ({ mountKind, mountName, driveSpaceId }: { mountKind: string | null; mountName: string | null; driveSpaceId: number | null }) => {
  const { describeMount } = useAgentInspectScope();
  const mount = describeTraceMount(describeMount, mountKind, mountName, driveSpaceId);
  if (mount === null) return null;
  return (
    <span className={cn("inline-flex h-5 max-w-44 items-center rounded-md px-1.5 text-[11px] font-semibold", MOUNT_TONE_CLASS_NAMES[mount.tone ?? "neutral"])} title={mount.label}>
      <span className="truncate">{mount.label}</span>
    </span>
  );
};

/** `+12 −3` of a change; nothing for a change without line counts. */
export const LineCounts = ({ linesAdded, linesRemoved }: { linesAdded: number | null; linesRemoved: number | null }) =>
  linesAdded === null && linesRemoved === null ? null : (
    <span className="whitespace-nowrap tabular-nums">
      <span className="text-success">+{formatUiNumber(linesAdded ?? 0)}</span> <span className="text-destructive">−{formatUiNumber(linesRemoved ?? 0)}</span>
    </span>
  );

type FileChangeView = "preview" | "diff";

/** The extensions of a Markdown file, lower case. */
const MARKDOWN_EXTENSIONS: readonly string[] = ["md", "markdown", "mdx"];

/** The operations whose change holds no file content to rebuild. */
const CHANGE_TYPES_WITHOUT_CONTENT: readonly string[] = ["DELETED", "DIRECTORY_CREATED"];

/** The diff a change carries in full (`INLINE` with its text); null when only its start, or nothing of it, is here. */
const readInlineDiffOf = (fileChange: AgentInspectFileChange): string | null =>
  fileChange.diffPreview && (fileChange.diffState ?? "INLINE") === "INLINE" ? fileChange.diffPreview : null;

/** The whole diff of the change can be read: only its start is here (`STORED`), or a read at the level of steps left it out. */
const hasLoadableDiff = (fileChange: AgentInspectFileChange): boolean =>
  fileChange.id !== null && (fileChange.diffState === "STORED" || fileChange.hasStoredDiff || (fileChange.diffState === "INLINE" && !fileChange.diffPreview));

/** The content of the file after the change, rebuilt from the change's diff; null when the diff does not hold the whole file. */
const rebuildContentOf = (fileChange: AgentInspectFileChange, diffText: string | null | undefined): string | null =>
  readContentFromUnifiedDiff(diffText, { changeType: fileChange.changeType, sizeAfter: fileChange.sizeAfter });

interface RecordedChangeContentProps {
  fileChange: AgentInspectFileChange;
  /** The content rebuilt from the diff the change carries in full; null: the whole diff is read first. */
  inlineContent: string | null;
  /** Told once the whole diff is read and does not hold the whole file (or could not be read). */
  onUnavailable: () => void;
}

/**
 * The file as the recorded change wrote it, rebuilt from the change's diff and drawn by its type: Markdown as markup
 * (the host's renderer), a source file with the host's highlighter, everything else as plain text — under a quiet
 * note that says where the content comes from. It is the stand-in for a stored version the drive cannot show. The
 * whole diff of a change that carries only its start is read when this block is first drawn.
 */
const RecordedChangeContent = ({ fileChange, inlineContent, onUnavailable }: RecordedChangeContentProps) => {
  const { t } = useTranslate();
  const { loadFullDiff, renderMarkdown, loadCodeHighlighter } = useAgentInspectScope();
  // undefined = being read, null = could not be read.
  const [loadedDiff, setLoadedDiff] = useState<string | null | undefined>(undefined);
  const needsLoad = inlineContent === null;
  useEffect(() => {
    if (!needsLoad) return undefined;
    let isCurrent = true;
    loadFullDiff(fileChange).then(
      (diff) => isCurrent && setLoadedDiff(diff),
      () => isCurrent && setLoadedDiff(null),
    );
    return () => {
      isCurrent = false;
    };
  }, [needsLoad, fileChange, loadFullDiff]);
  const loadedContent = useMemo(() => (needsLoad && loadedDiff ? rebuildContentOf(fileChange, loadedDiff) : null), [needsLoad, loadedDiff, fileChange]);
  const content = inlineContent ?? loadedContent;
  const isUnavailable = needsLoad && loadedDiff !== undefined && loadedContent === null;
  useEffect(() => {
    if (isUnavailable) onUnavailable();
  }, [isUnavailable, onUnavailable]);

  if (content === null) return isUnavailable ? null : <Skeleton className="m-4 h-40" />;
  const extension = extensionOf(readTraceFileName(fileChange.path));
  const isMarkdown = renderMarkdown !== undefined && (MARKDOWN_EXTENSIONS.includes(extension) || fileChange.contentType === "text/markdown");
  const language = isMarkdown ? null : codeLanguageOfExtension(extension);
  return (
    <div className="flex h-full min-h-0 flex-col" data-testid="agent-file-change-recorded-content" data-content-kind={isMarkdown ? "markdown" : language !== null ? "code" : "text"}>
      <p
        className="flex shrink-0 items-center gap-1.5 border-b border-border px-3 py-1.5 text-xs text-muted-foreground"
        title={t("The stored file cannot be shown here: this is its content as the recorded change wrote it.")}
      >
        <History className="size-3.5 shrink-0" aria-hidden />
        {t("From the recorded change")}
      </p>
      {isMarkdown ? (
        <div className="min-h-0 flex-1 overflow-auto px-4 py-3 text-sm leading-6">{renderMarkdown(content)}</div>
      ) : (
        <CodeText code={content} language={language} loadCodeHighlighter={loadCodeHighlighter} layout="canvas" className="min-h-0 flex-1 rounded-none border-0 bg-transparent" />
      )}
    </div>
  );
};

export interface FileChangeViewerProps {
  /** The change whose file is shown. */
  fileChange: AgentInspectFileChange;
  /** The diff of the change against the version before (a file edit block, or the file's changes with their diffs). */
  children: ReactNode;
}

/**
 * One changed file with a switch between its preview and its diff to the version before. The preview is the host's
 * (`renderFilePreview`: the stored version of the file under the reader's own rights). Where the host has none to
 * show — a change without a stored version (a temporary file, a change that never reached the drive), or a stored
 * file it cannot show (gone, no read right, not released by the malware check) — and the change is text whose diff
 * holds the whole file (an added file, or hunks that span the file), the preview is that content rebuilt from the
 * diff, marked "from the recorded change". Otherwise the change shows its diff alone and says so.
 */
export const FileChangeViewer = ({ fileChange, children }: FileChangeViewerProps) => {
  const { t } = useTranslate();
  const { renderFilePreview } = useAgentInspectScope();
  const [pickedView, setPickedView] = useState<FileChangeView | null>(null);
  const [isRebuildUnavailable, setIsRebuildUnavailable] = useState(false);
  const markRebuildUnavailable = useCallback(() => setIsRebuildUnavailable(true), []);
  const holdsContent = !fileChange.isBinary && !CHANGE_TYPES_WITHOUT_CONTENT.includes(fileChange.changeType ?? "");
  const inlineDiff = holdsContent ? readInlineDiffOf(fileChange) : null;
  const inlineContent = useMemo(() => (inlineDiff !== null ? rebuildContentOf(fileChange, inlineDiff) : null), [fileChange, inlineDiff]);
  // A diff carried in full says at once whether it holds the whole file; one that is read first says so afterwards.
  const canRebuild = renderFilePreview !== undefined && holdsContent && (inlineDiff !== null ? inlineContent !== null : hasLoadableDiff(fileChange) && !isRebuildUnavailable);
  const recordedContent = canRebuild ? <RecordedChangeContent fileChange={fileChange} inlineContent={inlineContent} onUnavailable={markRebuildUnavailable} /> : null;
  const hostPreview = renderFilePreview?.(fileChange, { fallback: recordedContent }) ?? null;
  const preview = hostPreview !== null && hostPreview !== false ? hostPreview : recordedContent;
  const hasPreview = preview !== null;
  const view: FileChangeView = hasPreview ? (pickedView ?? "preview") : "diff";
  return (
    <div className="flex min-w-0 flex-col gap-2" data-testid="agent-file-change-viewer" data-view={view}>
      {renderFilePreview ? (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
          <SegmentedControl
            aria-label={t("What of the file is shown")}
            height={32}
            value={view}
            onValueChange={setPickedView}
            options={[
              { value: "preview", label: t("Preview", { context: "agent-file-view" }), translate: false, disabled: !hasPreview },
              { value: "diff", label: t("Diff", { context: "agent-file-view" }), translate: false },
            ]}
          />
          {hasPreview ? null : (
            <span className="text-xs text-muted-foreground">
              {t("No stored version to preview (a temporary file, a change not in the drive, or a deleted file): the diff shows what changed.")}
            </span>
          )}
        </div>
      ) : null}
      {view === "preview" ? (
        <div className="flex h-[min(60vh,36rem)] min-h-72 flex-col overflow-hidden rounded-xl bg-muted/40 shadow-[inset_0_0_0_1px_var(--border)]" data-testid="agent-file-change-preview">
          {preview}
        </div>
      ) : (
        children
      )}
    </div>
  );
};

type ChronicleFilter = "all" | "commands" | "files";

/**
 * The sandbox of a conversation: the chronicle (shell commands as terminal blocks and file changes, in time order),
 * the touched files as a tree by mount, and for the picked file its history with the diff of each change.
 */
export const SandboxPanel = () => {
  const { t } = useTranslate();
  const { api, conversationId, locale, describeMount, loadFullDiff, frameAttributes, host, fileSelection, renderSandboxFacts } = useAgentInspectScope();
  const query = api.useSandboxQuery({ conversationId });
  const chronicle = useMemo(() => (query.data ? mapAgentInspectSandboxChronicle(query.data) : null), [query.data]);
  const [filter, setFilter] = useState<ChronicleFilter>("all");
  // The URL names the file by its path; the mount is remembered here, for a path that lies in two mounts.
  const [selectedMountKey, setSelectedMountKey] = useState<string | null>(null);
  const [closedPaths, setClosedPaths] = useState<ReadonlySet<string>>(new Set());
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const tree = useMemo(() => buildTouchedFilesTree(chronicle?.mounts ?? []), [chronicle]);

  if (query.isError) {
    return <StatusCallout tone="destructive" title={t("The sandbox could not be loaded")} description={normalizeDddError(query.error, t("The sandbox could not be loaded.")).message} />;
  }
  if (chronicle === null) return <Skeleton className="h-48 w-full rounded-2xl" />;
  if (chronicle.entries.length === 0 && tree.length === 0) {
    return <StatusCallout tone="info" title={t("No sandbox use")} description={t("This conversation ran no command and changed no file.")} />;
  }

  const firstFile = chronicle.mounts.find((mount) => mount.files.length > 0);
  const mountsOfPath = fileSelection.filePath === null ? [] : chronicle.mounts.filter((mount) => mount.files.some((file) => file.path === fileSelection.filePath));
  const mountOfPath = mountsOfPath.find((mount) => touchedMountKeyOf(mount) === selectedMountKey) ?? mountsOfPath[0];
  const shownFileKey =
    mountOfPath && fileSelection.filePath !== null
      ? touchedFileKeyOf(touchedMountKeyOf(mountOfPath), fileSelection.filePath)
      : firstFile
        ? touchedFileKeyOf(touchedMountKeyOf(firstFile), firstFile.files[0].path)
        : null;
  const selected = findTouchedFile(chronicle.mounts, shownFileKey);
  const selectFile = (mountKey: string, path: string, fileChangeId: number | null = null) => {
    setSelectedMountKey(mountKey);
    fileSelection.select(path, fileChangeId);
  };
  const history = selected?.file.history ?? [];
  const pickedChangeIndex = fileSelection.fileChangeId === null ? -1 : history.findIndex((fileChange) => fileChange.id === fileSelection.fileChangeId);
  // The newest change of the file unless the link names another.
  const shownChangeIndex = pickedChangeIndex >= 0 ? pickedChangeIndex : history.length - 1;
  const shownChange = history[shownChangeIndex];
  const entries = chronicle.entries.filter((entry) => filter === "all" || (filter === "commands" ? entry.kind === "COMMAND" : entry.kind === "FILE_CHANGE"));
  const timeOf = (entry: AgentInspectSandboxEntry): string => {
    const moment = readTraceMoment(entry.at);
    return moment === null ? "" : new Intl.DateTimeFormat(locale, { timeStyle: "medium" }).format(moment);
  };
  const selectFileOf = (fileChange: AgentInspectFileChange) =>
    selectFile(touchedMountKeyOf({ mountKind: fileChange.mountKind, mountName: fileChange.mountName, driveSpaceId: fileChange.driveSpaceId }), fileChange.path, fileChange.id);
  const toggleDirectory = (path: string) =>
    setClosedPaths((current) => {
      const next = new Set(current);
      if (!next.delete(path)) next.add(path);
      return next;
    });

  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]" data-testid="agent-sandbox-panel">
      <Card className="gap-0 self-start py-0">
        <CardContent className="flex flex-col gap-3 px-5 py-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 className="text-sm font-bold">{t("Chronicle")}</h3>
              <p className="text-xs text-muted-foreground">
                {t("{count, plural, one {# command} other {# commands}}", { count: chronicle.commandCount })} ·{" "}
                {t("{count, plural, one {# file change} other {# file changes}}", { count: chronicle.fileChangeCount })} ·{" "}
                <LineCounts linesAdded={chronicle.linesAdded} linesRemoved={chronicle.linesRemoved} />
              </p>
            </div>
            <SegmentedControl
              aria-label={t("Entries of the chronicle")}
              height={32}
              value={filter}
              onValueChange={setFilter}
              options={[
                { value: "all", label: t("All", { context: "agent-sandbox-filter" }), translate: false },
                { value: "commands", label: t("Commands", { context: "agent-sandbox-filter" }), translate: false },
                { value: "files", label: t("Files", { context: "agent-sandbox-filter" }), translate: false },
              ]}
            />
          </div>
          <ol className="flex flex-col gap-2" data-testid="agent-sandbox-chronicle">
            {entries.map((entry) => (
              <li key={entry.key} className="grid grid-cols-[64px_minmax(0,1fr)] items-start gap-3" data-entry-kind={entry.kind}>
                <span className="pt-1.5 text-xs text-muted-foreground tabular-nums">{timeOf(entry)}</span>
                {entry.kind === "COMMAND" && entry.terminal ? (
                  <AgentTraceFrame frameAttributes={frameAttributes}>
                    <TerminalBlock {...entry.terminal} isRunning={readTraceStateOfStatus(entry.status) === "running"} maxLines={8} />
                  </AgentTraceFrame>
                ) : entry.fileChange ? (
                  <button
                    type="button"
                    onClick={() => selectFileOf(entry.fileChange as AgentInspectFileChange)}
                    className="flex min-w-0 items-center gap-2 rounded-lg px-2 py-1.5 text-left text-[13px] hover:bg-muted"
                  >
                    <FileChangeLetter changeType={entry.fileChange.changeType} />
                    <span className="min-w-0 truncate font-mono text-xs" title={entry.fileChange.path}>
                      {entry.fileChange.previousPath ? `${entry.fileChange.previousPath} → ` : ""}
                      {entry.fileChange.path}
                    </span>
                    <MountTag mountKind={entry.fileChange.mountKind} mountName={entry.fileChange.mountName} driveSpaceId={entry.fileChange.driveSpaceId} />
                    <span className="ml-auto flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                      <LineCounts linesAdded={entry.fileChange.linesAdded} linesRemoved={entry.fileChange.linesRemoved} />
                      {entry.fileChange.sizeAfter !== null ? <span className="tabular-nums">{format.bytes(entry.fileChange.sizeAfter)}</span> : null}
                    </span>
                  </button>
                ) : (
                  <span className="pt-1.5 text-xs text-muted-foreground">{entry.toolName ?? "—"}</span>
                )}
              </li>
            ))}
          </ol>
        </CardContent>
      </Card>

      <div className="flex min-w-0 flex-col gap-4">
        {renderSandboxFacts?.() ?? null}
        <Card className="gap-0 py-0">
          <CardContent className="flex flex-col gap-2 px-4 py-3.5">
            <h3 className="text-sm font-bold">{t("Touched files")}</h3>
            {tree.length === 0 ? <p className="text-sm text-muted-foreground">{t("No file was changed.")}</p> : null}
            <div className="flex flex-col gap-2" role="tree" aria-label={t("Touched files")} data-testid="agent-sandbox-tree">
              {tree.map((mountGroup) => (
                <div key={mountGroup.key} role="group" className="flex flex-col">
                  <div className="flex items-center gap-2 py-1 text-[13px]">
                    <HardDrive className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
                    <MountTag mountKind={mountGroup.mountKind} mountName={mountGroup.mountName} driveSpaceId={mountGroup.driveSpaceId} />
                    <span className="ml-auto text-xs text-muted-foreground">
                      {t("{count, plural, one {# file} other {# files}}", { count: mountGroup.fileCount })}
                    </span>
                  </div>
                  {flattenTouchedFilesNodes(mountGroup.nodes, closedPaths).map((row) => {
                    const indent = { paddingLeft: `${8 + row.depth * 16}px` };
                    if (row.node.type === "directory") {
                      const isClosed = closedPaths.has(row.node.path);
                      const directoryPath = row.node.path;
                      return (
                        <button
                          type="button"
                          key={row.key}
                          role="treeitem"
                          aria-expanded={!isClosed}
                          onClick={() => toggleDirectory(directoryPath)}
                          className="flex h-7 items-center gap-1.5 rounded-md pr-2 text-left text-[13px] hover:bg-muted"
                          style={indent}
                        >
                          {isClosed ? <ChevronRight className="size-3.5 text-muted-foreground" aria-hidden /> : <ChevronDown className="size-3.5 text-muted-foreground" aria-hidden />}
                          <Folder className="size-3.5 text-muted-foreground" aria-hidden />
                          <span className="truncate font-semibold">{row.node.name}</span>
                        </button>
                      );
                    }
                    const fileKey = touchedFileKeyOf(mountGroup.key, row.node.path);
                    const isDeleted = row.node.file.lastChangeType === "DELETED";
                    return (
                      <button
                        type="button"
                        key={row.key}
                        role="treeitem"
                        aria-selected={fileKey === shownFileKey}
                        onClick={() => selectFile(mountGroup.key, row.node.path)}
                        className={cn("flex h-7 items-center gap-1.5 rounded-md pr-2 text-left text-[13px] hover:bg-muted", fileKey === shownFileKey && "bg-muted font-semibold")}
                        style={{ paddingLeft: `${8 + row.depth * 16 + 20}px` }}
                        data-testid="agent-sandbox-tree-file"
                      >
                        <File className="size-3.5 shrink-0 text-muted-foreground" aria-hidden />
                        <span className={cn("truncate", isDeleted && "text-muted-foreground line-through")}>{row.node.name}</span>
                        <span className="ml-auto flex shrink-0 items-center gap-2 text-xs font-normal text-muted-foreground">
                          {row.node.file.changeCount > 1 ? <span>×{row.node.file.changeCount}</span> : null}
                          <FileChangeLetter changeType={row.node.file.lastChangeType} />
                        </span>
                      </button>
                    );
                  })}
                </div>
              ))}
            </div>
          </CardContent>
        </Card>

        {selected !== null ? (
          <Card className="gap-0 py-0" data-testid="agent-sandbox-file-history">
            <CardContent className="flex flex-col gap-3 px-4 py-3.5">
              <div>
                <h3 className="truncate font-mono text-[13px] font-bold" title={selected.file.path}>
                  {selected.file.path}
                </h3>
                <p className="text-xs text-muted-foreground">
                  {t("{count, plural, one {# change} other {# changes}}", { count: selected.file.changeCount })} ·{" "}
                  <LineCounts linesAdded={selected.file.linesAdded} linesRemoved={selected.file.linesRemoved} />
                </p>
              </div>
              <ol className="flex flex-col gap-0.5 text-xs" data-testid="agent-sandbox-file-changes">
                {history.map((fileChange, position) => {
                  const changedAt = readTraceMoment(fileChange.changedAt);
                  const isShown = position === shownChangeIndex;
                  return (
                    <li key={fileChange.id ?? position}>
                      <button
                        type="button"
                        aria-pressed={isShown}
                        data-selected={isShown ? "true" : undefined}
                        onClick={() => fileSelection.select(selected.file.path, fileChange.id)}
                        className={cn("flex w-full flex-wrap items-center gap-x-2 gap-y-0.5 rounded-md px-1.5 py-1 text-left hover:bg-muted", isShown && "bg-muted font-semibold")}
                      >
                        <FileChangeLetter changeType={fileChange.changeType} />
                        {changedAt !== null ? <span className="tabular-nums">{new Intl.DateTimeFormat(locale, { timeStyle: "medium" }).format(changedAt)}</span> : null}
                        {fileChange.toolName ? <span className="font-mono font-normal text-muted-foreground">{fileChange.toolName}</span> : null}
                        <LineCounts linesAdded={fileChange.linesAdded} linesRemoved={fileChange.linesRemoved} />
                        {fileChange.sizeAfter !== null ? <span className="font-normal text-muted-foreground tabular-nums">{format.bytes(fileChange.sizeAfter)}</span> : null}
                        {formatShortSha256(fileChange.sha256After) ? (
                          <span className="font-mono font-normal text-muted-foreground">sha256 {formatShortSha256(fileChange.sha256After)}</span>
                        ) : null}
                      </button>
                    </li>
                  );
                })}
              </ol>
              {shownChange ? (
                <FileChangeViewer key={`${shownFileKey}:${shownChange.id ?? shownChangeIndex}`} fileChange={shownChange}>
                  <AgentTraceFrame frameAttributes={frameAttributes}>
                    <FileEditBlock fileChange={shownChange} describeMount={describeMount} onLoadFullDiff={loadFullDiff} onOpenInViewer={host.openFileInViewer} isNarrow />
                  </AgentTraceFrame>
                </FileChangeViewer>
              ) : null}
            </CardContent>
          </Card>
        ) : null}
      </div>
    </div>
  );
};

/**
 * Every file change of the conversation as a table (path, mount, operation, lines, size, tool, time); a row opens the
 * change's diff below the table.
 */
export const FilesPanel = () => {
  const { t } = useTranslate();
  const { api, conversationId, locale, describeMount, loadFullDiff, frameAttributes, host, fileSelection } = useAgentInspectScope();
  const query = api.useFileChangesQuery({ conversationId });
  const fileChanges = useMemo(() => (query.data ? mapAgentInspectFileChanges(query.data) : null), [query.data]);
  const format = useMemo(() => createTraceFormat(locale), [locale]);

  if (query.isError) {
    return <StatusCallout tone="destructive" title={t("The file changes could not be loaded")} description={normalizeDddError(query.error, t("The file changes could not be loaded.")).message} />;
  }
  if (fileChanges === null) return <Skeleton className="h-48 w-full rounded-2xl" />;
  if (fileChanges.length === 0) return <StatusCallout tone="info" title={t("No file changes")} description={t("This conversation changed no file.")} />;

  // The change the link names; else the newest change of the file it names; else the first row.
  const changeOfLink = fileSelection.fileChangeId === null ? -1 : fileChanges.findIndex((fileChange) => fileChange.id === fileSelection.fileChangeId);
  const fileOfLink = fileSelection.filePath === null ? -1 : fileChanges.map((fileChange) => fileChange.path).lastIndexOf(fileSelection.filePath);
  const selectedIndex = changeOfLink >= 0 ? changeOfLink : fileOfLink >= 0 ? fileOfLink : 0;
  const selectedFileChange = fileChanges[selectedIndex];
  return (
    <div className="flex flex-col gap-4" data-testid="agent-files-panel">
      <Card className="gap-0 py-1">
        <CardContent className="px-2">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("Path", { context: "agent-file-change-column" })}</TableHead>
                <TableHead>{t("Mount", { context: "agent-file-change-column" })}</TableHead>
                <TableHead>{t("Operation", { context: "agent-file-change-column" })}</TableHead>
                <TableHead className="text-right">{t("Lines", { context: "agent-file-change-column" })}</TableHead>
                <TableHead className="text-right">{t("Size", { context: "agent-file-change-column" })}</TableHead>
                <TableHead>{t("Tool", { context: "agent-file-change-column" })}</TableHead>
                <TableHead className="text-right">{t("Time", { context: "agent-file-change-column" })}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {fileChanges.map((fileChange, index) => {
                const changedAt = readTraceMoment(fileChange.changedAt);
                const isSelected = fileChange === selectedFileChange;
                return (
                  <TableRow
                    key={fileChange.id ?? index}
                    data-state={isSelected ? "selected" : undefined}
                    className="cursor-pointer"
                    onClick={() => fileSelection.select(fileChange.path, fileChange.id)}
                    data-testid="agent-files-row"
                  >
                    <TableCell className="max-w-0 w-[40%]">
                      <button type="button" className="block w-full truncate text-left font-mono text-xs" title={fileChange.path} aria-pressed={isSelected}>
                        {fileChange.previousPath ? <span className="text-muted-foreground">{fileChange.previousPath} → </span> : null}
                        {fileChange.path}
                      </button>
                    </TableCell>
                    <TableCell>
                      <MountTag mountKind={fileChange.mountKind} mountName={fileChange.mountName} driveSpaceId={fileChange.driveSpaceId} />
                    </TableCell>
                    <TableCell>
                      <span className="inline-flex items-center gap-1.5 text-[13px]">
                        <FileChangeLetter changeType={fileChange.changeType} />
                        {fileChange.changeType && Object.hasOwn(CHANGE_LABELS, fileChange.changeType) ? t(CHANGE_LABELS[fileChange.changeType], { context: CHANGE_CONTEXT }) : null}
                      </span>
                    </TableCell>
                    <TableCell className="text-right text-[13px]">
                      {fileChange.linesAdded === null && fileChange.linesRemoved === null ? <EmptyValue /> : <LineCounts linesAdded={fileChange.linesAdded} linesRemoved={fileChange.linesRemoved} />}
                    </TableCell>
                    <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums">
                      {fileChange.sizeAfter !== null ? (
                        <span title={fileChange.sizeBefore !== null ? `${format.bytes(fileChange.sizeBefore)} → ${format.bytes(fileChange.sizeAfter)}` : undefined}>{format.bytes(fileChange.sizeAfter)}</span>
                      ) : (
                        <EmptyValue />
                      )}
                    </TableCell>
                    <TableCell className="font-mono text-xs text-muted-foreground">{fileChange.toolName ?? "—"}</TableCell>
                    <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums">
                      {changedAt !== null ? new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "medium" }).format(changedAt) : <EmptyValue />}
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
      {selectedFileChange ? (
        <Card className="gap-0 py-0" data-testid="agent-files-diff">
          <CardContent className="flex flex-col gap-2 px-4 py-3.5">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="text-sm font-bold">{t("Change")}</h3>
              {selectedFileChange.isBinary ? <Tag size="sm">{t("binary file")}</Tag> : null}
            </div>
            <FileChangeViewer key={selectedFileChange.id ?? selectedIndex} fileChange={selectedFileChange}>
              <AgentTraceFrame frameAttributes={frameAttributes}>
                <FileEditBlock fileChange={selectedFileChange} describeMount={describeMount} onLoadFullDiff={loadFullDiff} onOpenInViewer={host.openFileInViewer} />
              </AgentTraceFrame>
            </FileChangeViewer>
          </CardContent>
        </Card>
      ) : null}
    </div>
  );
};
