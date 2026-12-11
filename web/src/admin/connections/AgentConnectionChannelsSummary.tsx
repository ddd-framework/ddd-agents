import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Hash } from "lucide-react";
import { agentConnectionPostingChannelsOf } from "./agent-connection-slack";
import type { AgentConnectionChannelsOverview } from "./agent-connections-types";

/**
 * One line about the channels of the agent's Slack bot: how many are released and where it posts on its own
 * ("4 channels · #support gets reports"). Nothing without an overview (an older server).
 */
export const AgentConnectionChannelsSummary = ({ overview, className }: { overview: AgentConnectionChannelsOverview | null | undefined; className?: string }) => {
  const { t } = useTranslate();
  if (overview === null || overview === undefined) return null;
  const count = overview.releasedChannelCount ?? 0;
  const postingChannels = agentConnectionPostingChannelsOf(overview);
  const parts = [
    count === 0 ? t("No channel added", { context: "agent-connection-slack" }) : count === 1 ? t("1 channel", { context: "agent-connection-slack" }) : t("%count% channels", { context: "agent-connection-slack", replacements: { count } }),
    ...postingChannels.slice(0, 2).map((entry) =>
      entry.postingUse === "REPORTS"
        ? t("%channel% gets reports", { replacements: { channel: entry.label } })
        : entry.postingUse === "APPROVALS"
          ? t("%channel% gets approvals", { replacements: { channel: entry.label } })
          : t("%channel% gets escalations", { replacements: { channel: entry.label } }),
    ),
  ];
  const text = parts.join(" · ");
  return (
    <p className={cn("flex min-w-0 items-center gap-1.5 text-sm text-muted-foreground", className)} data-testid="agent-connection-channels-summary">
      <Hash aria-hidden className="size-3.5 shrink-0" />
      <span className="truncate" title={text}>
        {text}
      </span>
    </p>
  );
};
