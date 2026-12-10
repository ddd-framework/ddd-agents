import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn, Sheet, SheetContent, SheetDescription, SheetTitle, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowUpRight, FileStack, FileX2 } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useState } from "react";
import { mapAgentInspectRuns, mapAgentInspectWorkspace } from "./agent-inspect-mappers";
import type { AgentInspectMissingFile, AgentInspectRun, AgentInspectStep, AgentInspectWorkspace, AgentInspectWorkspaceFile } from "./agent-inspect-types";
import { isRunRunning } from "./BackgroundJobsPanel";
import { useAgentInspectScope } from "./inspect-scope";
import { useRunsRead, useWorkspaceFilesRead } from "./optional-reads";
import { describeOutcomeSubject, formatByteSize, type OutcomeTranslate, readDetachWait } from "./outcome-words";
import { useOutcomeWords } from "./StepOutcomeParts";
import { useIsNarrowScreen } from "./use-narrow-screen";
import { SelectedFile } from "./WorkspacePanel";
import { fileNameOf, isHeldFile, WorkspaceFileTile } from "./WorkspaceFileTile";

/** The tiles the round's block reads and shows before "+n". */
export const ROUND_BLOCK_TILE_COUNT = 7;

/**
 * Whether an element is on the screen or near it: the reads of a round's block start only then (a long conversation
 * reads the rounds a reader opens and scrolls to, not all at once). True where the browser cannot tell.
 */
const useIsNearViewport = (): [(element: HTMLElement | null) => void, boolean] => {
  const [element, setElement] = useState<HTMLElement | null>(null);
  const [isNear, setIsNear] = useState(false);
  useEffect(() => {
    if (element === null || isNear) return undefined;
    if (typeof IntersectionObserver === "undefined") {
      setIsNear(true);
      return undefined;
    }
    const observer = new IntersectionObserver((entries) => {
      if (entries.some((entry) => entry.isIntersecting)) setIsNear(true);
    }, { rootMargin: "400px 0px" });
    observer.observe(element);
    return () => observer.disconnect();
  }, [element, isNear]);
  return [setElement, isNear];
};

/** The numbers of a round's tool-call steps as the reader counts them (1, 2, …), by step id; a job's result row is none. */
export const buildStepNumbers = (steps: readonly AgentInspectStep[]): ReadonlyMap<string, number> => {
  const numbers = new Map<string, number>();
  let number = 0;
  for (const step of steps) {
    if (step.kind !== "TOOL_CALL" || step.resultOfBackgroundJobId != null) continue;
    number += 1;
    if (step.stepId) numbers.set(step.stepId, number);
  }
  return numbers;
};

/** The reads of one round's workspace and runs, shared by its block, its side column and its phone sheet (one cache). */
export const useRoundWorkspace = (turnNumber: number, isEnabled: boolean, liveVersion: number, isRunning: boolean) => {
  const { api, conversationId } = useAgentInspectScope();
  const hasFilesRead = api.useWorkspaceFilesQuery !== undefined;
  const hasRunsRead = api.useRunsQuery !== undefined;
  const filesQuery = useWorkspaceFilesRead(api, { conversationId, turnNumber, limit: ROUND_BLOCK_TILE_COUNT }, { skip: !hasFilesRead || !isEnabled });
  const runsQuery = useRunsRead(api, { conversationId, turnNumber }, { skip: !hasRunsRead || !isEnabled });
  const { refetch: refetchFiles } = filesQuery;
  const { refetch: refetchRuns } = runsQuery;
  // the running round grows: every change signal reads it again
  useEffect(() => {
    if (!isEnabled || !isRunning || liveVersion === 0) return;
    if (hasFilesRead) void refetchFiles();
    if (hasRunsRead) void refetchRuns();
  }, [liveVersion, isEnabled, isRunning, hasFilesRead, hasRunsRead, refetchFiles, refetchRuns]);
  const workspace = useMemo(() => (filesQuery.data ? mapAgentInspectWorkspace(filesQuery.data) : null), [filesQuery.data]);
  const runs = useMemo(() => (runsQuery.data ? mapAgentInspectRuns(runsQuery.data) : null), [runsQuery.data]);
  return { workspace, runs, hasFilesRead, hasRunsRead, isLoading: (hasFilesRead && workspace === null) || (hasRunsRead && runs === null) };
};

