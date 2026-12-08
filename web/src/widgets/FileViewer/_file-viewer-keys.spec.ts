import { describe, expect, it } from "vitest";
import { FILE_VIEWER_KEY_ACTIONS as ACTIONS, fileViewerKeyActionOf } from "./file-viewer-keys";

describe("fileViewerKeyActionOf", () => {
  it("maps the keys of a picture at fit", () => {
    expect(fileViewerKeyActionOf("Escape", false)).toBe(ACTIONS.close);
    expect(fileViewerKeyActionOf("ArrowLeft", false)).toBe(ACTIONS.previous);
    expect(fileViewerKeyActionOf("ArrowRight", false)).toBe(ACTIONS.next);
    expect(fileViewerKeyActionOf("Home", false)).toBe(ACTIONS.first);
    expect(fileViewerKeyActionOf("End", false)).toBe(ACTIONS.last);
    expect(fileViewerKeyActionOf("PageUp", false)).toBe(ACTIONS.previous);
    expect(fileViewerKeyActionOf("PageDown", false)).toBe(ACTIONS.next);
    expect(fileViewerKeyActionOf("+", false)).toBe(ACTIONS.zoomIn);
    expect(fileViewerKeyActionOf("=", false)).toBe(ACTIONS.zoomIn);
    expect(fileViewerKeyActionOf("-", false)).toBe(ACTIONS.zoomOut);
    expect(fileViewerKeyActionOf("0", false)).toBe(ACTIONS.fit);
    expect(fileViewerKeyActionOf("1", false)).toBe(ACTIONS.actualSize);
    expect(fileViewerKeyActionOf("ArrowUp", false)).toBeNull();
    expect(fileViewerKeyActionOf("a", false)).toBeNull();
  });

  it("moves a zoomed picture with the arrows; PageUp and PageDown then change it", () => {
    expect(fileViewerKeyActionOf("ArrowLeft", true)).toBe(ACTIONS.panLeft);
    expect(fileViewerKeyActionOf("ArrowRight", true)).toBe(ACTIONS.panRight);
    expect(fileViewerKeyActionOf("ArrowUp", true)).toBe(ACTIONS.panUp);
    expect(fileViewerKeyActionOf("ArrowDown", true)).toBe(ACTIONS.panDown);
    expect(fileViewerKeyActionOf("PageUp", true)).toBe(ACTIONS.previous);
    expect(fileViewerKeyActionOf("PageDown", true)).toBe(ACTIONS.next);
  });
});
