import { Icon, Text } from "../../../provider/components";
import { escapePlainTextForText } from "../../../provider/environment";
import { ConnectionChip } from "../../_shared/connections/ConnectionChip";
import type { MailDraftPreviewPayload } from "../mail-draft-preview-payload";
import styles from "./MailDraftPreviewHead.module.scss";

export interface MailDraftPreviewHeadProps {
  preview: MailDraftPreviewPayload;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/** The mail's first lines: the account it goes out from (its chip) and the thread a reply answers. Nothing for an older block. */
export const MailDraftPreviewHead = (props: MailDraftPreviewHeadProps) => {
  const { preview, testId } = props;
  const { connectionName, connectionAddress, from, provider, inReplyToSubject } = preview;
  if (connectionName === null && inReplyToSubject === null) return null;
  return (
    <div className={styles.root}>
      {connectionName !== null ? (
        <ConnectionChip name={connectionName} address={connectionAddress ?? from} provider={provider} testId={`${testId}-connection`} />
      ) : null}
      {inReplyToSubject !== null ? (
        <span className={styles.inReplyTo} data-testid={`${testId}-in-reply-to`}>
          <Icon name="undo" size="small" color="var(--agents-fg-light)" />
          <Text role="caption" color="var(--agents-fg-light)" replacements={{ subject: escapePlainTextForText(inReplyToSubject) }}>
            {"Reply to “%subject%”"}
          </Text>
        </span>
      ) : null}
    </div>
  );
};
