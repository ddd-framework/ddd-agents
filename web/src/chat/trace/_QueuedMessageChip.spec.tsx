// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { QueuedMessageChip } from "./QueuedMessageChip";

afterEach(cleanup);

/**
 * The queued-message chip: while a turn runs it quotes the waiting message (a status); once the turn took the message
 * up it is a quiet label without the quote, which stays only as the tooltip because the message's own bubble follows.
 */
describe("QueuedMessageChip", () => {
  it("quotes a waiting message as a status", () => {
    render(<QueuedMessageChip text="Add today's date." />);
    const chip = screen.getByRole("status");
    expect(chip.textContent).toContain("Queued:");
    expect(chip.textContent).toContain("Add today's date.");
  });

  it("is a quiet label without the quote once the turn took the message up", () => {
    const { rerender } = render(<QueuedMessageChip text="Add today's date." wasTakenUp />);
    const label = screen.getByTestId("trace-queued-message-taken-up");
    expect(label.textContent).toBe("Sent during the run · taken up in this turn");
    expect(label.getAttribute("title")).toBe("Add today's date.");
    expect(screen.queryByRole("status")).toBeNull();

    rerender(<QueuedMessageChip text="Add today's date." wasTakenUp isCompact />);
    expect(screen.getByTestId("trace-queued-message-taken-up").textContent).toBe("Sent during the run");
  });
});
