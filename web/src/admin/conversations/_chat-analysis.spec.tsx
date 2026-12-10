import { TooltipProvider } from "@mgamadeus/ddd-admin-ui/primitives";
import { render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { createReadOnlyConversationClient } from "../../chat/transcript/read-only-conversation-client";
import { createStaticAgentInspectApi, type StaticAgentInspectData } from "./agent-inspect-api";
import { mapAgentInspectTrace } from "./agent-inspect-mappers";
import { ConversationTurns } from "./ConversationTurns";
import { type AgentInspectScope, AgentInspectScopeProvider } from "./inspect-scope";

const Link = ({ href, children, ...rest }: { href: string; children?: ReactNode; className?: string }) => (
  <a href={href} {...rest}>
    {children}
  </a>
);

const chatThread = {
  agentConnectionId: 9,
  agentConnectionThreadId: 6,
  provider: "SLACK",
  place: "#support",
  scope: "THREAD",
  state: "RUNNING",
  watchedUntil: "2026-12-09T15:12:00Z",
  roundCount: 2,
  readAlongCount: 1,
  link: null,
  isLinkHidden: true,
};

const wireTurn = (turnNumber: number) => ({
  turnNumber,
  initiatorAuthor: "OWNER",
  initiatorMessage: { messageId: turnNumber * 10, text: "[Slack #support: channelId C1 … did not mention you]\nplease download the logo", isTextCut: false },
  startedAt: "2026-12-09 14:02:00",
  steps: [],
  answerMessages: [],
  answerMessageIds: [],
  summary: {
    originAuthorName: "Ada Lovelace",
    originPlace: "#support",
    originProvider: "SLACK",
    originText: turnNumber === 1 ? "please download the logo of example.com" : "yes, cut the SVG out",
    originLink: null,
    isOriginLinkHidden: true,
    outcomeState: "ANSWERED",
    durationMs: 1000,
    costInUSD: 0.01,
    fileCount: 0,
    runCount: 0,
    requestCount: 0,
    stepCount: 0,
    ...(turnNumber === 1 ? { readAlongAfter: { messageCount: 1, firstAuthorName: "Tim", firstPostedAt: "2026-12-09T14:09:00Z", firstThreadMessageId: 44 } } : {}),
  },
});

const traceData: StaticAgentInspectData = {
  trace: () => ({ trace: { aiConversationId: 19, detailLevel: "STEPS", totalTurnCount: 2, firstTurnNumber: 1, lastTurnNumber: 2, elements: [wireTurn(1), wireTurn(2)], chatThread } }) as never,
};

const buildChatConversationHref = ({ agentConnectionThreadId, turnNumber }: { agentConnectionId: number; agentConnectionThreadId: number; turnNumber?: number | null }) =>
  `/agent/slack?conversation=${agentConnectionThreadId}${turnNumber ? `&round=${turnNumber}` : ""}`;

const renderTurns = (props: { onlyTurnNumber?: number | null; isRoundOnly?: boolean; isDebug?: boolean } = {}) =>
  render(
    <TooltipProvider>
      <AgentInspectScopeProvider
        value={
          {
            api: createStaticAgentInspectApi(traceData),
            conversationId: 19,
            level: "STEPS",
            isDebug: props.isDebug ?? false,
            locale: "en",
            linkComponent: Link,
            formatCost: (costInUsd: number) => `$${costInUsd.toFixed(4)}`,
            openStepDetail: () => undefined,
            openModelContext: () => undefined,
            canReadModelContext: false,
            onlySubject: null,
            showStepsOfSubject: () => undefined,
            actions: null,
            host: {},
            agentDisplayName: "Ada",
            transcriptClient: createReadOnlyConversationClient({}),
            fileSelection: { selected: null, select: () => undefined },
            chatThread: mapAgentInspectTrace({ trace: { chatThread } } as never).chatThread,
            buildChatConversationHref,
            isRoundOnly: props.isRoundOnly ?? false,
          } as unknown as AgentInspectScope
        }
      >
        <ConversationTurns viewMode="normal" debugSwitches={null} includeTruncated={false} ownerLabel="Owner" livePollingIntervalMs={0} onlyTurnNumber={props.onlyTurnNumber ?? null} />
      </AgentInspectScopeProvider>
    </TooltipProvider>,
  );

/** An observer that sees every element at once. */
class SeeingIntersectionObserver {
  constructor(protected readonly callback: (entries: { isIntersecting: boolean }[]) => void) {}
  observe() {
    this.callback([{ isIntersecting: true }]);
  }
  unobserve() {}
  disconnect() {}
}

describe("the analysis of a Slack conversation", () => {
  beforeEach(() => {
    vi.stubGlobal("IntersectionObserver", SeeingIntersectionObserver);
  });
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("titles each round with the person's own words, links it into the Slack view and Slack, and counts what was read along between rounds", async () => {
    renderTurns();
    const rounds = await screen.findAllByTestId("agent-inspect-turn");
    expect(rounds).toHaveLength(2);
    const first = within(rounds[0]);
    // the summary names the request in the person's own words, not the wrapper the agent read
    const summary = rounds[0].querySelector('[data-slot="agent-round-summary"]') as HTMLElement;
    expect(summary.textContent).toContain("please download the logo of example.com");
    expect(summary.textContent).not.toContain("did not mention you");
    expect(first.getByTestId("agent-chat-round-view").getAttribute("href")).toBe("/agent/slack?conversation=6&round=1");
    expect(first.getByTestId("agent-chat-round-channel-locked")).toBeTruthy();
    const readAlong = screen.getByTestId("agent-chat-read-along");
    expect(readAlong.textContent).toContain("1 message read along");
    expect(readAlong.textContent).toContain("Tim");
    expect(within(readAlong).getByRole("link").getAttribute("href")).toBe("/agent/slack?conversation=6&round=1");
  });

  it("shows one round alone for the Slack view, without links back into Slack and without the read-along lines", async () => {
    renderTurns({ onlyTurnNumber: 2, isRoundOnly: true });
    const rounds = await screen.findAllByTestId("agent-inspect-turn");
    expect(rounds).toHaveLength(1);
    expect(rounds[0].getAttribute("data-turn-number")).toBe("2");
    expect(screen.queryByTestId("agent-chat-round-view")).toBeNull();
    expect(screen.queryByTestId("agent-chat-read-along")).toBeNull();
    expect(screen.queryByTestId("agent-inspect-load-earlier")).toBeNull();
  });
});
