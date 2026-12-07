import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { buildCalendarSlotPickSentence, parseCalendarFreeSlotsPayload } from "./calendar-free-slots-payload";

/**
 * The frontend half of `calendar-free-slots-widget-contract.json`: every example block parses, and every example
 * sentence is the one the widget posts (`CalendarFreeSlotsConversationWidget.tsx` sends exactly this builder). The
 * backend reader (`CalendarFreeSlotsConversationWidget::readAnswer()`, `CalendarConversationWidgetsTest`) reads the
 * very same file.
 */
interface CalendarFreeSlotsContractReaction {
  exampleBlock: number;
  slotStartsAt: string;
  slotEndsAt: string;
  text: string;
}

const contract: { wireName: string; exampleBlocks: string[]; exampleReactions: CalendarFreeSlotsContractReaction[] } = JSON.parse(
  readFileSync(join(__dirname, "..", "calendar-free-slots-widget-contract.json"), "utf8"),
);
const widgetSource = readFileSync(join(__dirname, "..", "CalendarFreeSlotsConversationWidget.tsx"), "utf8");

const readFenceFields = (exampleBlock: string): Record<string, unknown> => {
  const fenceMatch = /^```widget\n([\s\S]*)\n```$/.exec(exampleBlock);
  expect(fenceMatch).not.toBeNull();
  return JSON.parse(fenceMatch![1]!) as Record<string, unknown>;
};

describe("calendar-free-slots-widget-contract.json — the CalendarFreeSlots pick sentence", () => {
  it("names the widget and is what the widget posts", () => {
    expect(contract.wireName).toBe("CalendarFreeSlots");
    expect(widgetSource).toContain("await injectSignal(buildCalendarSlotPickSentence(slot.startsAt))");
  });

  contract.exampleReactions.forEach((exampleReaction, exampleReactionNumber) => {
    it(`sentence ${exampleReactionNumber} is what the widget posts for its slot`, () => {
      const { type, ...fields } = readFenceFields(contract.exampleBlocks[exampleReaction.exampleBlock]!);
      expect(type).toBe("CalendarFreeSlots");
      const freeSlots = parseCalendarFreeSlotsPayload(JSON.stringify(fields));
      const slot = freeSlots?.slots.find((candidate) => candidate.startsAt === exampleReaction.slotStartsAt);
      expect(slot?.endsAt).toBe(exampleReaction.slotEndsAt);
      expect(buildCalendarSlotPickSentence(exampleReaction.slotStartsAt)).toBe(exampleReaction.text);
    });
  });
});
