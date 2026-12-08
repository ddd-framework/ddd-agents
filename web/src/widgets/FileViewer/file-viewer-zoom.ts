/**
 * The arithmetic of the file viewer's zoom: "Fit" shows the whole picture inside the stage but never above 100 %; the
 * steps are fit, 100 %, 200 %, 400 %; the wheel and a pinch zoom continuously between fit and 400 % at the pointer; a
 * zoomed picture is moved by dragging, never beyond its edges. Pure (no React).
 *
 * Coordinates: the stage's centre is (0, 0); an offset is where the picture's centre sits relative to it, in px.
 */

/** A width and a height in px. */
export interface FileViewerSize {
  width: number;
  height: number;
}

/** A point or an offset in px, relative to the stage's centre. */
export interface FileViewerPoint {
  x: number;
  y: number;
}

/** A part of the picture as fractions between 0 and 1 (the mini map's frame). */
export interface FileViewerFrame {
  left: number;
  top: number;
  width: number;
  height: number;
}

/** The largest zoom: 400 %. */
export const FILE_VIEWER_MAX_SCALE = 4;

/** The fixed steps above "Fit" that + and − walk through. */
export const FILE_VIEWER_ZOOM_STEPS = [1, 2, 4] as const;

/** The distance an arrow key moves a zoomed picture, in px of the stage. */
export const FILE_VIEWER_KEY_PAN_STEP_PX = 80;

/** A scale this close to another is the same step (a fit of 0.9999 is 100 %). */
const SCALE_EPSILON = 0.001;

/** The scale "Fit" shows: the whole picture inside the stage, never above 100 %. */
export const fileViewerFitScaleOf = (pictureSize: FileViewerSize, stageSize: FileViewerSize): number => {
  if (pictureSize.width <= 0 || pictureSize.height <= 0 || stageSize.width <= 0 || stageSize.height <= 0) return 1;
  return Math.min(stageSize.width / pictureSize.width, stageSize.height / pictureSize.height, 1);
};

/** The scale kept between fit and 400 % (a fit above 400 % stays the fit). */
export const clampFileViewerScale = (scale: number, fitScale: number): number =>
  Math.min(Math.max(scale, fitScale), Math.max(FILE_VIEWER_MAX_SCALE, fitScale));

/** Whether the picture is shown larger than "Fit" shows it. */
export const isFileViewerZoomedIn = (scale: number, fitScale: number): boolean => scale > fitScale + SCALE_EPSILON;

/** The steps in order: fit first, then every fixed step above it. */
const zoomStepsOf = (fitScale: number): number[] => [
  fitScale,
  ...FILE_VIEWER_ZOOM_STEPS.filter((step) => step > fitScale + SCALE_EPSILON),
];

/** The next step above the scale ("+"); the scale itself at the top. */
export const nextFileViewerZoomStepOf = (scale: number, fitScale: number): number =>
  zoomStepsOf(fitScale).find((step) => step > scale + SCALE_EPSILON) ?? clampFileViewerScale(scale, fitScale);

/** The next step below the scale ("−"); fit at fit. */
export const previousFileViewerZoomStepOf = (scale: number, fitScale: number): number =>
  [...zoomStepsOf(fitScale)].reverse().find((step) => step < scale - SCALE_EPSILON) ?? fitScale;

/** The zoom level as the head shows it: whole percent. */
export const fileViewerZoomPercentOf = (scale: number): number => Math.round(scale * 100);

/** How far the picture's centre may move from the stage's centre at a scale: half of what overhangs the stage. */
const panLimitOf = (pictureSize: FileViewerSize, stageSize: FileViewerSize, scale: number): FileViewerPoint => ({
  x: Math.max(0, (pictureSize.width * scale - stageSize.width) / 2),
  y: Math.max(0, (pictureSize.height * scale - stageSize.height) / 2),
});

/** The offset kept inside the picture's edges: a picture smaller than the stage stays centred. */
export const clampFileViewerOffset = (
  offset: FileViewerPoint,
  pictureSize: FileViewerSize,
  stageSize: FileViewerSize,
  scale: number,
): FileViewerPoint => {
  const limit = panLimitOf(pictureSize, stageSize, scale);
  return {
    x: Math.min(Math.max(offset.x, -limit.x), limit.x),
    y: Math.min(Math.max(offset.y, -limit.y), limit.y),
  };
};

/**
 * The offset after a zoom at a point of the stage (the pointer, a pinch's centre; (0, 0) for the buttons and keys):
 * the part of the picture under the point stays under it.
 */
export const fileViewerOffsetAfterZoomAt = (
  offset: FileViewerPoint,
  point: FileViewerPoint,
  scale: number,
  nextScale: number,
): FileViewerPoint => {
  const ratio = scale > 0 ? nextScale / scale : 1;
  return { x: point.x - (point.x - offset.x) * ratio, y: point.y - (point.y - offset.y) * ratio };
};

/** The wheel's continuous zoom: one notch (100 px of delta) is about 20 %. */
export const fileViewerScaleAfterWheel = (scale: number, deltaY: number, fitScale: number): number =>
  clampFileViewerScale(scale * Math.exp(-deltaY / 500), fitScale);

/** The part of the picture the stage shows, as fractions of the picture (the mini map's frame). */
export const fileViewerVisibleFrameOf = (
  offset: FileViewerPoint,
  pictureSize: FileViewerSize,
  stageSize: FileViewerSize,
  scale: number,
): FileViewerFrame => {
  const shownWidth = pictureSize.width * scale;
  const shownHeight = pictureSize.height * scale;
  if (shownWidth <= 0 || shownHeight <= 0) return { left: 0, top: 0, width: 1, height: 1 };
  const width = Math.min(1, stageSize.width / shownWidth);
  const height = Math.min(1, stageSize.height / shownHeight);
  const left = Math.min(Math.max(0.5 - width / 2 - offset.x / shownWidth, 0), 1 - width);
  const top = Math.min(Math.max(0.5 - height / 2 - offset.y / shownHeight, 0), 1 - height);
  return { left, top, width, height };
};
