// @vitest-environment jsdom
import { act, cleanup, renderHook, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { AgentsConversation, ListedAgentSpace, ListedAgentSpacesPage } from "../../contract/conversation";
import { mapListedAgentSpacesToChoices, useAgentSpaces } from "./use-agent-spaces";

const listedSpace = (agentSpaceKey: string, kind: ListedAgentSpace["kind"], label: string, groupLabel: string): ListedAgentSpace => ({
  agentSpaceKey,
  kind,
  label,
  icon: null,
  groupKey: kind.toLowerCase(),
  groupLabel,
  agentSpaceId: null,
  isReadByOthers: kind === "SHARED",
  isDefault: kind === "SHARED",
  recordKind: null,
  recordId: null,
});

const PAGE: ListedAgentSpacesPage = {
  agentSpaces: [listedSpace("shared:ADMINS", "SHARED", "Admin team", "Shared"), listedSpace("personal", "PERSONAL", "Personal space", "Personal")],
  totalCount: 2,
  defaultAgentSpaceKey: "shared:ADMINS",
  isAvailable: true,
};

const conversation = (id: number): AgentsConversation => ({
  id,
  agentSpaceKey: null,
  runState: "IDLE",
  agentTurnOwedAt: null,
  title: null,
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

describe("useAgentSpaces", () => {
  it("is not available without the routes", () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [] });
    const { result } = renderHook(() => useAgentSpaces({ client }));
    expect(result.current.isAvailable).toBe(false);
    expect(result.current.moveConversation).toBeUndefined();
  });

  it("reads the grouped spaces with the default, searches on the server and moves a conversation", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [{ conversation: conversation(7), messages: [] }], agentSpaces: PAGE });
    const { result } = renderHook(() => useAgentSpaces({ client }));
    await waitFor(() => expect(result.current.isAvailable).toBe(true));
    expect(result.current.defaultSpaceKey).toBe("shared:ADMINS");
    expect(result.current.spaces.map((space) => [space.key, space.groupLabel])).toEqual([
      ["shared:ADMINS", "Shared"],
      ["personal", "Personal"],
    ]);
    act(() => result.current.search("personal"));
    await waitFor(() => expect(result.current.spaces.map((space) => space.key)).toEqual(["personal"]));
    const move = await result.current.moveConversation?.(7, "personal");
    expect(move?.agentSpace.kind).toBe("PERSONAL");
    await expect(result.current.moveConversation?.(7, "shared:ADMINS")).rejects.toThrow("sharing_not_confirmed");
    expect((await result.current.moveConversation?.(7, "shared:ADMINS", true))?.agentSpaceKey).toBe("shared:ADMINS");
  });

  it("is not available when the server says the feature is off", async () => {
    const client = createInMemoryAgentsConversationClient({ conversations: [], agentSpaces: { ...PAGE, isAvailable: false } });
    const { result } = renderHook(() => useAgentSpaces({ client }));
    await waitFor(() => expect(result.current.page).not.toBeNull());
    expect(result.current.isAvailable).toBe(false);
  });

  it("offers no record space yet", () => {
    const choices = mapListedAgentSpacesToChoices([...PAGE.agentSpaces, listedSpace("record:Order:7", "RECORD", "Order 7", "Orders")]);
    expect(choices.map((choice) => choice.key)).toEqual(["shared:ADMINS", "personal"]);
  });
});
