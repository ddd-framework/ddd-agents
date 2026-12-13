// @vitest-environment jsdom
import { act, cleanup, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { AgentsConversation, ListedAgentSpace } from "../../contract/conversation";
import { useConversationHistory } from "./use-conversation-history";

const listedSpace = (agentSpaceId: number, kind: "SHARED" | "PERSONAL"): ListedAgentSpace => ({
  agentSpaceKey: kind === "SHARED" ? "shared:ADMINS" : "personal",
  kind,
  label: kind,
  icon: null,
  groupKey: kind.toLowerCase(),
  groupLabel: kind,
  agentSpaceId,
  isReadByOthers: kind === "SHARED",
  isDefault: kind === "SHARED",
  recordKind: null,
  recordId: null,
});

const conversation = (id: number, agentSpaceKey: number | null): AgentsConversation => ({
  id,
  agentSpaceKey,
  runState: "IDLE",
  agentTurnOwedAt: null,
  title: `Conversation ${id}`,
  titleManuallyEdited: false,
  summary: null,
  created: null,
  updated: null,
  purposeName: null,
  initiatorType: null,
  scheduleId: null,
  entryPointKey: null,
  progressSteps: [],
});

afterEach(() => cleanup());

describe("useConversationHistory", () => {
  it("reads the page of the chosen kind with its total and the counts of every chip", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        { conversation: conversation(1, 7), messages: [] },
        { conversation: conversation(2, 8), messages: [] },
        { conversation: conversation(3, null), messages: [] },
      ],
      agentSpaces: { agentSpaces: [listedSpace(7, "SHARED"), listedSpace(8, "PERSONAL")], totalCount: 2, defaultAgentSpaceKey: null, isAvailable: true },
    });
    const { result, rerender } = renderHook((props: { kind: "ALL" | "SHARED" | "PERSONAL" }) => useConversationHistory({ client, agentSpaceKind: props.kind }), {
      initialProps: { kind: "PERSONAL" },
    });
    await waitFor(() => expect(result.current.totalCount).toBe(2));
    expect(result.current.isAvailable).toBe(true);
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([3, 2]);
    expect(result.current.countsByAgentSpaceKind).toEqual({ shared: 1, personal: 2, all: 3 });

    rerender({ kind: "SHARED" });
    await waitFor(() => expect(result.current.totalCount).toBe(1));
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([1]);
    act(() => result.current.reload());
    await waitFor(() => expect(result.current.isLoading).toBe(false));
  });

  it("reads nothing from a client without pages", () => {
    const { result } = renderHook(() => useConversationHistory({ client: null }));
    expect(result.current.isAvailable).toBe(false);
    expect(result.current.totalCount).toBeNull();
  });
  it("pages older conversations of one space by id and counts every space of the whole history", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [1, 2, 3, 4, 5].map((id) => ({ conversation: conversation(id, 7), messages: [] })).concat([
        { conversation: conversation(6, 8), messages: [] },
        { conversation: conversation(9, null), messages: [] },
      ]),
    });
    const { result } = renderHook(() => useConversationHistory({ client, agentSpaceKey: 7, top: 2, includeCountsByAgentSpace: true }));
    await waitFor(() => expect(result.current.totalCount).toBe(5));
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([5, 4]);
    expect(result.current.hasOlder).toBe(true);
    expect(
      (result.current.countsByAgentSpace ?? []).map((count) => [count.agentSpaceId, count.count]).sort((left, right) => (left[0] ?? 0) - (right[0] ?? 0)),
    ).toEqual([
      [null, 1],
      [7, 5],
      [8, 1],
    ]);

    act(() => result.current.loadOlder());
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([5, 4, 3, 2]));
    act(() => result.current.loadOlder());
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([5, 4, 3, 2, 1]));
    expect(result.current.hasOlder).toBe(false);
    expect(result.current.isLoadingOlder).toBe(false);

    act(() => result.current.reload());
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([5, 4]));
  });

  it("lists every space without a space filter or kind (a host without anchored spaces)", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        { conversation: conversation(1, 7), messages: [] },
        { conversation: conversation(2, null), messages: [] },
      ],
    });
    const { result } = renderHook(() => useConversationHistory({ client, includeCountsByAgentSpaceKind: false }));
    await waitFor(() => expect(result.current.totalCount).toBe(2));
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([2, 1]);
    expect(result.current.countsByAgentSpaceKind).toBeNull();
    expect(result.current.hasOlder).toBe(false);
  });

  it("tells an empty history from one not read yet and never shows the rows of the earlier filter", async () => {
    let releasePage: (() => void) | null = null;
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        { conversation: conversation(1, 7), messages: [] },
        { conversation: conversation(2, 8), messages: [] },
      ],
    });
    const readPage = client.listConversationsPage.bind(client);
    const heldClient = Object.assign(Object.create(client), {
      listConversationsPage: async (...args: Parameters<typeof client.listConversationsPage>) => {
        const page = await readPage(...args);
        if (args[0] === 8) await new Promise<void>((resolve) => (releasePage = resolve));
        return page;
      },
    });
    const { result, rerender } = renderHook((props: { agentSpaceKey: number }) => useConversationHistory({ client: heldClient, agentSpaceKey: props.agentSpaceKey, includeCountsByAgentSpaceKind: false }), {
      initialProps: { agentSpaceKey: 9 },
    });
    expect(result.current.hasAnswered).toBe(false);
    await waitFor(() => expect(result.current.hasAnswered).toBe(true));
    expect(result.current.conversations).toEqual([]);

    rerender({ agentSpaceKey: 7 });
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([1]));

    rerender({ agentSpaceKey: 8 });
    expect(result.current.hasAnswered).toBe(false);
    expect(result.current.conversations).toEqual([]);
    expect(result.current.totalCount).toBeNull();
    await waitFor(() => expect(releasePage).not.toBeNull());
    act(() => releasePage?.());
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([2]));
    expect(result.current.hasAnswered).toBe(true);
  });

  it("keeps the rows of A when the filter goes A, B, A before B answered, and drops B's late answer", async () => {
    let releasePage: (() => void) | null = null;
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        { conversation: conversation(1, 7), messages: [] },
        { conversation: conversation(2, 8), messages: [] },
      ],
    });
    const readPage = client.listConversationsPage.bind(client);
    const heldClient = Object.assign(Object.create(client), {
      listConversationsPage: async (...args: Parameters<typeof client.listConversationsPage>) => {
        const page = await readPage(...args);
        if (args[0] === 8) await new Promise<void>((resolve) => (releasePage = resolve));
        return page;
      },
    });
    const { result, rerender } = renderHook((props: { agentSpaceKey: number }) => useConversationHistory({ client: heldClient, agentSpaceKey: props.agentSpaceKey, includeCountsByAgentSpaceKind: false }), {
      initialProps: { agentSpaceKey: 7 },
    });
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([1]));

    rerender({ agentSpaceKey: 8 });
    expect(result.current.hasAnswered).toBe(false);
    rerender({ agentSpaceKey: 7 });
    expect(result.current.hasAnswered).toBe(true);
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([1]);

    await waitFor(() => expect(releasePage).not.toBeNull());
    act(() => releasePage?.());
    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([1]);
    expect(result.current.hasAnswered).toBe(true);
  });

  it("changes and takes out listed conversations in place", async () => {
    const client = createInMemoryAgentsConversationClient({
      conversations: [1, 2, 3, 4].map((id) => ({ conversation: conversation(id, 7), messages: [] })),
    });
    const { result } = renderHook(() => useConversationHistory({ client, agentSpaceKey: 7, top: 3, includeCountsByAgentSpaceKind: false }));
    await waitFor(() => expect(result.current.totalCount).toBe(4));
    expect(result.current.hasOlder).toBe(true);

    act(() => result.current.updateConversation(3, { title: "Renamed", id: 99 }));
    expect(result.current.conversations.find((listed) => listed.id === 3)?.title).toBe("Renamed");
    act(() => result.current.updateConversation(42, { title: "Not listed" }));
    expect(result.current.conversations.map((listed) => listed.title)).toEqual(["Conversation 4", "Renamed", "Conversation 2"]);

    await client.deleteConversation(4);
    await client.deleteConversation(2);
    act(() => result.current.removeConversations([4, 2, 42]));
    expect(result.current.conversations.map((listed) => listed.id)).toEqual([3]);
    expect(result.current.totalCount).toBe(2);
    expect(result.current.hasOlder).toBe(true);
    act(() => result.current.loadOlder());
    await waitFor(() => expect(result.current.conversations.map((listed) => listed.id)).toEqual([3, 1]));
  });
});
