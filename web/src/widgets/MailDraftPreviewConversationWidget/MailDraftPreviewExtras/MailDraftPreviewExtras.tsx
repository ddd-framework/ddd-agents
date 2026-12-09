import { useState } from "react";
import { useAgentsOwnerSettings } from "../../../provider/AgentsProvider";
import { Icon, Text } from "../../../provider/components";
import type { AgentsIconName } from "../../../provider/components/types";
import { escapePlainTextForText } from "../../../provider/environment";
import { textKey } from "../../../provider/text-key";
import { useIsEmailWidgetRender } from "../../../renderer/ConversationWidgetRenderContext";
import { formatMailAttachmentSize } from "../../_shared/mail/mail-values";
import type { MailDraftPreviewAttachment, MailDraftPreviewPayload } from "../mail-draft-preview-payload";
import styles from "./MailDraftPreviewExtras.module.scss";

export interface MailDraftPreviewExtrasProps {
  preview: MailDraftPreviewPayload;
  /** The widget's root test id; the parts are `<testId>-<part>`. */
  testId: string;
}

const iconOfAttachment = (attachment: MailDraftPreviewAttachment): AgentsIconName => {
  if (attachment.mimeType === "message/rfc822") return "mail";
  if (attachment.mimeType?.startsWith("image/")) return "image";
  return "file";
};

/**
 * The backend's container labels of a file (`AgentConnectionMailAttachmentFileSourceService::CONTAINER_LABEL`,
 * `AgentConnectionChatFileSourceService::CONTAINER_LABEL`: English, "<kind>, <place>"): the kind is translated, the
 * place (a connection's name) stays as written.
 */
const KNOWN_ORIGIN_KINDS: ReadonlyArray<{ prefix: string; textKey: string }> = [
  { prefix: "Mail attachment, ", textKey: textKey("Mail attachment, %place%") },
  { prefix: "Chat file, ", textKey: textKey("Chat file, %place%") },
];

/** The line under a file: where it comes from (data as written, a known kind translated), else the kind of its origin. */
const OriginLine = (props: { attachment: MailDraftPreviewAttachment; testId: string }) => {
  const { attachment, testId } = props;
  const knownKind = attachment.originLabel !== null ? KNOWN_ORIGIN_KINDS.find((kind) => attachment.originLabel!.startsWith(kind.prefix)) : undefined;
  if (knownKind !== undefined && attachment.originLabel !== null) {
    return (
      <Text role="caption" color="var(--agents-fg-light)" replacements={{ place: attachment.originLabel.slice(knownKind.prefix.length) }} ellipsis testId={testId}>
        {knownKind.textKey}
      </Text>
    );
  }
  if (attachment.originLabel !== null) {
    return (
      <Text role="caption" color="var(--agents-fg-light)" translate={false} ellipsis testId={testId}>
        {escapePlainTextForText(attachment.originLabel)}
      </Text>
    );
  }
  return (
    <Text role="caption" color="var(--agents-fg-light)" testId={testId}>
      {attachment.origin === "FORWARDED" ? textKey("From the forwarded mail") : textKey("Attached file")}
    </Text>
  );
};

/**
 * What the mail carries besides its text, in the order the recipient reads it (AV-25 / AV-26): the signature appended
 * once (its text form, under its own line "Signature, once, above the quote"), the forwarded mail quoted below (folded
 * after a few lines), then the files as rows — icon, name, type and size, where each comes from — under the count and
 * the total size. Names and facts only: nothing is opened or loaded. Renders nothing for a mail without any of them.
 */
