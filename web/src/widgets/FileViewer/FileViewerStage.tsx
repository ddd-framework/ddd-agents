import { type RefObject, useEffect } from "react";
import { Icon, LoadingSpinner, Text } from "../../provider/components";
import { classNames } from "../../provider/class-names";
import { textKey } from "../../provider/text-key";
import { FileViewerButton } from "./FileViewerButton";
import { type FileViewerPicture, useFileViewerPictureUrl } from "./file-viewer-picture";
import { type FileViewerFrame, type FileViewerPoint, type FileViewerSize, fileViewerVisibleFrameOf } from "./file-viewer-zoom";
import type { FileViewerPointerHandlers } from "./use-file-viewer-pointer";
import styles from "./FileViewer.module.scss";

export const FILE_VIEWER_PICTURE_STATUSES = { loading: "loading", shown: "shown", failed: "failed" } as const;
export type FileViewerPictureStatus = (typeof FILE_VIEWER_PICTURE_STATUSES)[keyof typeof FILE_VIEWER_PICTURE_STATUSES];

/** The mini map's box: 132 × 99 px. */
const MINI_MAP_SIZE: FileViewerSize = { width: 132, height: 99 };

/** The mini map of a zoomed picture: the whole picture at the bottom right, the part the stage shows framed. */
const FileViewerMiniMap = (props: { pictureUrl: string; pictureSize: FileViewerSize; visibleFrame: FileViewerFrame; testId: string }) => {
  const { pictureUrl, pictureSize, visibleFrame, testId } = props;
  const mapScale = Math.min(MINI_MAP_SIZE.width / pictureSize.width, MINI_MAP_SIZE.height / pictureSize.height);
  const drawnWidth = pictureSize.width * mapScale;
  const drawnHeight = pictureSize.height * mapScale;
  return (
    <div className={styles.miniMap} data-testid={testId} aria-hidden>
      <span className={styles.miniMapDrawing} style={{ width: drawnWidth, height: drawnHeight }}>
        <img className={styles.miniMapPicture} src={pictureUrl} alt="" draggable={false} />
        <span
          className={styles.miniMapFrame}
          style={{
            left: visibleFrame.left * drawnWidth,
            top: visibleFrame.top * drawnHeight,
            width: visibleFrame.width * drawnWidth,
            height: visibleFrame.height * drawnHeight,
          }}
        />
      </span>
    </div>
  );
};

export interface FileViewerStageProps {
  picture: FileViewerPicture;
  status: FileViewerPictureStatus;
  pictureSize: FileViewerSize | null;
  stageSize: FileViewerSize;
  scale: number;
  offset: FileViewerPoint;
  isZoomed: boolean;
  /** The last zoom came from a button or a key: it eases (120 ms); a drag, the wheel or a pinch follow at once. */
  isZoomEased: boolean;
  /** The picture came from the next or the previous one: it slides 24 px and fades in; null: the viewer opened. */
  slideDirection: "previous" | "next" | null;
  hasPrevious: boolean;
  hasNext: boolean;
  showsArrows: boolean;
  onPrevious: () => void;
  onNext: () => void;
  onPictureLoaded: (size: FileViewerSize) => void;
  onPictureFailed: () => void;
  onRetry: () => void;
  pointerHandlers: FileViewerPointerHandlers;
  stageRef: RefObject<HTMLDivElement | null>;
  testId: string;
}

/**
 * The stage: the picture inside the window, moved and zoomed; the round arrows at the sides; the mini map while
 * zoomed; "Loading picture …" while it is read, and "The picture cannot be loaded right now." with "Try again" when
 * it is not.
 */
export const FileViewerStage = (props: FileViewerStageProps) => {
  const {
    picture,
    status,
    pictureSize,
    stageSize,
    scale,
    offset,
    isZoomed,
    isZoomEased,
    slideDirection,
    hasPrevious,
    hasNext,
    showsArrows,
    onPrevious,
    onNext,
    onPictureLoaded,
    onPictureFailed,
    onRetry,
    pointerHandlers,
    stageRef,
    testId,
  } = props;
  const pictureState = useFileViewerPictureUrl(picture, "PREVIEW");

  useEffect(() => {
    if (pictureState.status === "failed" || pictureState.status === "notConnected") onPictureFailed();
  }, [pictureState.status, onPictureFailed]);

  const isShown = status === FILE_VIEWER_PICTURE_STATUSES.shown && pictureSize !== null;

  return (
    <div
      ref={stageRef}
      className={classNames(styles.stage, isZoomed && styles.stageZoomed)}
      {...pointerHandlers}
      data-testid={`${testId}-stage`}
    >
      {pictureState.url !== null && status !== FILE_VIEWER_PICTURE_STATUSES.failed ? (
        <img
          className={classNames(
            styles.picture,
            !isShown && styles.pictureHidden,
            isZoomEased && styles.pictureEased,
            slideDirection === "next" && styles.pictureFromNext,
            slideDirection === "previous" && styles.pictureFromPrevious,
            slideDirection === null && styles.pictureOpening,
          )}
          src={pictureState.url}
          alt={picture.name}
          draggable={false}
          onLoad={(event) =>
            onPictureLoaded({ width: event.currentTarget.naturalWidth, height: event.currentTarget.naturalHeight })
          }
          onError={onPictureFailed}
          style={
            pictureSize
              ? {
                  width: pictureSize.width * scale,
                  height: pictureSize.height * scale,
                  transform: `translate(calc(-50% + ${offset.x}px), calc(-50% + ${offset.y}px))`,
                }
              : undefined
          }
          data-testid={`${testId}-image`}
        />
      ) : null}
      {status === FILE_VIEWER_PICTURE_STATUSES.loading ? (
        <div className={styles.message} role="status" data-testid={`${testId}-loading`}>
          <LoadingSpinner />
          <Text role="body" color="var(--agents-fg-on-dark)">
            Loading picture …
          </Text>
        </div>
      ) : null}
      {status === FILE_VIEWER_PICTURE_STATUSES.failed ? (
        <div className={styles.message} role="alert" data-testid={`${testId}-failed`}>
          <Icon name="image" pixelSize={20} color="var(--agents-fg-on-dark)" />
          <Text role="body" color="var(--agents-fg-on-dark)">
            The picture cannot be loaded right now.
          </Text>
          <FileViewerButton icon="refresh" label={textKey("Try again")} onClick={onRetry} testId={`${testId}-retry`} />
        </div>
      ) : null}
      {showsArrows ? (
        <>
          <FileViewerButton
            icon="chevronLeft"
            accessibleLabel={textKey("Previous picture")}
            onClick={onPrevious}
            disabled={!hasPrevious}
            className={classNames(styles.arrow, styles.arrowPrevious)}
            testId={`${testId}-previous`}
          />
          <FileViewerButton
            icon="chevronRight"
            accessibleLabel={textKey("Next picture")}
            onClick={onNext}
            disabled={!hasNext}
            className={classNames(styles.arrow, styles.arrowNext)}
            testId={`${testId}-next`}
          />
        </>
      ) : null}
      {isShown && isZoomed && pictureState.url !== null ? (
        <FileViewerMiniMap
          pictureUrl={pictureState.url}
          pictureSize={pictureSize}
          visibleFrame={fileViewerVisibleFrameOf(offset, pictureSize, stageSize, scale)}
          testId={`${testId}-map`}
        />
      ) : null}
    </div>
  );
};
