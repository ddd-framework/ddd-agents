import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, SegmentedControl, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChartNoAxesGantt, Check, Clock, ExternalLink, FileText, Hash, History, Image as ImageIcon, ListTree, Lock, Reply, Settings2, User } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { AdminConversationTranscriptMessage as ConversationTranscriptMessage, AdminConversationTranscriptScope as ConversationTranscriptScope } from "../conversations/lazy-transcript";
import { createReadOnlyConversationClient } from "../../chat/transcript/read-only-conversation-client";
import { buildAgentInspectRoundHref } from "../conversations/chat-links";
import { LiveDot } from "../conversations/inspect-parts";
import { useInspectLiveSignal } from "../conversations/use-inspect-live-signal";
import { isAgentConnectionChatAnswerFoldedIntoCard } from "./agent-connection-chat-read-client";
import { ReadOnlyTurnActivity } from "../conversations/ReadOnlyTurnActivity";
import { ReadOnlyViewNote } from "../conversations/ReadOnlyViewNote";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_CHAT_DECIDED_BY_LABEL,
  AGENT_CONNECTION_CHAT_MARKER_LABEL,
  AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL,
  isAgentConnectionChatAgentMessage,
  AGENT_CONNECTION_CHAT_SCOPE_HEAD_LABEL,
  AGENT_CONNECTION_CHAT_STATE,
  AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTER_LABEL,
  AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTERS,
  AGENT_CONNECTION_CHAT_TRIGGER_LABEL,
  type AgentConnectionChatTranscriptEntry,
  type AgentConnectionChatTranscriptFilter,
  agentConnectionChatCooldownEndOf,
  agentConnectionChatDateOf,
  agentConnectionChatFilesOf,
  agentConnectionChatFirstNameOf,
  agentConnectionChatMarkerToneClass,
  agentConnectionChatModelLabelOf,
  agentConnectionChatScopeOf,
  agentConnectionChatSilentReadsOf,
  agentConnectionChatToolCountsOf,
  buildAgentConnectionChatTranscript,
  isAgentConnectionChatMessageShown,
  safeAgentConnectionChatHref,
} from "./agent-connection-chat";
import { agentConnectionWatchCooldownOf, findAgentConnectionAddressOf } from "./agent-connection-slack";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type {
  AgentConnectionChatConversationSummary,
  AgentConnectionChatFile,
  AgentConnectionChatMessage,
  AgentConnectionChatMessageRendering,
  AgentConnectionChatTurnTrace,
  AgentConnectionSummary,
} from "./agent-connections-types";
import { AGENT_CONNECTION_CHAT_LIST_LIMIT, AGENT_CONNECTION_CHAT_POLLING_MS } from "./AgentConnectionChatConversationsTab";
import { AgentConnectionChatAgentAvatar, AgentConnectionChatChannelChip, AgentConnectionChatPeople, AgentConnectionChatPersonDisc, agentConnectionChatReadCountsOf, useAgentConnectionChatTimeFormat } from "./AgentConnectionChatParts";

/** The round of the selected message; null without one. */
const selectedEntryTurnNumber = (entries: readonly AgentConnectionChatTranscriptEntry[], selectedPosition: number | null): number | null =>
  selectedPosition === null ? null : (entries.find((entry) => entry.position === selectedPosition)?.turn?.turnNumber ?? null);

/** The agent's last post of its turn: the answer under which the round's links stand. */
const isLastPostOfTurn = (entries: readonly AgentConnectionChatTranscriptEntry[], postEntry: AgentConnectionChatTranscriptEntry): boolean =>
  !entries.some((entry) => entry.position > postEntry.position && entry.turn === postEntry.turn && entry.message.marker === "AGENT_POST");

/** Stands in for the detail of an api object without it. */
const NO_CONVERSATION_QUERY: NonNullable<AgentConnectionsApi["useAgentConnectionChatConversationQuery"]> = () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/** How often the transcript is read while a turn runs and no change signal follows it. */
export const AGENT_CONNECTION_CHAT_RUNNING_POLLING_MS = 4000;

/** Stands in for the channel conversations of an api object without them. */
const NO_CHANNEL_CONVERSATIONS_QUERY: NonNullable<AgentConnectionsApi["useAgentConnectionChatChannelConversationsQuery"]> = () => ({ isLoading: false, isFetching: false, isSuccess: false, isError: false, refetch: () => undefined });

/** A file of a message as a chip: picture or document, name, size. */
const FileChip = ({ file }: { file: AgentConnectionChatFile }) => {
  const isImage = (file.declaredContentType ?? "").startsWith("image/");
  const Icon = isImage ? ImageIcon : FileText;
  const size = file.declaredSizeBytes != null ? ` · ${file.declaredSizeBytes >= 1_048_576 ? `${(file.declaredSizeBytes / 1_048_576).toFixed(1)} MB` : `${Math.max(1, Math.round(file.declaredSizeBytes / 1024))} KB`}` : "";
  return (
    <span className="inline-flex max-w-full items-center gap-1.5 rounded-md border bg-muted/40 px-2 py-1 text-xs">
      <Icon aria-hidden className="size-3.5 shrink-0 text-muted-foreground" />
      <span className="truncate">{file.name ?? file.fileId}</span>
      <span className="shrink-0 text-muted-foreground">{size}</span>
    </span>
  );
};

/** One line of the transcript that is no message: the start, a model switch, a thread of its own, the cooldown. */
const TranscriptEvent = ({ icon, tone = "default", children }: { icon: ReactNode; tone?: "default" | "model" | "cooldown"; children: ReactNode }) => (
  <div
    className={cn(
      "flex items-center gap-2 rounded-lg px-3 py-1.5 text-xs",
      tone === "model" ? "bg-primary/10 text-primary-emphasis" : tone === "cooldown" ? "border border-dashed border-primary/50 text-muted-foreground" : "bg-muted/60 text-muted-foreground",
    )}
  >
    <span aria-hidden className="shrink-0 [&_svg]:size-3.5">
      {icon}
    </span>
    <span className="min-w-0">{children}</span>
  </div>
);

