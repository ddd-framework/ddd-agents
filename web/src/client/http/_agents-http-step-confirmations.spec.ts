import { describe, expect, test, vi } from "vitest";
import { AgentsClientError } from "../../contract/conversation";
import { withPollingChangeSubscription } from "../polling/withPollingChangeSubscription";
import { createInMemoryAgentsConversationClient } from "../testing/createInMemoryAgentsConversationClient";
import { mapWireStepConfirmation } from "./agents-http-mappers";
import { createAgentsHttpConversationClient } from "./createAgentsHttpConversationClient";

/**
 * The three step confirmation functions of the port: the HTTP binding calls the routes of
 * `AgentConversationStepConfirmationsTrait` and maps the answer; the polling wrapper and the in-memory binding pass them
 * through and behave like the server (hash check, closed step).
 */

const wireStep = {
  id: 41,
  toolName: "updateTicketStatus",
  contentHash: "hash-1",
  targetLine: "Set ticket #12 to closed",
  consequenceLine: "The customer gets a mail",
  targetText: { template: "Set ticket #%ticketId% to %status%", replacements: { ticketId: "12", status: "closed", ignored: { nested: true } } },
  consequenceText: null,
  status: "OPEN",
  expiresAt: "2026-12-04 12:00:00",
  answeredAt: null,
  resultExcerpt: null,
};

const createScriptedFetch = (answers: Array<{ status?: number; body?: unknown }>) => {
  const requests: Array<{ url: URL; method: string; body: unknown }> = [];
  const fetchFunction = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    requests.push({ url: new URL(String(input), "https://host.test"), method: init?.method ?? "GET", body: init?.body ? JSON.parse(String(init.body)) : undefined });
    const answer = answers.shift() ?? { body: {} };
    return new Response(answer.body === undefined ? "" : JSON.stringify(answer.body), { status: answer.status ?? 200 });
  });
  return { fetchFunction: fetchFunction as unknown as typeof fetch, requests };
};

describe("step confirmations over HTTP", () => {
  test("reads, runs and discards a step on the trait's routes", async () => {
    const { fetchFunction, requests } = createScriptedFetch([
      { body: { agentStepConfirmation: wireStep } },
      { body: { agentStepConfirmation: { ...wireStep, status: "EXECUTED", resultExcerpt: "Ticket closed." } } },
      { body: { agentStepConfirmation: { ...wireStep, status: "DISCARDED" } } },
    ]);
    const client = createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations", fetch: fetchFunction, polling: false });

    const step = await client.getStepConfirmation?.(7, 41);
    const executed = await client.executeStepConfirmation?.(7, 41, "hash-1");
    const discarded = await client.discardStepConfirmation?.(7, 41);

    expect(requests.map((request) => `${request.method} ${request.url.pathname}`)).toEqual([
      "GET /api/agents/conversations/7/stepConfirmations/41",
      "POST /api/agents/conversations/7/stepConfirmations/41/execute",
      "POST /api/agents/conversations/7/stepConfirmations/41/discard",
    ]);
    expect(requests[1]?.body).toEqual({ contentHash: "hash-1" });
    expect(step).toEqual({
      id: 41,
      toolName: "updateTicketStatus",
      contentHash: "hash-1",
      targetLine: "Set ticket #12 to closed",
      consequenceLine: "The customer gets a mail",
      targetText: { template: "Set ticket #%ticketId% to %status%", replacements: { ticketId: "12", status: "closed" } },
      consequenceText: null,
      status: "OPEN",
      expiresAt: "2026-12-04 12:00:00",
      answeredAt: null,
      resultExcerpt: null,
      preview: null,
      bundleStepConfirmationId: null,
      bundleKey: null,
      confirmationChannel: null,
      // a server before bundles: the list is the step alone, no hash
      bundleSteps: [
        {
          id: 41,
          toolName: "updateTicketStatus",
          contentHash: "hash-1",
          targetLine: "Set ticket #12 to closed",
          consequenceLine: "The customer gets a mail",
          targetText: { template: "Set ticket #%ticketId% to %status%", replacements: { ticketId: "12", status: "closed" } },
          consequenceText: null,
          status: "OPEN",
          expiresAt: "2026-12-04 12:00:00",
          answeredAt: null,
          resultExcerpt: null,
          preview: null,
          bundleStepConfirmationId: null,
          bundleKey: null,
      confirmationChannel: null,
          bundleSteps: [],
          bundleHash: null,
        },
      ],
      bundleHash: null,
    });
    expect(executed?.status).toBe("EXECUTED");
    expect(executed?.resultExcerpt).toBe("Ticket closed.");
    expect(discarded?.status).toBe("DISCARDED");
  });

  test("a changed step is refused as HTTP 400, an answer without a step fails", async () => {
    const { fetchFunction } = createScriptedFetch([{ status: 400, body: { message: "This step changed meanwhile." } }, { body: {} }]);
    const client = createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations", fetch: fetchFunction, polling: false });
    const refusal = await client.executeStepConfirmation?.(7, 41, "old").catch((error: unknown) => error);
    const empty = await client.getStepConfirmation?.(7, 41).catch((error: unknown) => error);
    expect(refusal).toBeInstanceOf(AgentsClientError);
    expect((refusal as AgentsClientError).httpStatus).toBe(400);
    expect(empty).toBeInstanceOf(AgentsClientError);
  });

  test("the mapper reads an unknown state as null and an empty value map given as a list", () => {
    expect(mapWireStepConfirmation({ agentStepConfirmation: { ...wireStep, status: "LATER", targetText: { template: "Hi", replacements: [] } } })).toMatchObject({
      status: null,
      targetText: { template: "Hi", replacements: {} },
    });
    expect(mapWireStepConfirmation({ agentStepConfirmation: { status: "OPEN" } })).toBeNull();
    expect(mapWireStepConfirmation(null)).toBeNull();
  });

  test("the mapper reads how a step was confirmed; a step without the field reads as a click", () => {
    expect(mapWireStepConfirmation({ agentStepConfirmation: { ...wireStep, status: "EXECUTED", confirmationChannel: "TYPED" } })?.confirmationChannel).toBe("TYPED");
    expect(mapWireStepConfirmation({ agentStepConfirmation: { ...wireStep, status: "EXECUTED" } })?.confirmationChannel).toBeNull();
  });
});

