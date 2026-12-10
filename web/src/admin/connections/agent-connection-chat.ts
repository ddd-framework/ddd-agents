import { defineStatusMap } from "@mgamadeus/ddd-admin-ui/logic";
import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { parseDddDateTime } from "@mgamadeus/ddd-web/contract";
import { CircleCheck, CircleDot, Infinity as InfinityIcon } from "lucide-react";
import { wireElementsOf } from "../wire/admin-wire";
import type {
  AgentConnectionAddress,
  AgentConnectionChatConversationSummary,
  AgentConnectionChatMarker,
  AgentConnectionChatMessage,
  AgentConnectionChatScope,
  AgentConnectionChatState,
  AgentConnectionChatTurnTrace,
} from "./agent-connections-types";

/** The translation context of the chat conversation screens. */
export const AGENT_CONNECTION_CHAT_CONTEXT = "agent-connection-chat";

export const AGENT_CONNECTION_CHAT_SCOPES: readonly AgentConnectionChatScope[] = ["CHANNEL", "THREAD", "DIRECT"];

export const AGENT_CONNECTION_CHAT_STATES: readonly AgentConnectionChatState[] = ["RUNNING", "ENDED", "LASTING"];

/** The kind of a conversation in words. */
export const AGENT_CONNECTION_CHAT_SCOPE_LABEL: Readonly<Record<AgentConnectionChatScope, string>> = {
  CHANNEL: m("Channel", { context: "agent-connection-chat" }),
  THREAD: m("Thread", { context: "agent-connection-chat" }),
  DIRECT: m("Direct message", { context: "agent-connection-chat" }),
};

/** The kind of a conversation in the head of its page ("Channel conversation"). */
export const AGENT_CONNECTION_CHAT_SCOPE_HEAD_LABEL: Readonly<Record<AgentConnectionChatScope, string>> = {
  CHANNEL: m("Channel conversation", { context: "agent-connection-chat" }),
  THREAD: m("Thread conversation", { context: "agent-connection-chat" }),
  DIRECT: m("Direct message", { context: "agent-connection-chat" }),
};

/** The state of a conversation: runs, ended, lasting (an ALWAYS channel). */
export const AGENT_CONNECTION_CHAT_STATE = defineStatusMap<string>(
  {
    RUNNING: { label: m("running", { context: "agent-connection-chat-state" }), tone: "success", icon: CircleDot },
    ENDED: { label: m("ended", { context: "agent-connection-chat-state" }), tone: "neutral", icon: CircleCheck },
    LASTING: { label: m("lasting", { context: "agent-connection-chat-state" }), tone: "brand", icon: InfinityIcon },
  },
  { context: "agent-connection-chat-state" },
);

/** How a chat message was handled, as its mark in the transcript (`%agentName%`: the agent's name). */
export const AGENT_CONNECTION_CHAT_MARKER_LABEL: Readonly<Record<Exclude<AgentConnectionChatMarker, "AGENT_POST">, string>> = {
  MENTION: m("@ mention", { context: "agent-connection-chat-marker" }),
  ADDRESSED_SURE: m("meant for %agentName% · sure", { context: "agent-connection-chat-marker" }),
  ADDRESSED_UNSURE: m("taken as meant for %agentName% · unsure", { context: "agent-connection-chat-marker" }),
  READ_SILENT: m("read along · silent", { context: "agent-connection-chat-marker" }),
  FILE_TAKEN: m("file taken", { context: "agent-connection-chat-marker" }),
  CORRECTION: m("correction", { context: "agent-connection-chat-marker" }),
  STEP_CARD: m("approval card", { context: "agent-connection-chat-marker" }),
  STEP_APPROVED: m("approved in Slack (%via%)", { context: "agent-connection-chat-marker" }),
  STEP_CANCELLED: m("cancelled in Slack (%via%)", { context: "agent-connection-chat-marker" }),
};

