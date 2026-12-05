import { describe, expect, it } from "vitest";
import type { ChatMessage } from "../chat-message";
import { buildMessageTimeMarks, createMessageTimeFormat, formatCallLength, MESSAGE_TIME_PAUSE_MS } from "./message-times";

const ZONE = "Europe/Berlin";
const format = createMessageTimeFormat("de-DE", ZONE, () => Date.parse("2026-11-30T12:00:00Z"));
const at = (utc: string): string => utc.replace("T", " ").replace("Z", "");
const owner = (id: number, utc: string, text = "Frage"): ChatMessage => ({ id, role: "USER", messageType: "TEXT", message: text, createdAt: at(utc) });
const answer = (id: number, utc: string, text = "Antwort"): ChatMessage => ({ id, role: "ASSISTANT", messageType: "TEXT", message: text, createdAt: at(utc) });
const toolStep = (id: number, utc: string): ChatMessage => ({ id, role: "ASSISTANT", messageType: "TOOL_CALL", message: "", createdAt: at(utc) });
const callMarker = (id: number, utc: string, source: string): ChatMessage => ({
  id,
  role: "SYSTEM",
  messageType: "SIGNAL",
  signalSource: source,
  message: "In-app call ended after 252s",
  createdAt: at(utc),
});
const shown = (message: ChatMessage): boolean =>
  message.messageType === "SIGNAL" ? true : message.role === "USER" || (message.role === "ASSISTANT" && message.message !== "");

describe("buildMessageTimeMarks", () => {
  it("puts a day separator with its time before the first message of each day", () => {
    const marks = buildMessageTimeMarks(
      [owner(1, "2026-11-26T15:40:03Z"), answer(2, "2026-11-26T15:40:19Z"), owner(3, "2026-11-30T08:58:14Z")],
      shown,
      format.dayKey,
      false,
    );
    expect(marks[0].daySeparator).toEqual({ withTime: true });
    expect(marks[1].daySeparator).toBeUndefined();
    expect(marks[2].daySeparator).toEqual({ withTime: true });
  });

  it("puts a time head before a turn after a pause of more than 20 minutes, never before the answer", () => {
    const marks = buildMessageTimeMarks(
      [owner(1, "2026-11-30T08:58:14Z"), answer(2, "2026-11-30T09:01:26Z"), owner(3, "2026-11-30T09:31:02Z"), answer(4, "2026-11-30T09:31:20Z")],
      shown,
      format.dayKey,
      false,
    );
    expect(marks[2].timeHead).toBe(true);
    expect(marks[1].timeHead).toBeUndefined();
    expect(marks[3].timeHead).toBeUndefined();
  });

  it("does not count the agent's own steps and run time as a pause: a long turn ends with finished HH:MM", () => {
    const marks = buildMessageTimeMarks(
      [owner(1, "2026-11-30T08:00:00Z"), toolStep(2, "2026-11-30T08:10:00Z"), toolStep(3, "2026-11-30T08:25:00Z"), answer(4, "2026-11-30T08:40:00Z")],
      shown,
      format.dayKey,
      false,
    );
    expect(marks.some((mark) => mark.timeHead)).toBe(false);
    expect(marks[3].finishedAt).toBe(Date.parse("2026-11-30T08:40:00Z"));
  });

  it("keeps the newest turn open while it runs, and gives a short turn no finished time", () => {
    const longRunning = buildMessageTimeMarks([owner(1, "2026-11-30T08:00:00Z"), answer(2, "2026-11-30T08:40:00Z")], shown, format.dayKey, true);
    expect(longRunning[1].finishedAt).toBeUndefined();
    const short = buildMessageTimeMarks(
      [owner(1, "2026-11-30T08:00:00Z"), answer(2, "2026-11-30T08:00:00Z".replace("00:00Z", "00:30Z"))],
      shown,
      format.dayKey,
      false,
    );
    expect(short[1].finishedAt).toBeUndefined();
    expect(MESSAGE_TIME_PAUSE_MS).toBe(20 * 60 * 1000);
  });

  it("lets a voice chat marker stand as the time head of its day and of a pause", () => {
    const marks = buildMessageTimeMarks(
      [callMarker(1, "2026-11-29T20:05:00Z", "PHONE_CALL_STARTED"), owner(2, "2026-11-29T20:05:40Z"), callMarker(3, "2026-11-29T21:09:00Z", "PHONE_CALL_ENDED")],
      shown,
      format.dayKey,
      false,
    );
    expect(marks[0].daySeparator).toEqual({ withTime: false });
    expect(marks[2].timeHead).toBeUndefined();
  });

  it("leaves a message without a stored time (the optimistic one) without marks", () => {
    const marks = buildMessageTimeMarks([{ role: "USER", message: "gleich" }], shown, format.dayKey, false);
    expect(marks[0]).toEqual({ moment: null });
  });
});

describe("createMessageTimeFormat", () => {
  it("writes the clock, the exact moment and the day in the owner's locale and zone", () => {
    const moment = Date.parse("2026-11-30T08:58:14Z");
    expect(format.time(moment)).toBe("09:58");
    expect(format.exact(moment)).toContain("09:58:14");
    expect(format.dayKey(Date.parse("2026-11-29T23:30:00Z"))).toBe("2026-11-30");
    expect(format.day(moment)).toBe("Today");
    expect(format.day(Date.parse("2026-11-29T10:00:00Z"))).toBe("Yesterday");
    expect(format.day(Date.parse("2026-11-24T10:00:00Z"))).toBe("Di., 24. Nov.");
    expect(format.day(Date.parse("2025-11-24T10:00:00Z"))).toBe("24. Nov. 2025");
    expect(format.finished(moment)).toBe("finished 09:58");
  });

  it("treats an empty locale or time zone as missing (Intl would throw)", () => {
    const emptySettings = createMessageTimeFormat("", "", () => Date.parse("2026-11-30T12:00:00Z"));
    expect(() => emptySettings.time(Date.parse("2026-11-30T08:58:14Z"))).not.toThrow();
    expect(() => emptySettings.day(Date.parse("2025-11-24T10:00:00Z"))).not.toThrow();
  });

  it("writes a voice chat's length compact", () => {
    expect(formatCallLength(252)).toBe("4:12 min");
    expect(formatCallLength(42)).toBe("0:42 min");
  });
});
