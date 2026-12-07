import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { buildConnectionPickSentence, parseConnectionPickerPayload } from "./connection-picker-payload";

/**
 * The frontend half of `connection-picker-widget-contract.json`: every example block parses, and every example
 * sentence is the one the widget posts (`ConnectionPickerConversationWidget.tsx` sends exactly this builder). The
 * backend reader (`ConnectionPickerConversationWidget::readAnswer()`, `ConnectionPickerConversationWidgetTest`) reads
 * the very same file.
 */
interface ConnectionPickerContractReaction {
  exampleBlock: number;
  connectionId: number;
  rememberAsDefault: boolean;
  text: string;
}

const contract: { wireName: string; exampleBlocks: string[]; exampleReactions: ConnectionPickerContractReaction[] } = JSON.parse(
  readFileSync(join(__dirname, "..", "connection-picker-widget-contract.json"), "utf8"),
);
const widgetSource = readFileSync(join(__dirname, "..", "ConnectionPickerConversationWidget.tsx"), "utf8");

const readFenceFields = (exampleBlock: string): Record<string, unknown> => {
  const fenceMatch = /^```widget\n([\s\S]*)\n```$/.exec(exampleBlock);
  expect(fenceMatch).not.toBeNull();
  return JSON.parse(fenceMatch![1]!) as Record<string, unknown>;
};

describe("connection-picker-widget-contract.json — the ConnectionPicker pick sentences", () => {
  it("names the widget and is what the widget posts", () => {
    expect(contract.wireName).toBe("ConnectionPicker");
    expect(widgetSource).toContain("await injectSignal(buildConnectionPickSentence(option.connectionId, rememberAsDefault, picker.capability))");
  });

  contract.exampleReactions.forEach((exampleReaction, exampleReactionNumber) => {
    it(`sentence ${exampleReactionNumber} is what the widget posts for its option`, () => {
      const { type, ...fields } = readFenceFields(contract.exampleBlocks[exampleReaction.exampleBlock]!);
      expect(type).toBe("ConnectionPicker");
      const picker = parseConnectionPickerPayload(JSON.stringify(fields));
      expect(picker?.options.map((option) => option.connectionId)).toContain(exampleReaction.connectionId);
      expect(buildConnectionPickSentence(exampleReaction.connectionId, exampleReaction.rememberAsDefault, picker!.capability)).toBe(exampleReaction.text);
    });
  });
});