/** How an approval was given in the chat, in the mark of its message ("approved in Slack (text)"). */
export const AGENT_CONNECTION_CHAT_STEP_ANSWER_VIA_LABEL: Readonly<Record<string, string>> = {
  BUTTON: m("button", { context: "agent-connection-chat-step-answer-via" }),
  TEXT: m("text", { context: "agent-connection-chat-step-answer-via" }),
};

/** Whether the agent wrote the message: its answer, or the approval card of a step. */
export const isAgentConnectionChatAgentMessage = (message: Pick<AgentConnectionChatMessage, "marker">): boolean => message.marker === "AGENT_POST" || message.marker === "STEP_CARD";

/** What started a turn, in the trace ("Triggered by"). */
export const AGENT_CONNECTION_CHAT_TRIGGER_LABEL: Readonly<Record<string, string>> = {
  MENTION: m("@%agentName% mention", { context: "agent-connection-chat-trigger" }),
  ADDRESSED_SURE: m("Meant for %agentName% (sure)", { context: "agent-connection-chat-trigger" }),
  ADDRESSED_UNSURE: m("Taken as meant for %agentName% (unsure)", { context: "agent-connection-chat-trigger" }),
  CORRECTION: m("“Not for you”", { context: "agent-connection-chat-trigger" }),
  APPLICATION: m("A message in the admin", { context: "agent-connection-chat-trigger" }),
};

/** Who decided ("Decision by"). */
export const AGENT_CONNECTION_CHAT_DECIDED_BY_LABEL: Readonly<Record<string, string>> = {
  MENTION: m("the mention", { context: "agent-connection-chat-decided-by" }),
  CLASSIFIER: m("the check whether it is meant for %agentName%", { context: "agent-connection-chat-decided-by" }),
  FALLBACK: m("the fallback rule (the check did not answer)", { context: "agent-connection-chat-decided-by" }),
  SETTINGS: m("the channel's settings", { context: "agent-connection-chat-decided-by" }),
  STAND_DOWN: m("the request to keep out", { context: "agent-connection-chat-decided-by" }),
  BUTTON: m("a button of the approval card", { context: "agent-connection-chat-decided-by" }),
  TEXT: m("a plain yes or no of the owner", { context: "agent-connection-chat-decided-by" }),
};

/** The tone class of a marker chip in the transcript. */
export const agentConnectionChatMarkerToneClass = (marker: string | null | undefined): string => {
  switch (marker) {
    case "MENTION":
    case "ADDRESSED_SURE":
      return "bg-primary/10 text-primary-emphasis";
    case "ADDRESSED_UNSURE":
      return "bg-warning/15 text-warning";
    case "CORRECTION":
      return "bg-destructive/10 text-destructive";
    case "FILE_TAKEN":
      return "bg-info/10 text-info";
    case "STEP_APPROVED":
      return "bg-success/10 text-success";
    case "STEP_CANCELLED":
      return "bg-destructive/10 text-destructive";
    default:
      return "bg-muted text-muted-foreground";
  }
};

export const isAgentConnectionChatScope = (value: unknown): value is AgentConnectionChatScope => typeof value === "string" && (AGENT_CONNECTION_CHAT_SCOPES as readonly string[]).includes(value);

export const isAgentConnectionChatState = (value: unknown): value is AgentConnectionChatState => typeof value === "string" && (AGENT_CONNECTION_CHAT_STATES as readonly string[]).includes(value);

/** The scope of a conversation; an unknown value reads as a channel conversation. */
export const agentConnectionChatScopeOf = (summary: Pick<AgentConnectionChatConversationSummary, "scope">): AgentConnectionChatScope =>
  isAgentConnectionChatScope(summary.scope) ? summary.scope : "CHANNEL";

/** A stored model name in words when the host gives none: the provider prefix dropped, underscores as spaces (`OPENAI.GPT6_LUNA` → "GPT6 LUNA"). */
export const agentConnectionChatModelLabelOf = (modelName: string | null | undefined, describeModelName?: (modelName: string) => string | null): string | null => {
  if (!modelName) return null;
  const described = describeModelName?.(modelName);
  if (described) return described;
  const dotPosition = modelName.indexOf(".");
  const label = (dotPosition !== -1 && dotPosition < modelName.length - 1 ? modelName.slice(dotPosition + 1) : modelName).replace(/_/g, " ").trim();
  return label === "" ? null : label;
};

