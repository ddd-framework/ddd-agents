import { cleanup, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it } from "vitest";
import type { AgentsConversationClient } from "../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../client/AgentsConversationClientContext";
import { mapWireConversationFileSearch } from "../client/http/agents-http-file-search";
import { createInMemoryAgentsConversationClient } from "../client/testing/createInMemoryAgentsConversationClient";
import {
  type ConversationFileSearch,
  type ConversationFileSearchHit,
  type ConversationFileSearchResultSet,
  fileSearchResultSetsOf,
} from "../contract/conversation-file-search";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../renderer/ConversationWidgetCallbacksContext";
import { withNextPageOfPlace } from "./file-search-results";
import { createFileSearchResultsConversationWidget } from "./FileSearchResultsConversationWidget";

/**
 * The `FileSearchResults` widget place by place: one set per place (our drive, each connected root) with its own
 * heading, count, listbox and "More"; the "More" of one set reads that place's next page only and never changes
 * another set; a search without sets (an older server) is grouped by each hit's place.
 */

const hit = (reference: string, path: string): ConversationFileSearchHit => ({
  reference,
  storeName: "drive",
  name: path.split("/").pop() ?? reference,
  path,
  isFolder: false,
  sizeBytes: 100,
  contentType: "application/pdf",
  modifiedAt: null,
  openLink: null,
  rankClass: "PHRASE",
  searchScore: 1,
  matchedBy: null,
  matchedPart: null,
  passage: null,
  page: null,
  pageKind: null,
  line: null,
  nameHighlights: [],
  passageHighlights: [],
  isBelowCut: false,
  meaningMatchText: null,
});

const setOf = (placeKey: string, name: string, hits: ConversationFileSearchHit[], overrides: Partial<ConversationFileSearchResultSet> = {}): ConversationFileSearchResultSet => ({
  placeKey,
  name,
  mountPath: placeKey === "own" ? "" : placeKey,
  isConnectedDrive: placeKey !== "own",
  status: "SEARCHED",
  hits,
  hitCount: hits.length,
  hasMore: false,
  continuation: null,
  isCutByDeadline: false,
  hiddenHitCount: 0,
  ...overrides,
});

const searchOfSets = (resultSets: ConversationFileSearchResultSet[]): ConversationFileSearch => ({
  query: "offer",
  searchedIn: null,
  searchedAt: null,
  durationMilliseconds: 10,
  hitCount: resultSets.reduce((sum, resultSet) => sum + resultSet.hits.length, 0),
  belowCutCount: 0,
  isCut: resultSets.some((resultSet) => resultSet.hasMore),
  searchedPlaces: resultSets.map((resultSet) => ({ name: resultSet.name, hitCount: resultSet.hitCount, mountPath: resultSet.mountPath, placeKey: resultSet.placeKey })),
  skippedPlaces: [],
  hits: resultSets.flatMap((resultSet) => resultSet.hits),
  hiddenHitCount: 0,
  hitsOmittedForSize: 0,
  resultSets,
});

const firstSearch = searchOfSets([
  setOf("own", "our drive", [hit("drive/1", "Team/Offer 1.pdf")]),
  setOf("drivespaces/sales", "Sales", [hit("external/s1", "drivespaces/sales/Offer s1.pdf"), hit("external/s2", "drivespaces/sales/Offer s2.pdf")], { hasMore: true, continuation: "fSales00001" }),
  setOf("drivespaces/marketing", "Marketing", [], { status: "TIMED_OUT", hasMore: true, continuation: "fMarket0001" }),
]);

const nextPageOfSales = searchOfSets([setOf("drivespaces/sales", "Sales", [hit("external/s3", "drivespaces/sales/Offer s3.pdf")])]);

const CONVERSATION_ID = 7;
const payload = JSON.stringify({ query: "offer", hitsFromToolCallId: "call_1" });
const Widget = createFileSearchResultsConversationWidget(() => ({}));

