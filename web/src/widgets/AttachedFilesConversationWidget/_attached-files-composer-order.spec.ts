import { describe, expect, it } from "vitest";
import type { AttachedFile, AttachedFileUpload } from "./attached-files";
import { type AttachedFilesComposerSlot, orderAttachedFilesComposerTiles } from "./attached-files-composer-order";

const file = (reference: string, name: string): AttachedFile => ({ reference, name, isImage: false });
const uploading = (key: string, name: string, extra: Partial<AttachedFileUpload> = {}): AttachedFileUpload => ({
  key,
  name,
  state: "uploading",
  ...extra,
});

const keysOf = (slots: readonly AttachedFilesComposerSlot[]) => slots.map((slot) => `${slot.kind}:${slot.key}`);

describe("orderAttachedFilesComposerTiles", () => {
  it("draws files before uploads on the first render, as before", () => {
    const order = orderAttachedFilesComposerTiles([], [file("drive/1", "a.pdf")], [uploading("u1", "b.pdf")]);
    expect(keysOf(order.slots)).toEqual(["file:drive/1", "upload:u1"]);
    expect(order.tiles.map((tile) => tile.kind)).toEqual(["file", "upload"]);
  });

  it("gives a finished upload's place to the file named by its fileReference", () => {
    const first = orderAttachedFilesComposerTiles(
      [],
      [],
      [uploading("u1", "one.jpg", { fileReference: "drive/11" }), uploading("u2", "two.jpg")],
    );
    const second = orderAttachedFilesComposerTiles(first.slots, [file("drive/11", "renamed.jpg")], [uploading("u2", "two.jpg")]);
    expect(keysOf(second.slots)).toEqual(["file:drive/11", "upload:u2"]);
  });

  it("gives a finished upload's place to a new file of its name when it carried no reference", () => {
    const first = orderAttachedFilesComposerTiles([], [file("drive/1", "a.pdf")], [
      uploading("u1", "one.jpg"),
      uploading("u2", "two.jpg"),
      uploading("u3", "three.jpg"),
    ]);
    // the middle upload finishes first
    const second = orderAttachedFilesComposerTiles(first.slots, [file("drive/1", "a.pdf"), file("drive/12", "two.jpg")], [
      uploading("u1", "one.jpg"),
      uploading("u3", "three.jpg"),
    ]);
    expect(keysOf(second.slots)).toEqual(["file:drive/1", "upload:u1", "file:drive/12", "upload:u3"]);
  });

  it("prefers the reference link over a name match", () => {
    const first = orderAttachedFilesComposerTiles([], [], [uploading("u1", "same.jpg"), uploading("u2", "same.jpg", { fileReference: "drive/2" })]);
    const second = orderAttachedFilesComposerTiles(first.slots, [file("drive/1", "same.jpg"), file("drive/2", "same.jpg")], []);
    expect(keysOf(second.slots)).toEqual(["file:drive/1", "file:drive/2"]);
    const swapped = orderAttachedFilesComposerTiles(first.slots, [file("drive/2", "same.jpg"), file("drive/1", "same.jpg")], []);
    expect(keysOf(swapped.slots)).toEqual(["file:drive/1", "file:drive/2"]);
  });

  it("never gives a file by its name to an upload that named another file", () => {
    const first = orderAttachedFilesComposerTiles(
      [],
      [file("drive/5", "other.pdf")],
      [uploading("u1", "same.jpg", { fileReference: "drive/1" }), uploading("u2", "same.jpg")],
    );
    expect(keysOf(first.slots)).toEqual(["file:drive/5", "upload:u1", "upload:u2"]);
    const reordered = [first.slots[1]!, first.slots[0]!, first.slots[2]!];
    // both uploads are gone, only the second one's file is there yet: it takes the second one's place, not the first's
    const second = orderAttachedFilesComposerTiles(reordered, [file("drive/5", "other.pdf"), file("drive/2", "same.jpg")], []);
    expect(keysOf(second.slots)).toEqual(["file:drive/5", "file:drive/2"]);
  });

  it("keeps the places of the others when a tile is removed, and adds new tiles at the end", () => {
    const first = orderAttachedFilesComposerTiles([], [file("drive/1", "a.pdf"), file("drive/2", "b.pdf")], [uploading("u1", "c.pdf")]);
    const second = orderAttachedFilesComposerTiles(first.slots, [file("drive/2", "b.pdf"), file("drive/3", "d.pdf")], [
      uploading("u1", "c.pdf"),
      uploading("u2", "e.pdf"),
    ]);
    expect(keysOf(second.slots)).toEqual(["file:drive/2", "upload:u1", "file:drive/3", "upload:u2"]);
  });

  it("is stable when nothing changes and ignores duplicate keys", () => {
    const files = [file("drive/1", "a.pdf"), file("drive/1", "a.pdf")];
    const first = orderAttachedFilesComposerTiles([], files, [uploading("u1", "b.pdf"), uploading("u1", "b.pdf")]);
    expect(keysOf(first.slots)).toEqual(["file:drive/1", "upload:u1"]);
    expect(orderAttachedFilesComposerTiles(first.slots, files, [uploading("u1", "b.pdf")]).slots).toEqual(first.slots);
  });
});
