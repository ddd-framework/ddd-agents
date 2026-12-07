import type { ReactNode } from "react";
import type { AgentsIconName } from "../../../provider/components";
import { Icon } from "../../../provider/components";
import styles from "./connections.module.scss";

export interface ConnectionWidgetMessageProps {
  /** `empty` (nothing to show), `error` (a read failed: role alert), `info` (a fact, e.g. cannot be read here). */
  kind: "empty" | "error" | "info";
  /** The line: a `Text` (translated) the caller renders. */
  children: ReactNode;
  /** An action beside the line (a retry button). */
  action?: ReactNode;
  testId: string;
}

const MESSAGE_ICONS: Readonly<Record<ConnectionWidgetMessageProps["kind"], AgentsIconName>> = {
  empty: "info",
  error: "warning",
  info: "info",
};

/** The empty, error and info line every connection widget shows in the same way (icon, line, optional action). */
export const ConnectionWidgetMessage = (props: ConnectionWidgetMessageProps) => {
  const { kind, children, action, testId } = props;
  return (
    <div className={styles.message} data-kind={kind} role={kind === "error" ? "alert" : undefined} data-testid={testId}>
      <Icon name={MESSAGE_ICONS[kind]} size="small" />
      <div className={styles.messageText}>{children}</div>
      {action ?? null}
    </div>
  );
};
