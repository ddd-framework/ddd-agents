// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { WidgetListRow } from "./WidgetListRow";

afterEach(cleanup);

/** `primaryAction`: the leading and the text as one button, named by the title, described by the meta; a note outside. */
describe("WidgetListRow with a primary action", () => {
  const renderRow = (onActivate = vi.fn(), onTrailing = vi.fn()) => {
    render(
      <WidgetListRow
        leading={<span>PDF</span>}
        title="report.pdf"
        meta="PDF · 2 KB"
        note={<span role="alert">report.pdf could not be opened.</span>}
        trailing={
          <button type="button" onClick={onTrailing}>
            Download
          </button>
        }
        primaryAction={{ onActivate, actionLabel: "Preview", testId: "row-preview" }}
        testId="row"
      />,
    );
    return { onActivate, onTrailing };
  };

  it("names the button by the verb and the title and describes it by the meta, without an aria-label", () => {
    renderRow();
    const preview = screen.getByTestId("row-preview");
    expect(preview.hasAttribute("aria-label")).toBe(false);
    expect(screen.getByRole("button", { name: "Preview report.pdf" })).toBe(preview);
    expect(preview).toHaveAccessibleDescription("PDF · 2 KB");
    expect(preview.textContent).toContain("PDF · 2 KB");
  });

  it("keeps the note's alert and the trailing actions outside the button", () => {
    const { onActivate, onTrailing } = renderRow();
    const preview = screen.getByTestId("row-preview");
    const alert = screen.getByRole("alert");
    expect(screen.getByTestId("row").contains(alert)).toBe(true);
    expect(preview.contains(alert)).toBe(false);
    const download = screen.getByRole("button", { name: "Download" });
    expect(preview.contains(download)).toBe(false);
    fireEvent.click(download);
    expect(onTrailing).toHaveBeenCalledTimes(1);
    expect(onActivate).not.toHaveBeenCalled();
  });

  it("activates on a click, Enter and Space, once each", () => {
    const { onActivate } = renderRow();
    const preview = screen.getByTestId("row-preview");
    fireEvent.click(preview);
    fireEvent.keyDown(preview, { key: "Enter" });
    fireEvent.keyDown(preview, { key: " " });
    fireEvent.keyDown(preview, { key: "Enter", repeat: true });
    expect(onActivate).toHaveBeenCalledTimes(3);
  });
});
