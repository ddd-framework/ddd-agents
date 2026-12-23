import type { ApiQueryOptions, ApiQueryResult } from "@mgamadeus/ddd-admin-ui/logic/pure";
import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentQualityApi } from "../quality/agent-quality-api";
import type { AgentQualityEvalRunSummary } from "../quality/agent-quality-types";
import { AgentQualityEvalRunScreen } from "../quality/AgentQualityEvalRunScreen";
import { createStaticAgentEvalsApi, type StaticAgentEvalsData, withEvalRunPolling } from "./agent-evals-api";
import { EVAL_RUN_POLLING_INTERVAL_MS } from "./agent-evals-format";
import type { AgentEvalRun, AgentEvalRunEstimate, AgentEvalRunResponse, AgentEvalSuitesResponse } from "./agent-evals-types";
import { AgentEvalRunScreen } from "./AgentEvalRunScreen";
import { AgentEvalRunStartScreen } from "./AgentEvalRunStartScreen";
import { AgentEvaluationScreen } from "./AgentEvaluationScreen";
import { EvalStopDialog } from "./EvalStopDialog";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;

const suites = (further: Partial<AgentEvalSuitesResponse> = {}): AgentEvalSuitesResponse => ({
  suites: {
    elements: [
      { suiteName: "alpha", taskKind: "tools", flavors: ["call"], isDefault: true, caseCount: 2, writingCaseCount: 1, cases: { elements: [{ caseId: "alpha.one" }, { caseId: "alpha.two", writes: true }] } },
      { suiteName: "beta", taskKind: "judged", flavors: ["judge"], isDefault: true, caseCount: 1, writingCaseCount: 0, cases: { elements: [{ caseId: "beta.one" }] } },
    ],
  },
  environment: { stage: "development", jobColumnsAvailable: true, usageLogEnabled: true, defaultModelName: "PROVIDER.MODEL_A", capPresetPercents: [10, 25, 50], defaultCaseRunCostInUSD: 1, estimateTolerancePercent: 5 },
  activeRun: null,
  ...further,
});

const estimateOf = (further: Partial<AgentEvalRunEstimate> = {}): AgentEvalRunEstimate => ({
  plannedCaseRuns: 2,
  writingCaseRuns: 1,
  skippedCaseRuns: 0,
  costInUSD: 27.67,
  rangeMinInUSD: null,
  rangeMaxInUSD: null,
  rangeRunCount: 0,
  estimatedSeconds: 1080,
  isHistoryReadable: true,
  stage: "development",
  lines: {
    elements: [
      { part: "AGENT", modelName: "PROVIDER.MODEL_A", caseRuns: 2, unitCostInUSD: 12, costInUSD: 24, unitSource: "MIXED", measuredCaseRuns: 1, assumedCaseRuns: 1 },
      { part: "DECISION_MODEL", caseRuns: 2, costInUSD: 3.67, unitSource: "DEFAULT", defaultCaseRuns: 2 },
    ],
  },
  capPresets: { elements: [{ percentAboveEstimate: 10, capInUSD: 30.44 }, { percentAboveEstimate: 25, capInUSD: 34.59 }] },
  blockers: { elements: [] },
  ...further,
});

const evalsApi = (further: StaticAgentEvalsData = {}) =>
  createStaticAgentEvalsApi({
    suites: () => suites(),
    activeRun: () => ({ evalRun: null }),
    estimate: () => ({ estimate: estimateOf() }),
    ...further,
  });

const chooseSuiteAndWaitForEstimate = async (container: HTMLElement) => {
  fireEvent.click(container.querySelector("[data-suite='alpha'] button[role='checkbox']") as HTMLElement);
  await screen.findByText("What this run costs");
  await waitFor(() => expect(container.querySelector("[data-slot='eval-cost-total']")).toBeTruthy());
};

const continueButton = (container: HTMLElement) => container.querySelector("[data-slot='agent-eval-start-continue']") as HTMLButtonElement;
const blockerCodes = (container: HTMLElement) => [...container.querySelectorAll("[data-slot='agent-eval-start-blockers'] [data-blocker]")].map((item) => item.getAttribute("data-blocker"));

