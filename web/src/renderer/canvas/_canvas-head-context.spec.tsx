// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, describe, expect, test, vi } from "vitest";
import {
  type CanvasAction,
  type CanvasActionsOptions,
  CanvasHeadContext,
  type CanvasHeadReport,
  type CanvasPrimaryIconAction,
  useCanvasActions,
} from "./canvas-head-context";

/** `useCanvasActions` reports the actions and the icon button beside "…" to the pane's `CanvasHeadReport`. */

const ACTIONS: readonly CanvasAction[] = [{ id: "upload", label: "Upload", onSelect: () => {} }];
const SEARCH_ICON_ACTION: CanvasPrimaryIconAction = {
  icon: <svg />,
  label: "Search",
  onSelect: () => {},
  testId: "example-canvas-search",
};

const ReportingBody = (props: { options?: CanvasActionsOptions }) => {
  const { options } = props;
  useCanvasActions(ACTIONS, options);
  return null;
};

afterEach(() => {
  cleanup();
});

describe("useCanvasActions › primaryIconAction", () => {
  test("reports the icon button and takes it back when the body unmounts", () => {
    const report = { setCaption: vi.fn(), setActions: vi.fn(), setPrimaryIconAction: vi.fn() } satisfies CanvasHeadReport;
    const { unmount } = render(
      <CanvasHeadContext.Provider value={report}>
        <ReportingBody options={{ primaryIconAction: SEARCH_ICON_ACTION }} />
      </CanvasHeadContext.Provider>,
    );
    expect(report.setActions).toHaveBeenLastCalledWith(ACTIONS);
    expect(report.setPrimaryIconAction).toHaveBeenLastCalledWith(SEARCH_ICON_ACTION);
    unmount();
    expect(report.setPrimaryIconAction).toHaveBeenLastCalledWith(null);
    expect(report.setActions).toHaveBeenLastCalledWith([]);
  });

  test("without options it reports no icon button", () => {
    const report = { setCaption: vi.fn(), setActions: vi.fn(), setPrimaryIconAction: vi.fn() } satisfies CanvasHeadReport;
    render(
      <CanvasHeadContext.Provider value={report}>
        <ReportingBody />
      </CanvasHeadContext.Provider>,
    );
    expect(report.setPrimaryIconAction).toHaveBeenCalledTimes(1);
    expect(report.setPrimaryIconAction).toHaveBeenLastCalledWith(null);
  });

  test("a host's report without setPrimaryIconAction still receives the actions", () => {
    const report: CanvasHeadReport = { setCaption: vi.fn(), setActions: vi.fn() };
    render(
      <CanvasHeadContext.Provider value={report}>
        <ReportingBody options={{ primaryIconAction: SEARCH_ICON_ACTION }} />
      </CanvasHeadContext.Provider>,
    );
    expect(report.setActions).toHaveBeenLastCalledWith(ACTIONS);
  });

  test("outside a canvas pane it does nothing", () => {
    expect(() => render(<ReportingBody options={{ primaryIconAction: SEARCH_ICON_ACTION }} />)).not.toThrow();
  });
});
