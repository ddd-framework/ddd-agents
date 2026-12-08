import { type Ref, useRef, useState } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Button, Icon, LoadingSpinner, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { useFilePictureUrl } from "../_shared/file-preview-source";
import {
  type AttachedFile,
  type AttachedFilesStatusLine,
  type AttachedFileUpload,
  attachedFileUploadPreviewUrlOf,
  attachedFileUploadProgressOf,
} from "./attached-files";
import { type AttachedFilesComposerSlot, orderAttachedFilesComposerTiles } from "./attached-files-composer-order";
import { attachedFileTypeMarkOf } from "./attached-files-gallery-layout";
import styles from "./AttachedFilesGallery.module.scss";

interface AttachedFilesComposerTileProps {
  name: string;
  /** A picture's reference: the tile shows the picture; null: the type mark (or the folder). */
  pictureReference: string | null;
  /** The host's preview of a running or refused upload (`AttachedFileUpload.previewUrl`, checked): drawn as its picture. */
  previewUrl: string | null;
  isFolder: boolean;
  /** The state in one sentence: the tooltip and the hidden text of the tile. */
  stateText: string;
  isUploading: boolean;
  /** A running upload's progress from 0 to 1; null: not known (the line runs without an end). */
  progress: number | null;
  isFailed: boolean;
  onRemove?: () => void;
  onRetry?: () => void;
  /** The tile's key for the host (`data-key`): the file's reference or the upload's key. */
  dataKey: string;
  testId: string;
}

/**
 * One file in the composer under the design language: a 64 px tile — the picture, or the file's type mark — with its
 * own 20 px remove button at the top right (a 32 px target). An upload runs a progress line along the bottom (filled
 * to its progress when the host knows it); a refused upload has the red inner line and, when the host can send it
 * again, a retry button in the middle. The state is the tile's tooltip and its hidden text.
 */
const AttachedFilesComposerTile = (props: AttachedFilesComposerTileProps) => {
  const { name, pictureReference, previewUrl, isFolder, stateText, isUploading, progress, isFailed, onRemove, onRetry, dataKey, testId } = props;
  const picture = useFilePictureUrl(pictureReference, "THUMBNAIL");
  const [failedPreviewUrl, setFailedPreviewUrl] = useState<string | null>(null);
  const shownPreviewUrl = previewUrl !== null && previewUrl !== failedPreviewUrl ? previewUrl : null;
  const typeMark = attachedFileTypeMarkOf({ name, isFolder });
  return (
    <li
      className={classNames(styles.composerTile, isFailed && styles.composerTileFailed, isUploading && styles.composerTileBusy)}
      title={`${name} · ${stateText}`}
      data-testid={testId}
      data-key={dataKey}
    >
      <span className={styles.composerTilePreview} aria-hidden>
        {pictureReference !== null && picture.url !== null ? (
          <img src={picture.url} alt="" draggable={false} />
        ) : shownPreviewUrl !== null ? (
          <img
            src={shownPreviewUrl}
            alt=""
            draggable={false}
            data-testid={`${testId}-preview`}
            onError={() => setFailedPreviewUrl(shownPreviewUrl)}
          />
        ) : isFolder ? (
          <Icon name="folder" pixelSize={22} />
        ) : (
          <span className={classNames(styles.typeMark, styles[`typeMark-${typeMark.tone}`])}>{typeMark.mark}</span>
        )}
      </span>
      <span className={styles.visuallyHidden} data-testid={`${testId}-status`}>
        <Text translate={false}>{`${name}: ${stateText}`}</Text>
      </span>
      {isUploading ? (
        <span
          className={classNames(styles.composerTileProgress, progress !== null && styles.composerTileProgressKnown)}
          data-testid={`${testId}-upload-progress`}
          data-progress={progress === null ? undefined : String(progress)}
          aria-hidden
        >
          {progress !== null ? <span className={styles.composerTileProgressFill} style={{ width: `${progress * 100}%` }} /> : null}
        </span>
      ) : null}
      {isFailed && onRetry ? (
        <button
          type="button"
          className={styles.composerTileRetry}
          onClick={onRetry}
          aria-label={translateText("Try %name% again", { name })}
          data-testid={`${testId}-retry-button`}
        >
          <Icon name="refresh" pixelSize={16} />
        </button>
      ) : null}
      {onRemove ? (
        <button
          type="button"
          className={styles.composerTileRemove}
          onClick={onRemove}
          aria-label={translateText("Remove %name%", { name })}
          data-testid={`${testId}-remove-button`}
        >
          <Icon name="close" pixelSize={11} color="var(--agents-bg-surface)" />
        </button>
      ) : null}
    </li>
  );
};

export interface AttachedFilesStatusLineViewProps {
  statusLine: AttachedFilesStatusLine;
  /** The line's test id; its action is `<testId>-action`. */
  testId: string;
}

/**
 * The host's state line below the composer's files (`AttachedFilesStatusLine`): its text as it comes, a spinner while
 * busy, and its action as a small button. A polite live region, so a change of the text is read out.
 */
