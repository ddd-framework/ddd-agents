import { parseUnifiedDiff, type UnifiedDiffHunk } from "./parse-unified-diff";

// The content of a file as a recorded change wrote it, rebuilt from the change's unified diff. A diff holds the whole
// new file only in two cases, and only those are answered: an added file, and a diff whose hunks span the file from
// its first line to its last. Pure, so the rule is covered by tests.

export interface ContentFromUnifiedDiffOptions {
  /** The operation of the change (`ADDED`, `MODIFIED`, `DELETED`, `RENAMED`, `DIRECTORY_CREATED`), when known. */
  changeType?: string | null;
  /**
   * The size of the new file in bytes, when known: for a file that is not new it is the proof that the hunks reach
   * the file's end (a hunk that starts at line 1 says nothing about where the file ends).
   */
  sizeAfter?: number | null;
}

/** The lines of a hunk on the side of the new file (context and added lines), in order. */
const readNewSideLines = (hunk: UnifiedDiffHunk) => hunk.lines.filter((line) => line.kind !== "removed");

/** A hunk holds as many lines as its header promises on both sides (a diff cut inside the hunk holds fewer). */
const isHunkWhole = (hunk: UnifiedDiffHunk): boolean => {
  const newLineCount = readNewSideLines(hunk).length;
  const oldLineCount = hunk.lines.filter((line) => line.kind !== "added").length;
  return newLineCount === hunk.newLineCount && oldLineCount === hunk.oldLineCount;
};

const byteLengthOf = (text: string): number => new TextEncoder().encode(text).length;

/**
 * The whole content of the new file, rebuilt from the unified diff of one change — or null when the diff does not
 * hold the whole file. A diff is complete when all of this holds:
 *
 *  - it is text with at least one hunk (not binary, not empty) and the change is no deletion and no new folder;
 *  - every hunk holds as many lines as its header promises (a diff that was cut holds fewer);
 *  - the hunks start at the first line of the new file and follow each other without a gap, on both sides;
 *  - the file's end is proven: the file is new (its one hunk `@@ -0,0 +1,n @@` consists of added lines only), or the
 *    last line carries `\ No newline at end of file`, or the rebuilt content is exactly `sizeAfter` bytes long.
 *
 * Without such a proof a modified file answers null even when its one hunk starts at line 1: the lines after the
 * hunk's trailing context are not in the diff. Line ends: a diff whose lines end with CRLF is rebuilt with CRLF, else
 * with LF (when `sizeAfter` is known, the variant of that size wins); the last line gets a line end unless the diff
 * marks it as having none.
 */
export const readContentFromUnifiedDiff = (diffText: string | null | undefined, options: ContentFromUnifiedDiffOptions = {}): string | null => {
  const { changeType = null, sizeAfter = null } = options;
  if (!diffText || changeType === "DELETED" || changeType === "DIRECTORY_CREATED") return null;
  const diff = parseUnifiedDiff(diffText);
  if (diff.isBinary || diff.hunks.length === 0) return null;
  if (!diff.hunks.every(isHunkWhole)) return null;

  const [firstHunk] = diff.hunks;
  // A hunk without lines on a side names the line before it: `-0,0` for a new file.
  if (firstHunk.newLineCount === 0 || firstHunk.newStart !== 1) return null;
  if (firstHunk.oldLineCount === 0 ? firstHunk.oldStart !== 0 : firstHunk.oldStart !== 1) return null;
  let nextOldStart = firstHunk.oldStart + firstHunk.oldLineCount;
  let nextNewStart = firstHunk.newStart + firstHunk.newLineCount;
  for (const hunk of diff.hunks.slice(1)) {
    // A later hunk without lines on a side names the line before its place.
    const oldStart = hunk.oldLineCount === 0 ? hunk.oldStart + 1 : hunk.oldStart;
    const newStart = hunk.newLineCount === 0 ? hunk.newStart + 1 : hunk.newStart;
    if (oldStart !== nextOldStart || newStart !== nextNewStart) return null;
    nextOldStart = oldStart + hunk.oldLineCount;
    nextNewStart = newStart + hunk.newLineCount;
  }

  const newLines = diff.hunks.flatMap(readNewSideLines);
  if (newLines.length === 0) return null;
  // The marker belongs to the last line of a side; on the new side only the file's last line can carry it.
  if (newLines.slice(0, -1).some((line) => line.hasNoNewlineAtEnd)) return null;
  const endsWithoutLineEnd = newLines[newLines.length - 1].hasNoNewlineAtEnd;
  const isNewFile = diff.hunks.length === 1 && firstHunk.oldLineCount === 0 && firstHunk.lines.every((line) => line.kind === "added");
  if (changeType === "ADDED" && !isNewFile) return null;

  const texts = newLines.map((line) => line.text);
  const buildContent = (lineEnd: string): string => texts.join(lineEnd) + (endsWithoutLineEnd ? "" : lineEnd);
  // The parser strips the carriage return of a CRLF line; the diff text still says whether its lines had one.
  const hasCrlfLines = /\r\n/.test(diffText);
  const preferredContent = buildContent(hasCrlfLines ? "\r\n" : "\n");
  if (sizeAfter !== null && sizeAfter >= 0) {
    if (byteLengthOf(preferredContent) === sizeAfter) return preferredContent;
    const otherContent = buildContent(hasCrlfLines ? "\n" : "\r\n");
    if (byteLengthOf(otherContent) === sizeAfter) return otherContent;
  }
  // Without a size that matches, the end of the file needs another proof.
  return isNewFile || endsWithoutLineEnd ? preferredContent : null;
};
