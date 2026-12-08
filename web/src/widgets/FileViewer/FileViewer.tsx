import { type KeyboardEvent, type MouseEvent, useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { useAgentsPhoneLayout } from "../../chat/phone/phone-layout";
import { Text } from "../../provider/components";
import {
  canDownloadFile,
  canShowFileInFiles,
  downloadFile,
  showFileInFiles,
  translateText,
} from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { useFilePreviewAgentSpaceKey } from "../_shared/file-preview-source";
import { FileViewerButton } from "./FileViewerButton";
import { FileViewerHead } from "./FileViewerHead";
import { FILE_VIEWER_PICTURE_STATUSES, type FileViewerPictureStatus, FileViewerStage } from "./FileViewerStage";
import { FileViewerThumbnails } from "./FileViewerThumbnails";
import { FILE_VIEWER_KEY_ACTIONS, fileViewerKeyActionOf } from "./file-viewer-keys";
import { type FileViewerPicture, fileViewerPictureKeyOf } from "./file-viewer-picture";
import {
  FILE_VIEWER_KEY_PAN_STEP_PX,
  FILE_VIEWER_MAX_SCALE,
  type FileViewerPoint,
  type FileViewerSize,
  clampFileViewerOffset,
  clampFileViewerScale,
  fileViewerFitScaleOf,
  fileViewerOffsetAfterZoomAt,
  fileViewerScaleAfterWheel,
  fileViewerZoomPercentOf,
  isFileViewerZoomedIn,
  nextFileViewerZoomStepOf,
  previousFileViewerZoomStepOf,
} from "./file-viewer-zoom";
import { useFileViewerPointer } from "./use-file-viewer-pointer";
import styles from "./FileViewer.module.scss";

export interface FileViewerProps {
  /** Every picture, in order; the thumbnails show them all. */
  pictures: FileViewerPicture[];
  /** The picture the viewer opens at (clamped to the pictures). */
  startIndex: number;
  onClose: () => void;
  /**
   * "Download" for the shown picture. Default: the app's `AgentsEnvironment.downloadFile`, for a picture with a
   * reference; without either the button is not shown.
   */
  onDownload?: (picture: FileViewerPicture) => void;
  /**
   * "Show in Files" for the shown picture. Default: the app's `AgentsEnvironment.showFileInFiles`, for a picture with a
   * reference (the viewer closes once the app navigated); without either the button is not shown.
   */
  onShowInFiles?: (picture: FileViewerPicture) => void;
  /** The agent space handed to the app's actions; default the conversation's (`useFilePreviewAgentSpaceKey`). */
  agentSpaceKey?: number;
  /** The root's test id; the parts are `<testId>-image`, `-previous`, `-next`, `-zoom-in`, `-thumbnail-<n>`, … */
  testId?: string;
}

interface FileViewerView {
  /** Null = "Fit". */
  scale: number | null;
  offset: FileViewerPoint;
  /** The last change came from a button or a key: the picture eases to it. */
  isEased: boolean;
}

const FIT_VIEW: FileViewerView = { scale: null, offset: { x: 0, y: 0 }, isEased: true };
const STAGE_CENTRE: FileViewerPoint = { x: 0, y: 0 };

/** The room the arrows keep free at each side of the stage on a wide window, in px. */
const STAGE_SIDE_ROOM_PX = 88;

const FOCUSABLE_SELECTOR = 'button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])';

const clampPictureIndex = (pictureIndex: number, pictureCount: number): number =>
  Math.min(Math.max(Math.trunc(pictureIndex) || 0, 0), Math.max(pictureCount - 1, 0));

/**
 * The file viewer: pictures over the whole page on a dark veil (never in the canvas). The head carries the name,
 * "2 of 4", the zoom, full screen, "Download", "Show in Files" and close; the stage the picture with arrows at the
 * sides; the row the thumbnails of every picture. Zoom: fit, 100 %, 200 %, 400 % by + and −; the wheel and a pinch
 * continuously at the pointer; a double click or tap between fit and 100 %. A zoomed picture is dragged and the mini map
 * shows the part. In the phone layout (`AgentsEnvironment.phoneLayout`) the actions are two pills at the bottom, a swipe
 * changes the picture and a swipe down closes. Esc, the X or a click on the veil close; the focus stays inside while it
 * is open and returns to the element that opened it.
 */
export const FileViewer = (props: FileViewerProps) => {
  const { pictures, startIndex, onClose, onDownload, onShowInFiles, agentSpaceKey, testId = "file-viewer" } = props;
  const pictureCount = pictures.length;
  const conversationAgentSpaceKey = useFilePreviewAgentSpaceKey();
  const actionAgentSpaceKey = agentSpaceKey ?? conversationAgentSpaceKey;
  const isPhone = useAgentsPhoneLayout();
  const [shownIndex, setShownIndex] = useState(() => clampPictureIndex(startIndex, pictureCount));
  const [slideDirection, setSlideDirection] = useState<"previous" | "next" | null>(null);
  const [readAttempt, setReadAttempt] = useState(0);
  const [status, setStatus] = useState<FileViewerPictureStatus>(FILE_VIEWER_PICTURE_STATUSES.loading);
  const [pictureSize, setPictureSize] = useState<FileViewerSize | null>(null);
  const [view, setView] = useState<FileViewerView>(FIT_VIEW);
  const [stageSize, setStageSize] = useState<FileViewerSize>({ width: 0, height: 0 });
  const [isFullScreen, setIsFullScreen] = useState(false);
  const [actionFailure, setActionFailure] = useState<string | null>(null);
  const rootRef = useRef<HTMLDivElement>(null);
  const stageRef = useRef<HTMLDivElement>(null);
  const openerRef = useRef<Element | null>(typeof document === "undefined" ? null : document.activeElement);
  const nameElementId = useId();
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  const picture = pictures[shownIndex];
  const sideRoom = isPhone ? 0 : STAGE_SIDE_ROOM_PX;
  const fitArea = { width: Math.max(stageSize.width - 2 * sideRoom, 0), height: stageSize.height };
  const fitScale = pictureSize ? fileViewerFitScaleOf(pictureSize, fitArea) : 1;
  const scale = view.scale === null ? fitScale : clampFileViewerScale(view.scale, fitScale);
  const isZoomed = pictureSize !== null && isFileViewerZoomedIn(scale, fitScale);
  const isPictureShown = status === FILE_VIEWER_PICTURE_STATUSES.shown && pictureSize !== null;

  // The focus moves into the viewer and returns to the element that opened it.
  useEffect(() => {
    const opener = openerRef.current;
    rootRef.current?.focus();
    return () => {
      if (opener instanceof HTMLElement && opener.isConnected) opener.focus();
    };
  }, []);

  useLayoutEffect(() => {
    const stageElement = stageRef.current;
    if (!stageElement) return undefined;
    const measure = () => setStageSize({ width: stageElement.clientWidth, height: stageElement.clientHeight });
    measure();
    if (typeof ResizeObserver === "undefined") return undefined;
    const resizeObserver = new ResizeObserver(measure);
    resizeObserver.observe(stageElement);
    return () => resizeObserver.disconnect();
  }, []);

  useEffect(() => {
    const updateFullScreen = () => setIsFullScreen(document.fullscreenElement === rootRef.current);
    document.addEventListener("fullscreenchange", updateFullScreen);
    return () => document.removeEventListener("fullscreenchange", updateFullScreen);
  }, []);

  const showPicture = (pictureIndex: number) => {
    if (pictureIndex < 0 || pictureIndex >= pictureCount || pictureIndex === shownIndex) return;
    setSlideDirection(pictureIndex > shownIndex ? "next" : "previous");
    setShownIndex(pictureIndex);
    setStatus(FILE_VIEWER_PICTURE_STATUSES.loading);
    setPictureSize(null);
    setView(FIT_VIEW);
    setActionFailure(null);
  };

  const zoomTo = (nextScale: number, point: FileViewerPoint, isEased: boolean) => {
    if (pictureSize === null) return;
    setView((previousView) => {
      const currentScale = previousView.scale === null ? fitScale : clampFileViewerScale(previousView.scale, fitScale);
      const clampedScale = clampFileViewerScale(nextScale, fitScale);
      if (!isFileViewerZoomedIn(clampedScale, fitScale)) return { ...FIT_VIEW, isEased };
      const offset = fileViewerOffsetAfterZoomAt(previousView.offset, point, currentScale, clampedScale);
      return { scale: clampedScale, offset: clampFileViewerOffset(offset, pictureSize, stageSize, clampedScale), isEased };
    });
  };

  const panBy = (deltaX: number, deltaY: number, isEased: boolean) => {
    if (pictureSize === null) return;
    setView((previousView) => ({
      ...previousView,
      offset: clampFileViewerOffset(
        { x: previousView.offset.x + deltaX, y: previousView.offset.y + deltaY },
        pictureSize,
        stageSize,
        scale,
      ),
      isEased,
    }));
  };

  const toggleFitAndActualSize = (point: FileViewerPoint) => zoomTo(isZoomed ? fitScale : 1, point, true);

  const toStagePoint = (clientX: number, clientY: number): FileViewerPoint => {
    const stageRect = stageRef.current?.getBoundingClientRect();
    if (!stageRect) return STAGE_CENTRE;
    return { x: clientX - stageRect.left - stageRect.width / 2, y: clientY - stageRect.top - stageRect.height / 2 };
  };

  const pointerHandlers = useFileViewerPointer({
    isZoomed,
    toStagePoint,
    onPan: (deltaX, deltaY) => panBy(deltaX, deltaY, false),
    onPinch: (ratio, pinchCentre) => zoomTo(scale * ratio, pinchCentre, false),
    onSwipe: (direction) => showPicture(direction === "next" ? shownIndex + 1 : shownIndex - 1),
    onSwipeDown: onClose,
    onDoubleTap: toggleFitAndActualSize,
    onVeilTap: onClose,
  });

  // The wheel zooms at the pointer; a passive React listener could not keep the page behind from scrolling.
  const zoomByWheelRef = useRef<(event: WheelEvent) => void>(() => undefined);
  zoomByWheelRef.current = (event: WheelEvent) => {
    event.preventDefault();
    if (!isPictureShown) return;
    zoomTo(fileViewerScaleAfterWheel(scale, event.deltaY, fitScale), toStagePoint(event.clientX, event.clientY), false);
  };
  useEffect(() => {
    const stageElement = stageRef.current;
    if (!stageElement) return undefined;
    const zoomByWheel = (event: WheelEvent) => zoomByWheelRef.current(event);
    stageElement.addEventListener("wheel", zoomByWheel, { passive: false });
    return () => stageElement.removeEventListener("wheel", zoomByWheel);
  }, []);

  const toggleFullScreen = () => {
    if (document.fullscreenElement) {
      void document.exitFullscreen?.();
    } else {
      void rootRef.current?.requestFullscreen?.();
    }
  };

  const keepFocusInside = (event: KeyboardEvent<HTMLDivElement>) => {
    const candidates = [...(rootRef.current?.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR) ?? [])];
    // The controls the layout hides (the phone's pills on a wide window) take no focus; without layout (no box at all)
    // every candidate counts.
    const laidOutElements = candidates.filter((element) => element.getClientRects().length > 0);
    const focusableElements = laidOutElements.length > 0 ? laidOutElements : candidates;
    const firstElement = focusableElements[0];
    const lastElement = focusableElements[focusableElements.length - 1];
    if (!firstElement || !lastElement) {
      event.preventDefault();
      return;
    }
    if (event.shiftKey && (document.activeElement === firstElement || document.activeElement === rootRef.current)) {
      event.preventDefault();
      lastElement.focus();
    } else if (!event.shiftKey && document.activeElement === lastElement) {
      event.preventDefault();
      firstElement.focus();
    }
  };

  // React carries a portal's events up its component tree, not the DOM: a click in the viewer must not reach the row,
  // the card or the sheet that opened it (a tap would toggle a message's time behind the veil).
  const keepClickInside = (event: MouseEvent<HTMLDivElement>) => event.stopPropagation();

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    // The viewer is a portal: its keys must not reach the chat, a sheet or a canvas around the opener.
    event.stopPropagation();
    if (event.key === "Tab") {
      keepFocusInside(event);
      return;
    }
    if (event.altKey || event.ctrlKey || event.metaKey) return;
    const action = fileViewerKeyActionOf(event.key, isZoomed);
    if (action === null) return;
    event.preventDefault();
    switch (action) {
      case FILE_VIEWER_KEY_ACTIONS.close:
        onClose();
        return;
      case FILE_VIEWER_KEY_ACTIONS.previous:
        showPicture(shownIndex - 1);
        return;
      case FILE_VIEWER_KEY_ACTIONS.next:
        showPicture(shownIndex + 1);
        return;
      case FILE_VIEWER_KEY_ACTIONS.first:
        showPicture(0);
        return;
      case FILE_VIEWER_KEY_ACTIONS.last:
        showPicture(pictureCount - 1);
        return;
      case FILE_VIEWER_KEY_ACTIONS.zoomIn:
        zoomTo(nextFileViewerZoomStepOf(scale, fitScale), STAGE_CENTRE, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.zoomOut:
        zoomTo(previousFileViewerZoomStepOf(scale, fitScale), STAGE_CENTRE, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.fit:
        zoomTo(fitScale, STAGE_CENTRE, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.actualSize:
        zoomTo(1, STAGE_CENTRE, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.panLeft:
        panBy(FILE_VIEWER_KEY_PAN_STEP_PX, 0, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.panRight:
        panBy(-FILE_VIEWER_KEY_PAN_STEP_PX, 0, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.panUp:
        panBy(0, FILE_VIEWER_KEY_PAN_STEP_PX, true);
        return;
      case FILE_VIEWER_KEY_ACTIONS.panDown:
        panBy(0, -FILE_VIEWER_KEY_PAN_STEP_PX, true);
        return;
    }
  };

  const onPictureLoaded = useCallback((size: FileViewerSize) => {
    setPictureSize(size);
    setStatus(FILE_VIEWER_PICTURE_STATUSES.shown);
  }, []);
  const onPictureFailed = useCallback(() => setStatus(FILE_VIEWER_PICTURE_STATUSES.failed), []);
  const retry = () => {
    setStatus(FILE_VIEWER_PICTURE_STATUSES.loading);
    setPictureSize(null);
    setReadAttempt((previousAttempt) => previousAttempt + 1);
  };

  if (!picture || typeof document === "undefined") return null;

  const target =
    picture.reference !== undefined
      ? { reference: picture.reference, name: picture.name, ...(actionAgentSpaceKey !== undefined ? { agentSpaceKey: actionAgentSpaceKey } : {}) }
      : null;
  const download = onDownload
    ? () => onDownload(picture)
    : target !== null && canDownloadFile()
      ? () => {
          setActionFailure(null);
          downloadFile(target).catch(() => setActionFailure(translateText("%name% could not be downloaded.", { name: picture.name })));
        }
      : undefined;
  const showInFiles = onShowInFiles
    ? () => onShowInFiles(picture)
    : target !== null && canShowFileInFiles()
      ? () => {
          setActionFailure(null);
          showFileInFiles(target)
            .then((hasNavigated) => {
              if (hasNavigated) onCloseRef.current();
            })
            .catch(() => setActionFailure(translateText("%name% could not be opened.", { name: picture.name })));
        }
      : undefined;

  return createPortal(
    <div
      ref={rootRef}
      className={styles.viewer}
      role="dialog"
      aria-modal="true"
      aria-labelledby={nameElementId}
      tabIndex={-1}
      onKeyDown={onKeyDown}
      onClick={keepClickInside}
      data-agents-phone-layout={isPhone ? "" : undefined}
      data-testid={testId}
    >
      <FileViewerHead
        name={picture.name}
        nameElementId={nameElementId}
        pictureIndex={shownIndex}
        pictureCount={pictureCount}
        isPictureShown={isPictureShown}
        isZoomed={isZoomed}
        zoomPercent={fileViewerZoomPercentOf(scale)}
        isFullScreen={isFullScreen}
        canZoomIn={scale < Math.max(FILE_VIEWER_MAX_SCALE, fitScale) - 0.001}
        onZoomIn={() => zoomTo(nextFileViewerZoomStepOf(scale, fitScale), STAGE_CENTRE, true)}
        onZoomOut={() => zoomTo(previousFileViewerZoomStepOf(scale, fitScale), STAGE_CENTRE, true)}
        onFit={() => zoomTo(fitScale, STAGE_CENTRE, true)}
        onToggleFullScreen={toggleFullScreen}
        onDownload={download}
        onShowInFiles={showInFiles}
        onClose={onClose}
        testId={testId}
      />
      {actionFailure !== null ? (
        <div className={styles.actionFailure} role="alert" data-testid={`${testId}-action-failure`}>
          <Text role="help" translate={false} color="var(--agents-fg-on-dark)">
            {actionFailure}
          </Text>
        </div>
      ) : null}
      <FileViewerStage
        key={`${fileViewerPictureKeyOf(picture, shownIndex)}:${readAttempt}`}
        picture={picture}
        status={status}
        pictureSize={pictureSize}
        stageSize={stageSize}
        scale={scale}
        offset={view.offset}
        isZoomed={isZoomed}
        isZoomEased={view.isEased}
        slideDirection={slideDirection}
        hasPrevious={shownIndex > 0}
        hasNext={shownIndex < pictureCount - 1}
        showsArrows={pictureCount > 1}
        onPrevious={() => showPicture(shownIndex - 1)}
        onNext={() => showPicture(shownIndex + 1)}
        onPictureLoaded={onPictureLoaded}
        onPictureFailed={onPictureFailed}
        onRetry={retry}
        pointerHandlers={pointerHandlers}
        stageRef={stageRef}
        testId={testId}
      />
      {pictureCount > 1 ? (
        <FileViewerThumbnails pictures={pictures} shownIndex={shownIndex} onSelect={showPicture} testId={testId} />
      ) : null}
      {isPictureShown && (download || showInFiles) ? (
        <div className={styles.phoneActions}>
          {download ? (
            <FileViewerButton icon="download" label={textKey("Download")} onClick={download} testId={`${testId}-phone-download`} />
          ) : null}
          {showInFiles ? (
            <FileViewerButton
              icon="folder"
              label={textKey("Show in Files")}
              onClick={showInFiles}
              testId={`${testId}-phone-show-in-files`}
            />
          ) : null}
        </div>
      ) : null}
      <div className={styles.liveRegion} aria-live="polite" data-testid={`${testId}-live`}>
        <Text role="caption" replacements={{ index: shownIndex + 1, count: pictureCount }}>
          Picture %index% of %count%
        </Text>
        {isZoomed ? (
          <Text role="caption" replacements={{ percent: fileViewerZoomPercentOf(scale) }}>
            Zoom level %percent% %
          </Text>
        ) : null}
      </div>
    </div>,
    document.body,
  );
};
