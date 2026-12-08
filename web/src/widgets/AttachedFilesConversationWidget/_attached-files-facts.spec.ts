import { describe, expect, test } from "vitest";
import { buildAttachedFilesComposerWidget, readAttachedFiles } from "./attached-files";

/** The optional size and change time of an attached file: kept when valid, left out otherwise, passed on by the composer. */
describe("attached file size and modifiedAt", () => {
  test("keeps a whole size of 0 or more and a readable date-time", () => {
    expect(
      readAttachedFiles({
        files: [
          { reference: "drive/1", name: "a.pdf", isImage: false, size: 2048, modifiedAt: "2026-03-04 10:00:00" },
          { reference: "drive/2", name: "b.pdf", isImage: false, size: 0, modifiedAt: "2026-03-04T10:00:00Z" },
        ],
      }),
    ).toEqual([
      { reference: "drive/1", name: "a.pdf", isImage: false, size: 2048, modifiedAt: "2026-03-04 10:00:00" },
      { reference: "drive/2", name: "b.pdf", isImage: false, size: 0, modifiedAt: "2026-03-04T10:00:00Z" },
    ]);
  });

  test("leaves out a size or date-time it cannot trust, and a file without them stays as it was", () => {
    expect(
      readAttachedFiles({
        files: [
          { reference: "drive/1", name: "a.pdf", isImage: false, size: -1, modifiedAt: "yesterday" },
          { reference: "drive/2", name: "b.pdf", isImage: false, size: 1.5, modifiedAt: 1234 },
          { reference: "drive/3", name: "c.pdf", isImage: false, size: "2048" },
          { reference: "drive/4", name: "d.pdf", isImage: false },
        ],
      }),
    ).toEqual([
      { reference: "drive/1", name: "a.pdf", isImage: false },
      { reference: "drive/2", name: "b.pdf", isImage: false },
      { reference: "drive/3", name: "c.pdf", isImage: false },
      { reference: "drive/4", name: "d.pdf", isImage: false },
    ]);
  });

  test("the composer's block carries them on", () => {
    const composerWidget = buildAttachedFilesComposerWidget([
      { reference: "drive/1", name: "a.pdf", isImage: false, size: 10, modifiedAt: "2026-03-04 10:00:00" },
    ]);
    expect(readAttachedFiles(composerWidget.fields)).toEqual([
      { reference: "drive/1", name: "a.pdf", isImage: false, size: 10, modifiedAt: "2026-03-04 10:00:00" },
    ]);
  });
});
