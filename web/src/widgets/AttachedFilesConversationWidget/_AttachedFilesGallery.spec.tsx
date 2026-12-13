// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AGENTS_DESIGN_LANGUAGE_ATTRIBUTE } from "../../provider/design-language";
import { registerCanvasKind, unregisterCanvasKind } from "../../renderer/canvas/canvas-kinds";
import { canvasInstanceIdForReference, messageAnchor, pageAnchor } from "../../renderer/canvas/canvas-state";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import {
  registerDriveFileCanvasOpener,
  registerDriveFileReferenceSource,
  unregisterDriveFileCanvasOpener,
  unregisterDriveFileReferenceSource,
} from "../DriveFilesConversationWidget/shared/drive-file-canvas-openers";
import type { AttachedFile } from "./attached-files";
import { AttachedFilesConversationWidget } from "./AttachedFilesConversationWidget";
import { AttachedFilesGallery } from "./AttachedFilesGallery";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:picture-of-${reference}`);

const picturesOf = (count: number): AttachedFile[] =>
  Array.from({ length: count }, (_, pictureIndex) => ({
    reference: `drive/${pictureIndex + 1}`,
    name: `picture-${pictureIndex + 1}.jpg`,
    isImage: true,
  }));

const inChat = (children: ReactNode, callbacks: Record<string, unknown> = {}) => (
  <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 3, ...callbacks }}>{children}</StandaloneConversationWidgetProvider>
);

beforeEach(() => registerFilePreviewSource({ readPictureUrl }));

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  readPictureUrl.mockClear();
  document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
  unregisterDriveFileCanvasOpener("drive");
  unregisterDriveFileCanvasOpener("exampleStore");
  unregisterDriveFileReferenceSource("drive");
  unregisterCanvasKind("exampleDriveFile");
});

describe("AttachedFilesGallery — the block per count", () => {
  it.each([
    [1, 1],
    [2, 2],
    [3, 3],
    [4, 4],
    [5, 4],
    [12, 4],
  ])("draws %i pictures as %i tiles", (pictureCount, tileCount) => {
    render(inChat(<AttachedFilesGallery files={picturesOf(pictureCount)} />));
    expect(screen.getAllByTestId(/^attached-files-widget-image-\d+$/)).toHaveLength(tileCount);
  });

  it("counts the pictures beyond four on the fourth tile and opens the viewer there", () => {
    const onOpenPicture = vi.fn();
    render(inChat(<AttachedFilesGallery files={picturesOf(7)} onOpenPicture={onOpenPicture} />));
    expect(screen.getByTestId("attached-files-widget-more").textContent).toBe("+3");
    expect(screen.getByTestId("attached-files-widget-image-3").getAttribute("aria-label")).toBe("3 more pictures, show");
    fireEvent.click(screen.getByTestId("attached-files-widget-image-3"));
    expect(onOpenPicture).toHaveBeenCalledWith(3);
  });

  it("names the block by its picture count and each tile by its picture", () => {
    render(inChat(<AttachedFilesGallery files={picturesOf(2)} onOpenPicture={vi.fn()} />));
    expect(screen.getByRole("group").getAttribute("aria-label")).toBe("2 pictures");
    expect(screen.getByTestId("attached-files-widget-image-1").getAttribute("aria-label")).toBe("picture-2.jpg, picture 2 of 2, enlarge");
  });

  it("reads the tile picture for the tiles, the thumbnail for the two small tiles of three", async () => {
    render(inChat(<AttachedFilesGallery files={picturesOf(3)} />));
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledTimes(3));
    expect(readPictureUrl.mock.calls.map(([reference, variant]) => `${reference}:${variant}`)).toEqual([
      "drive/1:TILE",
      "drive/2:THUMBNAIL",
      "drive/3:THUMBNAIL",
    ]);
  });

  it("puts the other files below the block with their facts; a file the host can open is a button", () => {
    const onOpenFile = vi.fn();
    const pdf: AttachedFile = { reference: "drive/90", name: "plan.pdf", isImage: false, size: 2048, modifiedAt: "2026-03-04 10:00:00" };
    const sheet: AttachedFile = { reference: "media/7", name: "prices.xlsx", isImage: false };
    render(
      inChat(
        <AttachedFilesGallery
          files={[pdf, ...picturesOf(1), sheet]}
          onOpenFile={onOpenFile}
          canOpenFile={(file) => file.reference.startsWith("drive/")}
        />,
      ),
    );
    const fileTiles = screen.getAllByTestId("attached-files-widget-file");
    expect(fileTiles.map((tile) => tile.textContent)).toEqual(["PDFplan.pdfPDF · 2 KB · Mar 4, 2026", "XLSprices.xlsxExcel"]);
    expect(fileTiles[0]!.tagName).toBe("BUTTON");
    expect(fileTiles[1]!.tagName).toBe("SPAN");
    fireEvent.click(fileTiles[0]!);
    expect(onOpenFile).toHaveBeenCalledWith(pdf);
  });

  it("shows an upload with its progress and a refused file with its reason", () => {
    render(
      inChat(
        <AttachedFilesGallery
          files={[]}
          uploads={[
            { key: "a", name: "team.jpg", state: "uploading" },
            { key: "b", name: "banner.jpg", state: { failed: "Too large. At most 2 MB." } },
          ]}
        />,
      ),
    );
    const uploads = screen.getAllByTestId("attached-files-widget-upload");
    expect(uploads[0]!.getAttribute("aria-busy")).toBe("true");
    expect(uploads[1]!.textContent).toContain("Too large. At most 2 MB.");
  });

  it("renders nothing without a file", () => {
    const { container } = render(inChat(<AttachedFilesGallery files={[]} />));
    expect(container.innerHTML).toBe("");
  });
});

describe("AttachedFilesStrip — the design language switches the markup", () => {
  it("keeps the chips without the opt-in", () => {
    render(inChat(<AttachedFilesStrip files={picturesOf(2)} />));
    expect(screen.getAllByTestId("attached-files-widget-file")).toHaveLength(2);
    expect(screen.queryByTestId("attached-files-widget-gallery")).toBeNull();
  });

  it("shows the picture block once the page opts in, and the chips again when it opts out", () => {
    render(inChat(<AttachedFilesStrip files={picturesOf(2)} />));
    act(() => document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, ""));
    return waitFor(() => expect(screen.getByTestId("attached-files-widget-gallery")).toBeTruthy()).then(async () => {
      act(() => document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE));
      await waitFor(() => expect(screen.queryByTestId("attached-files-widget-gallery")).toBeNull());
    });
  });

  it("opens a picture in the package's file viewer by default, at that picture", async () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    render(inChat(<AttachedFilesStrip files={picturesOf(3)} />));
    fireEvent.click(screen.getByTestId("attached-files-widget-image-2"));
    const viewer = await screen.findByTestId("file-viewer");
    expect(document.getElementById(viewer.getAttribute("aria-labelledby") ?? "")?.textContent).toBe("picture-3.jpg");
    fireEvent.click(screen.getByTestId("file-viewer-close"));
    expect(screen.queryByTestId("file-viewer")).toBeNull();
  });

  it("opens a file in its store's canvas, anchored on the message, by default", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    registerDriveFileCanvasOpener("drive", (card) =>
      card.isFolder ? null : { canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) },
    );
    const openCanvas = vi.fn();
    const files: AttachedFile[] = [
      { reference: "drive/90", name: "plan.pdf", isImage: false },
      { reference: "media/7", name: "prices.xlsx", isImage: false },
      { reference: "drive/91", name: "Photos", isImage: false, isFolder: true },
    ];
    render(inChat(<AttachedFilesStrip files={files} messageId={55} />, { hostHasCanvasSurface: true, openCanvas }));
    const fileTiles = screen.getAllByTestId("attached-files-widget-file");
    expect(fileTiles.map((tile) => tile.tagName)).toEqual(["BUTTON", "SPAN", "SPAN"]);
    fireEvent.click(fileTiles[0]!);
    expect(openCanvas).toHaveBeenCalledWith({
      canvasId: "exampleDriveFile",
      instanceId: canvasInstanceIdForReference("exampleDriveFile", "drive/90"),
      anchor: messageAnchor(55),
      origin: "widgetClick",
      justDelivered: false,
    });
  });

  it.each([
    ["the store declares the source", true],
    ["the host maps the source", false],
  ])("opens a file in the opener of a store named otherwise than the reference's source (%s)", (_, isDeclaredByTheStore) => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    const opener = (card: { reference: string }) => ({ canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) });
    if (isDeclaredByTheStore) {
      registerDriveFileCanvasOpener("exampleStore", opener, { referenceSources: ["drive"] });
    } else {
      registerDriveFileCanvasOpener("exampleStore", opener);
      registerDriveFileReferenceSource("drive", "exampleStore");
    }
    const openCanvas = vi.fn();
    render(
      inChat(<AttachedFilesStrip files={[{ reference: "drive/90", name: "plan.pdf", isImage: false }]} messageId={55} />, {
        hostHasCanvasSurface: true,
        openCanvas,
      }),
    );
    fireEvent.click(screen.getByTestId("attached-files-widget-file"));
    expect(openCanvas).toHaveBeenCalledWith(expect.objectContaining({ instanceId: canvasInstanceIdForReference("exampleDriveFile", "drive/90") }));
  });

  it("keeps the host's onOpenFile and canOpenFile over the store's opener", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerDriveFileCanvasOpener("exampleStore", () => ({ canvasId: "exampleDriveFile", instanceId: "exampleDriveFile:reference:drive/90" }), {
      referenceSources: ["drive"],
    });
    const onOpenFile = vi.fn();
    const openCanvas = vi.fn();
    const files: AttachedFile[] = [
      { reference: "drive/90", name: "plan.pdf", isImage: false },
      { reference: "drive/91", name: "notes.txt", isImage: false },
    ];
    render(
      inChat(<AttachedFilesStrip files={files} messageId={55} onOpenFile={onOpenFile} canOpenFile={(file) => file.reference === "drive/91"} />, {
        hostHasCanvasSurface: true,
        openCanvas,
      }),
    );
    const fileTiles = screen.getAllByTestId("attached-files-widget-file");
    expect(fileTiles.map((tile) => tile.tagName)).toEqual(["SPAN", "BUTTON"]);
    fireEvent.click(fileTiles[1]!);
    expect(onOpenFile).toHaveBeenCalledWith(files[1]);
    expect(openCanvas).not.toHaveBeenCalled();
  });

  it("opens a file of a message not stored yet on the page of the chat's agent space", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    registerDriveFileCanvasOpener("drive", (card) => ({
      canvasId: "exampleDriveFile",
      instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference),
    }));
    const openCanvas = vi.fn();
    render(
      inChat(<AttachedFilesStrip files={[{ reference: "drive/90", name: "plan.pdf", isImage: false }]} />, {
        hostHasCanvasSurface: true,
        openCanvas,
      }),
    );
    fireEvent.click(screen.getByTestId("attached-files-widget-file"));
    expect(openCanvas).toHaveBeenCalledWith({
      canvasId: "exampleDriveFile",
      instanceId: canvasInstanceIdForReference("exampleDriveFile", "drive/90"),
      anchor: pageAnchor(3),
      origin: "widgetClick",
      justDelivered: false,
    });
  });

  it("opens no file without the message's id and without an agent space", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    registerDriveFileCanvasOpener("drive", () => ({ canvasId: "exampleDriveFile", instanceId: "exampleDriveFile:reference:drive/90" }));
    render(
      inChat(<AttachedFilesStrip files={[{ reference: "drive/90", name: "plan.pdf", isImage: false }]} />, {
        hostHasCanvasSurface: true,
        chatAgentSpaceKey: undefined,
      }),
    );
    expect(screen.getByTestId("attached-files-widget-file").tagName).toBe("SPAN");
  });

  it("draws the composer's files as 64 px tiles with remove, progress and retry", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    const onRemove = vi.fn();
    const onDismissUpload = vi.fn();
    const onRetryUpload = vi.fn();
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[{ reference: "drive/1", name: "logo.png", isImage: true }]}
          uploads={[
            { key: "a", name: "team.jpg", state: "uploading" },
            { key: "b", name: "banner.jpg", state: { failed: "Too large" } },
          ]}
          onRemove={onRemove}
          onDismissUpload={onDismissUpload}
          onRetryUpload={onRetryUpload}
        />,
      ),
    );
    expect(screen.getByTestId("attached-files-widget").tagName).toBe("UL");
    expect(screen.getByTestId("attached-files-widget-file-status").textContent).toBe("logo.png: Ready");
    fireEvent.click(screen.getByTestId("attached-files-widget-file-remove-button"));
    expect(onRemove).toHaveBeenCalledWith("drive/1");
    const [uploading, refused] = screen.getAllByTestId("attached-files-widget-upload");
    expect(uploading!.querySelector('[data-testid="attached-files-widget-upload-upload-progress"]')).not.toBeNull();
    expect(uploading!.querySelector('[data-testid="attached-files-widget-upload-remove-button"]')).toBeNull();
    expect(refused!.getAttribute("title")).toBe("banner.jpg · Too large");
    fireEvent.click(refused!.querySelector('[data-testid="attached-files-widget-upload-retry-button"]')!);
    expect(onRetryUpload).toHaveBeenCalledWith("b");
    fireEvent.click(refused!.querySelector('[data-testid="attached-files-widget-upload-remove-button"]')!);
    expect(onDismissUpload).toHaveBeenCalledWith("b");
  });
});

describe("AttachedFilesConversationWidget", () => {
  it("hands the message id on: a file opens its canvas anchored on the owner's message", () => {
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    registerDriveFileCanvasOpener("drive", (card) => ({ canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) }));
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    const openCanvas = vi.fn();
    const payload = JSON.stringify({ files: [{ reference: "drive/90", name: "plan.pdf", isImage: false }] });
    render(inChat(<AttachedFilesConversationWidget payload={payload} messageId={12} />, { hostHasCanvasSurface: true, openCanvas }));
    fireEvent.click(screen.getByTestId("attached-files-widget-file"));
    expect(openCanvas).toHaveBeenCalledWith(expect.objectContaining({ anchor: messageAnchor(12) }));
  });
});
