import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, Sheet, SheetContent, SheetDescription, SheetTitle, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { useIsNarrowScreen } from "./use-narrow-screen";
import { CheckCheck, ChevronRight, ExternalLink, Eye, FileX2, FolderTree, Globe, Layers, List, Lock, X } from "lucide-react";
import { type ReactNode, useMemo, useState } from "react";
import { FileEditBlock } from "../../chat/trace/FileEditBlock";
import { readTraceMoment } from "../../chat/trace/trace-format";
import { mapAgentInspectWorkspace } from "./agent-inspect-mappers";
import type { AgentInspectFileState, AgentInspectMissingFile, AgentInspectTrace, AgentInspectWorkspaceFile } from "./agent-inspect-types";
import { useAgentInspectScope } from "./inspect-scope";
import { useWorkspaceFilesRead } from "./optional-reads";
import { composeOutcomeSentence, describeOutcomeIssue, formatByteSize, wordsOfOutcomeKey } from "./outcome-words";
import type { ConversationToolCallOutcome } from "../../contract/conversation-trace";
import { RoundFilter } from "./RoundFilter";
import { useOutcomeWords } from "./StepOutcomeParts";
import { fileNameOf, isHeldFile, WorkspaceFileTile } from "./WorkspaceFileTile";

export const AGENT_FILE_STATE_CONTEXT = "agent-file-state";

/** The drive's states of a file as badges (`AgentConversationFileState`). */
export const AGENT_FILE_STATE: Readonly<Record<AgentInspectFileState, { label: string; tone: "success" | "warning" | "danger" | "neutral" }>> = {
  RELEASED: { label: m("released", { context: "agent-file-state" }), tone: "success" },
  PENDING_SCAN: { label: m("in the scan", { context: "agent-file-state" }), tone: "warning" },
  BLOCKED: { label: m("blocked", { context: "agent-file-state" }), tone: "danger" },
  QUARANTINED: { label: m("quarantined", { context: "agent-file-state" }), tone: "danger" },
  MISSING: { label: m("gone", { context: "agent-file-state" }), tone: "neutral" },
};

/** The page size of the tab; the server answers at most 500. */
export const WORKSPACE_PAGE_SIZE = 200;

/** The filters of the tab beside the round: what kind of file, which state, posted or shown. */
type WorkspaceKindFilter = "all" | "downloaded" | "changed" | "pendingScan" | "blocked" | "posted" | "shown";

const KIND_FILTERS: readonly { id: WorkspaceKindFilter; label: string }[] = [
  { id: "all", label: m("All", { context: "agent-workspace-filter" }) },
  { id: "downloaded", label: m("Downloaded", { context: "agent-workspace-filter" }) },
  { id: "changed", label: m("Written by tools", { context: "agent-workspace-filter" }) },
  { id: "pendingScan", label: m("In the scan", { context: "agent-workspace-filter" }) },
  { id: "blocked", label: m("Blocked", { context: "agent-workspace-filter" }) },
  { id: "posted", label: m("Posted", { context: "agent-workspace-filter" }) },
  { id: "shown", label: m("Shown", { context: "agent-workspace-filter" }) },
];

const filterArgOf = (filter: WorkspaceKindFilter): { changeTypes?: string[]; states?: string[]; onlyPosted?: boolean; onlyShown?: boolean } => {
  switch (filter) {
    case "downloaded":
      return { changeTypes: ["DOWNLOADED"] };
    case "changed":
      return { changeTypes: ["ADDED", "MODIFIED", "DELETED", "RENAMED"] };
    case "pendingScan":
      return { states: ["PENDING_SCAN"] };
    case "blocked":
      return { states: ["BLOCKED", "QUARANTINED"] };
    case "posted":
      return { onlyPosted: true };
    case "shown":
      return { onlyShown: true };
    default:
      return {};
  }
};

type WorkspaceGrouping = "step" | "folder";

/** The key and the head of a file's group. */
interface FileGroup {
  key: string;
  files: AgentInspectWorkspaceFile[];
  turnNumber: number | null;
  stepId: string | null;
  backgroundJobId: number | null;
  folder: string | null;
  toolName: string | null;
}

/** The files in groups by step and job (the order of the page), or by folder (sorted by folder). */
export const groupWorkspaceFiles = (files: readonly AgentInspectWorkspaceFile[], grouping: WorkspaceGrouping): FileGroup[] => {
  const groups = new Map<string, FileGroup>();
  for (const file of files) {
    const backgroundJobId = file.file.agentBackgroundJobId ?? null;
    const key = grouping === "folder" ? `folder:${file.folder ?? ""}` : backgroundJobId !== null ? `job:${backgroundJobId}` : `step:${file.stepId ?? "none"}`;
    const group = groups.get(key);
    if (group) group.files.push(file);
    else
      groups.set(key, {
        key,
        files: [file],
        turnNumber: file.turnNumber,
        stepId: file.stepId,
        backgroundJobId,
        folder: file.folder,
        toolName: file.file.toolName,
      });
  }
  const list = [...groups.values()];
  return grouping === "folder" ? list.sort((left, right) => (left.folder ?? "").localeCompare(right.folder ?? "")) : list;
};

