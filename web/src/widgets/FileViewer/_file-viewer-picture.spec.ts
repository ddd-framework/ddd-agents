import { describe, expect, it } from "vitest";
import { isFileViewerPictureUrl } from "./file-viewer-picture";

describe("isFileViewerPictureUrl", () => {
  it.each([
    "https://images.test/a.png",
    "http://images.test/a.png",
    "blob:https://app.test/5f0c",
    "data:image/png;base64,iVBORw0KGgo=",
    "data:image/jpeg;base64,/9j/4AAQ",
    "data:image/webp;base64,UklGR",
  ])("accepts the web, blob or raster data address %s", (url) => {
    expect(isFileViewerPictureUrl(url)).toBe(true);
  });

  it.each([
    "javascript:alert(1)",
    " JavaScript:alert(1)",
    "data:image/svg+xml;base64,PHN2Zz4=",
    "data:image/svg+xml,<svg onload=alert(1)>",
    "data:text/html;base64,PHNjcmlwdD4=",
    "vbscript:msgbox(1)",
    "file:///etc/passwd",
    "//images.test/a.png",
    "",
  ])("refuses %s", (url) => {
    expect(isFileViewerPictureUrl(url)).toBe(false);
  });
});
