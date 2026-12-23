import type { ChatMessage } from "../../chat-message";

/**
 * The row label of the timeline line a move of the conversation into another space writes (the backend's
 * `platform:` + `AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON`): a TOOL_MESSAGE row the model never reads.
 */
export const AGENT_SPACE_MOVED_ROW_LABEL = "platform:AGENT_SPACE_MOVED";

/** The two space names of a move's timeline line; null names when the stored text has another shape. */
export interface SpaceMoveLine {
  fromSpaceName: string | null;
  toSpaceName: string | null;
}

/** Whether the row is the timeline line of a move into another space. */
export const isSpaceMoveLine = (message: ChatMessage): boolean =>
  message.messageType === "TOOL_MESSAGE" && message.signalSource === AGENT_SPACE_MOVED_ROW_LABEL;

const JSON_STRING = String.raw`"(?:[^"\\]|\\.)*"`;
const SPACE_MOVE_LINE_PATTERN = new RegExp(`^Conversation moved from (${JSON_STRING}) to (${JSON_STRING})\\.$`);

const parseJsonString = (jsonString: string): string | null => {
  try {
    const parsed: unknown = JSON.parse(jsonString);
    return typeof parsed === "string" && parsed.trim() !== "" ? parsed : null;
  } catch {
    return null;
  }
};

/**
 * The names of the stored line `Conversation moved from "<from>" to "<to>".` (`AgentSpaceMovesService::MOVED_TIMELINE_LINE_TEXT`,
 * each name a JSON string); a text of another shape (an application's own line) gives no names.
 */
export const parseSpaceMoveLine = (messageText: string | null | undefined): SpaceMoveLine => {
  const match = SPACE_MOVE_LINE_PATTERN.exec((messageText ?? "").trim());
  if (match === null) return { fromSpaceName: null, toSpaceName: null };
  const fromSpaceName = parseJsonString(match[1]);
  const toSpaceName = parseJsonString(match[2]);
  return fromSpaceName !== null && toSpaceName !== null ? { fromSpaceName, toSpaceName } : { fromSpaceName: null, toSpaceName: null };
};
