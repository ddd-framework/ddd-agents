import { getAttachedFilesMax } from "../../provider/environment";
import { parseDriveDateTimeMs } from "../DriveFilesConversationWidget/shared/drive-files";
import type { ConversationComposerWidget } from "../../renderer/conversation-composer-widget";

/**
 * The `AttachedFiles` fence (`AttachedFilesConversationWidget.php`): files the owner attached to a message, named by
 * reference (`drive/812`), with the name the host stored them under and whether each is a picture or a whole folder.
 * The owner's message carries it; the agent reads the references and works with them like any other file or folder.
 */
export interface AttachedFile {
  /** `<source>/<id>`, never a URL */
  reference: string;
  name: string;
  /** A picture: the chip shows its thumbnail (`FilePreviewSource`) */
  isImage: boolean;
  /**
   * A folder (`drive/<folderId>`): the owner attached a whole folder, the agent lists it (listFiles, findFiles `in`)
   * instead of reading it. The chip shows a folder. Absent = a file.
   */
  isFolder?: boolean;
  /** The file's size in bytes, when the composer knew it (a whole number, 0 or more). Absent = not known. */
  size?: number;
  /**
   * When the file was last changed, when the composer knew it: an offsetless UTC `Y-m-d H:i:s` or an ISO date-time.
   * Absent = not known.
   */
  modifiedAt?: string;
}

/**
 * An upload the host is still sending, or that was refused: shown after the files with its name and its state. The
 * host's own state of the upload, never part of the block (the composer sends only the files).
 */
export interface AttachedFileUpload {
  key: string;
  name: string;
  /** `uploading`, or the reason it failed (a sentence for the owner) */
  state: "uploading" | { failed: string };
  /**
   * How far a running upload is, from 0 to 1 (clamped). Absent: `sentBytes` / `totalBytes`, else not known (the progress
   * line runs without an end).
   */
  progress?: number;
  /** The bytes sent so far of a running upload; with `totalBytes` its progress when `progress` is absent. */
  sentBytes?: number;
  /** The upload's whole size in bytes. */
  totalBytes?: number;
  /** Whether a refused upload can be sent again (its retry button, with the strip's `onRetryUpload`). Default true. */
  canRetry?: boolean;
  /** The tile's test id (its parts `-remove-button`, `-retry-button`, …). Default `<testId>-upload`. */
  testId?: string;
  /**
   * The host's preview of a picture being uploaded (e.g. an object URL of the picked file, `URL.createObjectURL`): the
   * composer tile shows it as its thumbnail instead of the type mark. A URL the host owns, drawn only as the `src` of
   * an `<img>` (never as markup); `blob:`, `data:image/…`, `https:`, `http:` and a path on the page's own origin are
   * taken, anything else is left out (`attachedFileUploadPreviewUrlOf`). A picture that does not load falls back to
   * the type mark. The host revokes an object URL when it no longer needs it.
   */
  previewUrl?: string;
  /**
   * The reference of the file this upload becomes (`drive/812`), once the host knows it: when the upload is gone and
   * that file is among the files, the file takes the upload's place in the composer
   * (`orderAttachedFilesComposerTiles`). Without it an upload that is gone hands its place to a new file of its name.
   */
  fileReference?: string;
}

const UPLOAD_PREVIEW_URL_PATTERN = /^(?:blob:|data:image\/|https:\/\/|http:\/\/|\/(?![/\\]))/i;
/** Characters the URL parser drops inside a URL: `/\t/host` would become `//host`, another origin. */
const URL_PARSER_STRIPPED_CHARACTERS = /[\t\n\r]/;

/**
 * An upload's `previewUrl` when it is one the composer draws (`blob:`, `data:image/…`, `https:`, `http:`, or a path
 * on the page's own origin: one `/` not followed by `/` or `\`, which a browser reads as `//`), else `null`; a URL
 * with a tab or line break inside (the browser drops them, `/\t/host` would reach another origin) is left out.
 */
export const attachedFileUploadPreviewUrlOf = (upload: AttachedFileUpload): string | null => {
  const previewUrl = upload.previewUrl;
  if (typeof previewUrl !== "string") return null;
  const trimmedPreviewUrl = previewUrl.trim();
  if (URL_PARSER_STRIPPED_CHARACTERS.test(trimmedPreviewUrl)) return null;
  return UPLOAD_PREVIEW_URL_PATTERN.test(trimmedPreviewUrl) ? trimmedPreviewUrl : null;
};