/** Up to two initials of a name ("Jana Kraus" → "JK", "marius" → "MA"); "?" without a name. */
export const agentConnectionChatInitialsOf = (name: string | null | undefined): string => {
  const words = (name ?? "").trim().split(/\s+/).filter((word) => word !== "");
  if (words.length === 0) return "?";
  if (words.length === 1) return words[0].slice(0, 2).toLocaleUpperCase();
  return `${words[0][0]}${words[words.length - 1][0]}`.toLocaleUpperCase();
};

/** The first name of a person ("Jana Kraus" → "Jana"); the whole name of one word; null without a name. */
export const agentConnectionChatFirstNameOf = (name: string | null | undefined): string | null => {
  const first = (name ?? "").trim().split(/\s+/)[0] ?? "";
  return first === "" ? null : first;
};

/** A backend time (offsetless UTC) as a date; null for none or a value that does not parse. */
export const agentConnectionChatDateOf = (value: string | null | undefined): Date | null => parseDddDateTime(value ?? null);

/** When a WATCH conversation ends without a new mention: the agent's last activity plus the cooldown; null otherwise. */
export const agentConnectionChatCooldownEndOf = (summary: Pick<AgentConnectionChatConversationSummary, "state" | "scope" | "lastAgentActivityAt" | "openedAt">, address: AgentConnectionAddress | null, cooldownMinutes: number): Date | null => {
  if (summary.state !== "RUNNING" || summary.scope !== "CHANNEL") return null;
  if (address !== null && address.behaviour === "ALWAYS") return null;
  const lastActivity = agentConnectionChatDateOf(summary.lastAgentActivityAt ?? summary.openedAt);
  return lastActivity === null ? null : new Date(lastActivity.getTime() + cooldownMinutes * 60_000);
};

/** The last moment of a conversation: its end, else its newest message or post. */
export const agentConnectionChatLastMomentOf = (summary: Pick<AgentConnectionChatConversationSummary, "endedAt" | "lastInboundAt" | "lastAgentActivityAt" | "openedAt">): Date | null => {
  const candidates = [summary.lastInboundAt, summary.lastAgentActivityAt, summary.openedAt].map(agentConnectionChatDateOf).filter((date): date is Date => date !== null);
  if (candidates.length === 0) return agentConnectionChatDateOf(summary.endedAt);
  return new Date(Math.max(...candidates.map((date) => date.getTime())));
};

/** Conversations sorted for a list: newest activity first; a thread follows its channel's conversation of the same time. */
export const sortAgentConnectionChatConversations = (summaries: readonly AgentConnectionChatConversationSummary[]): AgentConnectionChatConversationSummary[] =>
  [...summaries].sort((left, right) => (agentConnectionChatLastMomentOf(right)?.getTime() ?? 0) - (agentConnectionChatLastMomentOf(left)?.getTime() ?? 0));

/** The filters of the conversation list the browser applies itself (the search over title, channel and person). */
export const filterAgentConnectionChatConversations = (summaries: readonly AgentConnectionChatConversationSummary[], searchTerm: string): AgentConnectionChatConversationSummary[] => {
  const needle = searchTerm.trim().toLocaleLowerCase();
  if (needle === "") return [...summaries];
  return summaries.filter((summary) => [summary.title, summary.channelLabel, summary.channelId, summary.authorName].some((value) => (value ?? "").toLocaleLowerCase().includes(needle)));
};

/** A choice of a filter built from the loaded conversations (people, models), by label. */
export interface AgentConnectionChatFilterChoice {
  value: string;
  label: string;
}

