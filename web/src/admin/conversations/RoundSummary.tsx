import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { AlertTriangle, ChevronRight, FileStack, Hash, MessagesSquare, Workflow } from "lucide-react";
import type { ReactNode } from "react";
import { formatTraceClock, readTraceMoment } from "../../chat/trace/trace-format";
import { useTraceNow } from "../../chat/trace/trace-parts";
import type { ActivityFacts } from "../../chat/controller/use-conversation-activity";
import type { ConversationTraceNotableIssue } from "../../contract/conversation-trace";
import type { AgentInspectTurn } from "./agent-inspect-types";
import { ChatRoundLinks } from "./chat-links";
import { LiveDot } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";
import { AGENT_TURN_OUTCOME_STATE, AGENT_TURN_OUTCOME_STATE_CONTEXT, describeNotableIssueShort, describeOutcomePhase, type OutcomeTranslate, wordsOfOutcomeKey } from "./outcome-words";
import { useOutcomeWords } from "./StepOutcomeParts";
import { useLiveRoundFacts } from "./live-round-facts";

/** The initials of a name for its avatar ("Jana Example-Muster" → "JE"). */
export const initialsOfName = (name: string): string => {
  const parts = name
    .split(/\s+/)
    .map((part) => part.trim())
    .filter((part) => part !== "");
  if (parts.length === 0) return "";
  const first = parts[0][0] ?? "";
  const last = parts.length > 1 ? (parts[parts.length - 1][0] ?? "") : "";
  return `${first}${last}`.toUpperCase();
};

/** A link of a round's summary into a tab, filtered on the round ("73 files", "3 runs", "11 requests"). */
const RoundLink = ({ icon, children, onClick, testId }: { icon: ReactNode; children: ReactNode; onClick: () => void; testId: string }) => (
  <button
    type="button"
    onClick={onClick}
    className="inline-flex h-6 items-center gap-1 rounded-full px-2 text-xs font-semibold text-brand-emphasis shadow-[inset_0_0_0_1px_var(--input)] hover:bg-muted [&_svg]:size-3.5"
    data-testid={testId}
  >
    {icon}
    {children}
  </button>
);

/** A notable issue of a round as a chip that jumps to its place (its step, or the round's files). */
export const NotableIssueChip = ({ issue, onOpen, showsRound = false }: { issue: ConversationTraceNotableIssue; onOpen: () => void; showsRound?: boolean }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const tone = issue.kind === "STEP_FAILED" ? "danger" : "warning";
  return (
    <button
      type="button"
      onClick={onOpen}
      className={cn(
        "inline-flex h-6 max-w-full items-center gap-1 rounded-full px-2 text-xs font-semibold [&_svg]:size-3.5",
        tone === "danger" ? "bg-destructive/12 text-destructive hover:bg-destructive/20" : "bg-warning/15 text-foreground hover:bg-warning/25",
      )}
      data-testid="agent-notable-issue"
      data-kind={issue.kind}
    >
      <AlertTriangle aria-hidden className={tone === "danger" ? "text-destructive" : "text-warning"} />
      <span className="truncate">{describeNotableIssueShort(issue, words.translate, words.format.duration)}</span>
      {showsRound && issue.turnNumber !== null ? (
        <span className="font-normal text-muted-foreground">{t("Round %number%", { context: "agent-round", replacements: { number: issue.turnNumber } })}</span>
      ) : null}
    </button>
  );
};

/**
 * What the running round does now, for its summary: "step 7 captures the page example.com/fi-fi" — the step
 * the strip counts, the first live phase in words (else its tool in words) and its target. Null without a step or phase.
 */
export const describeRoundNow = (
  facts: ActivityFacts | null,
  translate: OutcomeTranslate,
  t: (text: string, options?: { context?: string; replacements?: Record<string, string | number> }) => string,
): string | null => {
  if (facts === null) return null;
  const livePhase = facts.livePhases?.[0] ?? null;
  const stepCount = facts.stepCount ?? null;
  const doing =
    livePhase === null
      ? null
      : livePhase.phaseKey !== null
        ? describeOutcomePhase(livePhase.phaseKey, translate)
        : livePhase.toolName !== null
          ? wordsOfOutcomeKey(livePhase.toolName).toLowerCase()
          : null;
  const target = livePhase?.targetLabel ?? null;
  const parts = [
    stepCount !== null && stepCount > 0 ? t("Step %number%", { context: "agent-round", replacements: { number: stepCount } }) : null,
    doing,
    target,
  ].filter((part): part is string => part !== null && part !== "");
  return parts.length === 0 ? null : parts.join(" ");
};

