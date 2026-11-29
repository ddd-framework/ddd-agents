import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeTraceEffort, describeTraceModelName, useTraceFormat } from "./trace-format";
import { TraceLink } from "./trace-parts";
import type { TraceLinkComponent, TraceTurnTotals } from "./trace-types";
import styles from "./trace-steps.module.scss";

export interface TurnMetaLineProps extends TraceTurnTotals {
  /** The turn's model in words, when the host has the server's wording; default: derived from `modelName`. */
  modelLabel?: string | null;
  /** A chip for where the turn stands ("waits for approval"), already in the reader's language. */
  stateLabel?: string | null;
  stateTone?: "neutral" | "warning" | "danger";
  /** Opens what the model was sent at this turn's call (the context composition). */
  onOpenContext?: () => void;
  contextHref?: string | null;
  /** Opens the turn in the analysis view. */
  onOpenAnalysis?: () => void;
  analysisHref?: string | null;
  linkComponent?: TraceLinkComponent;
  formatCost?: (costInUsd: number) => string;
  isCompact?: boolean;
  /** Further chips of the host before the links. */
  children?: ReactNode;
  className?: string;
}

/**
 * The figures of a turn in one line, as the verbose view shows them under the steps: model and effort, tokens with
 * the share read from the cache, cost, duration, a chip for the turn's state, and the links "What the model saw" and
 * "Open in analysis". A figure that is not given is left out.
 */
export const TurnMetaLine = (props: TurnMetaLineProps) => {
  const {
    modelName,
    modelLabel,
    effort,
    inputTokens,
    outputTokens,
    cachePercent,
    costInUsd,
    durationMs,
    stateLabel,
    stateTone = "warning",
    onOpenContext,
    contextHref,
    onOpenAnalysis,
    analysisHref,
    linkComponent,
    formatCost,
    isCompact = false,
    children,
    className,
  } = props;
  const format = useTraceFormat();
  const hasTokens = inputTokens != null || outputTokens != null;
  const tokens = hasTokens ? translateText("%count% tokens", { count: format.count((inputTokens ?? 0) + (outputTokens ?? 0)) }) : null;
  const cache = cachePercent != null ? translateText("%percent% % cached", { percent: format.number(Math.round(cachePercent)) }) : null;
  const tokensAndCache = [tokens, cache].filter(Boolean).join(" · ");
  return (
    <div className={classNames(styles.metaLine, isCompact && styles.metaLineCompact, className)} data-testid="trace-turn-meta">
      {modelName ? (
        <span className={classNames(styles.pill, styles.pillModel)} title={modelName}>
          <Icon name="model" pixelSize={12} className={styles.pillIcon} />
          {[modelLabel ?? describeTraceModelName(modelName), describeTraceEffort(effort)].filter(Boolean).join(" · ")}
        </span>
      ) : null}
      {tokensAndCache !== "" ? <span className={styles.pill}>{tokensAndCache}</span> : null}
      {costInUsd != null ? (
        <span className={styles.pill}>
          <Icon name="cost" pixelSize={12} className={styles.pillIcon} />
          {(formatCost ?? format.cost)(costInUsd)}
        </span>
      ) : null}
      {durationMs != null ? (
        <span className={styles.pill}>
          <Icon name="stepWaiting" pixelSize={12} className={styles.pillIcon} />
          {format.duration(durationMs)}
        </span>
      ) : null}
      {stateLabel ? (
        <span className={classNames(styles.pill, stateTone === "warning" && styles.pillWarning, stateTone === "danger" && styles.pillDanger)}>
          {stateLabel}
        </span>
      ) : null}
      {children}
      <span className={styles.metaGrow} />
      {/* the two links wrap as one unit, right-aligned: never one of them alone on a line */}
      <span className={styles.metaLinks} data-testid="trace-turn-meta-links">
        <TraceLink href={contextHref} onClick={onOpenContext} linkComponent={linkComponent}>
          <Icon name="code" pixelSize={13} />
          {translateText("What the model saw")}
        </TraceLink>
        <TraceLink href={analysisHref} onClick={onOpenAnalysis} linkComponent={linkComponent}>
          <Icon name="external" pixelSize={13} />
          {translateText("Open in analysis")}
        </TraceLink>
      </span>
    </div>
  );
};
