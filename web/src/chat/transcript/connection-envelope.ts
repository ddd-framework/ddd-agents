/**
 * The envelope of a chat connection's turn text, taken apart for display — the inverse of the server's
 * `AgentConnectionInboundService::buildTurnText()`. The stored owner message of a turn that came from a chat (Slack)
 * is what the model reads:
 *
 *     [Slack #int-support: channelId C123, threadId 1733.44]
 *
 *     Marius (Slack, #int-support, addressed you): was siehst du hier?
 *     ```widget {"type":"AttachedFiles", …}```
 *
 * A transcript shows each message as the chat's bubble with a chip of its origin (channel, author, how it was meant
 * for the agent, thread level) instead of that text; the raw envelope only with debug on. A text that is no envelope
 * parses to null and stays as it is.
 */

/** How a message of the turn was meant for the agent, as the envelope says it. */
export type ConnectionEnvelopeMarker = "MENTION" | "ADDRESSED_SURE" | "ADDRESSED_UNSURE" | "CORRECTION";

/** The head line of the envelope: where the answer goes. */
export interface ConnectionEnvelopePlace {
  /** The chat provider as the envelope names it (`Slack`). */
  provider: string;
  /** The channel as the envelope names it (`#int-support`). */
  channelLabel: string;
  channelId: string;
  /** The thread the turn answers in; null at the top level. */
  threadId: string | null;
}

/** One message of the turn. */
export interface ConnectionEnvelopeMessage {
  authorName: string;
  provider: string;
  channelLabel: string;
  marker: ConnectionEnvelopeMarker;
  /** The message's own text with its blocks (the `AttachedFiles` block of its files), without the envelope. */
  text: string;
}

export interface ConnectionEnvelope {
  /** The head line; null for a turn text without one. */
  place: ConnectionEnvelopePlace | null;
  messages: ConnectionEnvelopeMessage[];
}

const PLACE_LINE = /^\[(\S+) (.+?): channelId ([^,\]\s]+)(?:, threadId ([^\]\s]+)|, top level)\]\s*$/;
const MESSAGE_START = /^(.+?) \(([A-Za-z][\w ]*?), ([^,\n]+?), (addressed you|did not mention you; [^)\n]*?)\): ?/gm;

const markerOf = (how: string): ConnectionEnvelopeMarker => {
  if (how === "addressed you") return "MENTION";
  if (how.includes("maybe meant for you")) return "ADDRESSED_UNSURE";
  if (how.includes("was not meant for you")) return "CORRECTION";
  return "ADDRESSED_SURE";
};

/** The envelope of a turn text, or null when the text is no envelope (no message line of a chat). */
export const parseConnectionEnvelope = (turnText: string): ConnectionEnvelope | null => {
  const text = turnText.replace(/\r\n/g, "\n");
  const firstLineEnd = text.indexOf("\n");
  const firstLine = (firstLineEnd === -1 ? text : text.slice(0, firstLineEnd)).trim();
  const placeMatch = PLACE_LINE.exec(firstLine);
  const place: ConnectionEnvelopePlace | null = placeMatch
    ? { provider: placeMatch[1], channelLabel: placeMatch[2], channelId: placeMatch[3], threadId: placeMatch[4] ?? null }
    : null;
  const body = placeMatch ? (firstLineEnd === -1 ? "" : text.slice(firstLineEnd + 1)) : text;
  const starts: { index: number; length: number; authorName: string; provider: string; channelLabel: string; marker: ConnectionEnvelopeMarker }[] = [];
  MESSAGE_START.lastIndex = 0;
  for (let match = MESSAGE_START.exec(body); match !== null; match = MESSAGE_START.exec(body)) {
    starts.push({ index: match.index, length: match[0].length, authorName: match[1].trim(), provider: match[2], channelLabel: match[3], marker: markerOf(match[4]) });
  }
  // A person's text is written into the envelope as it is: a line of it that looks like a message start of ANOTHER
  // place (provider or channel) is text, not a message. A forged line of the same place still parses as a message
  // (the model reads the same text); the chip is a reading aid, never proof of who wrote.
  const firstStart = starts[0];
  const startsOfThePlace = starts.filter(
    (start) =>
      start.provider === (place?.provider ?? firstStart?.provider) && start.channelLabel === (place?.channelLabel ?? firstStart?.channelLabel),
  );
  starts.length = 0;
  starts.push(...startsOfThePlace);
  if (starts.length === 0) return null;
  // the envelope starts with its first message: text before it (other than blank lines) is no envelope of ours
  if (body.slice(0, starts[0].index).trim() !== "") return null;
  const messages = starts.map((start, position) => {
    const end = position + 1 < starts.length ? starts[position + 1].index : body.length;
    return {
      authorName: start.authorName,
      provider: start.provider,
      channelLabel: start.channelLabel,
      marker: start.marker,
      text: body.slice(start.index + start.length, end).replace(/\s+$/, ""),
    };
  });
  return { place, messages };
};