export interface RoundSummaryProps {
  turn: AgentInspectTurn;
  /** Who asked, when the summary names no author (the owner's label of the view). */
  authorLabel: string;
  /** The start of the request's text, one line. */
  requestExcerpt?: string | null;
  /** A finished round folds as a whole to this summary; null for the running round. */
  collapse?: { isCollapsed: boolean; onToggle: () => void } | null;
  /**
   * What the chips of files and runs do: open the round at its workspace (a phone opens the round's sheet). Without
   * it they open the tab filtered on the round.
   */
  onOpenWorkspace?: () => void;
}

/**
 * The summary of one round (level 3 of the view): who asked where and what, how the round ended (answered,
 * stopped, failed, waits for approval; running with its clock), its duration and cost, the start of the answer, the
 * links into the tabs filtered on the round (files, runs, requests) and its notable issues, each a jump to its place.
 * Read from the round's summary of the trace; a server without one shows the round's number and time only.
 */
export const RoundSummary = ({ turn, authorLabel, requestExcerpt, collapse = null, onOpenWorkspace }: RoundSummaryProps) => {
  const { t } = useTranslate();
  const { locale, formatCost, showInTab, openStepDetail, canReadModelContext, chatThread, buildChatConversationHref, linkComponent, isRoundOnly } = useAgentInspectScope();
  const words = useOutcomeWords();
  const summary = turn.summary ?? null;
  const now = useTraceNow(turn.isRunning);
  const startedAt = readTraceMoment(turn.startedAt);
  const authorName = summary?.originAuthorName ?? authorLabel;
  const outcomeState = summary?.outcomeState ?? (turn.isRunning ? "RUNNING" : null);
  const durationMs = summary?.durationMs ?? turn.totals.durationMs;
  const costInUsd = summary?.costInUsd ?? null;
  const fileCount = summary?.fileCount ?? 0;
  const runCount = summary?.runCount ?? 0;
  const requestCount = summary?.requestCount ?? 0;
  const notableIssues = summary?.notableIssues ?? [];
  // a round of a chat conversation: the chat view at this round and the message in its channel (not in the chat view's own block)
  const chatViewHref =
    chatThread && !isRoundOnly
      ? (buildChatConversationHref?.({ agentConnectionId: chatThread.agentConnectionId, agentConnectionThreadId: chatThread.agentConnectionThreadId, turnNumber: turn.turnNumber }) ?? null)
      : null;
  const chatLinks =
    chatThread && !isRoundOnly ? (
      <ChatRoundLinks
        chatViewHref={chatViewHref}
        channelHref={summary?.originLink ?? null}
        isLinkHidden={summary?.isOriginLinkHidden === true}
        linkComponent={linkComponent}
        className="ml-auto"
      />
    ) : null;
  const shownRequest = summary?.originText ? summary.originText.replace(/\s+/g, " ").slice(0, 160) : requestExcerpt;
  const liveFacts = useLiveRoundFacts();
  const nowLine = turn.isRunning ? describeRoundNow(liveFacts, words.translate, t) : null;
  const openIssue = (issue: ConversationTraceNotableIssue) => {
    if (issue.kind === "FILES_NOT_RELEASED") {
      if (onOpenWorkspace) onOpenWorkspace();
      else showInTab?.("files", { turnNumber: turn.turnNumber });
    }
    else if (issue.stepId) openStepDetail(issue.stepId);
  };
  return (
    <div className="flex min-w-0 flex-col gap-1.5" data-slot="agent-round-summary" data-outcome={outcomeState ?? undefined}>
      <div className="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-muted-foreground">
        {collapse !== null ? (
          <button
            type="button"
            className="-ml-1 inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
            aria-expanded={!collapse.isCollapsed}
            aria-label={collapse.isCollapsed ? t("Open the round", { context: "agent-round" }) : t("Fold the round", { context: "agent-round" })}
            title={collapse.isCollapsed ? t("Open the round", { context: "agent-round" }) : t("Fold the round", { context: "agent-round" })}
            onClick={collapse.onToggle}
            data-testid="agent-round-collapse"
          >
            <ChevronRight aria-hidden className={cn("size-4 transition-transform", !collapse.isCollapsed && "rotate-90")} />
          </button>
        ) : null}
        <span className="text-sm font-bold text-foreground">{t("Round %number%", { context: "agent-round", replacements: { number: turn.turnNumber } })}</span>
        {startedAt !== null ? <span className="tabular-nums">{new Intl.DateTimeFormat(locale, { timeStyle: "short" }).format(startedAt)}</span> : null}
        {summary !== null ? (
          <span className="inline-flex min-w-0 items-center gap-1.5">
            <span aria-hidden className="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-primary/15 text-[9px] font-semibold text-primary-emphasis">
              {initialsOfName(authorName)}
            </span>
            <span className="truncate font-semibold text-foreground">{authorName}</span>
            {summary.originPlace ? (
              <span className="inline-flex items-center gap-0.5 rounded-full bg-muted px-1.5 py-px">
                <Hash aria-hidden className="size-3" />
                {summary.originPlace.replace(/^#/, "")}
              </span>
            ) : null}
          </span>
        ) : null}
        {shownRequest ? <span className="hidden min-w-0 flex-1 truncate italic md:inline">„{shownRequest}“</span> : null}
        <span className="ml-auto flex items-center gap-2 font-semibold text-foreground tabular-nums">
          {outcomeState === "RUNNING" ? (
            <span className="inline-flex items-center gap-1.5 text-info" data-testid="agent-round-running">
              <LiveDot label={t("A turn runs right now")} />
              {t("running · %time%", { context: "agent-round", replacements: { time: startedAt !== null ? formatTraceClock(now - startedAt) : "" } })}
            </span>
          ) : outcomeState !== null ? (
            <StatusBadge tone={AGENT_TURN_OUTCOME_STATE[outcomeState].tone} label={t(AGENT_TURN_OUTCOME_STATE[outcomeState].label, { context: AGENT_TURN_OUTCOME_STATE_CONTEXT })} />
          ) : null}
          {durationMs !== null && !turn.isRunning ? <span>{words.format.duration(durationMs)}</span> : null}
          {costInUsd !== null ? <span>{formatCost(costInUsd)}</span> : null}
        </span>
      </div>
      {nowLine !== null ? (
        <p className="min-w-0 text-xs" data-testid="agent-round-now">
          <span className="font-semibold text-info">{t("Now:", { context: "agent-round" })}</span> <span className="break-words">{nowLine}</span>
        </p>
      ) : null}
      {summary !== null && (summary.answerExcerpt || fileCount > 0 || runCount > 0 || notableIssues.length > 0 || chatLinks !== null) ? (
        <div className="flex min-w-0 flex-wrap items-center gap-1.5 text-xs" data-slot="agent-round-summary-facts">
          {summary.answerExcerpt && !turn.isRunning ? (
            <span className="mr-1 min-w-0 basis-full truncate text-muted-foreground lg:basis-auto lg:max-w-[50%]" title={summary.answerExcerpt}>
              {t("Answer:", { context: "agent-round" })} „{summary.answerExcerpt}“
            </span>
          ) : null}
          {fileCount > 0 && (showInTab || onOpenWorkspace) ? (
            <RoundLink icon={<FileStack aria-hidden />} onClick={() => (onOpenWorkspace ? onOpenWorkspace() : showInTab?.("files", { turnNumber: turn.turnNumber }))} testId="agent-round-files">
              {t("{count, plural, one {# file} other {# files}}", { context: "agent-round", count: fileCount })}
            </RoundLink>
          ) : null}
          {runCount > 0 && (showInTab || onOpenWorkspace) ? (
            <RoundLink icon={<Workflow aria-hidden />} onClick={() => (onOpenWorkspace ? onOpenWorkspace() : showInTab?.("backgroundJobs", { turnNumber: turn.turnNumber }))} testId="agent-round-runs">
              {t("{count, plural, one {# run} other {# runs}}", { context: "agent-round", count: runCount })}
            </RoundLink>
          ) : null}
          {requestCount > 0 && canReadModelContext && showInTab ? (
            <RoundLink icon={<MessagesSquare aria-hidden />} onClick={() => showInTab?.("requests", { turnNumber: turn.turnNumber })} testId="agent-round-requests">
              {t("{count, plural, one {# request} other {# requests}}", { context: "agent-round", count: requestCount })}
            </RoundLink>
          ) : null}
          {notableIssues.map((issue, position) => (
            <NotableIssueChip key={`${issue.kind}-${issue.stepId ?? position}`} issue={issue} onOpen={() => openIssue(issue)} />
          ))}
          {chatLinks}
        </div>
      ) : null}
    </div>
  );
};
