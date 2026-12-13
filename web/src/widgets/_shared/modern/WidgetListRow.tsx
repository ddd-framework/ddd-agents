import { Text } from "../../../provider/components";
import { classNames } from "../../../provider/class-names";
import { type ReactNode, useId } from "react";
import { PrimaryActionButton } from "../primary-action/PrimaryActionButton";
import styles from "./WidgetListRow.module.scss";

/** The row's main action on its leading picture and its text (one button); the trailing actions stay their own buttons. */
export interface WidgetListRowPrimaryAction {
  onActivate: () => void;
  /**
   * The verb before the title in the accessible name ("Preview" → "Preview report.pdf"), already translated; the meta
   * is the button's description.
   */
  actionLabel: string;
  testId?: string;
}

export interface WidgetListRowProps {
  /** Business content in the owner's language (no translation). */
  title: ReactNode;
  meta?: ReactNode;
  leading?: ReactNode;
  trailing?: ReactNode;
  /** Makes the row a native button (keyboard and screen reader included); never an onClick on a div. */
  onClick?: () => void;
  /**
   * Makes the leading picture and the text ONE button beside the trailing actions (a file row's preview); ignored
   * with `onClick`, which makes the whole row the button.
   */
  primaryAction?: WidgetListRowPrimaryAction;
  /**
   * A line under the title and meta that is never part of a `primaryAction` button: an alert or another live region
   * (a failed action), which must not sit inside a button. Not shown with `onClick` (the whole row is the button).
   */
  note?: ReactNode;
  className?: string;
  testId?: string;
}

/** One row of a list inside a widget surface: title over muted meta, hairline-divided. */
export const WidgetListRow = (props: WidgetListRowProps) => {
  const { title, meta, leading, trailing, onClick, primaryAction, note, className, testId } = props;
  const titleId = useId();
  const metaId = useId();
  const rowClassName = classNames(
    styles.row,
    leading === undefined && styles.withoutLeading,
    onClick && styles.clickable,
    className,
  );
  // the ids name the title and the meta for a primary action's button (wrappers without a box of their own)
  const text = (
    <span className={styles.text}>
      <span id={titleId} className={styles.labelPart}>
        <Text role="body" weight="bold" translate={false}>
          {title}
        </Text>
      </span>
      {meta ? (
        <span id={metaId} className={styles.labelPart}>
          <Text role="caption" color="var(--agents-fg-light)" translate={false}>
            {meta}
          </Text>
        </span>
      ) : null}
    </span>
  );
  const notePart = note ? (
    <span className={classNames(styles.note, leading === undefined && styles.noteWithoutLeading)}>{note}</span>
  ) : null;
  const trailingPart = trailing ? <span className={styles.trailing}>{trailing}</span> : <span />;
  const content = (
    <>
      {leading}
      {text}
      {trailingPart}
    </>
  );
  if (onClick) {
    return (
      <button type="button" className={rowClassName} onClick={onClick} data-testid={testId}>
        {content}
      </button>
    );
  }
  if (primaryAction) {
    return (
      <div className={rowClassName} data-testid={testId}>
        <PrimaryActionButton
          onActivate={primaryAction.onActivate}
          actionLabel={primaryAction.actionLabel}
          nameId={titleId}
          descriptionId={meta ? metaId : undefined}
          className={classNames(styles.primaryAction, leading === undefined && styles.primaryActionWithoutLeading)}
          testId={primaryAction.testId}
        >
          {leading}
          {text}
        </PrimaryActionButton>
        {trailingPart}
        {notePart}
      </div>
    );
  }
  return (
    <div className={rowClassName} data-testid={testId}>
      {content}
      {notePart}
    </div>
  );
};
