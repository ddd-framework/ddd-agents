// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useMemo } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { AgentsProvider } from "../provider/AgentsProvider";
import type { AgentsSplitViewProps } from "../provider/components/types";
import { type CanvasPrimaryIconAction, useCanvasActions, useCanvasCaption } from "../renderer/canvas/canvas-head-context";
import { useCanvasLabel } from "../renderer/canvas/canvas-label-context";
import { registerCanvasKind, unregisterCanvasKind } from "../renderer/canvas/canvas-kinds";
import { type CanvasState, messageAnchor } from "../renderer/canvas/canvas-state";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../renderer/ConversationWidgetCallbacksContext";
import { ConversationView, type ConversationViewProps } from "./ConversationView";
import { closeAgentPhoneLayers } from "./phone/phone-layers";
import { installPhoneLayout } from "./phone/phone.spec-helper";

/**
 * The canvas on a phone (`AgentsEnvironment.phoneLayout`): the whole screen, its own top row (back to the chat, the
 * title cut in the middle with the caption, the body's icon button, "…" for the actions past two), the actions at the
 * thumb, no composer.
 */

const PHONE_CANVAS_ID = "examplePhoneFile";
const download = vi.fn();
const showInFiles = vi.fn();
const share = vi.fn();
const search = vi.fn();

const SEARCH_ICON_ACTION: CanvasPrimaryIconAction = {
  icon: <svg data-testid="example-search-glyph" />,
  label: "Search",
  onClick: search,
  testId: "example-canvas-search",
};

/** The icon button the body reports; a module constant per test, so the object stays the same across renders. */
let primaryIconActionOfTheBody: CanvasPrimaryIconAction | null = null;

const PhoneFileBody = () => {
  useCanvasLabel("winter-camp-kurzpraesentation.pptx");
  useCanvasCaption("PowerPoint · 2.4 MB");
  const actions = useMemo(
    () => [
      { id: "download", label: "Download", onSelect: download },
      { id: "show", label: "Show in files", onSelect: showInFiles },
      { id: "share", label: "Share", onSelect: share },
    ],
    [],
  );
  useCanvasActions(actions, { primaryIconAction: primaryIconActionOfTheBody });
  return <p>no preview</p>;
};

const openCanvas: CanvasState = {
  canvasId: PHONE_CANVAS_ID,
  instanceId: `${PHONE_CANVAS_ID}:message:7`,
  anchor: messageAnchor(7),
  origin: "widgetClick",
  mountGeneration: 1,
};

const conversationProps = {
  messages: [],
  aiThinking: false,
  error: null,
  onSuggestionClick: () => {},
  onSendMessage: () => {},
  enableCanvasToggle: true,
} as unknown as ConversationViewProps;

let undoPhoneLayout: () => void;
beforeEach(() => {
  undoPhoneLayout = installPhoneLayout();
  registerCanvasKind({
    canvasId: PHONE_CANVAS_ID,
    behaviour: { lifetime: "turn", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: PhoneFileBody,
  });
});
afterEach(() => {
  cleanup();
  primaryIconActionOfTheBody = null;
  search.mockClear();
  vi.useRealTimers();
  closeAgentPhoneLayers();
  unregisterCanvasKind(PHONE_CANVAS_ID);
  undoPhoneLayout();
});

const renderPhoneCanvas = async () => {
  vi.useFakeTimers();
  const closeCanvas = vi.fn();
  // The host's SplitView renders both panes side by side here: the test reads the chat and the canvas in one DOM.
  const BothPanesSplitView = (props: AgentsSplitViewProps) => (
    <div>
      <div data-testid="main-pane">{props.main.content}</div>
      <div data-testid="side-pane">{props.side.content}</div>
    </div>
  );
  render(
    <AgentsProvider environment={{ components: { SplitView: BothPanesSplitView } }}>
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, canvas: openCanvas, closeCanvas, hostHasCanvasSurface: true }}>
        <ConversationView {...conversationProps} />
      </ConversationWidgetContext.Provider>
    </AgentsProvider>,
  );
  await act(async () => {
    vi.advanceTimersByTime(400);
  });
  return { closeCanvas };
};

