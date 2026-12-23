import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { act, fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentQualityApi, type StaticAgentQualityData } from "./agent-quality-api";
import type { AgentQualityEvalRunSummary } from "./agent-quality-types";
import { AgentQualityEvalRunScreen } from "./AgentQualityEvalRunScreen";
import { AgentQualityScreen } from "./AgentQualityScreen";
import { SaveAsEvalCaseDialog } from "./SaveAsEvalCaseDialog";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;

const run = (evalRunId: number, further: Partial<AgentQualityEvalRunSummary> = {}): AgentQualityEvalRunSummary => ({
  evalRunId,
  suiteLabel: `suite-${evalRunId}`,
  command: "app:agent:eval-tools",
  startedAt: "2026-11-27 11:29:37",
  durationSeconds: 263,
  casesTotal: 3,
  casesJudged: 3,
  casesPassed: 2,
  casesFailed: 1,
  casesErrored: 0,
  passRate: 0.6667,
  isGreen: false,
  runOptionsJson: '{"model":"PROVIDER.MODEL_A"}',
  ...further,
});

const qualityApi = (further: StaticAgentQualityData = {}) =>
  createStaticAgentQualityApi({
    summary: () => ({
      summary: {
        figures: { conversationsWithFailureCount: 5, toolTimeoutCount: 0, turnCount: 265, abortedTurnCount: 2, expiredTurnCount: 1 },
        previousFigures: { conversationsWithFailureCount: 1, toolTimeoutCount: 0, turnCount: 77, abortedTurnCount: 0, expiredTurnCount: 0 },
        stuckRunCount: 1,
        stuckAfterSeconds: 300,
        purposeRunCount: 84,
        finishedPurposeRunCount: 33,
        purposeFinishRate: 0.3929,
        latestEvalRun: run(2246, { casesPassed: 3, casesFailed: 0, isGreen: true }),
        isSatisfactionCaptured: false,
        unavailableParts: [],
      },
    }),
    failures: () => ({
      rangeFrom: "2026-11-22",
      rangeTo: "2026-11-28",
      isTruncated: true,
      unavailableParts: ["stuckRuns"],
      failures: { elements: [
        { kind: "REFUSED_BY_GATE", toolName: "sendMail", count: 14, latestConversationId: 31031, latestConversationTitle: "Test mail", latestAt: "2026-11-27 15:03:14" },
        { kind: "REFUSED_BY_GATE", toolName: "postChatMessage", count: 3, latestConversationId: 24661, latestAt: "2026-11-25 02:17:56" },
        { kind: "MODEL_ERROR", modelName: "PROVIDER.MODEL_A", count: 2, latestConversationId: 30387, latestConversationTitle: "Deck", latestAt: "2026-11-26 16:40:11" },
      ] },
    }),
    evalRuns: ({ offset }) => ({ evalRuns: (offset ?? 0) === 0 ? [run(2246), run(2245), run(2244)] : [run(2243)] }),
    evalRun: ({ evalRunId, verdicts }) => ({
      evalRun: run(evalRunId),
      caseCount: (verdicts ?? []).length === 0 ? 3 : 1,
      cases: {
        elements: [
          { id: 1, caseId: "older.noCause.de", suiteName: "support", fixtureName: "older.json", modelName: "PROVIDER.MODEL_A", flavor: "judge", aiConversationId: 31063, verdict: "FAIL", findings: "Did not name the cause.\nAsked twice.", wallSeconds: 48, modelCalls: 6, toolCalls: 4, costUsd: 0.21 },
          ...((verdicts ?? []).length === 0 ? [{ id: 2, caseId: "older.knownIssue.de", verdict: "PASS", wallSeconds: 30 }] : []),
        ],
      },
    }),
    ...further,
  });

