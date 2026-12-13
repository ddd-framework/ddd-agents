// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { createRef, useState } from "react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationOptimisationGoals, StartedConversation } from "../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import type { AgentChatComposerHandle } from "../controller/AgentChatController";
import { useConversationOptimisationGoals } from "../parts/use-conversation-optimisation-goals";
import { useStartOptimisationGoals } from "../parts/use-start-optimisation-goals";
import { createAgentsChatStore } from "../store/create-agents-chat-store";
import { AgentsChatStoreProvider } from "../store/use-agents-chat-store";
import { AgentChat } from "./AgentChat";

/**
 * The host's goals chip through a start: pick → send → start pending → started. It shows the chosen goal at every step
 * (the running start keeps it, the start's answer seeds the new conversation's goals before their read answers), and a
 * failed start gives the choice back.
 */

interface Deferred<Value> {
  promise: Promise<Value>;
  resolve: (value: Value) => void;
  reject: (reason: unknown) => void;
}

const createDeferred = <Value,>(): Deferred<Value> => {
  let resolve!: (value: Value) => void;
  let reject!: (reason: unknown) => void;
  const promise = new Promise<Value>((resolvePromise, rejectPromise) => {
    resolve = resolvePromise;
    reject = rejectPromise;
  });
  return { promise, resolve, reject };
};

const goalsOfConversation = (conversationId: number): ConversationOptimisationGoals => ({
  conversationId,
  goals: ["SPEED"],
  conversationGoals: ["SPEED"],
  defaultGoals: ["QUALITY"],
  availableGoals: ["SPEED", "COST", "QUALITY"],
  mayChange: true,
});

type SeedOfConversationGoals = "chatStore" | "initialGoals";

/** The chip, reading the conversation's goals; inside the chat store's provider it finds the start's answer there. */
const GoalsChip = (props: {
  client: AgentsConversationClient;
  conversationId: number | null;
  chosenGoals: string[] | null;
  initialGoals?: ConversationOptimisationGoals | null;
}) => {
  const conversationGoals = useConversationOptimisationGoals({
    conversationId: props.conversationId,
    client: props.client,
    initialGoals: props.initialGoals,
  });
  const shownGoals = props.conversationId === null ? props.chosenGoals : (conversationGoals.optimisationGoals?.goals ?? null);
  return <span data-testid="goals-chip">{shownGoals === null ? "default" : shownGoals.join(",")}</span>;
};

/**
 * A host with a goals chip: the start's choice while the chat is empty, the conversation's goals once it exists — seeded
 * by the chat store around the chip, or by the host from `onNewConversation`'s start answer (a chip outside the store).
 */
const HostWithGoalsChip = (props: {
  client: AgentsConversationClient;
  composerRef: React.RefObject<AgentChatComposerHandle | null>;
  seed: SeedOfConversationGoals;
}) => {
  const [chatStore] = useState(createAgentsChatStore);
  const [conversationId, setConversationId] = useState<number | null>(null);
  const [startedGoals, setStartedGoals] = useState<ConversationOptimisationGoals | null>(null);
  const startGoals = useStartOptimisationGoals({ conversationId });
  const chip = (
    <GoalsChip
      client={props.client}
      conversationId={conversationId}
      chosenGoals={startGoals.chosenGoals}
      initialGoals={props.seed === "initialGoals" ? startedGoals : undefined}
    />
  );
  return (
    <>
      <button type="button" data-testid="pick-speed" onClick={() => startGoals.chooseGoals(["SPEED"])} />
      {props.seed === "initialGoals" ? chip : null}
      <AgentsChatStoreProvider chatStore={chatStore}>
        {props.seed === "chatStore" ? chip : null}
        <AgentChat
          client={props.client}
          chatStore={chatStore}
          composerRef={props.composerRef}
          conversationId={conversationId ?? undefined}
          onNewConversation={(newConversationId, started) => {
            setStartedGoals(started?.optimisationGoals ?? null);
            setConversationId(newConversationId);
          }}
          startOptimisationGoalsSource={startGoals.startOptimisationGoalsSource}
        />
      </AgentsChatStoreProvider>
    </>
  );
};

const renderHostAndSend = async (startAnswer: Promise<StartedConversation>, seed: SeedOfConversationGoals = "chatStore") => {
  const client = createInMemoryAgentsConversationClient({ conversations: [] });
  const startConversation = vi.spyOn(client, "startConversation").mockReturnValue(startAnswer);
  // the goals read stays open: what the chip shows after the start comes from the start's answer
  const getConversationOptimisationGoals = vi.fn(() => new Promise<ConversationOptimisationGoals>(() => undefined));
  const hostClient = Object.assign(client, { getConversationOptimisationGoals }) as AgentsConversationClient;
  const composerRef = createRef<AgentChatComposerHandle>();
  render(<HostWithGoalsChip client={hostClient} composerRef={composerRef} seed={seed} />);
  await waitFor(() => expect(composerRef.current).not.toBeNull());
  expect(screen.getByTestId("goals-chip").textContent).toBe("default");

  fireEvent.click(screen.getByTestId("pick-speed"));
  expect(screen.getByTestId("goals-chip").textContent).toBe("SPEED");
  act(() => composerRef.current?.setComposerDraft("Make three cards"));
  fireEvent.click(screen.getByTestId("chat-input-send-button"));
  await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(1));
  expect(startConversation.mock.calls[0]![0].optimisationGoals).toEqual(["SPEED"]);
  return { startConversation, getConversationOptimisationGoals, composerRef };
};

describe("the host's goals chip through a start", () => {
  let appEnvironment: AgentsEnvironment;
  beforeEach(() => {
    appEnvironment = getAgentsEnvironment();
    setAgentsEnvironment({});
    Element.prototype.scrollIntoView ??= vi.fn();
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(appEnvironment);
  });

  test.each(["chatStore", "initialGoals"] as const)("shows the chosen goal while the start runs and after it, before the goals read answers (seeded by %s)", async (seed) => {
    const startAnswer = createDeferred<StartedConversation>();
    const { getConversationOptimisationGoals } = await renderHostAndSend(startAnswer.promise, seed);
    // start pending
    expect(screen.getByTestId("goals-chip").textContent).toBe("SPEED");

    await act(async () => {
      startAnswer.resolve({
        conversation: {
          id: 41,
          agentSpaceKey: 0,
          runState: "RUNNING",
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
        },
        messages: [],
        reopenedExisting: false,
        optimisationGoals: goalsOfConversation(41),
      });
    });
    await waitFor(() => expect(getConversationOptimisationGoals).toHaveBeenCalledWith(41));
    // started: the conversation's goals come from the start's answer, the read is still open
    expect(screen.getByTestId("goals-chip").textContent).toBe("SPEED");
  });

  test("a failed start gives the choice back, the next start sends it again", async () => {
    const startAnswer = createDeferred<StartedConversation>();
    const { startConversation, composerRef } = await renderHostAndSend(startAnswer.promise);
    await act(async () => {
      startAnswer.reject(new Error("the server is down"));
    });
    expect(screen.getByTestId("goals-chip").textContent).toBe("SPEED");

    startConversation.mockReturnValue(new Promise<StartedConversation>(() => undefined));
    act(() => composerRef.current?.setComposerDraft("Make three cards"));
    fireEvent.click(screen.getByTestId("chat-input-send-button"));
    await waitFor(() => expect(startConversation).toHaveBeenCalledTimes(2));
    expect(startConversation.mock.calls[1]![0].optimisationGoals).toEqual(["SPEED"]);
  });
});
