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
  });
});