/** The files of a round in groups by step and job, the rounds newest first ("All rounds" of the tab). */
export interface RoundFileGroup {
  turnNumber: number | null;
  groups: FileGroup[];
  fileCount: number;
}

/** The groups of the page by their round, newest round first; a group without a round comes last. */
export const groupFileGroupsByRound = (groups: readonly FileGroup[]): RoundFileGroup[] => {
  const rounds = new Map<number | null, RoundFileGroup>();
  for (const group of groups) {
    const round = rounds.get(group.turnNumber);
    if (round) {
      round.groups.push(group);
      round.fileCount += group.files.length;
    } else rounds.set(group.turnNumber, { turnNumber: group.turnNumber, groups: [group], fileCount: group.files.length });
  }
  return [...rounds.values()].sort((left, right) => (right.turnNumber ?? -1) - (left.turnNumber ?? -1));
};

/** A group from this many files on shows its files as tiles (a page's pictures), the list one click away. */
export const TILE_GRID_MIN_FILES = 9;

/** The tiles a group shows before "+n". */
const TILE_GRID_MAX_TILES = 15;

/**
 * The files of a big group as tiles: the released ones first (with their preview), then those in the scan (hatched,
 * no preview until the scan releases them), "+n" for the rest; a tile picks its file.
 */
const GroupTileGrid = ({ files, selectedKey, keyOf, onSelect }: { files: AgentInspectWorkspaceFile[]; selectedKey: string | null; keyOf: (file: AgentInspectWorkspaceFile) => string; onSelect: (key: string) => void }) => {
  const { t } = useTranslate();
  const freeFiles = files.filter((file) => !isHeldFile(file));
  const heldFiles = files.filter(isHeldFile);
  const ordered = [...freeFiles, ...heldFiles];
  const shown = ordered.slice(0, TILE_GRID_MAX_TILES);
  const restCount = ordered.length - shown.length;
  return (
    <div className="flex flex-col gap-1.5 px-3 py-2.5" data-slot="agent-workspace-tile-grid">
      <p className="flex flex-wrap gap-x-3 text-[11px] text-muted-foreground">
        {freeFiles.length > 0 ? <span>{t("%count% released · with preview", { context: "agent-workspace", replacements: { count: formatUiNumber(freeFiles.length) } })}</span> : null}
        {heldFiles.length > 0 ? (
          <span>{t("%count% in the scan · no preview until the scan releases them", { context: "agent-workspace", replacements: { count: formatUiNumber(heldFiles.length) } })}</span>
        ) : null}
      </p>
      <div className="flex flex-wrap gap-1.5">
        {shown.map((file) => (
          <button
            key={keyOf(file)}
            type="button"
            className="rounded-lg focus-visible:outline-2 focus-visible:outline-ring"
            onClick={() => onSelect(keyOf(file))}
            title={fileNameOf(file.file.path)}
            aria-label={fileNameOf(file.file.path)}
            aria-pressed={keyOf(file) === selectedKey}
            data-testid="agent-workspace-file-tile"
          >
            <WorkspaceFileTile file={file} pixelSize={48} isSelected={keyOf(file) === selectedKey} />
          </button>
        ))}
        {restCount > 0 ? (
          <span className="flex size-12 items-center justify-center rounded-lg bg-muted text-xs font-semibold text-muted-foreground tabular-nums">+{formatUiNumber(restCount)}</span>
        ) : null}
      </div>
    </div>
  );
};