describe("AgentEvalRunStartScreen", () => {
  it("shows the estimate with its parts and assumed units, and blocks the start without a cap", async () => {
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi()} agentName="Nova" estimateDelayMs={0} />));
    await chooseSuiteAndWaitForEstimate(container);
    const breakdown = container.querySelector("[data-slot='agent-eval-start-estimate'] [data-slot='eval-cost-breakdown']") as HTMLElement;
    expect([...breakdown.querySelectorAll("[data-slot='eval-cost-line']")].map((line) => line.getAttribute("data-part"))).toEqual(["AGENT", "DECISION_MODEL"]);
    expect(breakdown.textContent).toContain("Nova on PROVIDER.MODEL_A");
    expect(breakdown.querySelector("[data-unit='assumed']")?.textContent).toBe("1 assumed");
    expect(breakdown.querySelector("[data-unit='default']")?.textContent).toBe("2 at the default unit");
    expect(blockerCodes(container)).toEqual(["cap_missing"]);
    expect(continueButton(container).disabled).toBe(true);
  });

  it("blocks a cap below the estimate and lets a preset lift it", async () => {
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi()} estimateDelayMs={0} />));
    await chooseSuiteAndWaitForEstimate(container);
    fireEvent.change(container.querySelector("[data-slot='agent-eval-start-cap-input']") as HTMLInputElement, { target: { value: "20" } });
    expect(blockerCodes(container)).toEqual(["cap_below_estimate"]);
    expect(container.textContent).toContain("The estimate is above the cap.");
    expect(continueButton(container).disabled).toBe(true);
    fireEvent.click(container.querySelectorAll("[data-slot='agent-eval-start-cap-preset']")[1] as HTMLElement);
    expect((container.querySelector("[data-slot='agent-eval-start-cap-input']") as HTMLInputElement).value).toBe("34.59");
    expect(blockerCodes(container)).toEqual([]);
    expect(continueButton(container).disabled).toBe(false);
  });

  it("offers no cap above the highest cap allowed and blocks a typed cap above it", async () => {
    const api = evalsApi({
      suites: () => suites({ environment: { ...suites().environment, maxCapInUSD: 32 } }),
      estimate: () => ({ estimate: estimateOf({ maxCapInUSD: 32, capPresets: { elements: [{ percentAboveEstimate: 10, capInUSD: 30.44 }, { percentAboveEstimate: 15, capInUSD: 32 }] } }) }),
    });
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={api} estimateDelayMs={0} />));
    await chooseSuiteAndWaitForEstimate(container);
    expect([...container.querySelectorAll("[data-slot='agent-eval-start-cap-preset']")].map((preset) => preset.textContent)).toHaveLength(2);
    expect(container.querySelector("[data-slot='agent-eval-start-cap-maximum']")?.textContent).toContain("Highest cap allowed here");
    fireEvent.change(container.querySelector("[data-slot='agent-eval-start-cap-input']") as HTMLInputElement, { target: { value: "51" } });
    expect(blockerCodes(container)).toEqual(["cap_above_maximum"]);
    expect(continueButton(container).disabled).toBe(true);
  });

  it("shows no preset when the estimate is above the highest cap allowed", async () => {
    const api = evalsApi({
      estimate: () => ({
        estimate: estimateOf({ costInUSD: 46, maxCapInUSD: 5, capPresets: { elements: [] }, blockers: { elements: [{ code: "estimate_above_maximum_cap", message: "above" }] } }),
      }),
    });
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={api} estimateDelayMs={0} />));
    await chooseSuiteAndWaitForEstimate(container);
    expect(container.querySelectorAll("[data-slot='agent-eval-start-cap-preset']")).toHaveLength(0);
    expect(blockerCodes(container)).toContain("estimate_above_maximum_cap");
    expect(continueButton(container).disabled).toBe(true);
  });

  it("confirms with every line, sends the confirmed estimate and shows a 409 as the already-running banner", async () => {
    const startRun = vi.fn(() => {
      throw { status: 409, data: { error: "Another run is running.", refusalCode: "eval_run_already_running", evalRunId: 3421, origin: "ADMIN", startedByAccountId: 7, startedAt: "2026-12-21 09:12:04", status: "RUNNING" } };
    });
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi({ startRun })} estimateDelayMs={0} buildEvalRunHref={(id) => `/evals/runs/${id}`} describeAccount={() => "Ann"} />));
    await chooseSuiteAndWaitForEstimate(container);
    fireEvent.change(container.querySelector("[data-slot='agent-eval-start-cap-input']") as HTMLInputElement, { target: { value: "35" } });
    fireEvent.click(continueButton(container));
    const confirmation = await waitFor(() => document.querySelector("[data-slot='agent-eval-run-confirmation']") as HTMLElement);
    expect(confirmation.textContent).toContain("Cap US$35.00.");
    expect(confirmation.querySelectorAll("[data-slot='eval-cost-line']")).toHaveLength(2);
    await act(async () => {
      fireEvent.click(screen.getByRole("button", { name: "Start run · about US$27.67" }));
    });
    expect(startRun).toHaveBeenCalledWith({ selection: expect.objectContaining({ suites: ["alpha"] }), maxCostInUSD: 35, confirmedEstimatedCostInUSD: 27.67, followUpOfEvalRunId: null });
    await screen.findByText("Run #3421 is already running.");
    expect(screen.getByRole("link", { name: "View running run" }).getAttribute("href")).toBe("/evals/runs/3421");
    expect(blockerCodes(container)).toContain("already_running");
    expect(continueButton(container).disabled).toBe(true);
  });

  it("prepares a follow-up from its reference, not from the URL's selection", async () => {
    const followUpSelection = vi.fn(() => ({ kind: "REST", caseRunCount: 2, followUpOfEvalRunId: 3419, selection: { suites: ["alpha"], caseRuns: { elements: [{ suite: "alpha", caseId: "alpha.one", flavor: "call" }, { suite: "alpha", caseId: "alpha.two", flavor: "call" }] } } }));
    const estimate = vi.fn(() => ({ estimate: estimateOf() }));
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi({ followUpSelection, estimate })} followUp={{ kind: "REST", evalRunId: 3419 }} estimateDelayMs={0} />));
    await waitFor(() => expect(container.querySelector("[data-slot='agent-eval-start-follow-up']")?.textContent).toContain("Rest of run #3419 · 2 chosen case runs"));
    expect(followUpSelection).toHaveBeenCalledWith({ kind: "REST", evalRunId: 3419 });
    await waitFor(() => expect(estimate).toHaveBeenCalled());
    expect(estimate.mock.calls.at(-1)?.[0]).toMatchObject({ selection: { caseRuns: { elements: [{ caseId: "alpha.one" }, { caseId: "alpha.two" }] } } });
    expect(container.querySelector("[data-slot='agent-eval-start-models']")).toBeNull();
  });

  it("states why a follow-up has nothing to prepare instead of opening empty", async () => {
    const followUpSelection = vi.fn(() => ({ kind: "REPEAT", caseRunCount: 0, emptyReasonCode: "no_cases", emptyReason: "This eval run stored no case runs: there is nothing to repeat.", followUpOfEvalRunId: 3419, selection: { caseRuns: { elements: [] } } }));
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi({ followUpSelection })} followUp={{ kind: "REPEAT", evalRunId: 3419 }} estimateDelayMs={0} />));
    await waitFor(() => expect(container.querySelector("[data-slot='agent-eval-start-follow-up-empty']")?.textContent).toContain("Repeat of run #3419"));
    expect(container.querySelector("[data-slot='agent-eval-follow-up-empty']")?.getAttribute("data-reason")).toBe("no_cases");
    expect(container.textContent).toContain("This eval run stored no case runs: there is nothing to repeat.");
    expect(container.querySelector("[data-slot='agent-eval-start-follow-up']")).toBeNull();
  });

  it("locks the start while the cost log is off", async () => {
    const { container } = render(withProviders(<AgentEvalRunStartScreen evalsApi={evalsApi({ suites: () => suites({ environment: { usageLogEnabled: false, jobColumnsAvailable: true } }) })} usageLogSettingsHref="/settings" estimateDelayMs={0} />));
    expect(screen.getAllByText("Start locked: the cost log is off.").length).toBeGreaterThan(0);
    expect(screen.getByRole("link", { name: "To the settings" }).getAttribute("href")).toBe("/settings");
    await chooseSuiteAndWaitForEstimate(container);
    expect(blockerCodes(container)).toContain("usage_log_off");
  });
});

