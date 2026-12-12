// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { AgentsConversation, SelectableModel } from "../../contract/conversation";
import { AgentModelPicker, formatAgentModelListPrice } from "./AgentModelPicker";
import { installMarkingTexts } from "./chat-parts.spec-helper";

const conversation = (id: number, modelName: string | null): AgentsConversation => ({
  id,
  agentSpaceKey: null,
  runState: "IDLE",
  agentTurnOwedAt: null,
  title: null,
  titleManuallyEdited: false,
  summary: null,
  created: null,
  updated: null,
  purposeName: null,
  initiatorType: null,
  scheduleId: null,
  entryPointKey: null,
  progressSteps: [],
  modelName,
});

const MODELS: SelectableModel[] = [
  {
    name: "VENDOR.MODEL_SOL",
    displayName: "GPT-6.2 Sol",
    description: "",
    strengthLevel: 4,
    speedLevel: 3,
    isAgentDefault: true,
    inputCostPer1MUsd: 2.5,
    outputCostPer1MUsd: 10,
    cachedInputCostPer1MUsd: 0.25,
    costRelativeToAgentDefault: 1,
  },
  {
    name: "VENDOR.MODEL_OPUS",
    displayName: "Claude Opus 5.5",
    description: "",
    strengthLevel: 5,
    speedLevel: 2,
    isAgentDefault: false,
    inputCostPer1MUsd: 15,
    outputCostPer1MUsd: 75,
    cacheWriteCostPer1MUsd: 18.75,
    longContextThresholdTokens: 200000,
    longContextInputCostPer1MUsd: 30,
    longContextOutputCostPer1MUsd: 112.5,
    costRelativeToAgentDefault: 6,
  },
];

let restoreTexts: () => void;
beforeEach(() => {
  restoreTexts = installMarkingTexts();
});
afterEach(() => {
  cleanup();
  restoreTexts();
});