/** The source of a downloaded file as host and path (never the query; the server cut it already). */
const sourceLabelOf = (sourceUrl: string): string => sourceUrl.replace(/^https?:\/\//, "").replace(/\/$/, "");

const FileRow = ({ file, isSelected, onSelect }: { file: AgentInspectWorkspaceFile; isSelected: boolean; onSelect: () => void }) => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const size = file.file.sizeAfter ?? file.file.sizeBefore ?? null;
  return (
    <li>
      <button
        type="button"
        onClick={onSelect}
        className={cn("flex w-full min-w-0 items-center gap-3 px-3 py-2 text-left hover:bg-muted/60", isSelected && "bg-muted")}
        aria-pressed={isSelected}
        data-testid="agent-workspace-file"
        data-state={file.state ?? "NONE"}
      >
        <WorkspaceFileTile file={file} isSelected={isSelected} />
        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
          <span className="flex min-w-0 items-center gap-1.5">
            <span className="truncate text-sm font-semibold" title={file.file.path}>
              {fileNameOf(file.file.path)}
            </span>
            {file.file.fileRole ? <Tag size="sm">{file.file.fileRole}</Tag> : null}
          </span>
          <span className="flex min-w-0 flex-wrap items-center gap-x-2 text-[11px] text-muted-foreground">
            {size !== null ? <span className="tabular-nums">{formatByteSize(size, locale)}</span> : null}
            {file.file.sourceUrl ? (
              <span className="inline-flex min-w-0 items-center gap-0.5 truncate" title={file.file.sourceUrl}>
                <Globe aria-hidden className="size-3 shrink-0" />
                <span className="truncate">{sourceLabelOf(file.file.sourceUrl)}</span>
              </span>
            ) : null}
            {!file.isVisibleToReader ? (
              <span className="inline-flex items-center gap-0.5">
                <Lock aria-hidden className="size-3" />
                {t("no preview", { context: "agent-workspace" })}
              </span>
            ) : null}
          </span>
        </span>
        <span className="flex shrink-0 flex-col items-end gap-1">
          {file.state !== null ? (
            <StatusBadge tone={AGENT_FILE_STATE[file.state].tone} label={t(AGENT_FILE_STATE[file.state].label, { context: AGENT_FILE_STATE_CONTEXT })} />
          ) : null}
          <span className="flex items-center gap-1 text-[11px] text-muted-foreground">
            {file.isPosted ? (
              <span className="inline-flex items-center gap-0.5 font-semibold text-success" data-testid="agent-workspace-file-posted">
                <CheckCheck aria-hidden className="size-3" />
                {t("posted", { context: "agent-workspace" })}
              </span>
            ) : null}
            {file.isShown ? (
              <span className="inline-flex items-center gap-0.5">
                <Eye aria-hidden className="size-3" />
                {t("shown", { context: "agent-workspace" })}
              </span>
            ) : null}
          </span>
        </span>
      </button>
    </li>
  );
};

/** The head of a group: the round, the step or job, the tool in words, or the folder; its file count. */
const GroupHead = ({
  group,
  grouping,
  stepOutcomes,
  showsRound = true,
  viewToggle = null,
}: {
  group: FileGroup;
  grouping: WorkspaceGrouping;
  stepOutcomes: ReadonlyMap<string, ConversationToolCallOutcome> | null;
  /** False inside a round's group: the round stands in its head. */
  showsRound?: boolean;
  viewToggle?: ReactNode;
}) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { openStepDetail } = useAgentInspectScope();
  // the sentence of the step as the trace words it ("Seite example.com gespeichert · 12 Dateien"), else the tool in words
  const stepOutcome = group.stepId !== null ? (stepOutcomes?.get(group.stepId) ?? null) : null;
  const headline = stepOutcome !== null ? composeOutcomeSentence(stepOutcome, words.translate, words.formatNumber) : group.toolName ? wordsOfOutcomeKey(group.toolName) : null;
  const parts: ReactNode[] = [];
  if (grouping === "folder") {
    parts.push(
      <span key="folder" className="truncate font-mono" title={group.folder ?? undefined}>
        {group.folder ?? t("without a folder", { context: "agent-workspace" })}
      </span>,
    );
  } else {
    if (showsRound && group.turnNumber !== null) parts.push(<span key="round">{t("Round %number%", { context: "agent-round", replacements: { number: group.turnNumber } })}</span>);
    if (headline !== null) {
      parts.push(
        <span key="tool" className="min-w-0 font-semibold text-foreground" data-testid="agent-workspace-group-headline">
          {headline}
        </span>,
      );
    }
    if (group.backgroundJobId !== null) {
      parts.push(
        <span key="job" className="rounded-full bg-info/15 px-1.5 py-px font-semibold text-info">
          {t("Job #%number%", { context: "agent-step-outcome", replacements: { number: group.backgroundJobId } })}
        </span>,
      );
    }
  }
  return (
    <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5 border-b bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground" data-slot="agent-workspace-group">
      {parts}
      <span className="tabular-nums">· {t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: group.files.length })}</span>
      <span className="ml-auto flex items-center gap-3">
        {viewToggle}
        {grouping === "step" && group.stepId ? (
          <button type="button" className="font-semibold text-brand-emphasis hover:underline" onClick={() => openStepDetail(group.stepId as string)}>
            {t("To the step", { context: "agent-workspace" })}
          </button>
        ) : null}
      </span>
    </div>
  );
};

/**
 * The head of a round's group at "All rounds": the round, when it started and what it was asked, its files and their
 * states; a click folds the round.
 */