const runningRun = (further: Partial<AgentEvalRun> = {}): AgentEvalRun => ({
  id: 3421,
  suiteLabel: "first-run",
  status: "RUNNING",
  origin: "ADMIN",
  startedByAccountId: 7,
  startedAt: "2026-12-21 09:12:04",
  maxCostInUSD: 35,
  estimatedCostInUSD: 27.67,
  casesPlanned: 84,
  selection: { suites: ["alpha", "beta"] },
  progress: {
    casesPlanned: 84,
    casesFinished: 51,
    casesPassed: 47,
    casesFailed: 3,
    casesErrored: 1,
    casesRunning: 6,
    casesQueued: 27,
    costSoFarInUSD: 14.33,
    chargedCostInUSD: 0,
    projectedCostInUSD: 26.9,
    runningCaseRuns: { elements: [{ suite: "alpha", caseId: "alpha.two", modelName: "PROVIDER.MODEL_A", flavor: "call" }, { suite: "beta", caseId: "beta.one", modelName: "PROVIDER.MODEL_A", flavor: "judge" }] },
    runCosts: { agentCostUsd: 12.78, judgeCostUsd: 1.06, simulatedOwnerCostUsd: 0.33, decisionModelCostUsd: 0.11, otherCostUsd: 0.05 },
  },
  ...further,
});

