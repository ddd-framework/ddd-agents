// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { SPEC_DIFF } from "./_trace-fixtures";
import { ChangedFilesPane } from "./ChangedFilesPane";
import { FileChangesSummary } from "./FileChangesSummary";
import { FileEditBlock } from "./FileEditBlock";
import type { TraceFileChange } from "./trace-types";

afterEach(cleanup);

const EDIT: TraceFileChange = {
  id: 7,
  path: "work/build_report.py",
  mountKind: "OWN_DRIVE",
  mountName: "My files",
  changeType: "MODIFIED",
  sizeBefore: 2150,
  sizeAfter: 2253,
  sha256After: "9f2c0d1e2f3a4b5c6d7e8f900112233445566778899aabbccddeeff00112a41e",
  linesAdded: 3,
  linesRemoved: 1,
  diffState: "INLINE",
  diffPreview: SPEC_DIFF,
};

/**
 * The file edit block: the head names path, mount, lines, sizes and the short sha256; the body is the diff with old
 * and new line numbers (unified or side by side), cut at `maxLines`, with the whole diff of a stored one loaded on
 * demand; a binary file gets a preview card, the other operations a head without a diff, and a diff that is missing
 * or too large a note. The summary and the pane of changed files build on it.
 */
describe("FileEditBlock", () => {
  it("shows the head's facts and the diff with old and new line numbers", () => {
    render(<FileEditBlock fileChange={EDIT} />);
    const block = screen.getByTestId("trace-file-edit");
    expect(block.textContent).toContain("work/build_report.py");
    expect(block.textContent).toContain("My files");
    expect(block.textContent).toContain("+3");
    expect(block.textContent).toContain("−1");
    expect(block.textContent).toContain("2.1 KB → 2.2 KB");
    expect(block.textContent).toContain("9f2c…a41e");

    const diff = screen.getByTestId("trace-file-diff");
    expect(diff.getAttribute("data-diff-mode")).toBe("unified");
    const removed = diff.querySelector('[data-line-kind="removed"]');
    expect(removed?.children[0].textContent).toBe("14");
    expect(removed?.children[1].textContent).toBe("");
    const added = diff.querySelectorAll('[data-line-kind="added"]');
    expect(added).toHaveLength(3);
    expect(added[0].children[0].textContent).toBe("");
    expect(added[0].children[1].textContent).toBe("14");
  });

  it("switches to side by side, and offers no toggle in the narrow variant", () => {
    const onDiffModeChange = vi.fn();
    const { rerender } = render(<FileEditBlock fileChange={EDIT} onDiffModeChange={onDiffModeChange} />);
    fireEvent.click(screen.getByRole("radio", { name: "Side by side" }));
    expect(onDiffModeChange).toHaveBeenCalledWith("sideBySide");
    expect(screen.getByTestId("trace-file-diff").getAttribute("data-diff-mode")).toBe("sideBySide");
    // One removed line beside three added ones: two rows have an empty left side.
    expect(screen.getByTestId("trace-file-diff").querySelectorAll('[data-line-kind="empty"]')).toHaveLength(2);

    rerender(<FileEditBlock fileChange={EDIT} isNarrow defaultDiffMode="sideBySide" />);
    expect(screen.queryByRole("radio")).toBeNull();
    expect(screen.getByTestId("trace-file-diff").getAttribute("data-diff-mode")).toBe("unified");

    // a narrow head in a pane wide enough for two columns: the toggle on its own row, side by side allowed
    rerender(<FileEditBlock fileChange={EDIT} isNarrow diffModesBelowHead defaultDiffMode="sideBySide" />);
    expect(screen.getAllByRole("radio")).toHaveLength(2);
    expect(screen.getByTestId("trace-file-diff").getAttribute("data-diff-mode")).toBe("sideBySide");
  });

  it("cuts the diff at maxLines and expands it", () => {
    render(<FileEditBlock fileChange={EDIT} maxLines={3} />);
    // The hunk header and seven lines are eight rows; three are shown.
    expect(screen.getByTestId("trace-file-diff").querySelectorAll("[data-line-kind]")).toHaveLength(2);
    fireEvent.click(screen.getByRole("button", { name: "… 5 more lines" }));
    expect(screen.getByTestId("trace-file-diff").querySelectorAll("[data-line-kind]")).toHaveLength(7);
    expect(screen.queryByRole("button", { name: /more line/ })).toBeNull();
  });

  it("loads the whole diff of a stored one", async () => {
    const onLoadFullDiff = vi.fn(async () => `${SPEC_DIFF}@@ -40,2 +42,3 @@\n context\n+added later\n context\n`);
    render(<FileEditBlock fileChange={{ ...EDIT, diffState: "STORED" }} onLoadFullDiff={onLoadFullDiff} />);
    fireEvent.click(screen.getByRole("button", { name: "This is the start of the diff. Load the full diff" }));
    await waitFor(() => expect(screen.getByTestId("trace-file-diff").textContent).toContain("added later"));
    expect(onLoadFullDiff).toHaveBeenCalledWith(expect.objectContaining({ id: 7 }));
    expect(screen.queryByRole("button", { name: /Load the full diff/ })).toBeNull();
  });

  it("says so when the whole diff cannot be loaded", async () => {
    render(<FileEditBlock fileChange={{ ...EDIT, diffState: "STORED" }} onLoadFullDiff={async () => Promise.reject(new Error("gone"))} />);
    fireEvent.click(screen.getByRole("button", { name: /Load the full diff/ }));
    await waitFor(() => expect(screen.getByText("The full diff could not be loaded.")).toBeTruthy());
  });

  it("shows a preview card for a binary file", () => {
    const onOpenInViewer = vi.fn();
    render(
      <FileEditBlock
        fileChange={{ id: 9, path: "reports/Offer 2027.docx", changeType: "ADDED", sizeAfter: 188416, isBinary: true, diffState: "BINARY" }}
        onOpenInViewer={onOpenInViewer}
        describeFileType={() => "Word document"}
      />,
    );
    const preview = screen.getByTestId("trace-file-preview");
    expect(preview.textContent).toContain("Offer 2027.docx");
    expect(preview.textContent).toContain("Word document · 184 KB");
    expect(screen.queryByTestId("trace-file-diff")).toBeNull();
    fireEvent.click(within(preview).getByRole("button", { name: "Open in the viewer" }));
    expect(onOpenInViewer).toHaveBeenCalledWith(expect.objectContaining({ id: 9 }));
  });

  it("gives the other operations a head without a diff", () => {
    const { rerender } = render(<FileEditBlock fileChange={{ path: "work/old.csv", changeType: "DELETED", sizeBefore: 812 }} />);
    expect(screen.getByTestId("trace-file-edit").textContent).toContain("Deleted");
    expect(screen.getByTestId("trace-file-edit").textContent).toContain("812 B");
    expect(screen.queryByTestId("trace-file-diff")).toBeNull();

    rerender(<FileEditBlock fileChange={{ path: "work/report-final.md", previousPath: "work/report.md", changeType: "RENAMED" }} />);
    expect(screen.getByTestId("trace-file-edit").textContent).toContain("work/report.md");
    expect(screen.getByTestId("trace-file-edit").textContent).toContain("Renamed");

    rerender(<FileEditBlock fileChange={{ path: "work/charts", changeType: "DIRECTORY_CREATED" }} />);
    expect(screen.getByTestId("trace-file-edit").textContent).toContain("New folder");
  });

  it("notes a diff that is too large or was not recorded", () => {
    const { rerender } = render(<FileEditBlock fileChange={{ path: "data/rides.csv", changeType: "MODIFIED", diffState: "TOO_LARGE" }} />);
    expect(screen.getByText("The file is too large for a diff.")).toBeTruthy();
    rerender(<FileEditBlock fileChange={{ path: "data/rides.csv", changeType: "MODIFIED", diffState: "UNAVAILABLE" }} />);
    expect(screen.getByText("No diff was recorded for this change.")).toBeTruthy();
  });

  it("labels the mount through the host and leaves the chip out when the host names none", () => {
    const { rerender } = render(<FileEditBlock fileChange={EDIT} describeMount={() => ({ label: "Team drive", tone: "shared" })} />);
    expect(screen.getByText("Team drive")).toBeTruthy();
    rerender(<FileEditBlock fileChange={EDIT} describeMount={() => null} />);
    expect(screen.queryByText("My files")).toBeNull();
  });
});

