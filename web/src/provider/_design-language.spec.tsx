// @vitest-environment jsdom
import { act, cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, isAgentsDesignLanguageOn, useAgentsDesignLanguage } from "./design-language";

const DesignLanguageProbe = () => <span data-testid="design-language">{useAgentsDesignLanguage() ? "on" : "off"}</span>;

afterEach(() => {
  cleanup();
  document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
  document.documentElement.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
});

describe("the markup switch of the design language", () => {
  it("reads the stylesheet's opt-in on body or on the root element", () => {
    expect(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE).toBe("data-agents-design-language");
    expect(isAgentsDesignLanguageOn()).toBe(false);
    document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    expect(isAgentsDesignLanguageOn()).toBe(true);
    document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
    document.documentElement.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "on");
    expect(isAgentsDesignLanguageOn()).toBe(true);
  });

  it("re-renders when the host sets or removes the attribute", async () => {
    render(<DesignLanguageProbe />);
    expect(screen.getByTestId("design-language").textContent).toBe("off");
    act(() => document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, ""));
    await waitFor(() => expect(screen.getByTestId("design-language").textContent).toBe("on"));
    act(() => document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE));
    await waitFor(() => expect(screen.getByTestId("design-language").textContent).toBe("off"));
  });
});
