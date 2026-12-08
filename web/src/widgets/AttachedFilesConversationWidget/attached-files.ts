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

/** An upload the host is still sending, or that was refused: shown after the files with its name and its state. */
export interface AttachedFileUpload {
  key: string;
  name: string;
  /** `uploading`, or the reason it failed (a sentence for the owner) */
  state: "uploading" | { failed: string };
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
