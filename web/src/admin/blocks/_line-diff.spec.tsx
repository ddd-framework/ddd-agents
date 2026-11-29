import { fireEvent, render } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { diffLines, foldEqualLines, type LineDiffRow } from "./line-diff";
import { LineDiffView } from "./LineDiffView";

const marksOf = (rows: readonly LineDiffRow[]): string[] => rows.map((row) => `${row.kind === "equal" ? " " : row.kind === "removed" ? "-" : "+"}${row.text}`);

describe("the line diff", () => {
  it("marks the lines only one text has and keeps the common ones", () => {
    const diff = diffLines("a\nb\nc\nd", "a\nc\nd\ne");
    expect(marksOf(diff.rows)).toEqual([" a", "-b", " c", " d", "+e"]);
    expect([diff.addedCount, diff.removedCount, diff.isApproximate]).toEqual([1, 1, false]);
  });

  it("numbers every line in the text it comes from", () => {
    const diff = diffLines("a\nb\nc", "a\nx\ny\nc");
    expect(diff.rows).toEqual([
      { kind: "equal", text: "a", beforeLineNumber: 1, afterLineNumber: 1 },
      { kind: "removed", text: "b", beforeLineNumber: 2 },
      { kind: "added", text: "x", afterLineNumber: 2 },
      { kind: "added", text: "y", afterLineNumber: 3 },
      { kind: "equal", text: "c", beforeLineNumber: 3, afterLineNumber: 4 },
    ]);
  });

  it("puts a removed line before the line that replaces it", () => {
    expect(marksOf(diffLines('{\n  "model": "a"\n}', '{\n  "model": "b"\n}').rows)).toEqual([" {", '-  "model": "a"', '+  "model": "b"', " }"]);
  });

  it("finds the longest common subsequence, not just the first match", () => {
    // the common lines are b, c, d: a greedy match on the first "x" would lose them
    const diff = diffLines("x\nb\nc\nd", "b\nc\nd\nx");
    expect(marksOf(diff.rows)).toEqual(["-x", " b", " c", " d", "+x"]);
  });

  it("handles equal texts, empty texts and either side empty", () => {
    expect(diffLines("a\nb", "a\nb")).toMatchObject({ addedCount: 0, removedCount: 0 });
    expect(diffLines("", "").rows).toEqual([]);
    expect(marksOf(diffLines("", "a\nb").rows)).toEqual(["+a", "+b"]);
    expect(marksOf(diffLines("a\nb", "").rows)).toEqual(["-a", "-b"]);
  });

  it("reads every kind of line break and compares lines exactly", () => {
    expect(marksOf(diffLines("a\r\nb\rc", "a\nb\nc").rows)).toEqual([" a", " b", " c"]);
    expect(diffLines("a ", "a")).toMatchObject({ addedCount: 1, removedCount: 1 });
  });

  it("does not align a changed part above the table limit, but keeps the common start and end exact", () => {
    const before = ["start", "a1", "a2", "a3", "end"].join("\n");
    const after = ["start", "b1", "a2", "b3", "end"].join("\n");
    const diff = diffLines(before, after, { maximumCells: 4 });
    expect(diff.isApproximate).toBe(true);
    expect(marksOf(diff.rows)).toEqual([" start", "-a1", "-a2", "-a3", "+b1", "+a2", "+b3", " end"]);
    expect(diffLines(before, after).isApproximate).toBe(false);
  });

  it("aligns two long texts that differ in one place", () => {
    const lines = Array.from({ length: 5_000 }, (_, index) => `line ${index}`);
    const changed = [...lines];
    changed[2_500] = "changed";
    const diff = diffLines(lines.join("\n"), changed.join("\n"));
    expect([diff.addedCount, diff.removedCount, diff.isApproximate, diff.rows.length]).toEqual([1, 1, false, 5_001]);
  });
});

describe("folding the equal lines of a diff", () => {
  const rows = diffLines(Array.from({ length: 20 }, (_, index) => `l${index}`).join("\n"), [...Array.from({ length: 10 }, (_, index) => `l${index}`), "new", ...Array.from({ length: 10 }, (_, index) => `l${index + 10}`)].join("\n")).rows;

  it("keeps the context lines around a change and folds the rest", () => {
    const sections = foldEqualLines(rows, 2);
    expect(sections.map((section) => [section.kind, section.rows.length])).toEqual([
      ["folded", 8],
      ["lines", 5],
      ["folded", 8],
    ]);
    expect(sections[1]?.rows.map((row) => row.text)).toEqual(["l8", "l9", "new", "l10", "l11"]);
  });

  it("folds a diff without a change into one section and gives none for an empty diff", () => {
    expect(foldEqualLines(diffLines("a\nb", "a\nb").rows).map((section) => section.kind)).toEqual(["folded"]);
    expect(foldEqualLines([])).toEqual([]);
  });
});

describe("LineDiffView", () => {
  it("draws the changed lines with their marks and opens a folded run on a click", () => {
    const before = Array.from({ length: 12 }, (_, index) => `l${index}`).join("\n");
    const diff = diffLines(before, `${before}\nadded`);
    const { container } = render(<LineDiffView diff={diff} contextLineCount={1} aria-label="Payload diff" />);
    expect(container.querySelector('tr[data-diff-kind="added"]')?.textContent).toContain("added");
    expect(container.querySelectorAll('tr[data-diff-kind="equal"]')).toHaveLength(1);
    const folded = container.querySelector('tr[data-diff-kind="folded"] button') as HTMLElement;
    expect(folded.textContent).toBe("11 unchanged lines");
    fireEvent.click(folded);
    expect(container.querySelectorAll('tr[data-diff-kind="equal"]')).toHaveLength(12);
    expect(container.querySelector('tr[data-diff-kind="folded"]')).toBeNull();
  });
});
