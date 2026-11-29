import { describe, expect, test } from "vitest";
import { readContentFromUnifiedDiff } from "./content-from-unified-diff";

const diffOf = (lines: string[], lineEnd = "\n"): string => lines.join(lineEnd) + lineEnd;

const ADDED_DIFF = diffOf(["--- /dev/null", "+++ b/notes/check.txt", "@@ -0,0 +1,3 @@", "+# Check", "+", "+agent admin check 2"]);

const MODIFIED_WHOLE_DIFF = diffOf([
  "--- a/notes/check.txt",
  "+++ b/notes/check.txt",
  "@@ -1,3 +1,4 @@",
  " # Check",
  " ",
  "-agent admin check 1",
  "+agent admin check 2",
  "+done",
]);

describe("readContentFromUnifiedDiff", () => {
  test("rebuilds an added file from its one hunk of added lines", () => {
    expect(readContentFromUnifiedDiff(ADDED_DIFF, { changeType: "ADDED" })).toBe("# Check\n\nagent admin check 2\n");
    // The operation need not be named: a hunk `-0,0` of added lines is a new file.
    expect(readContentFromUnifiedDiff(ADDED_DIFF)).toBe("# Check\n\nagent admin check 2\n");
  });

  test("rebuilds a modified file whose single hunk covers it, proven by the size of the new file", () => {
    const content = "# Check\n\nagent admin check 2\ndone\n";
    expect(readContentFromUnifiedDiff(MODIFIED_WHOLE_DIFF, { changeType: "MODIFIED", sizeAfter: content.length })).toBe(content);
  });

  test("answers null for a modified file whose end is not proven: the hunk may stop before the file does", () => {
    expect(readContentFromUnifiedDiff(MODIFIED_WHOLE_DIFF, { changeType: "MODIFIED" })).toBeNull();
    expect(readContentFromUnifiedDiff(MODIFIED_WHOLE_DIFF, { changeType: "MODIFIED", sizeAfter: 4096 })).toBeNull();
  });

  test("rebuilds a modified file from hunks that follow each other without a gap", () => {
    const diff = diffOf(["@@ -1,2 +1,2 @@", "-one", "+ONE", " two", "@@ -3,2 +3,3 @@", " three", "+three and a half", " four"]);
    const content = "ONE\ntwo\nthree\nthree and a half\nfour\n";
    expect(readContentFromUnifiedDiff(diff, { sizeAfter: content.length })).toBe(content);
  });

  test("answers null for a gap between two hunks and for a diff that does not start at the first line", () => {
    const withGap = diffOf(["@@ -1,2 +1,2 @@", "-one", "+ONE", " two", "@@ -40,2 +40,3 @@", " kept", "+inserted", " kept too"]);
    expect(readContentFromUnifiedDiff(withGap, { sizeAfter: 30 })).toBeNull();
    const fromTheMiddle = diffOf(["@@ -12,2 +12,2 @@", "-old", "+new", " kept"]);
    expect(readContentFromUnifiedDiff(fromTheMiddle, { sizeAfter: 9 })).toBeNull();
  });

  test("answers null for no diff, an empty diff, a binary file and a diff cut inside a hunk", () => {
    expect(readContentFromUnifiedDiff(null)).toBeNull();
    expect(readContentFromUnifiedDiff("")).toBeNull();
    expect(readContentFromUnifiedDiff("--- /dev/null\n+++ b/empty.txt\n", { changeType: "ADDED" })).toBeNull();
    expect(readContentFromUnifiedDiff("Binary files /dev/null and b/logo.png differ\n", { changeType: "ADDED" })).toBeNull();
    const cutDiff = diffOf(["--- /dev/null", "+++ b/long.txt", "@@ -0,0 +1,400 @@", "+line 1", "+line 2"]);
    expect(readContentFromUnifiedDiff(cutDiff, { changeType: "ADDED" })).toBeNull();
  });

  test("answers null for a deleted file, a new folder, and an added change whose diff is no new file", () => {
    const deletedDiff = diffOf(["--- a/old.txt", "+++ /dev/null", "@@ -1,2 +0,0 @@", "-one", "-two"]);
    expect(readContentFromUnifiedDiff(deletedDiff, { changeType: "DELETED" })).toBeNull();
    expect(readContentFromUnifiedDiff(deletedDiff)).toBeNull();
    expect(readContentFromUnifiedDiff(ADDED_DIFF, { changeType: "DIRECTORY_CREATED" })).toBeNull();
    expect(readContentFromUnifiedDiff(MODIFIED_WHOLE_DIFF, { changeType: "ADDED", sizeAfter: 34 })).toBeNull();
  });

  test("leaves the last line without a line end where the diff marks it, and takes the marker as the end of the file", () => {
    const addedDiff = "--- /dev/null\n+++ b/one-line.txt\n@@ -0,0 +1,2 @@\n+first\n+last\n\\ No newline at end of file\n";
    expect(readContentFromUnifiedDiff(addedDiff, { changeType: "ADDED" })).toBe("first\nlast");
    // A modified file: the marker on its last line proves the hunk reaches the end, also without a size.
    const modifiedDiff = "@@ -1,2 +1,2 @@\n first\n-old\n\\ No newline at end of file\n+new\n\\ No newline at end of file\n";
    expect(readContentFromUnifiedDiff(modifiedDiff, { changeType: "MODIFIED" })).toBe("first\nnew");
    // The old file had no line end, the new one has: the marker stands on the removed line only.
    const gainedLineEnd = "@@ -1,2 +1,2 @@\n first\n-old\n\\ No newline at end of file\n+new\n";
    expect(readContentFromUnifiedDiff(gainedLineEnd, { changeType: "MODIFIED" })).toBeNull();
    expect(readContentFromUnifiedDiff(gainedLineEnd, { changeType: "MODIFIED", sizeAfter: 10 })).toBe("first\nnew\n");
  });

  test("rebuilds CRLF lines as CRLF, and follows the size of the new file where the two disagree", () => {
    const crlfDiff = diffOf(["--- /dev/null", "+++ b/windows.txt", "@@ -0,0 +1,2 @@", "+first", "+second"], "\r\n");
    expect(readContentFromUnifiedDiff(crlfDiff, { changeType: "ADDED" })).toBe("first\r\nsecond\r\n");
    expect(readContentFromUnifiedDiff(crlfDiff, { changeType: "ADDED", sizeAfter: 13 })).toBe("first\nsecond\n");
    expect(readContentFromUnifiedDiff(ADDED_DIFF, { changeType: "ADDED", sizeAfter: 32 })).toBe("# Check\r\n\r\nagent admin check 2\r\n");
  });

  test("counts the size in bytes, not in characters", () => {
    const diff = diffOf(["@@ -1 +1 @@", "-Strasse", "+Straße"]);
    expect(readContentFromUnifiedDiff(diff, { sizeAfter: 8 })).toBe("Straße\n");
    expect(readContentFromUnifiedDiff(diff, { sizeAfter: 7 })).toBeNull();
  });
});
