import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeAll, describe, expect, it, vi } from "vitest";
import type { AgentsConversationClient } from "../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../client/AgentsConversationClientContext";
import { mapWireConversationFileSearch } from "../client/http/agents-http-file-search";
import { createInMemoryAgentsConversationClient } from "../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationFileSearch, ConversationFileSearchHit } from "../contract/conversation-file-search";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks, type ConversationWidgetCallbacks } from "../renderer/ConversationWidgetCallbacksContext";
import { ConversationTranscriptReadOnlyContext } from "../renderer/ConversationTranscriptReadOnlyContext";
import type { CanvasState } from "../renderer/canvas/canvas-state";
import {
  FILE_SEARCH_RESULTS_CANVAS_ID,
  fileSearchResultsFormOf,
  formatSnapshotTime,
  mergeHitsIntoAttachedFiles,
  parseFileSearchResultsPayload,
  parseSearchedAt,
  placePathOfHit,
} from "./file-search-results";
import { createFileSearchResultsCanvasBody, createFileSearchResultsConversationWidget } from "./FileSearchResultsConversationWidget";
import { registerFileSearchResultsWidget } from "./registerFileSearchResultsWidget";

/**
 * The `FileSearchResults` widget (board SU-W8): the form by the number of hits (empty, one, 2–5, 6+ with the canvas,
 * the picture grid), the snapshot and "Search again", the hits the viewer may not open as a number, the choice for the
 * next message, the read-only transcript and a view without a reader.
 */

const hit = (index: number, overrides: Partial<ConversationFileSearchHit> = {}): ConversationFileSearchHit => ({
  reference: `drive/${index}`,
  storeName: "drive",
  name: `Report ${index}.pdf`,
  path: `drivespaces/Team/reports/Report ${index}.pdf`,
  isFolder: false,
  sizeBytes: 1000 + index,
  contentType: "application/pdf",
  modifiedAt: "2026-12-01 10:00:00",
  openLink: null,
  rankClass: "PHRASE",
  searchScore: 1,
  matchedBy: null,
  matchedPart: "PASSAGE",
  passage: `the passage of report ${index}`,
  page: 3,
  pageKind: "PAGE",
  line: null,
  nameHighlights: [],
  passageHighlights: [{ start: 4, length: 7 }],
  isBelowCut: false,
  meaningMatchText: null,
  ...overrides,
});

const picture = (index: number): ConversationFileSearchHit =>
  hit(index, { name: `Photo ${index}.jpg`, path: `Photos/Photo ${index}.jpg`, contentType: "image/jpeg", passage: null, page: null, pageKind: null });

const searchOf = (hits: ConversationFileSearchHit[], overrides: Partial<ConversationFileSearch> = {}): ConversationFileSearch => ({
  query: "budget",
  searchedIn: null,
  searchedAt: "2026-12-13T14:32:00Z",
  durationMilliseconds: 120,
  hitCount: hits.length,
  belowCutCount: 0,
  isCut: false,
  searchedPlaces: [{ name: "My drive", hitCount: hits.length }],
  skippedPlaces: [],
  hits,
  hiddenHitCount: 0,
  hitsOmittedForSize: 0,
  ...overrides,
});

const CONVERSATION_ID = 7;
const payload = JSON.stringify({ query: "budget", hitsFromToolCallId: "call_1" });

const clientWith = (fileSearches: Record<string, ConversationFileSearch>): AgentsConversationClient =>
  createInMemoryAgentsConversationClient({
    conversations: [
      {
        conversation: { id: CONVERSATION_ID, agentSpaceKey: 1, title: "Files", status: "IDLE" } as never,
        messages: [],
        fileSearches,
      },
    ],
  });

const Widget = createFileSearchResultsConversationWidget(() => ({}));
const CanvasBody = createFileSearchResultsCanvasBody(() => ({}));

const renderInChat = (node: ReactNode, client: AgentsConversationClient | null, callbacks: Partial<ConversationWidgetCallbacks> = {}, isReadOnly = false) =>
  render(
    <ConversationTranscriptReadOnlyContext.Provider value={isReadOnly}>
      <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: CONVERSATION_ID, ...callbacks }}>
        {client === null ? node : <AgentsConversationClientProvider client={client}>{node}</AgentsConversationClientProvider>}
      </ConversationWidgetContext.Provider>
    </ConversationTranscriptReadOnlyContext.Provider>,
  );

