import { type KeyboardEvent, type ReactNode, useId } from "react";
import { classNames } from "../../../provider/class-names";
import styles from "./PrimaryActionButton.module.scss";

export interface PrimaryActionButtonProps {
  /** What a click, Enter or Space does. */
  onActivate: () => void;
  /** The verb read before the button's name ("Preview"), visually hidden inside it; already translated. */
  actionLabel: string;
  /** The element holding the visible name (inside the button): the accessible name is the verb and this element. */
  nameId: string;
  /** The element holding the description (facts, a state), read after the name. */
  descriptionId?: string;
  /** Layout of the content (grid or flex); the button itself only resets the native look and adds hover and focus. */
  className?: string;
  testId?: string;
  children: ReactNode;
}

/**
 * The main target of a row or chip (its picture and text) as ONE native button, beside the row's other buttons, never
 * around them, and never around a live region (an alert sits outside). Its accessible name is the visible text, led by
 * a hidden verb, so nothing visible is hidden from a screen reader. Enter and Space activate it on key down (the native
 * activation is prevented, so a press acts once); pointer cursor, hover tint and the inset focus ring are design tokens.
 */
export const PrimaryActionButton = (props: PrimaryActionButtonProps) => {
  const { onActivate, actionLabel, nameId, descriptionId, className, testId, children } = props;
  const actionLabelId = useId();
  const activateOnEnterOrSpace = (event: KeyboardEvent<HTMLButtonElement>) => {
    if (event.key !== "Enter" && event.key !== " ") return;
    event.preventDefault();
    if (!event.repeat) onActivate();
  };
  return (
    <button
      type="button"
      className={classNames(styles.primaryAction, className)}
      onClick={onActivate}
      onKeyDown={activateOnEnterOrSpace}
      aria-labelledby={`${actionLabelId} ${nameId}`}
      aria-describedby={descriptionId}
      data-testid={testId}
    >
      <span id={actionLabelId} className={styles.actionLabel}>
        {actionLabel}
      </span>
      {children}
    </button>
  );
};
