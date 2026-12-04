// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { ConversationFileChange, ConversationTraceStep, ConversationTurnTraceTotals } from "../../contract/conversation-trace";
import { SPEC_STEPS, SPEC_SUB_AGENTS } from "./_trace-fixtures";
import { selectVisibleTraceSteps, ToolStepGroup, TraceStepRow } from "./ToolStepGroup";
import { ToolStepRow } from "./ToolStepRow";
import { TraceViewModeSwitch } from "./TraceViewModeSwitch";
import type { TraceFileChange, TraceStep, TraceTurnTotals } from "./trace-types";

afterEach(cleanup);

/**
 * The step row and the step group: a row with a detail is a disclosure a keyboard opens; the group shows nothing but
 * the result in `summary`, the narrated steps folded closed in `normal` and every step with its tool name, opened, in
 * `verbose`; the view mode switch offers Verbose only to a reader who may. The texts are the package's English keys;
 * a counted text has one key per plural form ("1 step", "5 steps").
 */
describe("ToolStepRow", () => {
  it("is a plain row without a detail and a disclosure with one", () => {
    const { rerender } = render(<ToolStepRow label="Looked up the rides" meta="420 ms" />);
    expect(screen.queryByRole("button")).toBeNull();
    expect(screen.getByText("420 ms")).toBeTruthy();

    rerender(
      <ToolStepRow label="Ran a command" target="pytest -q">
        <p>the detail</p>
      </ToolStepRow>,
    );
    const toggle = screen.getByRole("button", { name: "Ran a command pytest -q" });
    expect(toggle.getAttribute("aria-expanded")).toBe("false");
    expect(screen.queryByText("the detail")).toBeNull();

    fireEvent.click(toggle);
    expect(toggle.getAttribute("aria-expanded")).toBe("true");
    expect(document.getElementById(toggle.getAttribute("aria-controls") ?? "")?.textContent).toBe("the detail");
  });

  it("names the state of a running, a waiting and a failed step and marks a call through call_tool", () => {
    render(
      <>
        <ToolStepRow label="one" state="running" />
        <ToolStepRow label="two" state="waiting" />
        <ToolStepRow label="three" state="failed" meta="1.9 s" deliveredThroughCallTool />
        <ToolStepRow label="four" state="done" showsStateInLead />
      </>,
    );
    expect(screen.getByRole("img", { name: "Running" })).toBeTruthy();
    expect(screen.getByRole("img", { name: "Waiting" })).toBeTruthy();
    expect(screen.getByRole("img", { name: "Failed" })).toBeTruthy();
    expect(screen.getByRole("img", { name: "Done" })).toBeTruthy();
    expect(screen.getAllByText("via call_tool")).toHaveLength(1);
  });

  it("reports every toggle of a controlled row", () => {
    const onOpenChange = vi.fn();
    render(
      <ToolStepRow label="row" isOpen={false} onOpenChange={onOpenChange}>
        <p>the detail</p>
      </ToolStepRow>,
    );
    fireEvent.click(screen.getByRole("button"));
    expect(onOpenChange).toHaveBeenCalledWith(true);
    expect(screen.queryByText("the detail")).toBeNull();
  });
});

