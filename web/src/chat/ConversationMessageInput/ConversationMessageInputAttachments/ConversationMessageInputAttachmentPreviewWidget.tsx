import { Button, Icon, ProgressBar, Text } from "../../../provider/components";
import React from "react";
import styles from "./ConversationMessageInputAttachmentPreviewWidget.module.scss";
import { classNames } from "../../../provider/class-names";
import { convertBytesToSizeString } from "./convert-bytes-to-size-string";
import { useAgentsTexts } from "../../../provider/AgentsProvider";
import { MiddleEllipsisText } from "../../phone/middle-ellipsis";
import { useAgentsPhoneLayout } from "../../phone/phone-layout";

export type ConversationMessageInputAttachmentUploadStatus = "uploading" | "uploaded" | "failed";

/**
 * Presentational shape of one attachment above the chat input. The host's attachment state
 * (e.g. `useAgentChatAttachments`' `AgentChatAttachment`) is a superset of this.
 */
export type ConversationMessageInputAttachmentPreview = {
  attachmentId: string;
  /** Data-URI of the image — renders the thumbnail card. Absent → generic file card. */
  previewImageSrc?: string;
  /** Generic-card fields (image cards show the thumbnail instead). */
  fileName?: string;
  fileSizeBytes?: number;
  mimeType?: string;
  uploadStatus: ConversationMessageInputAttachmentUploadStatus;
  /** 0-100; only meaningful while `uploadStatus` is "uploading". */
  uploadProgressPercent: number;
};

export interface ConversationMessageInputAttachmentPreviewWidgetProps {
  attachment: ConversationMessageInputAttachmentPreview;
  /**
   * The card's bin — the host drops the attachment (and discards its in-flight upload result). Omitted → no bin: a
   * read-only card (e.g. a sent message's echo of a non-image file).
   */
  onRemove?: () => void;
  /** Uploads a failed file again: on a phone its row shows "try again" beside the remove button. */
  onRetry?: () => void;
  testId?: string;
}

/**
 * One attachment card above the chat input: an image thumbnail (or a generic name/type/size card
 * for future non-image types), an upload progress bar while the media-library upload runs, a
 * failed state, and a bin that is always in view to remove it (only when the host passes `onRemove`).
 *
 * While uploading, a white caption with a black shadow sits over the image bottom:
 * "Uploading (45%)..." while bytes are still going out, "Processing..." once all bytes are sent
 * (progress 100%) but the media-library call hasn't resolved — the bar goes indeterminate for that
 * stretch. Both disappear when the upload settles.
 */