/** The people and models of the loaded conversations, for the filters; each once, by label. */
export const agentConnectionChatFilterChoicesOf = (
  summaries: readonly AgentConnectionChatConversationSummary[],
  describeModelName?: (modelName: string) => string | null,
): { people: AgentConnectionChatFilterChoice[]; models: AgentConnectionChatFilterChoice[] } => {
  const people = new Map<string, string>();
  const models = new Map<string, string>();
  for (const summary of summaries) {
    if (summary.accountId != null && !people.has(String(summary.accountId))) people.set(String(summary.accountId), summary.authorName ?? `#${summary.accountId}`);
    if (summary.aiModelName && !models.has(summary.aiModelName)) models.set(summary.aiModelName, agentConnectionChatModelLabelOf(summary.aiModelName, describeModelName) ?? summary.aiModelName);
  }
  const byLabel = (left: AgentConnectionChatFilterChoice, right: AgentConnectionChatFilterChoice) => left.label.localeCompare(right.label);
  return {
    people: [...people].map(([value, label]) => ({ value, label })).sort(byLabel),
    models: [...models].map(([value, label]) => ({ value, label })).sort(byLabel),
  };
};

/** The time ranges of the list's filter, in days back from now; `all` = no range. */
export const AGENT_CONNECTION_CHAT_RANGES = ["1", "7", "30", "all"] as const;
export type AgentConnectionChatRange = (typeof AGENT_CONNECTION_CHAT_RANGES)[number];

export const AGENT_CONNECTION_CHAT_RANGE_LABEL: Readonly<Record<AgentConnectionChatRange, string>> = {
  "1": m("Today", { context: "agent-connection-chat-range" }),
  "7": m("7 days", { context: "agent-connection-chat-range" }),
  "30": m("30 days", { context: "agent-connection-chat-range" }),
  all: m("All time", { context: "agent-connection-chat-range" }),
};

export const isAgentConnectionChatRange = (value: unknown): value is AgentConnectionChatRange => typeof value === "string" && (AGENT_CONNECTION_CHAT_RANGES as readonly string[]).includes(value);

/** The `from` of a range as the server reads it (ISO 8601): midnight of today for "Today", else n days back; null for all. */
export const agentConnectionChatRangeFromOf = (range: AgentConnectionChatRange, now: Date = new Date()): string | null => {
  if (range === "all") return null;
  const from = new Date(now);
  if (range === "1") from.setHours(0, 0, 0, 0);
  else from.setTime(now.getTime() - Number(range) * 86_400_000);
  return from.toISOString();
};

/** Whether a time lies on the same calendar day as `now` (the viewer's zone). */
export const isAgentConnectionChatToday = (date: Date | null, now: Date = new Date()): boolean =>
  date !== null && date.getFullYear() === now.getFullYear() && date.getMonth() === now.getMonth() && date.getDate() === now.getDate();

/** Per channel: how many conversations, how many run, how many threads (for the channel table). */
export interface AgentConnectionChatChannelCounts {
  total: number;
  running: number;
  threads: number;
}

export const agentConnectionChatCountsByChannel = (summaries: readonly AgentConnectionChatConversationSummary[]): Map<string, AgentConnectionChatChannelCounts> => {
  const counts = new Map<string, AgentConnectionChatChannelCounts>();
  for (const summary of summaries) {
    if (summary.scope === "DIRECT") continue;
    const entry = counts.get(summary.channelId) ?? { total: 0, running: 0, threads: 0 };
    if (summary.scope === "THREAD") entry.threads++;
    else entry.total++;
    if (summary.state !== "ENDED") entry.running++;
    counts.set(summary.channelId, entry);
  }
  return counts;
};

/** One segment of a channel's day timeline: a conversation that ran, one that runs, the cooldown after it. */
export interface AgentConnectionChatTimelineSegment {
  kind: "done" | "running" | "cooldown";
  start: Date;
  end: Date;
  summary: AgentConnectionChatConversationSummary;
}

/** The window and segments of a channel's timeline today: its own conversations (not the threads). */
export interface AgentConnectionChatTimeline {
  start: Date;
  end: Date;
  segments: AgentConnectionChatTimelineSegment[];
}

/**
 * The timeline of a channel's conversations of today: done ones from their start to their end (or last activity), the
 * running one up to now and its cooldown up to the end it will have without a new mention. The window spans whole hours
 * from the first start to the last end, at least four hours; null without a conversation today.
 */
