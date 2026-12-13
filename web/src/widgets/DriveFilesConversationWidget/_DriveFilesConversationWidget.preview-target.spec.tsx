// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { registerCanvasKind, unregisterCanvasKind } from "../../renderer/canvas/canvas-kinds";
import { canvasInstanceIdForReference } from "../../renderer/canvas/canvas-state";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { createAgentsWidgetHydrationStateStore } from "../../renderer/widget-hydration/widget-hydration-state-store";
import { DriveFilesConversationWidget } from "./DriveFilesConversationWidget";
import { registerDriveFileCanvasOpener, unregisterDriveFileCanvasOpener } from "./shared/drive-file-canvas-openers";
import {
  type DriveFileCardsSource,
  registerDriveFileCardsSource,
  registerDriveFilesHydrator,
  unregisterDriveFileCardsSource,
} from "./shared/drive-file-cards-source";
import type { DriveFileCard } from "./shared/drive-files";

/** A click on the tile, name and facts of a file card previews the file, exactly as the eye (or new-tab) button does. */

const PAYLOAD = JSON.stringify({ store: "drive", references: ["drive/813", "drive/812", "drive/40"] });

const PDF: DriveFileCard = { reference: "drive/813", name: "report.pdf", path: "out/report.pdf", contentType: "application/pdf", sizeBytes: 2048, urlsExpireAt: "2099-01-01 00:00:00" };
// an office file without its PDF twin: download only, so no preview
const SHEET: DriveFileCard = { reference: "drive/812", name: "sheet.xlsx", path: "out/sheet.xlsx", urlsExpireAt: "2099-01-01 00:00:00" };
const FOLDER: DriveFileCard = { reference: "drive/40", name: "web", path: "web", isFolder: true, childCount: 3, urlsExpireAt: "2099-01-01 00:00:00" };

const buildSource = (): DriveFileCardsSource => ({
  readFileCards: vi.fn(() => Promise.resolve([PDF, SHEET, FOLDER])),
  readFileContent: vi.fn((card: DriveFileCard) => Promise.resolve({ url: `https://store.example/${card.reference}` })),
  buildDriveScreenHref: (card) => `/drive?node=${card.reference}`,
});

const registerExampleOpener = () => {
  registerCanvasKind({
    canvasId: "exampleDriveFile",
    behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: () => null,
    openedByWidgets: ["DriveFiles"],
  });
  registerDriveFileCanvasOpener("drive", (card) =>
    card.isFolder ? null : { canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) },
  );
};

const renderWithCanvas = (openCanvas: () => void) =>
  render(
    <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, hostHasCanvasSurface: true, openCanvas }}>
      <DriveFilesConversationWidget payload={PAYLOAD} messageId={41} />
    </ConversationWidgetContext.Provider>,
  );

const EXPECTED_CANVAS = {
  canvasId: "exampleDriveFile",
  instanceId: "exampleDriveFile:reference:drive/813",
  anchor: { kind: "message", messageId: 41 },
  origin: "widgetClick",
  justDelivered: false,
};