export const MailDraftPreviewExtras = (props: MailDraftPreviewExtrasProps) => {
  const { preview, testId } = props;
  const { locale } = useAgentsOwnerSettings();
  const isEmailRender = useIsEmailWidgetRender();
  const [isQuoteExpanded, setIsQuoteExpanded] = useState(false);
  const { attachments, signatureText, quotedText, fromAddress } = preview;
  if (attachments.length === 0 && signatureText === null && quotedText === null) return null;
  const knownSizes = attachments.filter((attachment) => attachment.sizeBytes !== null);
  const totalBytes = knownSizes.reduce((total, attachment) => total + (attachment.sizeBytes ?? 0), 0);
  const quoteLines = quotedText?.split("\n") ?? [];
  const isQuoteFoldable = quoteLines.length > 8 && !isEmailRender;
  const shownQuote = isQuoteFoldable && !isQuoteExpanded ? quoteLines.slice(0, 8).join("\n") : (quotedText ?? "");
  return (
    <div className={styles.extras} data-testid={`${testId}-extras`}>
      {signatureText !== null ? (
        <div className={styles.signature} data-testid={`${testId}-signature`}>
          <span className={styles.signatureHead}>
            <Icon name="edit" size="small" color="var(--agents-fg-light)" />
            <Text role="caption" weight="medium">
              {textKey("Signature")}
            </Text>
            <Text role="caption" color="var(--agents-fg-light)">
              {quotedText !== null ? textKey("Appended once, above the quote") : textKey("Appended once")}
            </Text>
            {fromAddress !== null ? (
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {escapePlainTextForText(fromAddress)}
              </Text>
            ) : null}
          </span>
          <pre className={styles.signatureText} data-testid={`${testId}-signature-text`}>
            {signatureText}
          </pre>
        </div>
      ) : null}
      {quotedText !== null ? (
        <div className={styles.quote} data-testid={`${testId}-quote`}>
          <Text role="caption" weight="medium" color="var(--agents-fg-light)">
            {textKey("Forwarded mail")}
          </Text>
          <pre className={styles.quoteText} data-testid={`${testId}-quote-text`}>
            {shownQuote}
          </pre>
          {isQuoteFoldable ? (
            <button
              type="button"
              className={styles.quoteToggle}
              aria-expanded={isQuoteExpanded}
              onClick={() => setIsQuoteExpanded((wasExpanded) => !wasExpanded)}
              data-testid={`${testId}-quote-toggle`}
            >
              <Text role="caption" weight="medium" color="var(--agents-fg-light)">
                {isQuoteExpanded ? "Show less" : "Show more"}
              </Text>
            </button>
          ) : null}
        </div>
      ) : null}
      {attachments.length > 0 ? (
        <div className={styles.attachments} data-testid={`${testId}-attachments`}>
          <span className={styles.attachmentsHead}>
            <Icon name="file" size="small" color="var(--agents-fg-light)" />
            <Text
              role="caption"
              weight="medium"
              replacements={{ count: attachments.length }}
              context={attachments.length === 1 ? "one" : "other"}
              testId={`${testId}-attachments-count`}
            >
              {"%count% attachment"}
            </Text>
            {knownSizes.length > 0 ? (
              <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                {formatMailAttachmentSize(totalBytes, locale || undefined)}
              </Text>
            ) : null}
          </span>
          <ul className={styles.attachmentList}>
            {attachments.map((attachment, attachmentIndex) => (
              <li
                key={`${attachmentIndex}-${attachment.fileName}`}
                className={styles.attachment}
                data-testid={`${testId}-attachment-${attachmentIndex}`}
                data-attachment-origin={attachment.origin}
              >
                <Icon name={iconOfAttachment(attachment)} size="small" color="var(--agents-fg-light)" />
                <span className={styles.attachmentText}>
                  <Text role="help" weight="medium" translate={false} ellipsis>
                    {escapePlainTextForText(attachment.fileName)}
                  </Text>
                  {attachment.sizeBytes !== null ? (
                    <Text role="caption" color="var(--agents-fg-light)" translate={false}>
                      {formatMailAttachmentSize(attachment.sizeBytes, locale || undefined)}
                    </Text>
                  ) : null}
                </span>
                <span className={styles.attachmentOrigin}>
                  <OriginLine attachment={attachment} testId={`${testId}-attachment-${attachmentIndex}-origin`} />
                </span>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </div>
  );
};
