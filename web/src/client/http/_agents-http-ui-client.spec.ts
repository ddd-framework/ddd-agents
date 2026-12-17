import { describe, expect, test, vi } from "vitest";
import type { AgentUIClientBinding } from "../../ui/AgentUIClient";
import type { ClientToolAnswer, ClientToolRequestDelivery } from "../../ui/client-tools";
import { CLIENT_TOOL_REQUEST_MESSAGE_TYPE } from "../../ui/realtime-arrival";
import {
  acceptAgentUIRunStateDeliveries,
  buildAgentUIRunStateQuery,
  buildAgentUIWriteBodyFields,
  buildClientToolRequestAnswerBody,
  buildClientToolRequestAnswerPath,
} from "./agents-http-ui-client";
import type { WireConversationRunStateResponse } from "./agents-http-wire";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The `Agent.UI` part of the HTTP binding as functions: an own binding built from them sends what the built-in client
 * sends. One scenario runs against both.
 */

interface RecordedRequest {
  method: string;
  url: URL;
  body: unknown;
}

const RUN_STATE_WITH_REQUEST: WireConversationRunStateResponse = {
  id: 7,
  runState: "RUNNING",
  lastMessageId: 41,
  clientToolRequest: { id: 501, requestType: "READ_SCREEN", argumentsJson: "{}", secondsLeft: 20 },
  realtimeMessages: {
    elements: [
      { messageType: "demo.other", messageKey: "k-1", payloadJson: "{}", secondsLeft: 20 },
      {
        messageType: CLIENT_TOOL_REQUEST_MESSAGE_TYPE,
        messageKey: "502",
        payloadJson: JSON.stringify({ id: 502, requestType: "LIST_TARGETS", argumentsJson: "{}", secondsLeft: 20 }),
        secondsLeft: 20,
      },
    ],
  },
};

const ANSWER: ClientToolAnswer = { outcome: "OK", text: "# Orders", details: { route: "/orders" } };

/** A UI client that answers every delivered request at once and reports one UI state. */
const createAnsweringUIClient = () => {
  const delivered: number[] = [];
  const answered: Promise<void>[] = [];
  const uiClient: AgentUIClientBinding = {
    clientId: "client-a",
    readUIState: () => ({ routePath: "/orders" }),
    acceptClientToolRequest: (_conversationId: number, delivery: ClientToolRequestDelivery, sendAnswer) => {
      delivered.push(delivery.id);
      answered.push(sendAnswer(delivery.id, ANSWER));
    },
  };
  return { uiClient, delivered, whenAnswered: () => Promise.all(answered) };
};

/** A fetch that answers the run-state read with a request and records every request. */
const createRecordingFetch = () => {
  const requests: RecordedRequest[] = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input), "https://host.test");
    requests.push({ method: init?.method ?? "GET", url, body: init?.body ? JSON.parse(String(init.body)) : undefined });
    const body = url.pathname.endsWith("/runState") ? RUN_STATE_WITH_REQUEST : { aiConversation: { id: 7, messages: [] } };
    return new Response(JSON.stringify(body), { status: 200 });
  });
  return { fetchFunction: fetchFunction as unknown as typeof fetch, requests };
};

/** A binding of its own over the same routes, built from the exported functions only. */
const createOwnBinding = (fetchFunction: typeof fetch, uiClient: AgentUIClientBinding, onRealtimeMessage: (conversationId: number, message: unknown) => void) => {
  const baseUrl = "/api/agents/conversations";
  const toQuery = (parameters: Record<string, string | undefined>) => {
    const query = new URLSearchParams();
    for (const [name, value] of Object.entries(parameters)) if (value !== undefined) query.set(name, value);
    return query.toString() ? `?${query.toString()}` : "";
  };
  const postJson = (path: string, body: unknown) =>
    fetchFunction(`${baseUrl}${path}`, { method: "POST", body: JSON.stringify(body), headers: { "Content-Type": "application/json" } });
  const answerClientToolRequest = async (conversationId: number, requestId: number, answer: ClientToolAnswer): Promise<void> => {
    await postJson(buildClientToolRequestAnswerPath(conversationId, requestId), buildClientToolRequestAnswerBody(uiClient, answer));
  };
  return {
    getConversationRunState: async (conversationId: number) => {
      const response = await fetchFunction(`${baseUrl}/${conversationId}/runState${toQuery({ ...buildAgentUIRunStateQuery(uiClient) })}`, { method: "GET" });
      acceptAgentUIRunStateDeliveries(conversationId, (await response.json()) as WireConversationRunStateResponse, uiClient, answerClientToolRequest, onRealtimeMessage);
    },
    postMessage: async (conversationId: number, text: string) => {
      await postJson(`/${conversationId}/postMessage`, { aiConversationMessage: { message: text }, ...buildAgentUIWriteBodyFields(uiClient) });
    },
  };
};

