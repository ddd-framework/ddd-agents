import { describe, expect, test } from "vitest";
import { readAttachedFiles } from "./attached-files";

/** A whole folder attached to a message: `isFolder`, never a picture; a file stays as it was (no `isFolder`). */
describe("attached folders", () => {
  test("reads a folder with isFolder and a file without it", () => {
    expect(
      readAttachedFiles({
        files: [
          { reference: "drive/40", name: "Shop", isFolder: true, isImage: true },
          { reference: "drive/41", name: "menu.pdf", isImage: false },
        ],
      }),
    ).toEqual([
      { reference: "drive/40", name: "Shop", isImage: false, isFolder: true },
      { reference: "drive/41", name: "menu.pdf", isImage: false },
    ]);
  });
});
