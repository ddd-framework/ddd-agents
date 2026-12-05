import { useMemo } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { translateText } from "../../provider/environment";
import { readTraceMoment } from "../trace/trace-format";
import type { ChatMessage } from "../chat-message";
import { isTurnInitiatorMessage } from "../controller/turn-initiators";
import { PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES } from "../last-wire-message-is-unanswered-user-message";

/**
 * When what was written in the chat: the day separators, the time heads after a pause, the "finished HH:MM" under a
 * long turn's answer and the exact time of each message.
 *
 * - `turns` (B): a separator before the first message of each day ("Today · 09:58"; without the time when a voice chat
 *   marker opens the day, it shows its own), a time head ("10:31") before a message that starts a turn more than
 *   {@link MESSAGE_TIME_PAUSE_MS} after the message before it. The agent's own steps and run time never cause one: the
 *   answer stays with its question, and a turn that took longer than the pause ends with "finished 10:24" under its
 *   answer. The exact time of each message on hover / keyboard focus, on touch by a tap.
 * - `everyMessage` (C): `turns` plus a quiet time under every message.
 */
export type MessageTimesMode = "turns" | "everyMessage";

/** The pause between two messages after which the next turn gets a time head, and the turn length that earns "finished". */
export const MESSAGE_TIME_PAUSE_MS = 20 * 60 * 1000;

/** What stands at one message of the list (by its index); every field is absent when nothing does. */
export interface MessageTimeMarks {
  /** The message's moment (ms); null for a message without one (the owner's message before the server stored it). */
  moment: number | null;
  /** A day separator stands before the message; `withTime` names the time in it ("Today · 09:58"). */
  daySeparator?: { withTime: boolean };
  /** A time head stands before the message (a turn after a pause). */
  timeHead?: boolean;
  /** "finished HH:MM" stands under the message: the last answer of a turn that ran longer than the pause. */
  finishedAt?: number;
}

/** A voice chat (phone call) lifecycle marker: the list shows it as a centred chip that carries its own time. */
export const isCallMarkerMessage = (message: ChatMessage): boolean =>
  message.messageType === "SIGNAL" && PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES.includes(message.signalSource ?? "");

/**
 * The time marks of a message list (pure). `isShown` says which messages the list renders as a row; `dayKeyOf` maps a
 * moment to its calendar day in the owner's time zone; `isTurnRunning` keeps the newest turn open (no "finished" before
 * it ended).
 */
export const buildMessageTimeMarks = (
  messages: readonly ChatMessage[],
  isShown: (message: ChatMessage) => boolean,
  dayKeyOf: (moment: number) => string,
  isTurnRunning: boolean,
): MessageTimeMarks[] => {
  // `createdAt` is the moment; `createdDate` is a calendar date only and would read as midnight
  const marks: MessageTimeMarks[] = messages.map((message) => ({ moment: readTraceMoment(message.createdAt) }));
  let previousMoment: number | null = null;
  let previousDayKey: string | null = null;
  let turnStartedAt: number | null = null;
  let lastAnswerIndexOfTurn: number | null = null;
  const closeTurn = () => {
    if (turnStartedAt === null || lastAnswerIndexOfTurn === null) return;
    const answeredAt = marks[lastAnswerIndexOfTurn].moment;
    if (answeredAt !== null && answeredAt - turnStartedAt > MESSAGE_TIME_PAUSE_MS) marks[lastAnswerIndexOfTurn].finishedAt = answeredAt;
  };
  messages.forEach((message, index) => {
    const moment = marks[index].moment;
    if (moment === null) return;
    const isCallMarker = isCallMarkerMessage(message);
    const startsTurn = isTurnInitiatorMessage(message);
    const shown = isShown(message);
    // separators stand before a row the owner sees or before the message that started a turn (its trace follows it)
    if (shown || startsTurn || isCallMarker) {
      const dayKey = dayKeyOf(moment);
      if (dayKey !== previousDayKey) {
        marks[index].daySeparator = { withTime: !isCallMarker };
        previousDayKey = dayKey;
      } else if ((startsTurn || isCallMarker) && previousMoment !== null && moment - previousMoment > MESSAGE_TIME_PAUSE_MS) {
        // a voice chat marker is a time head of its own (it shows its time)
        if (!isCallMarker) marks[index].timeHead = true;
      }
    }
    if (startsTurn) {
      closeTurn();
      turnStartedAt = moment;
      lastAnswerIndexOfTurn = null;
    }
    if (shown && message.role === "ASSISTANT" && turnStartedAt !== null) lastAnswerIndexOfTurn = index;
    // every message moves the clock, the agent's tool steps too: a pause is a pause of the whole conversation
    previousMoment = moment;
  });
  if (!isTurnRunning) closeTurn();
  return marks;
};

