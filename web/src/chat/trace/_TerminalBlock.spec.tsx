// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { TERMINAL_OUTPUT } from "./_trace-fixtures";
import { TerminalBlock } from "./TerminalBlock";

afterEach(cleanup);

/**
 * The terminal block: the command with its exit chip, the output cut at `maxLines` with "Show n more lines" that
 * opens and closes the rest, the error output apart, and the narrow variant without the working directory.
 */
describe("TerminalBlock", () => {
  it("cuts a long output and expands it", () => {
    render(<TerminalBlock command="python3 build_report.py" cwd="/workspace/work" exitCode={0} durationMs={1900} output={TERMINAL_OUTPUT} maxLines={6} />);
    const block = screen.getByTestId("trace-terminal");
    expect(block.textContent).toContain("python3 build_report.py");
    expect(block.textContent).toContain("/workspace/work");
    expect(screen.getByTestId("trace-terminal-exit").textContent).toBe("exit 0");
    expect(block.querySelector("pre")?.textContent?.split("\n")).toHaveLength(6);

    const more = screen.getByRole("button", { name: "Show 14 more lines" });
    expect(more.getAttribute("aria-expanded")).toBe("false");
    fireEvent.click(more);
    expect(block.querySelector("pre")?.textContent?.split("\n")).toHaveLength(20);
    fireEvent.click(screen.getByRole("button", { name: "Show fewer lines" }));
    expect(block.querySelector("pre")?.textContent?.split("\n")).toHaveLength(6);
  });

  it("shows a short output whole, without an expansion", () => {
    render(<TerminalBlock command="ls" exitCode={0} output={"a\nb\n"} />);
    expect(screen.getByTestId("trace-terminal").querySelector("pre")?.textContent).toBe("a\nb");
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("keeps the error output apart and counts its hidden lines too", () => {
    render(<TerminalBlock command="pytest -q" exitCode={1} output={"one\ntwo\nthree"} errorOutput={"E  first\nE  second\nE  third"} maxLines={2} />);
    expect(screen.getByTestId("trace-terminal-exit").textContent).toBe("exit 1");
    expect(screen.getByTestId("trace-terminal-error").textContent).toBe("E  first\nE  second");
    expect(screen.getByRole("button", { name: "Show 2 more lines" })).toBeTruthy();
  });

  it("names a timeout, a running command and a shortened recording", () => {
    const { rerender } = render(<TerminalBlock command="sleep 600" timedOut exitCode={124} />);
    expect(screen.getByText("timed out")).toBeTruthy();
    rerender(<TerminalBlock command="sleep 600" isRunning />);
    expect(screen.getByText("running")).toBeTruthy();
    rerender(<TerminalBlock command="cat big.log" exitCode={0} output="x" isTruncated />);
    expect(screen.getByText("The output was shortened when it was recorded.")).toBeTruthy();
  });

  it("leaves the working directory out in the narrow variant and cuts earlier", () => {
    render(<TerminalBlock command="python3 build_report.py" cwd="/workspace/work" exitCode={0} output={TERMINAL_OUTPUT} isNarrow />);
    const block = screen.getByTestId("trace-terminal");
    expect(block.textContent).not.toContain("/workspace/work");
    expect(block.querySelector("pre")?.textContent?.split("\n")).toHaveLength(8);
  });
});
