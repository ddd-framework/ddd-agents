// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { AgentsConversation, ConversationDecisionLayerStatus } from "../../contract/conversation";
import {
  AGENT_ADMIN_SETTINGS_STORAGE_KEY,
  DEFAULT_AGENT_ADMIN_SETTINGS,
  agentAdminDriveOverridesOf,
  countAgentAdminActiveOverrides,
  getAgentAdminSettings,
  normalizeAgentAdminSettings,
  resetAgentAdminSettings,
  updateAgentAdminSettings,
} from "./agent-admin-settings";
import { AgentAdminSettingsPane, type AgentAdminSettingsClient } from "./AgentAdminSettingsPane";
import { type AgentSidePaneContent, AgentSidePaneBody, AgentSidePaneTabs, agentSidePaneTabsOf } from "./AgentSidePane";
import { installMarkingTexts } from "./chat-parts.spec-helper";

const emptyContent: AgentSidePaneContent = {
  changesByTurn: [],
  changeCount: 0,
  changedRecords: [],
  changedRecordCount: 0,
  tasks: [],
  runningTaskCount: 0,
  plan: null,
};

const decisionLayer: ConversationDecisionLayerStatus = {
  globalMode: "on",
  decisionModelOff: false,
  skillPreloadResolvedLine: "site: on · row: — · resolved: on",
  skillPreloadToggleDisabled: false,
  turnClosingResolvedLine: "site: on · env: deterministicCounter",
  turnClosingToggleDisabled: false,
  reasoningEffortResolvedLine: "site: on · default: low",
  reasoningEffortBaselineLine: "baseline: low (default)",
  reasoningEffortToggleDisabled: false,
  stallRecoveryResolvedLine: "site: off",
  stallRecoveryToggleDisabled: true,
  replyLanguageResolvedLine: "site: on · resolved: on",
  replyLanguageToggleDisabled: false,
  planDynamicsResolvedLine: "site: on · ask: no",
  planDynamicsToggleDisabled: false,
  planDynamicsAskDecisionModel: false,
};

const createClient = (status: ConversationDecisionLayerStatus | null = decisionLayer): AgentAdminSettingsClient & { reads: number[] } => {
  const reads: number[] = [];
  return {
    reads,
    getConversationMetadata: vi.fn(async (conversationId: number) => {
      reads.push(conversationId);
      return { id: conversationId, decisionLayer: status } as unknown as AgentsConversation;
    }),
    getSelectableModels: vi.fn(async () => [
      { name: "PROVIDER.MODEL_A", displayName: "Model A", description: "fast", strengthLevel: null, speedLevel: null },
    ]),
  };
};

/** The page's storage: a plain in-memory one (the spec setup's getter points the global at itself under jsdom). */
class MemoryStorage {
  protected readonly items = new Map<string, string>();
  get length(): number {
    return this.items.size;
  }
  getItem(key: string): string | null {
    return this.items.get(key) ?? null;
  }
  setItem(key: string, value: string): void {
    this.items.set(key, String(value));
  }
  removeItem(key: string): void {
    this.items.delete(key);
  }
  clear(): void {
    this.items.clear();
  }
  key(index: number): string | null {
    return [...this.items.keys()][index] ?? null;
  }
}
const storage = new MemoryStorage();
Object.defineProperty(window, "localStorage", { configurable: true, value: storage });

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
  resetAgentAdminSettings();
  storage.clear();
});

