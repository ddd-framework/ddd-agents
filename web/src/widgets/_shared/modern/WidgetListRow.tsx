import { Text } from "../../../provider/components";
import { classNames } from "../../../provider/class-names";
import type { ReactNode } from "react";
import { PrimaryActionButton } from "../primary-action/PrimaryActionButton";
import styles from "./WidgetListRow.module.scss";

/** The row's main action on its leading picture and its text (one button); the trailing actions stay their own buttons. */
export interface WidgetListRowPrimaryAction {
  onActivate: () => void;
  /** The accessible name, e.g. "Preview report.pdf". */
  ariaLabel: string;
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
  className?: string;
  testId?: string;
}

/** One row of a list inside a widget surface: title over muted meta, hairline-divided. */
export const WidgetListRow = (props: WidgetListRowProps) => {
  const { title, meta, leading, trailing, onClick, primaryAction, className, testId } = props;
  const rowClassName = classNames(
    styles.row,
    leading === undefined && styles.withoutLeading,
    onClick && styles.clickable,
    className,
  );
  const text = (
    <span className={styles.text}>
      <Text role="body" weight="bold" translate={false}>
        {title}
      </Text>
      {meta ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false}>
          {meta}
        </Text>
      ) : null}
    </span>
  );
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
          ariaLabel={primaryAction.ariaLabel}
          className={classNames(styles.primaryAction, leading === undefined && styles.primaryActionWithoutLeading)}
          testId={primaryAction.testId}
        >
          {leading}
          {text}
        </PrimaryActionButton>
        {trailingPart}
      </div>
    );
  }
  return (
    <div className={rowClassName} data-testid={testId}>
      {content}
    </div>
  );
};
