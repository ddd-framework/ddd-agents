// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { registerCanvasKind, unregisterCanvasKind } from "../../renderer/canvas/canvas-kinds";
import { canvasInstanceIdForReference } from "../../renderer/canvas/canvas-state";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { createAgentsWidgetHydrationStateStore } from "../../renderer/widget-hydration/widget-hydration-state-store";
import { DRIVE_FILE_THUMBNAIL_RETRY_DELAYS_MS, DriveFilesConversationWidget } from "./DriveFilesConversationWidget";
import { driveFileCanvasTargetOf, registerDriveFileCanvasOpener, unregisterDriveFileCanvasOpener } from "./shared/drive-file-canvas-openers";
import {
  type DriveFileCardsSource,
  registerDriveFileCardsSource,
  registerDriveFilesHydrator,
  unregisterDriveFileCardsSource,
} from "./shared/drive-file-cards-source";
import type { DriveFileCard } from "./shared/drive-files";

const PAYLOAD = JSON.stringify({ store: "drive", references: ["drive/812", "drive/813", "drive/40"], title: "Deck" });

const CARDS: DriveFileCard[] = [
  { reference: "drive/812", name: "deck.pptx", path: "out/deck.pptx", sizeBytes: 2048, urlsExpireAt: "2099-01-01 00:00:00", openLink: "/drive?space=1&file=812" },
  { reference: "drive/813", name: "deck.pdf", path: "out/deck.pdf", contentType: "application/pdf", urlsExpireAt: "2099-01-01 00:00:00" },
  { reference: "drive/40", name: "web", path: "web", isFolder: true, childCount: 3, urlsExpireAt: "2099-01-01 00:00:00", openLink: "https://evil.example/x" },
];

const buildSource = (cards: DriveFileCard[]): DriveFileCardsSource => ({
  readFileCards: vi.fn(() => Promise.resolve(cards)),
  readFileContent: vi.fn((card: DriveFileCard) => Promise.resolve({ url: `https://store.example/${card.reference}` })),
  buildDriveScreenHref: (card) => `/drive?node=${card.reference}`,
});

