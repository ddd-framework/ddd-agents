// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, test } from "vitest";
import { mapWireTraceViewPolicy, mapWireTurnTraces } from "../../client/http/agents-http-trace-mappers";
import {
  clampTraceViewMode,
  defaultTraceViewModeOfPolicy,
  resolveAllowedTraceViewModes,
  traceLevelOfViewMode,
  traceViewModesOfPolicy,
} from "./trace-view-policy";
import { TraceViewModeSwitch } from "./TraceViewModeSwitch";

/**
 * The trace view policy on the client: the server's `traceViewPolicy` decides which of Short / Normal / Verbose the
 * switch offers (RESULT < STEPS < DEBUG); with a single level there is no switch. `isVerboseAllowed` stays the fallback
 * for a read without a policy.
 */

afterEach(cleanup);

describe("the view modes of a policy", () => {
  test("every mode up to the maximum level, Short first", () => {
    expect(traceViewModesOfPolicy({ maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true })).toEqual([
      "summary",
      "normal",
      "verbose",
    ]);
    expect(traceViewModesOfPolicy({ maxDetailLevel: "STEPS", defaultDetailLevel: "STEPS", isSwitchShown: true })).toEqual([
      "summary",
      "normal",
    ]);
    expect(traceViewModesOfPolicy({ maxDetailLevel: "RESULT", defaultDetailLevel: "RESULT", isSwitchShown: false })).toEqual([
      "summary",
    ]);
  });

  test("without a policy the former rule decides", () => {
    expect(resolveAllowedTraceViewModes(null)).toEqual(["summary", "normal"]);
    expect(resolveAllowedTraceViewModes(undefined, true)).toEqual(["summary", "normal", "verbose"]);
  });

  test("a chosen mode above the maximum falls to the most detailed allowed one", () => {
    expect(clampTraceViewMode("verbose", ["summary", "normal"])).toBe("normal");
    expect(clampTraceViewMode("normal", ["summary"])).toBe("summary");
    expect(clampTraceViewMode("summary", ["summary", "normal"])).toBe("summary");
  });

  test("levels and modes map both ways; the default mode is the default level's", () => {
    expect(traceLevelOfViewMode("summary")).toBe("RESULT");
    expect(traceLevelOfViewMode("normal")).toBe("STEPS");
    expect(traceLevelOfViewMode("verbose")).toBe("DEBUG");
    expect(defaultTraceViewModeOfPolicy({ maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true })).toBe("normal");
  });
});

describe("the policy from the wire", () => {
  test("reads the server's AgentTraceViewPolicy", () => {
    expect(
      mapWireTraceViewPolicy({ maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true, objectType: "AgentTraceViewPolicy" }),
    ).toEqual({ maxDetailLevel: "DEBUG", defaultDetailLevel: "STEPS", isSwitchShown: true });
  });

  test("clamps the default to the maximum and shows no switch for RESULT alone", () => {
    expect(mapWireTraceViewPolicy({ maxDetailLevel: "RESULT", defaultDetailLevel: "DEBUG", isSwitchShown: true })).toEqual({
      maxDetailLevel: "RESULT",
      defaultDetailLevel: "RESULT",
      isSwitchShown: false,
    });
  });

  test("an absent or unknown policy reads as none", () => {
    expect(mapWireTraceViewPolicy(undefined)).toBeNull();
    expect(mapWireTraceViewPolicy({ maxDetailLevel: "EVERYTHING" })).toBeNull();
  });

  test("a trace read carries the policy of its response DTO, and RESULT as its level", () => {
    const traces = mapWireTurnTraces({
      turnTraces: { aiConversationId: 7, detailLevel: "RESULT", elements: [], totalTurnCount: 0 },
      traceViewPolicy: { maxDetailLevel: "RESULT", defaultDetailLevel: "RESULT", isSwitchShown: false },
    } as never);
    expect(traces.level).toBe("RESULT");
    expect(traces.traceViewPolicy).toEqual({ maxDetailLevel: "RESULT", defaultDetailLevel: "RESULT", isSwitchShown: false });
  });
});

describe("TraceViewModeSwitch with allowedViewModes", () => {
  test("offers the allowed modes", () => {
    render(<TraceViewModeSwitch viewMode="normal" onViewModeChange={() => {}} allowedViewModes={["summary", "normal", "verbose"]} />);
    expect(screen.getAllByRole("radio")).toHaveLength(3);
  });

  test("one allowed mode: no switch at all", () => {
    const { container } = render(<TraceViewModeSwitch viewMode="normal" onViewModeChange={() => {}} allowedViewModes={["summary"]} />);
    expect(container.querySelector('[data-testid="trace-view-mode-switch"]')).toBeNull();
  });

  test("a mode above the allowed ones shows the highest allowed one chosen", () => {
    render(<TraceViewModeSwitch viewMode="verbose" onViewModeChange={() => {}} allowedViewModes={["summary", "normal"]} />);
    const checked = screen.getAllByRole("radio").filter((radio) => radio.getAttribute("aria-checked") === "true");
    expect(checked.map((radio) => radio.getAttribute("data-view-mode"))).toEqual(["normal"]);
  });

  test("without allowedViewModes the deprecated isVerboseAllowed still decides", () => {
    render(<TraceViewModeSwitch viewMode="normal" onViewModeChange={() => {}} isVerboseAllowed />);
    expect(screen.getAllByRole("radio")).toHaveLength(3);
  });
});