/** The missing files of a round by what was looked for: "Logo" from steps 1, 2 and 7. */
const groupMissingFiles = (missingFiles: readonly AgentInspectMissingFile[], stepNumbers: ReadonlyMap<string, number>, translate: OutcomeTranslate) => {
  const bySubject = new Map<string, { subject: string; stepNumbers: number[] }>();
  for (const missingFile of missingFiles) {
    const subject = describeOutcomeSubject(missingFile.subjectKey, missingFile.subjectLabel, translate) ?? missingFile.subjectLabel ?? missingFile.subjectKey ?? "";
    if (subject === "") continue;
    const entry = bySubject.get(subject) ?? { subject, stepNumbers: [] };
    const stepNumber = missingFile.stepId !== null ? stepNumbers.get(missingFile.stepId) : undefined;
    if (stepNumber !== undefined && !entry.stepNumbers.includes(stepNumber)) entry.stepNumbers.push(stepNumber);
    bySubject.set(subject, entry);
  }
  return [...bySubject.values()].map((entry) => ({ ...entry, stepNumbers: entry.stepNumbers.sort((left, right) => left - right) }));
};

/** A list in the reader's language ("1, 2 and 7"). */
const formatList = (items: readonly string[], locale: string | undefined): string => {
  try {
    return new Intl.ListFormat(locale, { style: "long", type: "conjunction" }).format(items);
  } catch {
    return items.join(", ");
  }
};

/** "missing: Logo from steps 1, 2 and 7" of a round; null without a missing file. */
const useMissingLine = (workspace: AgentInspectWorkspace | null, stepNumbers: ReadonlyMap<string, number>): string | null => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const words = useOutcomeWords();
  if (workspace === null || workspace.missingFiles.length === 0) return null;
  const parts = groupMissingFiles(workspace.missingFiles, stepNumbers, words.translate).map((entry) => {
    const subject = entry.subject;
    return entry.stepNumbers.length === 0
      ? subject
      : t("{count, plural, one {%subject% from step %steps%} other {%subject% from steps %steps%}}", {
          context: "agent-round-workspace",
          count: entry.stepNumbers.length,
          replacements: { subject, steps: formatList(entry.stepNumbers.map(String), locale) },
        });
  });
  return parts.length === 0 ? null : t("missing: %list%", { context: "agent-round-workspace", replacements: { list: parts.join(" · ") } });
};

/** A small chip of the block: "23 released", "50 in the scan". */
const BlockChip = ({ tone, children }: { tone: "success" | "warning" | "danger" | "neutral"; children: ReactNode }) => (
  <span
    className={cn(
      "inline-flex h-5 items-center rounded-full px-1.5 text-[11px] font-semibold tabular-nums",
      tone === "success" && "bg-success/12 text-success",
      tone === "warning" && "bg-warning/15 text-foreground",
      tone === "danger" && "bg-destructive/12 text-destructive",
      tone === "neutral" && "bg-muted text-muted-foreground",
    )}
  >
    {children}
  </span>
);

/** The tiles of a round's files: released first, then held, "+n" for the rest of the round; a tile opens its file. */
const RoundTiles = ({ workspace, pixelSize, onOpen }: { workspace: AgentInspectWorkspace; pixelSize: number; onOpen: (file: AgentInspectWorkspaceFile) => void }) => {
  const files = [...workspace.files.filter((file) => !isHeldFile(file)), ...workspace.files.filter(isHeldFile)];
  // the last place shows "+n" when the round has more files than places
  const shown = files.slice(0, workspace.totalCount > ROUND_BLOCK_TILE_COUNT ? ROUND_BLOCK_TILE_COUNT - 1 : ROUND_BLOCK_TILE_COUNT);
  const restCount = workspace.totalCount - shown.length;
  return (
    <div className="flex flex-wrap gap-1.5" data-slot="agent-round-workspace-tiles">
      {shown.map((file) => (
        <button
          key={`${file.origin}:${file.file.id ?? file.file.path}`}
          type="button"
          className="rounded-lg focus-visible:outline-2 focus-visible:outline-ring"
          onClick={() => onOpen(file)}
          title={fileNameOf(file.file.path)}
          aria-label={fileNameOf(file.file.path)}
          data-testid="agent-round-workspace-tile"
        >
          <WorkspaceFileTile file={file} pixelSize={pixelSize} />
        </button>
      ))}
      {restCount > 0 ? (
        <span className="flex items-center justify-center rounded-lg bg-muted text-xs font-semibold text-muted-foreground tabular-nums" style={{ width: pixelSize, height: pixelSize }}>
          +{formatUiNumber(restCount)}
        </span>
      ) : null}
    </div>
  );
};