export const buildAgentConnectionChatTimeline = (
  summaries: readonly AgentConnectionChatConversationSummary[],
  cooldownEndOf: (summary: AgentConnectionChatConversationSummary) => Date | null,
  now: Date = new Date(),
): AgentConnectionChatTimeline | null => {
  const segments: AgentConnectionChatTimelineSegment[] = [];
  for (const summary of summaries) {
    if (summary.scope !== "CHANNEL") continue;
    const opened = agentConnectionChatDateOf(summary.openedAt);
    const lastMoment = agentConnectionChatLastMomentOf(summary);
    const isRunning = summary.state !== "ENDED";
    if (opened === null || (!isAgentConnectionChatToday(lastMoment, now) && !isRunning)) continue;
    const start = isAgentConnectionChatToday(opened, now) ? opened : new Date(new Date(now).setHours(0, 0, 0, 0));
    if (!isRunning) {
      segments.push({ kind: "done", start, end: lastMoment ?? start, summary });
      continue;
    }
    segments.push({ kind: "running", start, end: now, summary });
    const cooldownEnd = cooldownEndOf(summary);
    if (cooldownEnd !== null && cooldownEnd.getTime() > now.getTime()) segments.push({ kind: "cooldown", start: now, end: cooldownEnd, summary });
  }
  if (segments.length === 0) return null;
  const startHour = new Date(Math.min(...segments.map((segment) => segment.start.getTime())));
  startHour.setMinutes(0, 0, 0);
  const endHour = new Date(Math.max(now.getTime(), ...segments.map((segment) => segment.end.getTime())));
  if (endHour.getMinutes() !== 0 || endHour.getSeconds() !== 0) endHour.setHours(endHour.getHours() + 1, 0, 0, 0);
  if (endHour.getTime() - startHour.getTime() < 4 * 3_600_000) startHour.setTime(endHour.getTime() - 4 * 3_600_000);
  return { start: startHour, end: endHour, segments: segments.sort((left, right) => left.start.getTime() - right.start.getTime()) };
};

/** The transcript filters of one conversation. */
export const AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTERS = ["all", "answers", "silent", "files", "corrections"] as const;
export type AgentConnectionChatTranscriptFilter = (typeof AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTERS)[number];

export const AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTER_LABEL: Readonly<Record<AgentConnectionChatTranscriptFilter, string>> = {
  all: m("Everything", { context: "agent-connection-chat-transcript" }),
  answers: m("Answers only", { context: "agent-connection-chat-transcript" }),
  silent: m("Read silently", { context: "agent-connection-chat-transcript" }),
  files: m("Files", { context: "agent-connection-chat-transcript" }),
  corrections: m("Corrections", { context: "agent-connection-chat-transcript" }),
};

/** The files of a message. */
export const agentConnectionChatFilesOf = (message: Pick<AgentConnectionChatMessage, "files">) => wireElementsOf(message.files);

/** Whether a message shows under a transcript filter ("Answers only" = the agent's posts and the messages it answered). */
export const isAgentConnectionChatMessageShown = (message: AgentConnectionChatMessage, filter: AgentConnectionChatTranscriptFilter): boolean => {
  switch (filter) {
    case "answers":
      return message.marker === "AGENT_POST" || message.triggersTurn === true;
    case "silent":
      return message.marker === "READ_SILENT" || message.marker === "FILE_TAKEN";
    case "files":
      return message.marker === "FILE_TAKEN" || agentConnectionChatFilesOf(message).length > 0;
    case "corrections":
      return message.marker === "CORRECTION";
    default:
      return true;
  }
};

/** A message of the transcript with the turn it belongs to (the one it started, or the one its post answered). */
export interface AgentConnectionChatTranscriptEntry {
  message: AgentConnectionChatMessage;
  /** The position in the conversation's messages (a stable key). */
  position: number;
  turn: AgentConnectionChatTurnTrace | null;
  /** The model of the turn differs from the model of the turn before it: the model was switched there. */
  modelSwitch: { from: string; to: string } | null;
}