const summaryOf = (further: Partial<AgentQualityEvalRunSummary> = {}): AgentQualityEvalRunSummary => ({ evalRunId: 3421, suiteLabel: "first-run", startedAt: "2026-12-21 09:12:04", casesTotal: 51, casesJudged: 51, casesPassed: 47, casesFailed: 3, casesErrored: 1, ...further });

const qualityApi = (summary: AgentQualityEvalRunSummary = summaryOf()) =>
  createStaticAgentQualityApi({ evalRun: () => ({ evalRun: summary, caseCount: 1, cases: { elements: [{ id: 40129, caseId: "alpha.one", suiteName: "alpha", modelName: "PROVIDER.MODEL_A", verdict: "FAIL", findings: "Refused instead of shortening." }] } }) });

describe("AgentEvalRunScreen", () => {
  it("shows a running run with its progress, cost against the cap and running case runs", () => {
    const { container } = render(withProviders(<AgentEvalRunScreen qualityApi={qualityApi()} evalsApi={evalsApi({ runProgress: () => ({ evalRun: runningRun() }) })} evalRunId={3421} agentName="Nova" />));
    expect(container.querySelector("[data-slot='agent-quality-eval-run-screen']")?.getAttribute("data-run-status")).toBe("RUNNING");
    expect(container.textContent).toContain("51 of 84");
    expect(container.querySelector("[data-slot='eval-cap-meter']")?.textContent).toContain("of US$35.00 cap");
    expect(container.textContent).toContain("Projection US$26.90");
    expect(container.querySelectorAll("[data-slot='agent-eval-running-case-run']")).toHaveLength(2);
    expect(screen.getByRole("button", { name: "Stop run" })).toBeTruthy();
  });

  it("names why an ended run ended and links the rest run and the repeat to the start screen", () => {
    const capReached = runningRun({ status: "FINISHED", endReason: "CAP_REACHED", progress: null, casesPlanned: 906, casesPassed: 89, casesFailed: 3, casesErrored: 1, casesNotRun: 813, totalCostInUSD: 20.06, maxCostInUSD: 20 });
    const { container } = render(
      withProviders(
        <AgentEvalRunScreen
          qualityApi={qualityApi(summaryOf({ status: "FINISHED", endReason: "CAP_REACHED", casesNotRun: 813 }))}
          evalsApi={evalsApi({ runProgress: () => ({ evalRun: capReached }) })}
          evalRunId={3421}
          buildEvalRunStartHref={(followUp) => `/evals/start?followUpKind=${followUp.kind}&followUpOf=${followUp.kind === "CASE" ? followUp.evalCaseId : followUp.evalRunId}`}
        />,
      ),
    );
    expect(container.querySelector("[data-slot='agent-eval-run-outcome']")?.getAttribute("data-outcome")).toBe("CAP_REACHED");
    expect(container.textContent).toContain("Cap of US$20.00 reached after 93 of 906 case runs.");
    expect(container.textContent).toContain("US$0.06 over the cap");
    expect(screen.getByRole("link", { name: "Prepare rest run · 813 case runs" }).getAttribute("href")).toBe("/evals/start?followUpKind=REST&followUpOf=3421");
    expect(screen.getByRole("link", { name: "Prepare repeat · 4 case runs" }).getAttribute("href")).toBe("/evals/start?followUpKind=REPEAT&followUpOf=3421");
    expect(screen.getByRole("link", { name: "Prepare repeat" }).getAttribute("href")).toBe("/evals/start?followUpKind=CASE&followUpOf=40129");
    expect(screen.queryByRole("button", { name: "Stop run" })).toBeNull();
  });

  it("disables \"Prepare repeat\" with the reason when the repeat names no case run", () => {
    const ended = runningRun({ status: "FINISHED", endReason: "CAP_REACHED", progress: null, casesPlanned: 906, casesPassed: 89, casesFailed: 3, casesErrored: 1, casesNotRun: 813, totalCostInUSD: 20.06, maxCostInUSD: 20 });
    const followUpSelection = vi.fn(() => ({ kind: "REPEAT", caseRunCount: 0, emptyReasonCode: "cases_without_suite", emptyReason: null, followUpOfEvalRunId: 3421, selection: { caseRuns: { elements: [] } } }));
    const { container } = render(
      withProviders(
        <AgentEvalRunScreen
          qualityApi={qualityApi(summaryOf({ status: "FINISHED", endReason: "CAP_REACHED", casesNotRun: 813 }))}
          evalsApi={evalsApi({ runProgress: () => ({ evalRun: ended }), followUpSelection })}
          evalRunId={3421}
          buildEvalRunStartHref={(followUp) => `/evals/start?followUpKind=${followUp.kind}&followUpOf=${followUp.kind === "CASE" ? followUp.evalCaseId : followUp.evalRunId}`}
        />,
      ),
    );
    expect(followUpSelection).toHaveBeenCalledWith({ kind: "REPEAT", evalRunId: 3421 });
    expect(screen.queryByRole("link", { name: "Prepare repeat · 4 case runs" })).toBeNull();
    const unavailable = container.querySelector("[data-slot='agent-eval-run-repeat-unavailable']");
    expect((unavailable?.querySelector("button") as HTMLButtonElement | null)?.disabled).toBe(true);
    expect(unavailable?.textContent).toContain("Nothing to repeat: no case run of this run can be assigned to a suite.");
    expect(screen.getByRole("link", { name: "Prepare rest run · 813 case runs" })).toBeTruthy();
  });

  it("shows a stopped run's cost once, counts only judged case runs as finished and names the run kind, not the command", () => {
    const stopped = runningRun({
      id: 3538,
      suiteLabel: null,
      command: "app:agent:eval-suite",
      status: "STOPPED",
      endReason: "STOPPED_BY_USER",
      progress: null,
      casesPlanned: 263,
      casesPassed: 12,
      casesFailed: 1,
      casesNotRun: 250,
      maxCostInUSD: 6.35,
      totalCostInUSD: 4.053246,
      runCosts: { agentCostUsd: 0.04, otherCostUsd: 0.013246, chargedCostUsd: 4 },
    });
    const { container } = render(
      withProviders(
        <AgentEvalRunScreen
          qualityApi={qualityApi(summaryOf({ evalRunId: 3538, suiteLabel: null, command: "app:agent:eval-suite", status: "STOPPED", endReason: "STOPPED_BY_USER", casesTotal: 263, casesJudged: 13, casesPassed: 12, casesFailed: 1, casesErrored: 0, casesNotRun: 250, totalCostInUSD: 4.053246 }))}
          evalsApi={evalsApi({ runProgress: () => ({ evalRun: stopped }) })}
          evalRunId={3538}
          buildEvalRunStartHref={(followUp) => `/evals/start?followUpKind=${followUp.kind}`}
        />,
      ),
    );
    expect(container.textContent).toContain("Stopped after 13 of 263 case runs.");
    expect(container.textContent).toContain("250 case runs did not run");
    const meter = container.querySelector("[data-slot='agent-eval-run-cost'] [data-slot='eval-cap-meter']") as HTMLElement;
    expect(meter.textContent).toContain("US$4.05");
    expect(meter.textContent).not.toContain("US$8.05");
    expect(container.textContent).not.toContain("over the cap");
    expect(container.textContent).toContain("Evaluation suites");
    expect(container.textContent).not.toContain("app:agent:eval-suite");
    expect(screen.getByRole("link", { name: "Prepare rest run · 250 case runs" })).toBeTruthy();
  });

  it("keeps AgentQualityEvalRunScreen working on the quality api alone", () => {
    const { container } = render(withProviders(<AgentQualityEvalRunScreen api={qualityApi(summaryOf({ status: "FINISHED", casesFailed: 0, casesErrored: 0, casesPassed: 51 }))} evalRunId={3421} />));
    expect(screen.getByRole("heading", { name: "first-run" })).toBeTruthy();
    expect(container.querySelector("[data-slot='agent-eval-run-outcome']")?.getAttribute("data-outcome")).toBe("GREEN");
    expect(screen.queryByRole("button", { name: "Stop run" })).toBeNull();
  });
});

