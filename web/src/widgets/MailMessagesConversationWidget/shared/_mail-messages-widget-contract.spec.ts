import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { buildMailMessagesPickSentence, isPickableThreadId, parseMailMessagesPayload } from "./mail-messages-payload";

/**
 * The frontend half of `mail-messages-widget-contract.json`: every example block parses, and every example sentence is
 * the one the widget posts for that thread (`MailMessagesConversationWidget.tsx` sends exactly this builder). The
 * backend reader (`MailMessagesConversationWidget::readAnswer()`, `MailMessagesPickContractTest`) reads the very same
 * file.
 */
interface MailMessagesContractReaction {
  exampleBlock: number;
  threadId: string;
  text: string;
}

const contract: { wireName: string; exampleBlocks: string[]; exampleReactions: MailMessagesContractReaction[] } = JSON.parse(
  readFileSync(join(__dirname, "..", "mail-messages-widget-contract.json"), "utf8"),
);
const widgetSource = readFileSync(join(__dirname, "..", "MailMessagesConversationWidget.tsx"), "utf8");

const readFenceFields = (exampleBlock: string): Record<string, unknown> => {
  const fenceMatch = /^```widget\n([\s\S]*)\n```$/.exec(exampleBlock);
  expect(fenceMatch).not.toBeNull();
  return JSON.parse(fenceMatch![1]!) as Record<string, unknown>;
};

describe("mail-messages-widget-contract.json — the MailMessages pick sentence", () => {
  it("names the widget and is what the widget posts", () => {
    expect(contract.wireName).toBe("MailMessages");
    expect(widgetSource).toContain("await injectSignal(buildMailMessagesPickSentence(threadId))");
  });

  contract.exampleReactions.forEach((exampleReaction, exampleReactionNumber) => {
    it(`sentence ${exampleReactionNumber} is what the widget posts for its thread`, () => {
      const { type, ...fields } = readFenceFields(contract.exampleBlocks[exampleReaction.exampleBlock]!);
      expect(type).toBe("MailMessages");
      const mailMessages = parseMailMessagesPayload(JSON.stringify(fields));
      expect(mailMessages?.messages.map((message) => message.threadId)).toContain(exampleReaction.threadId);
      expect(isPickableThreadId(exampleReaction.threadId)).toBe(true);
      expect(buildMailMessagesPickSentence(exampleReaction.threadId)).toBe(exampleReaction.text);
    });
  });
});