const clientWith = (fileSearches: Record<string, ConversationFileSearch>): AgentsConversationClient =>
  createInMemoryAgentsConversationClient({
    conversations: [{ conversation: { id: CONVERSATION_ID, agentSpaceKey: 1, title: "Files", status: "IDLE" } as never, messages: [], fileSearches }],
  });

const renderInChat = (node: ReactNode, client: AgentsConversationClient) =>
  render(
    <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: CONVERSATION_ID }}>
      <AgentsConversationClientProvider client={client}>{node}</AgentsConversationClientProvider>
    </ConversationWidgetContext.Provider>,
  );

const setElementOf = (placeKey: string): HTMLElement => {
  const setElement = screen.getAllByTestId("file-search-results-widget-set").find((element) => element.getAttribute("data-place-key") === placeKey);
  if (!setElement) throw new Error(`no set ${placeKey}`);
  return setElement;
};

afterEach(() => cleanup());

describe("the result sets of a file search", () => {
  it("groups a search without sets by each hit's place, our drive for the rest", () => {
    const olderSearch: ConversationFileSearch = { ...firstSearch, resultSets: undefined, searchedPlaces: [{ name: "own drive", hitCount: 1, mountPath: "" }, { name: "Sales", hitCount: 2, mountPath: "drivespaces/sales" }] };
    const resultSets = fileSearchResultSetsOf(olderSearch);
    expect(resultSets.map((resultSet) => resultSet.placeKey)).toEqual(["own", "drivespaces/sales"]);
    expect(resultSets[1]?.hits.map((resultHit) => resultHit.reference)).toEqual(["external/s1", "external/s2"]);
  });

  it("maps the server's sets, and an older answer's flat hits into sets", () => {
    const mapped = mapWireConversationFileSearch({
      fileSearch: {
        hits: { elements: [] },
        resultSets: {
          elements: [
            { placeKey: "own", name: "our drive", hits: { elements: [{ reference: "drive/1", path: "Team/a.pdf" }] }, hitCount: 1 },
            { placeKey: "drivespaces/sales", name: "Sales", isConnectedDrive: true, hits: { elements: [{ reference: "external/s1", path: "drivespaces/sales/b.pdf" }] }, hasMore: true, continuation: "fSales00001" },
          ],
        },
      },
    });
    expect(mapped.resultSets?.map((resultSet) => [resultSet.placeKey, resultSet.hasMore, resultSet.continuation])).toEqual([
      ["own", false, null],
      ["drivespaces/sales", true, "fSales00001"],
    ]);
    expect(mapped.hits.map((mappedHit) => mappedHit.reference)).toEqual(["drive/1", "external/s1"]);

    const older = mapWireConversationFileSearch({
      fileSearch: {
        searchedPlaces: { elements: [{ name: "own drive", hitCount: 1, mountPath: "" }, { name: "Sales", hitCount: 1, mountPath: "drivespaces/sales" }] },
        hits: { elements: [{ reference: "drive/1", path: "Team/a.pdf" }, { reference: "external/s1", path: "drivespaces/sales/b.pdf" }] },
      },
    });
    expect(older.resultSets?.map((resultSet) => resultSet.placeKey)).toEqual(["own", "drivespaces/sales"]);
  });

  it("adds a place's next page to that set only", () => {
    const paged = withNextPageOfPlace(firstSearch, "drivespaces/sales", nextPageOfSales);
    const sets = fileSearchResultSetsOf(paged);
    expect(sets[1]?.hits.map((setHit) => setHit.reference)).toEqual(["external/s1", "external/s2", "external/s3"]);
    expect(sets[1]?.hasMore).toBe(false);
    expect(sets[0]).toBe(fileSearchResultSetsOf(firstSearch)[0]);
    expect(sets[2]).toBe(fileSearchResultSetsOf(firstSearch)[2]);
    expect(paged.hits).toHaveLength(4);
  });
});