afterEach(() => cleanup());

describe("the model of the file search widget", () => {
  it("reads the block and picks the form by the number of hits", () => {
    expect(parseFileSearchResultsPayload(payload)).toEqual({ query: "budget", title: null, display: null, hitsFromToolCallId: "call_1" });
    expect(parseFileSearchResultsPayload("not json")).toBeNull();
    expect(fileSearchResultsFormOf(searchOf([]))).toBe("empty");
    expect(fileSearchResultsFormOf(searchOf([hit(1)]))).toBe("single");
    expect(fileSearchResultsFormOf(searchOf([1, 2, 3, 4, 5].map((index) => hit(index))))).toBe("list");
    expect(fileSearchResultsFormOf(searchOf([1, 2, 3, 4, 5, 6].map((index) => hit(index))))).toBe("top");
    expect(fileSearchResultsFormOf(searchOf([picture(1), picture(2), hit(3)]))).toBe("grid");
    expect(placePathOfHit(hit(1))).toEqual(["Team", "reports"]);
    expect(formatSnapshotTime("2026-12-13 14:32:05+00:00", "en-GB")).toMatch(/^\d{2}:\d{2}$/);
    expect(formatSnapshotTime(null)).toBeNull();
  });

  it("reads the offsetless search time as UTC, a time with an offset or Z as given", () => {
    expect(parseSearchedAt("2026-12-14 09:04:53")?.toISOString()).toBe("2026-12-14T09:04:53.000Z");
    expect(parseSearchedAt("2026-12-14 10:04:53+01:00")?.toISOString()).toBe("2026-12-14T09:04:53.000Z");
    expect(parseSearchedAt("2026-12-14T09:04:53Z")?.toISOString()).toBe("2026-12-14T09:04:53.000Z");
    expect(parseSearchedAt("not a time")).toBeNull();
    expect(parseSearchedAt(null)).toBeNull();
  });

  it("adds chosen hits to the composer's files once each, the files already there first", () => {
    const merged = mergeHitsIntoAttachedFiles([{ reference: "drive/1", name: "Report 1.pdf", isImage: false }], [hit(1), picture(2)], 12);
    expect(merged.map((file) => file.reference)).toEqual(["drive/1", "drive/2"]);
    expect(merged[1]).toMatchObject({ isImage: true, size: 1002 });
  });

  it("maps the server's answer, ranges and sets included", () => {
    const search = mapWireConversationFileSearch({
      fileSearch: {
        query: "budget",
        searchArguments: { in: "drivespaces/Team" },
        hiddenHitCount: 2,
        skippedPlaces: { elements: [{ name: "Old drive", reason: "not searchable yet", reasonKind: "NOT_SEARCHABLE" }] },
        hits: {
          elements: [
            { reference: "drive/9", name: "Plan.pdf", matchedPassage: "the plan", matchedPage: 2, matchedPageKind: "SLIDE", passageHighlights: { elements: [{ start: 4, length: 4 }, { start: -1, length: 2 }] } },
            { name: "no reference" },
          ],
        },
      },
    });
    expect(search.searchedIn).toBe("drivespaces/Team");
    expect(search.hiddenHitCount).toBe(2);
    expect(search.skippedPlaces[0]?.reasonKind).toBe("NOT_SEARCHABLE");
    expect(search.hits).toHaveLength(1);
    expect(search.hits[0]).toMatchObject({ passage: "the plan", page: 2, pageKind: "SLIDE", passageHighlights: [{ start: 4, length: 4 }] });
  });
});

