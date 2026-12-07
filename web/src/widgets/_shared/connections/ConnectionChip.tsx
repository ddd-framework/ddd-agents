import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { PROVIDER_MARKS } from "./connection-marks";
import styles from "./connections.module.scss";

export interface ConnectionChipProps {
  /** The connection's name as the owner knows it. */
  name: string;
  /** The connection's provider: its mark (Google, Slack), else a neutral link icon. */
  provider: string | null | undefined;
  /** The mailbox or account address, shown after the name when it differs from it. */
  address?: string | null;
  /** The root's QA test id; the parts are `<testId>-name` and `<testId>-address`. */
  testId: string;
}

/**
 * The account a widget speaks about, as one chip: the provider's mark, the connection's name and its address. Data
 * only: the name and the address are shown as they are, never translated.
 */
export const ConnectionChip = (props: ConnectionChipProps) => {
  const { name, provider, address, testId } = props;
  const ProviderMark = PROVIDER_MARKS[provider ?? ""];
  const shownAddress = address !== null && address !== undefined && address.trim() !== "" && address.trim() !== name.trim() ? address.trim() : null;
  return (
    <span className={styles.chip} data-testid={testId}>
      <span className={styles.providerMark} aria-hidden>
        {ProviderMark ? <ProviderMark className={styles.markGraphic} /> : <Icon name="link" size="small" />}
      </span>
      <Text role="caption" weight="medium" translate={false} ellipsis testId={`${testId}-name`}>
        {escapePlainTextForText(name)}
      </Text>
      {shownAddress !== null ? (
        <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis testId={`${testId}-address`}>
          {escapePlainTextForText(shownAddress)}
        </Text>
      ) : null}
    </span>
  );
};