/** The picked file of a round as a drawer: from the right, on a phone from below. */
const FileDrawer = ({ file, onClose }: { file: AgentInspectWorkspaceFile | null; onClose: () => void }) => {
  const { t } = useTranslate();
  const isPhone = useIsNarrowScreen();
  return (
    <Sheet open={file !== null} onOpenChange={(isOpen) => (isOpen ? undefined : onClose())}>
      <SheetContent
        side={isPhone ? "bottom" : "right"}
        showCloseButton={false}
        className={cn("gap-0 overflow-y-auto p-0", isPhone ? "max-h-[85vh] rounded-t-2xl" : "w-full sm:max-w-md")}
        data-testid="agent-round-workspace-file-drawer"
      >
        <SheetTitle className="sr-only">{file !== null ? fileNameOf(file.file.path) : t("Workspace", { context: "agent-conversation-tab" })}</SheetTitle>
        <SheetDescription className="sr-only">{t("The picked file of the workspace", { context: "agent-workspace" })}</SheetDescription>
        {file !== null ? <SelectedFile file={file} onClose={onClose} /> : null}
      </SheetContent>
    </Sheet>
  );
};

export interface RoundWorkspaceBlockProps {
  turnNumber: number;
  /** The round still runs: the block "grows along" and reads again on every change signal. */
  isRunning?: boolean;
  /** Grows with every change signal of the view. */
  liveVersion?: number;
  /** The round's steps (for the step numbers of "missing: Logo from steps 1 and 2"); without them the numbers are left out. */
  steps?: readonly AgentInspectStep[];
  className?: string;
}

/**
 * "Workspace of this round": the round's files as tiles (a thumbnail on a checkerboard for a released picture the
 * reader may see, hatched while the scan holds a file), "+n" for the rest, the scan state ("23 released", "50 in the
 * scan"), what the calls looked for and did not store ("missing: Logo from steps 1, 2 and 7") and the link into the
 * tab on the round. A tile opens the file card as a drawer. It reads the round's files when it comes near the screen,
 * and again on every change signal while the round runs. One block for every view of a round (the conversation, a
 * chat channel's view of it). Nothing for a round without files and without a missing file.
 */
