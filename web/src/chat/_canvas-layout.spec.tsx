// @vitest-environment jsdom
import { act, cleanup, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, describe, expect, test, vi } from "vitest";
import { AgentsProvider } from "../provider/AgentsProvider";
import type { AgentsSplitViewProps } from "../provider/components/types";
import type { AgentsEnvironment } from "../provider/environment";
import { CANVAS_BOXED_INSET_PX, CHAT_COLUMN_MIN_WIDTH_PX } from "../renderer/canvas/canvas-behaviours";
import { CanvasLabelContext, useCanvasLabel } from "../renderer/canvas/canvas-label-context";
import { registerCanvasKind, unregisterCanvasKind } from "../renderer/canvas/canvas-kinds";
import { type CanvasState, messageAnchor } from "../renderer/canvas/canvas-state";
import {
  type ConversationWidgetCallbacks,
  ConversationWidgetContext,
  defaultConversationWidgetCallbacks,
} from "../renderer/ConversationWidgetCallbacksContext";
import { CanvasPane } from "./CanvasPane/CanvasPane";
import { canvasWidthLimits } from "./CanvasResizeHandle/use-canvas-resize";
import { resolveCanvasLayout } from "./canvas-layout";
import { ConversationView, type ConversationViewProps } from "./ConversationView";

/**
 * `AgentsEnvironment.canvasLayout`: a host that frames the canvas itself (its own card, tabs and close control) turns
 * the package's canvas chrome off and sets its own chat minimum; without the setting everything stays as before.
 * `useCanvasLabel`: a canvas body names itself, the chat hands the name to the SplitView as `sideLabel`.
 */

const FILE_CANVAS_ID = "exampleLayoutFile";
const LIST_CANVAS_ID = "exampleLayoutList";

const FileBody = () => {
  useCanvasLabel("Angebot 2026.pdf");
  return <p>file body</p>;
};
const ListBody = () => <p>list body</p>;

const openCanvas = (canvasId: string): CanvasState => ({
  canvasId,
  instanceId: `${canvasId}:message:7`,
  anchor: messageAnchor(7),
  origin: "widgetClick",
  mountGeneration: 1,
});

const renderWithCanvas = (node: React.ReactNode, environment: AgentsEnvironment, callbacks: Partial<ConversationWidgetCallbacks>) =>
  render(
    <AgentsProvider environment={environment}>
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, ...callbacks }}>
        {node}
      </ConversationWidgetContext.Provider>
    </AgentsProvider>,
  );

const registerExampleCanvases = () => {
  registerCanvasKind({
    canvasId: FILE_CANVAS_ID,
    behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false, titleBesideCloseButton: true },
    body: FileBody,
  });
  registerCanvasKind({
    canvasId: LIST_CANVAS_ID,
    behaviour: { lifetime: "turn", layout: "canvasFillsScreen", narrowViewport: "overlay", fullBleed: false },
    body: ListBody,
  });
};

afterEach(() => {
  cleanup();
  vi.useRealTimers();
  unregisterCanvasKind(FILE_CANVAS_ID);
  unregisterCanvasKind(LIST_CANVAS_ID);
});

describe("resolveCanvasLayout", () => {
  test("without a host setting every member keeps the package's chrome", () => {
    expect(resolveCanvasLayout(undefined)).toEqual({
      showsCloseButton: true,
      showsDividerToggle: true,
      showsNarrowReopenControl: true,
      showsResizeHandle: true,
      chatColumnMinWidthPx: CHAT_COLUMN_MIN_WIDTH_PX,
      boxedInsetPx: CANVAS_BOXED_INSET_PX,
      paneSurface: "card",
    });
  });

  test("a host's values win; negative sizes count as zero", () => {
    expect(
      resolveCanvasLayout({ showsCloseButton: false, chatColumnMinWidthPx: 440, boxedInsetPx: -4, paneSurface: "none" }),
    ).toMatchObject({ showsCloseButton: false, showsDividerToggle: true, chatColumnMinWidthPx: 440, boxedInsetPx: 0, paneSurface: "none" });
  });
});

describe("canvasWidthLimits", () => {
  test("the host's chat minimum lowers the widest pull; the package's minimum stays the default", () => {
    expect(canvasWidthLimits(1400, 0)).toEqual({ min: 420, max: 1400 - CHAT_COLUMN_MIN_WIDTH_PX });
    expect(canvasWidthLimits(1400, 12, 440)).toEqual({ min: 444, max: 960 });
  });
});

describe("CanvasPane under canvasLayout", () => {
  const renderPane = async (canvasId: string, environment: AgentsEnvironment) => {
    vi.useFakeTimers();
    const closeCanvas = vi.fn();
    const view = renderWithCanvas(<CanvasPane messages={[]} boxed />, environment, { canvas: openCanvas(canvasId), closeCanvas });
    await act(async () => {
      vi.advanceTimersByTime(400);
    });
    return { ...view, closeCanvas };
  };

  test("by default the pane shows its own close button and the boxed surface", async () => {
    registerExampleCanvases();
    const { container } = await renderPane(LIST_CANVAS_ID, {});
    expect(screen.getByRole("button", { name: /Close canvas/ })).toBeTruthy();
    expect(container.querySelector('[data-testid="chat-canvas-pane"]')?.className).toMatch(/rootBoxed/);
  });

  test("showsCloseButton false: no button, and a canvas without a title slot has no head row at all", async () => {
    registerExampleCanvases();
    const { container } = await renderPane(LIST_CANVAS_ID, { canvasLayout: { showsCloseButton: false } });
    expect(screen.queryByRole("button", { name: /Close canvas/ })).toBeNull();
    expect(container.querySelector('[class*="closeButtonRow"]')).toBeNull();
    expect(screen.getByText("list body")).toBeTruthy();
  });

  test("showsCloseButton false keeps the title slot of a canvas that portals its head there", async () => {
    registerExampleCanvases();
    const { container } = await renderPane(FILE_CANVAS_ID, { canvasLayout: { showsCloseButton: false } });
    expect(screen.queryByRole("button", { name: /Close canvas/ })).toBeNull();
    expect(container.querySelector('[class*="titleSlot"]')).not.toBeNull();
  });

  test("paneSurface none: the host's card draws the surface, the pane adds none", async () => {
    registerExampleCanvases();
    const { container } = await renderPane(LIST_CANVAS_ID, { canvasLayout: { paneSurface: "none" } });
    const paneClass = container.querySelector('[data-testid="chat-canvas-pane"]')?.className ?? "";
    expect(paneClass).toMatch(/rootSurfaceByHost/);
    expect(paneClass).not.toMatch(/rootBoxed/);
  });
});

