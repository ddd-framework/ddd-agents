/** One line of a line diff: in both texts, only in the first (`removed`) or only in the second (`added`). */
export interface LineDiffRow {
  kind: "equal" | "removed" | "added";
  text: string;
  /** 1-based line number in the first text (absent for an added line). */
  beforeLineNumber?: number;
  /** 1-based line number in the second text (absent for a removed line). */
  afterLineNumber?: number;
}

export interface LineDiff {
  rows: LineDiffRow[];
  addedCount: number;
  removedCount: number;
  /**
   * True when the part that differs was too large to align (`maximumCells`): its lines are then listed as all removed,
   * then all added, without matching equal lines inside it. The common start and end are still exact.
   */
  isApproximate: boolean;
}

export interface LineDiffOptions {
  /**
   * The largest table (lines of the differing part of the first text × those of the second) the alignment builds;
   * above it the differing part is not aligned (`isApproximate`). Default 4 000 000 (two parts of 2 000 lines).
   */
  maximumCells?: number;
}

const splitLines = (text: string): string[] => (text === "" ? [] : text.split(/\r\n|\r|\n/));

/**
 * The line diff of two texts by their longest common subsequence of lines. The common start and the common end are
 * cut off first (two payloads of one conversation share most of their lines), so the table only covers the part in
 * between. A removed line comes before the added line that replaces it. Lines are compared exactly (no trimming).
 */
export const diffLines = (before: string, after: string, options: LineDiffOptions = {}): LineDiff => {
  const maximumCells = options.maximumCells ?? 4_000_000;
  const beforeLines = splitLines(before);
  const afterLines = splitLines(after);
  let prefixLength = 0;
  const shortestLength = Math.min(beforeLines.length, afterLines.length);
  while (prefixLength < shortestLength && beforeLines[prefixLength] === afterLines[prefixLength]) prefixLength += 1;
  let suffixLength = 0;
  while (
    suffixLength < shortestLength - prefixLength &&
    beforeLines[beforeLines.length - 1 - suffixLength] === afterLines[afterLines.length - 1 - suffixLength]
  ) {
    suffixLength += 1;
  }
  const beforeMiddle = beforeLines.slice(prefixLength, beforeLines.length - suffixLength);
  const afterMiddle = afterLines.slice(prefixLength, afterLines.length - suffixLength);

  const rows: LineDiffRow[] = [];
  for (let index = 0; index < prefixLength; index += 1) {
    rows.push({ kind: "equal", text: beforeLines[index] ?? "", beforeLineNumber: index + 1, afterLineNumber: index + 1 });
  }

  const rowCount = beforeMiddle.length;
  const columnCount = afterMiddle.length;
  let isApproximate = false;
  if (rowCount > 0 && columnCount > 0 && rowCount * columnCount > maximumCells) {
    isApproximate = true;
    beforeMiddle.forEach((text, index) => rows.push({ kind: "removed", text, beforeLineNumber: prefixLength + index + 1 }));
    afterMiddle.forEach((text, index) => rows.push({ kind: "added", text, afterLineNumber: prefixLength + index + 1 }));
  } else {
    // lengths[row * width + column]: the longest common subsequence of beforeMiddle[row…] and afterMiddle[column…]
    const width = columnCount + 1;
    const lengths = new Uint32Array((rowCount + 1) * width);
    for (let row = rowCount - 1; row >= 0; row -= 1) {
      for (let column = columnCount - 1; column >= 0; column -= 1) {
        lengths[row * width + column] =
          beforeMiddle[row] === afterMiddle[column]
            ? (lengths[(row + 1) * width + column + 1] ?? 0) + 1
            : Math.max(lengths[(row + 1) * width + column] ?? 0, lengths[row * width + column + 1] ?? 0);
      }
    }
    let row = 0;
    let column = 0;
    while (row < rowCount || column < columnCount) {
      if (row < rowCount && column < columnCount && beforeMiddle[row] === afterMiddle[column]) {
        rows.push({ kind: "equal", text: beforeMiddle[row] ?? "", beforeLineNumber: prefixLength + row + 1, afterLineNumber: prefixLength + column + 1 });
        row += 1;
        column += 1;
      } else if (row < rowCount && (column >= columnCount || (lengths[(row + 1) * width + column] ?? 0) >= (lengths[row * width + column + 1] ?? 0))) {
        rows.push({ kind: "removed", text: beforeMiddle[row] ?? "", beforeLineNumber: prefixLength + row + 1 });
        row += 1;
      } else {
        rows.push({ kind: "added", text: afterMiddle[column] ?? "", afterLineNumber: prefixLength + column + 1 });
        column += 1;
      }
    }
  }

  for (let index = 0; index < suffixLength; index += 1) {
    const beforeIndex = beforeLines.length - suffixLength + index;
    const afterIndex = afterLines.length - suffixLength + index;
    rows.push({ kind: "equal", text: beforeLines[beforeIndex] ?? "", beforeLineNumber: beforeIndex + 1, afterLineNumber: afterIndex + 1 });
  }
  return {
    rows,
    addedCount: rows.reduce((count, diffRow) => count + (diffRow.kind === "added" ? 1 : 0), 0),
    removedCount: rows.reduce((count, diffRow) => count + (diffRow.kind === "removed" ? 1 : 0), 0),
    isApproximate,
  };
};

/** A stretch of a diff as it is drawn: changed and nearby lines, or a run of equal lines folded away. */
export type LineDiffSection = { kind: "lines"; rows: LineDiffRow[] } | { kind: "folded"; rows: LineDiffRow[] };

/**
 * The rows cut into sections: every changed line with `contextLineCount` equal lines around it stays visible, a longer
 * run of equal lines between (or before, or after) the changes is one folded section. A diff without a change is one
 * folded section; an empty diff has none.
 */
export const foldEqualLines = (rows: readonly LineDiffRow[], contextLineCount = 3): LineDiffSection[] => {
  const context = Math.max(0, Math.floor(contextLineCount));
  const isVisible = new Array<boolean>(rows.length).fill(false);
  rows.forEach((diffRow, index) => {
    if (diffRow.kind === "equal") return;
    for (let near = Math.max(0, index - context); near <= Math.min(rows.length - 1, index + context); near += 1) isVisible[near] = true;
  });
  const sections: LineDiffSection[] = [];
  rows.forEach((diffRow, index) => {
    const kind = isVisible[index] ? "lines" : "folded";
    const last = sections[sections.length - 1];
    if (last && last.kind === kind) last.rows.push(diffRow);
    else sections.push({ kind, rows: [diffRow] });
  });
  return sections;
};
