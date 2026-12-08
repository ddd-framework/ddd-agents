import { describe, expect, it } from "vitest";
import {
  ATTACHED_FILES_GALLERY_SHAPES,
  attachedFileTypeMarkOf,
  attachedFilesGalleryLayoutOf,
  attachedFilesGalleryTileVariantOf,
  splitAttachedFilesIntoPicturesAndFiles,
} from "./attached-files-gallery-layout";

describe("attachedFilesGalleryLayoutOf — the picture block per count", () => {
  it("draws nothing without a picture", () => {
    expect(attachedFilesGalleryLayoutOf(0, false)).toBeNull();
  });

  it("shows one picture 4:3, a portrait picture 3:4", () => {
    expect(attachedFilesGalleryLayoutOf(1, false)).toEqual({ shape: ATTACHED_FILES_GALLERY_SHAPES.one, tileCount: 1, hiddenPictureCount: 0 });
    expect(attachedFilesGalleryLayoutOf(1, true)?.shape).toBe(ATTACHED_FILES_GALLERY_SHAPES.onePortrait);
  });

  it("puts two side by side, three as one large and two small, four as 2 × 2", () => {
    expect(attachedFilesGalleryLayoutOf(2, false)).toEqual({ shape: "two", tileCount: 2, hiddenPictureCount: 0 });
    expect(attachedFilesGalleryLayoutOf(3, false)).toEqual({ shape: "three", tileCount: 3, hiddenPictureCount: 0 });
    expect(attachedFilesGalleryLayoutOf(4, false)).toEqual({ shape: "four", tileCount: 4, hiddenPictureCount: 0 });
  });

  it("turns only a single picture portrait", () => {
    expect(attachedFilesGalleryLayoutOf(2, true)?.shape).toBe(ATTACHED_FILES_GALLERY_SHAPES.two);
  });

  it("keeps four tiles from five on and counts the rest on the fourth", () => {
    expect(attachedFilesGalleryLayoutOf(5, false)).toEqual({ shape: "four", tileCount: 4, hiddenPictureCount: 1 });
    expect(attachedFilesGalleryLayoutOf(12, false)).toEqual({ shape: "four", tileCount: 4, hiddenPictureCount: 8 });
  });
});

describe("attachedFilesGalleryTileVariantOf", () => {
  it("reads the preview for every tile but the two small tiles of three", () => {
    expect(attachedFilesGalleryTileVariantOf("one", 0)).toBe("PREVIEW");
    expect(attachedFilesGalleryTileVariantOf("four", 3)).toBe("PREVIEW");
    expect(attachedFilesGalleryTileVariantOf("three", 0)).toBe("PREVIEW");
    expect(attachedFilesGalleryTileVariantOf("three", 1)).toBe("THUMBNAIL");
    expect(attachedFilesGalleryTileVariantOf("three", 2)).toBe("THUMBNAIL");
  });
});

describe("splitAttachedFilesIntoPicturesAndFiles", () => {
  it("keeps the pictures as one block and the other files in upload order; a folder is never a picture", () => {
    const { pictures, otherFiles } = splitAttachedFilesIntoPicturesAndFiles([
      { reference: "drive/1", name: "menu.pdf", isImage: false },
      { reference: "drive/2", name: "team.jpg", isImage: true },
      { reference: "drive/3", name: "Photos", isImage: true, isFolder: true },
      { reference: "drive/4", name: "shop.png", isImage: true },
    ]);
    expect(pictures.map((file) => file.reference)).toEqual(["drive/2", "drive/4"]);
    expect(otherFiles.map((file) => file.reference)).toEqual(["drive/1", "drive/3"]);
  });
});

describe("attachedFileTypeMarkOf", () => {
  it("names the type by the extension, with its tone", () => {
    expect(attachedFileTypeMarkOf({ name: "plan.pdf" })).toEqual({ mark: "PDF", kindLabel: "PDF", tone: "danger" });
    expect(attachedFileTypeMarkOf({ name: "prices.xlsx" })).toEqual({ mark: "XLS", kindLabel: "Excel", tone: "ok" });
    expect(attachedFileTypeMarkOf({ name: "list.csv" }).kindLabel).toBe("CSV");
    expect(attachedFileTypeMarkOf({ name: "letter.docx" }).tone).toBe("accent");
    expect(attachedFileTypeMarkOf({ name: "notes.md" })).toEqual({ mark: "MD", kindLabel: "MD", tone: "neutral" });
    expect(attachedFileTypeMarkOf({ name: "README" }).mark).toBe("FILE");
    expect(attachedFileTypeMarkOf({ name: "Photos", isFolder: true })).toEqual({ mark: "", kindLabel: "", tone: "accent" });
  });
});
