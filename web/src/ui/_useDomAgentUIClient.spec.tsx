import { renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

import { runClientToolRequestForDevelopment } from "./realtime-arrival";
import { type DomAgentUIClientOptions, useDomAgentUIClient } from "./useDomAgentUIClient";

/**
 * `useDomAgentUIClient`: the client built from the DOM blocks answers the requests with the application's router, its
 * route, its main menu, its window modes and its texts.
 */

const renderPage = (): void => {
  document.body.innerHTML = `
    <nav id="menu">
      <a href="/orders" data-nav-key="orders" data-agent-anchor="orders" data-agent-filters="status,customerId">Orders</a>
      <a href="/settings" data-nav-key="settings" data-agent-anchor="settings">Settings</a>
    </nav>
    <main><h1>Start</h1><p>Welcome back.</p></main>
  `;
};

/** An application: a route it keeps itself, a router that writes the URL, a window with three modes. */
const createApplication = () => {
  let route = "/";
  let windowMode = "full";
  const navigate = vi.fn((href: string) => {
    window.history.pushState(null, "", href);
    route = href.split("?")[0];
  });
  const applyMode = vi.fn((mode: string) => {
    windowMode = mode;
  });
  const options: DomAgentUIClientOptions = {
    navigate,
    currentRoute: () => route,
    findMainMenu: () => document.getElementById("menu"),
    window: { modes: ["full", "compact", "aside"], getMode: () => windowMode, applyMode },
    texts: { announceMark: labels => `Marked: ${labels.join(", ")}`, describeAgentWindow: () => `the window is ${windowMode}` },
    filters: { orders: [{ key: "status", values: ["OPEN", "DONE"] }] },
    isVisible: () => true,
    settle: async () => undefined,
  };
  return { options, navigate, applyMode, currentWindowMode: () => windowMode };
};

describe("useDomAgentUIClient", () => {
  beforeEach(() => {
    // jsdom lays nothing out: every element counts as rendered unless a test says otherwise
    vi.spyOn(Element.prototype, "getClientRects").mockImplementation(function (this: Element) {
      return (this.closest(".not-laid-out") ? [] : [{}]) as unknown as DOMRectList;
    });
  });

  afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = "";
    window.history.pushState(null, "", "/");
  });

  it("lists the marked screens with the declared filter values and opens one through navigate, the window stepping aside", async () => {
    renderPage();
    const application = createApplication();
    const { result } = renderHook(() => useDomAgentUIClient(application.options));
    const uiClient = result.current;

    const list = await runClientToolRequestForDevelopment(uiClient, "LIST_TARGETS", { searchText: "orders" });
    expect(list.outcome).toBe("OK");
    expect(list.text).toContain("orders");
    expect(list.text).toContain("OPEN");

    const opened = await runClientToolRequestForDevelopment(uiClient, "OPEN_TARGET", { target: "orders", filters: ["status=OPEN"] });
    expect(opened.outcome).toBe("OK");
    expect(application.navigate).toHaveBeenCalledWith("/orders?status=OPEN");
    expect(application.applyMode).toHaveBeenCalledWith("aside");
    expect(opened.details.route).toBe("/orders?status=OPEN");

    // a value the filter does not take is left out and named
    const notSet = await runClientToolRequestForDevelopment(uiClient, "OPEN_TARGET", { target: "orders", filters: ["status=LOST"] });
    expect(notSet.details.filtersNotSet).toContain("LOST");
  });

  it("sets and refuses window modes, and reports the mode and route in the UI state", async () => {
    renderPage();
    const application = createApplication();
    const { result } = renderHook(() => useDomAgentUIClient(application.options));

    const compact = await runClientToolRequestForDevelopment(result.current, "SET_WINDOW_MODE", { mode: "compact" });
    expect(compact.outcome).toBe("OK");
    expect(application.applyMode).toHaveBeenLastCalledWith("compact");
    expect((await runClientToolRequestForDevelopment(result.current, "SET_WINDOW_MODE", { mode: "floating" })).outcome).toBe("UNKNOWN_MODE");

    const uiState = result.current.readUIState();
    expect(uiState).toMatchObject({ routePath: "/", agentWindow: "compact", visible: true });
  });

  it("reads the screen with the window line and the filters, and sets filters of the open screen in the URL", async () => {
    renderPage();
    const application = createApplication();
    const { result } = renderHook(() => useDomAgentUIClient(application.options));
    await runClientToolRequestForDevelopment(result.current, "OPEN_TARGET", { target: "orders" });

    const screen = await runClientToolRequestForDevelopment(result.current, "READ_SCREEN");
    expect(screen.outcome).toBe("OK");
    // jsdom lays nothing out: the page's own lines (heading, route, window line, filters) are what can be read here
    expect(screen.text).toContain("# Start");
    expect(screen.text).toContain("Route: /orders");
    expect(screen.text).toContain("Agent window: the window is aside");
    expect(screen.text).toContain("Filters (actOnScreen, action setFilters): customerId · status");

    const filtered = await runClientToolRequestForDevelopment(result.current, "ACT_ON_SCREEN", { action: "setFilters", filters: ["customerId=7"] });
    expect(filtered.outcome).toBe("OK");
    expect(application.navigate).toHaveBeenLastCalledWith("/orders?customerId=7");
    expect(window.location.search).toBe("?customerId=7");
  });

  it("follows the newest options of a later render", async () => {
    renderPage();
    const application = createApplication();
    const laterNavigate = vi.fn((href: string) => application.options.navigate(href));
    const { result, rerender } = renderHook(options => useDomAgentUIClient(options), { initialProps: application.options });
    const firstClient = result.current;
    rerender({ ...application.options, navigate: laterNavigate });

    expect(result.current).toBe(firstClient);
    await runClientToolRequestForDevelopment(result.current, "OPEN_TARGET", { target: "settings" });
    expect(laterNavigate).toHaveBeenCalledWith("/settings");
  });

  it("refuses to leave the screen while a modal dialog is open", async () => {
    renderPage();
    document.body.insertAdjacentHTML("beforeend", '<div role="dialog" aria-modal="true">Edit</div>');
    const application = createApplication();
    const { result } = renderHook(() => useDomAgentUIClient(application.options));

    const refused = await runClientToolRequestForDevelopment(result.current, "OPEN_TARGET", { target: "settings" });
    expect(refused.outcome).toBe("DIALOG_OPEN");
    expect(application.navigate).not.toHaveBeenCalled();
  });

  it("titles the screen with the first shown h1, never with a hidden notice's, else with the document title", async () => {
    document.title = "Portal";
    document.body.innerHTML = `
      <nav id="menu"><a href="/orders" data-nav-key="orders" data-agent-anchor="orders">Orders</a></nav>
      <div class="not-laid-out"><h1>You have an ad blocker enabled!</h1></div>
      <div hidden><h1>Hidden notice</h1></div>
      <div aria-hidden="true"><h1>Decorative heading</h1></div>
      <div data-agent-skip><h1>Never read</h1></div>
      <h1>Keywords</h1>
    `;
    const application = createApplication();
    const { result } = renderHook(() => useDomAgentUIClient(application.options));

    const shown = await runClientToolRequestForDevelopment(result.current, "READ_SCREEN");
    expect(shown.text).toContain("# Keywords");
    for (const hiddenTitle of ["ad blocker", "Hidden notice", "Decorative heading", "Never read", "# Portal"]) {
      expect(shown.text).not.toContain(hiddenTitle);
    }

    document.body.innerHTML = `
      <nav id="menu"><a href="/orders" data-nav-key="orders" data-agent-anchor="orders">Orders</a></nav>
      <div class="not-laid-out"><h1>You have an ad blocker enabled!</h1></div>
    `;
    const onlyHidden = await runClientToolRequestForDevelopment(result.current, "READ_SCREEN");
    expect(onlyHidden.text).toContain("# Portal");
    expect(onlyHidden.text).not.toContain("ad blocker");
  });
});