describe("the file search widget with several places", () => {
  it("shows one set per place, each its own listbox with its own count and more", async () => {
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: firstSearch }));
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "sets"));
    expect(screen.getAllByTestId("file-search-results-widget-set").map((element) => element.getAttribute("data-place-key"))).toEqual(["own", "drivespaces/sales", "drivespaces/marketing"]);
    expect(screen.getAllByRole("listbox")).toHaveLength(2);
    expect(within(setElementOf("drivespaces/sales")).getByTestId("file-search-results-widget-set-count")).toHaveTextContent("2 hits, more exist");
    expect(within(setElementOf("drivespaces/marketing")).getByTestId("file-search-results-widget-set-count")).toHaveTextContent("Not searched in time");
    expect(within(setElementOf("own")).queryByTestId("file-search-results-widget-set-more")).toBeNull();
    const salesListbox = within(setElementOf("drivespaces/sales")).getByRole("listbox");
    fireEvent.keyDown(salesListbox, { key: "End" });
    expect(within(salesListbox).getAllByRole("option")[1]).toHaveAttribute("data-active");
    expect(within(setElementOf("own")).getAllByRole("option")[0]).toHaveAttribute("data-active");
  });

  it("names what a slow place's set lacks, without a timed-out state", async () => {
    const slowSearch = searchOfSets([
      setOf("own", "our drive", [hit("drive/1", "Team/Report 1.html")], { partialReason: "NAMES_ONLY" }),
      setOf("drivespaces/sales", "Sales", [hit("external/s1", "drivespaces/sales/Report s1.pdf")], { partialReason: "PASSAGES_NOT_LOADED" }),
    ]);
    renderInChat(<Widget payload={payload} messageId={10} />, clientWith({ call_1: slowSearch }));
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "sets"));
    const ownCount = within(setElementOf("own")).getByTestId("file-search-results-widget-set-count");
    expect(ownCount).toHaveTextContent("1 hits · found by name only, content not searched in time");
    expect(ownCount).not.toHaveTextContent("Not searched in time");
    expect(within(setElementOf("drivespaces/sales")).getByTestId("file-search-results-widget-set-count")).toHaveTextContent("passages not loaded in time");
    expect(within(setElementOf("own")).getAllByRole("option")).toHaveLength(1);
  });

  it("maps a set's partial reason from the server and keeps it with the next page", () => {
    const mapped = mapWireConversationFileSearch({
      fileSearch: { hits: { elements: [] }, resultSets: { elements: [{ placeKey: "own", name: "our drive", hits: { elements: [{ reference: "drive/1", path: "Team/a.html" }] }, partialReason: "PASSAGES_NOT_LOADED" }, { placeKey: "drivespaces/sales", name: "Sales", hits: { elements: [] } }] } },
    });
    expect(mapped.resultSets?.map((resultSet) => resultSet.partialReason)).toEqual(["PASSAGES_NOT_LOADED", null]);
  });

  it("pages one set with its own continuation and leaves the others as they are", async () => {
    const client = clientWith({ call_1: firstSearch, "call_1#more:fSales00001": nextPageOfSales });
    renderInChat(<Widget payload={payload} messageId={10} />, client);
    await waitFor(() => expect(screen.getByTestId("file-search-results-widget")).toHaveAttribute("data-form", "sets"));
    fireEvent.click(within(setElementOf("drivespaces/sales")).getByTestId("file-search-results-widget-set-more"));
    await waitFor(() => expect(within(setElementOf("drivespaces/sales")).getAllByRole("option")).toHaveLength(3));
    expect(within(setElementOf("drivespaces/sales")).queryByTestId("file-search-results-widget-set-more")).toBeNull();
    expect(within(setElementOf("own")).getAllByRole("option")).toHaveLength(1);
    expect(within(setElementOf("drivespaces/marketing")).getByTestId("file-search-results-widget-set-more")).toHaveTextContent("Search this place again");
  });
});
