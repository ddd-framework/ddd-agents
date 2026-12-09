import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Hourglass, ListChecks, ShieldAlert, Workflow } from "lucide-react";
import { type ReactNode, useEffect } from "react";
import { visibleActivityElements } from "../../chat/controller/merge-activity-elements";
import { type ActivityFacts, useConversationActivity } from "../../chat/controller/use-conversation-activity";
import { formatTraceClock, readTraceMoment } from "../../chat/trace/trace-format";
import { useTraceNow } from "../../chat/trace/trace-parts";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import type { ConversationLivePhase } from "../../contract/conversation";
import { LiveDot } from "./inspect-parts";
import { describeOutcomePhase, wordsOfOutcomeKey } from "./outcome-words";
import { useOutcomeWords } from "./StepOutcomeParts";

export interface LiveRoundStripProps {
  /** The read-only client of the view: the activity is read through the reader's own route. */
  client: AgentsConversationClient;
  conversationId: number;
  /** The number of the running round; null while the trace has not named it yet. */
  turnNumber: number | null;
  /** The start of the running round as the trace names it (the clock of the strip counts from it). */
  turnStartedAt: string | null;
  /** Grows with every change signal the view acts on: the strip reads the activity again. */
  signalVersion: number;
  /** The view follows the conversation's change signal ("Live"). */
  isLiveSubscribed: boolean;
  /** The cost of the conversation so far ("0,0231 $ bisher"). */
  costSoFar: string | null;
  /** The buttons of the running round: stop the round, cancel the run (null when the reader may not drive). */
  actions: ReactNode;
  /** Takes the live facts of each read (null when the strip goes), for the running round's summary. */
  onFactsChange?: (facts: ActivityFacts | null) => void;
  className?: string;
}

/** The sentence of a running phase: "Captures the page · 0:48 of at most 190 s, then the rest runs in the background". */
const PhaseLine = ({ livePhase, now }: { livePhase: ConversationLivePhase; now: number }) => {
  const { t } = useTranslate();
  const words = useOutcomeWords();
  const phaseStartedAt = readTraceMoment(livePhase.phaseStartedAt ?? livePhase.callStartedAt);
  const elapsed = phaseStartedAt === null ? null : formatTraceClock(now - phaseStartedAt);
  const phaseWords = livePhase.phaseKey !== null ? describeOutcomePhase(livePhase.phaseKey, words.translate) : null;
  const toolWords = livePhase.toolName !== null ? wordsOfOutcomeKey(livePhase.toolName) : null;
  const head = phaseWords !== null ? `${phaseWords[0]?.toUpperCase() ?? ""}${phaseWords.slice(1)}` : (toolWords ?? t("Works on a step", { context: "agent-live-strip" }));
  const followsInBackground = livePhase.followedByKey !== null || (livePhase.inForeground && livePhase.detachWindowMs !== null);
  const timing =
    elapsed === null
      ? null
      : livePhase.budgetSeconds !== null
        ? t("%elapsed% of at most %seconds% s", { context: "agent-live-strip", replacements: { elapsed, seconds: livePhase.budgetSeconds } })
        : elapsed;
  return (
    <p className="min-w-0 text-sm" data-testid="agent-live-phase" data-phase={livePhase.phaseKey ?? undefined}>
      <span className="font-semibold">{head}</span>
      {livePhase.targetLabel ? <span className="break-all"> {livePhase.targetLabel}</span> : null}
      {timing !== null ? <span className="tabular-nums"> · {timing}</span> : null}
      {followsInBackground ? <span className="text-muted-foreground">{t(", then the rest runs on in the background", { context: "agent-live-strip" })}</span> : null}
    </p>
  );
};

