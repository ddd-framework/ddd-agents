import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { act, fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";
import { createStaticAgentSchedulesApi } from "../schedules/agent-schedules-api";
import { createStaticAgentControlPanelApi, type StaticAgentControlPanelData } from "./agent-control-panel-api";
import type { AgentControlPanelStatistics, AgentRuntimeSettingsResponse } from "./agent-control-panel-types";
import { AgentControlPanelScreen } from "./AgentControlPanelScreen";

const withProviders = (node: ReactNode) => <TooltipProvider>{node}</TooltipProvider>;

const sequence = (name: string, points: [string, number][]) => ({ name, elements: points.map(([x, y]) => ({ x, y })) });

const statistics = (): AgentControlPanelStatistics => ({
  rangeFrom: "2026-11-22",
  rangeTo: "2026-11-28",
  granularity: "DAY",
  aiUsagePerBucket: {
    inputTokensPerBucket: sequence("INPUT_TOKENS", [["2026-11-26", 900_000], ["2026-11-27", 400_000]]),
    outputTokensPerBucket: sequence("OUTPUT_TOKENS", [["2026-11-26", 30_000], ["2026-11-27", 12_000]]),
    costInUSDPerBucket: sequence("COST_IN_USD", [["2026-11-26", 3.96], ["2026-11-27", 2.04]]),
  },
  conversationsPerBucket: sequence("CONVERSATIONS", [["2026-11-26", 9], ["2026-11-27", 3]]),
  activeAccountsPerBucket: sequence("ACTIVE_ACCOUNTS", [["2026-11-26", 4], ["2026-11-27", 2]]),
  weeklyActiveAccounts: 7,
  monthlyActiveAccounts: 8,
  toolResponseStats: {
    elements: [
      { toolName: "searchTheWeb", callCount: 762, sumResultChars: 31_769_593, avgResultChars: 41_692, maxResultChars: 78_539, failedCallCount: 3 },
      { toolName: "readFile", callCount: 3_249, sumResultChars: 25_993_972, avgResultChars: 8_001, maxResultChars: 16_643, failedCallCount: 301 },
    ],
  },
  topConversations: { elements: [{ conversationId: 30387, accountId: 1, agentSpaceId: 7, messageCount: 95, totalTokens: 3_926_162, totalCostInUSD: 4.6705, created: "2026-11-26 16:37:46", title: "Yearly campaign deck" }] },
  toolResponseDataAvailable: true,
  satisfactionCaptureAvailable: false,
  scheduledRunCount: 36,
  turnCount: 393,
  failedMessageCount: 20,
  errorRate: 0.0509,
  costInUSDPerBucketByOrigin: {
    chatCostInUSDPerBucket: sequence("CHAT_COST_IN_USD", [["2026-11-26", 3.5], ["2026-11-27", 1.9]]),
    scheduledRunCostInUSDPerBucket: sequence("SCHEDULED_RUN_COST_IN_USD", [["2026-11-26", 0.46]]),
    voiceCostInUSDPerBucket: sequence("VOICE_COST_IN_USD", [["2026-11-27", 0.14]]),
    isFromMessageRows: false,
  },
});

const settings = (further: Partial<AgentRuntimeSettingsResponse> = {}): AgentRuntimeSettingsResponse => ({
  environment: "dev",
  settings: {},
  effectiveDefaults: { defaultModelName: "PROVIDER.MODEL_A", defaultReasoningEffort: "medium", reasoningEffortCeiling: "high", compactionTriggerTokens: 100_000, storeRequestSnapshot: false, decisionModelEnabled: true },
  selectableModelNames: ["PROVIDER.MODEL_A", "PROVIDER.MODEL_B"],
  selectableReasoningEfforts: ["low", "medium", "high"],
  minCompactionTriggerTokens: 8_000,
  maxCompactionTriggerTokens: 2_000_000,
  isSettingsTableAvailable: true,
  recentChanges: { elements: [{ id: 3, settingName: "storeRequestSnapshot", oldValue: null, newValue: "true", changedByAccountId: 1, changeHistory: { createdTime: "2026-11-27 10:00:00" } }] },
  ...further,
});

const controlPanelApi = (further: StaticAgentControlPanelData = {}) =>
  createStaticAgentControlPanelApi({
    statistics: () => ({ statistics: statistics() }),
    toolResponseSamples: ({ toolName }) => ({ toolName, samples: { elements: [{ messageId: 168716, conversationId: 31063, created: "2026-11-27 09:00:00", resultChars: 78_539, argumentsChars: 120 }] } }),
    settings: () => settings(),
    spaces: () => ({
      rangeFrom: "2026-11-22",
      rangeTo: "2026-11-28",
      spaces: { elements: [
        { label: "", conversationCount: 29_619, newestConversationAt: "2026-11-28 19:00:01" },
        { agentSpaceId: 7, kind: "PERSONAL", label: "Personal space: Operator", ownerAccountId: 1, conversationCount: 112, newestConversationAt: "2026-11-28 04:30:01" },
      ] },
    }),
    budgets: () => ({ budgets: { periodFrom: "2026-11-01 00:00:00", hasCaps: false, elements: [{ kind: "TOTAL", spentInUSD: 448.5454 }, { kind: "SCHEDULED_RUNS", spentInUSD: 0.1732 }, { kind: "ACCOUNT", accountId: 1, spentInUSD: 18.6311 }] } }),
    ...further,
  });

const schedulesApi = () =>
  createStaticAgentSchedulesApi({
    list: () => ({
      items: { elements: [
        {
          schedule: { id: 237, accountId: 1, agentSpaceId: 7, title: "Write the chronicle", task: "Write the chronicle.", schedule: "30 5 * * *", status: "ACTIVE", nextRunAt: "2026-11-29 04:30:00", lastFiredAt: "2026-11-28 04:30:00", timezone: "Europe/Berlin" },
          place: { agentSpaceId: 7, kind: "PERSONAL" },
          label: "Write the chronicle",
          isOneTime: false,
          timezone: "Europe/Berlin",
          canBePaused: true,
          canBeResumed: false,
          canRunNow: true,
          canBeEdited: true,
          newestRun: { scheduleId: 237, conversationId: 31051, runState: "COMPLETED", outcomeExcerpt: "6 entries written." },
        },
      ] },
    }),
  });

const renderScreen = (props: Partial<Parameters<typeof AgentControlPanelScreen>[0]> = {}) =>
  render(withProviders(<AgentControlPanelScreen api={controlPanelApi()} schedulesApi={schedulesApi()} buildConversationHref={(id) => `/conversations/${id}`} {...props} />));

const tabsNav = () => screen.getByRole("navigation", { name: "Sections of the control centre" });
const openTab = (name: string) => fireEvent.click(within(tabsNav()).getByRole("button", { name }));

describe("AgentControlPanelScreen", () => {
  it("opens on the statistics with the key figures and the four charts", () => {
    const { container } = renderScreen();
    expect(container.querySelector("[data-slot='agent-control-panel-screen']")?.getAttribute("data-tab")).toBe("statistics");
    expect(screen.getAllByText("Conversations").length).toBeGreaterThan(0);
    expect([...container.querySelectorAll("[data-slot='time-series-chart-card']")].map((card) => card.getAttribute("data-chart"))).toEqual(["cost", "tokens", "conversations", "activeAccounts"]);
    // no chart library given: the package's own bars, one accessible image per chart
    expect(container.querySelectorAll("[data-slot='time-series-fallback-chart'][role='img']")).toHaveLength(4);
  });

  it("hands the charts to the host's renderer when there is one", () => {
    const renderTimeSeriesChart = vi.fn((props: { chartId: string; series: readonly { key: string }[] }) => <div data-testid={`chart-${props.chartId}`}>{props.series.map((item) => item.key).join(",")}</div>);
    renderScreen({ renderTimeSeriesChart });
    expect(screen.getByTestId("chart-cost").textContent).toBe("chat,scheduledRuns,voice");
    expect(screen.getByTestId("chart-conversations").textContent).toBe("conversations");
    expect(screen.getByTestId("chart-activeAccounts").textContent).toBe("activeAccounts");
    expect(screen.getByTestId("chart-tokens").textContent).toBe("inputTokens,outputTokens");
  });

  it("lists the tools by the size of their answers and opens the samples of a tool", () => {
    const { container } = renderScreen();
    const rows = [...container.querySelectorAll("[data-slot='tool-response-stats'] tbody tr")];
    expect(rows.map((row) => row.getAttribute("data-tool"))).toEqual(["searchTheWeb", "readFile"]);
    fireEvent.click(within(rows[0] as HTMLElement).getByRole("button", { name: /searchTheWeb/ }));
    const drawer = document.querySelector("[data-slot='tool-response-samples-drawer']") as HTMLElement;
    expect(drawer).toBeTruthy();
    expect(within(drawer).getByRole("link", { name: /31063/ }).getAttribute("href")).toBe("/conversations/31063");
  });

  it("keeps Save off until a setting changed, then names the change before it stores it", async () => {
    const updateSettings = vi.fn(() => settings({ settings: { decisionModelEnabled: false } }));
    const { container } = renderScreen({ api: controlPanelApi({ updateSettings }) });
    openTab("Settings");
    const save = container.querySelector("[data-slot='runtime-settings-save']") as HTMLButtonElement;
    expect(save.disabled).toBe(true);
    expect(container.querySelectorAll("[data-slot='runtime-setting']")).toHaveLength(6);
    expect(container.querySelector("[data-setting='defaultModelName'] [data-slot='runtime-setting-default']")?.textContent).toContain("PROVIDER.MODEL_A");

    fireEvent.click(within(container.querySelector("[data-setting='decisionModelEnabled']") as HTMLElement).getByRole("switch"));
    expect(save.disabled).toBe(false);
    fireEvent.click(save);
    const confirm = document.querySelector("[data-slot='runtime-settings-confirm']") as HTMLElement;
    expect(confirm.textContent).toContain("New conversations");
    expect(confirm.querySelectorAll("[data-slot='runtime-setting-pending-change']")).toHaveLength(1);
    expect(updateSettings).not.toHaveBeenCalled();
    await act(async () => {
      fireEvent.click(confirm.querySelector("[data-slot='runtime-settings-confirm-save']") as HTMLElement);
    });
    expect(updateSettings).toHaveBeenCalledWith(expect.objectContaining({ decisionModelEnabled: false, defaultModelName: null }));
  });

  it("goes back to the default with “Use the default”", () => {
    const { container } = renderScreen({ api: controlPanelApi({ settings: () => settings({ settings: { storeRequestSnapshot: true } }) }) });
    openTab("Settings");
    const row = container.querySelector("[data-setting='storeRequestSnapshot']") as HTMLElement;
    expect(row.querySelector("[data-slot='runtime-setting-default']")).toBeNull();
    fireEvent.click(row.querySelector("[data-slot='runtime-setting-reset']") as HTMLElement);
    expect(row.querySelector("[data-slot='runtime-setting-default']")).toBeTruthy();
    expect((container.querySelector("[data-slot='runtime-settings-save']") as HTMLButtonElement).disabled).toBe(false);
  });

  it("stores nothing for a reader without write access or without the settings table", () => {
    const first = renderScreen({ writesAllowed: false });
    openTab("Settings");
    fireEvent.click(within(first.container.querySelector("[data-setting='decisionModelEnabled']") as HTMLElement).getByRole("switch"));
    expect((first.container.querySelector("[data-slot='runtime-settings-save']") as HTMLButtonElement).disabled).toBe(true);
    first.unmount();

    const second = renderScreen({ api: controlPanelApi({ settings: () => settings({ isSettingsTableAvailable: false }) }) });
    openTab("Settings");
    expect(screen.getByText("This installation has no runtime settings table.")).toBeTruthy();
    expect((within(second.container.querySelector("[data-setting='decisionModelEnabled']") as HTMLElement).getByRole("switch") as HTMLButtonElement).disabled).toBe(true);
  });

  it("shows the spaces, the schedules and the budgets on their tabs", () => {
    const { container } = renderScreen();
    openTab("Spaces");
    expect(container.querySelector("[data-slot='agent-spaces-tab']")?.textContent).toContain("Personal space: Operator");
    openTab("Schedules");
    expect(container.querySelectorAll("[data-slot='agent-schedule-row']")).toHaveLength(1);
    openTab("Budgets");
    expect([...container.querySelectorAll("[data-slot='budget-meter']")].map((meter) => meter.getAttribute("data-meter"))).toEqual(["TOTAL_", "SCHEDULED_RUNS_", "ACCOUNT_1"]);
    // the total without a cap has no bar: nothing to fill against (a full bar would read as an exhausted budget)
    expect(container.querySelectorAll("[role='meter']")).toHaveLength(2);
  });

  it("leaves out a tab the host hides", () => {
    renderScreen({ hiddenTabs: ["schedules", "budgets"] });
    expect(within(tabsNav()).getAllByRole("button").map((tab) => tab.textContent)).toEqual(["Statistics", "Settings", "Spaces"]);
  });
});