describe("step confirmations through the polling wrapper and the in-memory binding", () => {
  const buildInMemoryClient = () =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Tickets",
            titleManuallyEdited: false,
            summary: null,
            created: null,
            updated: null,
            purposeName: null,
            initiatorType: null,
            scheduleId: null,
            entryPointKey: null,
            progressSteps: [],
          },
          messages: [],
          stepConfirmations: [
            {
              id: 41,
              toolName: "updateTicketStatus",
              contentHash: "hash-1",
              targetLine: "Set ticket #12 to closed",
              consequenceLine: "",
              targetText: null,
              consequenceText: null,
              status: "OPEN",
              expiresAt: null,
              answeredAt: null,
              resultExcerpt: null,
            },
          ],
        },
      ],
    });

  test("the in-memory binding checks the hash and the state like the server", async () => {
    const client = buildInMemoryClient();
    await expect(client.executeStepConfirmation(7, 41, "other")).rejects.toMatchObject({ httpStatus: 400 });
    expect((await client.executeStepConfirmation(7, 41, "hash-1")).status).toBe("EXECUTED");
    await expect(client.discardStepConfirmation(7, 41)).rejects.toMatchObject({ kind: "forbidden" });
    await expect(client.getStepConfirmation(7, 99)).rejects.toMatchObject({ kind: "notFound" });
  });

  test("the polling wrapper passes the functions through, and leaves out the ones a binding lacks", async () => {
    const wrapped = withPollingChangeSubscription(buildInMemoryClient(), { documentVisibility: null });
    expect((await wrapped.getStepConfirmation?.(7, 41))?.status).toBe("OPEN");
    expect((await wrapped.discardStepConfirmation?.(7, 41))?.status).toBe("DISCARDED");
    const bindingWithoutSteps = {
      ...buildInMemoryClient(),
      getStepConfirmation: undefined,
      executeStepConfirmation: undefined,
      discardStepConfirmation: undefined,
    };
    const wrappedWithoutSteps = withPollingChangeSubscription(bindingWithoutSteps, { documentVisibility: null });
    expect(wrappedWithoutSteps.getStepConfirmation).toBeUndefined();
    expect(wrappedWithoutSteps.executeStepConfirmation).toBeUndefined();
  });
});

