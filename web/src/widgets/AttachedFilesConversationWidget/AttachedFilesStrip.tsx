import { Icon, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { useScopedAgentsDesignLanguage } from "../../provider/design-language";
import { translateText } from "../../provider/environment";
import { useState } from "react";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useFilePictureUrl, useFilePreviewAgentSpaceKey } from "../_shared/file-preview-source";
import { driveFileCanvasTargetOf } from "../DriveFilesConversationWidget/shared/drive-file-canvas-openers";
import { FileViewer } from "../FileViewer/FileViewer";
import { type AttachedFile, type AttachedFilesStatusLine, type AttachedFileUpload, attachedFileUploadProgressOf } from "./attached-files";
import { splitAttachedFilesIntoPicturesAndFiles } from "./attached-files-gallery-layout";
import { AttachedFilesComposerTiles, AttachedFilesStatusLineView, useUploadingStateText } from "./AttachedFilesComposerTiles";
import { AttachedFilesGallery } from "./AttachedFilesGallery";
import styles from "./AttachedFilesConversationWidget.module.scss";

export type { AttachedFileUpload } from "./attached-files";

const AttachedFileThumb = ({ file }: { file: AttachedFile }) => {
  // a folder never reads a picture, also when a host's own file carries both flags
  const isPicture = file.isImage && file.isFolder !== true;
  const picture = useFilePictureUrl(isPicture ? file.reference : null, "THUMBNAIL");
  return (
    <span className={styles.thumb} aria-hidden>
      {isPicture && picture.url !== null ? (
        <img src={picture.url} alt="" />
      ) : (
        <Icon name={file.isFolder === true ? "folder" : isPicture ? "image" : "document"} pixelSize={18} />
      )}
    </span>
  );
};

export interface AttachedFilesStripProps {
  files: AttachedFile[];
  uploads?: AttachedFileUpload[];
  /** The composer's remove of a file (a button on its chip or tile). */
  onRemove?: (reference: string) => void;
  /** The composer's remove of a refused upload. */
  onDismissUpload?: (key: string) => void;
  /**
   * Sends a refused upload again (the retry of its tile under the design language); offered on each refused upload
   * whose `canRetry` is not false.
   */
  onRetryUpload?: (key: string) => void;
  /** Removes a running upload (the host stops sending it): a remove button on an uploading tile or chip. */
  onCancelUpload?: (key: string) => void;
  /**
   * The host's state line below the composer's files (`inComposer`), e.g. a check the host runs on them, with an
   * optional action. Test ids `<testId>-status-line`, `-status-line-action`, `-status-line-busy`.
   */
  statusLine?: AttachedFilesStatusLine | null;
  /** The test id of a file's tile or chip; default `<testId>-file`. An upload's is its own `testId`. */
  testIdOfFile?: (file: AttachedFile) => string | undefined;
  /** In the host's composer (`AgentChat`'s `inputTopSlot`) instead of the owner's message. */
  inComposer?: boolean;
  /**
   * A picture of the message was clicked (under the design language): its place among the message's pictures. Default:
   * the package's file viewer (`FileViewer`) over the page at that picture.
   */
  onOpenPicture?: (pictureIndex: number) => void;
  /**
   * A file that is no picture was clicked (under the design language); only for a file `canOpenFile` accepts. Default:
   * the canvas of its store's opener (see `messageId`).
   */
  onOpenFile?: (file: AttachedFile) => void;
  /** Whether a file opens. Default: every file when `onOpenFile` is given, else the files the default opens. */
  canOpenFile?: (file: AttachedFile) => boolean;
  /**
   * The message the files belong to: a file the default opens shows in the canvas of its store's opener
   * (`registerDriveFileCanvasOpener`; the store is found from the reference: the opener under its source, `drive` of
   * `drive/812`, else the store the source is mapped to — `driveFileStoreOfReference`), anchored on this
   * message, so the canvas restores after a reload. Without it (an owner's message not stored yet) the canvas is
   * anchored on the page of the chat's agent space instead (the chat's `chatAgentSpaceKey`, else the active one;
   * `driveFileCanvasTargetOf`'s page fallback): the file opens by its reference alone, and the pointer restores like a
   * page-opened canvas. Without an agent space either, a file opens nothing by default.
   */
  messageId?: string | number;
  testId?: string;
}

/**
 * What a click on the message's files opens when the host passes nothing: a picture the file viewer over the page at
 * it, a file the canvas of its store's opener (only where the chat has a canvas), anchored on the message, or on the
 * page of the chat's agent space while the message is not stored yet.
 */