export const RoundWorkspaceBlock = ({ turnNumber, isRunning = false, liveVersion = 0, steps = [], className }: RoundWorkspaceBlockProps) => {
  const { t } = useTranslate();
  const { locale, showInTab } = useAgentInspectScope();
  const [observe, isNear] = useIsNearViewport();
  const { workspace, hasFilesRead } = useRoundWorkspace(turnNumber, isNear, liveVersion, isRunning);
  const stepNumbers = useMemo(() => buildStepNumbers(steps), [steps]);
  const missingLine = useMissingLine(workspace, stepNumbers);
  const [openFile, setOpenFile] = useState<AgentInspectWorkspaceFile | null>(null);
  if (!hasFilesRead) return null;
  if (workspace === null) {
    return (
      <div ref={observe} className={className} data-slot="agent-round-workspace" data-loading="true">
        <Skeleton className="h-16 w-full rounded-xl" />
      </div>
    );
  }
  if (workspace.totalCount === 0 && workspace.missingFiles.length === 0) return <div ref={observe} hidden />;
  return (
    <section
      ref={observe}
      className={cn("flex min-w-0 flex-col gap-2 rounded-xl border px-3 py-2.5", isRunning && "border-info/50", className)}
      aria-label={t("Workspace of this round", { context: "agent-round-workspace" })}
      data-slot="agent-round-workspace"
      data-turn-number={turnNumber}
    >
      <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs">
        <FileStack aria-hidden className="size-3.5 text-muted-foreground" />
        <span className="font-semibold">{t("Workspace of this round", { context: "agent-round-workspace" })}</span>
        <span className="text-muted-foreground tabular-nums">
          {t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: workspace.totalCount })}
          {workspace.matchingByteCount > 0 ? ` · ${formatByteSize(workspace.matchingByteCount, locale)}` : ""}
        </span>
        {isRunning ? <span className="font-semibold text-info">{t("grows along", { context: "agent-round-workspace" })}</span> : null}
        {showInTab ? (
          <button
            type="button"
            className="ml-auto inline-flex items-center gap-0.5 font-semibold text-brand-emphasis hover:underline"
            onClick={() => showInTab("files", { turnNumber })}
            data-testid="agent-round-workspace-open-tab"
          >
            {t("open in the tab", { context: "agent-round-workspace" })}
            <ArrowUpRight aria-hidden className="size-3.5" />
          </button>
        ) : null}
      </div>
      {workspace.files.length > 0 ? <RoundTiles workspace={workspace} pixelSize={44} onOpen={setOpenFile} /> : null}
      <div className="flex min-w-0 flex-wrap items-center gap-1.5">
        {workspace.matchingReleasedCount > 0 ? (
          <BlockChip tone="success">{t("%count% released", { context: "agent-workspace", replacements: { count: formatUiNumber(workspace.matchingReleasedCount) } })}</BlockChip>
        ) : null}
        {workspace.matchingPendingScanCount > 0 ? (
          <BlockChip tone="warning">{t("%count% in the scan", { context: "agent-notable-issue", replacements: { count: formatUiNumber(workspace.matchingPendingScanCount) } })}</BlockChip>
        ) : null}
        {workspace.matchingBlockedCount > 0 ? (
          <BlockChip tone="danger">{t("%count% blocked", { context: "agent-workspace", replacements: { count: formatUiNumber(workspace.matchingBlockedCount) } })}</BlockChip>
        ) : null}
        {missingLine !== null ? (
          <span className="inline-flex min-w-0 items-center gap-1 text-[11px] text-muted-foreground" data-testid="agent-round-workspace-missing">
            <FileX2 aria-hidden className="size-3.5 shrink-0 text-warning" />
            <span className="min-w-0 break-words">{missingLine}</span>
          </span>
        ) : null}
      </div>
      <FileDrawer file={openFile} onClose={() => setOpenFile(null)} />
    </section>
  );
};

/** One fact of the side column: a caption and its value. */
const SideFact = ({ caption, children }: { caption: string; children: ReactNode }) => (
  <>
    <dt className="text-muted-foreground">{caption}</dt>
    <dd className="min-w-0 font-semibold break-words tabular-nums">{children}</dd>
  </>
);

/** A section of the side column with its heading. */
const SideSection = ({ title, children }: { title: string; children: ReactNode }) => (
  <div className="flex flex-col gap-1.5">
    <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{title}</p>
    <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5">{children}</dl>
  </div>
);

/** What the side column and the phone sheet say about a round's runs: running, jobs, in the step, short. */
const summarizeRuns = (runs: readonly AgentInspectRun[]) => {
  const running = runs.filter(isRunRunning);
  const counted = runs.filter((run) => run.isCounted);
  const jobs = counted.filter((run) => run.kind === "JOB" && !isRunRunning(run));
  const inStep = counted.filter((run) => run.kind === "IN_STEP" && !isRunRunning(run));
  const inStepWithHint = inStep.filter((run) => run.outcome !== null && (run.outcome.status !== "DONE" || run.outcome.issues.some((issue) => issue.severity !== "INFO")));
  const short = runs.filter((run) => !run.isCounted);
  return { running, jobs, inStep, inStepWithHint, short, countedCount: counted.length };
};

export interface RoundSideFactsProps {
  turnNumber: number;
  steps: readonly AgentInspectStep[];
  isRunning: boolean;
  liveVersion?: number;
  /** The round's requests (its model calls), for the link into the tab; null hides it. */
  requestCount?: number | null;
}

/**
 * The round's facts beside its steps: the wait (steps that held the round past their window, a step that runs), the
 * files of the round (stored, released, in the scan, missing), its runs (running, jobs, in the step, short and not
 * counted) and the links that show only this round in the tabs. Reads the round's workspace and runs (shared with its
 * block).
 */
