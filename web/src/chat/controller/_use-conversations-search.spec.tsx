// @vitest-environment jsdom
import { act, cleanup, renderHook, waitFor } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import type { ConversationSearchOptions } from "../../contract/conversation";
import { useConversationsSearch, type UseConversationsSearchOptions } from "./use-conversation-search";

afterEach(() => {
  cleanup();
  vi.useRealTimers();
});

const renderSearch = (initialOptions?: UseConversationsSearchOptions) => {
  const searchConversations = vi.fn(async (_text: string, _options?: ConversationSearchOptions) => []);
  const client = { searchConversations } as unknown as AgentsConversationClient;
  const wrapper = ({ children }: { children?: ReactNode }) => <AgentsConversationClientProvider client={client}>{children}</AgentsConversationClientProvider>;
  const rendered = renderHook((props: { options?: UseConversationsSearchOptions }) => useConversationsSearch(true, props.options), {
    wrapper,
    initialProps: { options: initialOptions },
  });
  return { ...rendered, searchConversations };
};

describe("useConversationsSearch", () => {
  it("searches with the chat's sizes and no filter when none is given", async () => {
    const { result, searchConversations } = renderSearch();
    act(() => result.current.setQuery("bicycle"));
    await waitFor(() => expect(searchConversations).toHaveBeenCalledTimes(1), { timeout: 2000 });
    expect(searchConversations).toHaveBeenCalledWith("bicycle", { limit: 10, excerptLength: 420 });
  });

  it("keeps the search to the list's filter and searches again when the filter changes", async () => {
    const { result, rerender, searchConversations } = renderSearch({ agentSpaceKey: 7 });
    act(() => result.current.setQuery("bicycle"));
    await waitFor(() => expect(searchConversations).toHaveBeenCalledTimes(1), { timeout: 2000 });
    expect(searchConversations).toHaveBeenLastCalledWith("bicycle", { limit: 10, excerptLength: 420, agentSpaceKey: 7 });

    rerender({ options: { agentSpaceKind: "SHARED" } });
    await waitFor(() => expect(searchConversations).toHaveBeenCalledTimes(2), { timeout: 2000 });
    expect(searchConversations).toHaveBeenLastCalledWith("bicycle", { limit: 10, excerptLength: 420, agentSpaceKind: "SHARED" });

    rerender({ options: { agentSpaceKind: "SHARED", includeEvalRunConversations: true } });
    await waitFor(() => expect(searchConversations).toHaveBeenCalledTimes(3), { timeout: 2000 });
    expect(searchConversations).toHaveBeenLastCalledWith("bicycle", {
      limit: 10,
      excerptLength: 420,
      agentSpaceKind: "SHARED",
      includeEvalRunConversations: true,
    });
  });
});
