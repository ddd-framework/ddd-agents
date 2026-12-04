import { type ReactNode, useState } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { formatTraceClock, readTraceMoment, useTraceFormat } from "./trace-format";
import { useTraceNow } from "./trace-parts";
import type { TraceViewMode } from "./trace-types";
import styles from "./trace-steps.module.scss";

export interface RunStatusLineProps {
  /** When the turn started: a server date-time, an ISO date-time or a moment in ms. The clock ticks from it. */
  startedAt?: string | number | null;
  /** What the agent does right now, in words ("reads the rides"). Default: "Working". */
  statusText?: string | null;
  /** `verbose` adds the tokens and the cost. Default `normal`. */
  viewMode?: TraceViewMode;
  /** Tokens of the turn so far (verbose). */
  tokens?: number | null;
  /** Cost of the turn so far (verbose). */
  costInUsd?: number | null;
  formatCost?: (costInUsd: number) => string;
  /** Stops the turn; without it no Stop button. A promise keeps the button disabled until it settles. */
  onStop?: () => void | Promise<void>;
  /** The stop was asked for and the turn winds down: the line says so, the button is off. */
  isStopping?: boolean;
  /** Further content on the right of the line. */
  children?: ReactNode;
  className?: string;
}

/**
 * The status line of a running turn: a spinner, "Working · 0:42" ticking from the turn's start, in the verbose view
 * the tokens and the cost so far, and a Stop button.
 */
export const RunStatusLine = (props: RunStatusLineProps) => {
  const { startedAt, statusText, viewMode = "normal", tokens, costInUsd, formatCost, onStop, isStopping = false, children, className } = props;
  const format = useTraceFormat();
  const now = useTraceNow(true);
  const [isStopPending, setIsStopPending] = useState(false);
  const startedAtMoment = typeof startedAt === "number" ? startedAt : readTraceMoment(startedAt);
  const showsStopping = isStopping || isStopPending;

  const figures = [
    startedAtMoment !== null ? formatTraceClock(now - startedAtMoment) : null,
    // before the first model call answers there is nothing to count: "0 tokens · $0.00" would read as a fault
    viewMode === "verbose" && tokens != null && tokens > 0 ? translateText("%count% tokens in total", { count: format.count(tokens) }) : null,
    viewMode === "verbose" && costInUsd != null && costInUsd > 0 ? (formatCost ?? format.cost)(costInUsd) : null,
  ].filter((figure): figure is string => figure !== null);

  const handleStop = async () => {
    if (!onStop) return;
    setIsStopPending(true);
    try {
      await onStop();
    } finally {
      setIsStopPending(false);
    }
  };

  return (
    <div className={classNames(styles.statusLine, className)} role="status" data-testid="trace-run-status">
      <span className={styles.spinner} aria-hidden />
      <span className={styles.statusText}>
        <span className={styles.statusWord}>{showsStopping ? translateText("Stopping…") : (statusText ?? translateText("Working"))}</span>
        {figures.length > 0 ? ` · ${figures.join(" · ")}` : null}
      </span>
      <span className={styles.metaGrow} />
      {children}
      {onStop ? (
        <button type="button" className={styles.stopButton} disabled={showsStopping} onClick={() => void handleStop()}>
          <span className={styles.stopSquare} aria-hidden />
          {translateText("Stop")}
        </button>
      ) : null}
    </div>
  );
};