const StripBody = ({ conversationId, turnNumber, turnStartedAt, signalVersion, isLiveSubscribed, costSoFar, actions, onFactsChange, className }: Omit<LiveRoundStripProps, "client">) => {
  const { t } = useTranslate();
  const { elements, running, runningBackgroundJobs, facts } = useConversationActivity({ conversationId, runStatus: "running", signalVersion, enabled: conversationId > 0 });
  useEffect(() => {
    onFactsChange?.(facts);
  }, [facts, onFactsChange]);
  useEffect(() => () => onFactsChange?.(null), [onFactsChange]);
  const now = useTraceNow(true);
  const startedAt = readTraceMoment(facts?.turnStartedAt ?? turnStartedAt);
  const livePhases = facts?.livePhases ?? [];
  const runningLines = visibleActivityElements(elements).filter((element) => element.state === "running" || element.state === "queued");
  const pendingScanFileCount = facts?.pendingScanFileCount ?? 0;
  const stepCount = facts?.stepCount ?? null;
  const planItemCount = facts?.taskPlanItemCount ?? null;
  const waits: ReactNode[] = [];
  if (pendingScanFileCount > 0) {
    waits.push(
      <span key="scan" className="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-xs font-semibold" data-testid="agent-live-wait-scan">
        <ShieldAlert aria-hidden className="size-3.5 text-warning" />
        {t("{count, plural, one {Waits for the malware scan · # file} other {Waits for the malware scan · # files}}", { context: "agent-live-strip", count: pendingScanFileCount })}
      </span>,
    );
  }
  for (const backgroundJob of runningBackgroundJobs) {
    waits.push(
      <span key={`job-${backgroundJob.id}`} className="inline-flex max-w-full items-center gap-1 rounded-full bg-info/12 px-2 py-0.5 text-xs font-semibold" data-testid="agent-live-wait-job">
        <Workflow aria-hidden className="size-3.5 text-info" />
        <span className="truncate">{t("Job #%number% in the background", { context: "agent-live-strip", replacements: { number: backgroundJob.id } })}</span>
      </span>,
    );
  }
  return (
    <section
      className={cn(
        "flex flex-col gap-2 rounded-2xl bg-card px-4 py-3 shadow-[inset_0_0_0_2px_color-mix(in_oklab,var(--info)_55%,transparent)] md:flex-row md:items-center md:gap-4",
        className,
      )}
      aria-label={t("The running round", { context: "agent-live-strip" })}
      aria-live="polite"
      data-testid="agent-live-strip"
      data-running={running ? "true" : undefined}
    >
      <div className="flex shrink-0 items-center gap-2">
        <LiveDot label={t("A turn runs right now")} />
        <span className="text-sm font-bold">
          {turnNumber !== null ? t("Round %number% runs", { context: "agent-live-strip", replacements: { number: turnNumber } }) : t("A round runs", { context: "agent-live-strip" })}
        </span>
        {isLiveSubscribed ? <span className="rounded-full bg-info/15 px-1.5 py-px text-[11px] font-semibold text-info">{t("Live", { context: "agent-inspect-live" })}</span> : null}
      </div>
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        {livePhases.length > 0 ? (
          livePhases.map((livePhase) => <PhaseLine key={livePhase.toolCallMessageId} livePhase={livePhase} now={now} />)
        ) : runningLines.length > 0 ? (
          runningLines.slice(0, 2).map((element) => (
            <p key={element.toolCallMessageId} className="min-w-0 truncate text-sm font-semibold" data-testid="agent-live-line">
              {element.line || (element.stepName ? t("Tool: %name%", { context: "agent-read-only-activity", replacements: { name: element.stepName } }) : t("Works on a step", { context: "agent-live-strip" }))} …
            </p>
          ))
        ) : (
          <p className="text-sm font-semibold text-muted-foreground">{t("Thinks about the next step", { context: "agent-live-strip" })} …</p>
        )}
        {waits.length > 0 ? <div className="flex flex-wrap items-center gap-1.5">{waits}</div> : null}
        <p className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-muted-foreground tabular-nums">
          {startedAt !== null ? (
            <span className="inline-flex items-center gap-1">
              <Hourglass aria-hidden className="size-3" />
              {t("round runs for %time%", { context: "agent-live-strip", replacements: { time: formatTraceClock(now - startedAt) } })}
            </span>
          ) : null}
          {stepCount !== null && stepCount > 0 ? <span>{t("step %number%", { context: "agent-live-strip", replacements: { number: stepCount } })}</span> : null}
          {costSoFar !== null ? <span>{t("%cost% so far", { context: "agent-live-strip", replacements: { cost: costSoFar } })}</span> : null}
          {planItemCount !== null && planItemCount > 0 ? (
            <span className="inline-flex min-w-0 items-center gap-1">
              <ListChecks aria-hidden className="size-3" />
              {t("task %done% of %total%", { context: "agent-live-strip", replacements: { done: Math.min(planItemCount, (facts?.taskPlanDoneItemCount ?? 0) + 1), total: planItemCount } })}
              {facts?.taskPlanCurrentItemTitle ? <span className="truncate">: {facts.taskPlanCurrentItemTitle}</span> : null}
            </span>
          ) : null}
        </p>
      </div>
      {actions ? <div className="flex shrink-0 flex-wrap items-center gap-2 [&>button]:flex-1 md:[&>button]:flex-none">{actions}</div> : null}
    </section>
  );
};

/**
 * The live strip of the running round (level 2 of the view): what the agent does now with its phase,
 * time and limit ("Captures the page · 0:48 of at most 190 s"), what it waits for (the malware scan, a background
 * job), how long the round runs and at which step, the task the plan is on, and the buttons of the round (stop the
 * round, cancel the run). It stays at the top on every tab and is gone when the round ends; what it showed is then
 * the round's summary. Read from the reader's activity, never a narrator call.
 */
export const LiveRoundStrip = ({ client, ...props }: LiveRoundStripProps) => (
  <AgentsConversationClientProvider client={client}>
    <StripBody {...props} />
  </AgentsConversationClientProvider>
);
