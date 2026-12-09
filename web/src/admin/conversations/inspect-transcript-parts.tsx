import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Tag } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Hash, Lock } from "lucide-react";
import { type ReactNode, useMemo } from "react";
import { AdminConversationTranscriptMessage as ConversationTranscriptMessage } from "./lazy-transcript";
import { type ConnectionEnvelopeMarker, type ConnectionEnvelopeMessage, type ConnectionEnvelopePlace, parseConnectionEnvelope } from "../../chat/transcript/connection-envelope";
import { CodeBlock } from "../blocks/CodeBlock";
import { Disclosure } from "../blocks/Disclosure";
import { agentConnectionChatInitialsOf } from "../connections/agent-connection-chat";
import { convertChatLinkMarkupToPlain } from "./chat-markup";


/** How a message of a chat was meant for the agent, in words (the chip of its origin). */
const ORIGIN_MARKER_LABELS: Readonly<Record<ConnectionEnvelopeMarker, string>> = {
  MENTION: m("@-mention", { context: "agent-connection-origin" }),
  ADDRESSED_SURE: m("meant for %agentName% · sure", { context: "agent-connection-origin" }),
  ADDRESSED_UNSURE: m("meant for %agentName% · unsure", { context: "agent-connection-origin" }),
  CORRECTION: m("correction", { context: "agent-connection-origin" }),
};

/** The tone of the marker part of the chip: a mention and a sure recognition in the brand tint, unsure muted. */
const ORIGIN_MARKER_CLASS: Readonly<Record<ConnectionEnvelopeMarker, string>> = {
  MENTION: "bg-brand/15 text-brand-emphasis",
  ADDRESSED_SURE: "bg-brand/10 text-brand-emphasis",
  ADDRESSED_UNSURE: "bg-warning/15 text-foreground",
  CORRECTION: "bg-muted text-muted-foreground",
};

export interface ConnectionOriginChipProps {
  place: ConnectionEnvelopePlace | null;
  message: ConnectionEnvelopeMessage;
  agentDisplayName: string;
}

/**
 * Where a message of a chat connection came from, as one chip: the channel, the author, how it was meant for the
 * agent (mention, recognised sure / unsure, correction) and the thread level — in place of the envelope text the model
 * reads.
 */
export const ConnectionOriginChip = ({ place, message, agentDisplayName }: ConnectionOriginChipProps) => {
  const { t } = useTranslate();
  const channelLabel = (place?.channelLabel ?? message.channelLabel).replace(/^#/, "");
  const isChannel = (place?.channelLabel ?? message.channelLabel).startsWith("#");
  const ChannelIcon = isChannel ? Hash : Lock;
  return (
    <span
      className="inline-flex max-w-full min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 rounded-full border bg-card px-2 py-0.5 text-xs"
      data-testid="agent-inspect-connection-origin"
      title={`${message.provider} · ${place?.channelLabel ?? message.channelLabel}`}
    >
      <span className="inline-flex min-w-0 items-center gap-1 font-semibold">
        <ChannelIcon aria-hidden className="size-3 shrink-0 text-muted-foreground" />
        <span className="truncate">{channelLabel}</span>
      </span>
      <span aria-hidden className="text-muted-foreground">
        ·
      </span>
      <span className="inline-flex min-w-0 items-center gap-1">
        <span aria-hidden className="inline-flex size-4 shrink-0 items-center justify-center rounded-full bg-primary/15 text-[8px] font-semibold text-primary-emphasis">
          {agentConnectionChatInitialsOf(message.authorName)}
        </span>
        <span className="truncate font-medium">{message.authorName}</span>
      </span>
      <span className={cn("rounded-full px-1.5 py-px text-[11px] font-medium", ORIGIN_MARKER_CLASS[message.marker])}>
        {t(ORIGIN_MARKER_LABELS[message.marker], { context: "agent-connection-origin", replacements: { agentName: agentDisplayName } })}
      </span>
      {place !== null ? (
        <span className="text-muted-foreground">{place.threadId !== null ? t("in a thread", { context: "agent-connection-origin" }) : t("top level", { context: "agent-connection-origin" })}</span>
      ) : null}
    </span>
  );
};

export interface InspectOwnerMessageProps {
  /** The stored text of the message that started the turn (a chat's turn text with its envelope included). */
  text: string;
  messageId: number | null;
  agentDisplayName: string;
  /** Debug: the envelope as the model reads it, behind a fold. */
  isDebug: boolean;
  /** Below the message: the admin's actions on the turn. */
  footer?: ReactNode;
}

/**
 * The message that started a turn as the chat shows it: the owner's bubble with its pictures as tiles. A turn from a
 * chat connection shows each of its messages with the chip of its origin instead of the envelope; with debug on the
 * envelope follows as the model read it.
 */
export const InspectOwnerMessage = ({ text, messageId, agentDisplayName, isDebug, footer }: InspectOwnerMessageProps) => {
  const { t } = useTranslate();
  const envelope = useMemo(() => parseConnectionEnvelope(text), [text]);
  return (
    <div className="flex flex-col gap-2" data-slot="agent-inspect-owner-message">
      {envelope === null ? (
        <ConversationTranscriptMessage role="USER" text={text} messageId={messageId} />
      ) : (
        envelope.messages.map((message, position) => (
          <ConversationTranscriptMessage
            key={position}
            role="USER"
            text={convertChatLinkMarkupToPlain(message.text)}
            messageId={messageId}
            head={<ConnectionOriginChip place={envelope.place} message={message} agentDisplayName={agentDisplayName} />}
          />
        ))
      )}
      {envelope !== null && isDebug ? (
        <Disclosure size="sm" title={t("Envelope as the model read it", { context: "agent-connection-origin" })} meta={<Tag size="sm">{t("raw", { context: "agent-connection-origin" })}</Tag>} className="self-end">
          <CodeBlock code={text} aria-label={t("Envelope as the model read it", { context: "agent-connection-origin" })} />
        </Disclosure>
      ) : null}
      {footer}
    </div>
  );
};
