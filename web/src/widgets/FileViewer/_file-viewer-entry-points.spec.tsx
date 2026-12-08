// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { createAgentsWidgetHydrationStateStore } from "../../renderer/widget-hydration/widget-hydration-state-store";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import { DriveFilesConversationWidget } from "../DriveFilesConversationWidget/DriveFilesConversationWidget";
import {
  type DriveFileCardsSource,
  registerDriveFileCardsSource,
  registerDriveFilesHydrator,
  unregisterDriveFileCardsSource,
} from "../DriveFilesConversationWidget/shared/drive-file-cards-source";
import type { DriveFileCard } from "../DriveFilesConversationWidget/shared/drive-files";
import { ImageGallery } from "../ImageGalleryConversationWidget/ImageGallery";

/** Every picture of the package opens in the one file viewer: the ImageGallery's enlarge and the pictures of DriveFiles. */

const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:picture-of-${reference}`);
let environmentBefore: AgentsEnvironment;

beforeEach(() => {
  environmentBefore = getAgentsEnvironment();
  registerFilePreviewSource({ readPictureUrl });
});

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  unregisterDriveFileCardsSource();
  readPictureUrl.mockClear();
  setAgentsEnvironment(environmentBefore);
});

describe("ImageGallery opens its pictures in the file viewer", () => {
  it("enlarges a tile in the viewer at that picture, with every picture of the gallery", async () => {
    render(
      <ImageGallery
        gallery={{
          name: "logos",
          selection: "none",
          display: "inline",
          files: [
            { reference: "media/1", letter: "A", label: "Blue" },
            { reference: "media/2", letter: "B" },
          ],
        }}
        interactive
        surface="inline"
        testId="image-gallery"
      />,
    );
    fireEvent.click(screen.getByRole("button", { name: "Enlarge picture B" }));
    const viewer = await screen.findByTestId("image-gallery-lightbox");
    expect(viewer.getAttribute("role")).toBe("dialog");
    expect(document.getElementById(viewer.getAttribute("aria-labelledby") ?? "")?.textContent).toBe("media/2");
    expect(screen.getByTestId("image-gallery-lightbox-thumbnail-0")).toBeTruthy();
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledWith("media/2", "PREVIEW", expect.anything(), expect.anything()));
    fireEvent.keyDown(viewer, { key: "Escape" });
    expect(screen.queryByTestId("image-gallery-lightbox")).toBeNull();
  });
});

describe("DriveFiles opens its pictures in the file viewer", () => {
  const CARDS: DriveFileCard[] = [
    { reference: "drive/1", name: "deck.pdf", contentType: "application/pdf", urlsExpireAt: "2099-01-01 00:00:00" },
    { reference: "drive/2", name: "shop.jpg", contentType: "image/jpeg", thumbnailUrl: "https://store.example/thumb/2", urlsExpireAt: "2099-01-01 00:00:00" },
    { reference: "drive/3", name: "team.png", contentType: "image/png", urlsExpireAt: "2099-01-01 00:00:00" },
  ];

  it("opens a picture in the viewer with the block's pictures, read through the store", async () => {
    setAgentsEnvironment({ stateStore: createAgentsWidgetHydrationStateStore() });
    registerDriveFilesHydrator();
    const source: DriveFileCardsSource = {
      readFileCards: vi.fn(() => Promise.resolve(CARDS)),
      readFileContent: vi.fn((card: DriveFileCard) => Promise.resolve({ url: `https://store.example/${card.reference}` })),
    };
    registerDriveFileCardsSource(source);
    const openWindow = vi.spyOn(window, "open").mockReturnValue(null);
    render(
      <ConversationWidgetContext.Provider value={defaultConversationWidgetCallbacks}>
        <DriveFilesConversationWidget payload={JSON.stringify({ store: "drive", references: ["drive/1", "drive/2", "drive/3"] })} messageId={5} />
      </ConversationWidgetContext.Provider>,
    );
    const viewerButtons = await screen.findAllByTestId("drive-files-widget-open-viewer");
    expect(viewerButtons).toHaveLength(2);
    expect(screen.getAllByTestId("drive-files-widget-open")).toHaveLength(1);
    fireEvent.click(viewerButtons[1]!);
    const viewer = await screen.findByTestId("drive-files-widget-viewer");
    expect(document.getElementById(viewer.getAttribute("aria-labelledby") ?? "")?.textContent).toBe("team.png");
    await waitFor(() => expect(screen.getByTestId("drive-files-widget-viewer-image").getAttribute("src")).toBe("https://store.example/drive/3"));
    expect(source.readFileContent).toHaveBeenCalledWith(CARDS[2], "inline");
    expect(screen.getByTestId("drive-files-widget-viewer-thumbnail-0").querySelector("img")?.getAttribute("src")).toBe("https://store.example/thumb/2");
    expect(openWindow).not.toHaveBeenCalled();
    expect(readPictureUrl).not.toHaveBeenCalled();
    openWindow.mockRestore();
  });
});
