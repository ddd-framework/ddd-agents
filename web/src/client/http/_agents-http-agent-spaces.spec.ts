import { describe, expect, test, vi } from "vitest";
import { withPollingChangeSubscription } from "../polling/withPollingChangeSubscription";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/** The anchored spaces of the HTTP binding (`GET …/agentSpaces`, `POST …/{id}/moveToAgentSpace`, `AgentConversationAgentSpacesTrait`). */
const buildClient = (answers: unknown[], hasAgentSpacesRoutes: boolean) => {
  const requests: Array<{ url: string; method: string }> = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    requests.push({ url: String(input), method: init?.method ?? "GET" });
    return new Response(JSON.stringify(answers.shift() ?? {}), { status: 200 });
  });
  const client = createAgentsHttpConversationClient({
    baseUrl: "/api/agents/conversations",
    fetch: fetchFunction as unknown as typeof fetch,
    polling: false,
    hasAgentSpacesRoutes,
  });
  return { client, requests };
};

describe("the anchored spaces of the HTTP binding", () => {
  test("are offered only with the routes, also through the polling wrapper", () => {
    expect(buildClient([], false).client.listAgentSpaces).toBeUndefined();
    expect(buildClient([], false).client.moveConversationToAgentSpace).toBeUndefined();
    expect(withPollingChangeSubscription(buildClient([], true).client).listAgentSpaces).toBeTypeOf("function");
    expect(withPollingChangeSubscription(buildClient([], true).client).moveConversationToAgentSpace).toBeTypeOf("function");
  });

  test("reads a page with the search, maps the choices and reads an unknown kind as the reserved record kind", async () => {
    const { client, requests } = buildClient(
      [
        {
          agentSpaceChoices: {
            elements: [
              { agentSpaceKey: "shared:ADMINS", kind: "SHARED", label: "Admin team", icon: "business", groupKey: "shared", groupLabel: "Shared", agentSpaceId: 3, isReadByOthers: true, isDefault: true },
              { agentSpaceKey: "later:1", kind: "SOMETHING_NEW", label: "Later" },
            ],
          },
          totalCount: 2,
          defaultAgentSpaceKey: "shared:ADMINS",
          isAvailable: true,
        },
      ],
      true,
    );
    const page = await client.listAgentSpaces?.({ search: "adm", top: 20, skip: 0 });
    expect(requests[0].url).toContain("/api/agents/conversations/agentSpaces?");
    expect(requests[0].url).toContain("search=adm");
    expect(requests[0].url).toContain("top=20");
    expect(page?.isAvailable).toBe(true);
    expect(page?.defaultAgentSpaceKey).toBe("shared:ADMINS");
    expect(page?.agentSpaces[0]).toMatchObject({ kind: "SHARED", agentSpaceId: 3, isReadByOthers: true, recordKind: null });
    expect(page?.agentSpaces[1].kind).toBe("RECORD");
  });

  test("posts a move with the key and the confirmation of sharing", async () => {
    const { client, requests } = buildClient(
      [{ aiConversationId: 7, agentSpaceId: 3, agentSpaceKey: "shared:ADMINS", agentSpaceChoice: { agentSpaceKey: "shared:ADMINS", kind: "SHARED", label: "Admin team" } }],
      true,
    );
    const move = await client.moveConversationToAgentSpace?.(7, "shared:ADMINS", { confirmSharing: true });
    expect(requests[0].method).toBe("POST");
    expect(requests[0].url).toContain("/api/agents/conversations/7/moveToAgentSpace?");
    expect(requests[0].url).toContain("agentSpaceKey=shared%3AADMINS");
    expect(requests[0].url).toContain("confirmSharing=true");
    expect(move).toMatchObject({ conversationId: 7, agentSpaceId: 3, agentSpace: { label: "Admin team" } });
    expect(move).not.toHaveProperty("workingContextAgentSpaceId");
  });

  test("sets and clears the working context of a personal conversation", async () => {
    const { client, requests } = buildClient(
      [
        { aiConversationId: 7, workingContextAgentSpaceId: 61, isWorkingContextAvailable: true },
        { aiConversationId: 7, workingContextAgentSpaceId: null, isWorkingContextAvailable: false },
      ],
      true,
    );
    expect(buildClient([], false).client.changeConversationWorkingContext).toBeUndefined();
    expect(withPollingChangeSubscription(client).changeConversationWorkingContext).toBeTypeOf("function");
    const set = await client.changeConversationWorkingContext?.(7, 61);
    expect(requests[0].method).toBe("POST");
    expect(requests[0].url).toContain("/api/agents/conversations/7/workingContext?workingContextAgentSpaceId=61");
    expect(set).toEqual({ conversationId: 7, workingContextAgentSpaceId: 61, isWorkingContextAvailable: true });
    const cleared = await client.changeConversationWorkingContext?.(7, null);
    expect(requests[1].url).not.toContain("workingContextAgentSpaceId=");
    expect(cleared).toEqual({ conversationId: 7, workingContextAgentSpaceId: null, isWorkingContextAvailable: false });
  });

  test("a start names the working context of the new personal conversation", async () => {
    const { client, requests } = buildClient([{ aiConversation: { id: 9, agentSpaceId: 5, workingContextAgentSpaceId: 61 } }], true);
    const started = await client.startConversation({ agentSpaceKey: 5, text: "Summarise the project", workingContextAgentSpaceId: 61 });
    expect(requests[0].url).toContain("workingContextAgentSpaceId=61");
    expect(started.conversation.workingContextAgentSpaceId).toBe(61);
  });

  test("moves a conversation into an application space and previews a move", async () => {
    const { client, requests } = buildClient(
      [
        { aiConversationId: 7, agentSpaceId: 61 },
        {
          aiConversationId: 7,
          targetAgentSpaceKey: "shared:customer-42",
          targetAgentSpaceId: 9,
          reasonAgainstMove: null,
          isSharingConfirmationRequired: true,
          isTargetReadByOthers: true,
          fileReferencesStayingBehindCount: 2,
          isFileCountComplete: true,
          connectionNamesNotUsableInTarget: ["Mailbox"],
          sourceSpaceMemoriesStayBehind: true,
        },
        {},
      ],
      true,
    );
    expect(buildClient([], false).client.previewConversationAgentSpaceMove).toBeUndefined();
    expect(withPollingChangeSubscription(client).moveConversationToApplicationAgentSpace).toBeTypeOf("function");
    expect(withPollingChangeSubscription(client).previewConversationAgentSpaceMove).toBeTypeOf("function");
    const move = await client.moveConversationToApplicationAgentSpace?.(7, 61, { confirmSharing: true });
    expect(requests[0].method).toBe("POST");
    expect(requests[0].url).toContain("/api/agents/conversations/7/moveToApplicationAgentSpace?");
    expect(requests[0].url).toContain("targetAgentSpaceId=61");
    expect(requests[0].url).toContain("confirmSharing=true");
    expect(move).toEqual({ conversationId: 7, agentSpaceId: 61 });
    const preview = await client.previewConversationAgentSpaceMove?.(7, { agentSpaceKey: "shared:customer-42" });
    expect(requests[1].method).toBe("GET");
    expect(requests[1].url).toContain("/api/agents/conversations/7/moveToAgentSpacePreview?");
    expect(requests[1].url).toContain("agentSpaceKey=shared%3Acustomer-42");
    expect(requests[1].url).not.toContain("targetAgentSpaceId");
    expect(preview).toMatchObject({ isSharingConfirmationRequired: true, fileReferencesStayingBehindCount: 2, connectionNamesNotUsableInTarget: ["Mailbox"], sourceSpaceMemoriesStayBehind: true });
    const emptyPreview = await client.previewConversationAgentSpaceMove?.(7, { agentSpaceId: 61 });
    expect(requests[2].url).toContain("targetAgentSpaceId=61");
    expect(emptyPreview).toMatchObject({ reasonAgainstMove: null, fileReferencesStayingBehindCount: 0, isFileCountComplete: true, connectionNamesNotUsableInTarget: [] });
  });
});