describe("DriveFilesConversationWidget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ stateStore: createAgentsWidgetHydrationStateStore() });
    registerDriveFilesHydrator();
  });

  afterEach(() => {
    cleanup();
    unregisterDriveFileCardsSource();
    unregisterDriveFileCanvasOpener("drive");
    unregisterCanvasKind("exampleDriveFile");
    setAgentsEnvironment(environmentBefore);
  });

  it("says the drive is not connected while no source is registered", async () => {
    render(<DriveFilesConversationWidget payload={PAYLOAD} />);
    await waitFor(() => expect(screen.getByText("The drive is not connected yet")).toBeTruthy());
  });

  it("shows the store's picture of a PDF when the card carries one, and the type tile without", async () => {
    const pdfWithPicture: DriveFileCard = { reference: "drive/901", name: "report.pdf", path: "report.pdf", contentType: "application/pdf", tileUrl: "https://store.example/tile/901", urlsExpireAt: "2099-01-01 00:00:00" };
    registerDriveFileCardsSource(buildSource([pdfWithPicture]));
    render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: ["drive/901"] })} />);
    await waitFor(() => expect(screen.getByTestId("drive-files-widget-thumbnail").getAttribute("src")).toBe("https://store.example/tile/901"));
  });

  it("shows the first lines of a text file as literal text when the card has no picture", async () => {
    const notes: DriveFileCard = { reference: "drive/902", name: "notes.md", path: "notes.md", contentType: "text/markdown", previewExcerpt: "# Notes\n<script>alert(1)</script>", urlsExpireAt: "2099-01-01 00:00:00" };
    registerDriveFileCardsSource(buildSource([notes]));
    const { container } = render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: ["drive/902"] })} />);
    const excerpt = await waitFor(() => screen.getByTestId("drive-files-widget-excerpt"));
    expect(excerpt.querySelector("pre")?.textContent).toBe("# Notes\n<script>alert(1)</script>");
    expect(container.querySelector("script")).toBeNull();
    expect(excerpt.querySelector("pre")?.children).toHaveLength(0);
  });

  it("shows the picture over the first lines, and the type tile without either", async () => {
    const withPicture: DriveFileCard = { reference: "drive/903", name: "a.md", path: "a.md", contentType: "text/markdown", tileUrl: "https://store.example/tile/903", previewExcerpt: "text", urlsExpireAt: "2099-01-01 00:00:00" };
    const plain: DriveFileCard = { reference: "drive/904", name: "b.md", path: "b.md", contentType: "text/markdown", previewExcerpt: null, urlsExpireAt: "2099-01-01 00:00:00" };
    registerDriveFileCardsSource(buildSource([withPicture, plain]));
    render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: ["drive/903", "drive/904"] })} />);
    await waitFor(() => expect(screen.getByTestId("drive-files-widget-thumbnail").getAttribute("src")).toBe("https://store.example/tile/903"));
    expect(screen.queryByTestId("drive-files-widget-excerpt")).toBeNull();
  });

  it("shows the type tile while a failed thumbnail waits, tries it again and keeps the tile after the last try", async () => {
    const picture: DriveFileCard = { reference: "drive/900", name: "a.png", path: "AI images/a.png", contentType: "image/png", thumbnailUrl: "https://store.example/thumb/900", urlsExpireAt: "2099-01-01 00:00:00" };
    registerDriveFileCardsSource(buildSource([picture]));
    render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: ["drive/900"] })} />);
    await waitFor(() => expect(screen.getByTestId("drive-files-widget-thumbnail")).toBeTruthy());
    vi.useFakeTimers();
    try {
      for (const delayMs of DRIVE_FILE_THUMBNAIL_RETRY_DELAYS_MS) {
        fireEvent.error(screen.getByTestId("drive-files-widget-thumbnail"));
        expect(screen.queryByTestId("drive-files-widget-thumbnail")).toBeNull();
        act(() => {
          vi.advanceTimersByTime(delayMs);
        });
        expect(screen.getByTestId("drive-files-widget-thumbnail")).toBeTruthy();
      }
      fireEvent.error(screen.getByTestId("drive-files-widget-thumbnail"));
      act(() => {
        vi.advanceTimersByTime(60000);
      });
      expect(screen.queryByTestId("drive-files-widget-thumbnail")).toBeNull();
    } finally {
      vi.useRealTimers();
    }
  });

  it("renders nothing for a block without references", () => {
    const { container } = render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: [] })} />);
    expect(container.innerHTML).toBe("");
  });

  it("lists files and folders: the pptx opens its PDF twin, the folder has no open or download", async () => {
    const source = buildSource(CARDS);
    registerDriveFileCardsSource(source);
    render(<DriveFilesConversationWidget payload={PAYLOAD} />);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    expect(screen.getByText("Deck")).toBeTruthy();
    expect(screen.getAllByTestId("drive-files-widget-open")).toHaveLength(2);
    expect(screen.getAllByTestId("drive-files-widget-download")).toHaveLength(2);
    // the pptx's own link, the pdf's built link, the folder's foreign link replaced by the built one
    expect(screen.getAllByTestId("drive-files-widget-show-in-drive")).toHaveLength(3);

    const tab = { opener: {}, location: { href: "" }, close: vi.fn() };
    const openSpy = vi.spyOn(window, "open").mockReturnValue(tab as unknown as Window);
    await act(async () => {
      fireEvent.click(screen.getAllByTestId("drive-files-widget-open")[0]);
    });
    await waitFor(() => expect(tab.location.href).toBe("https://store.example/drive/813"));
    expect(source.readFileContent).toHaveBeenCalledWith(expect.objectContaining({ reference: "drive/813" }), "inline");
    openSpy.mockRestore();
  });

  it("shows a connected drive's file with its place and opens it at its provider in a new tab without opener", async () => {
    const certificate: DriveFileCard = {
      reference: "external/29",
      name: "Certificate.pdf",
      path: "/Certificates/Certificate.pdf",
      contentType: "application/pdf",
      placeLabel: "Team drive · Certificates",
      providerName: "Google Drive",
      providerOpenLink: "https://drive.example/file/d/29/view",
    };
    const unsafe: DriveFileCard = { reference: "external/30", name: "x.pdf", contentType: "application/pdf", providerOpenLink: "javascript:alert(1)" };
    registerDriveFileCardsSource(buildSource([certificate, unsafe]));
    const openWindow = vi.spyOn(window, "open").mockImplementation(() => null);
    try {
      render(<DriveFilesConversationWidget payload={JSON.stringify({ store: "clouddrive", references: ["external/29", "external/30"] })} />);
      await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(2));
      expect(screen.getAllByTestId("drive-files-widget-place")[0]?.textContent).toBe("Team drive · Certificates");
      const openAtProvider = screen.getAllByTestId("drive-files-widget-open-at-provider");
      expect(openAtProvider).toHaveLength(1);
      expect(openAtProvider[0]?.getAttribute("aria-label")).toBe("Open Certificate.pdf in Google Drive");
      fireEvent.click(openAtProvider[0]!);
      expect(openWindow).toHaveBeenCalledWith("https://drive.example/file/d/29/view", "_blank", "noopener,noreferrer");
    } finally {
      openWindow.mockRestore();
    }
  });

  it("shows no file when none is readable", async () => {
    registerDriveFileCardsSource(buildSource([]));
    render(<DriveFilesConversationWidget payload={PAYLOAD} />);
    await waitFor(() => expect(screen.getByText("No file to show")).toBeTruthy());
  });

  it("marks the shown files the store no longer answers as removed, and reads the block again after a failed open", async () => {
    const source = buildSource(CARDS.slice(0, 2));
    source.readFileContent = vi.fn(() => Promise.reject(new Error("gone")));
    registerDriveFileCardsSource(source);
    render(<DriveFilesConversationWidget payload={PAYLOAD} />);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(2));
    expect(screen.getByTestId("drive-files-widget-removed").textContent).toContain("1 file shown here was removed");

    const tab = { opener: {}, location: { href: "" }, close: vi.fn() };
    const openSpy = vi.spyOn(window, "open").mockReturnValue(tab as unknown as Window);
    const readsBefore = vi.mocked(source.readFileCards).mock.calls.length;
    await act(async () => {
      fireEvent.click(screen.getAllByTestId("drive-files-widget-open")[0]);
    });
    await waitFor(() => expect(vi.mocked(source.readFileCards).mock.calls.length).toBeGreaterThan(readsBefore));
    openSpy.mockRestore();
  });

  /** A store's opener: files open the example canvas by their reference, folders have none. */
  const registerExampleOpener = () => {
    registerCanvasKind({
      canvasId: "exampleDriveFile",
      behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
      body: () => null,
      openedByWidgets: ["DriveFiles"],
    });
    registerDriveFileCanvasOpener("drive", (card) =>
      card.isFolder
        ? null
        : { canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) },
    );
  };

  it("opens a file in the store's canvas when the store registered an opener; the folder keeps its actions", async () => {
    const source = buildSource(CARDS);
    registerDriveFileCardsSource(source);
    registerExampleOpener();
    const openCanvas = vi.fn();
    const openSpy = vi.spyOn(window, "open");
    render(
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, hostHasCanvasSurface: true, openCanvas }}>
        <DriveFilesConversationWidget payload={PAYLOAD} messageId={41} />
      </ConversationWidgetContext.Provider>,
    );
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    // both files open the canvas (the pptx itself, not its PDF twin in a tab); the folder has no open
    expect(screen.getAllByTestId("drive-files-widget-open-canvas")).toHaveLength(2);
    expect(screen.queryAllByTestId("drive-files-widget-open")).toHaveLength(0);
    expect(screen.getAllByTestId("drive-files-widget-download")).toHaveLength(2);
    fireEvent.click(screen.getAllByTestId("drive-files-widget-open-canvas")[1]);
    expect(openCanvas).toHaveBeenCalledWith({
      canvasId: "exampleDriveFile",
      instanceId: "exampleDriveFile:reference:drive/813",
      anchor: { kind: "message", messageId: 41 },
      origin: "widgetClick",
      justDelivered: false,
    });
    expect(openSpy).not.toHaveBeenCalled();
    expect(source.readFileContent).not.toHaveBeenCalled();
    openSpy.mockRestore();
  });

  it("keeps the tab without a canvas surface, without a message and for another store", async () => {
    registerDriveFileCardsSource(buildSource(CARDS));
    registerExampleOpener();
    // a host without a split (the default context): the opener is not asked
    render(<DriveFilesConversationWidget payload={PAYLOAD} messageId={41} />);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    expect(screen.queryAllByTestId("drive-files-widget-open-canvas")).toHaveLength(0);
    expect(screen.getAllByTestId("drive-files-widget-open")).toHaveLength(2);

    expect(driveFileCanvasTargetOf("drive", CARDS[1], 41)).toEqual({
      canvasId: "exampleDriveFile",
      instanceId: "exampleDriveFile:reference:drive/813",
      anchor: { kind: "message", messageId: 41 },
    });
    expect(driveFileCanvasTargetOf("drive", CARDS[1], undefined)).toBeNull();
    expect(driveFileCanvasTargetOf("drive", CARDS[2], 41)).toBeNull();
    expect(driveFileCanvasTargetOf("workspace", CARDS[1], 41)).toBeNull();
    // an opener that names a canvas nobody declared opens nothing
    unregisterCanvasKind("exampleDriveFile");
    expect(driveFileCanvasTargetOf("drive", CARDS[1], 41)).toBeNull();
  });
});
