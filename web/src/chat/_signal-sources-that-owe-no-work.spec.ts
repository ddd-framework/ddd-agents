import { afterEach, describe, expect, test } from "vitest";
import { setAgentsEnvironment } from "../provider/environment";
import { isSignalSourceThatOwesNoWork, lastWireMessageIsUnansweredUserMessage, registerSignalSourcesThatOweNoWork } from "./last-wire-message-is-unanswered-user-message";
import type { ChatMessage } from "./chat-message";

const signal = (signalSource: string): ChatMessage =>
  ({ id: 2, indexInConversation: 2, authorType: "USER", messageType: "SIGNAL", signalSource, message: "x" }) as ChatMessage;
const answered = { id: 1, indexInConversation: 1, authorType: "ASSISTANT", messageType: "TEXT", message: "x" } as ChatMessage;

describe("signal sources that owe no work beyond the package's own", () => {
  afterEach(() => setAgentsEnvironment({}));

  test("a source of another package owes work until that package registers it", () => {
    expect(isSignalSourceThatOwesNoWork("TEST_PACKAGE_SOURCE")).toBe(false);
    expect(lastWireMessageIsUnansweredUserMessage([answered, signal("TEST_PACKAGE_SOURCE")])).toBe(true);
    registerSignalSourcesThatOweNoWork("TEST_PACKAGE_SOURCE", " ");
    expect(isSignalSourceThatOwesNoWork("TEST_PACKAGE_SOURCE")).toBe(true);
    expect(lastWireMessageIsUnansweredUserMessage([answered, signal("TEST_PACKAGE_SOURCE")])).toBe(false);
  });

  test("an app lists its own in the environment", () => {
    expect(isSignalSourceThatOwesNoWork("DRIVE_FILE_CHANGED_BY_PERSON")).toBe(false);
    setAgentsEnvironment({ furtherSignalSourcesThatOweNoWork: ["DRIVE_FILE_CHANGED_BY_PERSON"] });
    expect(isSignalSourceThatOwesNoWork("DRIVE_FILE_CHANGED_BY_PERSON")).toBe(true);
    expect(isSignalSourceThatOwesNoWork(undefined)).toBe(false);
  });
});
