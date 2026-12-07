import { Icon, Text } from "../../../provider/components";
import { WidgetSurface } from "../../_shared/modern";
import { SnapshotAsOf } from "../../_shared/connections/SnapshotAsOf";
import type { MailDraftPreviewPayload } from "../mail-draft-preview-payload";
import { MailDraftPreviewBody } from "../MailDraftPreviewBody/MailDraftPreviewBody";
import styles from "./MailDraftPreviewAwaitingApproval.module.scss";

export interface MailDraftPreviewAwaitingApprovalProps {
  preview: MailDraftPreviewPayload;
  /** The widget's root QA test id; the parts are `<testId>-<part>`. */
  testId: string;
}

/**
 * The mail of a run without the owner, bound to its approval request: the mail with the "Awaiting approval" chip and
 * the note that it goes out only after a person approved exactly this mail. No button: the approval is answered where
 * approvals are answered.
 */
export const MailDraftPreviewAwaitingApproval = (props: MailDraftPreviewAwaitingApprovalProps) => {
  const { preview, testId } = props;
  const approvalRequestId = preview.binding?.approvalRequestId ?? null;
  return (
    <WidgetSurface testId={testId}>
      <div className={styles.root}>
        <MailDraftPreviewBody preview={preview} testId={testId} />
        <div className={styles.note} role="status" data-testid={`${testId}-awaiting-approval`}>
          <Icon name="info" size="small" color="var(--agents-fg-light)" />
          {approvalRequestId !== null ? (
            <Text role="help" replacements={{ approvalRequestId }}>
              {"Approval request #%approvalRequestId%: the mail goes out only after a person approves it, exactly as shown."}
            </Text>
          ) : (
            <Text role="help">This step waits for a person's approval.</Text>
          )}
        </div>
        <SnapshotAsOf readAt={preview.binding?.readAt ?? null} testId={`${testId}-as-of`} />
      </div>
    </WidgetSurface>
  );
};
