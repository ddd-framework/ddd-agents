import type { AgentInspectedConversation } from "./agent-inspect-types";
import {
  AGENT_CONVERSATION_EXPORT_COLUMNS,
  type AgentConversationExportColumn,
  type AgentConversationExportWords,
  buildAgentConversationExportCsv,
  buildAgentConversationExportFileName,
  buildAgentConversationExportRow,
  buildCsvText,
  CSV_BYTE_ORDER_MARK,
  encodeCsvCell,
  formatAgentConversationExportMoment,
  guardCsvText,
  readAgentConversationExcerpt,
  readAgentConversationExportProgress,
} from "./conversation-list-export";

const WORDS: AgentConversationExportWords = {
  accountLabelById: new Map([[1, { id: 1, label: "Anna" }]]),
  agentSpaceLabelById: new Map([[13, { id: 13, label: "Admin team space" }]]),
  describeOrigin: (conversation) => (conversation.isSubAgentConversation ? "Sub-agent" : "Chat"),
  describeRunState: (runState) => runState.toLowerCase(),
  accountLevelLabel: "Account level",
};

const HEADER = Object.fromEntries(AGENT_CONVERSATION_EXPORT_COLUMNS.map((column) => [column, column])) as Record<AgentConversationExportColumn, string>;

const CONVERSATION: AgentInspectedConversation = {
  aiConversationId: 31064,
  accountId: 1,
  agentSpaceId: 13,
  title: 'Cycle paths, "Saxony" and Thuringia',
  firstOwnerTextExcerpt: "How many campaigns run?\n\nAnswer in one sentence.",
  lastAnswerTextExcerpt: "=SUM(A1:A9) is what a sheet would run",
  purposeName: "Support.Ticket",
  runState: "IDLE",
  created: "2026-11-28 21:07:49",
  lastActivityAt: "2026-11-28 21:17:38",
  lastMessageAt: "2026-11-28 21:18:08",
  costInUSD: 0.158891,
  inputTokens: 696501,
  outputTokens: 5289,
  cachedInputTokens: 391787,
  turnCount: 5,
  failedRowCount: 0,
  modelNames: ["OPENAI.GPT6_LUNA", "OPENAI.GPT6_SOL"],
  subAgentCount: 2,
};

describe("a cell of the export", () => {
  it("guards a text a spreadsheet would run as a formula", () => {
    expect(guardCsvText("=1+1")).toBe("'=1+1");
    expect(guardCsvText("+49 30 1234")).toBe("'+49 30 1234");
    expect(guardCsvText("-cmd")).toBe("'-cmd");
    expect(guardCsvText("@import")).toBe("'@import");
    expect(guardCsvText("\tindented")).toBe("'\tindented");
    expect(guardCsvText("\rreturn")).toBe("'\rreturn");
    expect(guardCsvText("plain = text")).toBe("plain = text");
  });

  it("quotes commas, quotes and line breaks, and leaves numbers as they are", () => {
    expect(encodeCsvCell("a,b")).toBe('"a,b"');
    expect(encodeCsvCell('say "hi"')).toBe('"say ""hi"""');
    expect(encodeCsvCell("two\nlines")).toBe('"two\nlines"');
    expect(encodeCsvCell("plain")).toBe("plain");
    expect(encodeCsvCell(-3)).toBe("-3");
    expect(encodeCsvCell(0.158891)).toBe("0.158891");
    expect(encodeCsvCell(Number.NaN)).toBe("");
    expect(encodeCsvCell(null)).toBe("");
    expect(encodeCsvCell(undefined)).toBe("");
  });

  it("guards before it quotes", () => {
    expect(encodeCsvCell('=HYPERLINK("x","y")')).toBe('"\'=HYPERLINK(""x"",""y"")"');
  });

  it("reads an excerpt as one line", () => {
    expect(readAgentConversationExcerpt("  first\n\n second\tthird ")).toBe("first second third");
    expect(readAgentConversationExcerpt(" \n ")).toBeNull();
    expect(readAgentConversationExcerpt("## Ergebnis\nEs gibt **10 Welten** und `21` Kampagnen")).toBe("Ergebnis Es gibt 10 Welten und 21 Kampagnen");
    expect(readAgentConversationExcerpt(null)).toBeNull();
  });

  it("keeps a power operator that pairs with nothing", () => {
    expect(readAgentConversationExcerpt('python3 -c "print(2**10)"')).toBe('python3 -c "print(2**10)"');
    expect(readAgentConversationExcerpt("2**10 and 3**4")).toBe("2**10 and 3**4");
    expect(readAgentConversationExcerpt("** not bold **")).toBe("** not bold **");
    expect(readAgentConversationExcerpt("snake__case__name and a__b")).toBe("snake__case__name and a__b");
  });

  it("keeps the content of code verbatim", () => {
    expect(readAgentConversationExcerpt('Run `python3 -c "print(2**10)"` now')).toBe('Run python3 -c "print(2**10)" now');
    expect(readAgentConversationExcerpt("Try:\n```python\nprint(2**10)\nx = **kwargs** and __init__\n```\nDone **ok**")).toBe(
      "Try: print(2**10) x = **kwargs** and __init__ Done ok",
    );
    // the server folds the excerpt onto one line: a fence becomes a span of three backticks
    expect(readAgentConversationExcerpt("```python print(2**10) **x** ``` and **bold**")).toBe("python print(2**10) **x** and bold");
    // a block the excerpt cut has no closing fence: the rest is code
    expect(readAgentConversationExcerpt("See ```bash echo **a** b")).toBe("See bash echo **a** b");
    expect(readAgentConversationExcerpt("``a ` b`` and it`s")).toBe("a ` b and it`s");
  });

  it("strips bold that pairs up, also next to code and nested", () => {
    expect(readAgentConversationExcerpt("**`2**10`** is 1024, __really__")).toBe("2**10 is 1024, really");
    expect(readAgentConversationExcerpt("**outer __inner__ text**")).toBe("outer inner text");
    expect(readAgentConversationExcerpt("# Title\n**a** **b**")).toBe("Title a b");
  });

  it("writes a moment of the server as UTC", () => {
    expect(formatAgentConversationExportMoment("2026-11-28 21:07:49")).toBe("2026-11-28T21:07:49Z");
    expect(formatAgentConversationExportMoment(null)).toBeNull();
    expect(formatAgentConversationExportMoment("no moment")).toBeNull();
  });
});

