// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { ConversationMarkdown } from "./ConversationMarkdown";

/**
 * A widget block whose JSON does not parse is never silent: the chat shows "This widget could not be shown" in its place
 * (the owner saw only the sentence before), never the raw JSON. A valid block of an unknown widget stays dropped.
 */

afterEach(() => {
  cleanup();
});

const BROKEN_COMPOSED_VIEW = '```widget\n{"type":"ComposedView",\n "root":{"type":"Stack" "children":[]}}\n```';

describe("ConversationMarkdown — a widget block with broken JSON", () => {
  it("shows the notice in place of the block and keeps the sentence", () => {
    render(<ConversationMarkdown markdown={`Here are the signals near you.\n\n${BROKEN_COMPOSED_VIEW}`} />);

    expect(screen.getByText("Here are the signals near you.")).toBeTruthy();
    const notice = screen.getByTestId("widget-not-shown");
    expect(notice.textContent).toBe("This widget could not be shown.");
    expect(notice.getAttribute("data-widget-type")).toBe("ComposedView");
    expect(document.body.textContent).not.toContain('"children"');
  });

  it("shows the notice for a bare widget line with broken JSON, without a type when none is written", () => {
    render(<ConversationMarkdown markdown={"widget { type: Clock }"} />);

    const notice = screen.getByTestId("widget-not-shown");
    expect(notice.getAttribute("data-widget-type")).toBeNull();
  });

  it("drops a valid block of an unknown widget as before (no notice)", () => {
    render(<ConversationMarkdown markdown={'Text.\n\n```widget\n{ "type": "NotAWidget" }\n```'} />);

    expect(screen.queryByTestId("widget-not-shown")).toBeNull();
  });
});
