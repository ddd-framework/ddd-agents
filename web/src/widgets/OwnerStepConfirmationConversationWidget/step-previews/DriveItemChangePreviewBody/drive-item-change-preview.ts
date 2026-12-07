import type { ConversationStepPreview } from "../../../../contract/conversation";
import type { AgentsIconName } from "../../../../provider/components";
import { textKey } from "../../../../provider/text-key";
import type { StepPreviewHeader, StepPreviewRunAction } from "../step-preview-body-props";

/** The preview kind this body draws (`AgentStepPreview::KIND_DRIVE_ITEM_CHANGE`). */
export const DRIVE_ITEM_CHANGE_PREVIEW_KIND = "DRIVE_ITEM_CHANGE";

/**
 * The changes a drive preview names, exactly `AgentConnectionDriveStepsService::STEPS` plus `CREATE_FILE` (a new text
 * file: `createFile`).
 */
export const DRIVE_ITEM_CHANGES = [
  "CREATE_FILE",
  "CREATE_FOLDER",
  "UPLOAD",
  "CREATE_DOCUMENT",
  "REPLACE_CONTENT",
  "RENAME",
  "MOVE",
  "TRASH",
  "EDIT_DOC",
  "EDIT_SLIDES",
  "UPDATE_SHEET",
  "APPEND_SHEET",
  "COMMENT",
  "REPLY",
  "RESOLVE",
  "COPY_BATCH",
] as const;

export type DriveItemChange = (typeof DRIVE_ITEM_CHANGES)[number];

/** One cell of a sheet write as the server cut it: a text, a number or a truth value. */
export type DriveSheetCell = string | number | boolean;

/** The item a drive change works on, as read for the step (or the new item a create makes). Every field is data. */
export interface DriveChangeItem {
  name: string;
  /** `AgentConnectionDriveItem::KIND_*`: FOLDER, FILE, GOOGLE_DOC, GOOGLE_SHEET, GOOGLE_SLIDES, GOOGLE_OTHER */
  kind: string | null;
  mimeType: string | null;
  sizeBytes: number | null;
  /** ATOM date-time of the last change */
  modifiedAt: string | null;
  modifiedByName: string | null;
  /** The provider's own page of the item (https only) */
  webViewLink: string | null;
}

/** The fields of a `DRIVE_ITEM_CHANGE` preview (`AgentConnectionDriveStepsService::buildStepPreview()`). */
export interface DriveItemChangePreview {
  change: DriveItemChange;
  /** The account the step runs through ("Anna (Google)") and its provider; null in a preview stored before */
  connectionName: string | null;
  provider: string | null;
  driveName: string | null;
  /** The folder the item lies in, or the folder a new item lands in; folder names joined with `/`, "" = the top */
  folderPath: string | null;
  item: DriveChangeItem | null;
  /** RENAME: the new name */
  newName: string | null;
  /** MOVE: the folder the item moves into */
  toFolderPath: string | null;
  /** The start of a new file's or document's text (plain text) */
  textExcerpt: string | null;
  /** A sheet write: its range and its first rows */
  range: string | null;
  rows: DriveSheetCell[][];
  /** The rows of the whole sheet write */
  rowCount: number | null;
  /** The start of a comment or reply (plain text) */
  commentExcerpt: string | null;
  /** COPY_BATCH: how many parts, and the first names (a folder ends in `/`) */
  itemCount: number | null;
  itemNames: string[];
}

const readText = (value: unknown): string | null => (typeof value === "string" && value.trim() !== "" ? value : null);

const readPath = (value: unknown): string | null => (typeof value === "string" ? value : null);

const readCount = (value: unknown): number | null =>
  typeof value === "number" && Number.isInteger(value) && value >= 0 ? value : null;

const isDriveItemChange = (value: unknown): value is DriveItemChange =>
  typeof value === "string" && (DRIVE_ITEM_CHANGES as readonly string[]).includes(value);

/** A provider link the browser may open: https only, never another scheme a record could carry. */
export const readSafeWebLink = (value: unknown): string | null => {
  if (typeof value !== "string") return null;
  const link = value.trim();
  if (!/^https:\/\/[^\s]+$/i.test(link)) return null;
  try {
    return new URL(link).protocol === "https:" ? link : null;
  } catch {
    return null;
  }
};