describe("eval run polling", () => {
  it("polls the progress while the run is active and stops at a final status", () => {
    let answer: AgentEvalRunResponse = { evalRun: runningRun() };
    const optionsSeen: (ApiQueryOptions | undefined)[] = [];
    const rawHook = (_arg: { evalRunId: number }, options?: ApiQueryOptions): ApiQueryResult<AgentEvalRunResponse> => {
      optionsSeen.push(options);
      return { data: answer, isLoading: false, isFetching: false, isSuccess: true, isError: false, refetch: () => undefined };
    };
    const usePolledProgress = withEvalRunPolling(rawHook, (data) => data?.evalRun);
    const Probe = () => {
      usePolledProgress({ evalRunId: 3421 });
      return null;
    };
    const { rerender } = render(<Probe />);
    expect(optionsSeen.at(-1)?.pollingInterval).toBe(EVAL_RUN_POLLING_INTERVAL_MS);
    answer = { evalRun: runningRun({ status: "STOPPING" }) };
    rerender(<Probe />);
    expect(optionsSeen.at(-1)?.pollingInterval).toBe(EVAL_RUN_POLLING_INTERVAL_MS);
    answer = { evalRun: runningRun({ status: "STOPPED", endReason: "STOPPED_BY_USER" }) };
    rerender(<Probe />);
    rerender(<Probe />);
    expect(optionsSeen.at(-1)?.pollingInterval).toBe(0);
  });
});

