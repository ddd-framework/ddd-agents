import { type ReactNode, useId } from "react";
import { classNames } from "../../provider/class-names";
import { Icon, type AgentsIconName } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { TraceChevron, TraceStateIcon, useTraceDisclosure } from "./trace-parts";
import type { TraceStepState } from "./trace-types";
import styles from "./trace-steps.module.scss";

export interface ToolStepRowProps {
  /** The lead icon of the row. */
  icon?: AgentsIconName;
  /** A lead element of the host's own in place of the icon. */
  iconSlot?: ReactNode;
  /**
   * Where the step stands. `running` and `waiting` always show in the lead (a spinner, a clock); `done` and `failed`
   * stand in place of the icon only with `showsStateInLead`, else a failed step marks its meta.
   */
  state?: TraceStepState;
  /** The state's icon stands in place of the lead icon, whatever the state (a sub-agent's row). */
  showsStateInLead?: boolean;
  /** The verb or the narrated line; already in the reader's language. */
  label: string;
  /** `regular` for a narrated sentence, `strong` for a verb or a tool name. Default `strong`. */
  labelWeight?: "strong" | "regular";
  /** The object of the step (a command, a path, a query); it gives way first when the row is too narrow. */
  target?: ReactNode;
  /** `code` sets the object in monospaced text, `text` as a quiet sentence (a narrated line, an error). Default `code`. */
  targetKind?: "code" | "text";
  /** The chips of the records the step names (`EntityChip`). */
  chips?: ReactNode;
  /** The model called the tool through `call_tool`: a quiet mark right of the label says so (the one place it is said). */
  deliveredThroughCallTool?: boolean;
  /** What stands on the right: a duration, a count, a badge. */
  meta?: ReactNode;
  /** `fold` for the head of a group, `thinking` for the thinking row, `waiting` for a row that waits. Default `step`. */
  variant?: "step" | "fold" | "thinking" | "waiting";
  /** The detail of the step. With it the row is a disclosure: a button that opens and closes it. */
  children?: ReactNode;
  /** The detail without the indented body around it (a nested list of rows brings its own). */
  hasPlainBody?: boolean;
  /** Controls the disclosure; without it the row keeps its own state, starting at `defaultOpen`. */
  isOpen?: boolean;
  defaultOpen?: boolean;
  onOpenChange?: (isOpen: boolean) => void;
  /** The row is narrow (a floating panel): tighter paddings. */
  isCompact?: boolean;
  className?: string;
  testId?: string;
  /** The server's id of the row's step: the anchor a plan item scrolls to (`focusTraceStep`). */
  anchorId?: string | null;
}

/**
 * One calm line of a turn's trace: an icon, a verb or a narrated line, the object in monospaced text, the chips of the
 * records it names and its figures on the right. With children it is a disclosure (a button with `aria-expanded` over
 * the whole row, opened by click, Enter or Space) that shows them below; the chips stay links of their own.
 */
export const ToolStepRow = (props: ToolStepRowProps) => {
  const {
    icon,
    iconSlot,
    state,
    showsStateInLead = false,
    label,
    labelWeight = "strong",
    target,
    targetKind = "code",
    chips,
    deliveredThroughCallTool = false,
    meta,
    variant = "step",
    children,
    hasPlainBody = false,
    isOpen,
    defaultOpen = false,
    onOpenChange,
    isCompact = false,
    className,
    testId,
    anchorId,
  } = props;
  const hasDetail = children !== undefined && children !== null && children !== false;
  const [shownIsOpen, toggle] = useTraceDisclosure(isOpen, defaultOpen, onOpenChange);
  const bodyId = useId();

  const hasTarget = target !== undefined && target !== null && target !== "";
  const showsState = state !== undefined && (showsStateInLead || state === "running" || state === "waiting");
  const lead = showsState ? (
    <TraceStateIcon state={state} />
  ) : (
    (iconSlot ?? (icon ? <Icon name={icon} pixelSize={15} className={styles.rowIcon} /> : null))
  );
  const rowClassName = classNames(
    styles.row,
    hasDetail && styles.rowInteractive,
    hasDetail && shownIsOpen && styles.rowOpen,
    variant === "fold" && styles.rowFold,
    variant === "thinking" && styles.rowThinking,
    variant === "waiting" && styles.rowWaiting,
    className,
  );
  const content = (
    <>
      {lead}
      <span className={classNames(styles.label, labelWeight === "regular" && styles.labelRegular, (hasTarget || Boolean(chips)) && styles.labelLead)}>
        {label}
      </span>
      {deliveredThroughCallTool ? (
        <span className={styles.viaCallTool} title={translateText("The model called this tool through call_tool")} data-testid="trace-via-call-tool">
          {translateText("via call_tool")}
        </span>
      ) : null}
      {chips ? <span className={styles.chips}>{chips}</span> : null}
      {hasTarget ? <span className={classNames(styles.target, targetKind === "text" && styles.targetText)}>{target}</span> : null}
      {meta !== undefined || hasDetail ? (
        <span className={styles.meta}>
          {!showsState && state === "failed" ? <TraceStateIcon state="failed" size={13} /> : null}
          {meta}
          {hasDetail ? <TraceChevron isOpen={shownIsOpen} /> : null}
        </span>
      ) : null}
    </>
  );

  return (
    <div className={classNames(styles.anchor, isCompact && styles.compact)} data-testid={testId} data-trace-row={variant} data-trace-step-anchor={anchorId ?? undefined}>
      <div className={rowClassName}>
        {hasDetail ? (
          // The toggle covers the row; the chips (links) lie above it, so a link in a row is never inside a button.
          <button
            type="button"
            className={styles.rowToggle}
            aria-expanded={shownIsOpen}
            aria-controls={bodyId}
            aria-label={typeof target === "string" && target !== "" ? `${label} ${target}` : label}
            onClick={toggle}
          />
        ) : null}
        {content}
      </div>
      {hasDetail && shownIsOpen ? (
        <div id={bodyId} className={hasPlainBody ? undefined : styles.body}>
          {children}
        </div>
      ) : null}
    </div>
  );
};
