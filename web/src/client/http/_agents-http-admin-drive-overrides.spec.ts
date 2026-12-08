import { describe, expect, test, vi } from "vitest";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The admin overrides of a drive ride on the start and the posted message as the query parameters the module's DTOs
 * read (an override model wins over the picker's), nothing is sent while every row inherits, and the conversation read
 * maps the decision layer an admin's read carries.
 */

const buildClient = (answers: unknown[]) => {
  const requestedUrls: URL[] = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL) => {
    requestedUrls.push(new URL(String(input), "https://host.test"));
    return new Response(JSON.stringify(answers.shift() ?? {}), { status: 200 });
  });
  const client = createAgentsHttpConversationClient({
    baseUrl: "/api/agents/conversations",
    fetch: fetchFunction as unknown as typeof fetch,
    polling: false,
  });
  return { client, requestedUrls };
};

describe("the admin drive overrides over HTTP", () => {
  test("a posted message carries every override as its query parameter, the override model over the picked one", async () => {
    const { client, requestedUrls } = buildClient([{ aiConversation: { id: 7, messages: { elements: [] } } }]);
    await client.postMessage(7, {
      text: "Hello",
      model: "PROVIDER.PICKED",
      adminDriveOverrides: {
        aiModelName: "PROVIDER.ADMIN",
        budgetBypass: true,
        decisionModelSkillPreload: "off",
        decisionModelTurnClosing: "decisionModel",
        decisionModelOff: true,
        decisionModelReasoningEffort: "high",
        decisionModelStallRecovery: "on",
        decisionModelReplyLanguage: "off",
        planDynamicsAskDecisionModel: "yes",
        planDynamicsModelReceivesVerdict: "no",
      },
    });
    expect(Object.fromEntries(requestedUrls[0].searchParams)).toEqual({
      aiModelName: "PROVIDER.ADMIN",
      budgetBypass: "true",
      decisionModelSkillPreload: "off",
      decisionModelTurnClosing: "decisionModel",
      decisionModelOff: "true",
      decisionModelReasoningEffort: "high",
      decisionModelStallRecovery: "on",
      decisionModelReplyLanguage: "off",
      planDynamicsAskDecisionModel: "yes",
      planDynamicsModelReceivesVerdict: "no",
    });
  });

  test("a start carries the overrides; without overrides only the picked model is sent", async () => {
    const { client, requestedUrls } = buildClient([{ aiConversation: { id: 8 } }, { aiConversation: { id: 9 } }]);
    await client.startConversation({ agentSpaceKey: 3, text: "Hi", model: "PROVIDER.PICKED", adminDriveOverrides: { decisionModelStallRecovery: "off" } });
    expect(requestedUrls[0].pathname).toBe("/api/agents/conversations/start/3");
    expect(Object.fromEntries(requestedUrls[0].searchParams)).toEqual({ aiModelName: "PROVIDER.PICKED", decisionModelStallRecovery: "off" });
    await client.startConversation({ agentSpaceKey: 3, text: "Hi" });
    expect([...requestedUrls[1].searchParams.keys()]).toEqual([]);
  });

  test("a host's extra parameter of the same name replaces the package's: each parameter is sent once", async () => {
    const requestedUrls: URL[] = [];
    const fetchFunction = vi.fn(async (input: RequestInfo | URL) => {
      requestedUrls.push(new URL(String(input), "https://host.test"));
      return new Response(JSON.stringify({ aiConversation: { id: 7, messages: { elements: [] } } }), { status: 200 });
    });
    const client = createAgentsHttpConversationClient({
      baseUrl: "/api/agents/conversations",
      fetch: fetchFunction as unknown as typeof fetch,
      polling: false,
      extraRequestParameters: (operation) => (operation === "postMessage" ? { decisionModelStallRecovery: "on" } : {}),
    });
    await client.postMessage(7, { text: "Hello", adminDriveOverrides: { decisionModelStallRecovery: "off", decisionModelOff: true } });
    expect(requestedUrls[0].searchParams.getAll("decisionModelStallRecovery")).toEqual(["on"]);
    expect(requestedUrls[0].searchParams.getAll("decisionModelOff")).toEqual(["true"]);
  });

  test("a host's extra parameter of the same name replaces the package's: each parameter is sent once", async () => {
    const requestedUrls: URL[] = [];
    const fetchFunction = vi.fn(async (input: RequestInfo | URL) => {
      requestedUrls.push(new URL(String(input), "https://host.test"));
      return new Response(JSON.stringify({ aiConversation: { id: 7, messages: { elements: [] } } }), { status: 200 });
    });
    const client = createAgentsHttpConversationClient({
      baseUrl: "/api/agents/conversations",
      fetch: fetchFunction as unknown as typeof fetch,
      polling: false,
      extraRequestParameters: (operation) => (operation === "postMessage" ? { decisionModelStallRecovery: "on" } : {}),
    });
    await client.postMessage(7, { text: "Hello", adminDriveOverrides: { decisionModelStallRecovery: "off", decisionModelOff: true } });
    expect(requestedUrls[0].searchParams.getAll("decisionModelStallRecovery")).toEqual(["on"]);
    expect(requestedUrls[0].searchParams.getAll("decisionModelOff")).toEqual(["true"]);
  });

  test("the conversation read maps the decision layer an admin's read carries, and none for anybody else", async () => {
    const { client } = buildClient([
      {
        aiConversation: { id: 7 },
        decisionLayer: {
          globalMode: "on",
          skillPreloadResolvedLine: "site: on · resolved: on",
          skillPreloadToggleDisabled: false,
          stallRecoveryToggleDisabled: true,
          planDynamicsAskDecisionModel: true,
          turnClosingResolvedLine: "",
        },
      },
      { aiConversation: { id: 7 } },
    ]);
    const adminRead = await client.getConversationMetadata(7);
    expect(adminRead.decisionLayer).toMatchObject({
      globalMode: "on",
      skillPreloadResolvedLine: "site: on · resolved: on",
      skillPreloadToggleDisabled: false,
      stallRecoveryToggleDisabled: true,
      planDynamicsAskDecisionModel: true,
      turnClosingResolvedLine: null,
      replyLanguageResolvedLine: null,
      decisionModelOff: false,
    });
    const customerRead = await client.getConversationMetadata(7);
    expect(customerRead.decisionLayer).toBeUndefined();
  });
});
