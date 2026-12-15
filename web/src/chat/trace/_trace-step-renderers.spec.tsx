// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { StepFactsLine } from "./StepKindDetails";
import { ToolStepGroup } from "./ToolStepGroup";
import { matchesTraceStep, TraceStepRenderersProvider, type TraceStepRenderer } from "./trace-step-renderers";
import type { TraceStep } from "./trace-types";

afterEach(cleanup);

/**
 * The host's extension points of the trace blocks: the step renderers (first match wins, no match keeps the package's
 * row, `renderDefault` wraps it), the intermediate texts of a turn (off by default, at their place when on, as a prop
 * or a provider option) and the words of the chip of a step that changes data.
 */

const STEPS: TraceStep[] = [
  { key: "read", kind: "TOOL_CALL", toolName: "Read", line: "Read the config", effect: "READ" },
  { key: "call-1", kind: "MODEL_CALL", assistantText: "The config names two hosts; I will check both." },
  { key: "bash", kind: "TOOL_CALL", toolName: "Bash", line: "Ran the tests", terminal: { command: "npm test" } },
  { key: "call-2", kind: "MODEL_CALL", assistantText: "One test fails; fixing the import." },
  { key: "edit", kind: "TOOL_CALL", toolName: "Edit", line: "Edited the import", effect: "WRITE", durationMs: 120 },
];

/** What the open group shows, in order: a row's label or an intermediate text. */
const readShownOrder = () =>
  [...screen.getByTestId("trace-step-group").querySelectorAll("[data-testid='trace-step'], [data-testid='trace-intermediate-text'], [data-host-step]")].map(
    (element) => element.getAttribute("data-host-step") ?? (element.getAttribute("data-testid") === "trace-intermediate-text" ? `text:${element.textContent}` : (element.textContent ?? "")),
  );

describe("matchesTraceStep", () => {
  it("compares the kind, the tool name exactly or by expression, both when both are given", () => {
    const bash = STEPS[2];
    expect(matchesTraceStep({}, bash)).toBe(true);
    expect(matchesTraceStep({ kind: "TOOL_CALL" }, bash)).toBe(true);
    expect(matchesTraceStep({ kind: "THINKING" }, bash)).toBe(false);
    expect(matchesTraceStep({ toolName: "Bash" }, bash)).toBe(true);
    expect(matchesTraceStep({ toolName: "bash" }, bash)).toBe(false);
    expect(matchesTraceStep({ toolName: /^ba/i }, bash)).toBe(true);
    expect(matchesTraceStep({ kind: "TOOL_CALL", toolName: "Read" }, bash)).toBe(false);
    expect(matchesTraceStep({ toolName: /./ }, STEPS[1])).toBe(false);
    const globalExpression = /Bash/g;
    expect(matchesTraceStep({ toolName: globalExpression }, bash)).toBe(true);
    expect(matchesTraceStep({ toolName: globalExpression }, bash)).toBe(true);
  });
});

describe("TraceStepRenderersProvider", () => {
  it("lets the first matching renderer draw a step and keeps the default row without a match", () => {
    const renderers: TraceStepRenderer[] = [
      { match: { toolName: /^(Bash|Shell)$/ }, render: (step) => <div data-host-step={`shell:${step.terminal?.command}`} /> },
      { match: { kind: "TOOL_CALL", toolName: "Bash" }, render: () => <div data-host-step="never" /> },
    ];
    render(
      <TraceStepRenderersProvider renderers={renderers}>
        <ToolStepGroup steps={STEPS} defaultOpen />
      </TraceStepRenderersProvider>,
    );
    expect(readShownOrder()).toEqual([expect.stringContaining("Read the config"), "shell:npm test", expect.stringContaining("Edited the import")]);
  });

  it("hands the package's row to a renderer that wraps it", () => {
    render(
      <TraceStepRenderersProvider
        renderers={[{ match: { toolName: "Edit" }, render: (_step, renderDefault) => <section data-host-step="wrapped">{renderDefault()}</section> }]}
      >
        <ToolStepGroup steps={STEPS} defaultOpen />
      </TraceStepRenderersProvider>,
    );
    const wrapper = document.querySelector("[data-host-step='wrapped']") as HTMLElement;
    expect(within(wrapper).getByTestId("trace-step").textContent).toContain("Edited the import");
  });

  it("draws every step itself outside a provider", () => {
    render(<ToolStepGroup steps={STEPS} defaultOpen />);
    expect(screen.getAllByTestId("trace-step")).toHaveLength(3);
    expect(document.querySelector("[data-host-step]")).toBeNull();
  });
});