describe("ToolStepGroup", () => {
  it("renders nothing but the result in the summary view", () => {
    const { container, rerender } = render(<ToolStepGroup steps={SPEC_STEPS} viewMode="summary" />);
    expect(container.firstChild).toBeNull();

    rerender(<ToolStepGroup steps={SPEC_STEPS} viewMode="summary" result={<p>the result</p>} metaLine={<p>figures</p>} />);
    expect(screen.getByText("the result")).toBeTruthy();
    expect(screen.queryByTestId("trace-step-group-head")).toBeNull();
    expect(screen.queryByText("figures")).toBeNull();
  });

  it("folds the narrated steps closed in the normal view and leaves out what only the verbose view shows", () => {
    const { rerender: rerenderShortTurn } = render(<ToolStepGroup steps={SPEC_STEPS} viewMode="normal" durationMs={16800} />);
    // a turn under 30 s names only its steps; the verbose view keeps every length
    expect(screen.queryByText("16.8 s")).toBeNull();
    rerenderShortTurn(<ToolStepGroup steps={SPEC_STEPS} viewMode="verbose" durationMs={16800} />);
    expect(screen.getByText("16.8 s")).toBeTruthy();
    rerenderShortTurn(<></>);
    render(<ToolStepGroup steps={SPEC_STEPS} viewMode="normal" durationMs={192000} metaLine={<p>figures</p>} />);
    const head = within(screen.getByTestId("trace-step-group-head")).getAllByRole("button")[0];
    // Seven steps, five of them an owner reads: thinking and the model call are verbose only.
    expect(head.getAttribute("aria-label")).toBe("5 steps");
    expect(head.getAttribute("aria-expanded")).toBe("false");
    expect(screen.getByText("3:12 min")).toBeTruthy();
    expect(screen.queryByText("figures")).toBeNull();
    expect(screen.queryAllByTestId("trace-step")).toHaveLength(0);

    fireEvent.click(head);
    expect(screen.getAllByTestId("trace-step")).toHaveLength(5);
    expect(screen.getByText("Looked up the rides of the account")).toBeTruthy();
    expect(screen.queryByText("findActivities")).toBeNull();
    expect(screen.queryByTestId("trace-thinking")).toBeNull();
    expect(screen.queryByText("via call_tool")).toBeNull();
    expect(screen.getByText("waits for approval")).toBeTruthy();
  });

  it("puts the thinking row with its summary before a model call whose thinking is readable", () => {
    render(
      <TraceStepRow
        viewMode="verbose"
        step={{
          key: "9:MODEL_CALL:9",
          kind: "MODEL_CALL",
          durationMs: 1200,
          thinkingSummary: "I'm checking the arithmetic: 30 × 12 = 360 km.",
          modelCall: { modelName: "model-large", reasoningTokens: 64 },
        }}
      />,
    );
    const thinking = screen.getByTestId("trace-thinking");
    expect(thinking.textContent).toContain("Thought");
    fireEvent.click(within(thinking).getAllByRole("button")[0]);
    expect(thinking.textContent).toContain("30 × 12 = 360 km");
    expect(screen.getByText("model-large")).toBeTruthy();
  });

  it("opens the group in the verbose view with tool names, thinking, the model call and the turn's figures", () => {
    render(<ToolStepGroup steps={SPEC_STEPS} viewMode="verbose" metaLine={<p>figures</p>} />);
    const head = within(screen.getByTestId("trace-step-group-head")).getAllByRole("button")[0];
    expect(head.getAttribute("aria-label")).toBe("7 steps");
    expect(head.getAttribute("aria-expanded")).toBe("true");
    expect(screen.getByText("findActivities")).toBeTruthy();
    expect(screen.getByText("via call_tool")).toBeTruthy();
    expect(screen.getByTestId("trace-thinking").textContent).toContain("Thought");
    expect(screen.getByText("model-large")).toBeTruthy();
    expect(screen.getByText("figures")).toBeTruthy();

    // The open step shows its arguments, pretty-printed, and the result with its size and the cut mark.
    fireEvent.click(screen.getByRole("button", { name: /^findActivities/ }));
    expect(screen.getByTestId("trace-step-arguments").querySelector("pre")?.textContent).toBe('{\n  "accountId": 4211,\n  "top": 20\n}');
    const result = screen.getByTestId("trace-step-result");
    expect(result.querySelector("pre")?.textContent).toBe("3 rides found");
    expect(result.textContent).toContain("1.8K characters");
    expect(result.textContent).toContain("shortened");
  });

  it("stays open with a spinner while the turn runs, also before its first step", () => {
    render(<ToolStepGroup steps={[]} viewMode="normal" isRunning />);
    const head = screen.getByTestId("trace-step-group-head");
    expect(head.textContent).toContain("Working…");
    expect(within(head).getByRole("img", { name: "Running" })).toBeTruthy();
  });

  it("nests a run of sub-agent steps as one group and keeps a single one as its row", () => {
    const subAgentSteps: TraceStep[] = SPEC_SUB_AGENTS.map((subAgent, index) => ({ key: `sub:${index}`, kind: "SUB_AGENT", subAgent }));
    const { rerender } = render(<ToolStepGroup steps={subAgentSteps} viewMode="normal" defaultOpen />);
    expect(screen.getByTestId("trace-sub-agent-group-head").textContent).toContain("3 sub-agents · 2 done · 1 running");

    rerender(<ToolStepGroup steps={subAgentSteps.slice(0, 1)} viewMode="normal" defaultOpen />);
    expect(screen.queryByTestId("trace-sub-agent-group-head")).toBeNull();
    expect(screen.getAllByTestId("trace-sub-agent")).toHaveLength(1);
  });

  it("selects the steps of a view mode", () => {
    expect(selectVisibleTraceSteps(SPEC_STEPS, "summary")).toHaveLength(0);
    expect(selectVisibleTraceSteps(SPEC_STEPS, "normal").map((step) => step.kind)).not.toContain("THINKING");
    expect(selectVisibleTraceSteps(SPEC_STEPS, "verbose")).toHaveLength(SPEC_STEPS.length);
  });
});

