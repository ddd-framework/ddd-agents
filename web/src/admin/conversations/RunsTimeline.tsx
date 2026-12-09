import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { readTraceMoment } from "../../chat/trace/trace-format";
import type { AgentInspectRun } from "./agent-inspect-types";

/** One bar of the timeline, as shares of the axis. */
export interface RunsTimelineBar {
  key: string;
  kind: "FOREGROUND" | "OVER_WINDOW" | "BACKGROUND";
  leftPercent: number;
  widthPercent: number;
  startMs: number;
  endMs: number;
  stepId: string | null;
}

/** The axis and the bars of the runs: the foreground lane, the background lane, the ticks. */
export interface RunsTimelineLayout {
  startMs: number;
  endMs: number;
  /** A run still runs: the axis ends now. */
  endsNow: boolean;
  foregroundBars: RunsTimelineBar[];
  backgroundBars: RunsTimelineBar[];
  /** The moments of the ticks between the start and the end. */
  tickMoments: number[];
  /** The smallest detach window of the runs, for the legend; null when no run names one. */
  detachWindowMs: number | null;
}

/** The steps a tick may take: from 10 s to 6 h. */
const TICK_STEPS_MS = [10_000, 30_000, 60_000, 120_000, 300_000, 600_000, 900_000, 1_800_000, 3_600_000, 7_200_000, 21_600_000];
/** The most ticks the axis shows between its ends. */
const MAX_TICK_COUNT = 6;
/** The thinnest bar in percent, so a run of a second still shows. */
const MIN_BAR_PERCENT = 0.6;

/**
 * The runs on one axis: each run's foreground (inside the detach window, then over it) on the upper lane, its job in
 * the background on the lower lane. A run without a start is left out; a running one ends now. Null without any run
 * that has a start.
 */
export const layoutRunsTimeline = (runs: readonly AgentInspectRun[], nowMs: number): RunsTimelineLayout | null => {
  interface Span {
    key: string;
    kind: RunsTimelineBar["kind"];
    startMs: number;
    endMs: number;
    stepId: string | null;
  }
  const spans: Span[] = [];
  let endsNow = false;
  let detachWindowMs: number | null = null;
  runs.forEach((run, position) => {
    const startMs = readTraceMoment(run.startedAt);
    if (startMs === null) return;
    const key = `${run.kind}-${run.backgroundJob?.id ?? run.toolCallMessageId ?? position}`;
    const job = run.backgroundJob;
    const runEndMs = readTraceMoment(run.endedAt);
    const isRunning = runEndMs === null && (job === null ? run.state === "RUNNING" || run.state === null : job.state === "RUNNING");
    if (isRunning) endsNow = true;
    const foregroundMs = run.foregroundMs ?? (job === null ? (runEndMs ?? nowMs) - startMs : 0);
    const foregroundEndMs = startMs + Math.max(0, foregroundMs);
    const windowMs = run.detachWindowMs;
    if (windowMs !== null && windowMs > 0) detachWindowMs = detachWindowMs === null ? windowMs : Math.min(detachWindowMs, windowMs);
    if (windowMs !== null && windowMs > 0 && foregroundMs > windowMs) {
      spans.push({ key: `${key}-in`, kind: "FOREGROUND", startMs, endMs: startMs + windowMs, stepId: run.stepId });
      spans.push({ key: `${key}-over`, kind: "OVER_WINDOW", startMs: startMs + windowMs, endMs: foregroundEndMs, stepId: run.stepId });
    } else if (foregroundMs > 0) {
      spans.push({ key: `${key}-in`, kind: "FOREGROUND", startMs, endMs: foregroundEndMs, stepId: run.stepId });
    }
    if (job !== null) {
      const jobStartMs = readTraceMoment(job.startedAt) ?? foregroundEndMs;
      const jobEndMs = readTraceMoment(job.endedAt) ?? runEndMs ?? (job.state === "RUNNING" ? nowMs : null);
      if (jobEndMs !== null && jobEndMs > jobStartMs) spans.push({ key: `${key}-job`, kind: "BACKGROUND", startMs: jobStartMs, endMs: jobEndMs, stepId: run.stepId });
    }
  });
  if (spans.length === 0) return null;
  const startMs = Math.min(...spans.map((span) => span.startMs));
  const endMs = Math.max(endsNow ? nowMs : 0, ...spans.map((span) => span.endMs));
  const lengthMs = Math.max(1, endMs - startMs);
  const toBar = (span: Span): RunsTimelineBar => {
    const leftPercent = ((span.startMs - startMs) / lengthMs) * 100;
    const widthPercent = Math.max(MIN_BAR_PERCENT, ((span.endMs - span.startMs) / lengthMs) * 100);
    return { ...span, leftPercent, widthPercent: Math.min(widthPercent, 100 - leftPercent) };
  };
  const tickStepMs = TICK_STEPS_MS.find((stepMs) => lengthMs / stepMs <= MAX_TICK_COUNT) ?? TICK_STEPS_MS[TICK_STEPS_MS.length - 1];
  const tickMoments: number[] = [];
  for (let moment = Math.ceil((startMs + 1) / tickStepMs) * tickStepMs; moment < endMs; moment += tickStepMs) {
    // a tick right at an end would cover its label
    if ((moment - startMs) / lengthMs > 0.08 && (endMs - moment) / lengthMs > 0.12) tickMoments.push(moment);
  }
  return {
    startMs,
    endMs,
    endsNow,
    foregroundBars: spans.filter((span) => span.kind !== "BACKGROUND").map(toBar),
    backgroundBars: spans.filter((span) => span.kind === "BACKGROUND").map(toBar),
    tickMoments,
    detachWindowMs,
  };
};