describe("DriveFilesConversationWidget — the tile, name and facts preview the file", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ stateStore: createAgentsWidgetHydrationStateStore() });
    registerDriveFilesHydrator();
  });

  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
    unregisterDriveFileCardsSource();
    unregisterDriveFileCanvasOpener("drive");
    unregisterCanvasKind("exampleDriveFile");
    setAgentsEnvironment(environmentBefore);
  });

  it("is one named button around the tile and text, with the download and other actions outside it", async () => {
    registerDriveFileCardsSource(buildSource());
    registerExampleOpener();
    renderWithCanvas(vi.fn());
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    const previews = screen.getAllByTestId("drive-files-widget-preview");
    // both files preview in the canvas; the folder, which the opener gives no canvas, does not
    expect(previews).toHaveLength(2);
    const preview = previews[0];
    expect(preview.tagName).toBe("BUTTON");
    // named by the visible name after a hidden verb, described by the visible facts; nothing hidden by an aria-label
    expect(preview.hasAttribute("aria-label")).toBe(false);
    expect(screen.getByRole("button", { name: "Preview report.pdf" })).toBe(preview);
    expect(preview).toHaveAccessibleDescription(/^PDF · 2/);
    expect(within(preview).getByText("report.pdf")).toBeTruthy();
    // no interactive element inside the preview button
    expect(preview.querySelector("button, a, input, [tabindex]")).toBeNull();
    const card = screen.getAllByTestId("drive-files-widget-card")[0];
    expect(preview.contains(within(card).getByTestId("drive-files-widget-download"))).toBe(false);
    expect(preview.contains(within(card).getByTestId("drive-files-widget-open-canvas"))).toBe(false);
    expect(preview.contains(within(card).getByTestId("drive-files-widget-show-in-drive"))).toBe(false);
  });

  it("keeps one tab stop per row for the preview: the open button leaves the tab order, download stays in it", async () => {
    registerDriveFileCardsSource(buildSource());
    registerExampleOpener();
    const openCanvas = vi.fn();
    renderWithCanvas(openCanvas);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    const card = screen.getAllByTestId("drive-files-widget-card")[0];
    expect(within(card).getByTestId("drive-files-widget-preview").tabIndex).toBe(0);
    expect(within(card).getByTestId("drive-files-widget-open-canvas").tabIndex).toBe(-1);
    expect(within(card).getByTestId("drive-files-widget-download").tabIndex).toBe(0);
    expect(within(card).getByTestId("drive-files-widget-show-in-drive").tabIndex).toBe(0);
    // still clickable
    fireEvent.click(within(card).getByTestId("drive-files-widget-open-canvas"));
    expect(openCanvas).toHaveBeenCalledTimes(1);
  });

  it.each([
    ["a click", (element: HTMLElement) => fireEvent.click(element)],
    ["Enter", (element: HTMLElement) => fireEvent.keyDown(element, { key: "Enter" })],
    ["Space", (element: HTMLElement) => fireEvent.keyDown(element, { key: " " })],
  ])("opens the store's canvas on %s, as the eye does", async (_, activate) => {
    const source = buildSource();
    registerDriveFileCardsSource(source);
    registerExampleOpener();
    const openCanvas = vi.fn();
    const openSpy = vi.spyOn(window, "open");
    renderWithCanvas(openCanvas);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    activate(screen.getAllByTestId("drive-files-widget-preview")[0]);
    expect(openCanvas).toHaveBeenCalledTimes(1);
    expect(openCanvas).toHaveBeenCalledWith(EXPECTED_CANVAS);
    fireEvent.click(screen.getAllByTestId("drive-files-widget-open-canvas")[0]);
    expect(openCanvas).toHaveBeenCalledTimes(2);
    expect(openCanvas).toHaveBeenLastCalledWith(EXPECTED_CANVAS);
    expect(openSpy).not.toHaveBeenCalled();
    expect(source.readFileContent).not.toHaveBeenCalled();
  });

  it("ignores other keys", async () => {
    registerDriveFileCardsSource(buildSource());
    registerExampleOpener();
    const openCanvas = vi.fn();
    renderWithCanvas(openCanvas);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    fireEvent.keyDown(screen.getAllByTestId("drive-files-widget-preview")[0], { key: "a" });
    fireEvent.keyDown(screen.getAllByTestId("drive-files-widget-preview")[0], { key: "Tab" });
    expect(openCanvas).not.toHaveBeenCalled();
  });

  it("opens a new tab without an opener, as the open button does", async () => {
    const source = buildSource();
    registerDriveFileCardsSource(source);
    render(<DriveFilesConversationWidget payload={PAYLOAD} messageId={41} />);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    // without a canvas the office file without its PDF twin only downloads: no preview, as no open button
    expect(screen.getAllByTestId("drive-files-widget-preview")).toHaveLength(1);
    expect(screen.getAllByTestId("drive-files-widget-open")).toHaveLength(1);
    const tab = { opener: {}, location: { href: "" }, close: vi.fn() };
    const openSpy = vi.spyOn(window, "open").mockReturnValue(tab as unknown as Window);
    await act(async () => {
      fireEvent.keyDown(screen.getAllByTestId("drive-files-widget-preview")[0], { key: "Enter" });
    });
    await waitFor(() => expect(tab.location.href).toBe("https://store.example/drive/813"));
    expect(openSpy).toHaveBeenCalledWith("", "_blank");
    expect(source.readFileContent).toHaveBeenCalledWith(expect.objectContaining({ reference: "drive/813" }), "inline");
  });

  it("keeps download and show in the drive their own: neither previews", async () => {
    const source = buildSource();
    registerDriveFileCardsSource(source);
    registerExampleOpener();
    const openCanvas = vi.fn();
    renderWithCanvas(openCanvas);
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(3));
    const openSpy = vi.spyOn(window, "open").mockReturnValue(null);
    const anchorClick = vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => undefined);
    await act(async () => {
      fireEvent.click(screen.getAllByTestId("drive-files-widget-download")[0]);
    });
    await waitFor(() => expect(anchorClick).toHaveBeenCalledTimes(1));
    expect(source.readFileContent).toHaveBeenCalledWith(expect.objectContaining({ reference: "drive/813" }), "attachment");
    fireEvent.click(screen.getAllByTestId("drive-files-widget-show-in-drive")[0]);
    // show in the drive opens its own link, never the preview's tab
    expect(openSpy).toHaveBeenCalledTimes(1);
    expect(openSpy.mock.calls[0][0]).toBe("/drive?node=drive/813");
    expect(openCanvas).not.toHaveBeenCalled();
    expect(source.readFileContent).not.toHaveBeenCalledWith(expect.anything(), "inline");
  });
});
