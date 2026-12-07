import type { AgentsConversationClient } from "../client/AgentsConversationClient";
import { createInMemoryAgentsConversationClient } from "../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationConnectionStatus, ConversationStepConfirmation } from "../contract/conversation";

/** The conversation the preview's stored step belongs to (the widget callbacks name it as `conversationId`). */
export const PREVIEW_CONVERSATION_ID = 1;

/**
 * A conversation client that serves what a fixture stores beside its block: ONE stored step (`stepConfirmation`)
 * through the step-confirmation port — `OwnerStepConfirmation` and every proposal widget bound to that step read it,
 * and Run / Discard change it in memory, so the preview shows the buttons and the states after a click instead of
 * "This step cannot be confirmed here." — and the connections the conversation may use (`connections`), which
 * `ConnectionStatus` reads live.
 */
export const buildPreviewConversationClient = (
  stepConfirmation: ConversationStepConfirmation | undefined,
  connections: ConversationConnectionStatus[] | undefined,
): AgentsConversationClient =>
  createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: {
          id: PREVIEW_CONVERSATION_ID,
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
        },
        messages: [],
        // a bundle fixture lists its members in `bundleSteps`: they are recorded beside the head, so the client answers
        // the list as the server does
        stepConfirmations: stepConfirmation
          ? [stepConfirmation, ...(stepConfirmation.bundleSteps ?? []).filter((bundleStep) => bundleStep.id !== stepConfirmation.id)]
          : [],
        connections: connections ?? [],
      },
    ],
  });