describe("the canvas on a phone", () => {
  test("is a whole-screen dialog with back, the title, the caption, two actions and the rest under …", async () => {
    const { closeCanvas } = await renderPhoneCanvas();
    const canvasPane = screen.getByTestId("chat-canvas-pane");
    expect(canvasPane.getAttribute("role")).toBe("dialog");
    expect(canvasPane.getAttribute("aria-modal")).toBe("true");
    expect(canvasPane.hasAttribute("data-agents-phone-canvas")).toBe(true);
    expect(screen.getByRole("dialog", { name: "winter-camp-kurzpraesentation.pptx" })).toBe(canvasPane);
    expect(screen.getByText("PowerPoint · 2.4 MB")).toBeTruthy();
    // the package's "Close canvas" button gives way to the back control
    expect(screen.queryByRole("button", { name: /Close canvas/ })).toBeNull();
    // no agent input on the canvas
    expect(canvasPane.querySelector('[data-testid="chat-input-textarea"]')).toBeNull();
    // a body that reports no icon button gets none
    expect(canvasPane.querySelector("[data-canvas-primary-icon-action]")).toBeNull();
    const actionBar = screen.getByTestId("agent-canvas-actions");
    expect(Array.from(actionBar.querySelectorAll("button")).map((button) => button.textContent)).toEqual(["Download", "Show in files"]);
    fireEvent.click(screen.getByRole("button", { name: "Download" }));
    expect(download).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getByTestId("agent-canvas-more"));
    fireEvent.click(screen.getByTestId("agent-canvas-more-share"));
    expect(share).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getByTestId("agent-canvas-back"));
    expect(closeCanvas).toHaveBeenCalledWith(true);
  });

  test("Escape closes the canvas; the chat under it keeps the phone layout", async () => {
    const { closeCanvas } = await renderPhoneCanvas();
    fireEvent.keyDown(screen.getByTestId("chat-canvas-pane"), { key: "Escape" });
    expect(closeCanvas).toHaveBeenCalledWith(true);
    const chatRoot = screen.getByTestId("main-pane").querySelector("[data-agents-phone-layout]");
    expect(chatRoot).not.toBeNull();
  });

  test("the body's icon button sits beside …, as large as it, named by its label", async () => {
    primaryIconActionOfTheBody = SEARCH_ICON_ACTION;
    await renderPhoneCanvas();
    const iconButton = screen.getByTestId("example-canvas-search");
    const moreButton = screen.getByTestId("agent-canvas-more");
    expect(screen.getByRole("button", { name: "Search" })).toBe(iconButton);
    expect(iconButton.getAttribute("title")).toBe("Search");
    expect(iconButton.hasAttribute("data-canvas-primary-icon-action")).toBe(true);
    // the same round control as "…", right before it in the top row
    expect(iconButton.className).toBe(moreButton.className);
    expect(iconButton.nextElementSibling).toBe(moreButton);
    // the glyph is decoration: the label names the button
    const glyph = screen.getByTestId("example-search-glyph");
    expect(iconButton.contains(glyph)).toBe(true);
    expect(glyph.closest("[aria-hidden]")).not.toBeNull();
    // not an action of the bar at the thumb, nor a row of the "…" sheet
    expect(screen.getByTestId("agent-canvas-actions").contains(iconButton)).toBe(false);
    fireEvent.click(iconButton);
    expect(search).toHaveBeenCalledTimes(1);
  });

  test("a disabled icon button does not call its action", async () => {
    primaryIconActionOfTheBody = { ...SEARCH_ICON_ACTION, isDisabled: true };
    await renderPhoneCanvas();
    const iconButton = screen.getByTestId("example-canvas-search") as HTMLButtonElement;
    expect(iconButton.disabled).toBe(true);
    fireEvent.click(iconButton);
    expect(search).not.toHaveBeenCalled();
  });

  test("a wide window shows no icon button: the body draws its own tools there", async () => {
    undoPhoneLayout();
    undoPhoneLayout = installPhoneLayout({ isPhoneWidth: false });
    primaryIconActionOfTheBody = SEARCH_ICON_ACTION;
    await renderPhoneCanvas();
    expect(screen.queryByTestId("example-canvas-search")).toBeNull();
    expect(screen.getByTestId("chat-canvas-pane").querySelector("[data-canvas-primary-icon-action]")).toBeNull();
  });

  test("a wide window keeps the side canvas with its close button", async () => {
    undoPhoneLayout();
    undoPhoneLayout = installPhoneLayout({ isPhoneWidth: false });
    await renderPhoneCanvas();
    expect(screen.getByTestId("chat-canvas-pane").hasAttribute("data-agents-phone-canvas")).toBe(false);
    expect(screen.getByRole("button", { name: /Close canvas/ })).toBeTruthy();
    expect(screen.getByTestId("main-pane").querySelector("[data-agents-phone-layout]")).toBeNull();
  });
});