/** The words and figures of the message times in the owner's locale and time zone. */
export interface MessageTimeFormat {
  /** The clock time of a moment: `09:58`. */
  time: (moment: number) => string;
  /** The exact moment with the zone: `Mo., 30. Nov. 2026, 09:58:14 MEZ`. */
  exact: (moment: number) => string;
  /** The day of a moment for a separator: `Today`, `Yesterday`, `Mo., 24. Nov.`, `24. Nov. 2025` (another year). */
  day: (moment: number) => string;
  /** The calendar day of a moment in the owner's time zone, as a key (`2026-11-30`). */
  dayKey: (moment: number) => string;
  /** "finished 10:24". */
  finished: (moment: number) => string;
}

const DAY_MS = 24 * 60 * 60 * 1000;

/** Builds the formatters (undefined locale / zone: the runtime's). `now` is injected for tests. */
export const createMessageTimeFormat = (locale?: string | null, timeZone?: string | null, now: () => number = Date.now): MessageTimeFormat => {
  const localeOrDefault = locale || undefined; // "" is no language tag (Intl would throw)
  const zone = timeZone || undefined; // "" is no time zone (Intl would throw)
  const clock = new Intl.DateTimeFormat(localeOrDefault, { hour: "2-digit", minute: "2-digit", timeZone: zone });
  const exactFormat = new Intl.DateTimeFormat(localeOrDefault, {
    weekday: "short",
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    timeZoneName: "short",
    timeZone: zone,
  });
  const dayOfThisYear = new Intl.DateTimeFormat(localeOrDefault, { weekday: "short", day: "numeric", month: "short", timeZone: zone });
  const dayOfAnotherYear = new Intl.DateTimeFormat(localeOrDefault, { day: "numeric", month: "short", year: "numeric", timeZone: zone });
  const dayKeyParts = new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", day: "2-digit", timeZone: zone });
  const dayKey = (moment: number): string => dayKeyParts.format(moment);
  const yearOf = (moment: number): string => dayKey(moment).slice(0, 4);
  return {
    time: (moment) => clock.format(moment),
    exact: (moment) => exactFormat.format(moment),
    dayKey,
    day: (moment) => {
      const today = now();
      const key = dayKey(moment);
      if (key === dayKey(today)) return translateText("Today");
      if (key === dayKey(today - DAY_MS)) return translateText("Yesterday", undefined, "chat-day");
      return yearOf(moment) === yearOf(today) ? dayOfThisYear.format(moment) : dayOfAnotherYear.format(moment);
    },
    finished: (moment) => translateText("finished %time%", { time: clock.format(moment) }, "chat-turn-end"),
  };
};

/** The formatters of the owner's locale and time zone (`AgentsEnvironment.useOwnerSettings`), else the runtime's. */
export const useMessageTimeFormat = (): MessageTimeFormat => {
  const { locale, dateLocale, timeZone } = useAgentsOwnerSettings();
  // an empty string is no locale (Intl throws "Invalid language tag"): it falls back like a missing one
  const shownLocale = dateLocale || locale || undefined;
  return useMemo(() => createMessageTimeFormat(shownLocale, timeZone), [shownLocale, timeZone]);
};

/** `252` → `4:12 min`: the length of a voice chat, compact as the chat's marker shows it. */
export const formatCallLength = (durationSeconds: number): string => {
  const safeSeconds = Math.max(0, Math.round(durationSeconds));
  const clock = `${Math.floor(safeSeconds / 60)}:${String(safeSeconds % 60).padStart(2, "0")}`;
  return translateText("%clock% min", { clock }, "voice-call-length");
};
