import { describe, expect, test, vi } from "vitest";
import { withPollingChangeSubscription } from "../polling/withPollingChangeSubscription";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/** The optimisation goals of the HTTP binding (`GET` / `POST …/{id}/optimisationGoals`, `AgentConversationOptimisationGoalsTrait`). */
const buildClient = (answers: unknown[], hasOptimisationGoalsRoute: boolean) => {
  const requests: Array<{ url: string; method: string; body: unknown }> = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    requests.push({ url: String(input), method: init?.method ?? "GET", body: init?.body ? JSON.parse(String(init.body)) : undefined });
    return new Response(JSON.stringify(answers.shift() ?? {}), { status: 200 });
  });
  const client = createAgentsHttpConversationClient({
    baseUrl: "/api/agents/conversations",
    fetch: fetchFunction as unknown as typeof fetch,
    polling: false,
    hasOptimisationGoalsRoute,
  });
  return { client, requests };
};

describe("the optimisation goals of the HTTP binding", () => {
  test("are offered only with the route", () => {
    const { client } = buildClient([], false);
    expect(client.getConversationOptimisationGoals).toBeUndefined();
    expect(client.changeConversationOptimisationGoals).toBeUndefined();
    expect(withPollingChangeSubscription(buildClient([], true).client).changeConversationOptimisationGoals).toBeTypeOf("function");
  });

  test("read the goals, keep only known ones and post a change", async () => {
    const { client, requests } = buildClient(
      [
        { aiConversationId: 7, goals: ["QUALITY"], conversationGoals: [], defaultGoals: ["QUALITY"], availableGoals: ["COST", "QUALITY", "SPEED"], mayChange: true },
        { aiConversationId: 7, goals: ["SPEED", "COST", "TURBO"], conversationGoals: ["SPEED", "COST"], defaultGoals: ["QUALITY"], mayChange: true },
      ],
      true,
    );
    expect(await client.getConversationOptimisationGoals?.(7)).toEqual({
      conversationId: 7,
      goals: ["QUALITY"],
      conversationGoals: [],
      defaultGoals: ["QUALITY"],
      availableGoals: ["COST", "QUALITY", "SPEED"],
      mayChange: true,
    });
    const changed = await client.changeConversationOptimisationGoals?.(7, ["SPEED", "COST"]);
    expect(changed?.goals).toEqual(["SPEED", "COST"]);
    expect(changed?.availableGoals).toEqual(["COST", "QUALITY", "SPEED"]);
    expect(requests[0]).toMatchObject({ method: "GET" });
    expect(requests[0].url).toContain("/api/agents/conversations/7/optimisationGoals");
    expect(requests[1]).toMatchObject({ method: "POST", body: { goals: ["SPEED", "COST"] } });
  });

  test("send the goals a conversation starts under with the start, and nothing without them", async () => {
    const { client, requests } = buildClient([{ aiConversation: { id: 9 } }, { aiConversation: { id: 10 } }], false);
    await client.startConversation({ agentSpaceKey: 0, text: "Make three cards", optimisationGoals: ["SPEED", "COST"] });
    await client.startConversation({ agentSpaceKey: 0, text: "Hello" });
    expect(requests[0]).toMatchObject({ method: "POST", body: { optimisationGoals: ["SPEED", "COST"] } });
    expect(requests[1].body).not.toHaveProperty("optimisationGoals");
  });
});
