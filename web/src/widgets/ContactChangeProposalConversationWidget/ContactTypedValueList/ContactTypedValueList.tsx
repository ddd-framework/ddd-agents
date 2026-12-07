import { ModelText } from "../../../kit/ModelText/ModelText";
import { ContactValueType } from "../../ContactCardConversationWidget/ContactValueType/ContactValueType";
import type { ContactTypedValue } from "../../ContactCardConversationWidget/shared/contact-card-payload";
import styles from "./ContactTypedValueList.module.scss";

export interface ContactTypedValueListProps {
  values: ContactTypedValue[];
  /** Emphasis of the values (the new side of a change). */
  weight?: "medium";
  /** The list's QA test id; each value is `-<index>` with its type `-<index>-type`. */
  testId?: string;
}

/** Several values of one field, each with its type (Work, Mobile …): the person's data as written, the types as labels. */
export const ContactTypedValueList = (props: ContactTypedValueListProps) => {
  const { values, weight, testId } = props;
  return (
    <span className={styles.list} data-testid={testId}>
      {values.map((typedValue, index) => (
        <span key={`${index}-${typedValue.value}`} className={styles.entry}>
          <ModelText role="help" weight={weight} testId={testId !== undefined ? `${testId}-${index}` : undefined}>
            {typedValue.value}
          </ModelText>
          <ContactValueType type={typedValue.type} testId={testId !== undefined ? `${testId}-${index}-type` : undefined} />
        </span>
      ))}
    </span>
  );
};