describe("useCanvasLabel", () => {
  test("reports the body's name while it is mounted and takes it back on unmount", () => {
    const reported: (string | null)[] = [];
    const Harness = () => {
      const [isShown, setIsShown] = useState(true);
      return (
        <CanvasLabelContext.Provider value={(label) => reported.push(label)}>
          {isShown ? <FileBody /> : null}
          <button type="button" onClick={() => setIsShown(false)}>
            hide
          </button>
        </CanvasLabelContext.Provider>
      );
    };
    render(<Harness />);
    expect(reported).toEqual(["Angebot 2026.pdf"]);
    act(() => screen.getByRole("button", { name: "hide" }).click());
    expect(reported).toEqual(["Angebot 2026.pdf", null]);
  });

  test("outside a canvas pane it does nothing", () => {
    expect(() => render(<FileBody />)).not.toThrow();
  });
});

describe("ConversationView under canvasLayout", () => {
  const conversationProps = {
    messages: [],
    aiThinking: false,
    error: null,
    onSuggestionClick: () => {},
    onSendMessage: () => {},
    enableCanvasToggle: true,
    boxCanvasBelowTopBar: true,
  } as unknown as ConversationViewProps;

  const renderView = async (environment: AgentsEnvironment, canvasId: string) => {
    vi.useFakeTimers();
    const splitViewProps: AgentsSplitViewProps[] = [];
    // The host's SplitView: records what the chat hands it and renders the side pane only (no chat body in a test DOM).
    const RecordingSplitView = (props: AgentsSplitViewProps) => {
      splitViewProps.push(props);
      return <div data-testid="recording-split-view">{props.side.content}</div>;
    };
    const { container } = renderWithCanvas(
      <ConversationView {...conversationProps} />,
      { ...environment, components: { SplitView: RecordingSplitView } },
      { canvas: openCanvas(canvasId), hostHasCanvasSurface: true },
    );
    await act(async () => {
      vi.advanceTimersByTime(400);
    });
    return { container, lastProps: () => splitViewProps[splitViewProps.length - 1] };
  };

  test("by default the divider toggle is offered and the default split is the canvas's own percentage", async () => {
    registerExampleCanvases();
    const { container, lastProps } = await renderView({}, LIST_CANVAS_ID);
    expect(lastProps()?.sideToggle).toBeDefined();
    expect(lastProps()?.sideToggle?.sidePaneShowsClose).toBe(true);
    const rootStyle = (container.firstElementChild as HTMLElement).style;
    expect(rootStyle.getPropertyValue("--agents-canvas-width-set")).toMatch(/^\d+%$/);
    expect(rootStyle.getPropertyValue("--agents-canvas-inset")).toBe(`${CANVAS_BOXED_INSET_PX}px`);
  });

  test("a host frame: no divider toggle, its inset, the default split capped by its chat minimum", async () => {
    registerExampleCanvases();
    const { container, lastProps } = await renderView(
      { canvasLayout: { showsDividerToggle: false, chatColumnMinWidthPx: 440, boxedInsetPx: 12, paneSurface: "none" } },
      LIST_CANVAS_ID,
    );
    expect(lastProps()?.sideToggle).toBeUndefined();
    const rootStyle = (container.firstElementChild as HTMLElement).style;
    expect(rootStyle.getPropertyValue("--agents-canvas-width-set")).toMatch(/^min\(\d+%, calc\(100% - 440px\)\)$/);
    expect(rootStyle.getPropertyValue("--agents-canvas-inset")).toBe("12px");
  });

  test("a split canvas gets the package's resize handle unless the host switches it off (its own handle)", async () => {
    registerExampleCanvases();
    const { lastProps } = await renderView({}, FILE_CANVAS_ID);
    expect(screen.getByRole("separator").getAttribute("aria-orientation")).toBe("vertical");
    expect(lastProps()?.sideToggle).toBeUndefined();
    cleanup();
    const withoutHandle = await renderView({ canvasLayout: { showsResizeHandle: false } }, FILE_CANVAS_ID);
    expect(screen.queryByRole("separator")).toBeNull();
    // without the handle the divider toggle is back
    expect(withoutHandle.lastProps()?.sideToggle).toBeDefined();
  });

  test("the body's name reaches the SplitView as sideLabel", async () => {
    registerExampleCanvases();
    const { lastProps } = await renderView({ canvasLayout: { showsCloseButton: false } }, FILE_CANVAS_ID);
    expect(lastProps()?.sideLabel).toBe("Angebot 2026.pdf");
  });
});
