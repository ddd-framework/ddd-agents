import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { CheckCheck, ExternalLink, Lock, TriangleAlert } from "lucide-react";
import { readTraceMoment } from "../../chat/trace/trace-format";
import type { ConversationTraceChatDelivery } from "../../contract/conversation-trace";
import { useAgentInspectScope } from "./inspect-scope";

/** The provider of a chat channel in words, for the link ("In Slack"). */
const providerNameOf = (provider: string | null): string | null => {
  if (!provider) return null;
  const lower = provider.toLowerCase();
  return `${lower[0].toUpperCase()}${lower.slice(1)}`;
};

/**
 * Under an answer of a conversation that runs in a chat channel: whether and when it reached the channel
 * ("posted in #int-support · 14:06:31"), the jump to the post for a member of the channel, the note that the link is
 * for members only, or that it did not reach the channel.
 */
export const ChatDeliveryLine = ({ delivery, className }: { delivery: ConversationTraceChatDelivery; className?: string }) => {
  const { t } = useTranslate();
  const { locale } = useAgentInspectScope();
  const postedAt = readTraceMoment(delivery.postedAt);
  const place = delivery.place ? `#${delivery.place.replace(/^#/, "")}` : null;
  const providerName = providerNameOf(delivery.provider);
  if (delivery.state === "NOT_POSTED") {
    return (
      <p className={cn("inline-flex items-center gap-1.5 text-[11px] font-semibold text-destructive", className)} data-testid="agent-chat-delivery" data-state="NOT_POSTED">
        <TriangleAlert aria-hidden className="size-3.5" />
        {place !== null
          ? t("did not reach %place%", { context: "agent-chat-delivery", replacements: { place } })
          : t("did not reach the channel", { context: "agent-chat-delivery" })}
      </p>
    );
  }
  const time = postedAt !== null ? new Intl.DateTimeFormat(locale, { timeStyle: "medium" }).format(postedAt) : null;
  return (
    <p className={cn("inline-flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-muted-foreground", className)} data-testid="agent-chat-delivery" data-state="POSTED">
      <CheckCheck aria-hidden className="size-3.5 text-success" />
      <span>
        {place !== null ? t("posted in %place%", { context: "agent-chat-delivery", replacements: { place } }) : t("posted in the channel", { context: "agent-chat-delivery" })}
        {time !== null ? ` · ${time}` : ""}
      </span>
      {delivery.permalink ? (
        <a href={delivery.permalink} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-0.5 font-semibold text-brand-emphasis hover:underline" data-testid="agent-chat-delivery-link">
          {providerName !== null ? t("In %provider%", { context: "agent-chat-delivery", replacements: { provider: providerName } }) : t("Open the post", { context: "agent-chat-delivery" })}
          <ExternalLink aria-hidden className="size-3" />
        </a>
      ) : delivery.isPermalinkHidden ? (
        <span className="inline-flex items-center gap-0.5" title={t("The link to the post is shown to members of the channel only.", { context: "agent-chat-delivery" })}>
          <Lock aria-hidden className="size-3" />
          {t("link for members of the channel", { context: "agent-chat-delivery" })}
        </span>
      ) : null}
    </p>
  );
};
