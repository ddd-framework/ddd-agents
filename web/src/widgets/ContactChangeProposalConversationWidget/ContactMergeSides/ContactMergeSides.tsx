import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ModelText } from "../../../kit/ModelText/ModelText";
import { CONTACT_FIELD_NAME } from "../../ContactCardConversationWidget/shared/contact-values";
import type { ContactFieldValue, ContactMergeSide } from "../shared/contact-change-proposal-payload";
import type { ContactTypedValue } from "../../ContactCardConversationWidget/shared/contact-card-payload";
import { ContactValueType } from "../../ContactCardConversationWidget/ContactValueType/ContactValueType";
import styles from "./ContactMergeSides.module.scss";

export interface ContactMergeSidesProps {
  /** The person merged away: deleted after the merge. */
  donor: ContactMergeSide;
  /** The person that stays, with what it takes over. */
  survivor: ContactMergeSide;
  /** What the merge loses. */
  losses: ContactFieldValue[];
  /** The widget's root test id; the tiles are `-donor` and `-survivor`, the losses `-losses`. */
  testId: string;
}

/** The first e-mail or number of a side with its type, else its organization: the line under its name. */
const firstValueOf = (side: ContactMergeSide): ContactTypedValue | null =>
  side.emailAddresses[0] ?? side.phoneNumbers[0] ?? (side.organization !== null ? { value: side.organization, type: "" } : null);

/**
 * A merge as two tiles: the donor (deleted afterwards) → the survivor with what it takes over, then what is lost.
 * Every value is the person's own data; the field names and the interface lines are text keys.
 */
export const ContactMergeSides = (props: ContactMergeSidesProps) => {
  const { donor, survivor, losses, testId } = props;
  const texts = useAgentsTexts();
  const donorLine = firstValueOf(donor);
  const survivorLine = firstValueOf(survivor);
  const fieldNameOf = (field: string): string => escapePlainTextForText(texts.translate(CONTACT_FIELD_NAME[field] ?? field));
  return (
    <div className={styles.root}>
      <div className={styles.sides}>
        <div className={styles.side} data-side="donor" data-testid={`${testId}-donor`}>
          <ModelText role="help" weight="bold">
            {donor.name}
          </ModelText>
          {donorLine !== null ? (
            <span className={styles.line}>
              <ModelText role="caption" color="var(--agents-fg-light)">
                {donorLine.value}
              </ModelText>
              <ContactValueType type={donorLine.type} testId={`${testId}-donor-type`} />
            </span>
          ) : null}
          <Text role="caption" color="var(--agents-danger-500)">
            Deleted after the merge
          </Text>
        </div>
        <span className={styles.arrow} aria-hidden>
          <Icon name="branch" size="small" />
        </span>
        <div className={styles.side} data-side="survivor" data-testid={`${testId}-survivor`}>
          <ModelText role="help" weight="bold">
            {survivor.name}
          </ModelText>
          {survivorLine !== null ? (
            <span className={styles.line}>
              <ModelText role="caption" color="var(--agents-fg-light)">
                {survivorLine.value}
              </ModelText>
              <ContactValueType type={survivorLine.type} testId={`${testId}-survivor-type`} />
            </span>
          ) : null}
          {survivor.gains.length > 0 ? (
            <>
              <Text role="caption" color="var(--agents-fg-light)">
                Stays and takes over:
              </Text>
              <ul className={styles.gains}>
                {survivor.gains.map((gain, index) => (
                  <li key={`${gain.field}-${index}`} className={styles.gain} data-testid={`${testId}-survivor-gain-${index}`}>
                    <Text role="caption" replacements={{ field: fieldNameOf(gain.field), value: escapePlainTextForText(gain.value) }}>
                      {"+ %field%: %value%"}
                    </Text>
                  </li>
                ))}
              </ul>
            </>
          ) : (
            <Text role="caption" color="var(--agents-fg-light)">
              Stays as it is
            </Text>
          )}
        </div>
      </div>
      <div className={styles.losses} data-testid={`${testId}-losses`}>
        {losses.length === 0 ? (
          <Text role="caption" color="var(--agents-fg-light)">
            Nothing is lost.
          </Text>
        ) : (
          losses.map((loss, index) =>
            loss.field === "photo" ? (
              <Text key={`${loss.field}-${index}`} role="caption" testId={`${testId}-loss-${index}`}>
                {"Lost: the donor's photo (the survivor keeps its own)"}
              </Text>
            ) : (
              <Text
                key={`${loss.field}-${index}`}
                role="caption"
                replacements={{ field: fieldNameOf(loss.field), value: escapePlainTextForText(loss.value) }}
                testId={`${testId}-loss-${index}`}
              >
                {"Lost: %field% “%value%”"}
              </Text>
            ),
          )
        )}
      </div>
    </div>
  );
};
