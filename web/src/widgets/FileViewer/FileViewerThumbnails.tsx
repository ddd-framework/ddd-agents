import { useEffect, useRef } from "react";
import { Icon } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { type FileViewerPicture, fileViewerPictureKeyOf, useFileViewerPictureUrl } from "./file-viewer-picture";
import styles from "./FileViewer.module.scss";

interface FileViewerThumbnailProps {
  picture: FileViewerPicture;
  isShown: boolean;
  onSelect: () => void;
  testId: string;
}

/** One thumbnail of the row: 56 px, dimmed; the shown one at full strength with a light ring. */
const FileViewerThumbnail = (props: FileViewerThumbnailProps) => {
  const { picture, isShown, onSelect, testId } = props;
  const pictureState = useFileViewerPictureUrl(picture, "THUMBNAIL");
  const buttonElementRef = useRef<HTMLButtonElement>(null);

  // The shown thumbnail stays in view when the row scrolls.
  useEffect(() => {
    if (isShown) buttonElementRef.current?.scrollIntoView?.({ block: "nearest", inline: "center" });
  }, [isShown]);

  return (
    <button
      ref={buttonElementRef}
      type="button"
      className={classNames(styles.thumbnail, isShown && styles.thumbnailShown)}
      onClick={onSelect}
      aria-label={translateText("Show %name%", { name: picture.name })}
      aria-current={isShown || undefined}
      data-testid={testId}
    >
      {pictureState.url !== null ? (
        <img className={styles.thumbnailPicture} src={pictureState.url} alt="" draggable={false} />
      ) : (
        <Icon name="image" pixelSize={16} color="var(--agents-fg-on-dark)" />
      )}
    </button>
  );
};

export interface FileViewerThumbnailsProps {
  pictures: FileViewerPicture[];
  shownIndex: number;
  onSelect: (pictureIndex: number) => void;
  testId: string;
}

/** The row of every picture: a click jumps there; it scrolls sideways when it is wider than the window. */
export const FileViewerThumbnails = (props: FileViewerThumbnailsProps) => {
  const { pictures, shownIndex, onSelect, testId } = props;
  return (
    <div className={styles.thumbnails}>
      <div className={styles.thumbnailsTrack}>
        {pictures.map((picture, pictureIndex) => (
          <FileViewerThumbnail
            key={fileViewerPictureKeyOf(picture, pictureIndex)}
            picture={picture}
            isShown={pictureIndex === shownIndex}
            onSelect={() => onSelect(pictureIndex)}
            testId={`${testId}-thumbnail-${pictureIndex}`}
          />
        ))}
      </div>
    </div>
  );
};