describe("the admin settings store", () => {
  it("reads garbage, foreign and older values as the defaults and keeps the valid ones", () => {
    expect(normalizeAgentAdminSettings(null)).toEqual(DEFAULT_AGENT_ADMIN_SETTINGS);
    expect(normalizeAgentAdminSettings("nonsense")).toEqual(DEFAULT_AGENT_ADMIN_SETTINGS);
    expect(normalizeAgentAdminSettings([1, 2])).toEqual(DEFAULT_AGENT_ADMIN_SETTINGS);
    const settings = normalizeAgentAdminSettings({
      showToolCalls: "no",
      showCost: false,
      budgetBypass: 1,
      modelName: "  PROVIDER.MODEL_A ",
      decisionModelTurnClosing: "sometimes",
      decisionModelReasoningEffort: "high",
      planDynamicsAskDecisionModel: true,
      unknownField: "x",
    });
    expect(settings).toEqual({
      ...DEFAULT_AGENT_ADMIN_SETTINGS,
      showCost: false,
      modelName: "PROVIDER.MODEL_A",
      decisionModelReasoningEffort: "high",
    });
    expect(normalizeAgentAdminSettings({ modelName: "x".repeat(500) }).modelName).toBe("");
  });

  it("stores a change and reads the stored settings in another page load", async () => {
    updateAgentAdminSettings({ decisionModelStallRecovery: "off" });
    expect(JSON.parse(storage.getItem(AGENT_ADMIN_SETTINGS_STORAGE_KEY) ?? "{}").decisionModelStallRecovery).toBe("off");
    vi.resetModules();
    const reloaded = await import("./agent-admin-settings");
    expect(reloaded.getAgentAdminSettings().decisionModelStallRecovery).toBe("off");
  });

  it("reads broken stored JSON as the defaults", async () => {
    storage.setItem(AGENT_ADMIN_SETTINGS_STORAGE_KEY, "{not json");
    vi.resetModules();
    const reloaded = await import("./agent-admin-settings");
    expect(reloaded.getAgentAdminSettings()).toEqual(DEFAULT_AGENT_ADMIN_SETTINGS);
  });

  it("works in memory when the storage throws on every access", async () => {
    const getItem = vi.spyOn(storage, "getItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    const setItem = vi.spyOn(storage, "setItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    try {
      vi.resetModules();
      const reloaded = await import("./agent-admin-settings");
      expect(reloaded.getAgentAdminSettings()).toEqual(DEFAULT_AGENT_ADMIN_SETTINGS);
      reloaded.updateAgentAdminSettings({ budgetBypass: true });
      expect(reloaded.getAgentAdminSettings().budgetBypass).toBe(true);
    } finally {
      getItem.mockRestore();
      setItem.mockRestore();
    }
  });

  it("turns the settings into the drive overrides: inherit sends nothing, the switches only their ON", () => {
    expect(agentAdminDriveOverridesOf(DEFAULT_AGENT_ADMIN_SETTINGS)).toBeNull();
    const settings = {
      ...DEFAULT_AGENT_ADMIN_SETTINGS,
      showToolCalls: false,
      modelName: "PROVIDER.MODEL_A",
      budgetBypass: true,
      decisionModelTurnClosing: "counterThenDecisionModel" as const,
      planDynamicsAskDecisionModel: "no" as const,
    };
    expect(agentAdminDriveOverridesOf(settings)).toEqual({
      aiModelName: "PROVIDER.MODEL_A",
      budgetBypass: true,
      decisionModelTurnClosing: "counterThenDecisionModel",
      planDynamicsAskDecisionModel: "no",
    });
    expect(countAgentAdminActiveOverrides(settings)).toBe(4);
  });
});

describe("the admin tab of the side pane", () => {
  it("is offered only when the host lets the reader see it, last, labelled Settings with the active overrides", () => {
    expect(agentSidePaneTabsOf(emptyContent, false)).toEqual([]);
    expect(agentSidePaneTabsOf(emptyContent, true, true)).toEqual(["context", "admin"]);
    act(() => updateAgentAdminSettings({ budgetBypass: true, decisionModelOff: true }));
    render(<AgentSidePaneTabs tabs={["admin"]} tab="admin" onTabChange={() => undefined} />);
    expect(screen.getByRole("tab").textContent).toBe("[t] Settings2");
  });

  it("draws nothing for a reader the host does not let see it, the settings for one it does", async () => {
    const client = createClient();
    const { rerender } = render(<AgentSidePaneBody conversationId={7} content={emptyContent} tab="admin" adminSettings={{ client }} />);
    expect(screen.queryByTestId("agent-admin-settings")).toBeNull();
    rerender(<AgentSidePaneBody conversationId={7} content={emptyContent} tab="admin" canSeeAdminSettings adminSettings={{ client }} />);
    expect(screen.getByTestId("agent-admin-settings")).toBeTruthy();
    expect(await screen.findByText("site: on · resolved: on")).toBeTruthy();
    expect(client.reads).toEqual([7]);
  });

  it("stores what the admin picks and shows the decision layer's lines and locks", async () => {
    render(<AgentAdminSettingsPane conversationId={7} client={createClient()} />);
    await screen.findByText("site: on · row: — · resolved: on");
    fireEvent.click(screen.getByTestId("agent-admin-settings-decisionModelSkillPreload-off"));
    expect(getAgentAdminSettings().decisionModelSkillPreload).toBe("off");
    fireEvent.click(within(screen.getByTestId("agent-admin-settings-showTokens")).getByRole("checkbox"));
    expect(getAgentAdminSettings().showTokens).toBe(false);
    await waitFor(() => expect(screen.getByRole("option", { name: "Model A" })).toBeTruthy());
    fireEvent.change(screen.getByTestId("agent-admin-settings-modelName"), { target: { value: "PROVIDER.MODEL_A" } });
    expect(getAgentAdminSettings().modelName).toBe("PROVIDER.MODEL_A");
    expect(screen.getByText("fast")).toBeTruthy();
    // the environment switched stall recovery off: the row cannot lift it
    expect((screen.getByTestId("agent-admin-settings-row-decisionModelStallRecovery") as HTMLFieldSetElement).disabled).toBe(true);
    // the decision model is not asked: its verdict row is inert
    expect((screen.getByTestId("agent-admin-settings-row-planDynamicsModelReceivesVerdict") as HTMLFieldSetElement).disabled).toBe(true);
    expect(screen.getByText("[t] Not asked: the model receives nothing.")).toBeTruthy();
    fireEvent.click(screen.getByTestId("agent-admin-settings-reset"));
    expect(agentAdminDriveOverridesOf(getAgentAdminSettings())).toBeNull();
    expect(getAgentAdminSettings().showTokens).toBe(false);
  });

  it("draws its fields, segments and checkboxes compact (the binding's `size`)", async () => {
    render(<AgentAdminSettingsPane conversationId={7} client={createClient()} />);
    await screen.findByText("site: on · row: — · resolved: on");
    const pane = screen.getByTestId("agent-admin-settings");
    expect(pane.querySelector(".agents-select:not(.agents-select--compact)")).toBeNull();
    expect(pane.querySelector(".agents-tabs:not(.agents-tabs--compact)")).toBeNull();
    expect(pane.querySelector(".agents-checkbox:not(.agents-checkbox--compact)")).toBeNull();
    expect(pane.querySelectorAll(".agents-tabs--compact").length).toBeGreaterThan(0);
    expect(pane.querySelectorAll(".agents-checkbox--compact").length).toBeGreaterThan(0);
  });

  it("says when a conversation does not exist yet or the server sent no decision layer", async () => {
    const client = createClient(null);
    const { unmount } = render(<AgentAdminSettingsPane conversationId={null} client={client} />);
    expect(screen.getAllByText("[t] Resolved once the conversation exists").length).toBeGreaterThan(0);
    expect(client.reads).toEqual([]);
    unmount();
    render(<AgentAdminSettingsPane conversationId={9} client={client} />);
    expect(await screen.findByText("[t] The server sent no decision layer for this conversation.")).toBeTruthy();
  });

  it("hides single settings (and sets them back) and the decision layer section", () => {
    act(() => updateAgentAdminSettings({ budgetBypass: true, showCost: false }));
    render(
      <AgentAdminSettingsPane
        conversationId={7}
        client={createClient()}
        decisionLayer={decisionLayer}
        hiddenSettings={["budgetBypass", "showCost", "decisionModelTurnClosing", "decisionLayer"]}
      />,
    );
    expect(screen.queryByTestId("agent-admin-settings-budgetBypass")).toBeNull();
    expect(screen.queryByTestId("agent-admin-settings-showCost")).toBeNull();
    expect(screen.queryByTestId("agent-admin-settings-row-decisionModelTurnClosing")).toBeNull();
    expect(screen.queryByTestId("agent-admin-settings-decision-layer")).toBeNull();
    expect(screen.getByTestId("agent-admin-settings-showTokens")).toBeTruthy();
    expect(getAgentAdminSettings().budgetBypass).toBe(false);
    expect(getAgentAdminSettings().showCost).toBe(true);
  });

  it("places the host's sections at their position and uses the host's model list", () => {
    render(
      <AgentAdminSettingsPane
        conversationId={7}
        client={createClient()}
        decisionLayer={decisionLayer}
        models={[{ name: "PROVIDER.MODEL_X", label: "Model X", description: "admin only" }]}
        extraSections={[
          { id: "console", title: "Console", content: <a href="/admin">Open the console</a>, position: 0 },
          { id: "notes", title: "Notes", content: <p>Host notes</p> },
        ]}
      />,
    );
    const sectionIds = Array.from(document.querySelectorAll("[data-admin-settings-section]")).map((section) =>
      section.getAttribute("data-admin-settings-section"),
    );
    expect(sectionIds).toEqual(["console", "display", "overrides", "decisionLayer", "notes"]);
    expect(screen.getByText("Open the console")).toBeTruthy();
    expect(screen.getByRole("option", { name: "Model X" })).toBeTruthy();
    expect(screen.queryByRole("option", { name: "Model A" })).toBeNull();
  });
});