const useDefaultAttachedFileOpening = (files: AttachedFile[], messageId: string | number | undefined) => {
  const { openCanvas, hostHasCanvasSurface } = useConversationWidgetContext();
  const agentSpaceKey = useFilePreviewAgentSpaceKey();
  const [viewerStartIndex, setViewerStartIndex] = useState<number | null>(null);
  const canvasTargetOf = (file: AttachedFile) =>
    hostHasCanvasSurface
      ? driveFileCanvasTargetOf(null, { reference: file.reference, name: file.name, isFolder: file.isFolder === true }, messageId, agentSpaceKey)
      : null;
  const openFileInCanvas = (file: AttachedFile) => {
    const canvasTarget = canvasTargetOf(file);
    if (canvasTarget !== null) openCanvas({ ...canvasTarget, origin: "widgetClick", justDelivered: false });
  };
  const viewerPictures = splitAttachedFilesIntoPicturesAndFiles(files).pictures.map((picture) => ({
    reference: picture.reference,
    name: picture.name,
  }));
  return {
    onOpenPicture: setViewerStartIndex,
    onOpenFile: openFileInCanvas,
    canOpenFile: (file: AttachedFile) => canvasTargetOf(file) !== null,
    viewer:
      viewerStartIndex !== null ? (
        <FileViewer pictures={viewerPictures} startIndex={viewerStartIndex} onClose={() => setViewerStartIndex(null)} />
      ) : null,
  };
};

/**
 * The attached files: in the owner's message (read-only), and in the host's composer above the text (`AgentChat`'s
 * `inputTopSlot`) with a remove button per file and the uploads still running. Without the design language as chips;
 * under it (`data-agents-design-language` on the page or on an ancestor, an `AgentsDesignLanguageScope`;
 * `useScopedAgentsDesignLanguage`) the message shows the picture block
 * and file tiles (`AttachedFilesGallery`) and the composer 64 px tiles.
 */
export const AttachedFilesStrip = (props: AttachedFilesStripProps) => {
  const {
    files,
    uploads = [],
    onRemove,
    onDismissUpload,
    onRetryUpload,
    onCancelUpload,
    statusLine,
    testIdOfFile,
    inComposer = false,
    onOpenPicture,
    onOpenFile,
    canOpenFile,
    messageId,
    testId = "attached-files-widget",
  } = props;
  const { isOn: isDesignLanguage, ref: designLanguageRef } = useScopedAgentsDesignLanguage();
  const defaultOpening = useDefaultAttachedFileOpening(files, messageId);
  const uploadingStateTextOf = useUploadingStateText();
  if (files.length === 0 && uploads.length === 0) return null;
  if (isDesignLanguage && inComposer) {
    return (
      <AttachedFilesComposerTiles
        files={files}
        uploads={uploads}
        onRemove={onRemove}
        onDismissUpload={onDismissUpload}
        onRetryUpload={onRetryUpload}
        onCancelUpload={onCancelUpload}
        statusLine={statusLine}
        testIdOfFile={testIdOfFile}
        testId={testId}
        rootRef={designLanguageRef}
      />
    );
  }
  if (isDesignLanguage) {
    return (
      <>
        <AttachedFilesGallery
          files={files}
          uploads={uploads}
          onOpenPicture={onOpenPicture ?? defaultOpening.onOpenPicture}
          onOpenFile={onOpenFile ?? defaultOpening.onOpenFile}
          canOpenFile={canOpenFile ?? (onOpenFile ? undefined : defaultOpening.canOpenFile)}
          testId={testId}
          rootRef={designLanguageRef}
        />
        {onOpenPicture ? null : defaultOpening.viewer}
      </>
    );
  }
  return (
    <>
      <div ref={designLanguageRef} className={classNames(styles.strip, inComposer && styles.stripInComposer)} data-testid={testId}>
        {files.map((file) => (
          <div
            key={file.reference}
            className={styles.chip}
            title={file.reference}
            data-testid={testIdOfFile?.(file) || `${testId}-file`}
            data-key={file.reference}
          >
            <AttachedFileThumb file={file} />
            <Text role="help" translate={false} ellipsis className={styles.name}>
              {file.name}
            </Text>
            {onRemove && (
              <button
                type="button"
                className={styles.remove}
                aria-label={translateText("Remove %name%", { name: file.name })}
                onClick={() => onRemove(file.reference)}
              >
                <Icon name="close" pixelSize={10} />
              </button>
            )}
          </div>
        ))}
        {uploads.map((upload) => (
          <div key={upload.key} className={styles.chip} data-testid={upload.testId || `${testId}-upload`} data-key={upload.key}>
            <span className={styles.thumb} aria-hidden>
              <Icon name={upload.state === "uploading" ? "clock" : "exclamation"} pixelSize={18} />
            </span>
            <span className={styles.state}>
              <Text role="help" translate={false} ellipsis>
                {upload.name}
              </Text>
              {upload.state === "uploading" ? (
                <Text role="caption" translate={false}>
                  {uploadingStateTextOf(attachedFileUploadProgressOf(upload))}
                </Text>
              ) : (
                <Text role="caption" translate={false} ellipsis>
                  {upload.state.failed}
                </Text>
              )}
            </span>
            {(upload.state === "uploading" ? onCancelUpload : onDismissUpload) && (
              <button
                type="button"
                className={styles.remove}
                aria-label={translateText("Remove %name%", { name: upload.name })}
                onClick={() => (upload.state === "uploading" ? onCancelUpload : onDismissUpload)?.(upload.key)}
              >
                <Icon name="close" pixelSize={10} />
              </button>
            )}
          </div>
        ))}
      </div>
      {inComposer && statusLine ? <AttachedFilesStatusLineView statusLine={statusLine} testId={`${testId}-status-line`} /> : null}
    </>
  );
};