describe("EvalStopDialog", () => {
  it("asks first with what ends and what finishes, and stops only after the confirmation", async () => {
    const onStop = vi.fn();
    render(withProviders(<EvalStopDialog run={runningRun()} onStop={onStop} writingRunningCaseRuns={1} />));
    fireEvent.click(screen.getByRole("button", { name: "Stop run" }));
    const facts = await waitFor(() => document.querySelector("[data-slot='eval-stop-dialog-facts']") as HTMLElement);
    expect(screen.getByText("Stop run #3421?")).toBeTruthy();
    expect(facts.textContent).toContain("51 finished case runs stay saved");
    expect(facts.textContent).toContain("5 running case runs end at once");
    expect(facts.textContent).toContain("1 running case run writes: it finishes and restores its state");
    expect(facts.textContent).toContain("27 waiting case runs no longer start");
    fireEvent.click(screen.getByRole("button", { name: "Keep running" }));
    await waitFor(() => expect(document.querySelector("[data-slot='eval-stop-dialog-facts']")).toBeNull());
    expect(onStop).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole("button", { name: "Stop run" }));
    await waitFor(() => expect(document.querySelector("[data-slot='eval-stop-dialog-facts']")).toBeTruthy());
    await act(async () => {
      fireEvent.click(screen.getAllByRole("button", { name: "Stop run" }).at(-1) as HTMLElement);
    });
    expect(onStop).toHaveBeenCalledTimes(1);
  });

  it("cancels a start that is still being prepared", async () => {
    render(withProviders(<EvalStopDialog run={runningRun({ status: "PREPARING", progress: null })} onStop={() => {}} />));
    fireEvent.click(screen.getByRole("button", { name: "Cancel start" }));
    await screen.findByText("Cancel the start of run #3421?");
    expect(screen.getByText("Nothing has run and nothing was charged yet. The run ends as cancelled.")).toBeTruthy();
  });
});