const readItem = (value: unknown): DriveChangeItem | null => {
  if (typeof value !== "object" || value === null || Array.isArray(value)) return null;
  const fields = value as Record<string, unknown>;
  const name = readText(fields.name);
  if (name === null) return null;
  return {
    name,
    kind: readText(fields.kind),
    mimeType: readText(fields.mimeType),
    sizeBytes: readCount(fields.sizeBytes),
    modifiedAt: readText(fields.modifiedAt),
    modifiedByName: readText(fields.modifiedByName),
    webViewLink: readSafeWebLink(fields.webViewLink),
  };
};

const readCell = (value: unknown): DriveSheetCell =>
  typeof value === "string" || typeof value === "boolean" || (typeof value === "number" && Number.isFinite(value)) ? value : "";

const readRows = (value: unknown): DriveSheetCell[][] =>
  Array.isArray(value) ? value.filter((row): row is unknown[] => Array.isArray(row)).map((row) => row.map(readCell)) : [];

const readNames = (value: unknown): string[] =>
  Array.isArray(value) ? value.filter((name): name is string => typeof name === "string" && name.trim() !== "") : [];

/** The preview's fields, or null when the data names no known change (the step then shows its two lines alone). */
export const parseDriveItemChangePreview = (data: Record<string, unknown>): DriveItemChangePreview | null => {
  if (!isDriveItemChange(data.change)) return null;
  return {
    change: data.change,
    connectionName: readText(data.connectionName),
    provider: readText(data.provider),
    driveName: readText(data.driveName),
    folderPath: readPath(data.folderPath),
    item: readItem(data.item),
    newName: readText(data.newName),
    toFolderPath: readPath(data.toFolderPath),
    textExcerpt: readText(data.textExcerpt),
    range: readText(data.range),
    rows: readRows(data.rows),
    rowCount: readCount(data.rowCount),
    commentExcerpt: readText(data.commentExcerpt),
    itemCount: readCount(data.itemCount),
    itemNames: readNames(data.itemNames),
  };
};

/** The place as the owner reads it: the drive, then each folder (`Team › Kunden › Berg`); null without a drive name. */
export const describeDrivePlace = (driveName: string | null, folderPath: string | null): string | null => {
  const segments = [driveName ?? "", ...(folderPath ?? "").split("/")].map((segment) => segment.trim()).filter((segment) => segment !== "");
  return segments.length > 0 ? segments.join(" › ") : null;
};

/** The icon of a change (existing package icon names only). */
export const DRIVE_ITEM_CHANGE_ICON: Readonly<Record<DriveItemChange, AgentsIconName>> = {
  CREATE_FILE: "fileAdd",
  CREATE_FOLDER: "folderAdd",
  UPLOAD: "upload",
  CREATE_DOCUMENT: "fileAdd",
  REPLACE_CONTENT: "fileEdit",
  RENAME: "edit",
  MOVE: "fileMove",
  TRASH: "trash",
  EDIT_DOC: "fileEdit",
  EDIT_SLIDES: "fileEdit",
  UPDATE_SHEET: "fileEdit",
  APPEND_SHEET: "fileEdit",
  COMMENT: "message",
  REPLY: "message",
  RESOLVE: "check",
  COPY_BATCH: "copy",
};

/** The changes whose place is where a new item lands (shown as the target), not where an item lies. */
export const DRIVE_CHANGES_INTO_A_FOLDER: readonly DriveItemChange[] = ["CREATE_FILE", "CREATE_FOLDER", "UPLOAD", "CREATE_DOCUMENT", "COPY_BATCH"];

/** The icon of an item by its kind and content type. */
export const driveItemIconOf = (item: Pick<DriveChangeItem, "kind" | "mimeType">): AgentsIconName => {
  if (item.kind === "FOLDER") return "folder";
  if ((item.mimeType ?? "").startsWith("image/")) return "image";
  if (item.kind === "FILE" || item.kind === null) return "file";
  return "document";
};

/** The type of a native document as the owner reads it; null for a plain file (its extension names it). */
export const DRIVE_NATIVE_KIND_LABEL: Readonly<Record<string, string>> = {
  FOLDER: textKey("Folder"),
  GOOGLE_DOC: textKey("Document"),
  GOOGLE_SHEET: textKey("Spreadsheet"),
  GOOGLE_SLIDES: textKey("Presentation"),
};

/**
 * The Run button per change (board CWG-13): the verb of the step, the trash in the danger tone. A change without an
 * entry keeps "Run" (an edit, a sheet write, a comment).
 */
