import type { KeyboardEvent, ReactNode } from "react";
import { classNames } from "../../../provider/class-names";
import styles from "./PrimaryActionButton.module.scss";

export interface PrimaryActionButtonProps {
  /** What a click, Enter or Space does. */
  onActivate: () => void;
  /** The control's accessible name (its content is the visible picture and text, e.g. "Preview report.pdf"). */
  ariaLabel: string;
  /** Layout of the content (grid or flex); the button itself only resets the native look and adds hover and focus. */
  className?: string;
  testId?: string;
  children: ReactNode;
}

/**
 * The main target of a row or chip (its picture and text) as ONE native button, beside the row's other buttons, never
 * around them. Enter and Space activate it on key down (the native activation is prevented, so a press acts once);
 * pointer cursor, the hover tint and the inset focus ring come from the design tokens.
 */
export const PrimaryActionButton = ({ onActivate, ariaLabel, className, testId, children }: PrimaryActionButtonProps) => {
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
      aria-label={ariaLabel}
      data-testid={testId}
    >
      {children}
    </button>
  );
};
