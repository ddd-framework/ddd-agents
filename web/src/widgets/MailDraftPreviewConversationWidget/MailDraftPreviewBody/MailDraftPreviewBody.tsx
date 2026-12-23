import { type ReactNode, useEffect, useRef, useState } from "react";
import { classNames } from "../../../provider/class-names";
import { Icon, Markdown, Text } from "../../../provider/components";
import type { AgentsMarkdownComponents } from "../../../provider/components/types";
import { escapePlainTextForText } from "../../../provider/environment";
import { AgentsLink } from "../../../provider/link-navigation";
import { textKey } from "../../../provider/text-key";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";
import { WidgetStatusChip } from "../../_shared/modern";
import { SnapshotAsOf } from "../../_shared/connections/SnapshotAsOf";
import { MailDraftPreviewField } from "../MailDraftPreviewField/MailDraftPreviewField";
import { MailDraftPreviewExtras } from "../MailDraftPreviewExtras/MailDraftPreviewExtras";
import { MailDraftPreviewHead } from "../MailDraftPreviewHead/MailDraftPreviewHead";
import type { MailDraftPreviewPayload } from "../mail-draft-preview-payload";
import styles from "./MailDraftPreviewBody.module.scss";

/**
 * An image in the mail body (model text) shows as its alt text: a remote image would load in the owner's browser (a
 * tracking pixel an injected instruction could plant), and the sent mail carries none either.
 */
const ImageAsAltText = (props: { alt?: unknown; children?: ReactNode }) => <span>{typeof props.alt === "string" ? props.alt : ""}</span>;

const MAIL_BODY_MARKDOWN_COMPONENTS: AgentsMarkdownComponents = { img: ImageAsAltText };

/** The height the body folds to; a body only slightly taller is shown whole. */
const BODY_FOLD_HEIGHT_PX = 240;
const BODY_FOLD_TOLERANCE_PX = 24;

/**
 * Whether the body is taller than the fold — measured on the element, again whenever its size changes (a narrower pane
 * makes a body taller).
 */
const useIsBodyFoldable = (bodyText: string) => {
  const bodyRef = useRef<HTMLDivElement>(null);
  const [isFoldable, setIsFoldable] = useState(false);
  useEffect(() => {
    const body = bodyRef.current;
    if (!body) {
      setIsFoldable(false);
      return undefined;
    }
    const measureBody = () => setIsFoldable(body.scrollHeight > BODY_FOLD_HEIGHT_PX + BODY_FOLD_TOLERANCE_PX);
    measureBody();
    if (typeof ResizeObserver === "undefined") return undefined;
    const resizeObserver = new ResizeObserver(measureBody);
    resizeObserver.observe(body);
    return () => resizeObserver.disconnect();
  }, [bodyText]);
  return { bodyRef, isFoldable };
};

export interface MailDraftPreviewBodyProps {
  preview: MailDraftPreviewPayload;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
  /** Draw the head (connection chip, reply line) here; false inside the step shell, which draws it beside the state. */
  showsHead?: boolean;
}

/**
 * The mail itself, as a mail program heads it: the connection's chip (or, in an older block, the From row), the thread
 * a reply answers, To / Cc / Bcc / Subject with the state chip beside them ("Sent" with its moment, "Saved as draft",
 * "Awaiting approval"), a hairline, then the body as markdown (a long body folds with "Show more"). A saved draft ends
 * with the line that nothing was sent and the link to the draft. Since 0.43.0 the send-as address (when not the
 * connection's own), the signature appended once, the forwarded mail and the files follow the body
 * ({@link MailDraftPreviewExtras}). No button: the caller adds the send or the step's Run
 * and Discard. Inside a step that was discarded, expired, replaced or failed the mail is dimmed (the shell's state).
 */
