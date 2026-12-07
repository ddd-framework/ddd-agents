import { Icon } from "../../../provider/components";
import { CAPABILITY_PRODUCT_MARKS } from "./connection-marks";
import { CONNECTION_CAPABILITY_ICON } from "./connection-values";
import styles from "./connections.module.scss";

export interface CapabilityMarkProps {
  /** The connection's provider (GOOGLE, …): a provider with product marks shows its product (Gmail, Calendar, …). */
  provider: string | null | undefined;
  /** MAIL, CALENDAR, CONTACTS, FILES, CHAT or MESSAGING. */
  capability: string;
  testId?: string;
}

/** A capability's mark: the provider's product mark (Gmail for MAIL on Google), else the capability's neutral icon. */
export const CapabilityMark = (props: CapabilityMarkProps) => {
  const { provider, capability, testId } = props;
  const ProductMark = CAPABILITY_PRODUCT_MARKS[provider ?? ""]?.[capability];
  return (
    <span className={styles.capabilityMark} data-testid={testId} aria-hidden>
      {ProductMark ? <ProductMark className={styles.markGraphic} /> : <Icon name={CONNECTION_CAPABILITY_ICON[capability] ?? "link"} size="small" />}
    </span>
  );
};
