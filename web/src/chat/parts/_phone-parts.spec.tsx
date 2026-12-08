// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { closeAgentPhoneLayers } from "../phone/phone-layers";
import { installPhoneLayout, waitForSheetMotion } from "../phone/phone.spec-helper";
import type { AgentSidePaneContent } from "./AgentSidePane";
import { AgentSidePaneSheet } from "./AgentSidePaneSheet";
import { AgentWindowSidePanel } from "./AgentWindowSidePanel";
import { ComposerAttachButton } from "./ComposerAttachmentControls";

let undoPhoneLayout: () => void;
beforeEach(() => {
  undoPhoneLayout = installPhoneLayout();
});
afterEach(() => {
  cleanup();
  closeAgentPhoneLayers();
  undoPhoneLayout();
});

const emptyContent: AgentSidePaneContent = {
  changesByTurn: [],
  changeCount: 0,
  changedRecords: [],
  changedRecordCount: 0,
  tasks: [],
  runningTaskCount: 0,
  plan: null,
};

describe("ComposerAttachButton on a phone", () => {
  it("opens a sheet with the device upload and the host's entries; a row closes it and does its job", async () => {
    const onFiles = vi.fn();
    const openDrivePicker = vi.fn();
    render(<ComposerAttachButton onFiles={onFiles} items={[{ id: "files", label: "Choose from files", onSelect: openDrivePicker }]} />);
    const trigger = screen.getByTestId("agent-composer-attach");
    expect(trigger.getAttribute("aria-haspopup")).toBe("dialog");
    fireEvent.click(trigger);
    expect(trigger.getAttribute("aria-expanded")).toBe("true");
    expect(screen.getByTestId("agent-sheet").getAttribute("data-sheet")).toBe("attach");
    expect(screen.queryByTestId("agent-composer-attach-menu")).toBeNull();
    const input = screen.getByTestId("agent-composer-attach-input") as HTMLInputElement;
    const pick = vi.spyOn(input, "click");
    fireEvent.click(screen.getByTestId("agent-attach-sheet-device"));
    expect(pick).toHaveBeenCalled();
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    fireEvent.click(trigger);
    fireEvent.click(screen.getByTestId("agent-attach-sheet-files"));
    expect(openDrivePicker).toHaveBeenCalledTimes(1);
  });

  it("keeps the small menu on a wide window", () => {
    undoPhoneLayout();
    undoPhoneLayout = installPhoneLayout({ isPhoneWidth: false });
    render(<ComposerAttachButton onFiles={() => undefined} items={[{ id: "files", label: "Choose from files", onSelect: () => undefined }]} />);
    fireEvent.click(screen.getByTestId("agent-composer-attach"));
    expect(screen.getByTestId("agent-composer-attach-menu")).toBeTruthy();
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
  });
});

describe("AgentWindowSidePanel on a phone", () => {
  it("is a whole-height sheet; the search puts the focus into its field", () => {
    const onClose = vi.fn();
    render(
      <AgentWindowSidePanel
        title="Search in this chat"
        kind="search"
        search={{ query: "", onQueryChange: () => undefined, placeholder: "Search" }}
        closeLabel="Close"
        onClose={onClose}
        coversChat
      >
        <p>hits</p>
      </AgentWindowSidePanel>,
    );
    const sheet = screen.getByTestId("agent-sheet");
    expect(sheet.getAttribute("data-sheet")).toBe("search");
    expect(document.activeElement).toBe(screen.getByRole("searchbox", { name: "Search" }));
    expect(screen.queryByTestId("agent-window-side-panel-scrim")).toBeNull();
    fireEvent.click(screen.getByTestId("agent-sheet-close"));
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it("the history puts the focus on the title and carries the host's foot", () => {
    render(
      <AgentWindowSidePanel
        title="History"
        search={{ query: "", onQueryChange: () => undefined, placeholder: "Search conversations" }}
        closeLabel="Close"
        onClose={() => undefined}
        coversChat
        foot={<button type="button">New chat</button>}
      >
        <p>rows</p>
      </AgentWindowSidePanel>,
    );
    expect(screen.getByTestId("agent-sheet").getAttribute("data-sheet")).toBe("history");
    expect(document.activeElement?.textContent).toBe("History");
    expect(screen.getByRole("button", { name: "New chat" })).toBeTruthy();
  });
});

describe("AgentSidePaneSheet", () => {
  it("opens the side pane's tabs as a sheet the host controls; a tab change keeps it open; the view tab has its own X", async () => {
    const closeView = vi.fn();
    const Host = () => {
      const [isOpen, setOpen] = useState(false);
      const [tab, setTab] = useState<string>("view");
      return (
        <>
          <button type="button" onClick={() => setOpen(true)}>
            Details
          </button>
          <AgentSidePaneSheet<"view">
            isOpen={isOpen}
            onClose={() => setOpen(false)}
            conversationId={7}
            content={emptyContent}
            tabs={["context"]}
            tab={tab as "view"}
            onTabChange={setTab}
            canSeeAgentDebugParts
            extraTabs={[{ id: "view", label: "View", position: 0, onClose: closeView, closeTestId: "host-close-view" }]}
            renderTab={(tabId) => (tabId === "view" ? <p>the view</p> : null)}
          />
        </>
      );
    };
    render(<Host />);
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Details" }));
    const sheet = screen.getByTestId("agent-sheet");
    expect(sheet.getAttribute("data-sheet")).toBe("details");
    expect(screen.getByRole("dialog", { name: "Details" })).toBe(sheet);
    expect(screen.getByText("the view")).toBeTruthy();
    fireEvent.click(screen.getByTestId("host-close-view"));
    expect(closeView).toHaveBeenCalledTimes(1);
    fireEvent.click(screen.getByRole("tab", { name: "Context" }));
    expect(screen.getByTestId("agent-side-pane-context")).toBeTruthy();
    expect(screen.getByTestId("agent-sheet")).toBeTruthy();
    fireEvent.click(screen.getByTestId("agent-sheet-close"));
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
  });
});
