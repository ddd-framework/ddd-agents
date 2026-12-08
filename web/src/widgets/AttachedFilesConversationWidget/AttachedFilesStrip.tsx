import { Icon, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { useAgentsDesignLanguage } from "../../provider/design-language";
import { translateText } from "../../provider/environment";
import { useState } from "react";
import { useConversationWidgetContext } from "../../renderer/ConversationWidgetCallbacksContext";
import { useFilePictureUrl } from "../_shared/file-preview-source";
import { driveFileCanvasTargetOf } from "../DriveFilesConversationWidget/shared/drive-file-canvas-openers";
import { FileViewer } from "../FileViewer/FileViewer";
import type { AttachedFile, AttachedFileUpload } from "./attached-files";
import { splitAttachedFilesIntoPicturesAndFiles } from "./attached-files-gallery-layout";
import { AttachedFilesComposerTiles } from "./AttachedFilesComposerTiles";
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
  /** Sends a refused upload again (the retry of its tile under the design language). */
  onRetryUpload?: (key: string) => void;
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
   * (`registerDriveFileCanvasOpener`, the store is the reference's source, `drive` of `drive/812`), anchored on this
   * message, so the canvas restores after a reload. Without it (a reply still streaming, the composer) a file opens
   * nothing by default.
   */
  messageId?: string | number;
  testId?: string;
}

/** The store of a reference: its source (`drive` of `drive/812`). */
const storeOfReference = (reference: string): string => reference.slice(0, Math.max(reference.indexOf("/"), 0));

/**
 * What a click on the message's files opens when the host passes nothing: a picture the file viewer over the page at
 * it, a file the canvas of its store's opener (only where the chat has a canvas and the message is known).
 */
const useDefaultAttachedFileOpening = (files: AttachedFile[], messageId: string | number | undefined) => {
  const { openCanvas, hostHasCanvasSurface } = useConversationWidgetContext();
  const [viewerStartIndex, setViewerStartIndex] = useState<number | null>(null);
  const canvasTargetOf = (file: AttachedFile) =>
    hostHasCanvasSurface
      ? driveFileCanvasTargetOf(storeOfReference(file.reference), { reference: file.reference, name: file.name, isFolder: file.isFolder === true }, messageId)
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
 * under it (`data-agents-design-language` on the page, `useAgentsDesignLanguage`) the message shows the picture block
 * and file tiles (`AttachedFilesGallery`) and the composer 64 px tiles.
 */
export const AttachedFilesStrip = (props: AttachedFilesStripProps) => {
  const {
    files,
    uploads = [],
    onRemove,
    onDismissUpload,
    onRetryUpload,
    inComposer = false,
    onOpenPicture,
    onOpenFile,
    canOpenFile,
    messageId,
    testId = "attached-files-widget",
  } = props;
  const isDesignLanguage = useAgentsDesignLanguage();
  const defaultOpening = useDefaultAttachedFileOpening(files, messageId);
  if (files.length === 0 && uploads.length === 0) return null;
  if (isDesignLanguage && inComposer) {
    return (
      <AttachedFilesComposerTiles
        files={files}
        uploads={uploads}
        onRemove={onRemove}
        onDismissUpload={onDismissUpload}
        onRetryUpload={onRetryUpload}
        testId={testId}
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
        />
        {onOpenPicture ? null : defaultOpening.viewer}
      </>
    );
  }
  return (
    <div className={classNames(styles.strip, inComposer && styles.stripInComposer)} data-testid={testId}>
      {files.map((file) => (
        <div key={file.reference} className={styles.chip} title={file.reference} data-testid={`${testId}-file`}>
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
        <div key={upload.key} className={styles.chip} data-testid={`${testId}-upload`}>
          <span className={styles.thumb} aria-hidden>
            <Icon name={upload.state === "uploading" ? "clock" : "exclamation"} pixelSize={18} />
          </span>
          <span className={styles.state}>
            <Text role="help" translate={false} ellipsis>
              {upload.name}
            </Text>
            {upload.state === "uploading" ? (
              <Text role="caption">Uploading…</Text>
            ) : (
              <Text role="caption" translate={false} ellipsis>
                {upload.state.failed}
              </Text>
            )}
          </span>
          {upload.state !== "uploading" && onDismissUpload && (
            <button
              type="button"
              className={styles.remove}
              aria-label={translateText("Remove %name%", { name: upload.name })}
              onClick={() => onDismissUpload(upload.key)}
            >
              <Icon name="close" pixelSize={10} />
            </button>
          )}
        </div>
      ))}
    </div>
  );
};