describe("step bundles over HTTP", () => {
  const memberStep = { ...wireStep, id: 42, contentHash: "hash-2", targetLine: "Set ticket #13 to closed", bundleStepConfirmationId: 41, bundleKey: "tickets" };

  test("maps the bundle's steps (array or set) and its hash; nested steps carry no list of their own", () => {
    const fromArray = mapWireStepConfirmation({
      agentStepConfirmation: { ...wireStep, bundleKey: "tickets" },
      bundleSteps: [{ ...wireStep, bundleKey: "tickets" }, memberStep, { id: null }],
      bundleHash: "bundle-hash",
    });
    expect(fromArray?.bundleHash).toBe("bundle-hash");
    expect(fromArray?.bundleKey).toBe("tickets");
    expect(fromArray?.bundleSteps?.map((bundleStep) => bundleStep.id)).toEqual([41, 42]);
    expect(fromArray?.bundleSteps?.[1]).toMatchObject({ bundleStepConfirmationId: 41, bundleSteps: [], bundleHash: null });
    const fromSet = mapWireStepConfirmation({ agentStepConfirmation: wireStep, bundleSteps: { elements: [wireStep, memberStep] }, bundleHash: "h" });
    expect(fromSet?.bundleSteps?.length).toBe(2);
  });

  test("the run sends the bundle hash when given, and only then", async () => {
    const { fetchFunction, requests } = createScriptedFetch([
      { body: { agentStepConfirmation: { ...wireStep, status: "EXECUTED" }, bundleSteps: [wireStep, memberStep], bundleHash: "bundle-hash" } },
      { body: { agentStepConfirmation: { ...wireStep, status: "EXECUTED" } } },
    ]);
    const client = createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations", fetch: fetchFunction, polling: false });
    await client.executeStepConfirmation?.(7, 41, "hash-1", "bundle-hash");
    await client.executeStepConfirmation?.(7, 41, "hash-1", null);
    expect(requests[0]?.body).toEqual({ contentHash: "hash-1", bundleHash: "bundle-hash" });
    expect(requests[1]?.body).toEqual({ contentHash: "hash-1" });
  });

  test("a changed list is refused as HTTP 409", async () => {
    const { fetchFunction } = createScriptedFetch([{ status: 409, body: { message: "The list of steps changed meanwhile." } }]);
    const client = createAgentsHttpConversationClient({ baseUrl: "/api/agents/conversations", fetch: fetchFunction, polling: false });
    const refusal = await client.executeStepConfirmation?.(7, 41, "hash-1", "old").catch((error: unknown) => error);
    expect(refusal).toBeInstanceOf(AgentsClientError);
    expect((refusal as AgentsClientError).httpStatus).toBe(409);
  });

  test("the in-memory binding runs and discards a bundle as a whole and refuses a changed or missing list hash", async () => {
    const headStep = { ...mapWireStepConfirmation({ agentStepConfirmation: wireStep })!, bundleKey: "tickets" };
    const member = { ...mapWireStepConfirmation({ agentStepConfirmation: memberStep })! };
    const client = createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7, agentSpaceKey: 3, runState: "IDLE", agentTurnOwedAt: null, title: "T", titleManuallyEdited: false, summary: null,
            created: null, updated: null, purposeName: null, initiatorType: null, scheduleId: null, entryPointKey: null, progressSteps: [],
          },
          messages: [],
          stepConfirmations: [headStep, member],
        },
      ],
    });
    const read = await client.getStepConfirmation?.(7, 41);
    expect(read?.bundleSteps?.map((bundleStep) => bundleStep.id)).toEqual([41, 42]);
    const withoutHash = await client.executeStepConfirmation?.(7, 41, "hash-1").catch((error: unknown) => error);
    expect((withoutHash as AgentsClientError).httpStatus).toBe(409);
    const staleHash = await client.executeStepConfirmation?.(7, 41, "hash-1", "stale").catch((error: unknown) => error);
    expect((staleHash as AgentsClientError).httpStatus).toBe(409);
    const ran = await client.executeStepConfirmation?.(7, 41, "hash-1", read?.bundleHash ?? null);
    expect(ran?.bundleSteps?.map((bundleStep) => bundleStep.status)).toEqual(["EXECUTED", "EXECUTED"]);
  });
});
