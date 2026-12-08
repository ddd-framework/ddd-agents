import { describe, expect, it } from "vitest";
import {
  clampFileViewerOffset,
  fileViewerFitScaleOf,
  fileViewerOffsetAfterZoomAt,
  fileViewerScaleAfterWheel,
  fileViewerVisibleFrameOf,
  fileViewerZoomPercentOf,
  isFileViewerZoomedIn,
  nextFileViewerZoomStepOf,
  previousFileViewerZoomStepOf,
} from "./file-viewer-zoom";

const STAGE = { width: 1000, height: 600 };

describe("file-viewer-zoom", () => {
  it("fits a large picture into the stage and never enlarges a small one", () => {
    expect(fileViewerFitScaleOf({ width: 2000, height: 1000 }, STAGE)).toBe(0.5);
    expect(fileViewerFitScaleOf({ width: 400, height: 300 }, STAGE)).toBe(1);
    expect(fileViewerFitScaleOf({ width: 400, height: 300 }, { width: 0, height: 0 })).toBe(1);
  });

  it("walks fit → 100 % → 200 % → 400 % with + and back with −", () => {
    const fitScale = 0.5;
    expect(nextFileViewerZoomStepOf(fitScale, fitScale)).toBe(1);
    expect(nextFileViewerZoomStepOf(1, fitScale)).toBe(2);
    expect(nextFileViewerZoomStepOf(2, fitScale)).toBe(4);
    expect(nextFileViewerZoomStepOf(4, fitScale)).toBe(4);
    expect(previousFileViewerZoomStepOf(4, fitScale)).toBe(2);
    expect(previousFileViewerZoomStepOf(1, fitScale)).toBe(fitScale);
    expect(previousFileViewerZoomStepOf(fitScale, fitScale)).toBe(fitScale);
  });

  it("skips 100 % when fit already is 100 %", () => {
    expect(nextFileViewerZoomStepOf(1, 1)).toBe(2);
    expect(isFileViewerZoomedIn(1, 1)).toBe(false);
    expect(isFileViewerZoomedIn(2, 1)).toBe(true);
  });

  it("zooms the wheel continuously between fit and 400 %", () => {
    expect(fileViewerScaleAfterWheel(1, -100, 0.5)).toBeGreaterThan(1);
    expect(fileViewerScaleAfterWheel(1, 100, 0.5)).toBeLessThan(1);
    expect(fileViewerScaleAfterWheel(4, -10_000, 0.5)).toBe(4);
    expect(fileViewerScaleAfterWheel(0.6, 10_000, 0.5)).toBe(0.5);
  });

  it("keeps the point under the pointer when zooming there", () => {
    expect(fileViewerOffsetAfterZoomAt({ x: 0, y: 0 }, { x: 100, y: 50 }, 1, 2)).toEqual({ x: -100, y: -50 });
  });

  it("keeps a zoomed picture inside its edges and a small one centred", () => {
    const pictureSize = { width: 2000, height: 1000 };
    expect(clampFileViewerOffset({ x: 5000, y: -5000 }, pictureSize, STAGE, 1)).toEqual({ x: 500, y: -200 });
    expect(clampFileViewerOffset({ x: 30, y: 30 }, pictureSize, STAGE, 0.5)).toEqual({ x: 0, y: 0 });
  });

  it("frames the visible part for the mini map", () => {
    const pictureSize = { width: 2000, height: 1200 };
    expect(fileViewerVisibleFrameOf({ x: 0, y: 0 }, pictureSize, STAGE, 1)).toEqual({ left: 0.25, top: 0.25, width: 0.5, height: 0.5 });
    expect(fileViewerVisibleFrameOf({ x: 500, y: 300 }, pictureSize, STAGE, 1)).toEqual({ left: 0, top: 0, width: 0.5, height: 0.5 });
  });

  it("rounds the level to whole percent", () => {
    expect(fileViewerZoomPercentOf(0.4567)).toBe(46);
  });
});
