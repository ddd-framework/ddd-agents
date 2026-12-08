import type { CSSProperties } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import type { ResizableSplit } from "./use-resizable-split";
import styles from "./ResizableSplitHandle.module.scss";

export interface ResizableSplitHandleProps {
  /** The split the handle drives (`useResizableSplit`). */
  split: ResizableSplit;
  /** The accessible name, shown as it comes; default the text key "Resize". */
  label?: string;
  className?: string;
  style?: CSSProperties;
  /** The handle's `data-testid`; default `resizable-split-handle` (two handles on one page take one each). */
  testId?: string;
}

/**
 * A vertical grab strip for `useResizableSplit`: the separator with its keyboard, drag and double-click reset, a thin
 * bar that shows on hover, focus and drag. The host places it on the edge of the part it resizes (in flow between the
 * two parts, or absolutely positioned).
 */
export const ResizableSplitHandle = (props: ResizableSplitHandleProps) => {
  const { split, label, className, style, testId = "resizable-split-handle" } = props;
  return (
    <div
      {...split.separatorProps}
      className={classNames(styles.handle, className)}
      style={style}
      data-dragging={split.isDragging ? "true" : undefined}
      aria-label={label ?? translateText("Resize")}
      data-testid={testId}
    >
      <span className={styles.bar} aria-hidden="true" />
    </div>
  );
};
