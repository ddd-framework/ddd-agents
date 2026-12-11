import { readTraceMoment } from "../../chat/trace/trace-format";
import type { AgentInspectedConversation, AgentInspectLabel } from "./agent-inspect-types";

// The export of the filtered conversations list as a CSV file: which columns it carries, how a cell is written and
// how the file is named. Pure, so the text of the file is covered by tests; the screen reads the pages and downloads.

/** Conversations per request of the export (the list route's cap). */
export const AGENT_CONVERSATION_EXPORT_PAGE_SIZE = 200;

/** The most conversations one export carries; a filtered list beyond it is cut and the reader is told. */
export const AGENT_CONVERSATION_EXPORT_MAX_ROWS = 5000;

/** The columns of the export, in order: the table's, with the tokens split and the two dates as moments. */
export const AGENT_CONVERSATION_EXPORT_COLUMNS = [
  "id",
  "title",
  "firstOwnerText",
  "lastAnswerText",
  "space",
  "account",
  "purpose",
  "origin",
  "runState",
  "turns",
  "inputTokens",
  "outputTokens",
  "cachedInputTokens",
  "problems",
  "costInUsd",
  "models",
  "subAgents",
  "created",
  "lastActivity",
] as const;

export type AgentConversationExportColumn = (typeof AGENT_CONVERSATION_EXPORT_COLUMNS)[number];

export type AgentConversationExportCell = string | number | null | undefined;

export type AgentConversationExportRow = Readonly<Record<AgentConversationExportColumn, AgentConversationExportCell>>;

/** Marks the place of a code part while the prose around it loses its Markdown (private use characters). */
const CODE_PLACEHOLDER_START = "\uE000";
const CODE_PLACEHOLDER_END = "\uE001";

/** A fenced code block on lines of its own: its info string (`python`) is dropped, its lines kept; unclosed: to the end. */
const FENCED_CODE_BLOCK_PATTERN = /(^|\n)[ \t]{0,3}(`{3,}|~{3,})[^\n`]*\n([\s\S]*?)(?:\n[ \t]{0,3}\2[ \t]*(?=\n|$)|(?![\s\S]))/g;

/** An inline code span: a run of backticks, its content, the same run again (never part of a longer run). */
const INLINE_CODE_SPAN_PATTERN = /(?<!`)(`+)(?!`)([\s\S]*?)(?<!`)\1(?!`)/g;

/** Three or more backticks without a closing run: a code block the excerpt cut (or the server folded onto one line). */
const UNCLOSED_CODE_FENCE_PATTERN = /(?<!`)`{3,}(?!`)([\s\S]*)$/;

/**
 * Bold as Markdown writes it: `**` or `__` that pair up around a text that neither starts nor ends with a blank, with
 * no letter or digit right before the opening or right after the closing marker. `2**10` (no pair) and
 * `a__b__c` (inside a word) stay as they are.
 */
const STRONG_EMPHASIS_PATTERN = /(^|[^\p{L}\p{N}\\*_])(\*\*|__)(?![\s*_])([\s\S]*?[^\s\\])\2(?![\p{L}\p{N}*_])/gu;

const ATX_HEADING_MARKER_PATTERN = /(^|\n)[ \t]{0,3}#{1,6}[ \t]+/g;

/**
 * An excerpt of a message as one line: the Markdown marks of bold and headings left out (`**10 Welten**` reads
 * "10 Welten"), code spans and code blocks without their backticks and fences but with their content verbatim
 * (`` `print(2**10)` `` reads "print(2**10)"), a `**` or `__` that pairs with nothing kept as it is, line breaks and
 * runs of blanks as one blank; null for no text.
 */
export const readAgentConversationExcerpt = (text: string | null | undefined): string | null => {
  const codeParts: string[] = [];
  const keepCode = (code: string): string => {
    codeParts.push(code);
    return `${CODE_PLACEHOLDER_START}${codeParts.length - 1}${CODE_PLACEHOLDER_END}`;
  };
  const prose = (text ?? "")
    .replace(/[\uE000\uE001]/g, "")
    .replace(FENCED_CODE_BLOCK_PATTERN, (_match, lineStart: string, _fence: string, code: string) => `${lineStart}${keepCode(` ${code} `)}`)
    .replace(INLINE_CODE_SPAN_PATTERN, (_match, _backticks: string, code: string) => keepCode(code))
    .replace(UNCLOSED_CODE_FENCE_PATTERN, (_match, code: string) => keepCode(code))
    .replace(ATX_HEADING_MARKER_PATTERN, "$1");
  let withoutEmphasis = prose;
  // nested bold (`**a __b__ c**`) loses one level per pass
  for (let pass = 0; pass < 3; pass++) {
    const nextPass = withoutEmphasis.replace(STRONG_EMPHASIS_PATTERN, "$1$3");
    if (nextPass === withoutEmphasis) break;
    withoutEmphasis = nextPass;
  }
  const line = withoutEmphasis
    .replace(new RegExp(`${CODE_PLACEHOLDER_START}(\\d+)${CODE_PLACEHOLDER_END}`, "g"), (_match, index: string) => codeParts[Number(index)] ?? "")
    .replace(/\s+/g, " ")
    .trim();
  return line === "" ? null : line;
};

/**
 * A text cell a spreadsheet must not run as a formula: a text that starts with `=`, `+`, `-`, `@`, a tab or a
 * carriage return gets a leading apostrophe.
 */
