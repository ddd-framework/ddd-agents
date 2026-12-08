import { Text } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { FileViewerButton } from "./FileViewerButton";
import styles from "./FileViewer.module.scss";

export interface FileViewerHeadProps {
  name: string;
  nameElementId: string;
  pictureIndex: number;
  pictureCount: number;
  /** The picture is shown: the zoom, full screen and the actions are offered (loading and failed: only close). */
  isPictureShown: boolean;
  isZoomed: boolean;
  zoomPercent: number;
  isFullScreen: boolean;
  canZoomIn: boolean;
  onZoomIn: () => void;
  onZoomOut: () => void;
  onFit: () => void;
  onToggleFullScreen: () => void;
  onDownload?: () => void;
  onShowInFiles?: () => void;
  onClose: () => void;
  testId: string;
}

/**
 * The viewer's head: the file name over "2 of 4"; the zoom (out, the level or "Fit", in), full screen, "Download",
 * "Show in Files" and close. While the picture loads or failed, only close. On a phone the controls give way to the
 * pills at the bottom and to the fingers.
 */
export const FileViewerHead = (props: FileViewerHeadProps) => {
  const {
    name,
    nameElementId,
    pictureIndex,
    pictureCount,
    isPictureShown,
    isZoomed,
    zoomPercent,
    isFullScreen,
    canZoomIn,
    onZoomIn,
    onZoomOut,
    onFit,
    onToggleFullScreen,
    onDownload,
    onShowInFiles,
    onClose,
    testId,
  } = props;

  return (
    <div className={styles.head}>
      <div className={styles.title}>
        <span id={nameElementId} className={styles.name}>
          <Text role="body" weight="bold" translate={false} color="var(--agents-fg-on-dark)" ellipsis>
            {name}
          </Text>
        </span>
        {pictureCount > 1 ? (
          <Text
            role="caption"
            color="color-mix(in srgb, var(--agents-fg-on-dark) 66%, transparent)"
            replacements={{ index: pictureIndex + 1, count: pictureCount }}
            testId={`${testId}-position`}
          >
            %index% of %count%
          </Text>
        ) : null}
      </div>
      {isPictureShown ? (
        <div className={styles.controls}>
          <div className={styles.zoomGroup} role="group" aria-label={translateText("Zoom")}>
            <FileViewerButton
              icon="zoomOut"
              accessibleLabel={textKey("Zoom out")}
              onClick={onZoomOut}
              disabled={!isZoomed}
              isInGroup
              testId={`${testId}-zoom-out`}
            />
            <button
              type="button"
              className={styles.zoomLevel}
              onClick={onFit}
              aria-label={translateText("Fit")}
              data-testid={`${testId}-zoom-fit`}
            >
              {isZoomed ? (
                <Text role="help" weight="bold" translate={false} color="var(--agents-fg-on-dark)" testId={`${testId}-zoom-level`}>
                  {`${zoomPercent} %`}
                </Text>
              ) : (
                <Text role="help" weight="bold" color="var(--agents-fg-on-dark)" testId={`${testId}-zoom-level`}>
                  Fit
                </Text>
              )}
            </button>
            <FileViewerButton
              icon="zoomIn"
              accessibleLabel={textKey("Zoom in")}
              onClick={onZoomIn}
              disabled={!canZoomIn}
              isInGroup
              testId={`${testId}-zoom-in`}
            />
          </div>
          <FileViewerButton
            icon={isFullScreen ? "minimize" : "maximize"}
            accessibleLabel={isFullScreen ? textKey("Exit full screen") : textKey("Full screen")}
            onClick={onToggleFullScreen}
            testId={`${testId}-full-screen`}
          />
          {onDownload || onShowInFiles ? <span className={styles.separator} aria-hidden /> : null}
          {onDownload ? (
            <FileViewerButton icon="download" label={textKey("Download")} onClick={onDownload} testId={`${testId}-download`} />
          ) : null}
          {onShowInFiles ? (
            <FileViewerButton
              icon="folder"
              label={textKey("Show in Files")}
              onClick={onShowInFiles}
              testId={`${testId}-show-in-files`}
            />
          ) : null}
        </div>
      ) : (
        <span className={styles.spacer} />
      )}
      <FileViewerButton icon="close" accessibleLabel={textKey("Close")} onClick={onClose} testId={`${testId}-close`} />
    </div>
  );
};
