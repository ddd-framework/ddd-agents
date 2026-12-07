import { Text } from "../../../provider/components";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { findContactValueTypeKey } from "../shared/contact-values";
import styles from "./ContactValueType.module.scss";

export interface ContactValueTypeProps {
  /** The value's type as the provider stores it (`work`, `mobile`, an own label); '' renders nothing. */
  type: string;
  testId?: string;
}

/**
 * The type of one value (Work, Mobile, Home …) as a small muted label: a standard type translated, the owner's own
 * label as written (plain text).
 */
export const ContactValueType = (props: ContactValueTypeProps) => {
  const { type, testId } = props;
  const trimmedType = type.trim();
  if (trimmedType === "") return null;
  const typeKey = findContactValueTypeKey(trimmedType);
  return (
    <span className={styles.type} data-testid={testId}>
      {typeKey !== null ? (
        <Text role="caption" color="var(--agents-fg-light)">
          {typeKey}
        </Text>
      ) : (
        <ModelText role="caption" color="var(--agents-fg-light)">
          {trimmedType}
        </ModelText>
      )}
    </span>
  );
};
