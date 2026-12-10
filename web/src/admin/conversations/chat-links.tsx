import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { parseDddDateTime } from "@mgamadeus/ddd-web/contract";
import { cn, type PageLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { AtSign, ExternalLink, EyeOff, Hash, Lock, MessagesSquare } from "lucide-react";
import type { MouseEvent, ReactNode } from "react";

/** A conversation in the chat connection's view, optionally at one of its rounds. */
export interface AgentChatConversationTarget {
  agentConnectionId: number;
  /** The conversation in the chat connection's view (its row of the thread). */
  agentConnectionThreadId: number;
  /** The round to show there; absent: the conversation from its start. */
  turnNumber?: number | null;
}

/** The host's route of a conversation in its chat connection's view (the Slack page); null: not linked. */
export type AgentChatConversationHrefBuilder = (target: AgentChatConversationTarget) => string | null;

/** The query key of the analysis that names the round to open (`?round=3`). */
export const AGENT_INSPECT_ROUND_KEY = "round";

/** The route of the analysis at one round: the conversation's route with `?round=n`. */
export const buildAgentInspectRoundHref = (conversationHref: string | null, turnNumber: number | null | undefined): string | null => {
  if (conversationHref === null) return null;
  if (turnNumber === null || turnNumber === undefined || turnNumber < 1) return conversationHref;
  const [path, hash = ""] = conversationHref.split("#", 2);
  const separator = path.includes("?") ? "&" : "?";
  return `${path}${separator}${AGENT_INSPECT_ROUND_KEY}=${turnNumber}${hash !== "" ? `#${hash}` : ""}`;
};

/** A round number from the URL value; null for anything else. */
export const readAgentInspectRound = (value: string | null | undefined): number | null => {
  if (value === null || value === undefined || !/^\d{1,6}$/.test(value.trim())) return null;
  const turnNumber = Number(value.trim());
  return turnNumber >= 1 ? turnNumber : null;
};

/** Only links that leave for the web (`https://`) are followed; anything else is no link. */
export const safeChatHref = (href: string | null | undefined): string | null => (typeof href === "string" && href.startsWith("https://") ? href : null);

const SCOPE_LABELS: Readonly<Record<string, string>> = {
  CHANNEL: m("Channel", { context: "agent-chat-place" }),
  THREAD: m("Thread", { context: "agent-chat-place" }),
  DIRECT: m("Direct message", { context: "agent-chat-place" }),
};

export interface AgentChatPlaceChipProps {
  /** `SLACK` … */
  provider: string | null | undefined;
  /** The channel's label; null for a direct conversation. */
  place: string | null | undefined;
  /** `CHANNEL`, `THREAD` or `DIRECT`. */
  scope: string | null | undefined;
  /** With it the chip opens the conversation in the chat connection's view. */
  href?: string | null;
  linkComponent?: PageLinkComponent;
  /** Shows the kind of place after the channel ("· Thread"). */
  showsScope?: boolean;
  className?: string;
}

/** "Slack · #int-support · Thread": where a conversation runs in a chat channel, a link into its chat view. */
export const AgentChatPlaceChip = ({ provider, place, scope, href = null, linkComponent: Link, showsScope = false, className }: AgentChatPlaceChipProps) => {
  const { t } = useTranslate();
  const scopeLabel = scope && Object.hasOwn(SCOPE_LABELS, scope) ? t(SCOPE_LABELS[scope], { context: "agent-chat-place" }) : null;
  const icon = scope === "DIRECT" ? <AtSign aria-hidden className="size-3 shrink-0" /> : scope === "THREAD" ? <MessagesSquare aria-hidden className="size-3 shrink-0" /> : <Hash aria-hidden className="size-3 shrink-0" />;
  const providerLabel = provider === "SLACK" ? "Slack" : (provider ?? null);
  const content: ReactNode = (
    <>
      {icon}
      {providerLabel !== null ? <span className="font-semibold">{providerLabel}</span> : null}
      <span className="truncate">{place ? `· ${place}` : scopeLabel !== null ? `· ${scopeLabel}` : ""}</span>
      {showsScope && place && scopeLabel !== null ? <span className="text-muted-foreground">· {scopeLabel}</span> : null}
    </>
  );
  const classNames = cn(
    "inline-flex max-w-full min-w-0 items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] leading-4",
    href !== null && "hover:border-primary hover:text-primary-emphasis",
    className,
  );
  if (href === null) return <span className={classNames} data-testid="agent-chat-place-chip">{content}</span>;
  const stop = (event: MouseEvent) => event.stopPropagation();
  // the row around the chip opens the analysis on a click: the chip's own click stays the chip's
  return Link ? (
    <span className="inline-flex max-w-full min-w-0" onClick={stop}>
      <Link href={href} className={classNames} data-testid="agent-chat-place-chip">
        {content}
      </Link>
    </span>
  ) : (
    <a href={href} className={classNames} onClick={stop} data-testid="agent-chat-place-chip">
      {content}
    </a>
  );
};

export interface ChatRoundLinksProps {
  /** The view of the conversation in the chat connection (the Slack page) at this round; null: not linked. */
  chatViewHref: string | null;
  /** The message in the channel; null for a reader who is no member (with `isLinkHidden`) or without one. */
  channelHref: string | null;
  isLinkHidden?: boolean;
  linkComponent?: PageLinkComponent;
  /** Words of the first link; default "In the Slack conversation". */
  chatViewLabel?: string;
  className?: string;
}

/**
 * The two ways into the chat of a round: "In the Slack conversation" (the chat view at this round) and "In Slack" (the
 * message in its workspace; locked for a reader who is no member of the channel).
 */
export const ChatRoundLinks = ({ chatViewHref, channelHref, isLinkHidden = false, linkComponent: Link, chatViewLabel, className }: ChatRoundLinksProps) => {
  const { t } = useTranslate();
  const channelLink = safeChatHref(channelHref);
  if (chatViewHref === null && channelLink === null && !isLinkHidden) return null;
  const linkClassName = "inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-semibold text-primary-emphasis hover:border-primary";
  return (
    <span className={cn("inline-flex flex-wrap items-center gap-1.5", className)} data-slot="agent-chat-round-links">
      {chatViewHref !== null ? (
        Link ? (
          <Link href={chatViewHref} className={linkClassName} data-testid="agent-chat-round-view">
            <MessagesSquare aria-hidden className="size-3" />
            {chatViewLabel ?? t("In the Slack conversation", { context: "agent-chat-link" })}
          </Link>
        ) : (
          <a href={chatViewHref} className={linkClassName} data-testid="agent-chat-round-view">
            <MessagesSquare aria-hidden className="size-3" />
            {chatViewLabel ?? t("In the Slack conversation", { context: "agent-chat-link" })}
          </a>
        )
      ) : null}
      {channelLink !== null ? (
        <a href={channelLink} target="_blank" rel="noreferrer noopener" className={linkClassName} data-testid="agent-chat-round-channel">
          <ExternalLink aria-hidden className="size-3" />
          {t("In Slack", { context: "agent-chat-link" })}
        </a>
      ) : isLinkHidden ? (
        <span
          className="inline-flex items-center gap-1 rounded-full border border-dashed px-2 py-0.5 text-[11px] text-muted-foreground"
          title={t("Only members of the channel open the message in Slack.", { context: "agent-chat-link" })}
          data-testid="agent-chat-round-channel-locked"
        >
          <Lock aria-hidden className="size-3" />
          {t("In Slack", { context: "agent-chat-link" })}
        </span>
      ) : null}
    </span>
  );
};

export interface ChatReadAlongLineProps {
  messageCount: number;
  firstAuthorName: string | null;
  firstPostedAt: string | null;
  /** The chat view at this place; null: not linked. */
  chatViewHref: string | null;
  linkComponent?: PageLinkComponent;
  locale?: string;
}

/** Between two rounds: "1 message read along · Tim, 14:09 · see it in the Slack conversation". */
export const ChatReadAlongLine = ({ messageCount, firstAuthorName, firstPostedAt, chatViewHref, linkComponent: Link, locale }: ChatReadAlongLineProps) => {
  const { t } = useTranslate();
  const postedAt = parseDddDateTime(firstPostedAt);
  const time = postedAt !== null && !Number.isNaN(postedAt.getTime()) ? new Intl.DateTimeFormat(locale, { timeStyle: "short" }).format(postedAt) : null;
  const who = [firstAuthorName, time].filter((part): part is string => part !== null && part !== "").join(", ");
  const label = t("{count, plural, one {# message read along} other {# messages read along}}", { context: "agent-chat-read-along", count: messageCount });
  const link =
    chatViewHref === null ? null : Link ? (
      <Link href={chatViewHref} className="font-semibold text-primary-emphasis hover:underline">
        {t("see it in the Slack conversation", { context: "agent-chat-read-along" })}
      </Link>
    ) : (
      <a href={chatViewHref} className="font-semibold text-primary-emphasis hover:underline">
        {t("see it in the Slack conversation", { context: "agent-chat-read-along" })}
      </a>
    );
  return (
    <p className="flex flex-wrap items-center justify-center gap-x-1.5 px-2 text-xs text-muted-foreground" data-testid="agent-chat-read-along">
      <EyeOff aria-hidden className="size-3.5" />
      <span>{label}</span>
      {who !== "" ? <span>· {who}</span> : null}
      {link !== null ? <span>· {link}</span> : null}
    </p>
  );
};

type ChatWatchTranslate = (key: string, options?: { context?: string; replacements?: Record<string, string | number> }) => string;

/**
 * How long the agent keeps watching the place: "Thread watched until 15:12" (a channel: "Channel watched until …"),
 * after the end "Watching ended 15:20"; null when the conversation lasts (a channel the agent always reads) or no end is
 * known.
 */
export const describeChatWatch = (
  chatThread: { state: string; scope: string; watchedUntil: string | null; endedAt: string | null },
  locale: string | undefined,
  t: ChatWatchTranslate,
): string | null => {
  const timeOf = (value: string | null): string | null => {
    // the backend's times are UTC, without an offset when they come as stored
    const moment = parseDddDateTime(value);
    return moment === null || Number.isNaN(moment.getTime()) ? null : new Intl.DateTimeFormat(locale, { timeStyle: "short" }).format(moment);
  };
  if (chatThread.state === "ENDED") {
    const endedAt = timeOf(chatThread.endedAt);
    return endedAt !== null ? t("Watching ended %time%", { context: "agent-chat-watch", replacements: { time: endedAt } }) : null;
  }
  const watchedUntil = timeOf(chatThread.watchedUntil);
  if (watchedUntil === null) return null;
  return chatThread.scope === "THREAD"
    ? t("Thread watched until %time%", { context: "agent-chat-watch", replacements: { time: watchedUntil } })
    : t("Channel watched until %time%", { context: "agent-chat-watch", replacements: { time: watchedUntil } });
};
