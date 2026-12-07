import { type ReactElement, type ReactNode, useCallback, useRef, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { AgentChatPartTooltipRenderer } from "../parts/chat-part-tooltip";
import styles from "../parts/chat-parts.module.scss";
import { useDismissableLayer } from "../parts/use-dismissable-layer";
import type { TraceViewMode } from "./trace-types";
import { clampTraceViewMode } from "./trace-view-policy";

export interface TraceViewModeMenuProps {
  viewMode: TraceViewMode;
  onViewModeChange: (viewMode: TraceViewMode) => void;
  /** The modes on offer, Short first (`traceViewModesOfPolicy` of the conversation's `traceViewPolicy`); with one or none nothing is rendered. */
  viewModes: readonly TraceViewMode[];
  /** The icon of the button; default the package icon `steps`. */
  icon?: ReactNode;
  className?: string;
  /** The host's tooltip around the button (its label: "Detail of the steps: …"); default the native `title`. */
  renderTooltip?: AgentChatPartTooltipRenderer;
}

/**
 * The trace view switch (Short / Normal / Verbose) in its compact form for a top bar with little room: a round icon
 * button named after the mode shown, opening the choice as a menu. A wide bar shows `TraceViewModeSwitch` instead; both
 * offer the same modes.
 */
export const TraceViewModeMenu = ({ viewMode, onViewModeChange, viewModes, icon, className, renderTooltip }: TraceViewModeMenuProps) => {
  const [isOpen, setOpen] = useState(false);
  const anchorRef = useRef<HTMLDivElement>(null);
  const close = useCallback(() => setOpen(false), []);
  useDismissableLayer(anchorRef, isOpen, close);
  if (viewModes.length < 2) return null;
  const labels: Record<TraceViewMode, string> = {
    summary: translateText("Short"),
    normal: translateText("Normal"),
    verbose: translateText("Verbose"),
  };
  const shownViewMode = clampTraceViewMode(viewMode, viewModes);
  const heading = translateText("Detail of the steps");
  const label = `${heading}: ${labels[shownViewMode]}`;
  const trigger: ReactElement = (
    <button
      type="button"
      className={classNames(styles.trigger, styles.triggerRound)}
      aria-label={label}
      title={renderTooltip ? undefined : label}
      aria-haspopup="menu"
      aria-expanded={isOpen}
      data-testid="trace-view-mode-menu"
      onClick={() => setOpen((open) => !open)}
    >
      {icon ?? <Icon name="steps" pixelSize={16} />}
    </button>
  );
  return (
    <div ref={anchorRef} className={classNames(styles.anchor, className)}>
      {renderTooltip ? renderTooltip(trigger, label) : trigger}
      {isOpen ? (
        <div className={classNames(styles.layer, styles.layerNarrow)} role="menu" aria-label={heading}>
          <p className={styles.layerHeading}>{heading}</p>
          {viewModes.map((mode) => (
            <button
              key={mode}
              type="button"
              role="menuitemradio"
              aria-checked={mode === shownViewMode}
              className={classNames(styles.option, mode === shownViewMode && styles.optionCurrent)}
              data-view-mode={mode}
              onClick={() => {
                onViewModeChange(mode);
                setOpen(false);
              }}
            >
              <span className={classNames(styles.optionMark, mode !== shownViewMode && styles.optionMarkHidden)}>
                <Icon name="check" pixelSize={14} />
              </span>
              {labels[mode]}
            </button>
          ))}
        </div>
      ) : null}
    </div>
  );
};