const RoundGroupHead = ({ round, facts, isFolded, onToggle }: { round: RoundFileGroup; facts: WorkspaceRoundFacts | null; isFolded: boolean; onToggle: (() => void) | null }) => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const files = round.groups.flatMap((group) => group.files);
  const releasedCount = files.filter((file) => file.state === "RELEASED").length;
  const pendingScanCount = files.filter((file) => file.state === "PENDING_SCAN").length;
  const postedCount = files.filter((file) => file.isPosted).length;
  const startedAt = facts?.startedAt ? readTraceMoment(facts.startedAt) : null;
  const content = (
    <>
      {onToggle !== null ? <ChevronRight aria-hidden className={cn("size-4 shrink-0 text-muted-foreground transition-transform", !isFolded && "rotate-90")} /> : null}
      <span className="font-bold text-foreground">
        {round.turnNumber !== null ? t("Round %number%", { context: "agent-round", replacements: { number: round.turnNumber } }) : t("Without a round", { context: "agent-workspace" })}
      </span>
      {startedAt !== null ? <span className="tabular-nums">{new Intl.DateTimeFormat(locale, { timeStyle: "short" }).format(startedAt)}</span> : null}
      {facts?.requestExcerpt ? <span className="hidden min-w-0 flex-1 truncate italic md:inline">„{facts.requestExcerpt}“</span> : <span className="flex-1" />}
      <span className="font-semibold text-foreground tabular-nums">{t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: round.fileCount })}</span>
      {releasedCount > 0 ? <span className="tabular-nums">{t("%count% released", { context: "agent-workspace", replacements: { count: formatUiNumber(releasedCount) } })}</span> : null}
      {pendingScanCount > 0 ? (
        <span className="rounded-full bg-warning/15 px-1.5 py-px font-semibold text-foreground tabular-nums">
          {t("%count% in the scan", { context: "agent-notable-issue", replacements: { count: formatUiNumber(pendingScanCount) } })}
        </span>
      ) : null}
      {postedCount > 0 ? <span className="tabular-nums">{t("%count% posted", { context: "agent-workspace", replacements: { count: formatUiNumber(postedCount) } })}</span> : null}
    </>
  );
  const className = "flex w-full min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1 border-b px-3 py-2 text-left text-xs text-muted-foreground";
  return onToggle === null ? (
    <div className={className} data-slot="agent-workspace-round-head">
      {content}
    </div>
  ) : (
    <button type="button" className={cn(className, "hover:bg-muted/60")} aria-expanded={!isFolded} onClick={onToggle} data-slot="agent-workspace-round-head">
      {content}
    </button>
  );
};

/** The detail of the picked file: its facts, its preview (released and visible only), its diff, the drive link. */
export const SelectedFile = ({ file, onClose }: { file: AgentInspectWorkspaceFile; onClose: () => void }) => {
  const { t } = useTranslate();
  const { locale, renderFilePreview, buildDriveFileHref, describeMount, loadFullDiff, linkComponent: Link, openStepDetail } = useAgentInspectScope();
  const size = file.file.sizeAfter ?? file.file.sizeBefore ?? null;
  const isReleased = file.state === "RELEASED" && file.isVisibleToReader;
  const driveHref = file.isVisibleToReader
    ? (buildDriveFileHref?.({ driveNodeId: file.file.driveNodeId, driveSpaceId: file.file.driveSpaceId, mountName: file.file.mountName, path: file.file.path }) ?? null)
    : null;
  const hasDiff = file.origin === "FILE_CHANGE" && file.file.diffState !== null && file.file.diffState !== "NONE" && file.file.changeType !== "DOWNLOADED";
  const facts: [string, ReactNode][] = [
    [t("Path", { context: "agent-workspace" }), <span key="path" className="font-mono text-xs break-all">{file.file.path}</span>],
    [t("Size", { context: "agent-workspace" }), size !== null ? formatByteSize(size, locale) : null],
    [t("Type", { context: "agent-workspace" }), file.file.contentType],
    [t("Role", { context: "agent-workspace" }), file.file.fileRole],
    [t("Source", { context: "agent-workspace" }), file.file.sourceUrl ? sourceLabelOf(file.file.sourceUrl) : null],
    [t("Round", { context: "agent-round-filter" }), file.turnNumber !== null ? String(file.turnNumber) : null],
    [
      t("Background job", { context: "agent-background-jobs" }),
      file.file.agentBackgroundJobId != null ? t("Job #%number%", { context: "agent-step-outcome", replacements: { number: file.file.agentBackgroundJobId } }) : null,
    ],
  ];
  return (
    <Card className="gap-0 py-0" data-testid="agent-workspace-selected-file">
      <CardContent className="flex flex-col gap-3 px-4 py-3">
        <div className="flex items-start gap-2">
          <div className="flex min-w-0 flex-1 flex-col">
            <span className="truncate text-sm font-bold" title={file.file.path}>
              {fileNameOf(file.file.path)}
            </span>
            <span className="flex flex-wrap items-center gap-1.5 pt-1">
              {file.state !== null ? (
                <StatusBadge tone={AGENT_FILE_STATE[file.state].tone} label={t(AGENT_FILE_STATE[file.state].label, { context: AGENT_FILE_STATE_CONTEXT })} />
              ) : null}
              {file.isPosted ? <Tag size="sm">{t("posted", { context: "agent-workspace" })}</Tag> : null}
              {file.isShown ? <Tag size="sm">{t("shown", { context: "agent-workspace" })}</Tag> : null}
            </span>
          </div>
          <Button type="button" variant="ghost" size="icon" className="size-7" onClick={onClose} aria-label={t("Close", { context: "agent-workspace" })}>
            <X />
          </Button>
        </div>
        <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs">
          {facts
            .filter(([, value]) => value !== null && value !== undefined && value !== "")
            .map(([caption, value]) => (
              <div key={caption} className="contents">
                <dt className="text-muted-foreground">{caption}</dt>
                <dd className="min-w-0 break-words font-semibold">{value}</dd>
              </div>
            ))}
        </dl>
        {!file.isVisibleToReader ? (
          <p className="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground" data-testid="agent-workspace-no-rights">
            {t("You see the name, the source and the scan state. Preview and download need your own rights in the file storage.", { context: "agent-workspace" })}
            {file.refusalReason ? <span className="block pt-0.5 font-mono text-[10.5px]">{file.refusalReason}</span> : null}
          </p>
        ) : null}
        {/* the scan state is everyone's to see, with or without rights in the file storage */}
        {file.state === "PENDING_SCAN" ? (
          <p className="rounded-lg bg-warning/10 px-3 py-2 text-xs">{t("The malware scan still checks this file. Until then nobody can open it, the agent neither.", { context: "agent-workspace" })}</p>
        ) : file.state === "BLOCKED" || file.state === "QUARANTINED" ? (
          <p className="rounded-lg bg-destructive/10 px-3 py-2 text-xs">{t("The file storage released no content of this file.", { context: "agent-workspace" })}</p>
        ) : null}
        {isReleased && renderFilePreview ? <div className="min-w-0 overflow-hidden rounded-lg">{renderFilePreview(file.file)}</div> : null}
        {hasDiff ? <FileEditBlock fileChange={file.file} describeMount={describeMount} onLoadFullDiff={loadFullDiff} linkComponent={Link} /> : null}
        <div className="flex flex-wrap items-center gap-2">
          {driveHref !== null ? (
            <Link href={driveHref} className="inline-flex items-center gap-1 text-xs font-semibold text-brand-emphasis hover:underline" data-testid="agent-workspace-drive-link">
              <ExternalLink aria-hidden className="size-3.5" />
              {t("Open in the file storage", { context: "agent-workspace" })}
            </Link>
          ) : null}
          {file.stepId ? (
            <button type="button" className="text-xs font-semibold text-brand-emphasis hover:underline" onClick={() => openStepDetail(file.stepId as string)}>
              {t("To the step", { context: "agent-workspace" })}
            </button>
          ) : null}
        </div>
      </CardContent>
    </Card>
  );
};

