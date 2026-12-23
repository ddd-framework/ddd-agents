import type { ChatMessage } from "../../chat-message";

/**
 * The row label of the timeline line a move of the conversation into another space writes (the backend's
 * `platform:` + `AgentSpaceMovesService::MOVED_TIMELINE_LINE_REASON`): a TOOL_MESSAGE row the model never reads.
 */
export const AGENT_SPACE_MOVED_ROW_LABEL = "platform:AGENT_SPACE_MOVED";

/**
 * One side of a move as the line's data block stores it (backend `AgentSpaceMoveLineSpace`): kind (`SHARED`, `PERSONAL`,
 * `RECORD`, `APPLICATION`; null without a space), id, the key the host reads the name by
 * (`AgentsEnvironment.readAgentSpaceName`; null for a side without a key) and the name the mover saw. The host may name
 * the whole side through `AgentsEnvironment.readSpaceMoveLineSpaceName`.
 */
export interface SpaceMoveLineSpace {
  kind: string | null;
  agentSpaceId: number | null;
  agentSpaceKey: number | null;
  name: string;
}

/**
 * The two spaces of a move's timeline line: the stored names (null when the stored text has another shape) and, on a
 * line written with its data block, both spaces (null on an older line).
 */
export interface SpaceMoveLine {
  fromSpaceName: string | null;
  toSpaceName: string | null;
  fromSpace?: SpaceMoveLineSpace | null;
  toSpace?: SpaceMoveLineSpace | null;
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
 * The data block after the readable line: `<!-- agentSpaceMove {"from":{…},"to":{…}} -->` (backend
 * `AgentSpaceMoveLine::DATA_BLOCK_PATTERN`). Its JSON is one line with `<` and `>` escaped, so the object holds
 * neither and a match never runs across another comment or into the readable line; the LAST block is the line's own.
 */
const SPACE_MOVE_DATA_BLOCK_PATTERN = /<!--[ \t]*agentSpaceMove[ \t]+(\{[^<>\r\n]*\})[ \t]*-->/g;

const readSpaceMoveLineSpace = (sideData: unknown): SpaceMoveLineSpace | null => {
  if (typeof sideData !== "object" || sideData === null) return null;
  const { kind, id, key, name } = sideData as Record<string, unknown>;
  if (typeof name !== "string") return null;
  return {
    kind: typeof kind === "string" ? kind : null,
    agentSpaceId: typeof id === "number" && Number.isInteger(id) ? id : null,
    agentSpaceKey: typeof key === "number" && Number.isInteger(key) ? key : null,
    name,
  };
};

/** Both spaces of the line's data block; null for a text without a readable block (a line written before it existed). */
export const parseSpaceMoveDataBlock = (messageText: string | null | undefined): { fromSpace: SpaceMoveLineSpace; toSpace: SpaceMoveLineSpace } | null => {
  const match = [...(messageText ?? "").matchAll(SPACE_MOVE_DATA_BLOCK_PATTERN)].at(-1);
  if (match === undefined) return null;
  try {
    const lineData: unknown = JSON.parse(match[1]);
    if (typeof lineData !== "object" || lineData === null) return null;
    const fromSpace = readSpaceMoveLineSpace((lineData as Record<string, unknown>).from);
    const toSpace = readSpaceMoveLineSpace((lineData as Record<string, unknown>).to);
    return fromSpace !== null && toSpace !== null ? { fromSpace, toSpace } : null;
  } catch {
    return null;
  }
};

const nonBlankOrNull = (name: string | null | undefined): string | null => (name !== undefined && name !== null && name.trim() !== "" ? name : null);

/**
 * The spaces of the stored line `Conversation moved from "<from>" to "<to>".` (`AgentSpaceMovesService::MOVED_TIMELINE_LINE_TEXT`,
 * each name a JSON string), followed on a newer line by its data block: the names come from the block, else from the
 * readable line; a text of another shape without a block (an application's own line) gives no names.
 */
export const parseSpaceMoveLine = (messageText: string | null | undefined): SpaceMoveLine => {
  const text = messageText ?? "";
  const dataBlock = parseSpaceMoveDataBlock(text);
  const readableLine = text.replace(SPACE_MOVE_DATA_BLOCK_PATTERN, "").trim();
  const match = SPACE_MOVE_LINE_PATTERN.exec(readableLine);
  const lineFromSpaceName = match !== null ? parseJsonString(match[1]) : null;
  const lineToSpaceName = match !== null ? parseJsonString(match[2]) : null;
  const fromSpaceName = nonBlankOrNull(dataBlock?.fromSpace.name) ?? lineFromSpaceName;
  const toSpaceName = nonBlankOrNull(dataBlock?.toSpace.name) ?? lineToSpaceName;
  const names = fromSpaceName !== null && toSpaceName !== null ? { fromSpaceName, toSpaceName } : { fromSpaceName: null, toSpaceName: null };
  return { ...names, fromSpace: dataBlock?.fromSpace ?? null, toSpace: dataBlock?.toSpace ?? null };
};
