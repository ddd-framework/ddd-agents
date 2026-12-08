import { createRoot, type Root } from "react-dom/client";
import type { AgentsGalleryImage } from "../../provider/environment";
import { translateText } from "../../provider/environment";
import { FileViewer } from "./FileViewer";
import type { FileViewerPicture } from "./file-viewer-picture";

interface OpenPageFileViewer {
  readonly root: Root;
  readonly container: HTMLElement;
}

let openPageFileViewer: OpenPageFileViewer | null = null;

/** Closes the file viewer `openFileViewerOverPage` opened, if one is open. */
export const closeFileViewerOverPage = (): void => {
  const pageFileViewer = openPageFileViewer;
  if (pageFileViewer === null) return;
  openPageFileViewer = null;
  pageFileViewer.root.unmount();
  pageFileViewer.container.remove();
};

/**
 * Opens the file viewer over the page from code that renders nothing itself (`openImageGallery` of a composed view):
 * in a root of its own at the end of `body`, with the app-wide environment. A second call replaces the open viewer.
 * False without a document or without a picture. A widget that renders shows `FileViewer` itself instead, so the
 * pictures are read with the agent space of its conversation.
 */
export const openFileViewerOverPage = (pictures: FileViewerPicture[], startIndex: number): boolean => {
  if (typeof document === "undefined" || pictures.length === 0) return false;
  closeFileViewerOverPage();
  const container = document.createElement("div");
  container.setAttribute("data-agents-file-viewer-root", "");
  document.body.appendChild(container);
  const root = createRoot(container);
  openPageFileViewer = { root, container };
  root.render(<FileViewer pictures={pictures} startIndex={startIndex} onClose={closeFileViewerOverPage} />);
  return true;
};

/** The pictures of a gallery the app opens (`AgentsGalleryImage`), as the viewer shows them. */
export const fileViewerPicturesOfGalleryImages = (images: AgentsGalleryImage[]): FileViewerPicture[] =>
  images.map((image) => ({
    key: image.id,
    url: image.url,
    name: image.name !== undefined && image.name.trim() !== "" ? image.name : translateText("Picture"),
  }));

/** `openImageGallery`'s default: the images in the file viewer over the page. */
export const openImagesInFileViewerOverPage = (images: AgentsGalleryImage[], startIndex: number): boolean =>
  openFileViewerOverPage(fileViewerPicturesOfGalleryImages(images), startIndex);
