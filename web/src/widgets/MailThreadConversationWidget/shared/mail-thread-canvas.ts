import type { CanvasId } from "../../../renderer/canvas/canvas-behaviours";
import type { MailThreadPayload } from "./mail-thread-payload";

/** The canvas of the `MailThread` widget: a long thread beside the chat, re-read from its anchor message. */
export const MAIL_THREAD_CANVAS_ID: CanvasId = "mailThread";

/** More mails than this (with the left-out older ones) open the thread in the canvas. */
export const MAIL_THREAD_INLINE_MESSAGE_LIMIT = 3;

/** A body longer than this many characters opens the thread in the canvas. */
export const MAIL_THREAD_INLINE_BODY_CHARACTERS = 1500;

/** Whether the thread is too long for the chat column: more than 3 mails, or a body over about 1 500 characters. */
export const exceedsMailThreadInlineLimit = (thread: MailThreadPayload): boolean =>
  thread.messages.length + thread.omittedMessageCount > MAIL_THREAD_INLINE_MESSAGE_LIMIT ||
  thread.messages.some((message) => message.bodyText.length > MAIL_THREAD_INLINE_BODY_CHARACTERS);

/** The names of the thread's senders, each once, in the order they first wrote (at most `maximum`). */
export const readMailThreadSenderNames = (thread: MailThreadPayload, maximum: number): string[] =>
  thread.messages
    .map((message) => message.fromName ?? message.from)
    .filter((senderName, senderIndex, senderNames) => senderName !== "" && senderNames.indexOf(senderName) === senderIndex)
    .slice(0, maximum);
