import { describe, expect, test, vi } from "vitest";
import { withPollingChangeSubscription } from "../polling/withPollingChangeSubscription";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The model change of the HTTP binding (`POST …/{id}/model`, `AgentConversationModelChangeTrait`), the model a
 * conversation read carries (`aiModelNameOverride`) and the application's fields of a picker entry.
 */
const buildClient = (answers: unknown[], hasModelChangeRoute: boolean) => {
  const requests: Array<{ url: string; method: string; body: unknown }> = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    requests.push({ url: String(input), method: init?.method ?? "GET", body: init?.body ? JSON.parse(String(init.body)) : undefined });
    return new Response(JSON.stringify(answers.shift() ?? {}), { status: 200 });
  });
  const client = createAgentsHttpConversationClient({
    baseUrl: "/api/agents/conversations",
    fetch: fetchFunction as unknown as typeof fetch,
    polling: false,
    hasSelectableModelsRoute: true,
    hasModelChangeRoute,
  });
  return { client, requests };
};

describe("the model change of the HTTP binding", () => {
  test("is offered only with the route, and posts the model name", async () => {
    expect(buildClient([], false).client.changeConversationModel).toBeUndefined();
    const { client, requests } = buildClient([{ aiConversationId: 7, aiModelName: "VENDOR.MODEL_B" }], true);
    expect(await client.changeConversationModel?.(7, "VENDOR.MODEL_B")).toEqual({ conversationId: 7, modelName: "VENDOR.MODEL_B" });
    expect(requests[0].method).toBe("POST");
    expect(requests[0].url).toContain("/api/agents/conversations/7/model");
    expect(requests[0].body).toMatchObject({ aiModelName: "VENDOR.MODEL_B" });
  });

  test("the polling wrapper keeps the change exactly when the binding has it", () => {
    expect(withPollingChangeSubscription(buildClient([], true).client).changeConversationModel).toBeTypeOf("function");
    expect(withPollingChangeSubscription(buildClient([], false).client).changeConversationModel).toBeUndefined();
  });

  test("a conversation read carries the picked model; a read without it names none", async () => {
    const { client } = buildClient([{ aiConversation: { id: 7, aiModelNameOverride: "VENDOR.MODEL_B" } }, { aiConversation: { id: 8 } }], true);
    expect((await client.getConversationMetadata(7)).modelName).toBe("VENDOR.MODEL_B");
    expect("modelName" in (await client.getConversationMetadata(8))).toBe(false);
  });

  test("a picker entry keeps the application's default flag and list prices, and its full display name", async () => {
    const { client } = buildClient(
      [
        {
          models: {
            elements: [
              { name: "VENDOR.MODEL_A", displayName: "Claude Opus 5.5", isAgentDefault: true, inputCostPer1MUsd: 15, costRelativeToAgentDefault: 1 },
              { name: "VENDOR.MODEL_B", displayName: "GPT-6.2 Sol" },
            ],
          },
        },
      ],
      true,
    );
    const models = (await client.getSelectableModels?.()) ?? [];
    expect(models[0]).toMatchObject({ displayName: "Claude Opus 5.5", isAgentDefault: true, inputCostPer1MUsd: 15, costRelativeToAgentDefault: 1 });
    expect(models[1].displayName).toBe("GPT-6.2 Sol");
    expect("isAgentDefault" in models[1]).toBe(false);
  });
});