/**
 * The transcript: every message with its turn. A message that started a turn names it by its row
 * (`conversationMessageIndex` = the turn's `ownerMessageIndex`); a post of the agent and a silent message belong to the
 * newest turn started before them. A turn whose first model differs from the previous turn's last one marks a switch.
 */
export const buildAgentConnectionChatTranscript = (messages: readonly AgentConnectionChatMessage[], turns: readonly AgentConnectionChatTurnTrace[]): AgentConnectionChatTranscriptEntry[] => {
  const turnsByOwnerIndex = new Map(turns.map((turn) => [turn.ownerMessageIndex, turn]));
  const entries: AgentConnectionChatTranscriptEntry[] = [];
  let currentTurn: AgentConnectionChatTurnTrace | null = null;
  let previousModel: string | null = null;
  const seenTurns = new Set<number>();
  messages.forEach((message, position) => {
    let modelSwitch: AgentConnectionChatTranscriptEntry["modelSwitch"] = null;
    const ownTurn = message.triggersTurn === true && message.conversationMessageIndex != null ? (turnsByOwnerIndex.get(message.conversationMessageIndex) ?? null) : null;
    if (ownTurn !== null) {
      currentTurn = ownTurn;
      if (!seenTurns.has(ownTurn.ownerMessageIndex)) {
        seenTurns.add(ownTurn.ownerMessageIndex);
        const models = ownTurn.aiModelNames ?? [];
        const firstModel = models[0] ?? null;
        if (previousModel !== null && firstModel !== null && firstModel !== previousModel) modelSwitch = { from: previousModel, to: firstModel };
        else if (models.length > 1 && models[0] !== models[models.length - 1]) modelSwitch = { from: models[0], to: models[models.length - 1] };
        previousModel = models[models.length - 1] ?? previousModel;
      }
    }
    entries.push({ message, position, turn: ownTurn ?? (message.marker === "AGENT_POST" ? currentTurn : null), modelSwitch });
  });
  return entries;
};

/** The silent messages after a turn's start and before the next turn: what the agent read without answering. */
export const agentConnectionChatSilentReadsOf = (entries: readonly AgentConnectionChatTranscriptEntry[], turn: AgentConnectionChatTurnTrace): AgentConnectionChatMessage[] => {
  const start = entries.findIndex((entry) => entry.turn === turn && entry.message.triggersTurn === true);
  if (start === -1) return [];
  const silent: AgentConnectionChatMessage[] = [];
  for (const entry of entries.slice(start + 1)) {
    if (entry.message.triggersTurn === true) break;
    if (entry.message.marker === "READ_SILENT" || entry.message.marker === "FILE_TAKEN") silent.push(entry.message);
  }
  return silent;
};

/** The tools of a turn with how often each ran, in the order of their first call. */
export const agentConnectionChatToolCountsOf = (turn: Pick<AgentConnectionChatTurnTrace, "toolNames">): { name: string; count: number }[] => {
  const counts = new Map<string, number>();
  for (const name of turn.toolNames ?? []) counts.set(name, (counts.get(name) ?? 0) + 1);
  return [...counts].map(([name, count]) => ({ name, count }));
};

/**
 * A Slack link that opens a channel in its workspace (`https://<workspace>.slack.com/archives/<channel>`); null without a
 * known workspace (never `app_redirect`: it opens the workspace the browser used last).
 */
export const agentConnectionSlackChannelHref = (workspaceUrl: string | null | undefined, channelId: string): string | null => {
  if (typeof workspaceUrl !== "string" || !/^[A-Za-z0-9]{1,64}$/.test(channelId)) return null;
  const match = /^https:\/\/([a-z0-9][a-z0-9-]*(?:\.enterprise)?\.slack\.com)\/?$/i.exec(workspaceUrl.trim());
  return match === null ? null : `https://${match[1].toLowerCase()}/archives/${channelId}`;
};

/** A link of the chat is followed only when it is an https address. */
export const safeAgentConnectionChatHref = (href: string | null | undefined): string | null => {
  if (!href) return null;
  try {
    return new URL(href).protocol === "https:" ? href : null;
  } catch {
    return null;
  }
};