describe("intermediate texts", () => {
  it("are left out by default", () => {
    render(<ToolStepGroup steps={STEPS} defaultOpen />);
    expect(screen.queryAllByTestId("trace-intermediate-text")).toHaveLength(0);
    expect(screen.getByTestId("trace-step-group-head").textContent).toContain("3 steps");
  });

  it("stand at their place between the steps with the prop, and the head still counts the steps", () => {
    render(<ToolStepGroup steps={STEPS} showIntermediateText defaultOpen />);
    expect(readShownOrder()).toEqual([
      expect.stringContaining("Read the config"),
      "text:The config names two hosts; I will check both.",
      expect.stringContaining("Ran the tests"),
      "text:One test fails; fixing the import.",
      expect.stringContaining("Edited the import"),
    ]);
    expect(screen.getByTestId("trace-step-group-head").textContent).toContain("3 steps");
  });

  it("follow the provider's option, which the prop overrides", () => {
    const { rerender } = render(
      <TraceStepRenderersProvider showIntermediateText>
        <ToolStepGroup steps={STEPS} defaultOpen />
      </TraceStepRenderersProvider>,
    );
    expect(screen.getAllByTestId("trace-intermediate-text")).toHaveLength(2);
    rerender(
      <TraceStepRenderersProvider showIntermediateText>
        <ToolStepGroup steps={STEPS} showIntermediateText={false} defaultOpen />
      </TraceStepRenderersProvider>,
    );
    expect(screen.queryAllByTestId("trace-intermediate-text")).toHaveLength(0);
  });

  it("show nothing in the summary view and mark a cut text", () => {
    const { rerender } = render(<ToolStepGroup steps={STEPS} viewMode="summary" showIntermediateText />);
    expect(screen.queryAllByTestId("trace-intermediate-text")).toHaveLength(0);
    rerender(<ToolStepGroup steps={[{ ...STEPS[1], isAssistantTextCut: true }, STEPS[2]]} showIntermediateText defaultOpen />);
    expect(screen.getByTestId("trace-intermediate-text").textContent).toBe("The config names two hosts; I will check both. …");
  });
});

describe("the chip of a step that changes data", () => {
  it("reads the text key by default and the host's words with changedFilesLabel", () => {
    const { rerender } = render(<StepFactsLine step={STEPS[4]} />);
    expect(screen.getByTestId("trace-step-effect-write").textContent).toBe("changes data");
    rerender(<StepFactsLine step={STEPS[4]} changedFilesLabel="edits files" />);
    expect(screen.getByTestId("trace-step-effect-write").textContent).toBe("edits files");
    // the other effects keep their words
    rerender(<StepFactsLine step={STEPS[0]} changedFilesLabel="edits files" />);
    expect(screen.getByTestId("trace-step-effect-read").textContent).toBe("reads");
  });

  it("reaches the open row through the group's prop and the provider", () => {
    const { rerender } = render(<ToolStepGroup steps={[STEPS[4]]} changedFilesLabel="edits files" defaultOpen />);
    fireEvent.click(screen.getByRole("button", { name: /Edited the import/ }));
    expect(screen.getByTestId("trace-step-effect-write").textContent).toBe("edits files");
    rerender(
      <TraceStepRenderersProvider changedFilesLabel="writes a file">
        <ToolStepGroup steps={[STEPS[4]]} defaultOpen />
      </TraceStepRenderersProvider>,
    );
    // the provider wraps the group anew: its row starts closed again
    fireEvent.click(screen.getByRole("button", { name: /Edited the import/ }));
    expect(screen.getByTestId("trace-step-effect-write").textContent).toBe("writes a file");
  });
});
