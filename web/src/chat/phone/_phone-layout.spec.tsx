// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import {
  AGENTS_PHONE_MAX_WIDTH_PX,
  agentsKeyboardInsetOf,
  agentsPhoneMediaQueryOf,
  isAgentsPhoneWidth,
  resolveAgentsPhoneMaxWidthPx,
  useAgentsPhoneLayout,
} from "./phone-layout";
import { claimAgentPhoneLayer, closeAgentPhoneLayers, countOpenAgentPhoneLayers } from "./phone-layers";
import { MiddleEllipsisText, middleEllipsisPartsOf } from "./middle-ellipsis";
import { installPhoneLayout } from "./phone.spec-helper";

afterEach(cleanup);

const PhoneProbe = () => <span data-testid="probe">{useAgentsPhoneLayout() ? "phone" : "wide"}</span>;

describe("the phone breakpoint", () => {
  it("is off without the setting and 767 px by default with it", () => {
    expect(resolveAgentsPhoneMaxWidthPx(undefined)).toBeNull();
    expect(resolveAgentsPhoneMaxWidthPx({})).toBe(AGENTS_PHONE_MAX_WIDTH_PX);
    expect(AGENTS_PHONE_MAX_WIDTH_PX).toBe(767);
    expect(resolveAgentsPhoneMaxWidthPx({ maxWidthPx: 599.6 })).toBe(599);
    expect(resolveAgentsPhoneMaxWidthPx({ maxWidthPx: -1 })).toBe(767);
    expect(agentsPhoneMediaQueryOf(767)).toBe("(max-width: 767px)");
  });

  it("holds up to and including the widest window, never while off", () => {
    expect(isAgentsPhoneWidth(390, 767)).toBe(true);
    expect(isAgentsPhoneWidth(767, 767)).toBe(true);
    expect(isAgentsPhoneWidth(768, 767)).toBe(false);
    expect(isAgentsPhoneWidth(390, null)).toBe(false);
  });

  it("applies only with the environment's setting and a phone-wide window", () => {
    render(<PhoneProbe />);
    expect(screen.getByTestId("probe").textContent).toBe("wide");
    cleanup();
    const undoNarrow = installPhoneLayout();
    render(<PhoneProbe />);
    expect(screen.getByTestId("probe").textContent).toBe("phone");
    cleanup();
    undoNarrow();
    const undoWide = installPhoneLayout({ isPhoneWidth: false });
    render(<PhoneProbe />);
    expect(screen.getByTestId("probe").textContent).toBe("wide");
    undoWide();
  });
});

describe("the keyboard's inset", () => {
  it("counts only a visible window more than 120 px shorter than the layout window", () => {
    expect(agentsKeyboardInsetOf(844, 844, 0)).toBe(0);
    expect(agentsKeyboardInsetOf(844, 760, 0)).toBe(0);
    expect(agentsKeyboardInsetOf(844, 500, 0)).toBe(344);
    expect(agentsKeyboardInsetOf(844, 500, 40)).toBe(304);
  });
});

describe("one layer at a time", () => {
  it("closes the open layer when another opens, and all of them on request", () => {
    const closed: string[] = [];
    const releaseFirst = claimAgentPhoneLayer(() => closed.push("first"));
    expect(countOpenAgentPhoneLayers()).toBe(1);
    claimAgentPhoneLayer(() => closed.push("second"));
    expect(closed).toEqual(["first"]);
    releaseFirst();
    expect(countOpenAgentPhoneLayers()).toBe(1);
    closeAgentPhoneLayers();
    expect(closed).toEqual(["first", "second"]);
    expect(countOpenAgentPhoneLayers()).toBe(0);
  });
});

describe("a name cut in the middle", () => {
  it("keeps the ending whole", () => {
    expect(middleEllipsisPartsOf("winter-camp-kurzpraesentation.pptx")).toEqual({ start: "winter-camp-kurzpraesentat", end: "ion.pptx" });
    expect(middleEllipsisPartsOf("a.pdf")).toEqual({ start: "a.pdf", end: "" });
    render(<MiddleEllipsisText text="kursplan-winter-2026.pdf" />);
    const shown = screen.getByTitle("kursplan-winter-2026.pdf");
    expect(shown.textContent).toBe("kursplan-winter-2026.pdf");
    expect(shown.lastElementChild?.textContent).toBe("2026.pdf");
  });

  it("keeps the space at the cut", () => {
    expect(middleEllipsisPartsOf("Events & flyers")).toEqual({ start: "Events ", end: "& flyers" });
    render(<MiddleEllipsisText text="Events & flyers" />);
    const shown = screen.getByTitle("Events & flyers");
    expect(shown.firstElementChild?.textContent).toBe("Events\u00A0");
    expect(shown.textContent?.replace(/\u00A0/gu, " ")).toBe("Events & flyers");
    render(<MiddleEllipsisText text="Summer flyers." />);
    const spaceAtTheEnd = screen.getByTitle("Summer flyers.");
    expect(spaceAtTheEnd.lastElementChild?.textContent).toBe("\u00A0flyers.");
    expect(spaceAtTheEnd.textContent?.replace(/\u00A0/gu, " ")).toBe("Summer flyers.");
  });
});
