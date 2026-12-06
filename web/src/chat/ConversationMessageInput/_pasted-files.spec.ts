import { describe, expect, test } from "vitest";
import { isPasteOfFiles, readPastedFiles } from "./pasted-files";

/** The paste half of the admin UI's file intake: the same rules (keep the two alike). */

const clipboard = (types: string[], files: File[] = [], plainText = "") => ({
  types,
  files,
  getData: (format: string) => (format === "text/plain" ? plainText : ""),
});

describe("pasted files", () => {
  test("a paste of files is files, a copy out of an office program or a web page is its text", () => {
    expect(isPasteOfFiles(clipboard(["Files"]))).toBe(true);
    expect(isPasteOfFiles(clipboard(["text/plain", "Files"], [], "photo.jpg"))).toBe(true);
    expect(isPasteOfFiles(clipboard(["text/plain", "text/html", "Files"], [], "Q1\t1200"))).toBe(false);
    expect(isPasteOfFiles(clipboard(["text/plain"], [], "hello"))).toBe(false);
    expect(isPasteOfFiles(null)).toBe(false);
  });

  test("reads the files, leaves out system files and names a pasted folder instead of sending an empty file", async () => {
    const pastedFolder = new File([], "Photos");
    Object.defineProperty(pastedFolder, "slice", { value: () => ({ arrayBuffer: () => Promise.reject(new Error("NotReadableError")) }) });
    const pasted = await readPastedFiles(
      clipboard(["Files"], [new File(["a"], "a.txt", { type: "text/plain" }), new File(["x"], ".DS_Store"), pastedFolder, new File([], "empty")]),
    );
    expect(pasted.files.map((file) => file.name)).toEqual(["a.txt", "empty"]);
    expect(pasted.unreadableNames).toEqual(["Photos"]);
  });
});
