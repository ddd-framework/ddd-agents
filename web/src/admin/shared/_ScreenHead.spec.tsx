import { render } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { ScreenHead } from "./ScreenHead";

describe("ScreenHead", () => {
  it("is the head alone without a block under it", () => {
    const { container } = render(<ScreenHead header={<h1>Head</h1>} />);
    expect(container.innerHTML).toBe("<h1>Head</h1>");
  });

  it("places the block like PageFrame's belowHeader: pulled 12 px up under the head, 24 px over the screen's first block", () => {
    const { container } = render(<ScreenHead header={<h1>Head</h1>} belowHeader={<nav>Tabs</nav>} />);
    const screenHead = container.querySelector("[data-slot='screen-head']");
    const slot = container.querySelector("[data-slot='screen-below-header']");
    expect(screenHead?.className.split(" ")).toEqual(expect.arrayContaining(["mb-6", "flex", "flex-col"]));
    expect(slot?.className).toBe("-mt-3");
    expect(slot?.previousElementSibling?.tagName).toBe("H1");
    expect(slot?.textContent).toBe("Tabs");
  });
});
