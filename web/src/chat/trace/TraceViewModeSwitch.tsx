import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { TraceViewMode } from "./trace-types";
import { clampTraceViewMode, resolveAllowedTraceViewModes } from "./trace-view-policy";
import styles from "./trace-steps.module.scss";

export interface TraceViewModeSwitchProps {
  viewMode: TraceViewMode;
  onViewModeChange: (viewMode: TraceViewMode) => void;
  /**
   * The modes on offer, Short first (`traceViewModesOfPolicy` of the conversation's `traceViewPolicy`). With one mode
   * or none the switch is not rendered. Absent: the former rule of `isVerboseAllowed`.
   */
  allowedViewModes?: readonly TraceViewMode[];
  /**
   * @deprecated Pass `allowedViewModes` (from the conversation's `traceViewPolicy`). Kept as the fallback while
   * `allowedViewModes` is absent: the reader may see the verbose view, without it the option is not offered.
   */
  isVerboseAllowed?: boolean;
  isCompact?: boolean;
  className?: string;
}

/**
 * The switch of how much of a turn's trace the chat shows: Short (the result only), Normal (the steps, folded) and,
 * for a reader who may, Verbose (every step open to its details). Arrow keys move between the options.
 */
export const TraceViewModeSwitch = (props: TraceViewModeSwitchProps) => {
  const { viewMode, onViewModeChange, allowedViewModes, isVerboseAllowed = false, isCompact = false, className } = props;
  const offeredViewModes = allowedViewModes ?? resolveAllowedTraceViewModes(null, isVerboseAllowed);
  const labels: Record<TraceViewMode, string> = {
    summary: translateText("Short"),
    normal: translateText("Normal"),
    verbose: translateText("Verbose"),
  };
  const options = offeredViewModes.map((mode) => ({ viewMode: mode, label: labels[mode] }));
  // A reader who lost a mode sees the most detailed allowed one below it chosen.
  const shownViewMode: TraceViewMode = clampTraceViewMode(viewMode, offeredViewModes);
  // The arrow keys choose the neighbour and take the focus along, as in a radio group.
  const moveBy = (offset: number, group: HTMLElement | null) => {
    const position = options.findIndex((option) => option.viewMode === shownViewMode);
    const next = options[(position + offset + options.length) % options.length];
    if (!next) return;
    onViewModeChange(next.viewMode);
    group?.querySelector<HTMLElement>(`[data-view-mode="${next.viewMode}"]`)?.focus();
  };
  // One mode (or none) leaves nothing to choose: no switch.
  if (options.length < 2) return null;
  return (
    <div
      className={classNames(styles.viewModes, isCompact && styles.viewModesCompact, className)}
      role="radiogroup"
      aria-label={translateText("Detail of the steps")}
      data-testid="trace-view-mode-switch"
    >
      {options.map((option) => {
        const isOn = option.viewMode === shownViewMode;
        return (
          <button
            key={option.viewMode}
            type="button"
            role="radio"
            aria-checked={isOn}
            tabIndex={isOn ? 0 : -1}
            className={classNames(styles.viewMode, isOn && (option.viewMode === "verbose" ? styles.viewModeVerboseOn : styles.viewModeOn))}
            data-view-mode={option.viewMode}
            onClick={() => onViewModeChange(option.viewMode)}
            onKeyDown={(event) => {
              if (event.key === "ArrowRight" || event.key === "ArrowDown") {
                event.preventDefault();
                moveBy(1, event.currentTarget.parentElement);
              } else if (event.key === "ArrowLeft" || event.key === "ArrowUp") {
                event.preventDefault();
                moveBy(-1, event.currentTarget.parentElement);
              }
            }}
          >
            {option.viewMode === "verbose" ? <Icon name="code" pixelSize={12} /> : null}
            {option.label}
          </button>
        );
      })}
    </div>
  );
};
