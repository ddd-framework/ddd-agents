/** One line of a hunk. */
export interface UnifiedDiffLine {
  kind: "context" | "added" | "removed";
  /** The line's number in the old file; null for an added line. */
  oldLineNumber: number | null;
  /** The line's number in the new file; null for a removed line. */
  newLineNumber: number | null;
  text: string;
  /** The file does not end with a line break after this line (`\ No newline at end of file`). */
  hasNoNewlineAtEnd: boolean;
}

/** One hunk: the changed lines around one place of the file. */
export interface UnifiedDiffHunk {
  /** The hunk's header line as written (`@@ -12,7 +12,9 @@ def build_report(teams):`). */
  header: string;
  oldStart: number;
  oldLineCount: number;
  newStart: number;
  newLineCount: number;
  /** The text after the second `@@` (the enclosing function, by convention). */
  sectionHeading: string;
  lines: UnifiedDiffLine[];
}

export interface UnifiedDiff {
  /** The path of the `---` header without its `a/` prefix; null without a header or for `/dev/null`. */
  oldPath: string | null;
  /** The path of the `+++` header without its `b/` prefix; null without a header or for `/dev/null`. */
  newPath: string | null;
  hunks: UnifiedDiffHunk[];
  linesAdded: number;
  linesRemoved: number;
  /** The text says the files are binary (`Binary files … differ`). */
  isBinary: boolean;
}

/** A row of the side-by-side view: the old line left, the new line right; a side without a line is null. */
export interface SideBySideDiffRow {
  left: UnifiedDiffLine | null;
  right: UnifiedDiffLine | null;
}

const HUNK_HEADER = /^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@ ?(.*)$/;
const NO_NEWLINE_MARKER = /^\\ /;

/** The path of a `---` / `+++` header: without the `a/` / `b/` prefix and a trailing tab-separated timestamp. */
const readHeaderPath = (headerLine: string): string | null => {
  const path = headerLine.slice(4).split("\t")[0].trim();
  if (path === "" || path === "/dev/null") return null;
  return /^[ab]\//.test(path) ? path.slice(2) : path;
};

/**
 * Parses unified diff text of one file into hunks with old and new line numbers. Pure and tolerant: file headers
 * (`diff --git`, `index`, `---`, `+++`) are read or skipped, a hunk header without counts means one line, CRLF line
 * ends are stripped, the `\ No newline at end of file` marker is attached to the line before it, a hunk the text cuts
 * short keeps the lines it has, and text before the first hunk that is no header is ignored. Empty text gives no hunks.
 */
export const parseUnifiedDiff = (text: string | null | undefined): UnifiedDiff => {
  const diff: UnifiedDiff = { oldPath: null, newPath: null, hunks: [], linesAdded: 0, linesRemoved: 0, isBinary: false };
  if (!text) return diff;
  const rawLines = text.split("\n").map((line) => (line.endsWith("\r") ? line.slice(0, -1) : line));
  // A trailing line break leaves one empty element that is no line of the diff.
  if (rawLines[rawLines.length - 1] === "") rawLines.pop();

  let hunk: UnifiedDiffHunk | null = null;
  let remainingOldLines = 0;
  let remainingNewLines = 0;
  let oldLineNumber = 0;
  let newLineNumber = 0;

  for (const rawLine of rawLines) {
    const isInsideHunk = hunk !== null && (remainingOldLines > 0 || remainingNewLines > 0);
    if (NO_NEWLINE_MARKER.test(rawLine)) {
      const lastLine = hunk?.lines[hunk.lines.length - 1];
      if (lastLine) lastLine.hasNoNewlineAtEnd = true;
      continue;
    }
    // A hunk header starts a hunk also where the counts of the hunk before promise more lines (a preview cut inside
    // a hunk, a wrong count): no line of a hunk starts with `@@`.
    const headerMatch = HUNK_HEADER.exec(rawLine);
    if (headerMatch || !isInsideHunk) {
      if (headerMatch) {
        hunk = {
          header: rawLine,
          oldStart: Number(headerMatch[1]),
          oldLineCount: headerMatch[2] === undefined ? 1 : Number(headerMatch[2]),
          newStart: Number(headerMatch[3]),
          newLineCount: headerMatch[4] === undefined ? 1 : Number(headerMatch[4]),
          sectionHeading: headerMatch[5] ?? "",
          lines: [],
        };
        diff.hunks.push(hunk);
        remainingOldLines = hunk.oldLineCount;
        remainingNewLines = hunk.newLineCount;
        oldLineNumber = hunk.oldStart;
        newLineNumber = hunk.newStart;
        continue;
      }
      if (rawLine.startsWith("--- ")) diff.oldPath = readHeaderPath(rawLine);
      else if (rawLine.startsWith("+++ ")) diff.newPath = readHeaderPath(rawLine);
      else if (/^Binary files .* differ$/.test(rawLine) || rawLine.startsWith("GIT binary patch")) diff.isBinary = true;
      continue;
    }
    const currentHunk = hunk as UnifiedDiffHunk;
    const marker = rawLine.charAt(0);
    const lineText = rawLine.slice(1);
    if (marker === "+" && remainingNewLines > 0) {
      currentHunk.lines.push({ kind: "added", oldLineNumber: null, newLineNumber, text: lineText, hasNoNewlineAtEnd: false });
      newLineNumber += 1;
      remainingNewLines -= 1;
      diff.linesAdded += 1;
    } else if (marker === "-" && remainingOldLines > 0) {
      currentHunk.lines.push({ kind: "removed", oldLineNumber, newLineNumber: null, text: lineText, hasNoNewlineAtEnd: false });
      oldLineNumber += 1;
      remainingOldLines -= 1;
      diff.linesRemoved += 1;
    } else {
      // A context line; a tool that strips trailing blanks writes an empty context line without its leading blank.
      currentHunk.lines.push({
        kind: "context",
        oldLineNumber,
        newLineNumber,
        text: marker === " " ? lineText : rawLine,
        hasNoNewlineAtEnd: false,
      });
      oldLineNumber += 1;
      newLineNumber += 1;
      remainingOldLines = Math.max(0, remainingOldLines - 1);
      remainingNewLines = Math.max(0, remainingNewLines - 1);
    }
  }
  return diff;
};

/**
 * The lines of a hunk as rows of the side-by-side view: a context line stands on both sides, a run of removed lines
 * is paired line by line with the run of added lines that follows it, and what has no partner faces an empty side.
 */
export const buildSideBySideDiffRows = (lines: UnifiedDiffLine[]): SideBySideDiffRow[] => {
  const rows: SideBySideDiffRow[] = [];
  let position = 0;
  while (position < lines.length) {
    const line = lines[position];
    if (line.kind === "context") {
      rows.push({ left: line, right: line });
      position += 1;
      continue;
    }
    const removedLines: UnifiedDiffLine[] = [];
    while (position < lines.length && lines[position].kind === "removed") {
      removedLines.push(lines[position]);
      position += 1;
    }
    const addedLines: UnifiedDiffLine[] = [];
    while (position < lines.length && lines[position].kind === "added") {
      addedLines.push(lines[position]);
      position += 1;
    }
    for (let pair = 0; pair < Math.max(removedLines.length, addedLines.length); pair += 1) {
      rows.push({ left: removedLines[pair] ?? null, right: addedLines[pair] ?? null });
    }
  }
  return rows;
};
