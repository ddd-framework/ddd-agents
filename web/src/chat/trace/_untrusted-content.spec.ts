import { describe, expect, it } from "vitest";
import { hasUntrustedContent, splitUntrustedContent, UNTRUSTED_CONTENT_READING_RULE } from "./untrusted-content";

/** The server's untrusted marks (`ToolResultUntrustedSegments`), split for a reader: passage, source, the reading rule. */
describe("untrusted marks in a stored text", () => {
  it("splits a passage on its own lines, the platform's words and the reading rule", () => {
    const text = `Result:\n<untrusted-content source="output of the background command">\nui-a\n</untrusted-content>\nFiles of the workspace are saved.\n${UNTRUSTED_CONTENT_READING_RULE}`;
    expect(splitUntrustedContent(text)).toEqual([
      { kind: "text", text: "Result:\n" },
      { kind: "untrusted", source: "output of the background command", text: "ui-a", isCut: false },
      { kind: "text", text: "Files of the workspace are saved.\n" },
      { kind: "readingRule", text: UNTRUSTED_CONTENT_READING_RULE },
    ]);
  });

  it("splits passages on one line and keeps every character of their text", () => {
    expect(splitUntrustedContent('Download dl-3 (site of <untrusted-content source="web address">https://a.example/</untrusted-content>): done.')).toEqual([
      { kind: "text", text: "Download dl-3 (site of " },
      { kind: "untrusted", source: "web address", text: "https://a.example/", isCut: false },
      { kind: "text", text: "): done." },
    ]);
  });

  it("runs a passage whose closing mark was cut off to the end", () => {
    expect(splitUntrustedContent('A\n<untrusted-content source="page">\nhalf a pa')).toEqual([
      { kind: "text", text: "A\n" },
      { kind: "untrusted", source: "page", text: "half a pa", isCut: true },
    ]);
  });

  it("is one text part without marks, none for no text", () => {
    expect(splitUntrustedContent("exit 0 · 1800 s")).toEqual([{ kind: "text", text: "exit 0 · 1800 s" }]);
    expect(splitUntrustedContent(null)).toEqual([]);
    expect(hasUntrustedContent("exit 0")).toBe(false);
    expect(hasUntrustedContent('<untrusted-content source="x">y</untrusted-content>')).toBe(true);
  });
});
