import { describe, expect, it } from "vitest";
import { isAgentConnectionChatAnswerFoldedIntoCard } from "./agent-connection-chat-read-client";
import type { AgentConnectionChatMessage, AgentConnectionChatMessageRendering } from "./agent-connections-types";

const answerRendering: AgentConnectionChatMessageRendering = { threadMessageId: 4, role: "USER", text: "[Run]", answersStepConfirmationId: 71 };

describe("isAgentConnectionChatAnswerFoldedIntoCard", () => {
  it("folds an answer row without an author into the card it answered", () => {
    const message = { id: 4, marker: "STEP_APPROVED", authorName: null, decidedBy: "BUTTON" } as AgentConnectionChatMessage;
    expect(isAgentConnectionChatAnswerFoldedIntoCard(message, answerRendering)).toBe(true);
  });

  it("folds an authorless answer of a known account even where no card step matched", () => {
    const message = { id: 4, marker: "STEP_CANCELLED", authorName: null, authorAccountId: 7 } as AgentConnectionChatMessage;
    expect(isAgentConnectionChatAnswerFoldedIntoCard(message, null)).toBe(true);
  });

  it("keeps an answer row that names its author", () => {
    const message = { id: 4, marker: "STEP_APPROVED", authorName: "Jana" } as AgentConnectionChatMessage;
    expect(isAgentConnectionChatAnswerFoldedIntoCard(message, answerRendering)).toBe(false);
  });

  it("keeps every other row", () => {
    const message = { id: 2, marker: "MENTION", authorName: null } as AgentConnectionChatMessage;
    expect(isAgentConnectionChatAnswerFoldedIntoCard(message, null)).toBe(false);
  });
});
