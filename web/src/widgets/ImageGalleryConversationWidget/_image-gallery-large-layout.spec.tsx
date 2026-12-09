// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import { IMAGE_GALLERY_TILE_SLOT, ImageGallery } from "./ImageGallery";
import { parseImageGalleryPayload } from "./shared/image-gallery-payload";

/**
 * The `large` layout the tool `showImages` writes: in the message the first four pictures large (read as PREVIEW), a
 * "more" tile with the count of the rest that shows them all; on the canvas every picture as a tile. Pictures of any
 * type come through the host's `FilePreviewSource` (a GIF and an SVG reference are read like any other).
 */

const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:picture-of-${reference}`);

beforeEach(() => {
  registerFilePreviewSource({ readPictureUrl });
});

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  readPictureUrl.mockClear();
});

const SIX_PICTURES = ["drive/1", "drive/2", "drive/3", "drive/4", "drive/5", "drive/6"];

const largeGallery = () =>
  parseImageGalleryPayload(
    JSON.stringify({
      name: "logo-candidates",
      selection: "one",
      layout: "large",
      files: SIX_PICTURES.map((reference, position) => ({ reference, label: `logo-${position + 1}.png` })),
    }),
  )!;

describe("ImageGallery — the large layout of showImages", () => {
  it("reads the layout and leaves an unknown one out", () => {
    expect(largeGallery().layout).toBe("large");
    expect(parseImageGalleryPayload(JSON.stringify({ layout: "huge", files: ["drive/1"] }))!.layout).toBeUndefined();
  });

  it("shows four pictures large and a more tile that shows the rest", async () => {
    render(<ImageGallery gallery={largeGallery()} interactive surface="inline" testId="image-gallery" />);
    expect(screen.getByTestId("image-gallery-tile-D")).toBeTruthy();
    expect(screen.queryByTestId("image-gallery-tile-E")).toBeNull();
    expect(screen.getByTestId("image-gallery-more").textContent).toBe("+2 more");
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledWith("drive/1", "PREVIEW", expect.anything(), expect.anything()));

    fireEvent.click(screen.getByTestId("image-gallery-more"));
    expect(screen.getByTestId("image-gallery-tile-F")).toBeTruthy();
    expect(screen.queryByTestId("image-gallery-more")).toBeNull();
    fireEvent.click(screen.getByTestId("image-gallery-pick-F"));
    expect(screen.getByTestId("image-gallery-tile-F").getAttribute("data-selected")).toBe("true");
  });

  it("marks every tile with the gallery tile slot", () => {
    render(<ImageGallery gallery={largeGallery()} interactive surface="canvas" testId="image-gallery" />);
    expect(IMAGE_GALLERY_TILE_SLOT).toBe("image-gallery-tile");
    expect(screen.getByTestId("image-gallery-tile-A").getAttribute("data-slot")).toBe(IMAGE_GALLERY_TILE_SLOT);
    expect(document.querySelectorAll(`[data-slot="${IMAGE_GALLERY_TILE_SLOT}"]`)).toHaveLength(SIX_PICTURES.length);
  });

  it("shows every picture as a tile on the canvas", () => {
    render(<ImageGallery gallery={largeGallery()} interactive surface="canvas" testId="image-gallery" />);
    expect(screen.getByTestId("image-gallery-tile-F")).toBeTruthy();
    expect(screen.queryByTestId("image-gallery-more")).toBeNull();
  });

  it("reads a GIF and an SVG reference through the host's source like any picture", async () => {
    const gallery = parseImageGalleryPayload(JSON.stringify({ layout: "large", files: ["drive/40", "drive/41"] }))!;
    render(<ImageGallery gallery={gallery} interactive surface="inline" testId="image-gallery" />);
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledTimes(2));
    expect(screen.getAllByRole("img").map((image) => image.getAttribute("src"))).toEqual(["blob:picture-of-drive/40", "blob:picture-of-drive/41"]);
  });
});
