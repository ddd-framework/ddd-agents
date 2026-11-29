import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { useTraceFormat } from "./trace-format";
import styles from "./trace-steps.module.scss";

export interface ContextRingProps {
  /** The share of the context window in use, 0–100. */
  percent: number;
  /** Tokens in the context and the window's size, named in the label when given. */
  usedTokens?: number | null;
  contextWindowTokens?: number | null;
  /** The figure beside the ring ("71 %"). Default true. */
  showsPercent?: boolean;
  /** Edge length of the ring in px. Default 26. */
  size?: number;
  /** Opens what fills the context; with it the ring is a button. */
  onClick?: () => void;
  className?: string;
}

/**
 * How full the model's context window is, as a ring with its percentage. It names itself to assistive technology
 * ("Context 71 % full"), turns amber from 80 % and red from 95 %, and is a button when a click handler is given.
 */
export const ContextRing = (props: ContextRingProps) => {
  const { percent, usedTokens, contextWindowTokens, showsPercent = true, size = 26, onClick, className } = props;
  const format = useTraceFormat();
  const shownPercent = Math.round(Math.min(100, Math.max(0, Number.isFinite(percent) ? percent : 0)));
  const strokeWidth = Math.max(3, Math.round(size / 7));
  const radius = (size - strokeWidth) / 2;
  const circumference = 2 * Math.PI * radius;
  const label =
    usedTokens != null && contextWindowTokens != null
      ? translateText("Context %percent% % full (%used% of %total% tokens)", {
          percent: shownPercent,
          used: format.count(usedTokens),
          total: format.count(contextWindowTokens),
        })
      : translateText("Context %percent% % full", { percent: shownPercent });
  const content = (
    <>
      <svg className={styles.ringSvg} width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden>
        <circle className={styles.ringTrack} cx={size / 2} cy={size / 2} r={radius} strokeWidth={strokeWidth} />
        <circle
          className={classNames(styles.ringArc, shownPercent >= 95 ? styles.ringArcFull : shownPercent >= 80 && styles.ringArcHigh)}
          cx={size / 2}
          cy={size / 2}
          r={radius}
          strokeWidth={strokeWidth}
          strokeDasharray={`${(circumference * shownPercent) / 100} ${circumference}`}
        />
      </svg>
      {showsPercent ? <span aria-hidden>{shownPercent} %</span> : null}
    </>
  );
  if (onClick) {
    return (
      <button
        type="button"
        className={classNames(styles.ring, styles.ringInteractive, className)}
        aria-label={label}
        title={label}
        onClick={onClick}
        data-testid="trace-context-ring"
      >
        {content}
      </button>
    );
  }
  return (
    <span className={classNames(styles.ring, className)} role="img" aria-label={label} title={label} data-testid="trace-context-ring">
      {content}
    </span>
  );
};