describe("AgentQualityScreen", () => {
  it("names the kind of the newest run instead of its command, and a run without a judged case in a full sentence", () => {
    const { container } = render(
      withProviders(
        <AgentQualityScreen
          api={qualityApi({
            summary: () => ({ summary: { figures: {}, latestEvalRun: run(3537, { suiteLabel: null, command: "app:agent:eval-suite", casesJudged: 0, casesPassed: 0 }), unavailableParts: [] } }),
            evalRuns: () => ({ evalRuns: [run(3537, { status: "RUNNING", casesJudged: 0, casesPassed: 0, casesFailed: 0 }), run(3536, { status: "FINISHED", casesJudged: 0, casesPassed: 0, casesFailed: 0 })] }),
          })}
        />,
      ),
    );
    expect(container.textContent).toContain("Evaluation suites");
    expect(container.textContent).not.toContain("app:agent:eval-suite");
    expect(container.textContent).toContain("No case run judged yet.");
    expect(container.textContent).toContain("No case run was judged.");
    expect(container.textContent).not.toContain("no judged case");
  });

  it("draws the host's block under the page head, before its own figures", () => {
    const { container } = render(withProviders(<AgentQualityScreen api={qualityApi()} belowHeader={<nav data-testid="host-tabs">Tabs</nav>} />));
    const slot = container.querySelector("[data-slot='screen-below-header']");
    expect(slot?.querySelector("[data-testid='host-tabs']")).toBeTruthy();
    const heading = screen.getByRole("heading", { name: "Quality" });
    expect(heading.compareDocumentPosition(slot as Node) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect((slot as Node).compareDocumentPosition(screen.getByText("Conversations with a failure")) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it("shows the figures of the period, the ratings as not captured, and the stuck runs", () => {
    const { container } = render(withProviders(<AgentQualityScreen api={qualityApi()} />));
    expect(screen.getByText("Conversations with a failure")).toBeTruthy();
    expect(screen.getByText("Not captured")).toBeTruthy();
    expect(screen.getByText("2 aborted · 1 expired")).toBeTruthy();
    expect(screen.getByText("3 / 3")).toBeTruthy();
    expect(container.textContent).toContain("1 conversation is marked as running without a heartbeat.");
  });

  it("groups the failures by kind and links each line to its newest conversation", () => {
    const { container } = render(withProviders(<AgentQualityScreen api={qualityApi()} buildConversationHref={(id) => `/conversations/${id}`} />));
    const card = container.querySelector("[data-slot='agent-quality-failures']") as HTMLElement;
    expect([...card.querySelectorAll("[data-slot='agent-quality-failure-kind']")].map((row) => [row.getAttribute("data-kind"), row.querySelectorAll("td")[1]?.textContent])).toEqual([
      ["REFUSED_BY_GATE", "17"],
      ["MODEL_ERROR", "2"],
    ]);
    expect(card.querySelectorAll("[data-slot='agent-quality-failure']")).toHaveLength(3);
    expect(within(card).getByRole("link", { name: "Test mail" }).getAttribute("href")).toBe("/conversations/31031");
    expect(within(card).getByRole("link", { name: "Conversation #24661" })).toBeTruthy();
    expect(card.textContent).toContain("the counts are a lower bound");
    expect(card.textContent).toContain("Not readable in this period: stuck runs.");
  });

  it("pages through the evaluation runs and links a run to its screen", () => {
    const { container } = render(withProviders(<AgentQualityScreen api={qualityApi()} evalRunsPageSize={2} buildEvalRunHref={(id) => `/quality/eval-runs/${id}`} />));
    const runsOf = () => [...container.querySelectorAll("[data-slot='agent-quality-eval-run']")].map((line) => line.getAttribute("data-eval-run"));
    expect(runsOf()).toEqual(["2246", "2245"]);
    expect(screen.getByRole("link", { name: "suite-2246" }).getAttribute("href")).toBe("/quality/eval-runs/2246");
    expect((screen.getByRole("button", { name: "Newer" }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole("button", { name: "Older" }));
    expect(runsOf()).toEqual(["2243"]);
    expect((screen.getByRole("button", { name: "Older" }) as HTMLButtonElement).disabled).toBe(true);
  });

  it("says so when the period holds no failure", () => {
    render(withProviders(<AgentQualityScreen api={qualityApi({ failures: () => ({ failures: { elements: [] }, isTruncated: false, unavailableParts: [] }) })} />));
    expect(screen.getByText("No failure in this period.")).toBeTruthy();
  });
});

describe("AgentQualityEvalRunScreen", () => {
  it("lists the cases of a run with verdict, findings and conversation, and filters by verdict", () => {
    const { container } = render(withProviders(<AgentQualityEvalRunScreen api={qualityApi()} evalRunId={2246} buildConversationHref={(id) => `/conversations/${id}`} />));
    const casesOf = () => [...container.querySelectorAll("[data-slot='agent-quality-eval-case']")].map((row) => row.getAttribute("data-verdict"));
    expect(screen.getByRole("heading", { name: "suite-2246" })).toBeTruthy();
    expect(casesOf()).toEqual(["FAIL", "PASS"]);
    expect(container.textContent).toContain("Did not name the cause.");
    expect(screen.getByRole("link", { name: "#31063" }).getAttribute("href")).toBe("/conversations/31063");
    fireEvent.click(screen.getByRole("radio", { name: "Failed or broken" }));
    expect(casesOf()).toEqual(["FAIL"]);
  });
});

describe("SaveAsEvalCaseDialog", () => {
  it("asks for the draft when it opens and shows the case with its download", async () => {
    const draftEvalCase = vi.fn(() => ({
      evalCase: { caseId: "conversation.31063.turn.4", conversationId: 31063, prompt: "Why is my ride missing?", skillNames: ["Support.Replies"], toolNames: ["getSupportTicketSituation"], caseJson: '{"id":"conversation.31063.turn.4"}', fixtureJson: '{"cases":[{"id":"conversation.31063.turn.4"}]}' },
    }));
    await act(async () => {
      render(withProviders(<SaveAsEvalCaseDialog api={qualityApi({ draftEvalCase })} conversationId={31063} messageId={168716} open onOpenChange={() => {}} />));
    });
    expect(draftEvalCase).toHaveBeenCalledTimes(1);
    expect(draftEvalCase).toHaveBeenCalledWith({ conversationId: 31063, messageId: 168716, messageIndex: undefined });
    const dialog = document.querySelector("[data-slot='save-as-eval-case-dialog']") as HTMLElement;
    expect(dialog.textContent).toContain("Why is my ride missing?");
    expect(dialog.textContent).toContain("Support.Replies");
    expect(dialog.textContent).toContain('{"id":"conversation.31063.turn.4"}');
    expect((dialog.querySelector("[data-slot='save-as-eval-case-download']") as HTMLButtonElement).disabled).toBe(false);
  });

  it("does not ask while it is closed, and names a failed draft", async () => {
    const draftEvalCase = vi.fn(() => {
      throw { status: 404, data: { error: "The message is not part of the conversation." } };
    });
    const closed = render(withProviders(<SaveAsEvalCaseDialog api={qualityApi({ draftEvalCase })} conversationId={31063} open={false} onOpenChange={() => {}} />));
    expect(draftEvalCase).not.toHaveBeenCalled();
    closed.unmount();
    await act(async () => {
      render(withProviders(<SaveAsEvalCaseDialog api={qualityApi({ draftEvalCase })} conversationId={31063} open onOpenChange={() => {}} />));
    });
    const dialog = document.querySelector("[data-slot='save-as-eval-case-dialog']") as HTMLElement;
    expect(dialog.textContent).toContain("The message is not part of the conversation.");
    expect((dialog.querySelector("[data-slot='save-as-eval-case-download']") as HTMLButtonElement).disabled).toBe(true);
  });
});