describe("AgentModelPicker", () => {
  it("draws nothing without a picker list or with an empty one", async () => {
    const withoutList = createInMemoryAgentsConversationClient({ conversations: [] });
    const { container, rerender } = render(
      <AgentModelPicker client={withoutList} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} />,
    );
    expect(container.innerHTML).toBe("");
    const emptyList = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: [] });
    rerender(<AgentModelPicker client={emptyList} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} />);
    await act(async () => undefined);
    expect(container.innerHTML).toBe("");
  });

  it("shows the full display names, the list prices and the factor against the default, through the host's texts", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: MODELS });
    render(<AgentModelPicker client={client} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} />);
    const trigger = await screen.findByTestId("agent-model-picker-trigger");
    expect(trigger.getAttribute("aria-label")).toBe("[t] Model: GPT-6.2 Sol");
    expect(trigger.textContent).toContain("GPT-6.2 Sol");
    fireEvent.click(trigger);
    const list = screen.getByTestId("agent-model-picker-list");
    expect(list.textContent).toContain("[t] Model of the new conversation");
    expect(list.textContent).toContain("Claude Opus 5.5");
    expect(list.textContent).toContain("[t] Default");
    expect(screen.getByTestId("agent-model-picker-factor").textContent).toBe("[t] ≈ 6× GPT-6.2 Sol");
    const prices = screen.getAllByTestId("agent-model-picker-prices").map((element) => element.textContent);
    expect(prices[0]).toBe("[t] $2.50 / $10 per 1M tokens · [t] Cache $0.25");
    expect(prices[1]).toContain("[t] $15 / $75 per 1M tokens · [t] cache write $18.75");
    expect(prices[1]).toContain("[t] above 200,000 tokens: $30 / $112.50");
  });

  it("writes the prices with the host's format and puts the host's tooltip around the trigger", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: MODELS });
    const formatPrice = vi.fn((priceInUsd: number, _locale: string | undefined) =>
      new Intl.NumberFormat("en-US", { style: "currency", currency: "EUR" }).format(priceInUsd * 0.5),
    );
    render(
      <AgentModelPicker
        client={client}
        conversationId={null}
        newConversationModelName={null}
        onNewConversationModelChange={() => undefined}
        formatPrice={formatPrice}
        renderTooltip={(trigger, label) => (
          <span data-testid="host-tooltip" data-label={label}>
            {trigger}
          </span>
        )}
      />,
    );
    const trigger = await screen.findByTestId("agent-model-picker-trigger");
    expect(trigger.getAttribute("title")).toBeNull();
    expect(screen.getByTestId("host-tooltip").getAttribute("data-label")).toBe("[t] Model: GPT-6.2 Sol");
    fireEvent.click(trigger);
    expect(screen.getAllByTestId("agent-model-picker-prices")[0]!.textContent).toBe("[t] €1.25 / €5.00 per 1M tokens · [t] Cache €0.13");
    expect(formatPrice.mock.calls.map((call) => call[0])).toContain(2.5);
  });

  it("formats a list price in the owner's locale by default", () => {
    expect(formatAgentModelListPrice(4, "en-US")).toBe("$4");
    expect(formatAgentModelListPrice(2.5, "de-DE")).toBe("2,50\u00a0$");
  });

  it("keeps the pick of a new conversation with the host (the default as null)", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: MODELS });
    const onNewConversationModelChange = vi.fn();
    render(<AgentModelPicker client={client} conversationId={null} newConversationModelName={null} onNewConversationModelChange={onNewConversationModelChange} />);
    fireEvent.click(await screen.findByTestId("agent-model-picker-trigger"));
    fireEvent.click(screen.getByText("Claude Opus 5.5").closest("button") as HTMLElement);
    expect(onNewConversationModelChange).toHaveBeenCalledWith("VENDOR.MODEL_OPUS");
    expect(screen.queryByTestId("agent-model-picker-list")).toBeNull();
    fireEvent.click(screen.getByTestId("agent-model-picker-trigger"));
    fireEvent.click(screen.getAllByText("GPT-6.2 Sol")[1].closest("button") as HTMLElement);
    expect(onNewConversationModelChange).toHaveBeenLastCalledWith(null);
  });

  it("reads the model of a shown conversation and stores a change at once", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [{ conversation: conversation(7, null), messages: [] }],
      selectableModels: MODELS,
      changesConversationModel: true,
    });
    const onConversationModelChanged = vi.fn();
    render(
      <AgentModelPicker
        client={client}
        conversationId={7}
        newConversationModelName={null}
        onNewConversationModelChange={() => undefined}
        onConversationModelChanged={onConversationModelChanged}
      />,
    );
    fireEvent.click(await screen.findByTestId("agent-model-picker-trigger"));
    expect(screen.getByTestId("agent-model-picker-list").textContent).toContain("[t] Model for the next answers");
    fireEvent.click(screen.getByText("Claude Opus 5.5").closest("button") as HTMLElement);
    await waitFor(() => expect(onConversationModelChanged).toHaveBeenCalledWith({ conversationId: 7, modelName: "VENDOR.MODEL_OPUS" }));
    expect(screen.getByTestId("agent-model-picker-trigger").textContent).toContain("Claude Opus 5.5");
    expect((await client.getConversationMetadata(7)).modelName).toBe("VENDOR.MODEL_OPUS");
  });

  it("shows but does not change the model of a shown conversation without the change route, and not while picks are locked", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [{ conversation: conversation(7, "VENDOR.MODEL_OPUS"), messages: [] }],
      selectableModels: MODELS,
    });
    const { rerender } = render(<AgentModelPicker client={client} conversationId={7} newConversationModelName={null} onNewConversationModelChange={() => undefined} />);
    await waitFor(() => expect(screen.getByTestId("agent-model-picker-trigger").textContent).toContain("Claude Opus 5.5"));
    fireEvent.click(screen.getByTestId("agent-model-picker-trigger"));
    expect((screen.getAllByText("GPT-6.2 Sol")[0].closest("button") as HTMLButtonElement).disabled).toBe(true);

    rerender(<AgentModelPicker client={client} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} isPickAllowed={false} />);
    for (const option of screen.getByTestId("agent-model-picker-list").querySelectorAll("button")) {
      expect((option as HTMLButtonElement).disabled).toBe(true);
    }
  });

  it("closes on Escape and takes the host's icon", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: MODELS });
    render(
      <AgentModelPicker
        client={client}
        conversationId={null}
        newConversationModelName={null}
        onNewConversationModelChange={() => undefined}
        icon={<span data-testid="host-icon" />}
        isCompact
      />,
    );
    const trigger = await screen.findByTestId("agent-model-picker-trigger");
    expect(screen.getByTestId("host-icon")).toBeTruthy();
    expect(trigger.textContent).not.toContain("GPT-6.2 Sol");
    fireEvent.click(trigger);
    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.queryByTestId("agent-model-picker-list")).toBeNull();
  });

  it("opens the list below the trigger by default and above it in the composer's bottom row", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: MODELS });
    const { rerender } = render(
      <AgentModelPicker client={client} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} />,
    );
    fireEvent.click(await screen.findByTestId("agent-model-picker-trigger"));
    expect(screen.getByTestId("agent-model-picker-list").className).not.toMatch(/layerAboveEnd/);
    rerender(
      <AgentModelPicker client={client} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} listSide="above" />,
    );
    expect(screen.getByTestId("agent-model-picker-list").className).toMatch(/layerAboveEnd/);
  });

  it("draws nothing with a single model unless it is asked to show it", async () => {
    const singleModel = createInMemoryAgentsConversationClient({ conversations: [], selectableModels: [MODELS[0] as SelectableModel] });
    const { container, rerender } = render(
      <AgentModelPicker client={singleModel} conversationId={null} newConversationModelName={null} onNewConversationModelChange={() => undefined} />,
    );
    await act(async () => undefined);
    expect(container.innerHTML).toBe("");
    rerender(
      <AgentModelPicker
        client={singleModel}
        conversationId={null}
        newConversationModelName={null}
        onNewConversationModelChange={() => undefined}
        isShownWithSingleModel
      />,
    );
    await act(async () => undefined);
    expect(screen.getByTestId("agent-model-picker-trigger").textContent).toContain("GPT-6.2 Sol");
  });
});