/**
 * How far a running upload is, from 0 to 1: its `progress`, else `sentBytes` of `totalBytes`; `null` when not known
 * (no figure, a figure that is no number, a total of 0) or for a refused upload.
 */
export const attachedFileUploadProgressOf = (upload: AttachedFileUpload): number | null => {
  if (upload.state !== "uploading") return null;
  const clamp = (value: number) => Math.min(1, Math.max(0, value));
  if (typeof upload.progress === "number" && Number.isFinite(upload.progress)) return clamp(upload.progress);
  const { sentBytes, totalBytes } = upload;
  if (typeof sentBytes === "number" && typeof totalBytes === "number" && Number.isFinite(sentBytes) && Number.isFinite(totalBytes) && totalBytes > 0) {
    return clamp(sentBytes / totalBytes);
  }
  return null;
};

/** The action of the host's state line below the composer's files: a button with the host's label. */
export interface AttachedFilesStatusLineAction {
  /** Shown as it comes (the host's text). */
  label: string;
  onSelect: () => void;
  disabled?: boolean;
}

/**
 * The host's state line below the composer's files: one sentence about all of them (e.g. "The files are being
 * checked…") with an optional action. The package draws it; what it says and does is the host's.
 */
export interface AttachedFilesStatusLine {
  /** Shown as it comes (the host's text). */
  text: string;
  /** `neutral` (default), `warning` or `danger`: the line's colour. */
  tone?: "neutral" | "warning" | "danger";
  /** A spinner before the text while the host's step runs. */
  isBusy?: boolean;
  action?: AttachedFilesStatusLineAction;
}

export const ATTACHED_FILES_WIDGET_TYPE = "AttachedFiles";

/** The most files one message carries by default; the app's value is `AgentsEnvironment.attachedFilesMax` (`getAttachedFilesMax()`). */
export const ATTACHED_FILES_MAX = 12;

const FILE_REFERENCE_PATTERN = /^[a-z][a-z0-9-]{0,31}\/[A-Za-z0-9_-]{1,128}$/;

/** A size the block may carry: a whole number of bytes, 0 or more. */
const isAttachedFileSize = (value: unknown): value is number =>
  typeof value === "number" && Number.isSafeInteger(value) && value >= 0;

/** Reads the files of a payload or of composer fields; a file without a valid reference is left out. */
export const readAttachedFiles = (fields: unknown): AttachedFile[] => {
  const rawFiles = fields && typeof fields === "object" ? (fields as { files?: unknown }).files : undefined;
  if (!Array.isArray(rawFiles)) return [];
  const attachedFiles: AttachedFile[] = [];
  const maxFiles = getAttachedFilesMax();
  for (const rawFile of rawFiles) {
    if (attachedFiles.length >= maxFiles || !rawFile || typeof rawFile !== "object") continue;
    const { reference, name, isImage, isFolder, size, modifiedAt } = rawFile as Record<string, unknown>;
    if (typeof reference !== "string" || !FILE_REFERENCE_PATTERN.test(reference)) continue;
    attachedFiles.push({
      reference,
      name: typeof name === "string" && name.trim() !== "" ? name.trim() : reference,
      isImage: isImage === true && isFolder !== true,
      ...(isFolder === true ? { isFolder: true } : {}),
      ...(isAttachedFileSize(size) ? { size } : {}),
      ...(typeof modifiedAt === "string" && parseDriveDateTimeMs(modifiedAt) !== null ? { modifiedAt: modifiedAt.trim() } : {}),
    });
  }
  return attachedFiles;
};

export const parseAttachedFilesPayload = (raw: string): AttachedFile[] => {
  try {
    return readAttachedFiles(JSON.parse(raw));
  } catch {
    return [];
  }
};

/**
 * The composer widget a host holds for files it uploaded (`AgentChat`'s `hostComposerWidgets`): sent as an
 * `AttachedFiles` fence with the owner's next message. The host clears it in `onComposerWidgetsSent`.
 */
export const buildAttachedFilesComposerWidget = (
  attachedFiles: AttachedFile[],
  composerWidgetId: string = ATTACHED_FILES_WIDGET_TYPE,
): ConversationComposerWidget => ({
  composerWidgetId,
  widgetName: ATTACHED_FILES_WIDGET_TYPE,
  fields: { files: attachedFiles.slice(0, getAttachedFilesMax()).map((file) => ({ ...file })) },
});