export const RoundSideFacts = ({ turnNumber, steps, isRunning, liveVersion = 0, requestCount = null }: RoundSideFactsProps) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const { locale, showInTab } = useAgentInspectScope();
  const [observe, isNear] = useIsNearViewport();
  const { workspace, runs, hasFilesRead, hasRunsRead } = useRoundWorkspace(turnNumber, isNear, liveVersion, isRunning);
  const stepNumbers = useMemo(() => buildStepNumbers(steps), [steps]);
  const missingSubjects = useMemo(
    () => (workspace === null ? [] : groupMissingFiles(workspace.missingFiles, stepNumbers, words.translate).map((entry) => entry.subject)),
    [workspace, stepNumbers, words.translate],
  );
  const waits = steps
    .map((step) => ({ step, wait: readDetachWait(step), number: step.stepId ? (stepNumbers.get(step.stepId) ?? null) : null }))
    .filter((entry) => entry.number !== null && entry.wait?.exceeds === true);
  const runFacts = runs === null ? null : summarizeRuns(runs.runs);
  const formatJobs = (jobRuns: readonly AgentInspectRun[]) => formatList(jobRuns.map((run) => `#${run.backgroundJob?.id ?? "?"}`), locale);
  return (
    <div ref={observe} className="flex flex-col gap-3" data-slot="agent-round-side-facts">
      {waits.length > 0 ? (
        <SideSection title={t("Waiting time", { context: "agent-round-side" })}>
          {waits.map((entry) => (
            <SideFact key={entry.step.key} caption={t("Step %number%", { context: "agent-round", replacements: { number: entry.number ?? 0 } })}>
              <span className="text-warning">{words.format.duration(entry.wait?.foregroundMs ?? 0)}</span>
            </SideFact>
          ))}
        </SideSection>
      ) : null}
      {hasFilesRead && workspace !== null && (workspace.totalCount > 0 || missingSubjects.length > 0) ? (
        <SideSection title={t("Files of this round", { context: "agent-round-side" })}>
          <SideFact caption={t("Stored", { context: "agent-round-side" })}>
            {formatUiNumber(workspace.totalCount)}
            {workspace.matchingByteCount > 0 ? ` · ${formatByteSize(workspace.matchingByteCount, locale)}` : ""}
          </SideFact>
          {workspace.matchingReleasedCount > 0 ? <SideFact caption={t("Released", { context: "agent-round-side" })}>{formatUiNumber(workspace.matchingReleasedCount)}</SideFact> : null}
          {workspace.matchingPendingScanCount > 0 ? (
            <SideFact caption={t("In the scan", { context: "agent-round-side" })}>{formatUiNumber(workspace.matchingPendingScanCount)}</SideFact>
          ) : null}
          {workspace.matchingBlockedCount > 0 ? <SideFact caption={t("Blocked", { context: "agent-round-side" })}>{formatUiNumber(workspace.matchingBlockedCount)}</SideFact> : null}
          {missingSubjects.length > 0 ? <SideFact caption={t("Missing", { context: "agent-round-side" })}>{missingSubjects.join(", ")}</SideFact> : null}
        </SideSection>
      ) : null}
      {hasRunsRead && runFacts !== null && runs !== null && runs.runs.length > 0 ? (
        <SideSection title={t("Runs", { context: "agent-round-side" })}>
          {runFacts.running.map((run) => (
            <SideFact key={`running-${run.toolCallMessageId ?? run.backgroundJob?.id}`} caption={t("Running", { context: "agent-round-side" })}>
              <span className="text-info">
                {run.stepId && stepNumbers.has(run.stepId) ? t("Step %number%", { context: "agent-round", replacements: { number: stepNumbers.get(run.stepId) ?? 0 } }) : null}
                {run.backgroundJob !== null ? ` · #${run.backgroundJob.id}` : null}
              </span>
            </SideFact>
          ))}
          {runFacts.jobs.length > 0 ? (
            <SideFact caption={t("Jobs", { context: "agent-round-side" })}>
              {t("%jobs% finished", { context: "agent-round-side", replacements: { jobs: formatJobs(runFacts.jobs) } })}
            </SideFact>
          ) : null}
          {runFacts.inStep.length > 0 ? (
            <SideFact caption={t("In the step", { context: "agent-round-side" })}>
              {runFacts.inStepWithHint.length > 0
                ? t("%count% · with a hint", { context: "agent-round-side", replacements: { count: formatUiNumber(runFacts.inStep.length) } })
                : formatUiNumber(runFacts.inStep.length)}
            </SideFact>
          ) : null}
          {runFacts.short.length > 0 ? (
            <SideFact caption={t("Short", { context: "agent-round-side" })}>
              <span className="font-normal text-muted-foreground">{t("%count% · not counted", { context: "agent-round-side", replacements: { count: formatUiNumber(runFacts.short.length) } })}</span>
            </SideFact>
          ) : null}
        </SideSection>
      ) : null}
      {showInTab && ((workspace?.totalCount ?? 0) > 0 || (runFacts?.countedCount ?? 0) > 0 || (requestCount ?? 0) > 0) ? (
        <div className="flex flex-col items-start gap-1" data-slot="agent-round-side-links">
          <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{t("Show only this round", { context: "agent-round-side" })}</p>
          {(workspace?.totalCount ?? 0) > 0 ? (
            <button type="button" className="font-semibold text-brand-emphasis hover:underline" onClick={() => showInTab("files", { turnNumber })}>
              {t("Workspace (%count%)", { context: "agent-round-side", replacements: { count: formatUiNumber(workspace?.totalCount ?? 0) } })}
            </button>
          ) : null}
          {(runFacts?.countedCount ?? 0) > 0 ? (
            <button type="button" className="font-semibold text-brand-emphasis hover:underline" onClick={() => showInTab("backgroundJobs", { turnNumber })}>
              {t("Background jobs (%count%)", { context: "agent-round-side", replacements: { count: formatUiNumber(runFacts?.countedCount ?? 0) } })}
            </button>
          ) : null}
          {requestCount !== null && requestCount > 0 ? (
            <button type="button" className="font-semibold text-brand-emphasis hover:underline" onClick={() => showInTab("requests", { turnNumber })}>
              {t("Requests (%count%)", { context: "agent-round-side", replacements: { count: formatUiNumber(requestCount) } })}
            </button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
};

export interface RoundWorkspaceSheetProps {
  turnNumber: number;
  steps: readonly AgentInspectStep[];
  isRunning: boolean;
  liveVersion?: number;
  isOpen: boolean;
  onOpenChange: (isOpen: boolean) => void;
}

/**
 * On a phone, the chips of a round open this sheet from below: "Workspace · Round n" with the round's block (tiles,
 * scan state, missing files), its runs and the links into the tabs.
 */
export const RoundWorkspaceSheet = ({ turnNumber, steps, isRunning, liveVersion = 0, isOpen, onOpenChange }: RoundWorkspaceSheetProps) => {
  const { t } = useTranslate();
  return (
    <Sheet open={isOpen} onOpenChange={onOpenChange}>
      <SheetContent side="bottom" className="max-h-[85vh] gap-3 overflow-y-auto rounded-t-2xl px-4 pt-4 pb-6" data-testid="agent-round-workspace-sheet">
        <SheetTitle className="text-sm font-bold">{t("Workspace · Round %number%", { context: "agent-round-workspace", replacements: { number: turnNumber } })}</SheetTitle>
        <SheetDescription className="sr-only">{t("The files and runs of this round", { context: "agent-round-workspace" })}</SheetDescription>
        {isOpen ? (
          <>
            <RoundWorkspaceBlock turnNumber={turnNumber} isRunning={isRunning} liveVersion={liveVersion} steps={steps} />
            <RoundSideFacts turnNumber={turnNumber} steps={steps} isRunning={isRunning} liveVersion={liveVersion} />
          </>
        ) : null}
      </SheetContent>
    </Sheet>
  );
};

/** Scrolls an element into view at the next frame (after a fold opened). */
export const scrollIntoViewSoon = (element: { current: HTMLElement | null }): void => {
  const scroll = () => element.current?.scrollIntoView({ block: "start", behavior: "smooth" });
  if (typeof requestAnimationFrame === "function") requestAnimationFrame(() => requestAnimationFrame(scroll));
  else scroll();
};
