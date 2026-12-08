// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import { FileViewer, type FileViewerProps } from "./FileViewer";

const PICTURES = [
  { reference: "drive/1", name: "workshop.jpg" },
  { reference: "drive/2", name: "group.jpg" },
  { reference: "drive/3", name: "flyer.png" },
  { reference: "drive/4", name: "team.jpg" },
];

const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:picture-of-${reference}`);

let environmentBefore: AgentsEnvironment;

beforeEach(() => {
  environmentBefore = getAgentsEnvironment();
  registerFilePreviewSource({ readPictureUrl });
});

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
  readPictureUrl.mockClear();
  setAgentsEnvironment(environmentBefore);
});

const renderViewer = (props: Partial<FileViewerProps> = {}) => {
  const onClose = vi.fn();
  render(
    <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 7 }}>
      <FileViewer pictures={PICTURES} startIndex={1} onClose={onClose} {...props} />
    </StandaloneConversationWidgetProvider>,
  );
  return { onClose, viewer: screen.getByTestId("file-viewer") };
};

/** jsdom loads no picture: the stage's picture reports a 2000 × 1500 picture as loaded. */
const loadShownPicture = async () => {
  const picture = await screen.findByTestId("file-viewer-image");
  Object.defineProperty(picture, "naturalWidth", { configurable: true, value: 2000 });
  Object.defineProperty(picture, "naturalHeight", { configurable: true, value: 1500 });
  act(() => {
    fireEvent.load(picture);
  });
};

const pressKey = (viewer: HTMLElement, key: string, options: { shiftKey?: boolean } = {}) => {
  act(() => {
    fireEvent.keyDown(viewer, { key, ...options });
  });
};

const shownNameOf = (viewer: HTMLElement) => document.getElementById(viewer.getAttribute("aria-labelledby") ?? "")?.textContent;

describe("FileViewer — dialog and keyboard", () => {
  it("opens at the start picture as a modal dialog named by the file and takes the focus", async () => {
    const { viewer } = renderViewer();
    expect(viewer.getAttribute("role")).toBe("dialog");
    expect(viewer.getAttribute("aria-modal")).toBe("true");
    expect(shownNameOf(viewer)).toBe("group.jpg");
    expect(document.activeElement).toBe(viewer);
    expect(viewer.parentElement).toBe(document.body);
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledWith("drive/2", "PREVIEW", expect.anything(), { agentSpaceKey: 7 }));
  });

  it("changes the picture with ← and →, Home and End, and stops at the ends", () => {
    const { viewer } = renderViewer();
    pressKey(viewer, "ArrowRight");
    expect(shownNameOf(viewer)).toBe("flyer.png");
    pressKey(viewer, "End");
    expect(shownNameOf(viewer)).toBe("team.jpg");
    pressKey(viewer, "ArrowRight");
    expect(shownNameOf(viewer)).toBe("team.jpg");
    pressKey(viewer, "Home");
    expect(shownNameOf(viewer)).toBe("workshop.jpg");
    pressKey(viewer, "ArrowLeft");
    expect(shownNameOf(viewer)).toBe("workshop.jpg");
  });

  it("closes on Esc and keeps the key from the page behind", () => {
    const onKeyDownBehind = vi.fn();
    document.addEventListener("keydown", onKeyDownBehind);
    const { viewer, onClose } = renderViewer();
    pressKey(viewer, "Escape");
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(onKeyDownBehind).not.toHaveBeenCalled();
    document.removeEventListener("keydown", onKeyDownBehind);
  });

  it("keeps its clicks from the component that opened it", async () => {
    const onClickBehind = vi.fn();
    render(
      <div onClick={onClickBehind}>
        <FileViewer pictures={PICTURES} startIndex={1} onClose={vi.fn()} />
      </div>,
    );
    await loadShownPicture();
    fireEvent.click(screen.getByTestId("file-viewer-image"));
    fireEvent.click(screen.getByTestId("file-viewer-next"));
    expect(onClickBehind).not.toHaveBeenCalled();
  });

  it("zooms with + and −, fits with 0 and shows 100 % with 1", async () => {
    const { viewer } = renderViewer();
    await loadShownPicture();
    const zoomLevel = () => screen.getByTestId("file-viewer-zoom-level").textContent;
    // jsdom has no stage size: fit is 100 % there, so + goes to 200 %.
    expect(zoomLevel()).toBe("Fit");
    pressKey(viewer, "+");
    expect(zoomLevel()).toBe("200 %");
    pressKey(viewer, "+");
    expect(zoomLevel()).toBe("400 %");
    pressKey(viewer, "-");
    expect(zoomLevel()).toBe("200 %");
    pressKey(viewer, "0");
    expect(zoomLevel()).toBe("Fit");
    pressKey(viewer, "+");
    pressKey(viewer, "1");
    expect(zoomLevel()).toBe("Fit");
  });

  it("moves a zoomed picture with the arrows, shows the mini map and changes the picture with PageDown", async () => {
    const { viewer } = renderViewer();
    await loadShownPicture();
    pressKey(viewer, "+");
    expect(screen.getByTestId("file-viewer-map")).toBeTruthy();
    pressKey(viewer, "ArrowRight");
    expect(shownNameOf(viewer)).toBe("group.jpg");
    expect(screen.getByTestId("file-viewer-image").style.transform).toContain("-80px");
    pressKey(viewer, "PageDown");
    expect(shownNameOf(viewer)).toBe("flyer.png");
  });

  it("keeps Tab inside the viewer: from the last control to the first and back", async () => {
    const { viewer } = renderViewer();
    await loadShownPicture();
    const controls = [...viewer.querySelectorAll<HTMLElement>("button:not([disabled])")];
    const firstControl = controls[0]!;
    const lastControl = controls[controls.length - 1]!;
    act(() => lastControl.focus());
    pressKey(lastControl, "Tab");
    expect(document.activeElement).toBe(firstControl);
    pressKey(firstControl, "Tab", { shiftKey: true });
    expect(document.activeElement).toBe(lastControl);
    act(() => viewer.focus());
    pressKey(viewer, "Tab", { shiftKey: true });
    expect(document.activeElement).toBe(lastControl);
  });

  it("names the arrows and points the previous one left", () => {
    renderViewer();
    expect(screen.getByTestId("file-viewer-previous").getAttribute("aria-label")).toBe("Previous picture");
    expect(screen.getByTestId("file-viewer-previous").querySelector('[data-icon="chevronLeft"]')).not.toBeNull();
    expect(screen.getByTestId("file-viewer-next").querySelector('[data-icon="chevronRight"]')).not.toBeNull();
  });

  it("shows no arrows and no thumbnails for a single picture", () => {
    renderViewer({ pictures: [PICTURES[0]!], startIndex: 0 });
    expect(screen.queryByTestId("file-viewer-previous")).toBeNull();
    expect(screen.queryByTestId("file-viewer-thumbnail-0")).toBeNull();
  });

  it("jumps to a thumbnail", () => {
    const { viewer } = renderViewer();
    fireEvent.click(screen.getByTestId("file-viewer-thumbnail-3"));
    expect(shownNameOf(viewer)).toBe("team.jpg");
    expect(screen.getByTestId("file-viewer-thumbnail-3").getAttribute("aria-current")).toBe("true");
  });

  it("says when a picture cannot be read and reads it again on Try again", async () => {
    readPictureUrl.mockRejectedValueOnce(new Error("gone"));
    renderViewer({ pictures: [PICTURES[0]!], startIndex: 0 });
    await screen.findByTestId("file-viewer-failed");
    fireEvent.click(screen.getByTestId("file-viewer-retry"));
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalledTimes(2));
    expect(screen.getByTestId("file-viewer-loading")).toBeTruthy();
  });
});

describe("FileViewer — the app's actions", () => {
  it("offers only close while the picture loads, and the app's Download once it is shown", async () => {
    const downloadFile = vi.fn(async () => undefined);
    setAgentsEnvironment({ ...environmentBefore, downloadFile });
    renderViewer();
    expect(screen.getByTestId("file-viewer-loading")).toBeTruthy();
    expect(screen.queryByTestId("file-viewer-download")).toBeNull();
    await loadShownPicture();
    fireEvent.click(screen.getByTestId("file-viewer-download"));
    expect(downloadFile).toHaveBeenCalledWith({ reference: "drive/2", name: "group.jpg", agentSpaceKey: 7 });
  });

  it("shows no Download and no Show in Files without the app's hooks", async () => {
    renderViewer();
    await loadShownPicture();
    expect(screen.queryByTestId("file-viewer-download")).toBeNull();
    expect(screen.queryByTestId("file-viewer-show-in-files")).toBeNull();
  });

  it("closes after the app showed the file in its files, and stays open when the app answers false", async () => {
    const showFileInFiles = vi.fn(async () => true);
    setAgentsEnvironment({ ...environmentBefore, showFileInFiles });
    const { onClose } = renderViewer();
    await loadShownPicture();
    fireEvent.click(screen.getByTestId("file-viewer-show-in-files"));
    expect(showFileInFiles).toHaveBeenCalledWith({ reference: "drive/2", name: "group.jpg", agentSpaceKey: 7 });
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));

    cleanup();
    showFileInFiles.mockResolvedValueOnce(false as never);
    const second = renderViewer();
    await loadShownPicture();
    fireEvent.click(screen.getByTestId("file-viewer-show-in-files"));
    await waitFor(() => expect(showFileInFiles).toHaveBeenCalledTimes(2));
    expect(second.onClose).not.toHaveBeenCalled();
  });

  it("says when the app's Download failed", async () => {
    setAgentsEnvironment({ ...environmentBefore, downloadFile: vi.fn(async () => Promise.reject(new Error("denied"))) });
    renderViewer();
    await loadShownPicture();
    fireEvent.click(screen.getByTestId("file-viewer-download"));
    expect((await screen.findByTestId("file-viewer-action-failure")).textContent).toBe("group.jpg could not be downloaded.");
  });

  it("offers no app action for a picture without a reference", async () => {
    setAgentsEnvironment({ ...environmentBefore, downloadFile: vi.fn(), showFileInFiles: vi.fn() });
    render(<FileViewer pictures={[{ url: "https://images.test/a.png", name: "a.png" }]} startIndex={0} onClose={vi.fn()} />);
    await loadShownPicture();
    expect(screen.getByTestId("file-viewer-image").getAttribute("src")).toBe("https://images.test/a.png");
    expect(screen.queryByTestId("file-viewer-download")).toBeNull();
    expect(readPictureUrl).not.toHaveBeenCalled();
  });

  it("never shows a picture address of another scheme", async () => {
    render(<FileViewer pictures={[{ url: "javascript:alert(1)", name: "x" }]} startIndex={0} onClose={vi.fn()} />);
    await screen.findByTestId("file-viewer-failed");
    expect(screen.queryByTestId("file-viewer-image")).toBeNull();
  });
});

describe("FileViewer — phone layout", () => {
  it("marks the viewer for the phone layout and offers the actions as pills", async () => {
    const matchMedia = vi.spyOn(window, "matchMedia").mockImplementation(
      (query: string) =>
        ({ matches: true, media: query, addEventListener: vi.fn(), removeEventListener: vi.fn() }) as unknown as MediaQueryList,
    );
    setAgentsEnvironment({ ...environmentBefore, phoneLayout: {}, downloadFile: vi.fn() });
    const { viewer } = renderViewer();
    expect(viewer.hasAttribute("data-agents-phone-layout")).toBe(true);
    await loadShownPicture();
    expect(screen.getByTestId("file-viewer-phone-download")).toBeTruthy();
    matchMedia.mockRestore();
  });
});