describe("AgentEvaluationScreen", () => {
  it("lists the runs with state, starter and cost, and locks the start while a run runs", () => {
    const quality = createStaticAgentQualityApi({
      evalRuns: () => ({
        evalRuns: [
          summaryOf({ evalRunId: 3421, status: "RUNNING", origin: "ADMIN", startedByAccountId: 7, totalCostInUSD: 14.33, maxCostInUSD: 35 }),
          summaryOf({ evalRunId: 3418, suiteLabel: "standard", status: "FINISHED", origin: "CONSOLE", casesFailed: 34, casesJudged: 2136, casesPassed: 2102, totalCostInUSD: 56.9 }),
        ],
      }),
    });
    const { container } = render(
      withProviders(<AgentEvaluationScreen qualityApi={quality} evalsApi={evalsApi({ activeRun: () => ({ evalRun: runningRun() }) })} evalRunStartHref="/evals/start" buildEvalRunHref={(id) => `/evals/runs/${id}`} describeAccount={() => "Ann"} />),
    );
    expect([...container.querySelectorAll("[data-slot='agent-evaluation-run']")].map((row) => [row.getAttribute("data-eval-run"), row.getAttribute("data-outcome")])).toEqual([
      ["3421", "RUNNING"],
      ["3418", "NOT_GREEN"],
    ]);
    expect(container.textContent).toContain("Ann");
    expect(container.textContent).toContain("Console");
    expect(container.textContent).toContain("US$56.90");
    expect((container.querySelector("[data-slot='agent-evaluation-start']") as HTMLButtonElement).disabled).toBe(true);
    expect(container.textContent).toContain("Locked while run #3421 is running.");
    expect(container.querySelector("[data-slot='agent-evaluation-active-run']")).toBeTruthy();
  });

  it("lines the run columns up under one head and names a run without a label once", () => {
    const quality = createStaticAgentQualityApi({
      evalRuns: () => ({
        evalRuns: [
          summaryOf({ evalRunId: 3537, suiteLabel: null, status: "RUNNING", casesJudged: 0, casesPassed: 0, casesFailed: 0, casesErrored: 0, totalCostInUSD: 0.01 }),
          summaryOf({ evalRunId: 3536, suiteLabel: null, status: "FINISHED", casesJudged: 0, casesPassed: 0, casesFailed: 0, casesErrored: 0, totalCostInUSD: 0.03 }),
          summaryOf({ evalRunId: 3418, suiteLabel: "standard", status: "FINISHED", totalCostInUSD: 56.9 }),
        ],
      }),
    });
    const { container } = render(withProviders(<AgentEvaluationScreen qualityApi={quality} evalsApi={evalsApi()} />));
    const head = container.querySelectorAll("[data-slot='agent-evaluation-runs-head']");
    expect(head).toHaveLength(1);
    const rows = [...container.querySelectorAll("[data-slot='agent-evaluation-run']")];
    const columnsOf = (element: Element) => [...element.classList].find((name) => name.startsWith("sm:grid-cols-"));
    expect(rows.every((row) => columnsOf(row) === columnsOf(head[0] as Element))).toBe(true);
    expect(columnsOf(head[0] as Element)).not.toContain("auto");
    const withoutLabel = rows[1] as HTMLElement;
    expect(withoutLabel.textContent?.match(/3536/g)).toHaveLength(1);
    expect(withoutLabel.textContent).toContain("Run #3536");
    expect(rows[2]?.textContent).toContain("#3418");
    expect(rows[0]?.textContent).toContain("No case run judged yet.");
    expect(withoutLabel.textContent).toContain("No case run was judged.");
    expect(container.textContent).not.toContain("no judged case");
  });

  it("names the active run without a label once", () => {
    const { container } = render(withProviders(<AgentEvaluationScreen qualityApi={createStaticAgentQualityApi({ evalRuns: () => ({ evalRuns: [] }) })} evalsApi={evalsApi({ activeRun: () => ({ evalRun: runningRun({ suiteLabel: null }) }) })} />));
    const card = container.querySelector("[data-slot='agent-evaluation-active-run']") as HTMLElement;
    expect(card.textContent?.match(/Run #3421/g)).toHaveLength(1);
  });

  it("explains a run and the first estimate when there is none yet", () => {
    const { container } = render(withProviders(<AgentEvaluationScreen qualityApi={createStaticAgentQualityApi({ evalRuns: () => ({ evalRuns: [] }) })} evalsApi={evalsApi()} agentName="Nova" evalRunStartHref="/evals/start" />));
    const empty = container.querySelector("[data-slot='agent-evaluation-empty']") as HTMLElement;
    expect(empty.textContent).toContain("A run sends Nova through fixed cases");
    expect(empty.textContent).toContain("2 suites with 3 cases found.");
    expect(empty.textContent).toContain("default of US$1.00 per case run");
    expect(screen.getByRole("link", { name: "Prepare first run" }).getAttribute("href")).toBe("/evals/start");
  });
});
