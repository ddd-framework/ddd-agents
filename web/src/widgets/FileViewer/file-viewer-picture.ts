import { useEffect, useState } from "react";
import { type FilePictureState, type FilePreviewVariant, useFilePictureUrl } from "../_shared/file-preview-source";

/**
 * A picture the file viewer shows. It is read by its `url` (an image of a gallery the app or a composed view opened),
 * else by `readUrl` (a store's own short-lived URL, e.g. a `DriveFiles` card), else by its file `reference`
 * (`drive/812`, through the host's `FilePreviewSource`: `PREVIEW` on the stage, `THUMBNAIL` in the row). The reference
 * also names the file for the viewer's "Download" and "Show in Files".
 */
export interface FileViewerPicture {
  /** The name in the head and in the labels. */
  name: string;
  /** A file reference (`<source>/<id>`); the viewer's "Download" and "Show in Files" are offered for it only. */
  reference?: string;
  /** The picture's address: `https:`, `http:`, `blob:` or a raster `data:image/…` URL; any other is not shown. */
  url?: string;
  /** Reads the picture's address when the viewer shows it; keep the function stable (a new one reads again). */
  readUrl?: (signal: AbortSignal) => Promise<string>;
  /** A small picture for the thumbnail row; without one the row reads the picture itself. */
  thumbnailUrl?: string;
  /** Identifies the picture among the others; default the reference, else the URL, else its place. */
  key?: string;
}

/** The key of a picture among the viewer's pictures. */
export const fileViewerPictureKeyOf = (picture: FileViewerPicture, pictureIndex: number): string =>
  picture.key ?? picture.reference ?? picture.url ?? `picture-${pictureIndex}`;

const SAFE_PICTURE_URL_PATTERN = /^(?:https?:|blob:|data:image\/(?:png|jpe?g|gif|webp|avif);)/i;

/** Whether the viewer puts this address into an `<img>`: web, blob and raster data addresses only. */
export const isFileViewerPictureUrl = (url: string): boolean => SAFE_PICTURE_URL_PATTERN.test(url.trim());

const LOADING_PICTURE: FilePictureState = { url: null, status: "loading" };
const FAILED_PICTURE: FilePictureState = { url: null, status: "failed" };

const settledPictureOf = (url: string): FilePictureState => (isFileViewerPictureUrl(url) ? { url, status: "loaded" } : FAILED_PICTURE);

/** The address of a viewer picture in one size: through the file preview source, the URL, or the picture's reader. */
export const useFileViewerPictureUrl = (picture: FileViewerPicture, variant: FilePreviewVariant): FilePictureState => {
  const directUrl = variant === "THUMBNAIL" ? (picture.thumbnailUrl ?? picture.url) : picture.url;
  const { readUrl } = picture;
  const reference = directUrl === undefined && readUrl === undefined ? (picture.reference ?? null) : null;
  const pictureByReference = useFilePictureUrl(reference, variant);
  const [readPicture, setReadPicture] = useState<FilePictureState>(LOADING_PICTURE);

  useEffect(() => {
    if (directUrl !== undefined || readUrl === undefined) return undefined;
    const abortController = new AbortController();
    setReadPicture(LOADING_PICTURE);
    readUrl(abortController.signal)
      .then((url) => {
        if (!abortController.signal.aborted) setReadPicture(settledPictureOf(url));
      })
      .catch(() => {
        if (!abortController.signal.aborted) setReadPicture(FAILED_PICTURE);
      });
    return () => abortController.abort();
  }, [directUrl, readUrl]);

  if (directUrl !== undefined) return settledPictureOf(directUrl);
  if (readUrl !== undefined) return readPicture;
  if (reference !== null) return pictureByReference;
  return FAILED_PICTURE;
};
