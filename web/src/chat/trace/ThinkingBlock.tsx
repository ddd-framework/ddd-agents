import { translateText } from "../../provider/environment";
import { ToolStepRow } from "./ToolStepRow";
import { useTraceFormat } from "./trace-format";
import styles from "./trace-steps.module.scss";

export interface ThinkingBlockProps {
  /** How long the model thought. */
  durationMs?: number | null;
  /** Reasoning tokens of the call. */
  reasoningTokens?: number | null;
  /** A summary of the reasoning, where the provider returned one; with it the row opens. */
  summary?: string | null;
  /** The model is thinking right now. */
  isRunning?: boolean;
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  isCompact?: boolean;
}

/**
 * The thinking of the model as one quiet row: "Thought · 4.0 s · 1.2K tokens", collapsed. It opens a summary when
 * the provider returned one; the reasoning itself is never shown.
 */
export const ThinkingBlock = (props: ThinkingBlockProps) => {
  const { durationMs, reasoningTokens, summary, isRunning = false, isOpen, defaultOpen, onOpenChange, isCompact } = props;
  const format = useTraceFormat();
  const figures = [
    durationMs != null ? format.duration(durationMs) : null,
    reasoningTokens != null && reasoningTokens > 0 ? translateText("%count% tokens", { count: format.count(reasoningTokens) }) : null,
  ].filter((figure): figure is string => figure !== null);
  return (
    <ToolStepRow
      icon="thinking"
      state={isRunning ? "running" : undefined}
      variant="thinking"
      label={isRunning ? translateText("Thinking…") : translateText("Thought")}
      meta={figures.length > 0 ? figures.join(" · ") : undefined}
      isOpen={isOpen}
      defaultOpen={defaultOpen}
      onOpenChange={onOpenChange}
      isCompact={isCompact}
      testId="trace-thinking"
    >
      {summary ? (
        <div className={styles.panel}>
          <div className={styles.code} style={{ paddingTop: 10, fontFamily: "inherit", fontStyle: "normal" }}>
            {summary}
          </div>
        </div>
      ) : null}
    </ToolStepRow>
  );
};
