// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AgentWindowSidePanel } from "./AgentWindowSidePanel";

afterEach(cleanup);

describe("AgentWindowSidePanel", () => {
  it("is a column with the host's title, a search field that takes the focus and a close button", () => {
    const onQueryChange = vi.fn();
    const onClose = vi.fn();
    render(
      <AgentWindowSidePanel title="Conversations" search={{ query: "", onQueryChange, placeholder: "Search conversations" }} closeLabel="Close" onClose={onClose} coversChat={false}>
        <p>results</p>
      </AgentWindowSidePanel>,
    );
    expect(screen.getByRole("region", { name: "Conversations" })).toBeTruthy();
    expect(screen.queryByTestId("agent-window-side-panel-scrim")).toBeNull();
    const field = screen.getByRole("searchbox", { name: "Search conversations" });
    expect(document.activeElement).toBe(field);
    fireEvent.change(field, { target: { value: "invoice" } });
    expect(onQueryChange).toHaveBeenCalledWith("invoice");
    fireEvent.click(screen.getByRole("button", { name: "Close" }));
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it("covers the chat as a drawer whose scrim closes it, with the host's icons", () => {
    const onClose = vi.fn();
    render(
      <AgentWindowSidePanel
        title="Search"
        search={{ query: "", onQueryChange: () => undefined, placeholder: "Search" }}
        closeLabel="Close"
        onClose={onClose}
        coversChat
        closeIcon={<span data-testid="host-close" />}
        searchIcon={<span data-testid="host-search" />}
      >
        <p>results</p>
      </AgentWindowSidePanel>,
    );
    expect(screen.getByTestId("host-close")).toBeTruthy();
    expect(screen.getByTestId("host-search")).toBeTruthy();
    fireEvent.click(screen.getByTestId("agent-window-side-panel-scrim"));
    expect(onClose).toHaveBeenCalledTimes(1);
  });
});
