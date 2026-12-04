// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { TurnMetaLine } from "./TurnMetaLine";
import { SPEC_TURN_TOTALS_MANY_CALLS, SPEC_TURN_TOTALS_ONE_CALL } from "./_trace-fixtures";

/**
 * The token figures of a turn: the context of the last model call apart from the sum over all calls (every call sends
 * the whole context again), one pill of context and cache for a turn of one call, and the one pill of before when the
 * model call count or the last call's context is not given. The links stay the last child of the line.
 */

afterEach(cleanup);

/** The texts of the line's pills, in order; a grouped number reads with any separator of the runtime's locale. */
const pillTexts = (): string[] =>
  [...screen.getByTestId("trace-turn-meta").children]
    .filter((child) => child.tagName === "SPAN" && child.textContent !== "" && child.getAttribute("data-testid") !== "trace-turn-meta-links")
    .map((child) => child.textContent ?? "");

const linksAreLast = () => {
  expect(screen.getByTestId("trace-turn-meta").lastElementChild).toBe(screen.getByTestId("trace-turn-meta-links"));
};

describe("the token figures of a turn", () => {
  it("show the context, the model calls with their sum and the cache as pills of their own for several calls", () => {
    render(<TurnMetaLine {...SPEC_TURN_TOTALS_MANY_CALLS} onOpenContext={() => undefined} />);
    const context = screen.getByTestId("trace-turn-meta-context");
    expect(context.textContent).toMatch(/^Context 25\D?949 tokens$/);
    expect(context.getAttribute("title")).toBe("What the model read on its last call of this turn");
    const total = screen.getByTestId("trace-turn-meta-total");
    expect(total.textContent).toMatch(/^10 model calls · 250\D?520 tokens in total$/);
    expect(total.getAttribute("title")).toBe("Input and output of all model calls added up; every call sends the whole context again");
    const texts = pillTexts();
    expect(texts.indexOf(context.textContent ?? "")).toBe(1);
    expect(texts[2]).toBe(total.textContent);
    expect(texts[3]).toBe("85 % cached");
    linksAreLast();
  });

  it("show one pill of context and cache for one call, without a call count or a sum", () => {
    render(<TurnMetaLine {...SPEC_TURN_TOTALS_ONE_CALL} />);
    const context = screen.getByTestId("trace-turn-meta-context");
    expect(context.textContent).toMatch(/^Context 21\D?647 tokens · 53 % cached$/);
    expect(context.getAttribute("title")).toBe("What the model read on its last call of this turn");
    expect(screen.queryByTestId("trace-turn-meta-total")).toBeNull();
    expect(screen.getByTestId("trace-turn-meta").textContent).not.toMatch(/model call|in total/);
    linksAreLast();
  });

  it("keep the one pill of tokens and cache when the call count or the last call's context is not given", () => {
    const { modelCallCount: _count, newestModelCallInputTokens: _context, ...totalsOfBefore } = SPEC_TURN_TOTALS_MANY_CALLS;
    render(<TurnMetaLine {...totalsOfBefore} />);
    expect(screen.queryByTestId("trace-turn-meta-context")).toBeNull();
    expect(screen.queryByTestId("trace-turn-meta-total")).toBeNull();
    expect(pillTexts()).toContain(`${new Intl.NumberFormat(undefined, { notation: "compact", maximumFractionDigits: 1 }).format(250520)} tokens · 85 % cached`);
    cleanup();
    render(<TurnMetaLine {...SPEC_TURN_TOTALS_MANY_CALLS} newestModelCallInputTokens={null} />);
    expect(screen.queryByTestId("trace-turn-meta-context")).toBeNull();
    linksAreLast();
  });

  it("show no context and no sum without tokens", () => {
    render(
      <TurnMetaLine
        {...SPEC_TURN_TOTALS_MANY_CALLS}
        inputTokens={null}
        outputTokens={null}
        cachePercent={null}
        costInUsd={null}
      />,
    );
    expect(screen.queryByTestId("trace-turn-meta-context")).toBeNull();
    expect(screen.queryByTestId("trace-turn-meta-total")).toBeNull();
    expect(screen.getByTestId("trace-turn-meta").textContent).not.toMatch(/tokens/);
    linksAreLast();
  });
});