export const guardCsvText = (text: string): string => (/^[=+\-@\t\r]/.test(text) ? `'${text}` : text);

/**
 * One cell as RFC 4180 writes it: a number as it is (never guarded: `-3` is a number), a text guarded against
 * formulas and quoted when it holds a comma, a quote or a line break; nothing for no value.
 */
export const encodeCsvCell = (value: AgentConversationExportCell): string => {
  if (value === null || value === undefined) return "";
  if (typeof value === "number") return Number.isFinite(value) ? String(value) : "";
  const text = guardCsvText(value);
  return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
};

/** The byte order mark a spreadsheet reads the file as UTF-8 by. */
export const CSV_BYTE_ORDER_MARK = "﻿";

/** The text of a CSV file (RFC 4180: commas, CRLF line ends, a header line) with a byte order mark before it. */
export const buildCsvText = (header: readonly string[], rows: readonly (readonly AgentConversationExportCell[])[]): string =>
  `${CSV_BYTE_ORDER_MARK}${[header, ...rows].map((row) => row.map(encodeCsvCell).join(",")).join("\r\n")}\r\n`;

/** A date-time of the server (UTC without a zone) as an ISO moment (`2026-11-28T21:07:49Z`); nothing for none. */
export const formatAgentConversationExportMoment = (value: string | null | undefined): string | null => {
  const moment = readTraceMoment(value);
  return moment === null ? null : new Date(moment).toISOString().replace(/\.\d{3}Z$/, "Z");
};

export interface AgentConversationExportWords {
  accountLabelById: ReadonlyMap<number, AgentInspectLabel>;
  agentSpaceLabelById: ReadonlyMap<number, AgentInspectLabel>;
  /** The origin of a conversation in the reader's words. */
  describeOrigin: (conversation: AgentInspectedConversation) => string;
  /** A run state in the reader's words. */
  describeRunState: (runState: string) => string;
  /** How a conversation at the level of its account (no space) is named. */
  accountLevelLabel: string;
}

/** One conversation as the cells of its export row. */
export const buildAgentConversationExportRow = (conversation: AgentInspectedConversation, words: AgentConversationExportWords): AgentConversationExportRow => {
  const spaceLabel = conversation.agentSpaceId ? words.agentSpaceLabelById.get(conversation.agentSpaceId)?.label : undefined;
  const accountLabel = conversation.accountId ? words.accountLabelById.get(conversation.accountId)?.label : undefined;
  return {
    id: conversation.aiConversationId ?? null,
    title: conversation.title ?? null,
    firstOwnerText: readAgentConversationExcerpt(conversation.firstOwnerTextExcerpt),
    lastAnswerText: readAgentConversationExcerpt(conversation.lastAnswerTextExcerpt),
    space: conversation.agentSpaceId ? spaceLabel || `#${conversation.agentSpaceId}` : words.accountLevelLabel,
    account: conversation.accountId ? accountLabel || `#${conversation.accountId}` : null,
    purpose: conversation.purposeName ?? null,
    origin: words.describeOrigin(conversation),
    runState: conversation.runState ? words.describeRunState(conversation.runState) : null,
    turns: conversation.turnCount ?? 0,
    inputTokens: conversation.inputTokens ?? 0,
    outputTokens: conversation.outputTokens ?? 0,
    cachedInputTokens: conversation.cachedInputTokens ?? 0,
    problems: conversation.failedRowCount ?? 0,
    costInUsd: conversation.costInUSD ?? 0,
    models: (conversation.modelNames ?? []).join(", ") || null,
    subAgents: conversation.subAgentCount ?? 0,
    created: formatAgentConversationExportMoment(conversation.created),
    lastActivity: formatAgentConversationExportMoment(conversation.lastMessageAt ?? conversation.lastActivityAt ?? conversation.created),
  };
};

/** The CSV text of the export: the header in the reader's words, one line per conversation, columns in their order. */
export const buildAgentConversationExportCsv = (
  headerByColumn: Readonly<Record<AgentConversationExportColumn, string>>,
  rows: readonly AgentConversationExportRow[],
): string =>
  buildCsvText(
    AGENT_CONVERSATION_EXPORT_COLUMNS.map((column) => headerByColumn[column]),
    rows.map((row) => AGENT_CONVERSATION_EXPORT_COLUMNS.map((column) => row[column])),
  );

/**
 * The name of the export's file with its period: `agent-conversations_2026-11-22_2026-11-28.csv`, an open bound as
 * `from-…` or `until-…`, no bounds as `agent-conversations_all.csv`.
 */
export const buildAgentConversationExportFileName = ({ from, to }: { from?: string; to?: string }): string => {
  const period = from && to ? `${from}_${to}` : from ? `from-${from}` : to ? `until-${to}` : "all";
  return `agent-conversations_${period}.csv`;
};

/**
 * Whether the export goes on after a page, and from where: it stops at the last page (the route says no more, or
 * the page is empty) and at the cap, where it says that the list was cut.
 */
export const readAgentConversationExportProgress = (
  loadedRowCount: number,
  page: { rowCount: number; hasMore: boolean },
  maximumRows: number = AGENT_CONVERSATION_EXPORT_MAX_ROWS,
): { isDone: boolean; wasCut: boolean } => {
  if (!page.hasMore || page.rowCount === 0) return { isDone: true, wasCut: loadedRowCount > maximumRows };
  if (loadedRowCount >= maximumRows) return { isDone: true, wasCut: true };
  return { isDone: false, wasCut: false };
};
