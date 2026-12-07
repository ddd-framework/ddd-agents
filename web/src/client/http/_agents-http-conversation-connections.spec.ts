import { describe, expect, test, vi } from "vitest";
import { withPollingChangeSubscription } from "../polling/withPollingChangeSubscription";
import { createInMemoryAgentsConversationClient } from "../testing/createInMemoryAgentsConversationClient";
import { mapWireStepConfirmation, mapWireStepPreview } from "./agents-http-mappers";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The live read of the `ConnectionStatus` widget (`AgentConversationConnectionsTrait`): the HTTP binding sends the
 * named ids as one query value and maps the views (an entity set arrives as `{elements}`); the polling wrapper and the
 * in-memory binding pass it through. Plus the step's typed preview on the wire.
 */
describe("conversation connections over HTTP", () => {
  test("reads the named connections and maps their levels", async () => {
    const requests: URL[] = [];
    const fetchFunction = vi.fn(async (input: RequestInfo | URL) => {
      requests.push(new URL(String(input), "https://host.test"));
      return new Response(
        JSON.stringify({
          connections: {
            elements: [
              {
                connectionId: 12,
                name: "Anna (Google)",
                provider: "GOOGLE",
                externalAddress: "anna@example.com",
                status: "EXPIRED",
                visibility: "OWNER_ONLY",
                isDefault: true,
                mayManage: true,
                levels: { elements: [{ capability: "MAIL", level: "DRAFT", ceiling: "SEND_WITH_APPROVAL" }, { level: "READ" }] },
              },
              { name: "no id" },
            ],
          },
        }),
        { status: 200 },
      );
    }) as unknown as typeof fetch;
    const client = withPollingChangeSubscription(
      createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations", fetch: fetchFunction, polling: false }),
    );

    const connections = await client.getConversationConnections?.(7, [12, 15, -1]);

    expect(requests.map((request) => `${request.pathname}?${request.searchParams.toString()}`)).toEqual([
      "/api/agents/conversations/7/connections?connectionIds=12%2C15",
    ]);
    expect(connections).toEqual([
      {
        connectionId: 12,
        name: "Anna (Google)",
        provider: "GOOGLE",
        externalAddress: "anna@example.com",
        status: "EXPIRED",
        visibility: "OWNER_ONLY",
        isDefault: true,
        isAgentOwned: false,
        mayManage: true,
        levels: [{ capability: "MAIL", level: "DRAFT", ceiling: "SEND_WITH_APPROVAL" }],
        lowerLevelNote: null,
        lastErrorText: null,
        lastErrorAt: null,
        lastUsedAt: null,
      },
    ]);
    expect(await client.getConversationConnections?.(7, [])).toEqual([]);
    expect(requests).toHaveLength(1);
  });

  test("the in-memory binding answers the recorded connections in the order named", async () => {
    const recordedConnection = {
      connectionId: 15,
      name: "Office",
      provider: "GOOGLE",
      externalAddress: null,
      status: "CONNECTED",
      visibility: "AGENT_SPACE",
      isDefault: false,
      isAgentOwned: false,
      mayManage: false,
      levels: [],
      lowerLevelNote: null,
      lastErrorText: null,
      lastErrorAt: null,
      lastUsedAt: null,
    };
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: { id: 7, title: "Mail", runState: "IDLE" } as never,
          messages: [],
          connections: [recordedConnection],
        },
      ],
    });
    expect(await client.getConversationConnections?.(7, [99, 15])).toEqual([recordedConnection]);
  });

  test("a step's preview needs a kind; data that is no object reads as empty", () => {
    expect(mapWireStepPreview({ kind: "DRIVE_ITEM_CHANGE", data: { items: [{ name: "Offer.pdf" }] } })).toEqual({
      kind: "DRIVE_ITEM_CHANGE",
      data: { items: [{ name: "Offer.pdf" }] },
    });
    expect(mapWireStepPreview({ kind: "DRIVE_ITEM_CHANGE", data: [] })).toEqual({ kind: "DRIVE_ITEM_CHANGE", data: {} });
    expect(mapWireStepPreview({ data: {} })).toBeNull();
    expect(mapWireStepConfirmation({ agentStepConfirmation: { id: 4, preview: { kind: "X", data: {} } } })?.preview).toEqual({ kind: "X", data: {} });
  });
});