/** A row of the trace's facts. */
const Fact = ({ label, children }: { label: string; children: ReactNode }) => (
  <>
    <dt className="text-muted-foreground">{label}</dt>
    <dd className="min-w-0 font-medium break-words">{children}</dd>
  </>
);

interface TraceProps {
  id: string;
  entry: AgentConnectionChatTranscriptEntry;
  entries: readonly AgentConnectionChatTranscriptEntry[];
  summary: AgentConnectionChatConversationSummary;
}

/** The trace of the selected message: what started its turn, the decision, rights, models, time, cost, tools, the silent reads. */
const Trace = ({ id, entry, entries, summary }: TraceProps) => {
  const { t } = useTranslate();
  const { texts, chat } = useAgentConnectionsContext();
  const { time, money, duration } = useAgentConnectionChatTimeFormat();
  const agentName = texts.agentName;
  const message = entry.message;
  const turn = entry.turn;
  const isAgentPost = message.marker === "AGENT_POST";
  const posted = agentConnectionChatDateOf(message.postedAt);
  const triggerEntry = turn !== null ? (entries.find((candidate) => candidate.turn === turn && candidate.message.triggersTurn === true) ?? null) : null;
  const rightsName = triggerEntry?.message.authorName ?? (turn?.rightsAccountId != null ? `#${turn.rightsAccountId}` : null);
  const models = (turn?.aiModelNames ?? []).map((name) => agentConnectionChatModelLabelOf(name, chat.describeModelName) ?? name);
  const probability = (turn?.addressedProbability ?? message.addressedProbability) != null ? Math.round(Number(turn?.addressedProbability ?? message.addressedProbability) * 100) : null;
  const silentReads = turn !== null ? agentConnectionChatSilentReadsOf(entries, turn) : [];
  const tools = turn !== null ? agentConnectionChatToolCountsOf(turn) : [];
  const permalink = safeAgentConnectionChatHref(message.permalink ?? turn?.permalink);
  const runHref = chat.buildConversationHref?.(summary.aiConversationId) ?? null;
  const Link = useLinkComponent();
  const triggerLabel = turn?.trigger ? (AGENT_CONNECTION_CHAT_TRIGGER_LABEL[turn.trigger] ?? null) : null;
  const decidedBy = (turn?.decidedBy || message.decidedBy) ?? "";
  const decidedByLabel = AGENT_CONNECTION_CHAT_DECIDED_BY_LABEL[decidedBy] ?? null;
  const markerLabel = message.marker && message.marker !== "AGENT_POST" ? (AGENT_CONNECTION_CHAT_MARKER_LABEL[message.marker as keyof typeof AGENT_CONNECTION_CHAT_MARKER_LABEL] ?? null) : null;
  const stepAnswerViaLabel = AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL[message.decidedBy ?? ""];
  const stepAnswerVia = stepAnswerViaLabel !== undefined ? t(stepAnswerViaLabel, { context: "agent-connection-chat-step-answer-via" }) : "";
  return (
    <aside id={id} className="scroll-mt-4 space-y-4 rounded-xl border bg-muted/20 p-4 lg:sticky lg:top-4 lg:w-[22rem] lg:shrink-0" aria-label={t("Trace", { context: "agent-connection-chat" })} data-testid="agent-connection-chat-trace">
      <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
        {isAgentPost
          ? t("Trace · answer of %name%, %time%", { context: "agent-connection-chat", replacements: { name: agentName, time: posted !== null ? time(posted) : "—" } })
          : t("Trace · message of %name%, %time%", { context: "agent-connection-chat", replacements: { name: agentConnectionChatFirstNameOf(message.authorName) ?? "—", time: posted !== null ? time(posted) : "—" } })}
      </p>
      <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
        {turn === null ? (
          <>
            {markerLabel !== null && <Fact label={t("Handled", { context: "agent-connection-chat" })}>{t(markerLabel, { context: "agent-connection-chat-marker", replacements: { agentName, via: stepAnswerVia } })}</Fact>}
            {decidedByLabel !== null && <Fact label={t("Decided by", { context: "agent-connection-chat" })}>{t(decidedByLabel, { context: "agent-connection-chat-decided-by", replacements: { agentName } })}</Fact>}
            {probability !== null && <Fact label={t("Meant for %agentName%", { context: "agent-connection-chat", replacements: { agentName } })}>{`${probability} %`}</Fact>}
          </>
        ) : (
          <>
            {triggerLabel !== null && <Fact label={t("Triggered by", { context: "agent-connection-chat" })}>{t(triggerLabel, { context: "agent-connection-chat-trigger", replacements: { agentName } })}</Fact>}
            {decidedByLabel !== null && (
              <Fact label={t("Decided by", { context: "agent-connection-chat" })}>
                {t(decidedByLabel, { context: "agent-connection-chat-decided-by", replacements: { agentName } })}
                {probability !== null && decidedBy !== "MENTION" ? ` · ${probability} %` : ""}
              </Fact>
            )}
            {rightsName !== null && <Fact label={t("Rights", { context: "agent-connection-chat" })}>{rightsName}</Fact>}
            {models.length > 0 && <Fact label={models.length > 1 ? t("Models", { context: "agent-connection-chat" }) : t("Model", { context: "agent-connection-chat" })}>{models.join(" → ")}</Fact>}
            <Fact label={t("Duration", { context: "agent-connection-chat" })}>{duration(turn.durationSeconds)}</Fact>
            <Fact label={t("Cost", { context: "agent-connection-chat" })}>{money(turn.costInUSD)}</Fact>
            {(turn.messageCount ?? 0) > 1 && <Fact label={t("Messages taken", { context: "agent-connection-chat" })}>{turn.messageCount}</Fact>}
          </>
        )}
      </dl>
      {turn === null && !isAgentPost && <p className="text-sm text-muted-foreground">{t("No turn ran: %agentName% read the message and stayed silent.", { context: "agent-connection-chat", replacements: { agentName } })}</p>}
      {tools.length > 0 && (
        <div className="space-y-1.5">
          <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{t("Tools", { context: "agent-connection-chat" })}</p>
          <ul className="space-y-1">
            {tools.map((tool) => (
              <li key={tool.name} className="flex items-center gap-1.5 text-sm">
                <Check aria-hidden className="size-3.5 shrink-0 text-success" />
                <span className="font-mono text-xs break-all">{tool.name}</span>
                {tool.count > 1 && <span className="text-xs text-muted-foreground">×{tool.count}</span>}
              </li>
            ))}
          </ul>
        </div>
      )}
      {silentReads.length > 0 && (
        <div className="space-y-1.5">
          <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{t("Read without answering", { context: "agent-connection-chat" })}</p>
          <ul className="space-y-1 text-sm text-muted-foreground">
            {silentReads.map((silent, index) => {
              const at = agentConnectionChatDateOf(silent.postedAt);
              const sure = silent.addressedProbability == null || silent.addressedProbability < 0.2;
              return (
                <li key={String(silent.id ?? index)}>
                  {agentConnectionChatFirstNameOf(silent.authorName) ?? "—"} {at !== null ? time(at) : ""}:{" "}
                  {sure ? t("not meant for %agentName% (sure)", { context: "agent-connection-chat", replacements: { agentName } }) : t("not meant for %agentName% (unsure)", { context: "agent-connection-chat", replacements: { agentName } })}
                </li>
              );
            })}
          </ul>
        </div>
      )}
      <div className="flex flex-wrap gap-2">
        {permalink !== null && (
          <Button asChild variant="outline" size="sm">
            <a href={permalink} target="_blank" rel="noreferrer noopener">
              <ExternalLink aria-hidden />
              {t("Message in Slack", { context: "agent-connection-chat" })}
            </a>
          </Button>
        )}
        {runHref !== null && (
          <Button asChild variant="outline" size="sm">
            <Link href={runHref}>
              <History aria-hidden />
              {t("Whole run", { context: "agent-connection-chat" })}
            </Link>
          </Button>
        )}
      </div>
    </aside>
  );
};