describe("the text of the export", () => {
  it("starts with the byte order mark and ends every line with CRLF", () => {
    const text = buildCsvText(["a", "b"], [[1, "x"], [null, "y,z"]]);
    expect(text).toBe(`${CSV_BYTE_ORDER_MARK}a,b\r\n1,x\r\n,"y,z"\r\n`);
  });

  it("writes a conversation with its labels, words and figures", () => {
    const row = buildAgentConversationExportRow(CONVERSATION, WORDS);
    expect(row).toEqual({
      id: 31064,
      title: 'Cycle paths, "Saxony" and Thuringia',
      firstOwnerText: "How many campaigns run? Answer in one sentence.",
      lastAnswerText: "=SUM(A1:A9) is what a sheet would run",
      space: "Admin team space",
      account: "Anna",
      purpose: "Support.Ticket",
      origin: "Chat",
      runState: "idle",
      turns: 5,
      inputTokens: 696501,
      outputTokens: 5289,
      cachedInputTokens: 391787,
      problems: 0,
      costInUsd: 0.158891,
      models: "OPENAI.GPT6_LUNA, OPENAI.GPT6_SOL",
      subAgents: 2,
      created: "2026-11-28T21:07:49Z",
      lastActivity: "2026-11-28T21:18:08Z",
    });
    const lines = buildAgentConversationExportCsv(HEADER, [row]).slice(CSV_BYTE_ORDER_MARK.length).split("\r\n");
    expect(lines[0]).toBe(AGENT_CONVERSATION_EXPORT_COLUMNS.join(","));
    expect(lines[1]).toBe(
      '31064,"Cycle paths, ""Saxony"" and Thuringia",How many campaigns run? Answer in one sentence.,\'=SUM(A1:A9) is what a sheet would run,Admin team space,Anna,Support.Ticket,Chat,idle,5,696501,5289,391787,0,0.158891,"OPENAI.GPT6_LUNA, OPENAI.GPT6_SOL",2,2026-11-28T21:07:49Z,2026-11-28T21:18:08Z',
    );
    expect(lines[2]).toBe("");
  });

  it("names a conversation without a space, an account or a label by what it has", () => {
    const row = buildAgentConversationExportRow({ aiConversationId: 7, accountId: 99, isSubAgentConversation: true, created: "2026-11-01 08:00:00" }, WORDS);
    expect(row).toMatchObject({
      space: "Account level",
      account: "#99",
      origin: "Sub-agent",
      runState: null,
      title: null,
      models: null,
      turns: 0,
      costInUsd: 0,
      lastActivity: "2026-11-01T08:00:00Z",
    });
    expect(buildAgentConversationExportRow({ aiConversationId: 8, agentSpaceId: 4 }, WORDS)).toMatchObject({ space: "#4", account: null, created: null });
  });
});

describe("the file and the paging of the export", () => {
  it("names the file by its period", () => {
    expect(buildAgentConversationExportFileName({ from: "2026-11-22", to: "2026-11-28" })).toBe("agent-conversations_2026-11-22_2026-11-28.csv");
    expect(buildAgentConversationExportFileName({ from: "2026-11-22" })).toBe("agent-conversations_from-2026-11-22.csv");
    expect(buildAgentConversationExportFileName({ to: "2026-11-28" })).toBe("agent-conversations_until-2026-11-28.csv");
    expect(buildAgentConversationExportFileName({})).toBe("agent-conversations_all.csv");
  });

  it("goes on while the route has more and the cap is not reached", () => {
    expect(readAgentConversationExportProgress(200, { rowCount: 200, hasMore: true })).toEqual({ isDone: false, wasCut: false });
    expect(readAgentConversationExportProgress(260, { rowCount: 60, hasMore: false })).toEqual({ isDone: true, wasCut: false });
    expect(readAgentConversationExportProgress(200, { rowCount: 0, hasMore: true })).toEqual({ isDone: true, wasCut: false });
  });

  it("stops at the cap and says that the list was cut", () => {
    expect(readAgentConversationExportProgress(5000, { rowCount: 200, hasMore: true })).toEqual({ isDone: true, wasCut: true });
    expect(readAgentConversationExportProgress(5000, { rowCount: 200, hasMore: false })).toEqual({ isDone: true, wasCut: false });
    expect(readAgentConversationExportProgress(400, { rowCount: 200, hasMore: true }, 400)).toEqual({ isDone: true, wasCut: true });
  });
});