describe.each([
  {
    name: "the built-in client",
    build: (fetchFunction: typeof fetch, uiClient: AgentUIClientBinding, onRealtimeMessage: (conversationId: number, message: unknown) => void) => {
      const client = createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations/", fetch: fetchFunction, polling: false, uiClient, onRealtimeMessage });
      return {
        getConversationRunState: async (conversationId: number) => {
          await client.getConversationRunState?.(conversationId);
        },
        postMessage: async (conversationId: number, text: string) => {
          await client.postMessage(conversationId, { text });
        },
      };
    },
  },
  { name: "an own binding built from the functions", build: createOwnBinding },
])("the Agent.UI handling of $name", ({ build }) => {
  test("states the client id and UI state on the run-state read, runs the delivered requests and posts their answers", async () => {
    const { fetchFunction, requests } = createRecordingFetch();
    const { uiClient, delivered, whenAnswered } = createAnsweringUIClient();
    const onRealtimeMessage = vi.fn();
    const binding = build(fetchFunction, uiClient, onRealtimeMessage);

    await binding.getConversationRunState(7);
    await whenAnswered();

    expect(requests[0].url.pathname).toBe("/api/agents/conversations/7/runState");
    expect(requests[0].url.searchParams.get("clientId")).toBe("client-a");
    expect(JSON.parse(requests[0].url.searchParams.get("uiStateJson") ?? "null")).toMatchObject({ routePath: "/orders" });
    // the request of the run state and the one among the realtime messages; the other type goes to the host
    expect(delivered).toEqual([501, 502]);
    expect(onRealtimeMessage).toHaveBeenCalledTimes(1);
    expect(onRealtimeMessage.mock.calls[0][1]).toMatchObject({ messageType: "demo.other" });
    const answers = requests.slice(1);
    expect(answers.map(request => `${request.method} ${request.url.pathname}`)).toEqual([
      "POST /api/agents/conversations/7/clientToolRequests/501/answer",
      "POST /api/agents/conversations/7/clientToolRequests/502/answer",
    ]);
    expect(answers[0].body).toEqual({
      clientId: "client-a",
      outcome: "OK",
      text: "# Orders",
      detailsJson: JSON.stringify({ route: "/orders" }),
      uiStateJson: JSON.stringify({ routePath: "/orders" }),
    });
  });

  test("sends the client id and UI state with a posted message", async () => {
    const { fetchFunction, requests } = createRecordingFetch();
    const { uiClient } = createAnsweringUIClient();
    const binding = build(fetchFunction, uiClient, vi.fn());

    await binding.postMessage(7, "Hello");

    expect(requests[0].url.pathname).toBe("/api/agents/conversations/7/postMessage");
    expect(requests[0].body).toMatchObject({ clientId: "client-a", uiState: { routePath: "/orders" } });
  });
});

describe("the functions without a UI client", () => {
  test("add nothing to a read or a write and hand every realtime message to the host", () => {
    const onRealtimeMessage = vi.fn();
    const postAnswer = vi.fn();
    expect(buildAgentUIRunStateQuery(undefined)).toEqual({});
    expect(buildAgentUIWriteBodyFields(null)).toEqual({});
    expect(buildClientToolRequestAnswerBody(undefined, ANSWER).clientId).toBe("");

    acceptAgentUIRunStateDeliveries(7, RUN_STATE_WITH_REQUEST, undefined, postAnswer, onRealtimeMessage);

    expect(onRealtimeMessage).toHaveBeenCalledTimes(2);
    expect(postAnswer).not.toHaveBeenCalled();
  });
});