const BAR_CLASS_NAMES: Readonly<Record<RunsTimelineBar["kind"], string>> = {
  FOREGROUND: "bg-brand-emphasis/70",
  OVER_WINDOW: "bg-warning",
  BACKGROUND: "bg-info/60",
};

const TimelineLane = ({ label, bars, onOpenStep, describeBar }: { label: string; bars: RunsTimelineBar[]; onOpenStep: (stepId: string) => void; describeBar: (bar: RunsTimelineBar) => string }) => (
  <>
    <span className="text-[11px] text-muted-foreground">{label}</span>
    <div className="relative h-4 rounded-md bg-muted">
      {bars.map((bar) => {
        const title = describeBar(bar);
        return bar.stepId !== null ? (
          <button
            key={bar.key}
            type="button"
            className={cn("absolute inset-y-0.5 rounded-sm hover:brightness-90 focus-visible:outline-2 focus-visible:outline-ring", BAR_CLASS_NAMES[bar.kind])}
            style={{ left: `${bar.leftPercent}%`, width: `${bar.widthPercent}%` }}
            title={title}
            aria-label={title}
            onClick={() => onOpenStep(bar.stepId as string)}
            data-kind={bar.kind}
          />
        ) : (
          <i key={bar.key} className={cn("absolute inset-y-0.5 rounded-sm", BAR_CLASS_NAMES[bar.kind])} style={{ left: `${bar.leftPercent}%`, width: `${bar.widthPercent}%` }} title={title} data-kind={bar.kind} />
        );
      })}
    </div>
  </>
);

export interface RunsTimelineProps {
  runs: readonly AgentInspectRun[];
  /** The round the list is filtered on; null for all rounds. */
  turnNumber: number | null;
  nowMs: number;
  locale: string | undefined;
  formatDuration: (milliseconds: number) => string;
  onOpenStep: (stepId: string) => void;
}

/**
 * The runs on one timeline, above the list: the foreground of each call (inside its detach window, then over
 * it) and its job in the background, from the first start to the last end (now, while one runs). A bar opens its step.
 */
