import { describe, expect, test } from "vitest";
import { buildSideBySideDiffRows, parseUnifiedDiff } from "./parse-unified-diff";

const REPORT_DIFF = [
  "--- a/work/build_report.py",
  "+++ b/work/build_report.py",
  "@@ -12,7 +12,9 @@ def build_report(teams):",
  "     rows = []",
  "     for team in teams:",
  "-        rows.append((team.name, team.km))",
  "+        km = round(team.km, 1)",
  "+        rows.append((team.name, km, team.members))",
  "     rows.sort(key=lambda r: -r[1])",
  "+    rows = rows[:20]",
  "     return rows",
  "",
].join("\n");

describe("parseUnifiedDiff", () => {
  test("reads the file headers, the hunk header and the old and new line numbers", () => {
    const diff = parseUnifiedDiff(REPORT_DIFF);
    expect(diff.oldPath).toBe("work/build_report.py");
    expect(diff.newPath).toBe("work/build_report.py");
    expect(diff.linesAdded).toBe(3);
    expect(diff.linesRemoved).toBe(1);
    expect(diff.hunks).toHaveLength(1);
    const [hunk] = diff.hunks;
    expect(hunk).toMatchObject({ oldStart: 12, oldLineCount: 7, newStart: 12, newLineCount: 9, sectionHeading: "def build_report(teams):" });
    expect(hunk.lines.map((line) => [line.kind, line.oldLineNumber, line.newLineNumber])).toEqual([
      ["context", 12, 12],
      ["context", 13, 13],
      ["removed", 14, null],
      ["added", null, 14],
      ["added", null, 15],
      ["context", 15, 16],
      ["added", null, 17],
      ["context", 16, 18],
    ]);
    expect(hunk.lines[2].text).toBe("        rows.append((team.name, team.km))");
  });

  test("reads several hunks, a header without counts as one line and git's extra headers", () => {
    const diff = parseUnifiedDiff(
      [
        "diff --git a/notes.txt b/notes.txt",
        "index 3b1e77c..9a0412f 100644",
        "--- a/notes.txt\t2026-11-28 15:31:02",
        "+++ b/notes.txt\t2026-11-28 15:31:15",
        "@@ -1 +1 @@",
        "-old title",
        "+new title",
        "@@ -40,2 +40,3 @@",
        " kept",
        "+inserted",
        " kept too",
      ].join("\n"),
    );
    expect(diff.oldPath).toBe("notes.txt");
    expect(diff.hunks).toHaveLength(2);
    expect(diff.hunks[0]).toMatchObject({ oldStart: 1, oldLineCount: 1, newStart: 1, newLineCount: 1, sectionHeading: "" });
    expect(diff.hunks[1].lines.map((line) => line.newLineNumber)).toEqual([40, 41, 42]);
    expect(diff.linesAdded).toBe(2);
    expect(diff.linesRemoved).toBe(1);
  });

  test("attaches the no-newline marker to the line before it and counts no line for it", () => {
    const diff = parseUnifiedDiff(["@@ -1,2 +1,2 @@", " first", "-last", "\\ No newline at end of file", "+last line", "\\ No newline at end of file"].join("\n"));
    const lines = diff.hunks[0].lines;
    expect(lines).toHaveLength(3);
    expect(lines.map((line) => line.hasNoNewlineAtEnd)).toEqual([false, true, true]);
    expect(lines[2]).toMatchObject({ kind: "added", newLineNumber: 2, text: "last line" });
  });

  test("strips CRLF line ends", () => {
    const diff = parseUnifiedDiff("--- a/a.csv\r\n+++ b/a.csv\r\n@@ -1,2 +1,2 @@\r\n name;km\r\n-Nord;18\r\n+Nord;18.4\r\n");
    expect(diff.newPath).toBe("a.csv");
    expect(diff.hunks[0].lines.map((line) => line.text)).toEqual(["name;km", "Nord;18", "Nord;18.4"]);
  });

  test("keeps a removed line that starts with dashes and an added line that starts with pluses inside the hunk", () => {
    const diff = parseUnifiedDiff(["@@ -1,2 +1,2 @@", "--- old rule", "+++ new rule", " same"].join("\n"));
    expect(diff.hunks[0].lines.map((line) => [line.kind, line.text])).toEqual([
      ["removed", "-- old rule"],
      ["added", "++ new rule"],
      ["context", "same"],
    ]);
    expect(diff.oldPath).toBeNull();
  });

  test("reads an empty context line a tool wrote without its leading blank", () => {
    const diff = parseUnifiedDiff(["@@ -1,3 +1,3 @@", " a", "", "-b", "+c"].join("\n"));
    expect(diff.hunks[0].lines.map((line) => [line.kind, line.text, line.oldLineNumber])).toEqual([
      ["context", "a", 1],
      ["context", "", 2],
      ["removed", "b", 3],
      ["added", "c", null],
    ]);
  });

  test("gives no hunks for empty text, for text without a hunk and for /dev/null paths", () => {
    expect(parseUnifiedDiff("")).toEqual({ oldPath: null, newPath: null, hunks: [], linesAdded: 0, linesRemoved: 0, isBinary: false });
    expect(parseUnifiedDiff(null).hunks).toEqual([]);
    expect(parseUnifiedDiff("just a note\n").hunks).toEqual([]);
    const created = parseUnifiedDiff("--- /dev/null\n+++ b/out/teams.csv\n@@ -0,0 +1,2 @@\n+name;km\n+Nord;18.4\n");
    expect(created.oldPath).toBeNull();
    expect(created.newPath).toBe("out/teams.csv");
    expect(created.hunks[0].lines.map((line) => line.newLineNumber)).toEqual([1, 2]);
  });

  test("marks a binary diff and keeps the lines of a hunk the text cuts short", () => {
    expect(parseUnifiedDiff("Binary files a/report.docx and b/report.docx differ\n").isBinary).toBe(true);
    const cut = parseUnifiedDiff("@@ -1,10 +1,12 @@\n one\n+two");
    expect(cut.hunks[0].lines).toHaveLength(2);
  });

  test("starts the next hunk at its header also when the hunk before promised more lines", () => {
    const diff = parseUnifiedDiff("@@ -1,10 +1,12 @@\n one\n+two\n@@ -40,2 +42,3 @@\n forty\n+new\n forty-one\n");
    expect(diff.hunks.map((hunk) => hunk.lines.length)).toEqual([2, 3]);
    expect(diff.hunks[1].lines.map((line) => [line.oldLineNumber, line.newLineNumber])).toEqual([
      [40, 42],
      [null, 43],
      [41, 44],
    ]);
  });
});

describe("buildSideBySideDiffRows", () => {
  test("pairs removed with added lines and faces the rest with an empty side", () => {
    const rows = buildSideBySideDiffRows(parseUnifiedDiff(REPORT_DIFF).hunks[0].lines);
    expect(rows.map((row) => [row.left?.oldLineNumber ?? null, row.right?.newLineNumber ?? null])).toEqual([
      [12, 12],
      [13, 13],
      [14, 14],
      [null, 15],
      [15, 16],
      [null, 17],
      [16, 18],
    ]);
  });
});
