// @vitest-environment jsdom
import { cleanup, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { ToolStepGroup } from "./ToolStepGroup";
import { TurnMetaLine } from "./TurnMetaLine";
import type { TraceStep } from "./trace-types";

afterEach(cleanup);

/** Three decisions one request answered: the server leaves the duration on the first row only. */
const decisionStep = (key: string, site: string, durationMs: number | null): TraceStep => ({
  key,
  kind: "DECISION",
  durationMs,
  status: "APPLIED",
  decision: { site, siteLabel: site, status: "APPLIED", durationMs: 360, sharedRequestDecisionCount: 3 },
});

describe("the decisions of one request", () => {
  it("show the shared duration once", () => {
    render(
      <ToolStepGroup
        steps={[decisionStep("e1", "skillPreload", 360), decisionStep("e2", "planDynamics", null), decisionStep("e3", "replyLanguage", null)]}
        viewMode="verbose"
        defaultOpen
      />,
    );
    const rows = screen.getAllByTestId("trace-step");
    expect(rows).toHaveLength(3);
    // the row heads: one figure for the request
    const heads = rows.map((row) => row.firstElementChild?.textContent ?? "");
    expect(heads.filter((head) => /360\s*ms/.test(head))).toHaveLength(1);
  });
});

describe("the links of a turn's figures", () => {
  it("stay together in one group at the end of the line", () => {
    render(<TurnMetaLine modelName="gpt-5" durationMs={1200} onOpenContext={() => undefined} onOpenAnalysis={() => undefined} />);
    const links = screen.getByTestId("trace-turn-meta-links");
    expect(within(links).getByText("What the model saw")).toBeTruthy();
    expect(within(links).getByText("Open in analysis")).toBeTruthy();
    expect(screen.getByTestId("trace-turn-meta").lastElementChild).toBe(links);
  });
});
