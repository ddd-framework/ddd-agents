import { Text } from "../../../provider/components";
import { ModelText } from "../../../kit/ModelText/ModelText";
import styles from "./MailDraftPreviewField.module.scss";

export interface MailDraftPreviewFieldProps {
  /** The label, a text key ("To", "Subject"). */
  label: string;
  /** The value as written (addresses, the subject): data, never translated. */
  value: string;
  testId: string;
}

/** One header row of the mail: the label in the first grid column, the value in the second. */
export const MailDraftPreviewField = (props: MailDraftPreviewFieldProps) => {
  const { label, value, testId } = props;
  return (
    <div className={styles.field} data-testid={testId}>
      <dt>
        <Text role="help" color="var(--agents-fg-light)">
          {label}
        </Text>
      </dt>
      <dd className={styles.fieldValue}>
        <ModelText role="help" weight="medium">
          {value}
        </ModelText>
      </dd>
    </div>
  );
};