export const DRIVE_ITEM_CHANGE_RUN_ACTIONS: Readonly<Partial<Record<DriveItemChange, StepPreviewRunAction>>> = {
  CREATE_FILE: { label: textKey("Create"), icon: "fileAdd", isDestructive: false },
  CREATE_FOLDER: { label: textKey("Create"), icon: "folderAdd", isDestructive: false },
  CREATE_DOCUMENT: { label: textKey("Create"), icon: "fileAdd", isDestructive: false },
  UPLOAD: { label: textKey("Upload"), icon: "upload", isDestructive: false },
  RENAME: { label: textKey("Rename"), icon: "edit", isDestructive: false },
  MOVE: { label: textKey("Move"), icon: "fileMove", isDestructive: false },
  TRASH: { label: textKey("Move to the trash"), icon: "trash", isDestructive: true },
  COPY_BATCH: { label: textKey("Copy"), icon: "copy", isDestructive: false },
  REPLACE_CONTENT: { label: textKey("Replace"), icon: "fileEdit", isDestructive: false },
  EDIT_DOC: { label: textKey("Save the change"), icon: "fileEdit", isDestructive: false },
  EDIT_SLIDES: { label: textKey("Save the change"), icon: "fileEdit", isDestructive: false },
  UPDATE_SHEET: { label: textKey("Overwrite"), icon: "fileEdit", isDestructive: false },
  APPEND_SHEET: { label: textKey("Add the rows"), icon: "fileEdit", isDestructive: false },
  COMMENT: { label: textKey("Comment"), icon: "message", isDestructive: false },
  REPLY: { label: textKey("Reply"), icon: "message", isDestructive: false },
  RESOLVE: { label: textKey("Resolve"), icon: "check", isDestructive: false },
};

/** The Run button of a `DRIVE_ITEM_CHANGE` step, or null (unknown change: "Run"). */
export const readDriveItemChangeRunAction = (preview: ConversationStepPreview): StepPreviewRunAction | null => {
  const change = preview.data.change;
  return isDriveItemChange(change) ? (DRIVE_ITEM_CHANGE_RUN_ACTIONS[change] ?? null) : null;
};

/**
 * What the step does, as the head of the step (board CWG-13: "Rename the file", "Move 4 files", "Move to the trash",
 * "Create a folder"), a text key per change; a batch counts its parts.
 */
export const DRIVE_ITEM_CHANGE_TITLE: Readonly<Record<DriveItemChange, string>> = {
  CREATE_FILE: textKey("Create a text file"),
  CREATE_FOLDER: textKey("Create a folder"),
  UPLOAD: textKey("Upload a file"),
  CREATE_DOCUMENT: textKey("Create a document"),
  REPLACE_CONTENT: textKey("Replace the content of a file"),
  RENAME: textKey("Rename a file"),
  MOVE: textKey("Move a file"),
  TRASH: textKey("Move to the trash"),
  EDIT_DOC: textKey("Edit a document"),
  EDIT_SLIDES: textKey("Edit a presentation"),
  UPDATE_SHEET: textKey("Overwrite cells of a spreadsheet"),
  APPEND_SHEET: textKey("Add rows to a spreadsheet"),
  COMMENT: textKey("Comment on a file"),
  REPLY: textKey("Reply to a comment"),
  RESOLVE: textKey("Resolve a comment"),
  COPY_BATCH: textKey("Copy %count% file"),
};

/** The head of a `DRIVE_ITEM_CHANGE` step (in place of its two consent lines), or null for an unknown change. */
export const readDriveItemChangeHeader = (preview: ConversationStepPreview): StepPreviewHeader | null => {
  const drivePreview = parseDriveItemChangePreview(preview.data);
  if (drivePreview === null) return null;
  const isFolder = drivePreview.item?.kind === "FOLDER";
  const title =
    drivePreview.change === "RENAME" && isFolder
      ? textKey("Rename a folder")
      : drivePreview.change === "MOVE" && isFolder
        ? textKey("Move a folder")
        : DRIVE_ITEM_CHANGE_TITLE[drivePreview.change];
  const count = drivePreview.change === "COPY_BATCH" ? (drivePreview.itemCount ?? drivePreview.itemNames.length) : 1;
  return {
    icon: DRIVE_ITEM_CHANGE_ICON[drivePreview.change],
    title,
    titleReplacements: { count },
    titleContext: count === 1 ? "one" : "other",
    kicker: drivePreview.connectionName,
    provider: drivePreview.provider,
    capability: "FILES",
    isDestructive: drivePreview.change === "TRASH",
  };
};
