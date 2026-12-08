import { afterEach, describe, expect, it } from "vitest";
import { registerCanvasKind, unregisterCanvasKind } from "../../../renderer/canvas/canvas-kinds";
import { canvasInstanceIdForReference, messageAnchor, pageAnchor } from "../../../renderer/canvas/canvas-state";
import {
  type DriveFileCanvasOpener,
  driveFileCanvasTargetOf,
  driveFileStoreOfReference,
  readDriveFileCanvasOpenerOfReference,
  referenceSourceOf,
  registerDriveFileCanvasOpener,
  registerDriveFileReferenceSource,
  unregisterDriveFileCanvasOpener,
  unregisterDriveFileReferenceSource,
} from "./drive-file-canvas-openers";

const openerOfCanvas =
  (canvasId: string): DriveFileCanvasOpener =>
  (card) => ({ canvasId, instanceId: canvasInstanceIdForReference(canvasId, card.reference) });

const registerExampleCanvas = (canvasId: string) =>
  registerCanvasKind({
    canvasId,
    behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: () => null,
    openedByWidgets: ["DriveFiles"],
  });

afterEach(() => {
  for (const store of ["drive", "exampleStore", "otherStore"]) unregisterDriveFileCanvasOpener(store);
  for (const referenceSource of ["drive", "external"]) unregisterDriveFileReferenceSource(referenceSource);
  unregisterCanvasKind("exampleStoreFile");
  unregisterCanvasKind("driveFile");
});

describe("the store of a file named only by its reference", () => {
  it("reads the reference's source", () => {
    expect(referenceSourceOf("drive/812")).toBe("drive");
    expect(referenceSourceOf("external/412")).toBe("external");
    expect(referenceSourceOf("plain")).toBe("");
  });

  it("finds no store without an opener", () => {
    expect(driveFileStoreOfReference("drive/812")).toBeNull();
    expect(readDriveFileCanvasOpenerOfReference("drive/812")).toBeNull();
  });

  it("finds an opener registered under the reference's source first", () => {
    registerDriveFileCanvasOpener("drive", openerOfCanvas("driveFile"));
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive"] });
    expect(driveFileStoreOfReference("drive/812")).toBe("drive");
  });

  it("finds a store that declared the source with its opener", () => {
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive", "external"] });
    expect(driveFileStoreOfReference("drive/812")).toBe("exampleStore");
    expect(driveFileStoreOfReference("external/412")).toBe("exampleStore");
    expect(driveFileStoreOfReference("media/7")).toBeNull();
  });

  it("lets the host's mapping win over a store's declaration", () => {
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive"] });
    registerDriveFileCanvasOpener("otherStore", openerOfCanvas("otherStoreFile"));
    registerDriveFileReferenceSource("drive", "otherStore");
    expect(driveFileStoreOfReference("drive/812")).toBe("otherStore");
  });

  it("maps a source for a store that declares none, and skips a mapping to a store without an opener", () => {
    registerDriveFileReferenceSource("drive", "exampleStore");
    expect(driveFileStoreOfReference("drive/812")).toBeNull();
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"));
    expect(driveFileStoreOfReference("drive/812")).toBe("exampleStore");
    unregisterDriveFileReferenceSource("drive");
    expect(driveFileStoreOfReference("drive/812")).toBeNull();
  });

  it("forgets the declared sources when the store registers again without them or goes", () => {
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive"] });
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"));
    expect(driveFileStoreOfReference("drive/812")).toBeNull();
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive"] });
    unregisterDriveFileCanvasOpener("exampleStore");
    expect(driveFileStoreOfReference("drive/812")).toBeNull();
  });
});

describe("driveFileCanvasTargetOf", () => {
  it("opens a file without a store through the store of its reference", () => {
    registerExampleCanvas("exampleStoreFile");
    registerDriveFileCanvasOpener("exampleStore", openerOfCanvas("exampleStoreFile"), { referenceSources: ["drive"] });
    expect(driveFileCanvasTargetOf(null, { reference: "drive/90", name: "plan.pdf" }, 7)).toEqual({
      canvasId: "exampleStoreFile",
      instanceId: canvasInstanceIdForReference("exampleStoreFile", "drive/90"),
      anchor: messageAnchor(7),
    });
  });

  it("keeps a block's store to its own opener: no fallback to the reference's source", () => {
    registerExampleCanvas("driveFile");
    registerDriveFileCanvasOpener("drive", openerOfCanvas("driveFile"));
    expect(driveFileCanvasTargetOf("workspace", { reference: "drive/90", name: "plan.pdf" }, 7)).toBeNull();
    expect(driveFileCanvasTargetOf("drive", { reference: "drive/90", name: "plan.pdf" }, 7)).not.toBeNull();
  });

  it("anchors on the page of the given agent space while the message has no id, and prefers the message", () => {
    registerExampleCanvas("driveFile");
    registerDriveFileCanvasOpener("drive", openerOfCanvas("driveFile"));
    const card = { reference: "drive/90", name: "plan.pdf" };
    expect(driveFileCanvasTargetOf(null, card, undefined, 3)).toEqual({
      canvasId: "driveFile",
      instanceId: canvasInstanceIdForReference("driveFile", "drive/90"),
      anchor: pageAnchor(3),
    });
    expect(driveFileCanvasTargetOf(null, card, 7, 3)?.anchor).toEqual(messageAnchor(7));
    expect(driveFileCanvasTargetOf(null, card, undefined)).toBeNull();
    expect(driveFileCanvasTargetOf(null, card, undefined, 0)).toBeNull();
    expect(driveFileCanvasTargetOf(null, card, undefined, 2.5)).toBeNull();
  });
});
