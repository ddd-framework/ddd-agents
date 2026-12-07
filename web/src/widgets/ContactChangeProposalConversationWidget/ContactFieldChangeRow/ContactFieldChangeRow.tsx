import { useAgentsOwnerSettings, useAgentsTexts } from "../../../provider/AgentsProvider";
import { Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { CONTACT_FIELD_NAME, formatContactBirthday } from "../../ContactCardConversationWidget/shared/contact-values";
import type { ContactFieldChange } from "../shared/contact-change-proposal-payload";
import { ContactTypedValueList } from "../ContactTypedValueList/ContactTypedValueList";
import styles from "./ContactFieldChangeRow.module.scss";

export interface ContactFieldChangeRowProps {
  change: ContactFieldChange;
  /** An emptied value is shown as "(empty)" after the arrow (a change); false for a delete, which names only what goes. */
  showsEmptyAfter?: boolean;
  /** The row's QA test id (`contact-change-proposal-widget-change-<field>`); the values are `-before` and `-after`. */
  testId: string;
}

/**
 * One field of a person: its name, the value that goes (struck) and the value that comes (marked). A create shows only
 * the new value, a delete only the old one; an emptied field says so. A typed list shows each value with its type.
 * Values are the person's own data, never translated.
 */
export const ContactFieldChangeRow = (props: ContactFieldChangeRowProps) => {
  const { change, showsEmptyAfter = true, testId } = props;
  const texts = useAgentsTexts();
  const { dateLocale, locale } = useAgentsOwnerSettings();
  const showValue = (value: string) => (change.field === "birthday" ? formatContactBirthday(value, dateLocale || locale || undefined) : value);
  const fieldName = CONTACT_FIELD_NAME[change.field] ?? null;
  return (
    <div className={styles.row} data-field={change.field} data-testid={testId}>
      <dt className={styles.name}>
        {fieldName !== null ? (
          <Text role="help" color="var(--agents-fg-light)" translate={false}>
            {escapePlainTextForText(texts.translate(fieldName))}
          </Text>
        ) : (
          <ModelText role="help" color="var(--agents-fg-light)">
            {change.field}
          </ModelText>
        )}
      </dt>
      <dd className={styles.values}>
        {change.before !== "" ? (
          <span className={styles.before} data-testid={`${testId}-before`}>
            {change.beforeValues !== null ? (
              <ContactTypedValueList values={change.beforeValues} testId={`${testId}-before-value`} />
            ) : (
              <ModelText role="help">{showValue(change.before)}</ModelText>
            )}
          </span>
        ) : null}
        {change.before !== "" && (change.after !== "" || showsEmptyAfter) ? (
          <span className={styles.arrow} aria-hidden>
            →
          </span>
        ) : null}
        {change.after !== "" ? (
          <span className={styles.after} data-testid={`${testId}-after`}>
            {change.afterValues !== null ? (
              <ContactTypedValueList values={change.afterValues} weight="medium" testId={`${testId}-after-value`} />
            ) : (
              <ModelText role="help" weight="medium">
                {showValue(change.after)}
              </ModelText>
            )}
          </span>
        ) : !showsEmptyAfter ? null : (
          <span data-testid={`${testId}-after`}>
            <Text role="help" color="var(--agents-fg-light)">
              (empty)
            </Text>
          </span>
        )}
      </dd>
    </div>
  );
};
