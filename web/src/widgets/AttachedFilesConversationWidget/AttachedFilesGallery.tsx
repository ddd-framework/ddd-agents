import { type Ref, useState } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Icon, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { useFilePictureUrl } from "../_shared/file-preview-source";
import { formatDriveFileSize, parseDriveDateTimeMs } from "../DriveFilesConversationWidget/shared/drive-files";
import type { AttachedFile, AttachedFileUpload } from "./attached-files";
import {
  type AttachedFileTypeMark,
  type AttachedFilesGalleryShape,
  attachedFileTypeMarkOf,
  attachedFilesGalleryLayoutOf,
  attachedFilesGalleryTileVariantOf,
  splitAttachedFilesIntoPicturesAndFiles,
} from "./attached-files-gallery-layout";
import styles from "./AttachedFilesGallery.module.scss";

interface AttachedFilesGalleryTileProps {
  picture: AttachedFile;
  pictureIndex: number;
  pictureCount: number;
  shape: AttachedFilesGalleryShape;
  /** The pictures no tile shows; above 0 the tile carries "+N". */
  hiddenPictureCount: number;
  onOpen?: () => void;
  /** The size of the loaded picture (the block turns a single portrait picture 3:4). */
  onPictureSize?: (width: number, height: number) => void;
  testId: string;
  moreTestId: string;
}

/**
 * One tile of the picture block: the picture fills it; with `onOpen` the tile is a button that opens the viewer at it
 * (hover darkens it and shows the zoom mark, focus draws the ring inside). While the picture loads the cell is tinted;
 * a picture that cannot be read shows its name.
 */
const AttachedFilesGalleryTile = (props: AttachedFilesGalleryTileProps) => {
  const { picture, pictureIndex, pictureCount, shape, hiddenPictureCount, onOpen, onPictureSize, testId, moreTestId } = props;
  const pictureState = useFilePictureUrl(picture.reference, attachedFilesGalleryTileVariantOf(shape, pictureIndex));
  const hasMore = hiddenPictureCount > 0;
  const accessibleName = hasMore
    ? translateText("%count% more picture, show", { count: hiddenPictureCount }, hiddenPictureCount === 1 ? "one" : "other")
    : translateText("%name%, picture %index% of %count%, enlarge", {
        name: picture.name,
        index: pictureIndex + 1,
        count: pictureCount,
      });
  const tileClassName = classNames(
    styles.tile,
    onOpen !== undefined && styles.tileButton,
    pictureState.status === "loading" && styles.tileLoading,
  );
  const content = (
    <>
      {pictureState.url !== null ? (
        <img
          className={styles.tilePicture}
          src={pictureState.url}
          alt=""
          draggable={false}
          onLoad={(event) => onPictureSize?.(event.currentTarget.naturalWidth, event.currentTarget.naturalHeight)}
        />
      ) : pictureState.status !== "loading" ? (
        <span className={styles.tileFailed} aria-hidden>
          <Icon name="image" pixelSize={18} />
          <Text role="caption" translate={false} ellipsis>
            {picture.name}
          </Text>
        </span>
      ) : null}
      {hasMore ? (
        <span className={styles.more} data-testid={moreTestId} aria-hidden>
          <Text role="title" weight="bold" translate={false} color="var(--agents-fg-on-dark)">
            {`+${hiddenPictureCount}`}
          </Text>
        </span>
      ) : onOpen !== undefined ? (
        <span className={styles.zoomMark} aria-hidden>
          <Icon name="zoomIn" pixelSize={16} />
        </span>
      ) : null}
    </>
  );
  if (onOpen === undefined) {
    return (
      <span className={tileClassName} role="img" aria-label={accessibleName} data-testid={testId}>
        {content}
      </span>
    );
  }
  return (
    <button
      type="button"
      className={tileClassName}
      onClick={onOpen}
      aria-label={accessibleName}
      title={translateText("Enlarge picture")}
      data-testid={testId}
    >
      {content}
    </button>
  );
};

/** The facts line of a file tile: its kind, size and day, each only when known. */
const useAttachedFileFacts = (typeMark: AttachedFileTypeMark, size: number | undefined, modifiedAt: string | undefined): string => {
  const { dateLocale, locale } = useAgentsOwnerSettings();
  const facts: string[] = [];
  if (typeMark.kindLabel !== "") facts.push(typeMark.kindLabel);
  if (size !== undefined) facts.push(formatDriveFileSize(size, locale || dateLocale || undefined));
  const modifiedAtMs = parseDriveDateTimeMs(modifiedAt);
  if (modifiedAtMs !== null) {
    facts.push(new Intl.DateTimeFormat(dateLocale || locale || undefined, { dateStyle: "medium" }).format(modifiedAtMs));
  }
  return facts.join(" · ");
};

export interface AttachedFileTileProps {
  name: string;
  typeMark: AttachedFileTypeMark;
  isFolder?: boolean;
  size?: number;
  modifiedAt?: string;
  /** The file is still being sent: a progress line under the name. */
  isUploading?: boolean;
  /** Why the file was refused (a sentence for the owner): a red inner line and the reason under the name. */
  refusedReason?: string;
  /** Opens the file; absent, the tile only shows it. */
  onOpen?: () => void;
  testId: string;
}

/**
 * A file that is no picture: 52 px, the type mark, the name on one line and the facts under it (kind · size · day).
 * With `onOpen` the whole tile is the button. An upload shows its progress line, a refused file its reason.
 */