describe("the file search widget in the chat", () => {
  it("draws the folder icon for a folder hit and the type icon for a file without a picture", async () => {
    const folder = hit(1, { name: "Contracts", path: "drivespaces/Team/Contracts", isFolder: true, contentType: null, passage: null, page: null, pageKind: null });
    const document = hit(2);
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: searchOf([folder, document]) }));
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(2));
    const [folderOption, documentOption] = screen.getAllByRole("option");
    expect(folderOption?.querySelector('[data-file-kind="folder"]')).not.toBeNull();
    expect(documentOption?.querySelector('[data-file-kind="pdf"]')).not.toBeNull();
    expect(documentOption?.querySelector('[data-file-kind="folder"]')).toBeNull();
  });

  it("shows 2–5 hits as rows with their passage, one tab stop and the snapshot", async () => {
    const hits = [1, 2, 3, 4, 5].map((index) => hit(index));
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: searchOf(hits) }));
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "list"));
    const listbox = screen.getByRole("listbox");
    expect(listbox).toHaveAttribute("tabindex", "0");
    expect(screen.getAllByRole("option")).toHaveLength(5);
    expect(screen.getAllByRole("option").every((option) => !option.hasAttribute("tabindex"))).toBe(true);
    expect(listbox).toHaveTextContent("the passage of report 5");
    expect(screen.getByTestId("file-search-results-widget-snapshot")).toHaveTextContent(/As of \d{2}:\d{2}/);
    expect(screen.getByTestId("file-search-results-widget-live")).toHaveTextContent("5 hits");
    fireEvent.keyDown(listbox, { key: "End" });
    expect(listbox.getAttribute("aria-activedescendant")).toBe(screen.getAllByRole("option")[4]?.id);
  });

  it("shows the best three of 6+ hits without passage, 'All n in the view', and opens the canvas when delivered live", async () => {
    const hits = [1, 2, 3, 4, 5, 6, 7].map((index) => hit(index));
    const openCanvas = vi.fn();
    renderInChat(<Widget payload={payload} messageId={10} justDelivered />, clientWith({ call_1: searchOf(hits) }), {
      openCanvas,
      hostHasCanvasSurface: true,
    });
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "top"));
    expect(screen.getAllByRole("option")).toHaveLength(3);
    expect(screen.getByRole("listbox")).not.toHaveTextContent("the passage of report 1");
    expect(screen.getByTestId("file-search-results-widget-all")).toHaveTextContent("All 7 in the view");
    await waitFor(() => expect(openCanvas).toHaveBeenCalledTimes(1));
    expect(openCanvas.mock.calls[0]?.[0]).toMatchObject({ canvasId: FILE_SEARCH_RESULTS_CANVAS_ID, origin: "deliveredInMessage" });
  });

  it("shows mostly pictures as a grid of 11 tiles and the rest as +N", async () => {
    const hits = Array.from({ length: 14 }, (_, index) => picture(index + 1));
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: searchOf(hits) }), { hostHasCanvasSurface: true });
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "grid"));
    expect(screen.getAllByRole("option")).toHaveLength(11);
    expect(screen.getByTestId("file-search-results-widget-all")).toHaveTextContent("+3 more");
  });

  it("names where it searched and what it left out when nothing was found, with next steps", async () => {
    const sendMessageToChat = vi.fn();
    const search = searchOf([], {
      searchedIn: "drivespaces/Team",
      skippedPlaces: [{ name: "Old drive", reason: "not readable yet", reasonKind: "NOT_SEARCHABLE" }],
    });
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: search }), { sendMessageToChat });
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "empty"));
    expect(screen.getByTestId("file-search-results-widget-searched-places")).toHaveTextContent("My drive");
    expect(screen.getByTestId("file-search-results-widget-skipped-places")).toHaveTextContent("Old drive (not readable yet)");
    fireEvent.click(screen.getByText("Search everywhere"));
    expect(sendMessageToChat).toHaveBeenCalledWith("Search everywhere for “budget”");
  });

  it("counts the hits the viewer may not open, never shows them", async () => {
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: searchOf([hit(1), hit(2)], { hiddenHitCount: 3 }) }));
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget-hidden")).toHaveTextContent("3 more hits you may not open"));
    expect(screen.getAllByRole("option")).toHaveLength(2);
  });

  it("searches again without a new message and shows the fresh hits", async () => {
    const client = clientWith({ call_1: searchOf([hit(1), hit(2)]), "call_1#again": searchOf([hit(1), hit(2), hit(3)]) });
    const postMessage = vi.spyOn(client, "postMessage");
    renderInChat(<Widget payload={payload} messageId={10} />, client);
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(2));
    await act(async () => {
      fireEvent.click(screen.getByTestId("file-search-results-widget-search-again"));
    });
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(3));
    expect(postMessage).not.toHaveBeenCalled();
  });

  it("offers no 'Search again' in a read-only transcript and says so without a reader", async () => {
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: searchOf([hit(1), hit(2)]) }), {}, true);
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(2));
    expect(screen.queryByTestId("file-search-results-widget-search-again")).toBeNull();
    cleanup();
    renderInChat(<Widget payload={payload} messageId={10} />, null);
    expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-state", "unavailable");
  });

  it("fails clearly when the read does not answer in time", async () => {
    vi.useFakeTimers();
    try {
      const client = clientWith({});
      client.getConversationFileSearch = () => new Promise<ConversationFileSearch>(() => {});
      const TimedWidget = createFileSearchResultsConversationWidget(() => ({ readTimeoutMs: 50 }));
      renderInChat(<TimedWidget payload={payload} messageId={10} />, client);
      await act(async () => {
        vi.advanceTimersByTime(60);
      });
      expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-state", "failed");
    } finally {
      vi.useRealTimers();
    }
  });
});

