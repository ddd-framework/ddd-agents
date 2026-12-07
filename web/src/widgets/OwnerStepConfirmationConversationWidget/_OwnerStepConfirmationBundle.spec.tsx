// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import { AgentsClientError, type ConversationStepConfirmation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { OwnerStepConfirmationConversationWidget } from "./OwnerStepConfirmationConversationWidget";

/**
 * A bundle of steps under one widget: the list with each step's lines, one Run for all with the list's hash, one
 * Discard for all, each step's own outcome after the run, and a list that changed since it was read (HTTP 409) read
 * again with a notice — never run on its own.
 */
describe("OwnerStepConfirmation widget with a bundle", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ texts: { translate: (key, replacements) => `«${key.replace(/%(\w+)%/g, (whole, name: string) => String(replacements?.[name] ?? whole))}»` } });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const buildStep = (id: number, folderName: string, headId: number | null): ConversationStepConfirmation => ({
    id,
    toolName: "createFolder",
    contentHash: `hash-${id}`,
    targetLine: `create folder ${folderName}`,
    consequenceLine: "people of that space see the change",
    targetText: { template: "create folder %name%", replacements: { name: folderName } },
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
    bundleStepConfirmationId: headId,
    bundleKey: "drive-write|drive|team",
  });

  const buildClient = (steps: ConversationStepConfirmation[]) =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7, agentSpaceKey: 3, runState: "IDLE", agentTurnOwedAt: null, title: "Drive", titleManuallyEdited: false, summary: null,
            created: null, updated: null, purposeName: null, initiatorType: null, scheduleId: null, entryPointKey: null, progressSteps: [],
          },
          messages: [],
          stepConfirmations: steps,
        },
      ],
    });

  const threeSteps = (): ConversationStepConfirmation[] => [buildStep(41, "Deeds", null), buildStep(42, "Invoices", 41), buildStep(43, "Offers", 41)];

  const renderWidget = (client: AgentsConversationClient) =>
    render(
      <AgentsConversationClientProvider client={client}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <OwnerStepConfirmationConversationWidget payload={JSON.stringify({ stepConfirmationId: 41, contentHash: "hash-41" })} interactive messageId={10} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  it("shows the number of steps and every step's lines", async () => {
    renderWidget(buildClient(threeSteps()));
    expect(await screen.findByTestId("owner-step-confirmation-widget-bundle-header")).toHaveTextContent("«3 steps, run together with one click»");
    const items = screen.getAllByTestId("owner-step-confirmation-widget-bundle-step");
    expect(items.map((item) => item.textContent)).toEqual([
      expect.stringContaining("«create folder Deeds»"),
      expect.stringContaining("«create folder Invoices»"),
      expect.stringContaining("«create folder Offers»"),
    ]);
    expect(screen.getByTestId("owner-step-confirmation-widget-run")).toHaveTextContent("«Run all»");
  });

  it("runs all steps with the list's hash and shows each step's outcome", async () => {
    const client = buildClient(threeSteps());
    renderWidget(client);
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    await act(async () => {
      fireEvent.click(runButton);
    });
    await waitFor(() => expect(screen.getAllByTestId("owner-step-confirmation-widget-bundle-step-status")).toHaveLength(3));
    expect(client.lastExecutedBundleHash).toBe("41:hash-41|42:hash-42|43:hash-43");
    expect(client.readRequestCount("executeStepConfirmation")).toBe(1);
    for (const chip of screen.getAllByTestId("owner-step-confirmation-widget-bundle-step-status")) expect(chip).toHaveTextContent("«Done»");
  });

  it("discards all steps with one click", async () => {
    renderWidget(buildClient(threeSteps()));
    const discardButton = await screen.findByTestId("owner-step-confirmation-widget-discard");
    await act(async () => {
      fireEvent.click(discardButton);
    });
    await waitFor(() => expect(screen.getAllByTestId("owner-step-confirmation-widget-bundle-step-status")).toHaveLength(3));
    for (const chip of screen.getAllByTestId("owner-step-confirmation-widget-bundle-step-status")) expect(chip).toHaveTextContent("«Discarded»");
  });

  it("reads a list that changed since it was read again, shows a notice and runs nothing on its own", async () => {
    const client = buildClient(threeSteps());
    let readCount = 0;
    const changingClient: AgentsConversationClient = {
      ...client,
      getStepConfirmation: async (conversationId, stepConfirmationId) => {
        readCount += 1;
        const step = await client.getStepConfirmation(conversationId, stepConfirmationId);
        if (readCount === 1) return step;
        const joinedStep = { ...buildStep(44, "Plans", 41), bundleSteps: [], bundleHash: null };
        return { ...step, bundleSteps: [...(step.bundleSteps ?? []), joinedStep], bundleHash: "newer" };
      },
      executeStepConfirmation: async () => {
        throw new AgentsClientError("other", { httpStatus: 409, message: "The list of steps changed meanwhile." });
      },
    };
    renderWidget(changingClient);
    const runButton = await screen.findByTestId("owner-step-confirmation-widget-run");
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(await screen.findByTestId("owner-step-confirmation-widget-bundle-changed")).toBeInTheDocument();
    expect(screen.getByTestId("owner-step-confirmation-widget-bundle-header")).toHaveTextContent("«4 steps, run together with one click»");
    expect(screen.getByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    expect(screen.queryByTestId("owner-step-confirmation-widget-problem")).toBeNull();
    expect(readCount).toBe(2);
  });

  it("shows a step outside a bundle as before: no list, no header", async () => {
    renderWidget(buildClient([buildStep(41, "Deeds", null)]));
    expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toHaveTextContent("«Run»");
    expect(screen.queryByTestId("owner-step-confirmation-widget-bundle")).toBeNull();
    expect(screen.queryByTestId("owner-step-confirmation-widget-bundle-header")).toBeNull();
  });
});
