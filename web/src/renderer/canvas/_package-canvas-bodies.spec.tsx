import { afterEach, describe, expect, it } from "vitest";
import { canvasBodies, getPackageCanvasBody, packageCanvasBodies, registerCanvasBodies } from "./canvasBodies";
import { ImageGalleryCanvasBody } from "../../widgets/ImageGalleryConversationWidget/ImageGalleryCanvasBody";
import { ImageGalleryCanvasBody as ExportedImageGalleryCanvasBody } from "../../entries/renderer";

/** A host's own gallery body over the package's */
const HostGalleryBody = () => null;

describe("the package's canvas bodies stay reachable when a host replaces one", () => {
  afterEach(() => {
    registerCanvasBodies({ imageGallery: ImageGalleryCanvasBody });
  });

  it("answers the package's gallery body after a host registered its own", () => {
    registerCanvasBodies({ imageGallery: HostGalleryBody });

    expect(canvasBodies.imageGallery).toBe(HostGalleryBody);
    expect(getPackageCanvasBody("imageGallery")).toBe(ImageGalleryCanvasBody);
    expect(packageCanvasBodies.imageGallery).toBe(ImageGalleryCanvasBody);
  });

  it("keeps the package map frozen and exports the gallery body by name", () => {
    expect(Object.isFrozen(packageCanvasBodies)).toBe(true);
    expect(ExportedImageGalleryCanvasBody).toBe(ImageGalleryCanvasBody);
  });
});