export interface AgentConnectionChatConversationViewProps {
  connection: AgentConnectionSummary;
  conversationId: number;
  /** Opens another conversation (a thread that became one of its own, another person's conversation of the thread). */
  onOpenConversation: (conversationId: number) => void;
  /** The round shown in "Follow it" when the host keeps it (the URL, `round`); with it pass `onTurnNumberChange`. */
  turnNumber?: number | null;
  onTurnNumberChange?: (turnNumber: number | null) => void;
}

/**
 * One chat conversation, traceable: the head (what it is about, where, the space, who started it, the state
 * with its end, the model and since when, "In Slack"); a transcript filter (everything, answers, read silently, files,
 * corrections) and the people with the numbers; the transcript with a mark per message (mention, meant for the agent
 * sure / unsure, read silently, file taken, correction, the agent's answer with whose rights and which model), the model
 * switches, the threads that became conversations of their own, the cooldown; beside it the trace of the selected
 * message (its turn: trigger, decision, rights, models, duration, cost, tools, what was read without answering, links
 * to the message and the whole run). The text of another person's direct message is hidden by the server.
 */
export const AgentConnectionChatConversationView = ({ connection, conversationId, onOpenConversation, turnNumber: hostTurnNumber, onTurnNumberChange }: AgentConnectionChatConversationViewProps) => {
  const { t } = useTranslate();
  const { api, texts, chat, sharedAgentSpaceId } = useAgentConnectionsContext();
  const { time, moment } = useAgentConnectionChatTimeFormat();
  const connectionId = connection.connectionId;
  const useConversation = api.useAgentConnectionChatConversationQuery ?? NO_CONVERSATION_QUERY;
  const [pollingInterval, setPollingInterval] = useState(AGENT_CONNECTION_CHAT_POLLING_MS);
  const query = useConversation({ connectionId, conversationId }, { pollingInterval });
  const summary = query.data?.conversation ?? null;
  const aiConversationId = query.data?.aiConversationId ?? summary?.aiConversationId ?? null;
  const isRunning = query.data?.isRunning === true;
  const renderings = useMemo(() => wireElementsOf(query.data?.renderings), [query.data]);
  const renderingOfMessage = useMemo(() => new Map(renderings.map((rendering) => [rendering.threadMessageId, rendering])), [renderings]);
  const scope = summary !== null ? agentConnectionChatScopeOf(summary) : "CHANNEL";
  const useChannelConversations = api.useAgentConnectionChatChannelConversationsQuery ?? NO_CHANNEL_CONVERSATIONS_QUERY;
  const channelQuery = useChannelConversations({ connectionId, channelId: summary?.channelId ?? "", limit: AGENT_CONNECTION_CHAT_LIST_LIMIT }, { skip: summary === null || scope !== "CHANNEL" });
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const address = summary !== null ? findAgentConnectionAddressOf(wireElementsOf(detail?.addresses), summary.channelId) : null;
  const [filter, setFilter] = useState<AgentConnectionChatTranscriptFilter>("all");
  const [selectedPosition, setSelectedPosition] = useState<number | null>(null);
  const [ownTurnNumber, setOwnTurnNumber] = useState<number | null>(null);
  const requestedTurnNumber = hostTurnNumber !== undefined ? hostTurnNumber : ownTurnNumber;
  const Link = useLinkComponent();
  const agentName = texts.agentName;
  const traceId = `agent-connection-chat-trace-${conversationId}`;

  const messages = useMemo(() => wireElementsOf(query.data?.messages), [query.data]);
  // The transcript's read-only client: the host's (its change signal); the cards read who, when and how from the stored step.
  const describeAnswerVia = useCallback(
    (answeredVia: string | null) => {
      if (answeredVia === null) return null;
      const viaLabel = AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL[answeredVia];
      const via = viaLabel !== undefined ? t(viaLabel, { context: "agent-connection-chat-step-answer-via" }) : null;
      return via !== null ? t("in Slack · %via%", { context: "agent-connection-chat-step-answer", replacements: { via } }) : t("in Slack", { context: "agent-connection-chat-step-answer" });
    },
    [t],
  );
  const transcriptClient = useMemo(
    () => (aiConversationId !== null ? chat.buildTranscriptClient?.({ connectionId, conversationId, aiConversationId, describeAnswerVia }) : undefined) ?? createReadOnlyConversationClient({}),
    [chat, connectionId, conversationId, aiConversationId, describeAnswerVia],
  );
  // Live: the agent conversation's change signal reads the transcript again; without it a running turn reads at a short interval.
  const { liveState, signalCount } = useInspectLiveSignal(transcriptClient, aiConversationId ?? 0);
  const isLive = liveState === "live" && aiConversationId !== null;
  const { refetch } = query;
  useEffect(() => {
    if (signalCount > 0) void refetch();
  }, [signalCount, refetch]);
  useEffect(() => setPollingInterval(isRunning && !isLive ? AGENT_CONNECTION_CHAT_RUNNING_POLLING_MS : AGENT_CONNECTION_CHAT_POLLING_MS), [isRunning, isLive]);
  const turns = useMemo(() => wireElementsOf(query.data?.turns), [query.data]);
  const entries = useMemo(() => buildAgentConnectionChatTranscript(messages, turns), [messages, turns]);
  // the end of the transcript ("To the newest") and when the running turn started (its trigger, the newest one)
  const newestAnchorRef = useRef<HTMLDivElement>(null);
  const runningSince = isRunning ? ([...messages].reverse().find((message) => message.triggersTurn === true)?.postedAt ?? null) : null;
  // the newest message that started a turn is selected until the reader picks another
  useEffect(() => {
    if (selectedPosition !== null && selectedPosition < entries.length) return;
    const requestedTrigger = requestedTurnNumber !== null ? entries.find((entry) => entry.turn?.turnNumber === requestedTurnNumber && entry.message.triggersTurn === true) : undefined;
    const newestTrigger = requestedTrigger ?? [...entries].reverse().find((entry) => entry.message.triggersTurn === true) ?? entries[entries.length - 1];
    if (newestTrigger !== undefined) setSelectedPosition(newestTrigger.position);
  }, [entries, selectedPosition, requestedTurnNumber]);
  useEffect(() => setSelectedPosition(null), [conversationId]);

  const people = useMemo(() => [...new Set(messages.map((message) => message.authorName).filter((name): name is string => typeof name === "string" && name !== ""))], [messages]);
  const threadsOfChannel = useMemo(
    () => (scope === "CHANNEL" ? wireElementsOf(channelQuery.data?.conversations).filter((candidate) => candidate.scope === "THREAD" && candidate.agentConnectionThreadId !== conversationId) : []),
    [scope, channelQuery.data, conversationId],
  );

  if (query.isError) return <StatusCallout tone="warning" title={t("The conversation could not be loaded", { context: "agent-connection-chat" })} />;
  if (summary === null) return <p className="text-sm text-muted-foreground">{t("Loading conversation", { context: "agent-connection-chat" })}</p>;

  const opened = agentConnectionChatDateOf(summary.openedAt);
  const firstMessage = messages.find((message) => message.marker !== "AGENT_POST") ?? null;
  const starterName = agentConnectionChatFirstNameOf(firstMessage?.authorName ?? summary.authorName);
  const cooldownEnd = agentConnectionChatCooldownEndOf(summary, address, agentConnectionWatchCooldownOf(address));
  const modelLabel = agentConnectionChatModelLabelOf(summary.aiModelName, chat.describeModelName);
  const lastSwitch = [...entries].reverse().find((entry) => entry.modelSwitch !== null) ?? null;
  const switchedAt = lastSwitch !== null ? agentConnectionChatDateOf(lastSwitch.message.postedAt) : null;
  const spaceName = summary.agentSpaceId != null ? (summary.agentSpaceId === sharedAgentSpaceId ? texts.sharedAgentSpaceName : t("Space #%id%", { replacements: { id: summary.agentSpaceId } })) : null;
  // the conversation in its workspace, for a member of the channel only (the server keeps it back from the others)
  const slackHref = safeAgentConnectionChatHref(query.data?.link);
  const isSlackLinkHidden = query.data?.isLinkHidden === true;
  const analysisHref = aiConversationId !== null ? (chat.buildConversationHref?.(aiConversationId) ?? null) : null;
  const watchedUntil = agentConnectionChatDateOf(query.data?.watchedUntil ?? null) ?? cooldownEnd;
  const peerConversations = wireElementsOf(query.data?.peerConversations);
  const roundTotal = turns.reduce((highest, turn) => Math.max(highest, turn.turnNumber ?? 0), 0);
  const selectedTurnNumber = requestedTurnNumber ?? selectedEntryTurnNumber(entries, selectedPosition);
  const roundTrace =
    chat.renderRoundTrace && aiConversationId !== null && selectedTurnNumber !== null ? chat.renderRoundTrace({ aiConversationId, turnNumber: selectedTurnNumber }) : null;
  const followRound = (turnNumber: number) => {
    const trigger = entries.find((entry) => entry.turn?.turnNumber === turnNumber && entry.message.triggersTurn === true);
    if (trigger !== undefined) setSelectedPosition(trigger.position);
    setOwnTurnNumber(turnNumber);
    onTurnNumberChange?.(turnNumber);
    if (typeof window !== "undefined" && window.matchMedia?.("(max-width: 1023px)").matches) {
      window.requestAnimationFrame(() => document.getElementById(traceId)?.scrollIntoView({ behavior: "smooth", block: "start" }));
    }
  };
  const title = summary.title ?? (scope === "DIRECT" ? t("Direct message", { context: "agent-connection-chat" }) : t("Conversation with %agentName%", { context: "agent-connection-chat", replacements: { agentName } }));
  const selected = entries.find((entry) => entry.position === selectedPosition) ?? null;
  const shownEntries = entries.filter(
    (entry) =>
      isAgentConnectionChatMessageShown(entry.message, filter) &&
      !isAgentConnectionChatAnswerFoldedIntoCard(entry.message, entry.message.id != null ? (renderingOfMessage.get(Number(entry.message.id)) ?? null) : null),
  );
  const answers = summary.answersPosted ?? 0;
  const files = summary.filesTaken ?? 0;
  const channelChip = <AgentConnectionChatChannelChip label={summary.channelLabel} channelId={summary.channelId} className="text-foreground" />;

  const startLine =
    scope === "DIRECT"
      ? t("Conversation starts as a direct message", { context: "agent-connection-chat" })
      : firstMessage?.marker === "MENTION" && starterName !== null
        ? scope === "THREAD"
          ? t("Conversation starts in a thread of %channel% · %name% mentions @%agentName%", { context: "agent-connection-chat", replacements: { channel: summary.channelLabel ?? summary.channelId, name: starterName, agentName } })
          : t("Conversation starts in %channel% · %name% mentions @%agentName%", { context: "agent-connection-chat", replacements: { channel: summary.channelLabel ?? summary.channelId, name: starterName, agentName } })
        : scope === "THREAD"
          ? t("Conversation starts in a thread of %channel%", { context: "agent-connection-chat", replacements: { channel: summary.channelLabel ?? summary.channelId } })
          : t("Conversation starts in %channel%", { context: "agent-connection-chat", replacements: { channel: summary.channelLabel ?? summary.channelId } });

  // threads of the channel that opened during this conversation, placed before the first message after their start
  const pendingThreads = [...threadsOfChannel].sort((left, right) => (agentConnectionChatDateOf(left.openedAt)?.getTime() ?? 0) - (agentConnectionChatDateOf(right.openedAt)?.getTime() ?? 0));
  const threadEvent = (thread: AgentConnectionChatConversationSummary) => (
    <TranscriptEvent key={`thread-${thread.agentConnectionThreadId}`} icon={<Reply />}>
      {t("A thread became a conversation of its own", { context: "agent-connection-chat" })}
      {thread.title ? <> “{thread.title}”</> : null}{" "}
      <button type="button" className="font-semibold text-primary-emphasis underline-offset-2 hover:underline" onClick={() => onOpenConversation(thread.agentConnectionThreadId)}>
        {t("open", { context: "agent-connection-chat" })}
      </button>
    </TranscriptEvent>
  );
  // below lg the trace stands under the transcript: a picked message brings it into view
  const selectMessage = (position: number) => {
    setSelectedPosition(position);
    const turnNumberOfMessage = entries.find((entry) => entry.position === position)?.turn?.turnNumber ?? null;
    setOwnTurnNumber(turnNumberOfMessage);
    onTurnNumberChange?.(turnNumberOfMessage);
    if (typeof window !== "undefined" && window.matchMedia?.("(max-width: 1023px)").matches) {
      window.requestAnimationFrame(() => document.getElementById(traceId)?.scrollIntoView({ behavior: "smooth", block: "start" }));
    }
  };
  const rows: ReactNode[] = [];
  for (const entry of shownEntries) {
    const posted = agentConnectionChatDateOf(entry.message.postedAt);
    while (filter === "all" && pendingThreads.length > 0 && posted !== null && (agentConnectionChatDateOf(pendingThreads[0].openedAt)?.getTime() ?? 0) < posted.getTime()) {
      const thread = pendingThreads.shift();
      if (thread !== undefined && opened !== null && (agentConnectionChatDateOf(thread.openedAt)?.getTime() ?? 0) >= opened.getTime()) rows.push(threadEvent(thread));
    }
    if (filter === "all" && entry.modelSwitch !== null) {
      const from = agentConnectionChatModelLabelOf(entry.modelSwitch.from, chat.describeModelName) ?? entry.modelSwitch.from;
      const to = agentConnectionChatModelLabelOf(entry.modelSwitch.to, chat.describeModelName) ?? entry.modelSwitch.to;
      rows.push(
        <TranscriptEvent key={`model-${entry.position}`} icon={<Settings2 />} tone="model">
          {t("Model: %from% → %to%", { context: "agent-connection-chat", replacements: { from, to } })}
          {entry.message.authorName ? ` · ${t("on the turn of %name%", { context: "agent-connection-chat", replacements: { name: agentConnectionChatFirstNameOf(entry.message.authorName) ?? "" } })}` : ""}
        </TranscriptEvent>,
      );
    }
    rows.push(
      <TranscriptMessage
        key={`message-${entry.position}`}
        entry={entry}
        entries={entries}
        rendering={entry.message.id != null ? (renderingOfMessage.get(Number(entry.message.id)) ?? null) : null}
        isSelected={entry.position === selectedPosition}
        onSelect={() => selectMessage(entry.position)}
      />,
    );
    const answeredTurnNumber = entry.message.marker === "AGENT_POST" ? (entry.turn?.turnNumber ?? null) : null;
    if (answeredTurnNumber !== null && isLastPostOfTurn(entries, entry)) {
      const roundAnalysisHref = buildAgentInspectRoundHref(analysisHref, answeredTurnNumber);
      rows.push(
        <div key={`round-links-${entry.position}`} className="flex flex-wrap items-center gap-2 pl-11 text-xs" data-testid="agent-connection-chat-round-links">
          <button type="button" className="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-semibold text-primary-emphasis hover:border-primary" onClick={() => followRound(answeredTurnNumber)}>
            <ListTree aria-hidden className="size-3" />
            {t("Follow round %number%", { context: "agent-connection-chat-round", replacements: { number: answeredTurnNumber } })}
          </button>
          {roundAnalysisHref !== null ? (
            <Link href={roundAnalysisHref} className="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 font-semibold text-primary-emphasis hover:border-primary">
              <ChartNoAxesGantt aria-hidden className="size-3" />
              {t("Round %number% in the analysis", { context: "agent-connection-chat-round", replacements: { number: answeredTurnNumber } })}
            </Link>
          ) : null}
        </div>,
      );
    }
  }
  if (filter === "all") {
    for (const thread of pendingThreads) if (opened !== null && (agentConnectionChatDateOf(thread.openedAt)?.getTime() ?? 0) >= opened.getTime()) rows.push(threadEvent(thread));
  }

  return (
    <div className="space-y-4" data-testid="agent-connection-chat-conversation" data-conversation-id={conversationId}>
      <div className="flex flex-wrap items-start gap-3">
        <AgentConnectionChatAgentAvatar size="lg" />
        <div className="min-w-0 flex-1 basis-64">
          <h2 className="text-lg leading-snug font-semibold break-words sm:text-xl">{title}</h2>
          <p className="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-sm text-muted-foreground">
            {scope !== "DIRECT" && <>{channelChip} ·</>}
            <span>{t(AGENT_CONNECTION_CHAT_SCOPE_HEAD_LABEL[scope], { context: "agent-connection-chat" })}</span>
            {spaceName !== null && <span>· {t("Space %name%", { context: "agent-connection-chat", replacements: { name: spaceName } })}</span>}
            {opened !== null && (
              <span>
                ·{" "}
                {starterName !== null
                  ? t("started %time% by %name%", { context: "agent-connection-chat", replacements: { time: moment(opened), name: starterName } })
                  : t("started %time%", { context: "agent-connection-chat", replacements: { time: moment(opened) } })}
              </span>
            )}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {isLive || isRunning ? (
            <span
              className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs"
              data-testid="agent-connection-chat-live"
              title={t("New messages and steps appear here without a refresh.", { context: "agent-connection-chat" })}
            >
              <LiveDot label={t("Live", { context: "agent-connection-chat" })} />
              <span className="font-semibold">{isRunning ? t("%agentName% is working", { context: "agent-connection-chat", replacements: { agentName } }) : t("Live", { context: "agent-connection-chat" })}</span>
            </span>
          ) : null}
          <span className="inline-flex items-center gap-1.5">
            <StatusBadge value={summary.state} map={AGENT_CONNECTION_CHAT_STATE} />
            {watchedUntil !== null && summary.state !== "ENDED" ? (
              <span className="text-xs text-muted-foreground" data-testid="agent-connection-chat-watch">
                {scope === "THREAD"
                  ? t("Thread watched until %time%", { context: "agent-chat-watch", replacements: { time: time(watchedUntil) } })
                  : t("Channel watched until %time%", { context: "agent-chat-watch", replacements: { time: time(watchedUntil) } })}
              </span>
            ) : null}
          </span>
          {modelLabel !== null && (
            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs">
              <span className="font-semibold">{modelLabel}</span>
              {switchedAt !== null && (
                <span className="text-muted-foreground">
                  {t("since %time%", { context: "agent-connection-chat", replacements: { time: moment(switchedAt) } })}
                  {lastSwitch?.message.authorName ? ` · ${agentConnectionChatFirstNameOf(lastSwitch.message.authorName)}` : ""}
                </span>
              )}
            </span>
          )}
          {analysisHref !== null ? (
            <Button asChild variant="outline" size="sm">
              <Link href={analysisHref} data-testid="agent-connection-chat-analysis">
                <ChartNoAxesGantt aria-hidden />
                {t("Analysis", { context: "agent-connection-chat" })}
              </Link>
            </Button>
          ) : null}
          {slackHref !== null ? (
            <Button asChild variant="outline" size="sm">
              <a href={slackHref} target="_blank" rel="noreferrer noopener">
                <ExternalLink aria-hidden />
                {t("In Slack", { context: "agent-connection-chat" })}
              </a>
            </Button>
          ) : isSlackLinkHidden ? (
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled
              title={t("Only members of the channel open the message in Slack.", { context: "agent-chat-link" })}
              data-testid="agent-connection-chat-slack-locked"
            >
              <Lock aria-hidden />
              {t("In Slack", { context: "agent-connection-chat" })}
            </Button>
          ) : null}
        </div>
      </div>

      {peerConversations.length > 0 ? (
        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground" data-testid="agent-connection-chat-peers">
          <span>{t("Also in this thread:", { context: "agent-connection-chat" })}</span>
          {peerConversations.map((peer) => (
            <button
              key={peer.agentConnectionThreadId}
              type="button"
              className="inline-flex items-center gap-1.5 font-semibold text-primary-emphasis hover:underline"
              onClick={() => onOpenConversation(peer.agentConnectionThreadId)}
            >
              <AgentConnectionChatPersonDisc name={peer.authorName} />
              {agentConnectionChatFirstNameOf(peer.authorName) ?? t("Conversation #%id%", { replacements: { id: peer.agentConnectionThreadId } })}
              {peer.state !== "ENDED" ? <span className="font-normal text-muted-foreground">({t("running", { context: "agent-connection-chat-peer" })})</span> : null}
              <span aria-hidden>→</span>
            </button>
          ))}
          <span className="text-xs">{t("Each person has a conversation of their own.", { context: "agent-connection-chat" })}</span>
        </p>
      ) : null}

      <div className="flex flex-wrap items-center gap-3">
        <div className="max-w-full overflow-x-auto">
        <SegmentedControl
          aria-label={t("Show in the transcript", { context: "agent-connection-chat" })}
          value={filter}
          onValueChange={setFilter}
          options={AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTERS.map((value) => ({ value, label: AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTER_LABEL[value], context: "agent-connection-chat-transcript" }))}
        />
        </div>
        <span className="ml-auto flex items-center gap-2">
          <AgentConnectionChatPeople names={people.slice(0, 6)} />
          <span className="text-xs text-muted-foreground">
            {agentConnectionChatReadCountsOf(summary, t)} · {answers === 1 ? t("1 answer", { context: "agent-connection-chat" }) : t("%count% answers", { context: "agent-connection-chat", replacements: { count: answers } })}
            {files > 0 && <> · {files === 1 ? t("1 file", { context: "agent-connection-chat" }) : t("%count% files", { context: "agent-connection-chat", replacements: { count: files } })}</>}
          </span>
        </span>
      </div>

      <div className="flex flex-col gap-4 lg:flex-row lg:items-start">
        <div className="min-w-0 flex-1 rounded-xl border p-3 sm:p-4">
          <ConversationTranscriptScope client={transcriptClient} conversationId={aiConversationId ?? 0} agentSpaceKey={summary.agentSpaceId ?? undefined} frameAttributes={chat.transcriptFrameAttributes}>
          <div className="flex flex-col gap-2.5">
            {filter === "all" && <TranscriptEvent icon={scope === "DIRECT" ? <User /> : <Hash />}>{startLine}</TranscriptEvent>}
            {rows.length === 0 ? <p className="p-2 text-sm text-muted-foreground">{t("Nothing to show with this filter.", { context: "agent-connection-chat" })}</p> : rows}
            {filter === "all" && aiConversationId !== null ? (
              <ReadOnlyTurnActivity
                client={transcriptClient}
                conversationId={aiConversationId}
                runStatus={isRunning ? "running" : "idle"}
                signalVersion={signalCount}
                agentName={agentName}
                startedAt={runningSince}
              />
            ) : null}
            {isRunning ? (
              <p className="flex items-center gap-2 text-xs text-muted-foreground" aria-live="polite" data-testid="agent-connection-chat-live-tail">
                <LiveDot label={t("Live", { context: "agent-connection-chat" })} />
                {t("Live: new messages and steps appear by themselves. The answer of %agentName% stands in Slack once the turn is done.", { context: "agent-connection-chat", replacements: { agentName } })}
              </p>
            ) : null}
            <div ref={newestAnchorRef} aria-hidden />

            {filter === "all" && cooldownEnd !== null && (
              <TranscriptEvent icon={<Clock />} tone="cooldown">
                {t("Cooldown runs: ends at %time% unless %agentName% writes or is mentioned before", { context: "agent-connection-chat", replacements: { time: time(cooldownEnd), agentName } })}
              </TranscriptEvent>
            )}
            {filter === "all" && summary.state === "ENDED" && (
              <TranscriptEvent icon={<Clock />}>{t("Conversation ended %time%", { context: "agent-connection-chat", replacements: { time: moment(summary.endedAt ?? summary.lastAgentActivityAt) } })}</TranscriptEvent>
            )}
          </div>
          </ConversationTranscriptScope>
        </div>
        {roundTrace !== null && selectedTurnNumber !== null ? (
          <aside
            id={traceId}
            className="min-w-0 scroll-mt-4 space-y-3 rounded-xl border bg-muted/20 p-3 sm:p-4 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:w-[30rem] lg:shrink-0 lg:overflow-y-auto xl:w-[34rem]"
            aria-label={t("Follow it", { context: "agent-connection-chat-round" })}
            data-testid="agent-connection-chat-round"
            data-turn-number={selectedTurnNumber}
          >
            <div className="flex flex-wrap items-center gap-2">
              <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                {t("Follow it · round %number% of %total%", { context: "agent-connection-chat-round", replacements: { number: selectedTurnNumber, total: Math.max(roundTotal, selectedTurnNumber) } })}
              </p>
              {buildAgentInspectRoundHref(analysisHref, selectedTurnNumber) !== null ? (
                <Link href={buildAgentInspectRoundHref(analysisHref, selectedTurnNumber) ?? ""} className="ml-auto text-xs font-semibold text-primary-emphasis hover:underline">
                  {t("In the analysis", { context: "agent-connection-chat-round" })}
                </Link>
              ) : null}
            </div>
            {roundTrace}
          </aside>
        ) : (
          selected !== null && <Trace id={traceId} entry={selected} entries={entries} summary={summary} />
        )}
      </div>
      <ReadOnlyViewNote
        ownerName={null}
        isLive={isLive || isRunning}
        newestAnchorRef={newestAnchorRef}
        description={
          isLive || isRunning
            ? t("You are watching live, the conversation is written in Slack.", { context: "agent-connection-chat" })
            : t("The conversation is written in Slack.", { context: "agent-connection-chat" })
        }
      />
    </div>
  );
};

