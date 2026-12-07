import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { buildConnectionReconnectedSentence, parseConnectionStatusPayload } from "./connection-status-payload";

/**
 * The frontend half of `connection-status-widget-contract.json`: the example blocks parse (a blocked step and the
 * overview), and the reconnect sentence is the one the widget posts. The backend
 * (`ConnectionStatusConversationWidget::readReconnectedConnectionId()`) reads the very same file.
 */
const contract: { wireName: string; exampleBlocks: string[]; exampleReactions: { exampleBlock: number; connectionId: number; text: string }[] } =
  JSON.parse(readFileSync(join(__dirname, "..", "connection-status-widget-contract.json"), "utf8"));
const widgetSource = readFileSync(join(__dirname, "..", "ConnectionStatusConversationWidget.tsx"), "utf8");

const readFenceFields = (exampleBlock: string): Record<string, unknown> => {
  const fenceMatch = /^```widget\n([\s\S]*)\n```$/.exec(exampleBlock);
  expect(fenceMatch).not.toBeNull();
  return JSON.parse(fenceMatch![1]!) as Record<string, unknown>;
};

describe("connection-status-widget-contract.json — the ConnectionStatus reconnect sentence", () => {
  it("names the widget and is what the widget posts", () => {
    expect(contract.wireName).toBe("ConnectionStatus");
    expect(widgetSource).toContain("void injectSignal(buildConnectionReconnectedSentence(connectionId));");
  });

  it("parses the blocked step and the overview", () => {
    const [blocked, overview] = contract.exampleBlocks.map((exampleBlock) => {
      const { type, ...fields } = readFenceFields(exampleBlock);
      expect(type).toBe("ConnectionStatus");
      return parseConnectionStatusPayload(JSON.stringify(fields));
    });
    expect(blocked).toEqual({ connectionIds: [12], reason: "EXPIRED", capability: "MAIL" });
    expect(overview).toEqual({ connectionIds: [12, 15, 19], reason: null, capability: null });
  });

  contract.exampleReactions.forEach((exampleReaction) => {
    it(`the sentence for connection ${exampleReaction.connectionId}`, () => {
      expect(buildConnectionReconnectedSentence(exampleReaction.connectionId)).toBe(exampleReaction.text);
    });
  });
});