export const MailDraftPreviewBody = (props: MailDraftPreviewBodyProps) => {
  const { preview, testId, showsHead = true } = props;
  const isEmailRender = useIsEmailWidgetRender();
  const [isExpanded, setIsExpanded] = useState(false);
  const { bodyRef, isFoldable } = useIsBodyFoldable(preview.bodyText);
  const { status, from, connectionName, sentAt, draftWebLink, to, cc, bcc, subject, bodyText, binding } = preview;
  const isSent = status === "SENT";
  const isSaved = status === "SAVED";
  const isAwaitingApproval = status === "DRAFT" && binding !== null && binding.stepConfirmationId === null && binding.approvalRequestId !== null;
  const isFolded = isFoldable && !isExpanded && !isEmailRender;
  return (
    <div className={styles.root} data-mail-status={status}>
      {showsHead ? <MailDraftPreviewHead preview={preview} testId={testId} /> : null}
      <div className={styles.header}>
        <dl className={styles.fields}>
          {connectionName === null && from !== "" ? <MailDraftPreviewField label={textKey("From", "mail-header")} value={from} testId={`${testId}-from`} /> : null}
          {preview.fromAddress !== null ? <MailDraftPreviewField label={textKey("Send as")} value={preview.fromAddress} testId={`${testId}-send-as`} /> : null}
          <MailDraftPreviewField label={textKey("To", "mail-header")} value={to.join(", ")} testId={`${testId}-to`} />
          {cc.length > 0 ? <MailDraftPreviewField label={textKey("Cc", "mail-header")} value={cc.join(", ")} testId={`${testId}-cc`} /> : null}
          {bcc.length > 0 ? <MailDraftPreviewField label={textKey("Bcc", "mail-header")} value={bcc.join(", ")} testId={`${testId}-bcc`} /> : null}
          {subject !== "" ? <MailDraftPreviewField label={textKey("Subject", "mail-header")} value={subject} testId={`${testId}-subject`} /> : null}
        </dl>
        {isSent ? (
          <span className={styles.sentState}>
            <span data-testid={`${testId}-sent`}>
              <WidgetStatusChip tone="success">{textKey("Sent")}</WidgetStatusChip>
            </span>
            <SnapshotAsOf readAt={sentAt} testId={`${testId}-as-of`} />
          </span>
        ) : null}
        {isSaved ? (
          <span className={styles.sentState} data-testid={`${testId}-saved`}>
            <WidgetStatusChip tone="success">{textKey("Saved as draft")}</WidgetStatusChip>
          </span>
        ) : null}
        {isAwaitingApproval ? (
          <span className={styles.sentState} data-testid={`${testId}-awaiting-approval-chip`}>
            <WidgetStatusChip tone="warning">{textKey("Awaiting approval")}</WidgetStatusChip>
          </span>
        ) : null}
      </div>
      {bodyText.trim() !== "" ? (
        <div className={styles.bodySection}>
          <div
            ref={bodyRef}
            className={classNames(styles.body, isFolded && styles.bodyFolded)}
            style={isFolded ? { maxHeight: BODY_FOLD_HEIGHT_PX } : undefined}
            data-testid={`${testId}-body`}
          >
            <Markdown markdown={bodyText} translate={false} components={MAIL_BODY_MARKDOWN_COMPONENTS} />
          </div>
          {isFoldable && !isEmailRender ? (
            <button
              type="button"
              className={styles.foldToggle}
              aria-expanded={isExpanded}
              onClick={() => setIsExpanded((wasExpanded) => !wasExpanded)}
              data-testid={`${testId}-fold-toggle`}
            >
              <Text role="caption" weight="medium" color="var(--agents-fg-light)">
                {isExpanded ? "Show less" : "Show more"}
              </Text>
            </button>
          ) : null}
        </div>
      ) : null}
      <MailDraftPreviewExtras preview={preview} testId={testId} />
      {isSaved ? (
        <div className={styles.savedFooter}>
          <Text role="caption" color="var(--agents-fg-light)" testId={`${testId}-saved-note`}>
            In the mailbox drafts. Nothing was sent.
          </Text>
          {draftWebLink !== null ? (
            <AgentsLink href={draftWebLink} className={styles.open} data-testid={`${testId}-open`}>
              <Icon name="external" size="small" />
              <Text role="caption" weight="medium" color="var(--agents-fg-cta, var(--agents-fg))">
                Open in the mailbox
              </Text>
            </AgentsLink>
          ) : null}
        </div>
      ) : null}
    </div>
  );
};
