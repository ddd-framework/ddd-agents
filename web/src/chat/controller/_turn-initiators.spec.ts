import { describe, expect, test } from "vitest";
import type { ChatMessage } from "../chat-message";
import { findTurnsInFlight, isTurnInitiatorMessage } from "./turn-initiators";

const owner = (id: number | undefined, message = "question"): ChatMessage => ({ id, role: "USER", messageType: "TEXT", authorType: "USER", message });
const answer = (id: number, message = "answer"): ChatMessage => ({ id, role: "ASSISTANT", messageType: "TEXT", authorType: "ASSISTANT", message });
const toolCall = (id: number): ChatMessage => ({ id, role: "ASSISTANT", messageType: "TOOL_CALL", message: "" });

describe("isTurnInitiatorMessage", () => {
  test("takes the owner's message and a signal that owes work", () => {
    expect(isTurnInitiatorMessage(owner(1))).toBe(true);
    expect(isTurnInitiatorMessage({ id: 2, role: "SYSTEM", messageType: "SIGNAL", signalSource: "FRONTEND_WIDGET_CLICK", message: "" })).toBe(true);
  });

  test("leaves out tool results, bookkeeping rows, signals that owe no work and the agent's rows", () => {
    expect(isTurnInitiatorMessage(owner(1, "/toolresult {}"))).toBe(false);
    expect(isTurnInitiatorMessage({ id: 2, role: "USER", messageType: "ERROR", message: "" })).toBe(false);
    expect(isTurnInitiatorMessage({ id: 3, role: "USER", messageType: "CHECKPOINT", message: "" })).toBe(false);
    expect(isTurnInitiatorMessage({ id: 4, role: "USER", messageType: "SIGNAL", signalSource: "PHONE_CALL_ENDED", message: "" })).toBe(false);
    expect(isTurnInitiatorMessage(answer(5))).toBe(false);
    expect(isTurnInitiatorMessage(toolCall(6))).toBe(false);
  });
});

describe("findTurnsInFlight", () => {
  test("names nothing while no turn runs", () => {
    expect(findTurnsInFlight([owner(1), answer(2)], false, null)).toEqual({ liveTurnMessageId: null, queuedMessages: [] });
    expect(findTurnsInFlight(null, true, null)).toEqual({ liveTurnMessageId: null, queuedMessages: [] });
  });

  test("keeps a turn in flight between two turns when the next one runs for a message above the newest answer", () => {
    // owner 3 arrived during the turn of owner 1; the server answered owner 1 (answer 4), then started a turn for owner 3
    const messages = [owner(1), toolCall(2), owner(3, "also name today's date"), answer(4)];
    expect(findTurnsInFlight(messages, true, null)).toEqual({ liveTurnMessageId: 3, queuedMessages: [] });
    expect(findTurnsInFlight(messages, true, 3)).toEqual({ liveTurnMessageId: 3, queuedMessages: [] });
    expect(findTurnsInFlight(messages, false, null)).toEqual({ liveTurnMessageId: null, queuedMessages: [] });
    // an answer in parts: the agent wrote a line and works on; its turn stays in flight
    expect(findTurnsInFlight([owner(1), answer(2), owner(3), answer(4, "I'll set it up now.")], true, null)).toEqual({
      liveTurnMessageId: 3,
      queuedMessages: [],
    });
  });

  test("takes the oldest unanswered owner message as the turn in flight until the activity read names one", () => {
    const messages = [owner(1), answer(2), owner(3), toolCall(4)];
    expect(findTurnsInFlight(messages, true, null)).toEqual({ liveTurnMessageId: 3, queuedMessages: [] });
  });

  test("queues the owner messages sent behind the running turn, the optimistic one included", () => {
    const optimistic = owner(undefined, "and Thursday too");
    const messages = [owner(1), answer(2), owner(3), toolCall(4), owner(5, "also check Wednesday"), optimistic];
    const turnsInFlight = findTurnsInFlight(messages, true, null);
    expect(turnsInFlight.liveTurnMessageId).toBe(3);
    expect(turnsInFlight.queuedMessages).toEqual([messages[4], optimistic]);
  });

  test("follows the message the activity read named", () => {
    const messages = [owner(1), answer(2), owner(3), owner(5)];
    expect(findTurnsInFlight(messages, true, 5)).toEqual({ liveTurnMessageId: 5, queuedMessages: [] });
  });

  test("queues every later owner message behind a named turn that already answered in part", () => {
    const messages = [owner(1), toolCall(2), answer(3, "First part."), owner(4, "one more thing")];
    const turnsInFlight = findTurnsInFlight(messages, true, 1);
    expect(turnsInFlight.liveTurnMessageId).toBe(1);
    expect(turnsInFlight.queuedMessages).toEqual([messages[3]]);
  });

  test("clears the queue once the turn ended", () => {
    const messages = [owner(1), owner(2), answer(3)];
    expect(findTurnsInFlight(messages, false, 1).queuedMessages).toEqual([]);
  });
});
