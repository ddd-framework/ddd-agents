// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import { useState } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AgentSheet, AgentSheetRow, shouldAgentSheetCloseAfterDrag } from "./AgentSheet";
import { closeAgentPhoneLayers } from "./phone-layers";
import { waitForSheetMotion } from "./phone.spec-helper";

afterEach(() => {
  cleanup();
  closeAgentPhoneLayers();
});

const SheetHarness = ({ onSelectRow = () => undefined, foot }: { onSelectRow?: (row: string) => void; foot?: string }) => {
  const [isOpen, setOpen] = useState(false);
  return (
    <>
      <button type="button" onClick={() => setOpen(true)}>
        Open
      </button>
      <AgentSheet isOpen={isOpen} onClose={() => setOpen(false)} title="Attach" kind="attach" foot={foot}>
        <AgentSheetRow label="Upload from device" hasArrow onSelect={() => onSelectRow("device")} testId="row-device" />
        <AgentSheetRow label="Choose from files" secondLine="Team files" onSelect={() => onSelectRow("files")} testId="row-files" />
      </AgentSheet>
    </>
  );
};

describe("AgentSheet", () => {
  it("is a modal dialog named by its title, with the grabber, the round X and the kind on its frame", async () => {
    render(<SheetHarness foot="New chat" />);
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Open" }));
    const sheet = screen.getByTestId("agent-sheet");
    expect(sheet.getAttribute("role")).toBe("dialog");
    expect(sheet.getAttribute("aria-modal")).toBe("true");
    expect(sheet.getAttribute("data-sheet")).toBe("attach");
    expect(screen.getByRole("dialog", { name: "Attach" })).toBe(sheet);
    expect(screen.getByTestId("agent-sheet-grabber")).toBeTruthy();
    expect(screen.getByTestId("agent-sheet-close").getAttribute("aria-label")).toBe("Close");
    expect(screen.getByText("New chat")).toBeTruthy();
    // the focus goes to the title on open
    expect(document.activeElement?.textContent).toBe("Attach");
  });

  it("slides up, and closes by its X, returning the focus to the opener", async () => {
    render(<SheetHarness />);
    const opener = screen.getByRole("button", { name: "Open" });
    opener.focus();
    fireEvent.click(opener);
    await act(() => waitForSheetMotion(40));
    expect(screen.getByTestId("agent-sheet").closest("[data-state]")?.getAttribute("data-state")).toBe("open");
    fireEvent.click(screen.getByTestId("agent-sheet-close"));
    expect(screen.getByTestId("agent-sheet").closest("[data-state]")?.getAttribute("data-state")).toBe("closed");
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    expect(document.activeElement).toBe(opener);
  });

  it("closes on Escape and on the veil, and Escape goes no further than the sheet", async () => {
    const onPageKeyDown = vi.fn();
    document.addEventListener("keydown", onPageKeyDown);
    render(<SheetHarness />);
    fireEvent.click(screen.getByRole("button", { name: "Open" }));
    fireEvent.keyDown(screen.getByTestId("agent-sheet"), { key: "Escape" });
    expect(onPageKeyDown).not.toHaveBeenCalled();
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Open" }));
    fireEvent.click(screen.getByTestId("agent-sheet-veil"));
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("agent-sheet")).toBeNull();
    document.removeEventListener("keydown", onPageKeyDown);
  });

  it("keeps Tab inside and moves through its rows with the arrows", () => {
    const onSelectRow = vi.fn();
    render(<SheetHarness onSelectRow={onSelectRow} />);
    fireEvent.click(screen.getByRole("button", { name: "Open" }));
    const sheet = screen.getByTestId("agent-sheet");
    fireEvent.keyDown(sheet, { key: "ArrowDown" });
    expect(document.activeElement).toBe(screen.getByTestId("row-device"));
    fireEvent.keyDown(sheet, { key: "ArrowDown" });
    expect(document.activeElement).toBe(screen.getByTestId("row-files"));
    fireEvent.keyDown(sheet, { key: "ArrowUp" });
    expect(document.activeElement).toBe(screen.getByTestId("row-device"));
    // the last control is the X; Tab from it comes back to the first row
    screen.getByTestId("agent-sheet-close").focus();
    fireEvent.keyDown(sheet, { key: "Tab" });
    expect(document.activeElement).toBe(screen.getByTestId("row-device"));
    fireEvent.keyDown(sheet, { key: "Tab", shiftKey: true });
    expect(document.activeElement).toBe(screen.getByTestId("agent-sheet-close"));
    fireEvent.click(screen.getByTestId("row-files"));
    expect(onSelectRow).toHaveBeenCalledWith("files");
    expect(screen.getByTestId("row-files").textContent).toContain("Team files");
  });

  it("closes a dragged sheet let go below 60 % of its height, and keeps one let go above", () => {
    expect(shouldAgentSheetCloseAfterDrag(0, 400)).toBe(false);
    expect(shouldAgentSheetCloseAfterDrag(150, 400)).toBe(false);
    expect(shouldAgentSheetCloseAfterDrag(161, 400)).toBe(true);
    expect(shouldAgentSheetCloseAfterDrag(100, 0)).toBe(false);
  });

  it("is the only open sheet: another one that opens closes it", async () => {
    const TwoSheets = () => {
      const [openSheet, setOpenSheet] = useState<"history" | "attach" | null>("history");
      return (
        <>
          <button type="button" onClick={() => setOpenSheet("attach")}>
            Attach
          </button>
          <AgentSheet isOpen={openSheet === "history"} onClose={() => setOpenSheet((sheet) => (sheet === "history" ? null : sheet))} title="History" kind="history" testId="history-sheet">
            <p>history</p>
          </AgentSheet>
          <AgentSheet isOpen={openSheet === "attach"} onClose={() => setOpenSheet((sheet) => (sheet === "attach" ? null : sheet))} title="Attach files" kind="attach" testId="attach-sheet">
            <p>attach</p>
          </AgentSheet>
        </>
      );
    };
    render(<TwoSheets />);
    expect(screen.getByTestId("history-sheet")).toBeTruthy();
    fireEvent.click(screen.getByRole("button", { name: "Attach" }));
    await act(() => waitForSheetMotion());
    expect(screen.queryByTestId("history-sheet")).toBeNull();
    expect(screen.getByTestId("attach-sheet")).toBeTruthy();
  });
});
