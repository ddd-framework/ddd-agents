// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { installMarkingTexts } from "../parts/chat-parts.spec-helper";
import { TraceViewModeMenu } from "./TraceViewModeMenu";

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

describe("TraceViewModeMenu", () => {
  it("is not rendered with one mode or none", () => {
    const { container } = render(<TraceViewModeMenu viewMode="summary" onViewModeChange={() => undefined} viewModes={["summary"]} />);
    expect(container.innerHTML).toBe("");
  });

  it("names the shown mode, offers the allowed modes as a menu and changes the mode", () => {
    const onViewModeChange = vi.fn();
    render(<TraceViewModeMenu viewMode="verbose" onViewModeChange={onViewModeChange} viewModes={["summary", "normal"]} icon={<span data-testid="host-icon" />} />);
    const button = screen.getByTestId("trace-view-mode-menu");
    // a mode the reader lost falls back to the most detailed allowed one
    expect(button.getAttribute("aria-label")).toBe("[t] Detail of the steps: [t] Normal");
    expect(screen.getByTestId("host-icon")).toBeTruthy();
    fireEvent.click(button);
    const items = screen.getAllByRole("menuitemradio");
    expect(items.map((item) => item.textContent)).toEqual(["[t] Short", "[t] Normal"]);
    expect(items[1].getAttribute("aria-checked")).toBe("true");
    fireEvent.click(items[0]);
    expect(onViewModeChange).toHaveBeenCalledWith("summary");
    expect(screen.queryByRole("menu")).toBeNull();
  });
});