export const MissingFiles = ({ missingFiles }: { missingFiles: readonly AgentInspectMissingFile[] }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { openStepDetail } = useAgentInspectScope();
  if (missingFiles.length === 0) return null;
  return (
    <Card className="gap-0 py-0" data-testid="agent-workspace-missing">
      <CardContent className="flex flex-col gap-1.5 px-4 py-3">
        <p className="text-xs font-semibold text-muted-foreground uppercase">{t("Looked for, not stored", { context: "agent-workspace" })}</p>
        <ul className="flex flex-col gap-1 text-sm">
          {missingFiles.map((missingFile, position) => (
            <li key={`${missingFile.stepId ?? "none"}-${position}`} className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
              <FileX2 aria-hidden className="size-4 shrink-0 text-warning" />
              <span className="font-semibold">{describeOutcomeIssue(missingFile, words.translate)}</span>
              {missingFile.targetLabel ? <span className="text-xs text-muted-foreground">{missingFile.targetLabel}</span> : null}
              <span className="font-mono text-[10.5px] text-muted-foreground">{missingFile.reasonCode}</span>
              {missingFile.stepId ? (
                <button type="button" className="ml-auto text-xs font-semibold text-brand-emphasis hover:underline" onClick={() => openStepDetail(missingFile.stepId as string)}>
                  {missingFile.turnNumber !== null
                    ? t("Round %number%, to the step", { context: "agent-workspace", replacements: { number: missingFile.turnNumber } })
                    : t("To the step", { context: "agent-workspace" })}
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      </CardContent>
    </Card>
  );
};

/** The outcomes of a trace's steps by step id; empty without a trace. */
export const buildStepOutcomeMap = (trace: Pick<AgentInspectTrace, "turns"> | null): ReadonlyMap<string, ConversationToolCallOutcome> => {
  const outcomes = new Map<string, ConversationToolCallOutcome>();
  for (const turn of trace?.turns ?? []) {
    for (const step of turn.steps) {
      if (step.stepId && step.outcome) outcomes.set(step.stepId, step.outcome);
    }
  }
  return outcomes;
};

/** When each round of a trace started and what it was asked, by round; empty without a trace. */
export const buildRoundFactsMap = (trace: Pick<AgentInspectTrace, "turns"> | null): ReadonlyMap<number, WorkspaceRoundFacts> => {
  const facts = new Map<number, WorkspaceRoundFacts>();
  for (const turn of trace?.turns ?? []) {
    const request = turn.initiatorMessage?.text ?? turn.initiatorTextExcerpt ?? null;
    facts.set(turn.turnNumber, { startedAt: turn.startedAt ?? null, requestExcerpt: request === null ? null : request.replace(/\s+/g, " ").slice(0, 160) });
  }
  return facts;
};

export interface WorkspacePanelProps {
  /** The round of the filter; null for every round. */
  turnNumber: number | null;
  /** Only the files of one step (a step's "Show 2 files"); null for every step. */
  stepId: string | null;
  /** Only the files of one job; null for every job. */
  backgroundJobId: number | null;
  onFilterChange: (filter: { turnNumber?: number | null; stepId?: string | null; backgroundJobId?: number | null }) => void;
  /** The tab without the workspace read: the recorded file changes. */
  fallback: ReactNode;
  /** The outcomes of the steps the view knows (the loaded trace), by step id: the group heads word their step with it. */
  stepOutcomes?: ReadonlyMap<string, ConversationToolCallOutcome> | null;
  /** When each round started and what it was asked (the loaded trace), by round: the heads of the round groups. */
  roundFacts?: ReadonlyMap<number, WorkspaceRoundFacts> | null;
}

/** What the head of a round's group names beside its files. */
export interface WorkspaceRoundFacts {
  startedAt: string | null;
  requestExcerpt: string | null;
}

/**
 * "Workspace": every file of the conversation, downloads included — a round filter, filters by kind,
 * state and mark, groups by step and job or by folder, a tile per file (a hatched tile while the file waits for its
 * scan or is blocked: the drive releases no bytes before), its size, role, source and state, the marks "shown" and
 * "posted", the files a call looked for and did not store, and the picked file with its preview, its diff and the link
 * into the host's file storage. Everyone who may see the conversation sees names and sources; state, preview and the
 * link need the reader's own drive rights. A host without the workspace read gets `fallback`.
 */
export const WorkspacePanel = ({ turnNumber, stepId, backgroundJobId, onFilterChange, fallback, stepOutcomes = null, roundFacts = null }: WorkspacePanelProps) => {
  const { t } = useTranslate();
  const { api, conversationId, locale } = useAgentInspectScope();
  const [kindFilter, setKindFilter] = useState<WorkspaceKindFilter>("all");
  const [grouping, setGrouping] = useState<WorkspaceGrouping>("step");
  const [offset, setOffset] = useState(0);
  const [selectedKey, setSelectedKey] = useState<string | null>(null);
  const isPhone = useIsNarrowScreen();
  const hasRead = api.useWorkspaceFilesQuery !== undefined;
  const query = useWorkspaceFilesRead(
    api,
    {
      conversationId,
      turnNumber: turnNumber ?? undefined,
      stepId: stepId ?? undefined,
      agentBackgroundJobId: backgroundJobId ?? undefined,
      limit: WORKSPACE_PAGE_SIZE,
      offset,
      ...filterArgOf(kindFilter),
    },
    { skip: !hasRead },
  );
  const workspace = useMemo(() => (query.data ? mapAgentInspectWorkspace(query.data) : null), [query.data]);
  // the page's own outcomes of its steps first, then those of the loaded trace; else the group head names the tool
  const groupStepOutcomes = useMemo(() => {
    const merged = new Map<string, ConversationToolCallOutcome>(stepOutcomes ?? []);
    for (const stepOutcome of workspace?.stepOutcomes ?? []) merged.set(stepOutcome.stepId, stepOutcome.outcome);
    return merged;
  }, [stepOutcomes, workspace]);
  const groups = useMemo(() => (workspace ? groupWorkspaceFiles(workspace.files, grouping) : []), [workspace, grouping]);
  const keyOf = (file: AgentInspectWorkspaceFile) => `${file.origin}:${file.file.id ?? file.file.path}`;
  const selectedFile = workspace?.files.find((file) => keyOf(file) === selectedKey) ?? null;
  const showsRoundGroups = turnNumber === null && stepId === null && backgroundJobId === null && grouping === "step";
  const [foldedRounds, setFoldedRounds] = useState<ReadonlySet<number>>(() => new Set());
  const toggleRound = (roundNumber: number) =>
    setFoldedRounds((current) => {
      const next = new Set(current);
      if (next.has(roundNumber)) next.delete(roundNumber);
      else next.add(roundNumber);
      return next;
    });
  const [listedGroups, setListedGroups] = useState<ReadonlySet<string>>(() => new Set());
  const toggleListedGroup = (groupKey: string) =>
    setListedGroups((current) => {
      const next = new Set(current);
      if (next.has(groupKey)) next.delete(groupKey);
      else next.add(groupKey);
      return next;
    });

  if (!hasRead) return <>{fallback}</>;
  if (query.isError) {
    return (
      <StatusCallout
        tone="destructive"
        title={t("The files could not be loaded", { context: "agent-workspace" })}
        description={normalizeDddError(query.error, t("The files could not be loaded.", { context: "agent-workspace" })).message}
      />
    );
  }
  if (workspace === null) return <Skeleton className="h-40 w-full rounded-2xl" />;
  const sums = [
    t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: workspace.allFileCount }),
    workspace.allByteCount > 0 ? formatByteSize(workspace.allByteCount, locale) : null,
    workspace.releasedCount > 0 ? t("%count% released", { context: "agent-workspace", replacements: { count: formatUiNumber(workspace.releasedCount) } }) : null,
    workspace.pendingScanCount > 0 ? t("%count% in the scan", { context: "agent-notable-issue", replacements: { count: formatUiNumber(workspace.pendingScanCount) } }) : null,
    workspace.blockedCount > 0 ? t("%count% blocked", { context: "agent-workspace", replacements: { count: formatUiNumber(workspace.blockedCount) } }) : null,
    workspace.withoutStateCount > 0 ? t("%count% without a state for you", { context: "agent-workspace", replacements: { count: formatUiNumber(workspace.withoutStateCount) } }) : null,
  ].filter((part): part is string => part !== null);
  const pageEnd = workspace.offset + workspace.files.length;

  return (
    <div className="flex flex-col gap-3" data-testid="agent-workspace-panel">
      <div className="flex flex-col gap-2">
        <RoundFilter
          roundCounts={workspace.roundCounts}
          allCount={workspace.allFileCount}
          value={turnNumber}
          onChange={(nextTurnNumber) => {
            setOffset(0);
            onFilterChange({ turnNumber: nextTurnNumber });
          }}
        />
        <div className="flex flex-wrap items-center gap-1.5">
          {KIND_FILTERS.map((filter) => (
            <button
              key={filter.id}
              type="button"
              aria-pressed={kindFilter === filter.id}
              onClick={() => {
                setOffset(0);
                setKindFilter(filter.id);
              }}
              className={cn(
                "inline-flex h-7 items-center rounded-full px-2.5 text-xs font-semibold",
                kindFilter === filter.id ? "bg-brand/15 text-brand-emphasis shadow-[inset_0_0_0_1px_var(--brand-emphasis)]" : "bg-card shadow-[inset_0_0_0_1px_var(--input)] hover:bg-muted",
              )}
              data-testid="agent-workspace-kind-filter"
              data-filter={filter.id}
            >
              {t(filter.label, { context: "agent-workspace-filter" })}
            </button>
          ))}
          <span className="ml-auto inline-flex overflow-hidden rounded-full shadow-[inset_0_0_0_1px_var(--input)]" role="group" aria-label={t("Group the files", { context: "agent-workspace" })}>
            <button
              type="button"
              aria-pressed={grouping === "step"}
              onClick={() => setGrouping("step")}
              className={cn("inline-flex h-7 items-center gap-1 px-2.5 text-xs font-semibold", grouping === "step" ? "bg-muted" : "bg-card")}
            >
              <Layers aria-hidden className="size-3.5" />
              {t("By step and job", { context: "agent-workspace" })}
            </button>
            <button
              type="button"
              aria-pressed={grouping === "folder"}
              onClick={() => setGrouping("folder")}
              className={cn("inline-flex h-7 items-center gap-1 px-2.5 text-xs font-semibold", grouping === "folder" ? "bg-muted" : "bg-card")}
            >
              <FolderTree aria-hidden className="size-3.5" />
              {t("By folder", { context: "agent-workspace" })}
            </button>
          </span>
        </div>
        <p className="text-xs text-muted-foreground tabular-nums" data-testid="agent-workspace-sums">
          {sums.join(" · ")}
        </p>
        {stepId !== null || backgroundJobId !== null ? (
          <div className="flex flex-wrap items-center gap-2 rounded-lg bg-muted px-3 py-1.5 text-xs" data-testid="agent-workspace-narrowed">
            <span>
              {backgroundJobId !== null
                ? t("Only the files of job #%number%", { context: "agent-workspace", replacements: { number: backgroundJobId } })
                : t("Only the files of one step", { context: "agent-workspace" })}
            </span>
            <button type="button" className="font-semibold text-brand-emphasis hover:underline" onClick={() => onFilterChange({ stepId: null, backgroundJobId: null })}>
              {t("Show every file", { context: "agent-workspace" })}
            </button>
          </div>
        ) : null}
      </div>
      <MissingFiles missingFiles={workspace.missingFiles} />
      {workspace.files.length === 0 ? (
        <StatusCallout
          tone="info"
          title={t("No files", { context: "agent-workspace" })}
          description={
            workspace.allFileCount > 0
              ? t("No file of the conversation matches the filter.", { context: "agent-workspace" })
              : t("The agent stored no file in this conversation.", { context: "agent-workspace" })
          }
        />
      ) : (
        <div className={cn("grid grid-cols-1 gap-3", selectedFile !== null && "xl:grid-cols-[minmax(0,1fr)_24rem]")}>
          <div className="flex min-w-0 flex-col gap-3">
            {/* "All rounds" by step: one group per round, newest first, each to fold; a round filter shows its groups alone */}
            {(showsRoundGroups ? groupFileGroupsByRound(groups) : [{ turnNumber: null, groups, fileCount: workspace.files.length }]).map((round) => {
              const isFolded = showsRoundGroups && round.turnNumber !== null && foldedRounds.has(round.turnNumber);
              return (
                <Card key={`round-${round.turnNumber ?? "none"}`} className="gap-0 overflow-hidden py-0" data-slot="agent-workspace-round" data-turn-number={round.turnNumber ?? undefined}>
                  <CardContent className="px-0">
                    {showsRoundGroups ? (
                      <RoundGroupHead
                        round={round}
                        facts={round.turnNumber !== null ? (roundFacts?.get(round.turnNumber) ?? null) : null}
                        isFolded={isFolded}
                        onToggle={round.turnNumber === null ? null : () => toggleRound(round.turnNumber as number)}
                      />
                    ) : null}
                    {isFolded
                      ? null
                      : round.groups.map((group) => {
                          const showsTiles = grouping === "step" && group.files.length >= TILE_GRID_MIN_FILES && !listedGroups.has(group.key);
                          return (
                            <div key={group.key}>
                              <GroupHead
                                group={group}
                                grouping={grouping}
                                stepOutcomes={groupStepOutcomes}
                                showsRound={!showsRoundGroups}
                                viewToggle={
                                  grouping === "step" && group.files.length >= TILE_GRID_MIN_FILES ? (
                                    <button type="button" className="inline-flex items-center gap-1 font-semibold text-brand-emphasis hover:underline" onClick={() => toggleListedGroup(group.key)}>
                                      <List aria-hidden className="size-3.5" />
                                      {showsTiles ? t("As a list", { context: "agent-workspace" }) : t("As tiles", { context: "agent-workspace" })}
                                    </button>
                                  ) : null
                                }
                              />
                              {showsTiles ? (
                                <GroupTileGrid files={group.files} selectedKey={selectedKey} keyOf={keyOf} onSelect={(key) => setSelectedKey(key === selectedKey ? null : key)} />
                              ) : (
                                <ul className="divide-y divide-border">
                                  {group.files.map((file) => (
                                    <FileRow key={keyOf(file)} file={file} isSelected={keyOf(file) === selectedKey} onSelect={() => setSelectedKey(keyOf(file) === selectedKey ? null : keyOf(file))} />
                                  ))}
                                </ul>
                              )}
                            </div>
                          );
                        })}
                  </CardContent>
                </Card>
              );
            })}
          </div>
          {selectedFile !== null && !isPhone ? (
            <div className="xl:sticky xl:top-24 xl:self-start">
              <SelectedFile file={selectedFile} onClose={() => setSelectedKey(null)} />
            </div>
          ) : null}
        </div>
      )}
      {isPhone ? (
        // a phone (below 640 px): the picked file opens as a sheet from below instead of the side panel
        <Sheet open={selectedFile !== null} onOpenChange={(isOpen) => (isOpen ? undefined : setSelectedKey(null))}>
          <SheetContent side="bottom" showCloseButton={false} className="max-h-[85vh] gap-0 overflow-y-auto rounded-t-2xl p-0" data-testid="agent-workspace-file-sheet">
            <SheetTitle className="sr-only">{selectedFile !== null ? fileNameOf(selectedFile.file.path) : t("Workspace", { context: "agent-conversation-tab" })}</SheetTitle>
            <SheetDescription className="sr-only">{t("The picked file of the workspace", { context: "agent-workspace" })}</SheetDescription>
            {selectedFile !== null ? <SelectedFile file={selectedFile} onClose={() => setSelectedKey(null)} /> : null}
          </SheetContent>
        </Sheet>
      ) : null}
      {workspace.totalCount > workspace.files.length ? (
        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
          <span className="tabular-nums">
            {t("%from%–%to% of %total%", {
              context: "agent-workspace",
              replacements: { from: formatUiNumber(workspace.offset + 1), to: formatUiNumber(pageEnd), total: formatUiNumber(workspace.totalCount) },
            })}
          </span>
          <span className="flex gap-2">
            <Button type="button" variant="outline" size="sm" disabled={workspace.offset === 0} onClick={() => setOffset(Math.max(0, workspace.offset - WORKSPACE_PAGE_SIZE))}>
              {t("Previous", { context: "agent-workspace" })}
            </Button>
            <Button type="button" variant="outline" size="sm" disabled={pageEnd >= workspace.totalCount} onClick={() => setOffset(pageEnd)}>
              {t("Next", { context: "agent-workspace" })}
            </Button>
          </span>
        </div>
      ) : null}
    </div>
  );
};