export const AttachedFileTile = (props: AttachedFileTileProps) => {
  const { name, typeMark, isFolder = false, size, modifiedAt, isUploading = false, refusedReason, onOpen, testId } = props;
  const facts = useAttachedFileFacts(typeMark, size, modifiedAt);
  const tileClassName = classNames(
    styles.fileTile,
    onOpen !== undefined && styles.fileTileButton,
    refusedReason !== undefined && styles.fileTileRefused,
  );
  const content = (
    <>
      <span className={classNames(styles.typeMark, styles[`typeMark-${typeMark.tone}`])} aria-hidden>
        {isFolder ? <Icon name="folder" pixelSize={18} /> : typeMark.mark}
      </span>
      <span className={styles.fileText}>
        <Text role="help" weight="bold" translate={false} ellipsis>
          {name}
        </Text>
        {isUploading ? (
          <>
            <Text role="caption" color="var(--agents-fg-light)" ellipsis>
              Uploading…
            </Text>
            <span className={styles.progress} aria-hidden />
          </>
        ) : refusedReason !== undefined ? (
          <Text role="caption" translate={false} color="var(--agents-danger-900)" ellipsis>
            {refusedReason}
          </Text>
        ) : facts !== "" ? (
          <Text role="caption" translate={false} color="var(--agents-fg-light)" ellipsis>
            {facts}
          </Text>
        ) : null}
      </span>
    </>
  );
  if (onOpen === undefined) {
    return (
      <span className={tileClassName} data-testid={testId} aria-busy={isUploading || undefined}>
        {content}
      </span>
    );
  }
  return (
    <button type="button" className={tileClassName} onClick={onOpen} aria-label={translateText("Open %name%", { name })} data-testid={testId}>
      {content}
    </button>
  );
};

export interface AttachedFilesGalleryProps {
  files: AttachedFile[];
  /** Uploads the host is still sending, or that were refused: file tiles after the files. */
  uploads?: AttachedFileUpload[];
  /** A picture tile was clicked: the picture's place among the message's pictures (the viewer starts there). */
  onOpenPicture?: (pictureIndex: number) => void;
  /** A file tile was clicked; called only for a file `canOpenFile` accepts. */
  onOpenFile?: (file: AttachedFile) => void;
  /** Whether a file opens (the host's canvas shows only some sources). Default: every file. */
  canOpenFile?: (file: AttachedFile) => boolean;
  /** The root's test id; the parts are `<testId>-gallery`, `-image-<n>`, `-more`, `-file`, `-upload`. */
  testId?: string;
  /** A ref on the root element (e.g. the ref of `useScopedAgentsDesignLanguage`). */
  rootRef?: Ref<HTMLDivElement>;
}

const EVERY_FILE_OPENS = (): boolean => true;

/**
 * The files of the owner's own message under the design language: the pictures as one block (one 4:3 or a portrait
 * 3:4, two side by side, three as one large and two small, four as 2 × 2, from five on "+N" on the fourth), each tile a
 * button that opens the viewer; the other files as tiles below the block, in upload order.
 */
export const AttachedFilesGallery = (props: AttachedFilesGalleryProps) => {
  const { files, uploads = [], onOpenPicture, onOpenFile, canOpenFile = EVERY_FILE_OPENS, testId = "attached-files-widget", rootRef } = props;
  const [isFirstPicturePortrait, setIsFirstPicturePortrait] = useState(false);
  const { pictures, otherFiles } = splitAttachedFilesIntoPicturesAndFiles(files);
  const layout = attachedFilesGalleryLayoutOf(pictures.length, isFirstPicturePortrait);

  if (files.length === 0 && uploads.length === 0) return null;

  return (
    <div ref={rootRef} className={styles.gallery} data-testid={testId}>
      {layout !== null ? (
        <div
          className={classNames(styles.block, styles[`block-${layout.shape}`])}
          role="group"
          aria-label={translateText("%count% picture", { count: pictures.length }, pictures.length === 1 ? "one" : "other")}
          data-testid={`${testId}-gallery`}
        >
          {pictures.slice(0, layout.tileCount).map((picture, pictureIndex) => (
            <AttachedFilesGalleryTile
              key={picture.reference}
              picture={picture}
              pictureIndex={pictureIndex}
              pictureCount={pictures.length}
              shape={layout.shape}
              hiddenPictureCount={pictureIndex === layout.tileCount - 1 ? layout.hiddenPictureCount : 0}
              onOpen={onOpenPicture ? () => onOpenPicture(pictureIndex) : undefined}
              onPictureSize={pictures.length === 1 ? (width, height) => setIsFirstPicturePortrait(height > width) : undefined}
              testId={`${testId}-image-${pictureIndex}`}
              moreTestId={`${testId}-more`}
            />
          ))}
        </div>
      ) : null}
      {otherFiles.map((file) => (
        <AttachedFileTile
          key={file.reference}
          name={file.name}
          typeMark={attachedFileTypeMarkOf(file)}
          isFolder={file.isFolder === true}
          size={file.size}
          modifiedAt={file.modifiedAt}
          onOpen={onOpenFile && canOpenFile(file) ? () => onOpenFile(file) : undefined}
          testId={`${testId}-file`}
        />
      ))}
      {uploads.map((upload) => (
        <AttachedFileTile
          key={upload.key}
          name={upload.name}
          typeMark={attachedFileTypeMarkOf({ name: upload.name })}
          isUploading={upload.state === "uploading"}
          refusedReason={upload.state === "uploading" ? undefined : upload.state.failed}
          testId={`${testId}-upload`}
        />
      ))}
    </div>
  );
};
