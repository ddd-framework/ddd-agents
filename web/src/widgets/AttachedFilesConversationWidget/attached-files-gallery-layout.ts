import type { FilePreviewVariant } from "../_shared/file-preview-source";
import type { AttachedFile } from "./attached-files";

/**
 * The shapes of the picture block of the own message: one picture 4:3 (a portrait picture 3:4, narrower), two side by
 * side, three as one large and two small, four as 2 × 2; from five on the fourth tile carries "+N". Pure (no React).
 */
export const ATTACHED_FILES_GALLERY_SHAPES = {
  one: "one",
  onePortrait: "onePortrait",
  two: "two",
  three: "three",
  four: "four",
} as const;

export type AttachedFilesGalleryShape = (typeof ATTACHED_FILES_GALLERY_SHAPES)[keyof typeof ATTACHED_FILES_GALLERY_SHAPES];

/** The most tiles the block shows; the pictures beyond them are counted on the last tile. */
export const ATTACHED_FILES_GALLERY_TILES_MAX = 4;

/** How the picture block of a message is laid out. */
export interface AttachedFilesGalleryLayout {
  shape: AttachedFilesGalleryShape;
  /** How many tiles the block draws (at most {@link ATTACHED_FILES_GALLERY_TILES_MAX}). */
  tileCount: number;
  /** The pictures no tile shows: the "+N" of the last tile, 0 without one. */
  hiddenPictureCount: number;
}

/** The block of `pictureCount` pictures; null without a picture. Only a single picture taller than wide turns portrait. */
export const attachedFilesGalleryLayoutOf = (pictureCount: number, isFirstPicturePortrait: boolean): AttachedFilesGalleryLayout | null => {
  if (pictureCount <= 0) return null;
  if (pictureCount === 1) {
    return {
      shape: isFirstPicturePortrait ? ATTACHED_FILES_GALLERY_SHAPES.onePortrait : ATTACHED_FILES_GALLERY_SHAPES.one,
      tileCount: 1,
      hiddenPictureCount: 0,
    };
  }
  if (pictureCount === 2) return { shape: ATTACHED_FILES_GALLERY_SHAPES.two, tileCount: 2, hiddenPictureCount: 0 };
  if (pictureCount === 3) return { shape: ATTACHED_FILES_GALLERY_SHAPES.three, tileCount: 3, hiddenPictureCount: 0 };
  return {
    shape: ATTACHED_FILES_GALLERY_SHAPES.four,
    tileCount: ATTACHED_FILES_GALLERY_TILES_MAX,
    hiddenPictureCount: pictureCount - ATTACHED_FILES_GALLERY_TILES_MAX,
  };
};

/**
 * The size a tile reads its picture in: `TILE` (960 px, about twice the tile's width); only the two small tiles of
 * three stay below the thumbnail's 320 px at twice their width. The viewer reads `PREVIEW`.
 */
export const attachedFilesGalleryTileVariantOf = (shape: AttachedFilesGalleryShape, tileIndex: number): FilePreviewVariant =>
  shape === ATTACHED_FILES_GALLERY_SHAPES.three && tileIndex > 0 ? "THUMBNAIL" : "TILE";

/** The files of a message split for the block: the pictures, then the other files and folders, each in upload order. */
export interface AttachedFilesSplit {
  pictures: AttachedFile[];
  otherFiles: AttachedFile[];
}

/** The pictures as one block first, then the other files (a folder is never a picture). */
export const splitAttachedFilesIntoPicturesAndFiles = (files: AttachedFile[]): AttachedFilesSplit => ({
  pictures: files.filter((file) => file.isImage && file.isFolder !== true),
  otherFiles: files.filter((file) => !file.isImage || file.isFolder === true),
});

/** The tone of a file's type mark: a PDF red, a spreadsheet green, a text document the accent, anything else neutral. */
export const ATTACHED_FILE_TYPE_MARK_TONES = { danger: "danger", ok: "ok", accent: "accent", neutral: "neutral" } as const;

export type AttachedFileTypeMarkTone = (typeof ATTACHED_FILE_TYPE_MARK_TONES)[keyof typeof ATTACHED_FILE_TYPE_MARK_TONES];

/** The type mark of a file tile. */
export interface AttachedFileTypeMark {
  /** The short mark on the tile ("PDF", "XLS"); empty for a folder. */
  mark: string;
  /** The kind in the facts line ("PDF", "Excel"); the name of a format, never translated; empty for a folder. */
  kindLabel: string;
  tone: AttachedFileTypeMarkTone;
}

const SPREADSHEET_EXTENSIONS = ["xls", "xlsx", "csv", "ods", "numbers"];
const TEXT_DOCUMENT_EXTENSIONS = ["doc", "docx", "odt", "rtf", "pages"];

/** The type mark of a file by the extension of its name; a name without one is a plain "FILE". */
export const attachedFileTypeMarkOf = (file: Pick<AttachedFile, "name" | "isFolder">): AttachedFileTypeMark => {
  if (file.isFolder === true) return { mark: "", kindLabel: "", tone: ATTACHED_FILE_TYPE_MARK_TONES.accent };
  const extensionMatch = /\.([a-z0-9]{1,5})$/i.exec(file.name.trim());
  const extension = extensionMatch?.[1]?.toLowerCase() ?? "";
  if (extension === "pdf") return { mark: "PDF", kindLabel: "PDF", tone: ATTACHED_FILE_TYPE_MARK_TONES.danger };
  if (SPREADSHEET_EXTENSIONS.includes(extension)) {
    return { mark: "XLS", kindLabel: extension === "csv" ? "CSV" : "Excel", tone: ATTACHED_FILE_TYPE_MARK_TONES.ok };
  }
  if (TEXT_DOCUMENT_EXTENSIONS.includes(extension)) {
    return { mark: "DOC", kindLabel: "Word", tone: ATTACHED_FILE_TYPE_MARK_TONES.accent };
  }
  const mark = extension === "" ? "FILE" : extension.toUpperCase().slice(0, 4);
  return { mark, kindLabel: mark, tone: ATTACHED_FILE_TYPE_MARK_TONES.neutral };
};
