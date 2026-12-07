import { useEffect, useState } from "react";
import { translateText } from "../../../provider/environment";
import type { AgentsIconName } from "../../../provider/components";
import { Button, Icon } from "../../../provider/components";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { ContactValueType } from "../ContactValueType/ContactValueType";
import styles from "./ContactValueRow.module.scss";

export interface ContactValueRowProps {
  /** The row's icon (mail, phone, location, …). */
  icon: AgentsIconName;
  /** The value: the person's own data, shown as plain text (never a link, never markup). */
  value: string;
  /** The value's type (`work`, `mobile`, an own label); '' or omitted = none. */
  type?: string;
  /** The value can be copied (an address, a number): a copy button beside it. */
  canCopy?: boolean;
  /** The row's QA test id; the copy button is `<testId>-copy`. */
  testId: string;
}

/** How long the copy button says "Copied". */
const COPIED_MS = 1500;

/** One value of a person (an e-mail, a number, an address) on its own row with its type, and a copy button where it helps. */
export const ContactValueRow = (props: ContactValueRowProps) => {
  const { icon, value, type = "", canCopy = false, testId } = props;
  const [isCopied, setIsCopied] = useState(false);
  useEffect(() => {
    if (!isCopied) return undefined;
    const timer = window.setTimeout(() => setIsCopied(false), COPIED_MS);
    return () => window.clearTimeout(timer);
  }, [isCopied]);
  const copyValue = () => {
    void navigator.clipboard
      ?.writeText(value)
      .then(() => setIsCopied(true))
      .catch(() => undefined);
  };
  return (
    <li className={styles.row} data-testid={testId}>
      <span className={styles.icon} aria-hidden>
        <Icon name={icon} size="small" />
      </span>
      <span className={styles.value}>
        <ModelText role="help" testId={`${testId}-value`}>
          {value}
        </ModelText>
        <ContactValueType type={type} testId={`${testId}-type`} />
      </span>
      {canCopy ? (
        <Button
          size="small"
          variant="muted"
          icon={isCopied ? "check" : "copy"}
          onClick={copyValue}
          ariaLabel={isCopied ? translateText("Copied") : translateText("Copy %value%", { value })}
          testId={`${testId}-copy`}
        />
      ) : null}
    </li>
  );
};
