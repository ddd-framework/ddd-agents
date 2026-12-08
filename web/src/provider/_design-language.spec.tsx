// @vitest-environment jsdom
import { act, cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import {
  AGENTS_DESIGN_LANGUAGE_ATTRIBUTE,
  AgentsDesignLanguageScope,
  isAgentsDesignLanguageOn,
  useAgentsDesignLanguage,
  useScopedAgentsDesignLanguage,
} from "./design-language";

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

describe("the design language of one surface", () => {
  const ScopedProbe = ({ testId = "scoped" }: { testId?: string }) => {
    const { isOn, ref } = useScopedAgentsDesignLanguage();
    return (
      <span ref={ref} data-testid={testId}>
        {isOn ? "on" : "off"}
      </span>
    );
  };

  it("reads the attribute on an element and its nearest ancestor that carries it", () => {
    const surface = document.createElement("section");
    const inner = document.createElement("p");
    surface.appendChild(inner);
    document.body.appendChild(surface);
    try {
      expect(isAgentsDesignLanguageOn(inner)).toBe(false);
      surface.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
      expect(isAgentsDesignLanguageOn(inner)).toBe(true);
      expect(isAgentsDesignLanguageOn()).toBe(false);
      surface.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
      document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
      expect(isAgentsDesignLanguageOn(inner)).toBe(true);
      document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
      const detached = document.createElement("div");
      expect(isAgentsDesignLanguageOn(detached)).toBe(false);
    } finally {
      surface.remove();
    }
  });

  it("switches the markup inside AgentsDesignLanguageScope without the page's attribute", () => {
    render(
      <>
        <AgentsDesignLanguageScope testId="surface">
          <DesignLanguageProbe />
        </AgentsDesignLanguageScope>
        <span data-testid="outside">{String(isAgentsDesignLanguageOn())}</span>
      </>,
    );
    expect(screen.getByTestId("design-language").textContent).toBe("on");
    expect(screen.getByTestId("surface").hasAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE)).toBe(true);
    expect(screen.getByTestId("surface").style.display).toBe("contents");
    expect(screen.getByTestId("outside").textContent).toBe("false");
  });

  it("adds nothing with a scope that is off: an outer scope or the page still apply", () => {
    const { rerender } = render(
      <AgentsDesignLanguageScope isOn={false} testId="surface">
        <DesignLanguageProbe />
      </AgentsDesignLanguageScope>,
    );
    expect(screen.getByTestId("design-language").textContent).toBe("off");
    expect(screen.getByTestId("surface").hasAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE)).toBe(false);
    rerender(
      <AgentsDesignLanguageScope>
        <AgentsDesignLanguageScope isOn={false}>
          <DesignLanguageProbe />
        </AgentsDesignLanguageScope>
      </AgentsDesignLanguageScope>,
    );
    expect(screen.getByTestId("design-language").textContent).toBe("on");
  });

  it("follows an attribute the host sets on an ancestor element of its own", async () => {
    const hostSurface = document.createElement("div");
    document.body.appendChild(hostSurface);
    try {
      render(<ScopedProbe />, { container: hostSurface });
      expect(screen.getByTestId("scoped").textContent).toBe("off");
      act(() => hostSurface.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, ""));
      await waitFor(() => expect(screen.getByTestId("scoped").textContent).toBe("on"));
      act(() => hostSurface.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE));
      await waitFor(() => expect(screen.getByTestId("scoped").textContent).toBe("off"));
    } finally {
      cleanup();
      hostSurface.remove();
    }
  });

  it("reads an ancestor that already carries the attribute before the first paint", () => {
    const hostSurface = document.createElement("div");
    hostSurface.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    document.body.appendChild(hostSurface);
    try {
      render(<ScopedProbe />, { container: hostSurface });
      expect(screen.getByTestId("scoped").textContent).toBe("on");
    } finally {
      cleanup();
      hostSurface.remove();
    }
  });

  it("reads the ancestors once per mounted element, not per render", () => {
    const hostSurface = document.createElement("div");
    document.body.appendChild(hostSurface);
    const closestSpy = vi.spyOn(Element.prototype, "closest");
    try {
      const { rerender } = render(<ScopedProbe />, { container: hostSurface });
      const readsAfterMount = closestSpy.mock.calls.length;
      for (let renderCount = 0; renderCount < 5; renderCount++) rerender(<ScopedProbe testId="scoped" />);
      expect(closestSpy.mock.calls.length).toBe(readsAfterMount);
    } finally {
      closestSpy.mockRestore();
      cleanup();
      hostSurface.remove();
    }
  });
});

describe("the observer of the attribute", () => {
  it("is one for the whole page, however many parts read, and goes with the last of them", () => {
    const NativeMutationObserver = globalThis.MutationObserver;
    let createdObservers = 0;
    let disconnectedObservers = 0;
    class CountingMutationObserver extends NativeMutationObserver {
      constructor(callback: MutationCallback) {
        super(callback);
        createdObservers++;
      }
      override disconnect(): void {
        disconnectedObservers++;
        super.disconnect();
      }
    }
    vi.stubGlobal("MutationObserver", CountingMutationObserver);
    const ScopedReader = () => {
      const { isOn, ref } = useScopedAgentsDesignLanguage();
      return <span ref={ref}>{isOn ? "on" : "off"}</span>;
    };
    try {
      const { unmount } = render(
        <>
          <DesignLanguageProbe />
          <DesignLanguageProbe />
          <ScopedReader />
          <ScopedReader />
        </>,
      );
      expect(createdObservers).toBe(1);
      expect(disconnectedObservers).toBe(0);
      unmount();
      expect(disconnectedObservers).toBe(1);
      render(<DesignLanguageProbe />);
      expect(createdObservers).toBe(2);
    } finally {
      cleanup();
      vi.unstubAllGlobals();
    }
  });
});
