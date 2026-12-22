import { readFileSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";
import { buildCalendarInvitationAnswerSentence, type CalendarInvitationAnswer, parseCalendarInvitationsPayload } from "./calendar-invitations-payload";

/**
 * The frontend half of `calendar-invitations-widget-contract.json`: every example block parses, and every example
 * sentence is the one the widget posts (`CalendarInvitationsConversationWidget.tsx` sends exactly this builder). The
 * backend reader (`CalendarInvitationsConversationWidget::readAnswer()`) reads the very same file.
 */
interface CalendarInvitationsContractReaction {
  exampleBlock: number;
  eventId: string;
  responseStatus: CalendarInvitationAnswer;
  text: string;
}

const contract: { wireName: string; exampleBlocks: string[]; exampleReactions: CalendarInvitationsContractReaction[] } = JSON.parse(
  readFileSync(join(__dirname, "..", "calendar-invitations-widget-contract.json"), "utf8"),
);
const widgetSource = readFileSync(join(__dirname, "..", "CalendarInvitationsConversationWidget.tsx"), "utf8");

const readFenceFields = (exampleBlock: string): Record<string, unknown> => {
  const fenceMatch = /^```widget\n([\s\S]*)\n```$/.exec(exampleBlock);
  expect(fenceMatch).not.toBeNull();
  return JSON.parse(fenceMatch![1]!) as Record<string, unknown>;
};

describe("calendar-invitations-widget-contract.json — the CalendarInvitations answer sentence", () => {
  it("names the widget and is what the widget posts", () => {
    expect(contract.wireName).toBe("CalendarInvitations");
    expect(widgetSource).toContain("await injectSignal(buildCalendarInvitationAnswerSentence(invitation.eventId, responseStatus))");
  });

  contract.exampleReactions.forEach((exampleReaction, exampleReactionNumber) => {
    it(`sentence ${exampleReactionNumber} is what the widget posts for its invitation`, () => {
      const { type, ...fields } = readFenceFields(contract.exampleBlocks[exampleReaction.exampleBlock]!);
      expect(type).toBe("CalendarInvitations");
      const invitations = parseCalendarInvitationsPayload(JSON.stringify(fields));
      expect(invitations?.invitations.some((invitation) => invitation.eventId === exampleReaction.eventId)).toBe(true);
      expect(buildCalendarInvitationAnswerSentence(exampleReaction.eventId, exampleReaction.responseStatus)).toBe(exampleReaction.text);
    });
  });
});
