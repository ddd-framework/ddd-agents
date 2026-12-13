// @vitest-environment jsdom
import { act, cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { ImageGallery } from "../ImageGalleryConversationWidget/ImageGallery";
import { parseImageGalleryPayload } from "../ImageGalleryConversationWidget/shared/image-gallery-payload";
import {
  type FilePreviewSource,
  filePreviewVariantOfTileWidth,
  isTileVariantRefusal,
  registerFilePreviewSource,
  unregisterFilePreviewSource,
  useFilePictureUrl,
} from "./file-preview-source";

/**
 * The size a tile reads: THUMBNAIL up to ~200 CSS pixels, TILE above; a TILE the host refuses (a Core before 4.6.0
 * answers 400) is read again as PREVIEW.
 */

const originalResizeObserver = globalThis.ResizeObserver;

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  globalThis.ResizeObserver = originalResizeObserver;
});

const Picture = ({ reference }: { reference: string }) => {
  const picture = useFilePictureUrl(reference, "TILE");
  return <span data-testid="picture" data-status={picture.status} data-url={picture.url ?? ""} />;
};

const galleryOf = (count: number) =>
  parseImageGalleryPayload(JSON.stringify({ selection: "none", files: Array.from({ length: count }, (_, index) => `drive/${index + 1}`) }))!;

describe("the picture size of a tile", () => {
  it("is THUMBNAIL up to 200 CSS pixels and TILE above", () => {
    expect(filePreviewVariantOfTileWidth(150)).toBe("THUMBNAIL");
    expect(filePreviewVariantOfTileWidth(200)).toBe("THUMBNAIL");
    expect(filePreviewVariantOfTileWidth(306)).toBe("TILE");
  });

  it("reads TILE again as PREVIEW when the host refuses it with 400 or names no status, never after another refusal", async () => {
    expect(isTileVariantRefusal({ status: 400 })).toBe(true);
    expect(isTileVariantRefusal({ response: { status: 400 } })).toBe(true);
    expect(isTileVariantRefusal(new Error("failed"))).toBe(true);
    expect(isTileVariantRefusal({ status: 404 })).toBe(false);
    expect(isTileVariantRefusal({ status: 403 })).toBe(false);

    const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference, variant) => {
      if (variant === "TILE") throw Object.assign(new Error("variant"), { status: 400 });
      return `blob:${reference}/${variant}`;
    });
    registerFilePreviewSource({ readPictureUrl });
    render(<Picture reference="drive/7" />);
    await waitFor(() => expect(screen.getByTestId("picture").dataset.status).toBe("loaded"));
    expect(screen.getByTestId("picture").dataset.url).toBe("blob:drive/7/PREVIEW");
    expect(readPictureUrl.mock.calls.map(([, variant]) => variant)).toEqual(["TILE", "PREVIEW"]);
  });

  it("keeps a TILE refused for another reason failed", async () => {
    const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async () => {
      throw Object.assign(new Error("gone"), { status: 404 });
    });
    registerFilePreviewSource({ readPictureUrl });
    render(<Picture reference="drive/7" />);
    await waitFor(() => expect(screen.getByTestId("picture").dataset.status).toBe("failed"));
    expect(readPictureUrl).toHaveBeenCalledTimes(1);
  });

  it("reads TILE in a gallery of two columns and THUMBNAIL in the small tiles of many", async () => {
    const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference, variant) => `blob:${reference}/${variant}`);
    registerFilePreviewSource({ readPictureUrl });
    render(<ImageGallery gallery={galleryOf(2)} interactive surface="inline" testId="two" />);
    render(<ImageGallery gallery={galleryOf(5)} interactive surface="inline" testId="five" />);
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledTimes(7));
    expect(screen.getByTestId("two-tile-A").dataset.pictureVariant).toBe("TILE");
    expect(screen.getByTestId("five-tile-A").dataset.pictureVariant).toBe("THUMBNAIL");
  });

  it("grows a small tile to TILE once it is measured wider than 200 pixels", async () => {
    const observedCallbacks: ResizeObserverCallback[] = [];
    globalThis.ResizeObserver = class {
      constructor(callback: ResizeObserverCallback) {
        observedCallbacks.push(callback);
      }
      observe() {}
      unobserve() {}
      disconnect() {}
    } as unknown as typeof ResizeObserver;
    const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference, variant) => `blob:${reference}/${variant}`);
    registerFilePreviewSource({ readPictureUrl });
    render(<ImageGallery gallery={galleryOf(3)} interactive surface="canvas" testId="canvas" />);
    expect(screen.getByTestId("canvas-tile-A").dataset.pictureVariant).toBe("THUMBNAIL");
    act(() => {
      for (const callback of observedCallbacks) {
        callback([{ contentRect: { width: 260 } } as ResizeObserverEntry], {} as ResizeObserver);
      }
    });
    await waitFor(() => expect(screen.getByTestId("canvas-tile-A").dataset.pictureVariant).toBe("TILE"));
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledWith("drive/1", "TILE", expect.anything(), expect.anything()));
  });
});