describe("FileChangesSummary", () => {
  it("names commands, files and lines and leaves out what is not there", () => {
    const { rerender, container } = render(<FileChangesSummary commandCount={3} fileCount={4} linesAdded={3} linesRemoved={1} />);
    expect(screen.getByTestId("trace-file-changes-summary").textContent).toBe("3 commands · 4 files·+3−1");
    rerender(<FileChangesSummary commandCount={1} fileCount={1} />);
    expect(screen.getByTestId("trace-file-changes-summary").textContent).toBe("1 command · 1 file");
    rerender(<FileChangesSummary commandCount={0} fileCount={null} />);
    expect(container.firstChild).toBeNull();
  });
});

describe("ChangedFilesPane", () => {
  const fileChanges: TraceFileChange[] = [
    EDIT,
    { id: 8, path: "work/charts/teams.png", changeType: "ADDED", sizeAfter: 48211, isBinary: true, diffState: "BINARY" },
    { id: 9, path: "work/old.csv", changeType: "DELETED" },
  ];

  it("lists the files with their operation letters and shows the selected file's block", () => {
    const onSelectedIndexChange = vi.fn();
    render(<ChangedFilesPane fileChanges={fileChanges} onSelectedIndexChange={onSelectedIndexChange} />);
    const pane = screen.getByTestId("trace-changed-files");
    const rows = within(pane).getAllByRole("listitem");
    expect(rows.map((row) => row.querySelector("[aria-label]")?.textContent)).toEqual(["M", "A", "D"]);
    expect(screen.getByTestId("trace-file-changes-summary").textContent).toContain("3 files");
    expect(screen.getByTestId("trace-file-edit").getAttribute("data-change-type")).toBe("MODIFIED");

    fireEvent.click(within(rows[1]).getByRole("button"));
    expect(onSelectedIndexChange).toHaveBeenCalledWith(1);
    expect(screen.getByTestId("trace-file-edit").getAttribute("data-change-type")).toBe("ADDED");
    expect(screen.getByTestId("trace-file-preview")).toBeTruthy();
  });

  it("says so when no file was changed", () => {
    render(<ChangedFilesPane fileChanges={[]} />);
    expect(screen.getByText("No files were changed.")).toBeTruthy();
  });
});
