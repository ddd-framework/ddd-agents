// Files pasted into the chat input (Cmd/Ctrl+V): a screenshot, copied pictures, files copied in the file manager.
// The chat entry loads no optional peer, so this is the paste half of the admin UI's file intake
// (`@mgamadeus/ddd-admin-ui/files` › `fileIntake.ts`: `isPasteOfFiles`, `readTransferredFiles`) with the same rules:
// keep the two alike.

/** What a paste of files handed over. */
export interface PastedFiles {
  files: File[];
  /** Handed over but not readable: a pasted folder (a browser hands over its name only, never its content). */
  unreadableNames: string[];
}

/** The part of a paste's `clipboardData` the reader uses. */
export interface PastedFilesClipboard {
  readonly types: readonly string[] | DOMStringList;
  readonly files?: FileList | readonly File[] | null;
  getData: (format: string) => string;
}

/** Files the operating system writes on its own: never part of what a person pastes. */
const IGNORED_NAMES: ReadonlySet<string> = new Set([".DS_Store", "Thumbs.db", "desktop.ini", ".localized"]);

/**
 * A paste hands over files, not text: it carries files, and it is not a copy out of an office program or a web page —
 * those hand over their text together with a picture of it (a range of a spreadsheet, a paragraph); the text is what
 * was meant then.
 */
export const isPasteOfFiles = (clipboard: PastedFilesClipboard | null | undefined): boolean => {
  if (!clipboard) return false;
  const types = Array.from(clipboard.types);
  if (!types.includes("Files")) return false;
  const carriesRichText = types.includes("text/html") || types.includes("text/rtf");
  return !(carriesRichText && clipboard.getData("text/plain").trim() !== "");
};

/**
 * A file without a type may be a pasted folder without content: reading its first byte fails then. Its size tells
 * nothing (a folder reports what the file system says, on APFS any number), so every file without a type is probed;
 * a file with a type is a file.
 */
const isReadable = async (file: File): Promise<boolean> => {
  if (file.type !== "") return true;
  try {
    await file.slice(0, 1).arrayBuffer();
    return true;
  } catch {
    return false;
  }
};

/** Reads the pasted files. Take `clipboardData` inside the paste handler: it is emptied once the handler returned. */
export const readPastedFiles = async (clipboard: PastedFilesClipboard): Promise<PastedFiles> => {
  const handedOver = Array.from(clipboard.files ?? []);
  const pasted: PastedFiles = { files: [], unreadableNames: [] };
  for (const file of handedOver) {
    if (IGNORED_NAMES.has(file.name) || file.name.startsWith("._")) continue;
    if (await isReadable(file)) pasted.files.push(file);
    else pasted.unreadableNames.push(file.name);
  }
  return pasted;
};