interface TranscriptMessageProps {
  entry: AgentConnectionChatTranscriptEntry;
  entries: readonly AgentConnectionChatTranscriptEntry[];
  /** How the message renders through the agent chat's renderer; null: its plain text and file chips. */
  rendering: AgentConnectionChatMessageRendering | null;
  isSelected: boolean;
  onSelect: () => void;
}

/**
 * One message of the transcript: avatar, name, time, its mark, the body as the agent chat renders it (markdown, widgets
 * read-only, pictures as tiles, the approval card with its stored answer) or its plain text and files; a click on the
 * row (or its trace button) selects its trace.
 */
const TranscriptMessage = ({ entry, entries, rendering, isSelected, onSelect }: TranscriptMessageProps) => {
  const { t } = useTranslate();
  const { texts, chat } = useAgentConnectionsContext();
  const { moment } = useAgentConnectionChatTimeFormat();
  const message: AgentConnectionChatMessage = entry.message;
  const isAgentPost = message.marker === "AGENT_POST";
  const isAgentMessage = isAgentConnectionChatAgentMessage(message);
  const isQuiet = message.marker === "READ_SILENT";
  const files = agentConnectionChatFilesOf(message);
  const agentName = texts.agentName;
  let mark: string | null = null;
  if (isAgentPost) {
    const turn: AgentConnectionChatTurnTrace | null = entry.turn;
    const trigger = turn !== null ? (entries.find((candidate) => candidate.turn === turn && candidate.message.triggersTurn === true) ?? null) : null;
    const models = turn?.aiModelNames ?? [];
    const model = agentConnectionChatModelLabelOf(models[models.length - 1], chat.describeModelName);
    const rightsOf = agentConnectionChatFirstNameOf(trigger?.message.authorName);
    if (rightsOf !== null && model !== null) mark = t("rights of %name% · %model%", { context: "agent-connection-chat", replacements: { name: rightsOf, model } });
    else if (rightsOf !== null) mark = t("rights of %name%", { context: "agent-connection-chat", replacements: { name: rightsOf } });
    else if (model !== null) mark = model;
    if (trigger?.message.marker === "ADDRESSED_UNSURE") mark = `${mark !== null ? `${mark} · ` : ""}${t("answer without being addressed", { context: "agent-connection-chat" })}`;
  } else if (message.marker && message.marker in AGENT_CONNECTION_CHAT_MARKER_LABEL) {
    const viaLabel = AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL[message.decidedBy ?? ""];
    const via = viaLabel !== undefined ? t(viaLabel, { context: "agent-connection-chat-step-answer-via" }) : "";
    mark = t(AGENT_CONNECTION_CHAT_MARKER_LABEL[message.marker as keyof typeof AGENT_CONNECTION_CHAT_MARKER_LABEL], { context: "agent-connection-chat-marker", replacements: { agentName, via } });
  }
  const markTone = isAgentPost ? agentConnectionChatMarkerToneClass(entry.turn !== null ? (entries.find((candidate) => candidate.turn === entry.turn && candidate.message.triggersTurn === true)?.message.marker ?? null) : null) : agentConnectionChatMarkerToneClass(message.marker);
  return (
    <div
      onClick={(event) => {
        // a click inside a widget (open a picture, sort a table) stays the widget's
        if ((event.target as HTMLElement).closest("button, a, [role=button], [data-testid=conversation-transcript-message] [tabindex]") !== null) return;
        onSelect();
      }}
      data-marker={message.marker ?? undefined}
      data-selected={isSelected ? "true" : undefined}
      data-testid="agent-connection-chat-message"
      className={cn(
        "group/message flex w-full cursor-pointer gap-3 rounded-lg p-2 text-left transition-colors hover:bg-muted/50",
        isSelected && "bg-primary/10 ring-1 ring-primary/40 hover:bg-primary/10",
        isQuiet && !isSelected && "opacity-70",
      )}
    >
      {isAgentMessage ? <AgentConnectionChatAgentAvatar /> : <AgentConnectionChatPersonDisc name={message.authorName} size="md" />}
      <div className="flex min-w-0 flex-1 flex-col gap-1">
        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span className="text-sm font-semibold">{isAgentMessage ? agentName : (message.authorName ?? "—")}</span>
          <span className="text-xs text-muted-foreground">{moment(message.postedAt)}</span>
          {mark !== null && <span className={cn("rounded-full px-2 py-0.5 text-[11px] font-medium", isAgentPost ? "bg-muted text-muted-foreground" : markTone)}>{mark}</span>}
          <button
            type="button"
            onClick={onSelect}
            aria-pressed={isSelected}
            className="ml-auto inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
            data-testid="agent-connection-chat-message-trace"
          >
            <ListTree aria-hidden className="size-3.5" />
            <span className={cn(!isSelected && "sm:sr-only sm:group-hover/message:not-sr-only")}>{t("Trace", { context: "agent-connection-chat" })}</span>
          </button>
        </span>
        {rendering !== null ? (
          <ConversationTranscriptMessage role={rendering.role === "ASSISTANT" ? "ASSISTANT" : "PERSON"} text={rendering.text} messageId={rendering.aiConversationMessageId ?? undefined} className="text-sm" />
        ) : message.text != null && message.text !== "" ? (
          <span className="text-sm break-words whitespace-pre-wrap">{message.text}</span>
        ) : message.text === undefined && !isAgentMessage && files.length === 0 ? (
          <span className="text-sm text-muted-foreground italic">{t("The text of a direct message is only shown to its person.", { context: "agent-connection-chat" })}</span>
        ) : null}
        {rendering === null && files.length > 0 && (
          <span className="flex flex-wrap gap-1.5">
            {files.map((file, index) => (
              <FileChip key={file.fileId ?? index} file={file} />
            ))}
          </span>
        )}
      </div>
    </div>
  );
};
