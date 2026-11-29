import { render } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { formatTokenFigure } from "./token-figure";
import { TokenFigure } from "./TokenFigure";

describe("a token figure", () => {
  it("groups the digits in the locale and marks an estimate", () => {
    expect(formatTokenFigure(7505, { locale: "en-US" })).toBe("≈7,505");
    expect(formatTokenFigure(7505, { locale: "de-DE" })).toBe("≈7.505");
    expect(formatTokenFigure(7505, { locale: "en-US", isEstimate: false })).toBe("7,505");
    expect(formatTokenFigure(28746.6, { locale: "en-US" })).toBe("≈28,747");
    expect(formatTokenFigure(0, { locale: "en-US" })).toBe("≈0");
  });

  it("shows a dash without a number", () => {
    expect([null, undefined, Number.NaN].map((value) => formatTokenFigure(value))).toEqual(["—", "—", "—"]);
  });

  it("renders the figure in tabular digits with its unit", () => {
    const { container } = render(<TokenFigure value={7505} locale="en-US" suffix="tokens" />);
    expect(container.textContent).toBe("≈7,505 tokens");
    expect(container.querySelector('[data-slot="token-figure"]')?.className).toContain("tabular-nums");
  });
});
