import { describe, expect, it } from "vitest";
import {
  IMAGE_GALLERY_MAX_FILES,
  IMAGE_GALLERY_MAX_FILES_WITHOUT_SELECTION,
  parseImageGalleryPayload,
} from "./image-gallery-payload";

const buildPayload = (selection: string, fileCount: number): string =>
  JSON.stringify({
    type: "ImageGallery",
    selection,
    files: Array.from({ length: fileCount }, (_, position) => ({ reference: `drive/${800 + position}` })),
  });

describe("image-gallery-payload — how many pictures one gallery holds", () => {
  it("keeps twelve lettered pictures when the owner picks", () => {
    const gallery = parseImageGalleryPayload(buildPayload("many", 20));
    expect(gallery?.files).toHaveLength(IMAGE_GALLERY_MAX_FILES);
    expect(gallery?.files[11].letter).toBe("L");
  });

  it("keeps a whole batch in a gallery to look at, numbering the tiles after L", () => {
    const gallery = parseImageGalleryPayload(buildPayload("none", 40));
    expect(gallery?.files).toHaveLength(IMAGE_GALLERY_MAX_FILES_WITHOUT_SELECTION);
    expect(gallery?.files[11].letter).toBe("L");
    expect(gallery?.files[12].letter).toBe("13");
    expect(gallery?.files[35].reference).toBe("drive/835");
  });
});
