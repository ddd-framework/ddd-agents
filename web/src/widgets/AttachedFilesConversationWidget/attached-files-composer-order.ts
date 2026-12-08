import type { AttachedFile, AttachedFileUpload } from "./attached-files";

/** One tile of the composer's files: a stored file or an upload, in the order the tiles are drawn. */
export type AttachedFilesComposerTile =
  | { readonly kind: "file"; readonly key: string; readonly file: AttachedFile }
  | { readonly kind: "upload"; readonly key: string; readonly upload: AttachedFileUpload };

/**
 * What the composer remembers of one tile between two renders: its place, and for an upload what it may become (the
 * file reference it carried, its name). Plain data; the order of a list of slots is the order of the tiles.
 */
export interface AttachedFilesComposerSlot {
  readonly kind: "file" | "upload";
  /** The file's reference, or the upload's key. */
  readonly key: string;
  readonly name: string;
  /** An upload's `fileReference`, the file it becomes. */
  readonly fileReference?: string;
}

/** The tiles in their order, and the slots to hand to the next call. */
export interface AttachedFilesComposerOrder {
  readonly tiles: AttachedFilesComposerTile[];
  readonly slots: AttachedFilesComposerSlot[];
}

const slotOfTile = (tile: AttachedFilesComposerTile): AttachedFilesComposerSlot =>
  tile.kind === "file"
    ? { kind: "file", key: tile.key, name: tile.file.name }
    : {
        kind: "upload",
        key: tile.key,
        name: tile.upload.name,
        ...(typeof tile.upload.fileReference === "string" && tile.upload.fileReference !== "" ? { fileReference: tile.upload.fileReference } : {}),
      };

/**
 * The composer's files and uploads as ONE ordered list: every tile keeps the place it first appeared at, and a file
 * takes the place of the upload it came from, so a tile does not jump when its upload finishes. A file is the
 * upload's when the upload carried its reference (`AttachedFileUpload.fileReference`) in an earlier render, else when
 * an upload that is gone now and named no file had the file's name. New tiles go to the end: new files before new uploads (the first
 * render therefore draws files, then uploads, as before). Pure: `previousSlots` is what the last call returned
 * (empty on the first).
 */
export const orderAttachedFilesComposerTiles = (
  previousSlots: readonly AttachedFilesComposerSlot[],
  files: readonly AttachedFile[],
  uploads: readonly AttachedFileUpload[],
): AttachedFilesComposerOrder => {
  const fileByReference = new Map<string, AttachedFile>();
  for (const file of files) if (!fileByReference.has(file.reference)) fileByReference.set(file.reference, file);
  const uploadByKey = new Map<string, AttachedFileUpload>();
  for (const upload of uploads) if (!uploadByKey.has(upload.key)) uploadByKey.set(upload.key, upload);

  const previousFileReferences = new Set(previousSlots.filter((slot) => slot.kind === "file").map((slot) => slot.key));
  const newFileReferences = new Set([...fileByReference.keys()].filter((reference) => !previousFileReferences.has(reference)));

  // The new file each gone upload becomes: first by the reference it carried, then by its name.
  const fileReferenceOfGoneUploadIndex = new Map<number, string>();
  const goneUploadIndexes = previousSlots
    .map((slot, index) => (slot.kind === "upload" && !uploadByKey.has(slot.key) ? index : -1))
    .filter((index) => index >= 0);
  for (const index of goneUploadIndexes) {
    const fileReference = previousSlots[index]!.fileReference;
    if (fileReference !== undefined && newFileReferences.has(fileReference)) {
      fileReferenceOfGoneUploadIndex.set(index, fileReference);
      newFileReferences.delete(fileReference);
    }
  }
  // An upload that named its file never takes another by the name: two uploads of one name keep their own files.
  for (const index of goneUploadIndexes) {
    if (fileReferenceOfGoneUploadIndex.has(index) || previousSlots[index]!.fileReference !== undefined) continue;
    const name = previousSlots[index]!.name;
    const sameNamedReference = [...newFileReferences].find((reference) => fileByReference.get(reference)!.name === name);
    if (sameNamedReference !== undefined) {
      fileReferenceOfGoneUploadIndex.set(index, sameNamedReference);
      newFileReferences.delete(sameNamedReference);
    }
  }

  const tiles: AttachedFilesComposerTile[] = [];
  const placedFileReferences = new Set<string>();
  const placedUploadKeys = new Set<string>();
  const placeFile = (reference: string) => {
    const file = fileByReference.get(reference);
    if (file === undefined || placedFileReferences.has(reference)) return;
    placedFileReferences.add(reference);
    tiles.push({ kind: "file", key: reference, file });
  };
  const placeUpload = (key: string) => {
    const upload = uploadByKey.get(key);
    if (upload === undefined || placedUploadKeys.has(key)) return;
    placedUploadKeys.add(key);
    tiles.push({ kind: "upload", key, upload });
  };
  previousSlots.forEach((slot, index) => {
    if (slot.kind === "file") placeFile(slot.key);
    else if (uploadByKey.has(slot.key)) placeUpload(slot.key);
    else {
      const becomesReference = fileReferenceOfGoneUploadIndex.get(index);
      if (becomesReference !== undefined) placeFile(becomesReference);
    }
  });
  for (const file of files) placeFile(file.reference);
  for (const upload of uploads) placeUpload(upload.key);
  return { tiles, slots: tiles.map(slotOfTile) };
};