export const AttachedFilesStatusLineView = ({ statusLine, testId }: AttachedFilesStatusLineViewProps) => {
  const tone = statusLine.tone ?? "neutral";
  return (
    <div className={styles.composerStatusLine} data-tone={tone} data-testid={testId} role="status" aria-live="polite">
      {statusLine.isBusy === true ? (
        <span className={styles.composerStatusLineSpinner} aria-hidden data-testid={`${testId}-busy`}>
          <LoadingSpinner />
        </span>
      ) : null}
      <span className={styles.composerStatusLineText}>
        <Text role="help" translate={false}>
          {statusLine.text}
        </Text>
      </span>
      {statusLine.action ? (
        <Button
          variant="muted"
          size="small"
          rounded
          translate={false}
          disabled={statusLine.action.disabled}
          onClick={() => statusLine.action?.onSelect()}
          testId={`${testId}-action`}
        >
          {statusLine.action.label}
        </Button>
      ) : null}
    </div>
  );
};

export interface AttachedFilesComposerTilesProps {
  files: AttachedFile[];
  uploads: AttachedFileUpload[];
  onRemove?: (reference: string) => void;
  /** Removes a refused upload. */
  onDismissUpload?: (key: string) => void;
  /** Sends a refused upload again; offered on each refused upload whose `canRetry` is not false. */
  onRetryUpload?: (key: string) => void;
  /** Removes a running upload (the host stops sending it): the remove button on an uploading tile. */
  onCancelUpload?: (key: string) => void;
  /** The host's state line below the tiles, with an optional action. */
  statusLine?: AttachedFilesStatusLine | null;
  /** The test id of a file's tile. Default `<testId>-file`. */
  testIdOfFile?: (file: AttachedFile) => string | undefined;
  testId: string;
  /** A ref on the list of tiles (e.g. the ref of `useScopedAgentsDesignLanguage`). */
  rootRef?: Ref<HTMLUListElement>;
}

/** A running upload's state for its tooltip and hidden text: "Uploading…", with the share when known ("Uploading… 42%"). */
export const useUploadingStateText = () => {
  const { locale, dateLocale } = useAgentsOwnerSettings();
  return (progress: number | null): string => {
    if (progress === null) return translateText("Uploading…");
    const formattedProgress = new Intl.NumberFormat(locale || dateLocale || undefined, { style: "percent", maximumFractionDigits: 0 }).format(progress);
    return translateText("Uploading… %progress%", { progress: formattedProgress });
  };
};

/** The `data-slot` of the composer's list of tiles (`AttachedFilesComposerTiles`), for a host's own rules. */
export const ATTACHED_FILES_COMPOSER_TILES_SLOT = "attached-files-composer-tiles";

/**
 * The composer's files under the design language: 64 px tiles in one wrapping row (`data-slot`
 * {@link ATTACHED_FILES_COMPOSER_TILES_SLOT}; gap `--agents-composer-tiles-gap`, default 10 px; padding
 * `--agents-composer-tiles-padding`, default 8 px 8 px 0), files and uploads in ONE order — each tile keeps its place
 * and a finished upload's file takes the upload's place (`orderAttachedFilesComposerTiles`) — each tile with
 * `data-key` (the file's reference or the upload's key), and below them the host's state line when it passes one.
 */
export const AttachedFilesComposerTiles = (props: AttachedFilesComposerTilesProps) => {
  const { files, uploads, onRemove, onDismissUpload, onRetryUpload, onCancelUpload, statusLine, testIdOfFile, testId, rootRef } = props;
  const uploadingStateTextOf = useUploadingStateText();
  const slotsRef = useRef<AttachedFilesComposerSlot[]>([]);
  const order = orderAttachedFilesComposerTiles(slotsRef.current, files, uploads);
  slotsRef.current = order.slots;
  return (
    <>
      <ul ref={rootRef} className={styles.composerTiles} data-testid={testId} data-slot={ATTACHED_FILES_COMPOSER_TILES_SLOT}>
        {order.tiles.map((tile) => {
          if (tile.kind === "upload") {
            const { upload } = tile;
            const isUploading = upload.state === "uploading";
            const progress = attachedFileUploadProgressOf(upload);
            const removeUpload = isUploading ? onCancelUpload : onDismissUpload;
            return (
              <AttachedFilesComposerTile
                key={`upload:${upload.key}`}
                name={upload.name}
                pictureReference={null}
                previewUrl={attachedFileUploadPreviewUrlOf(upload)}
                isFolder={false}
                stateText={upload.state === "uploading" ? uploadingStateTextOf(progress) : upload.state.failed}
                isUploading={isUploading}
                progress={progress}
                isFailed={!isUploading}
                onRemove={removeUpload ? () => removeUpload(upload.key) : undefined}
                onRetry={!isUploading && upload.canRetry !== false && onRetryUpload ? () => onRetryUpload(upload.key) : undefined}
                dataKey={upload.key}
                testId={upload.testId || `${testId}-upload`}
              />
            );
          }
          const { file } = tile;
          return (
            <AttachedFilesComposerTile
              key={`file:${file.reference}`}
              name={file.name}
              pictureReference={file.isImage && file.isFolder !== true ? file.reference : null}
              previewUrl={null}
              isFolder={file.isFolder === true}
              stateText={translateText("Ready")}
              isUploading={false}
              progress={null}
              isFailed={false}
              onRemove={onRemove ? () => onRemove(file.reference) : undefined}
              dataKey={file.reference}
              testId={testIdOfFile?.(file) || `${testId}-file`}
            />
          );
        })}
      </ul>
      {statusLine ? <AttachedFilesStatusLineView statusLine={statusLine} testId={`${testId}-status-line`} /> : null}
    </>
  );
};
