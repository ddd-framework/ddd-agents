// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { ConnectionPickerConversationWidget } from "./ConnectionPickerConversationWidget";
import { parseConnectionPickerPayload } from "./shared/connection-picker-payload";
import fixtures from "./connection-picker.preview-fixtures.json";

/**
 * The picker shows every option, greys the ones that cannot do the step, posts the stored pick sentence as the owner's
 * widget click (with remember when ticked), then shows what was picked; a refused send keeps it usable.
 */
describe("ConnectionPicker widget", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({});
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const payload = JSON.stringify(fixtures.fixtures[0]!.payload);

  const renderPicker = (injectAnswer: boolean | undefined = true, interactive = true) => {
    const injectedSignals: string[] = [];
    render(
      <ConversationWidgetContext.Provider
        value={{
          ...defaultConversationWidgetCallbacks,
          conversationId: 7,
          injectSignal: async (signalText: string) => {
            injectedSignals.push(signalText);
            return injectAnswer as boolean;
          },
        }}
      >
        <ConnectionPickerConversationWidget payload={payload} interactive={interactive} messageId={10} />
      </ConversationWidgetContext.Provider>,
    );
    return { injectedSignals };
  };

  it("posts the pick sentence and shows the picked account", async () => {
    const { injectedSignals } = renderPicker();
    expect(screen.getByTestId("connection-picker-widget-option-19-reason")).toBeTruthy();
    expect((screen.getByTestId("connection-picker-widget-option-19-button") as HTMLButtonElement).disabled).toBe(true);
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-picker-widget-option-12-button"));
    });
    expect(injectedSignals).toEqual(["User picked the connection 12 on the ConnectionPicker widget."]);
    expect(screen.getByTestId("connection-picker-widget-picked")).toBeTruthy();
    expect(screen.queryByTestId("connection-picker-widget-remember")).toBeNull();
  });

  it("names the capability when the owner keeps the pick as the default", async () => {
    const { injectedSignals } = renderPicker();
    act(() => {
      fireEvent.click(screen.getByTestId("connection-picker-widget-remember"));
    });
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-picker-widget-option-15-button"));
    });
    expect(injectedSignals).toEqual(["User picked the connection 15 on the ConnectionPicker widget and made it the default for MAIL."]);
  });

  it("stays usable when the chat refuses the send, and offers nothing in a replay", async () => {
    const { injectedSignals } = renderPicker(false);
    await act(async () => {
      fireEvent.click(screen.getByTestId("connection-picker-widget-option-12-button"));
    });
    expect(injectedSignals).toHaveLength(1);
    expect(screen.getByTestId("connection-picker-widget-problem")).toBeTruthy();
    expect((screen.getByTestId("connection-picker-widget-option-12-button") as HTMLButtonElement).disabled).toBe(false);
    cleanup();
    renderPicker(true, false);
    expect((screen.getByTestId("connection-picker-widget-option-12-button") as HTMLButtonElement).disabled).toBe(true);
    expect(screen.queryByTestId("connection-picker-widget-remember")).toBeNull();
  });

  it("parses leniently and refuses a block without a capability or an option", () => {
    expect(parseConnectionPickerPayload("{")).toBeNull();
    expect(parseConnectionPickerPayload(JSON.stringify({ capability: "MAIL", options: [] }))).toBeNull();
    expect(parseConnectionPickerPayload(JSON.stringify({ options: [{ connectionId: 3 }] }))).toBeNull();
    expect(parseConnectionPickerPayload(JSON.stringify({ capability: "MAIL", options: [{ connectionId: "3" }, { connectionId: 0 }] }))?.options).toEqual([
      { connectionId: 3, name: "#3", provider: "", externalAddress: null, status: "", level: "OFF", isDefault: false, isUsableForStep: false },
    ]);
  });
});
