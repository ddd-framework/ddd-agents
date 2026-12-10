import { useFormatLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { Button, cn, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { Bot, ChartNoAxesGantt, ChevronRight, ExternalLink, Hash, Lock, Reply, User } from "lucide-react";
import { type ReactNode, useCallback } from "react";
import {
  AGENT_CONNECTION_CHAT_SCOPE_LABEL,
  AGENT_CONNECTION_CHAT_STATE,
  agentConnectionChatDateOf,
  agentConnectionChatInitialsOf,
  agentConnectionChatModelLabelOf,
  agentConnectionChatScopeOf,
  agentConnectionSlackChannelHref,
  isAgentConnectionChatToday,
} from "./agent-connection-chat";
import { agentConnectionSlackChannelLabel } from "./agent-connection-slack";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionChatConversationSummary, AgentConnectionChatScope } from "./agent-connections-types";

/** Formats backend times for the chat screens: a time today, "yesterday, 14:02", a weekday this week, else a date. */
export const useAgentConnectionChatTimeFormat = () => {
  const { t } = useTranslate();
  const locale = useFormatLocale() ?? undefined;
  const time = useCallback((date: Date) => new Intl.DateTimeFormat(locale, { hour: "2-digit", minute: "2-digit" }).format(date), [locale]);
  const moment = useCallback(
    (value: string | Date | null | undefined, now: Date = new Date()): string => {
      const date = value instanceof Date ? value : agentConnectionChatDateOf(value);
      if (date === null) return "—";
      if (isAgentConnectionChatToday(date, now)) return time(date);
      const yesterday = new Date(now);
      yesterday.setDate(now.getDate() - 1);
      if (isAgentConnectionChatToday(date, yesterday)) return t("yesterday, %time%", { context: "agent-connection-chat", replacements: { time: time(date) } });
      if (now.getTime() - date.getTime() < 6 * 86_400_000) return new Intl.DateTimeFormat(locale, { weekday: "short", hour: "2-digit", minute: "2-digit" }).format(date);
      return new Intl.DateTimeFormat(locale, { day: "2-digit", month: "2-digit", year: date.getFullYear() === now.getFullYear() ? undefined : "numeric" }).format(date);
    },
    [locale, t, time],
  );
  const money = useCallback((amountInUSD: number | null | undefined) => new Intl.NumberFormat(locale, { style: "currency", currency: "USD", maximumFractionDigits: 2 }).format(amountInUSD ?? 0), [locale]);
  const duration = useCallback(
    (seconds: number | null | undefined): string => {
      if (seconds == null) return "—";
      if (seconds < 60) return t("%seconds% s", { context: "agent-connection-chat-duration", replacements: { seconds } });
      const minutes = Math.floor(seconds / 60);
      return t("%minutes% min %seconds% s", { context: "agent-connection-chat-duration", replacements: { minutes, seconds: seconds % 60 } });
    },
    [t],
  );
  return { time, moment, money, duration };
};

/** A channel as a chip: `#name` with the hash, a lock for a private one. */
export const AgentConnectionChatChannelChip = ({ label, channelId, isPrivate = false, className }: { label?: string | null; channelId: string; isPrivate?: boolean; className?: string }) => {
  const name = agentConnectionSlackChannelLabel(label ?? channelId).replace(/^#/, "");
  const Icon = isPrivate ? Lock : Hash;
  return (
    <span className={cn("inline-flex min-w-0 items-center gap-1 font-medium", className)}>
      <Icon aria-hidden className="size-3.5 shrink-0 text-muted-foreground" />
      <span className="truncate">{name}</span>
    </span>
  );
};

const SCOPE_ICON: Readonly<Record<AgentConnectionChatScope, typeof Hash>> = { CHANNEL: Hash, THREAD: Reply, DIRECT: User };

/** The kind of a conversation as a quiet badge: channel, thread, direct message. */
export const AgentConnectionChatScopeBadge = ({ scope }: { scope: AgentConnectionChatScope }) => {
  const { t } = useTranslate();
  const Icon = SCOPE_ICON[scope];
  return (
    <span className="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium whitespace-nowrap text-muted-foreground">
      <Icon aria-hidden className="size-3" />
      {t(AGENT_CONNECTION_CHAT_SCOPE_LABEL[scope], { context: "agent-connection-chat" })}
    </span>
  );
};

/** A person as a round disc with initials; the name as its tooltip and accessible name. */
export const AgentConnectionChatPersonDisc = ({ name, size = "sm" }: { name: string | null | undefined; size?: "sm" | "md" }) => (
  <span
    role="img"
    aria-label={name ?? "?"}
    title={name ?? undefined}
    className={cn("inline-flex shrink-0 items-center justify-center rounded-full bg-primary/15 font-semibold text-primary-emphasis ring-2 ring-background", size === "md" ? "size-8 text-xs" : "size-6 text-[10px]")}
  >
    {agentConnectionChatInitialsOf(name)}
  </span>
);

/** Several people as overlapping discs. */
export const AgentConnectionChatPeople = ({ names }: { names: readonly string[] }) => (
  <span className="inline-flex -space-x-1.5">
    {names.map((name) => (
      <AgentConnectionChatPersonDisc key={name} name={name} />
    ))}
  </span>
);

/** The agent's avatar in a transcript: the bot mark in the brand tint. */
export const AgentConnectionChatAgentAvatar = ({ size = "md" }: { size?: "md" | "lg" }) => (
  <span aria-hidden className={cn("inline-flex shrink-0 items-center justify-center rounded-full bg-primary/20 text-primary-emphasis", size === "lg" ? "size-10" : "size-8")}>
    <Bot className={size === "lg" ? "size-5" : "size-4"} />
  </span>
);

/** Where a conversation runs: the channel, the thread under it (its opening text), or "Direct message". */
export const AgentConnectionChatWhere = ({ summary, showChannel = true }: { summary: AgentConnectionChatConversationSummary; showChannel?: boolean }) => {
  const { t } = useTranslate();
  const scope = agentConnectionChatScopeOf(summary);
  if (scope === "DIRECT") {
    return (
      <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
        <User aria-hidden className="size-3.5" />
        {t("Direct message", { context: "agent-connection-chat" })}
      </span>
    );
  }
  return (
    <span className="flex min-w-0 flex-col gap-0.5 text-xs">
      {showChannel && <AgentConnectionChatChannelChip label={summary.channelLabel} channelId={summary.channelId} className="text-foreground" />}
      {scope === "THREAD" && <span className="text-muted-foreground">↳ {t("in a thread", { context: "agent-connection-chat" })}</span>}
    </span>
  );
};

/** The state of a conversation as a badge with one quiet line under it (when it ends, that the thread lives, …). */
export const AgentConnectionChatStateCell = ({ summary, note }: { summary: AgentConnectionChatConversationSummary; note?: ReactNode }) => (
  <span className="flex flex-col items-start gap-1">
    <StatusBadge value={summary.state} map={AGENT_CONNECTION_CHAT_STATE} />
    {note !== undefined && note !== null && <span className="text-[11.5px] text-muted-foreground">{note}</span>}
  </span>
);

/** The numbers of a conversation in one line: read, answers, files. */
/**
 * "3 read · 2 rounds · 1 read along": the messages read are the rounds people started plus those read along, so the
 * numbers add up (an older row without the split: its stored count of read messages).
 */
export const agentConnectionChatReadCountsOf = (
  summary: Pick<AgentConnectionChatConversationSummary, "messagesRead" | "roundCount" | "readAlongCount">,
  t: (key: string, options?: { context?: string; count?: number; replacements?: Record<string, string | number> }) => string,
): string => {
  const roundCount = summary.roundCount ?? 0;
  const readAlongCount = summary.readAlongCount ?? 0;
  if (roundCount + readAlongCount === 0) return t("%count% read", { context: "agent-connection-chat", replacements: { count: summary.messagesRead ?? 0 } });
  return [
    t("%count% read", { context: "agent-connection-chat", replacements: { count: roundCount + readAlongCount } }),
    t("{count, plural, one {# round} other {# rounds}}", { context: "agent-connection-chat-counts", count: roundCount }),
    t("%count% read along", { context: "agent-connection-chat-counts", replacements: { count: readAlongCount } }),
  ].join(" · ");
};

export const AgentConnectionChatCounts = ({ summary }: { summary: AgentConnectionChatConversationSummary }) => {
  const { t } = useTranslate();
  const files = summary.filesTaken ?? 0;
  return (
    <span className="text-sm text-muted-foreground">
      {agentConnectionChatReadCountsOf(summary, t)} ·{" "}
      <span className="font-semibold text-foreground">{(summary.answersPosted ?? 0) === 1 ? t("1 answer", { context: "agent-connection-chat" }) : t("%count% answers", { context: "agent-connection-chat", replacements: { count: summary.answersPosted ?? 0 } })}</span>
      {files > 0 && <> · {files === 1 ? t("1 file", { context: "agent-connection-chat" }) : t("%count% files", { context: "agent-connection-chat", replacements: { count: files } })}</>}
    </span>
  );
};

export interface AgentConnectionChatConversationsTableProps {
  conversations: readonly AgentConnectionChatConversationSummary[];
  /** False in the view of one channel: the channel is the page's. */
  showChannel?: boolean;
  /** The quiet line under a state badge. */
  stateNoteOf: (summary: AgentConnectionChatConversationSummary) => ReactNode;
  onOpenConversation: (summary: AgentConnectionChatConversationSummary) => void;
  /** A model's name in words. */
  describeModelName?: (modelName: string) => string | null;
  /** The address of the Slack workspace (from the list's read): "Open in Slack" opens the channel there; null: no such link. */
  workspaceUrl?: string | null;
  "aria-label": string;
}

/**
 * The conversations as a table: what it is about and where it runs (a thread indented under its channel), the kind, the
 * person, the numbers, the state with its line, the model, the last activity, and "Open in Slack" / "Open
 * conversation". A row opens its conversation.
 */
export const AgentConnectionChatConversationsTable = ({ conversations, showChannel = true, stateNoteOf, onOpenConversation, describeModelName, workspaceUrl = null, "aria-label": ariaLabel }: AgentConnectionChatConversationsTableProps) => {
  const { t } = useTranslate();
  const { texts, chat } = useAgentConnectionsContext();
  const Link = useLinkComponent();
  const { moment } = useAgentConnectionChatTimeFormat();
  const titleOf = (summary: AgentConnectionChatConversationSummary, scope: AgentConnectionChatScope) =>
    summary.title ?? (scope === "DIRECT" ? t("Direct message", { context: "agent-connection-chat" }) : t("Conversation with %agentName%", { context: "agent-connection-chat", replacements: { agentName: texts.agentName } }));
  return (
    <>
    {/* below md one card per conversation: the table would only show its first column */}
    <ul className="divide-y rounded-xl border md:hidden" aria-label={ariaLabel} data-testid="agent-connection-chat-conversation-cards">
      {conversations.map((summary) => {
        const scope = agentConnectionChatScopeOf(summary);
        return (
          <li key={summary.agentConnectionThreadId} data-row-key={summary.agentConnectionThreadId} className={cn(scope === "THREAD" && "border-l-2 border-l-primary/40")}>
            <button type="button" className="flex w-full flex-col gap-2 p-3 text-left outline-none hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring" onClick={() => onOpenConversation(summary)}>
              <span className="flex items-start gap-2">
                <span className="line-clamp-2 min-w-0 flex-1 text-sm font-semibold break-words">{titleOf(summary, scope)}</span>
                <AgentConnectionChatScopeBadge scope={scope} />
              </span>
              <AgentConnectionChatWhere summary={summary} showChannel={showChannel} />
              <AgentConnectionChatStateCell summary={summary} note={stateNoteOf(summary)} />
              <span className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                <AgentConnectionChatCounts summary={summary} />
                <span>·</span>
                <span>{agentConnectionChatModelLabelOf(summary.aiModelName, describeModelName) ?? "—"}</span>
                <span>·</span>
                <span>{moment(summary.lastInboundAt ?? summary.lastAgentActivityAt ?? summary.openedAt)}</span>
              </span>
            </button>
          </li>
        );
      })}
    </ul>
    <div className="hidden overflow-x-auto rounded-xl border md:block" data-testid="agent-connection-chat-conversations">
      <Table aria-label={ariaLabel}>
        <TableHeader>
          <TableRow>
            <TableHead>{t("Conversation", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("Kind", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("People", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("Messages", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("Status", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("Model", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>{t("Last", { context: "agent-connection-chat" })}</TableHead>
            <TableHead>
              <span className="sr-only">{t("Actions")}</span>
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {conversations.map((summary) => {
            const scope = agentConnectionChatScopeOf(summary);
            const title = titleOf(summary, scope);
            return (
              <TableRow
                key={summary.agentConnectionThreadId}
                data-row-key={summary.agentConnectionThreadId}
                className="cursor-pointer"
                onClick={() => onOpenConversation(summary)}
              >
                <TableCell className={cn("max-w-[24rem] min-w-[15rem] whitespace-normal", scope === "THREAD" && "border-l-2 border-l-primary/40 pl-6")}>
                  <span className="flex flex-col gap-1">
                    <span className="line-clamp-2 text-sm font-semibold break-words">{title}</span>
                    <AgentConnectionChatWhere summary={summary} showChannel={showChannel} />
                  </span>
                </TableCell>
                <TableCell>
                  <AgentConnectionChatScopeBadge scope={scope} />
                </TableCell>
                <TableCell>{summary.authorName ? <AgentConnectionChatPeople names={[summary.authorName]} /> : <span className="text-muted-foreground">—</span>}</TableCell>
                <TableCell className="whitespace-nowrap">
                  <AgentConnectionChatCounts summary={summary} />
                </TableCell>
                <TableCell className="max-w-[12rem] min-w-[8rem] whitespace-normal">
                  <AgentConnectionChatStateCell summary={summary} note={stateNoteOf(summary)} />
                </TableCell>
                <TableCell className="text-sm whitespace-nowrap text-muted-foreground">{agentConnectionChatModelLabelOf(summary.aiModelName, describeModelName) ?? "—"}</TableCell>
                <TableCell className="text-sm whitespace-nowrap text-muted-foreground">{moment(summary.lastInboundAt ?? summary.lastAgentActivityAt ?? summary.openedAt)}</TableCell>
                <TableCell className="text-right whitespace-nowrap">
                  <span className="inline-flex gap-1">
                    {(() => {
                      const analysisHref = summary.aiConversationId ? (chat.buildConversationHref?.(summary.aiConversationId) ?? null) : null;
                      return analysisHref !== null ? (
                        <span className="inline-flex" onClick={(event) => event.stopPropagation()}>
                          <Button asChild variant="ghost" size="sm">
                            <Link href={analysisHref} data-testid="agent-connection-chat-analysis" aria-label={t("Analysis", { context: "agent-connection-chat" })}>
                              <ChartNoAxesGantt aria-hidden />
                              {/* the word from wide screens on; the table keeps its columns at desktop width */}
                              <span className="hidden 2xl:inline">{t("Analysis", { context: "agent-connection-chat" })}</span>
                            </Link>
                          </Button>
                        </span>
                      ) : null;
                    })()}
                    {scope !== "DIRECT" && agentConnectionSlackChannelHref(workspaceUrl, summary.channelId) !== null && (
                      <Button asChild variant="ghost" size="icon-sm">
                        <a
                          href={agentConnectionSlackChannelHref(workspaceUrl, summary.channelId) ?? undefined}
                          target="_blank"
                          rel="noreferrer noopener"
                          aria-label={t("Open in Slack", { context: "agent-connection-chat" })}
                          title={t("Open in Slack", { context: "agent-connection-chat" })}
                          onClick={(event) => event.stopPropagation()}
                        >
                          <ExternalLink />
                        </a>
                      </Button>
                    )}
                    <Button
                      type="button"
                      variant="ghost"
                      size="icon-sm"
                      aria-label={t("Open conversation", { context: "agent-connection-chat" })}
                      title={t("Open conversation", { context: "agent-connection-chat" })}
                      onClick={(event) => {
                        event.stopPropagation();
                        onOpenConversation(summary);
                      }}
                    >
                      <ChevronRight />
                    </Button>
                  </span>
                </TableCell>
              </TableRow>
            );
          })}
        </TableBody>
      </Table>
    </div>
    </>
  );
};