export const ConversationMessageInputAttachmentPreviewWidget = (
  props: ConversationMessageInputAttachmentPreviewWidgetProps,
) => {
  const { attachment, onRemove, onRetry, testId = "chat-input-attachment" } = props;
  const texts = useAgentsTexts();
  const isPhoneLayout = useAgentsPhoneLayout();

  const isUploading = attachment.uploadStatus === "uploading";
  const hasFailed = attachment.uploadStatus === "failed";
  // All bytes sent, but the media-library call hasn't resolved yet.
  const isProcessingAfterUpload = isUploading && attachment.uploadProgressPercent >= 100;
  const fileTypeLabel = attachment.mimeType?.split("/").pop()?.toUpperCase();

  if (isPhoneLayout) {
    // The phone layout: a 44 px row — a 32 px tile, the name on one line cut in the middle, its size or state under it,
    // "try again" for a failed file and the remove button, each 32 px drawn in a 44 px target.
    const fileName = attachment.fileName ?? "";
    const sizeText = attachment.fileSizeBytes ? convertBytesToSizeString(attachment.fileSizeBytes) : "";
    const stateText = hasFailed
      ? texts.translate("Not uploaded")
      : isUploading
        ? `${attachment.uploadProgressPercent} %`
        : sizeText;
    return (
      <div
        className={classNames(styles.phoneRow, { [styles.phoneRowFailed]: hasFailed })}
        role="group"
        aria-label={stateText === "" ? fileName : `${fileName}, ${stateText}`}
        data-testid={`${testId}-card`}
        data-upload-status={attachment.uploadStatus}
      >
        <span className={styles.phoneTile} aria-hidden>
          {attachment.previewImageSrc ? (
            <img className={styles.phoneThumbnail} src={attachment.previewImageSrc} alt="" />
          ) : (
            <Icon name={attachment.mimeType?.startsWith("image/") ? "image" : "file"} pixelSize={16} />
          )}
        </span>
        <span className={styles.phoneFacts}>
          <MiddleEllipsisText text={fileName} className={styles.phoneName} />
          <span className={styles.phoneState} data-testid={`${testId}-state`}>
            {stateText}
          </span>
          {isUploading ? (
            <span className={styles.phoneProgress} data-testid={`${testId}-upload-progress`}>
              <ProgressBar
                value={attachment.uploadProgressPercent}
                indeterminate={!(attachment.uploadProgressPercent > 0 && !isProcessingAfterUpload)}
                color="var(--agents-primary-500)"
                height="3px"
              />
            </span>
          ) : null}
        </span>
        {hasFailed && onRetry !== undefined ? (
          <button
            type="button"
            className={styles.phoneAction}
            aria-label={texts.translate("Upload %fileName% again", { fileName })}
            title={texts.translate("Try again")}
            onClick={onRetry}
            data-testid={`${testId}-retry-button`}
          >
            <Icon name="refresh" pixelSize={16} />
          </button>
        ) : null}
        {onRemove !== undefined ? (
          <button
            type="button"
            className={styles.phoneAction}
            aria-label={texts.translate("Remove %fileName%", { fileName })}
            title={texts.translate("Remove file")}
            onClick={onRemove}
            data-testid={`${testId}-remove-button`}
          >
            <Icon name="close" pixelSize={16} />
          </button>
        ) : null}
      </div>
    );
  }

  return (
    <div
      className={classNames(styles.card, {
        [styles.cardFailed]: hasFailed,
        [styles.cardGenericFile]: !attachment.previewImageSrc,
      })}
      data-testid={`${testId}-card`}
    >
      {attachment.previewImageSrc ? (
        <img className={styles.thumbnail} src={attachment.previewImageSrc} alt={attachment.fileName ?? ""} />
      ) : (
        <div className={styles.fileFacts}>
          <Text role="help" color="var(--agents-fg)" textWrap="nowrap" translate={false}>
            {attachment.fileName ?? ""}
          </Text>
          <Text role="caption" color="var(--agents-fg-light)" textWrap="nowrap" translate={false}>
            {[fileTypeLabel, attachment.fileSizeBytes ? convertBytesToSizeString(attachment.fileSizeBytes) : undefined]
              .filter(Boolean)
              .join(" • ")}
          </Text>
        </div>
      )}
      {isUploading && (
        <div className={styles.uploadProgress} data-testid={`${testId}-upload-progress`}>
          <Text
            className={styles.uploadStatusCaption}
            role="caption"
            color="var(--agents-neutral-000)"
            replacements={{ uploadProgressPercent: `${attachment.uploadProgressPercent}%` }}
            testId={`${testId}-upload-status`}
          >
            {isProcessingAfterUpload ? "Processing..." : "Uploading (%uploadProgressPercent%)..."}
          </Text>
          <ProgressBar
            value={attachment.uploadProgressPercent}
            indeterminate={!(attachment.uploadProgressPercent > 0 && !isProcessingAfterUpload)}
            color="var(--agents-primary-500)"
            height="4px"
          />
        </div>
      )}
      {hasFailed && (
        <Text
          className={styles.failedCaption}
          role="caption"
          color="var(--agents-danger-500)"
          testId={`${testId}-failed-caption`}
        >
          Upload failed
        </Text>
      )}
      {/* Own holder because the component library's Button puts `className` on the inner <button>, not on its
          in-flow wrapper span — the holder is what actually positions the bin. */}
      {onRemove !== undefined && (
        <span className={styles.removeButtonHolder}>
          <Button
            className={styles.removeButton}
            variant="muted"
            size="small"
            icon="trash"
            ariaLabel={texts.translate("Remove file")}
            onClick={onRemove}
            testId={`${testId}-remove-button`}
            rounded
          />
        </span>
      )}
    </div>
  );
};
