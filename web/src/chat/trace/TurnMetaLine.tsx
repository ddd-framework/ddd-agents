import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeModelCallCount } from "./trace-counts";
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
 * The figures of a turn in one line, as the verbose view shows them under the steps: model and effort, the context of
 * the last model call, the model calls with their tokens added up, the share read from the cache, cost, duration, a
 * chip for the turn's state, and the links "What the model saw" and "Open in analysis". One model call: one pill of
 * its context and cache. Without the model call count or the last call's context: one pill of the summed tokens and
 * the cache, as before. A figure that is not given is left out.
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
    modelCallCount,
    newestModelCallInputTokens,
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
  const summedTokens = (inputTokens ?? 0) + (outputTokens ?? 0);
  const cache = cachePercent != null ? translateText("%percent% % cached", { percent: format.number(Math.round(cachePercent)) }) : null;
  // With the model call count and the context of the last call the line tells the context apart from the sum over
  // all calls (every call sends the whole context again); without them it keeps the one pill of tokens and cache.
  const knowsContext = hasTokens && modelCallCount != null && modelCallCount > 0 && newestModelCallInputTokens != null;
  const context = knowsContext ? translateText("Context %count% tokens", { count: format.number(newestModelCallInputTokens) }) : null;
  const contextTitle = translateText("What the model read on its last call of this turn");
  let tokenPills: ReactNode;
  if (knowsContext && modelCallCount === 1) {
    tokenPills = (
      <span className={styles.pill} title={contextTitle} data-testid="trace-turn-meta-context">
        {[context, cache].filter(Boolean).join(" · ")}
      </span>
    );
  } else if (knowsContext) {
    tokenPills = (
      <>
        <span className={styles.pill} title={contextTitle} data-testid="trace-turn-meta-context">
          {context}
        </span>
        <span
          className={styles.pill}
          title={translateText("Input and output of all model calls added up; every call sends the whole context again")}
          data-testid="trace-turn-meta-total"
        >
          {describeModelCallCount(modelCallCount, format)} · {translateText("%count% tokens in total", { count: format.number(summedTokens) })}
        </span>
        {cache !== null ? <span className={styles.pill}>{cache}</span> : null}
      </>
    );
  } else {
    const tokens = hasTokens ? translateText("%count% tokens", { count: format.count(summedTokens) }) : null;
    const tokensAndCache = [tokens, cache].filter(Boolean).join(" · ");
    tokenPills = tokensAndCache !== "" ? <span className={styles.pill}>{tokensAndCache}</span> : null;
  }
  return (
    <div className={classNames(styles.metaLine, isCompact && styles.metaLineCompact, className)} data-testid="trace-turn-meta">
      {modelName ? (
        <span className={classNames(styles.pill, styles.pillModel)} title={modelName}>
          <Icon name="model" pixelSize={12} className={styles.pillIcon} />
          {[modelLabel ?? describeTraceModelName(modelName), describeTraceEffort(effort)].filter(Boolean).join(" · ")}
        </span>
      ) : null}
      {tokenPills}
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
