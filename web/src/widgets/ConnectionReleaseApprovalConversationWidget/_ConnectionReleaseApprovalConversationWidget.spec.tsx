// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConnectionReleaseApprovalConversationWidget } from "./ConnectionReleaseApprovalConversationWidget";
import { buildReleaseApprovedSentence, buildReleaseDeclinedSentence, parseConnectionReleaseApprovalPayload } from "./connection-release-approval-payload";
import contract from "./connection-release-approval-widget-contract.json";
import fixtures from "./connection-release-approval.preview-fixtures.json";

/**
 * Before and after, the facts and the consent line; "Release" and "No" post exactly the stored sentences of the
 * contract; a refused send keeps the buttons.
 */
describe("ConnectionReleaseApproval widget", () => {
  afterEach(() => cleanup());

  const contractBlock = contract.exampleBlocks[0]!.replace(/^```widget\n/, "").replace(/\n```$/, "");

  const renderApproval = (payload: string, injectAnswer = true, interactive = true) => {
    const injectedSignals: string[] = [];
    render(
      <ConversationWidgetContext.Provider
        value={{
          ...defaultConversationWidgetCallbacks,
          conversationId: 7,
          injectSignal: async (signalText: string) => {
            injectedSignals.push(signalText);
            return injectAnswer;
          },
        }}
      >
        <ConnectionReleaseApprovalConversationWidget payload={payload} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );
    return { injectedSignals };
  };

  it("builds exactly the stored sentences of the contract", () => {
    const approval = parseConnectionReleaseApprovalPayload(contractBlock);
    expect(approval).not.toBeNull();
    expect(buildReleaseApprovedSentence(approval!)).toBe(contract.exampleReactions[0]!.text);
    expect(buildReleaseDeclinedSentence(approval!)).toBe(contract.exampleReactions[1]!.text);
  });

  it("shows before and after and posts the release", async () => {
    const { injectedSignals } = renderApproval(JSON.stringify(fixtures.fixtures[0]!.payload));
    expect(screen.getByTestId("connection-release-approval-widget-before").textContent).toBe("Not released");
    expect(screen.getByTestId("connection-release-approval-widget-after").textContent).toBe("Send with approval");
    expect(screen.getByTestId("connection-release-approval-widget-approver").textContent).toBe("Anna, for every step");
    expect(screen.getByTestId("connection-release-approval-widget-consent")).toBeTruthy();
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-release-approval-widget-release"));
    });
    expect(injectedSignals).toEqual([contract.exampleReactions[0]!.text]);
    expect(screen.queryByTestId("connection-release-approval-widget-release")).toBeNull();
  });

  it("keeps the buttons when the send was refused, and shows none in a read-only transcript", async () => {
    renderApproval(JSON.stringify(fixtures.fixtures[0]!.payload), false);
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-release-approval-widget-decline"));
    });
    expect(screen.getByTestId("connection-release-approval-widget-send-failed")).toBeTruthy();
    expect(screen.getByTestId("connection-release-approval-widget-release")).toBeTruthy();
    cleanup();
    renderApproval(JSON.stringify(fixtures.fixtures[0]!.payload), true, false);
    expect(screen.queryByTestId("connection-release-approval-widget-release")).toBeNull();
  });

  it("renders nothing for a block without its release", () => {
    expect(parseConnectionReleaseApprovalPayload(JSON.stringify({ connectionId: 12, capability: "MAIL" }))).toBeNull();
  });
});