export const RunsTimeline = ({ runs, turnNumber, nowMs, locale, formatDuration, onOpenStep }: RunsTimelineProps) => {
  const { t } = useTranslate();
  const layout = layoutRunsTimeline(runs, nowMs);
  if (layout === null) return null;
  const clock = new Intl.DateTimeFormat(locale, { timeStyle: "short" });
  const clockWithSeconds = new Intl.DateTimeFormat(locale, { timeStyle: "medium" });
  const roundNumbers = new Set(runs.map((run) => run.turnNumber).filter((number): number is number => number !== null));
  const shownRound = turnNumber ?? (roundNumbers.size === 1 ? [...roundNumbers][0] : null);
  const kindLabel = (kind: RunsTimelineBar["kind"]): string =>
    kind === "BACKGROUND"
      ? t("Background job", { context: "agent-background-jobs" })
      : kind === "OVER_WINDOW"
        ? t("Foreground over the detach window", { context: "agent-runs-timeline" })
        : t("Step in the foreground", { context: "agent-runs-timeline" });
  const describeBar = (bar: RunsTimelineBar): string =>
    `${kindLabel(bar.kind)} · ${clockWithSeconds.format(bar.startMs)} – ${clockWithSeconds.format(bar.endMs)} · ${formatDuration(bar.endMs - bar.startMs)}`;
  const lengthMs = Math.max(1, layout.endMs - layout.startMs);
  return (
    <section className="flex flex-col gap-2 rounded-2xl border bg-card px-4 py-3" data-testid="agent-runs-timeline" aria-label={t("The runs on a timeline", { context: "agent-runs-timeline" })}>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
        <h3 className="text-sm font-bold">
          {shownRound !== null
            ? t("Round %number% on a timeline", { context: "agent-runs-timeline", replacements: { number: shownRound } })
            : t("The runs on a timeline", { context: "agent-runs-timeline" })}
        </h3>
        <span className="flex-1" />
        <span className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-muted-foreground">
          <span className="inline-flex items-center gap-1">
            <i aria-hidden className={cn("size-2.5 rounded-sm", BAR_CLASS_NAMES.FOREGROUND)} />
            {kindLabel("FOREGROUND")}
          </span>
          <span className="inline-flex items-center gap-1">
            <i aria-hidden className={cn("size-2.5 rounded-sm", BAR_CLASS_NAMES.OVER_WINDOW)} />
            {layout.detachWindowMs !== null
              ? t("Foreground over the detach window (%duration%)", { context: "agent-runs-timeline", replacements: { duration: formatDuration(layout.detachWindowMs) } })
              : kindLabel("OVER_WINDOW")}
          </span>
          <span className="inline-flex items-center gap-1">
            <i aria-hidden className={cn("size-2.5 rounded-sm", BAR_CLASS_NAMES.BACKGROUND)} />
            {kindLabel("BACKGROUND")}
          </span>
        </span>
      </div>
      <div className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5">
        <TimelineLane label={t("Foreground", { context: "agent-runs-timeline" })} bars={layout.foregroundBars} onOpenStep={onOpenStep} describeBar={describeBar} />
        <TimelineLane label={t("Background", { context: "agent-runs-timeline" })} bars={layout.backgroundBars} onOpenStep={onOpenStep} describeBar={describeBar} />
        <span />
        <div className="relative h-4 text-[10.5px] text-muted-foreground tabular-nums">
          <span className="absolute left-0">{clockWithSeconds.format(layout.startMs)}</span>
          {layout.tickMoments.map((moment) => (
            <span key={moment} className="absolute hidden -translate-x-1/2 sm:inline" style={{ left: `${((moment - layout.startMs) / lengthMs) * 100}%` }}>
              {clock.format(moment)}
            </span>
          ))}
          <span className="absolute right-0">
            {layout.endsNow
              ? t("now %time%", { context: "agent-runs-timeline", replacements: { time: clockWithSeconds.format(layout.endMs) } })
              : clockWithSeconds.format(layout.endMs)}
          </span>
        </div>
      </div>
    </section>
  );
};