describe("the file search canvas", () => {
  // the anchor message's fence is found only for a registered widget name
  beforeAll(() => registerFileSearchResultsWidget());
  const canvas: CanvasState = {
    canvasId: FILE_SEARCH_RESULTS_CANVAS_ID,
    instanceId: `${FILE_SEARCH_RESULTS_CANVAS_ID}:message:10`,
    anchor: { kind: "message", messageId: 10 },
    origin: "widgetClick",
    mountGeneration: 1,
  };
  const anchorMessageMarkdown = `Here they are.\n\n\`\`\`widget\n${JSON.stringify({ type: "FileSearchResults", ...JSON.parse(payload) })}\n\`\`\``;

  it("lists every hit with its passage and attaches the chosen ones to the next message", async () => {
    const hits = [1, 2, 3, 4, 5, 6, 7].map((index) => hit(index));
    const addComposerWidget = vi.fn(() => "composer-1");
    renderInChat(<CanvasBody canvas={canvas} anchorMessageMarkdown={anchorMessageMarkdown} />, clientWith({ call_1: searchOf(hits) }), {
      addComposerWidget,
    });
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(7));
    const listbox = screen.getByRole("listbox");
    expect(listbox).toHaveAttribute("aria-multiselectable", "true");
    expect(listbox).toHaveTextContent("the passage of report 7");
    fireEvent.keyDown(listbox, { key: " " });
    fireEvent.keyDown(listbox, { key: "ArrowDown" });
    fireEvent.keyDown(listbox, { key: " " });
    expect(screen.getAllByRole("option")[0]).toHaveAttribute("aria-selected", "true");
    fireEvent.click(screen.getByTestId("file-search-results-widget-canvas-attach"));
    expect(addComposerWidget).toHaveBeenCalledWith("AttachedFiles", {
      files: [
        expect.objectContaining({ reference: "drive/1", name: "Report 1.pdf", isImage: false }),
        expect.objectContaining({ reference: "drive/2" }),
      ],
    });
    expect(screen.getByTestId("file-search-results-widget-canvas-live")).toHaveTextContent("2 files attached to your next message");
  });

  it("adds to the files the composer already holds", async () => {
    const replaceComposerWidgetFields = vi.fn();
    renderInChat(<CanvasBody canvas={canvas} anchorMessageMarkdown={anchorMessageMarkdown} />, clientWith({ call_1: searchOf([hit(1), hit(2)]) }), {
      composerWidgets: [{ composerWidgetId: "files-1", widgetName: "AttachedFiles", fields: { files: [{ reference: "media/4", name: "logo.png", isImage: true }] } }],
      replaceComposerWidgetFields,
    });
    await waitFor(() => expect(screen.getAllByRole("option")).toHaveLength(2));
    fireEvent.keyDown(screen.getByRole("listbox"), { key: " " });
    fireEvent.click(screen.getByTestId("file-search-results-widget-canvas-attach"));
    expect(replaceComposerWidgetFields).toHaveBeenCalledWith("files-1", {
      files: [expect.objectContaining({ reference: "media/4" }), expect.objectContaining({ reference: "drive/1" })],
    });
  });
});
