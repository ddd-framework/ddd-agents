import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { computeProportionShares, formatProportionShare } from "./proportion-bar";
import { ProportionBar, type ProportionBarSegment } from "./ProportionBar";
import { SERIES_FILL_CLASS_NAMES, seriesFillClassNameOf } from "./series-fill-classes";

const widthSumOf = (shares: { widthPercent: number }[]): number => shares.reduce((sum, share) => sum + share.widthPercent, 0);

describe("the maths of a proportion bar", () => {
  it("gives every part its share of the sum, and widths that sum to 100", () => {
    const shares = computeProportionShares([
      { key: "a", value: 50 },
      { key: "b", value: 30 },
      { key: "c", value: 20 },
    ]);
    expect(shares.map((share) => share.share)).toEqual([0.5, 0.3, 0.2]);
    expect(shares.map((share) => share.widthPercent)).toEqual([50, 30, 20]);
  });

  it("raises a tiny part to the minimum width and takes that width from the others in proportion", () => {
    const shares = computeProportionShares(
      [
        { key: "big", value: 9_000 },
        { key: "medium", value: 990 },
        { key: "tiny", value: 10 },
      ],
      { minimumWidthPercent: 2 },
    );
    expect(shares[2]).toMatchObject({ key: "tiny", share: 0.001, widthPercent: 2 });
    expect(widthSumOf(shares)).toBeCloseTo(100, 10);
    // the two others keep their ratio
    expect((shares[0]?.widthPercent ?? 0) / (shares[1]?.widthPercent ?? 1)).toBeCloseTo(9_000 / 990, 10);
  });

  it("raises a part that falls below the minimum only after another one was raised", () => {
    // 2.02 % is above the minimum of 2 until the tiny part takes its 2 % from the rest
    const shares = computeProportionShares(
      [
        { key: "big", value: 9_797 },
        { key: "edge", value: 202 },
        { key: "tiny", value: 1 },
      ],
      { minimumWidthPercent: 2 },
    );
    expect(shares.map((share) => share.widthPercent)).toEqual([96, 2, 2]);
  });

  it("gives a part without a value no width, and counts negative and non-finite values as nothing", () => {
    const shares = computeProportionShares([
      { key: "a", value: 10 },
      { key: "zero", value: 0 },
      { key: "negative", value: -5 },
      { key: "notANumber", value: Number.NaN },
    ]);
    expect(shares.map((share) => share.widthPercent)).toEqual([100, 0, 0, 0]);
    expect(shares.map((share) => share.value)).toEqual([10, 0, 0, 0]);
  });

  it("shares the bar equally when nothing has a value, and when the minimum does not fit for every part", () => {
    expect(computeProportionShares([{ key: "a", value: 0 }, { key: "b", value: 0 }]).map((share) => [share.share, share.widthPercent])).toEqual([
      [0, 50],
      [0, 50],
    ]);
    const crowded = computeProportionShares(
      [
        { key: "a", value: 1 },
        { key: "b", value: 99 },
        { key: "c", value: 0 },
      ],
      { minimumWidthPercent: 60 },
    );
    expect(crowded.map((share) => share.widthPercent)).toEqual([50, 50, 0]);
    expect(computeProportionShares([])).toEqual([]);
  });

  it("writes a share as a percentage of the locale", () => {
    expect(formatProportionShare(0.5, "en-US")).toBe("50%");
    expect(formatProportionShare(0.034, "en-US")).toBe("3.4%");
    expect(formatProportionShare(0.0004, "en-US")).toBe("<0.1%");
    expect(formatProportionShare(0, "en-US")).toBe("0%");
    expect(formatProportionShare(0.124, "de-DE")).toBe("12 %");
  });
});

describe("the series fill classes", () => {
  it("steps through the three fills of a slot and starts again", () => {
    expect([0, 1, 2, 3].map((position) => seriesFillClassNameOf("series4", position))).toEqual([...SERIES_FILL_CLASS_NAMES.series4, SERIES_FILL_CLASS_NAMES.series4[0]]);
  });

  it("names no colour value: every class reads a token", () => {
    for (const steps of Object.values(SERIES_FILL_CLASS_NAMES)) {
      for (const className of steps) {
        expect(className).not.toMatch(/#[0-9a-fA-F]{3,8}\b|rgb\(|hsl\(/);
        expect(className.startsWith("bg-")).toBe(true);
      }
    }
  });
});

const SEGMENTS: ProportionBarSegment[] = [
  { key: "system", value: 750, colorClassName: "bg-primary", label: "System prompt" },
  { key: "tools", value: 250, colorClassName: "bg-info", label: "Tool calls", badge: "×3" },
  { key: "empty", value: 0, colorClassName: "bg-muted-foreground", label: "Nothing" },
];

const renderBar = (props: Partial<Parameters<typeof ProportionBar>[0]> = {}) =>
  render(
    <TooltipProvider>
      <ProportionBar aria-label="Context by segment" segments={SEGMENTS} {...props} />
    </TooltipProvider>,
  );

describe("ProportionBar", () => {
  it("draws a part per segment with a value and a legend entry for every segment, with value and share", () => {
    const { container } = renderBar();
    expect(container.querySelectorAll("[data-proportion-key]")).toHaveLength(2);
    const legend = container.querySelector('[data-slot="proportion-bar-legend"]');
    expect(legend?.querySelectorAll("li")).toHaveLength(3);
    expect(legend?.textContent).toContain("System prompt750 · 75%");
    expect(legend?.textContent).toContain("Tool calls×3250 · 25%");
  });

  it("is one image with every part named when it is not interactive", () => {
    renderBar();
    expect(screen.getByRole("img").getAttribute("aria-label")).toBe("Context by segment: System prompt: 750 (75%); Tool calls: 250 (25%); Nothing: 0 (0%)");
    expect(screen.queryAllByRole("button")).toHaveLength(0);
  });

  it("makes the parts and the legend entries buttons that select their segment", () => {
    const onSegmentSelect = vi.fn();
    const { container } = renderBar({ onSegmentSelect });
    fireEvent.click(screen.getByRole("button", { name: "Tool calls: 250 (25%)" }));
    expect(onSegmentSelect).toHaveBeenLastCalledWith("tools");
    const chip = container.querySelector('[data-proportion-legend-key="system"]');
    expect(chip?.tagName).toBe("BUTTON");
    fireEvent.click(chip as Element);
    expect(onSegmentSelect).toHaveBeenLastCalledWith("system");
    // a segment without a value has no part in the bar, but its legend entry still opens it
    fireEvent.click(container.querySelector('[data-proportion-legend-key="empty"]') as Element);
    expect(onSegmentSelect).toHaveBeenLastCalledWith("empty");
  });

  it("leaves the legend and the share out on request, and takes a value text as given", () => {
    const { container, rerender } = renderBar({ showLegend: false });
    expect(container.querySelector('[data-slot="proportion-bar-legend"]')).toBeNull();
    rerender(
      <TooltipProvider>
        <ProportionBar aria-label="Tokens" showShare={false} segments={[{ key: "a", value: 7505, colorClassName: "bg-primary", label: "Schemas", valueText: "≈7,505" }]} />
      </TooltipProvider>,
    );
    expect(container.querySelector('[data-slot="proportion-bar-legend"]')?.textContent).toBe("Schemas≈7,505");
  });
});
