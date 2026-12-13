// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { registerCanvasKind, unregisterCanvasKind } from "../../renderer/canvas/canvas-kinds";
import { canvasInstanceIdForReference, messageAnchor } from "../../renderer/canvas/canvas-state";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import { registerDriveFileCanvasOpener, unregisterDriveFileCanvasOpener } from "../DriveFilesConversationWidget/shared/drive-file-canvas-openers";
import type { AttachedFile } from "./attached-files";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

/** A chip of the owner's message (without the design language) previews its file on its picture and name. */

const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:${reference}`);

const FILES: AttachedFile[] = [
  { reference: "drive/41", name: "logo.png", isImage: true },
  { reference: "drive/90", name: "plan.pdf", isImage: false },
  // no opener for its store: no preview
  { reference: "media/7", name: "prices.xlsx", isImage: false },
  { reference: "drive/91", name: "Photos", isImage: false, isFolder: true },
];

const inChat = (children: ReactNode, callbacks: Record<string, unknown> = {}) => (
  <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 3, hostHasCanvasSurface: true, ...callbacks }}>
    {children}
  </StandaloneConversationWidgetProvider>
);

const activations: [string, (element: HTMLElement) => void][] = [
  ["a click", (element) => fireEvent.click(element)],
  ["Enter", (element) => fireEvent.keyDown(element, { key: "Enter" })],
  ["Space", (element) => fireEvent.keyDown(element, { key: " " })],
];

const chipOf = (name: string): HTMLElement =>
  screen.getAllByTestId("attached-files-widget-file").find((chip) => chip.textContent?.includes(name))!;

beforeEach(() => {
  registerFilePreviewSource({ readPictureUrl });
  registerCanvasKind({
    canvasId: "exampleDriveFile",
    behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: () => null,
    openedByWidgets: ["DriveFiles"],
  });
  registerDriveFileCanvasOpener("drive", (card) =>
    card.isFolder ? null : { canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) },
  );
});

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  unregisterDriveFileCanvasOpener("drive");
  unregisterCanvasKind("exampleDriveFile");
});

describe("AttachedFilesStrip — a chip's picture and name preview its file", () => {
  it("makes one named preview button only where the file has a preview", () => {
    render(inChat(<AttachedFilesStrip files={FILES} messageId={55} />));
    const preview = within(chipOf("plan.pdf")).getByTestId("attached-files-widget-preview");
    expect(preview.tagName).toBe("BUTTON");
    expect(preview.hasAttribute("aria-label")).toBe(false);
    expect(screen.getByRole("button", { name: "Preview plan.pdf" })).toBe(preview);
    expect(preview.querySelector("button, a, input, [tabindex]")).toBeNull();
    expect(screen.getByRole("button", { name: "Preview logo.png" })).toBe(within(chipOf("logo.png")).getByTestId("attached-files-widget-preview"));
    expect(within(chipOf("prices.xlsx")).queryByTestId("attached-files-widget-preview")).toBeNull();
    expect(within(chipOf("Photos")).queryByTestId("attached-files-widget-preview")).toBeNull();
  });

  it.each(activations)("opens a file's canvas on %s", (_, activate) => {
    const openCanvas = vi.fn();
    render(inChat(<AttachedFilesStrip files={FILES} messageId={55} />, { openCanvas }));
    activate(within(chipOf("plan.pdf")).getByTestId("attached-files-widget-preview"));
    expect(openCanvas).toHaveBeenCalledTimes(1);
    expect(openCanvas).toHaveBeenCalledWith({
      canvasId: "exampleDriveFile",
      instanceId: canvasInstanceIdForReference("exampleDriveFile", "drive/90"),
      anchor: messageAnchor(55),
      origin: "widgetClick",
      justDelivered: false,
    });
  });

  it.each(activations)("opens a picture in the file viewer on %s", (_, activate) => {
    render(inChat(<AttachedFilesStrip files={FILES} messageId={55} />));
    expect(screen.queryByTestId("file-viewer")).toBeNull();
    activate(within(chipOf("logo.png")).getByTestId("attached-files-widget-preview"));
    expect(screen.getByTestId("file-viewer")).toBeTruthy();
  });

  it("hands a host's own openers the file", () => {
    const onOpenFile = vi.fn();
    const onOpenPicture = vi.fn();
    render(inChat(<AttachedFilesStrip files={FILES} onOpenFile={onOpenFile} onOpenPicture={onOpenPicture} />));
    fireEvent.click(within(chipOf("prices.xlsx")).getByTestId("attached-files-widget-preview"));
    expect(onOpenFile).toHaveBeenCalledWith(FILES[2]);
    fireEvent.keyDown(within(chipOf("logo.png")).getByTestId("attached-files-widget-preview"), { key: "Enter" });
    expect(onOpenPicture).toHaveBeenCalledWith(0);
  });

  it("keeps the remove button outside the preview: it removes and never previews", () => {
    const openCanvas = vi.fn();
    const onRemove = vi.fn();
    render(inChat(<AttachedFilesStrip files={FILES} messageId={55} onRemove={onRemove} />, { openCanvas }));
    const chip = chipOf("plan.pdf");
    const remove = within(chip).getByRole("button", { name: "Remove plan.pdf" });
    expect(within(chip).getByTestId("attached-files-widget-preview").contains(remove)).toBe(false);
    fireEvent.click(remove);
    fireEvent.keyDown(remove, { key: "Enter" });
    expect(onRemove).toHaveBeenCalledWith("drive/90");
    expect(openCanvas).not.toHaveBeenCalled();
  });

  it("leaves the composer's chips as they are", () => {
    render(inChat(<AttachedFilesStrip files={FILES} inComposer onRemove={vi.fn()} />));
    expect(screen.queryAllByTestId("attached-files-widget-preview")).toHaveLength(0);
  });
});
