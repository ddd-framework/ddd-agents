import { Icon, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { useFilePictureUrl } from "../_shared/file-preview-source";
import type { AttachedFile, AttachedFileUpload } from "./attached-files";
import { attachedFileTypeMarkOf } from "./attached-files-gallery-layout";
import styles from "./AttachedFilesGallery.module.scss";

interface AttachedFilesComposerTileProps {
  name: string;
  /** A picture's reference: the tile shows the picture; null: the type mark (or the folder). */
  pictureReference: string | null;
  isFolder: boolean;
  /** The state in one sentence: the tooltip and the hidden text of the tile. */
  stateText: string;
  isUploading: boolean;
  isFailed: boolean;
  onRemove?: () => void;
  onRetry?: () => void;
  testId: string;
}

/**
 * One file in the composer under the design language: a 64 px tile — the picture, or the file's type mark — with its
 * own 20 px remove button at the top right (a 32 px target). An upload runs a progress line along the bottom; a
 * refused upload has the red inner line and, when the host can send it again, a retry button in the middle. The state
 * is the tile's tooltip and its hidden text.
 */
const AttachedFilesComposerTile = (props: AttachedFilesComposerTileProps) => {
  const { name, pictureReference, isFolder, stateText, isUploading, isFailed, onRemove, onRetry, testId } = props;
  const picture = useFilePictureUrl(pictureReference, "THUMBNAIL");
  const typeMark = attachedFileTypeMarkOf({ name, isFolder });
  return (
    <li
      className={classNames(styles.composerTile, isFailed && styles.composerTileFailed, isUploading && styles.composerTileBusy)}
      title={`${name} · ${stateText}`}
      data-testid={testId}
    >
      <span className={styles.composerTilePreview} aria-hidden>
        {pictureReference !== null && picture.url !== null ? (
          <img src={picture.url} alt="" draggable={false} />
        ) : isFolder ? (
          <Icon name="folder" pixelSize={22} />
        ) : (
          <span className={classNames(styles.typeMark, styles[`typeMark-${typeMark.tone}`])}>{typeMark.mark}</span>
        )}
      </span>
      <span className={styles.visuallyHidden} data-testid={`${testId}-status`}>
        <Text translate={false}>{`${name}: ${stateText}`}</Text>
      </span>
      {isUploading ? <span className={styles.composerTileProgress} data-testid={`${testId}-upload-progress`} aria-hidden /> : null}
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

export interface AttachedFilesComposerTilesProps {
  files: AttachedFile[];
  uploads: AttachedFileUpload[];
  onRemove?: (reference: string) => void;
  onDismissUpload?: (key: string) => void;
  onRetryUpload?: (key: string) => void;
  testId: string;
}

/** The composer's files under the design language: 64 px tiles in one wrapping row, 10 px apart, uploads after files. */
export const AttachedFilesComposerTiles = (props: AttachedFilesComposerTilesProps) => {
  const { files, uploads, onRemove, onDismissUpload, onRetryUpload, testId } = props;
  return (
    <ul className={styles.composerTiles} data-testid={testId}>
      {files.map((file) => (
        <AttachedFilesComposerTile
          key={file.reference}
          name={file.name}
          pictureReference={file.isImage && file.isFolder !== true ? file.reference : null}
          isFolder={file.isFolder === true}
          stateText={translateText("Ready")}
          isUploading={false}
          isFailed={false}
          onRemove={onRemove ? () => onRemove(file.reference) : undefined}
          testId={`${testId}-file`}
        />
      ))}
      {uploads.map((upload) => {
        const isUploading = upload.state === "uploading";
        return (
          <AttachedFilesComposerTile
            key={upload.key}
            name={upload.name}
            pictureReference={null}
            isFolder={false}
            stateText={upload.state === "uploading" ? translateText("Uploading…") : upload.state.failed}
            isUploading={isUploading}
            isFailed={!isUploading}
            onRemove={!isUploading && onDismissUpload ? () => onDismissUpload(upload.key) : undefined}
            onRetry={!isUploading && onRetryUpload ? () => onRetryUpload(upload.key) : undefined}
            testId={`${testId}-upload`}
          />
        );
      })}
    </ul>
  );
};