describe("TraceStepRow", () => {
  it("draws the chips of the records the host describes, as links where it has a route", () => {
    render(
      <TraceStepRow
        step={SPEC_STEPS[2]}
        host={{ describeEntity: (reference) => ({ label: `Account #${reference.id}` }), buildEntityHref: (argumentName, id) => `/accounts/${id}?by=${argumentName}` }}
      />,
    );
    const chip = screen.getByRole("link", { name: "Account #4211" });
    expect(chip.getAttribute("href")).toBe("/accounts/4211?by=accountId");
  });

  it("opens a command step to its terminal and a file step to its diff", () => {
    render(
      <>
        <TraceStepRow step={SPEC_STEPS[3]} defaultOpen />
        <TraceStepRow step={SPEC_STEPS[4]} defaultOpen />
      </>,
    );
    expect(screen.getByTestId("trace-terminal").textContent).toContain("pytest -q tests/");
    // A command that ended with another exit code than 0 failed, whatever the call's status says.
    expect(screen.getByRole("img", { name: "Failed" })).toBeTruthy();
    expect(screen.getByTestId("trace-file-diff").querySelectorAll('[data-line-kind="added"]')).toHaveLength(3);
  });

  it("marks the result row of a background job as that job's result, not as a call of the model", () => {
    const resultRow: TraceStep = { ...SPEC_STEPS[3], id: "bgjob-row", toolName: "readDocuments", terminal: null, resultOfBackgroundJobId: 12 };
    render(
      <>
        <TraceStepRow step={resultRow} viewMode="verbose" />
        <TraceStepRow step={{ ...SPEC_STEPS[3], id: "own-call", terminal: null }} viewMode="verbose" />
      </>,
    );
    expect(screen.getAllByTestId("trace-step-job-result").map((badge) => badge.textContent)).toEqual(["Result of job #12"]);
    // its figures move below the sentence on a narrow screen instead of squeezing it to a letter
    const [resultRowElement, ownCallRowElement] = screen.getAllByTestId("trace-step").map((anchor) => anchor.firstElementChild as HTMLElement);
    expect(resultRowElement.className).toMatch(/rowWrapsMeta/);
    expect(ownCallRowElement.className).not.toMatch(/rowWrapsMeta/);
  });
});

describe("TraceViewModeSwitch", () => {
  it("offers Verbose only to a reader who may see it", () => {
    const onViewModeChange = vi.fn();
    const { rerender } = render(<TraceViewModeSwitch viewMode="normal" onViewModeChange={onViewModeChange} />);
    expect(screen.getAllByRole("radio").map((radio) => radio.textContent)).toEqual(["Short", "Normal"]);

    rerender(<TraceViewModeSwitch viewMode="normal" onViewModeChange={onViewModeChange} isVerboseAllowed />);
    expect(screen.getAllByRole("radio").map((radio) => radio.textContent)).toEqual(["Short", "Normal", "Verbose"]);
    expect(screen.getByRole("radio", { name: "Normal" }).getAttribute("aria-checked")).toBe("true");

    fireEvent.click(screen.getByRole("radio", { name: "Verbose" }));
    expect(onViewModeChange).toHaveBeenLastCalledWith("verbose");
    fireEvent.keyDown(screen.getByRole("radio", { name: "Normal" }), { key: "ArrowLeft" });
    expect(onViewModeChange).toHaveBeenLastCalledWith("summary");
  });

  it("shows Normal chosen for a reader who lost the verbose view", () => {
    render(<TraceViewModeSwitch viewMode="verbose" onViewModeChange={() => undefined} />);
    expect(screen.getByRole("radio", { name: "Normal" }).getAttribute("aria-checked")).toBe("true");
  });
});

describe("the contract's trace as the blocks' data", () => {
  it("is assignable as it is: a contract step, file change and totals are valid values of the blocks", () => {
    const acceptStep = (step: TraceStep): TraceStep => step;
    const acceptFileChange = (fileChange: TraceFileChange): TraceFileChange => fileChange;
    const acceptTotals = (totals: TraceTurnTotals): TraceTurnTotals => totals;
    // Compile-time checks: the type-check of the package fails when the two vocabularies drift apart.
    const checks = {
      step: (step: ConversationTraceStep) => acceptStep(step),
      fileChange: (fileChange: ConversationFileChange) => acceptFileChange(fileChange),
      totals: (totals: ConversationTurnTraceTotals) => acceptTotals(totals),
    };
    expect(Object.keys(checks)).toHaveLength(3);
  });
});
