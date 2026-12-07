import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityTabs } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, Pause, Play } from "lucide-react";
import { useMemo, useState } from "react";
import { wireCreatedTimeOf, wireElementsOf } from "../wire/admin-wire";
import { agentConnectionLevelsWithCeilingsOf, agentConnectionNameOf } from "./agent-connection-format";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionSummary } from "./agent-connections-types";
import { AgentConnectionSlackAccountsTab } from "./AgentConnectionSlackAccountsTab";
import { AgentConnectionSlackChannelsTab } from "./AgentConnectionSlackChannelsTab";
import { ProviderMark } from "./connection-logos";
import { AgentConnectionRelativeTime, AgentConnectionStatusBadge, CapabilityLevelChips } from "./connection-parts";

/** The tabs of the Slack connection's view. */
export type AgentConnectionSlackTab = "overview" | "channels" | "accounts" | "log";

export const AGENT_CONNECTION_SLACK_TABS: readonly AgentConnectionSlackTab[] = ["overview", "channels", "accounts", "log"];

export const isAgentConnectionSlackTab = (value: unknown): value is AgentConnectionSlackTab => typeof value === "string" && (AGENT_CONNECTION_SLACK_TABS as readonly string[]).includes(value);

export interface AgentConnectionSlackDetailProps {
  connection: AgentConnectionSummary;
  /** The open tab when the host keeps it (the URL); with it pass `onTabChange`. Default: the view's own, starting with "channels". */
  tab?: AgentConnectionSlackTab;
  onTabChange?: (tab: AgentConnectionSlackTab) => void;
  /** Back to the list of connections. */
  onBack: () => void;
}

/** The overview: the workspace, the levels, when it was connected and used, how many channels and people are set up. */
const OverviewTab = ({ connection }: { connection: AgentConnectionSummary }) => {
  const { t } = useTranslate();
  const { api } = useAgentConnectionsContext();
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId: connection.connectionId });
  const releasedCount = wireElementsOf(detail?.addresses).length;
  const linkedCount = wireElementsOf(detail?.accountLinks).length;
  return (
    <div className="space-y-4" data-testid="agent-connection-slack-overview">
      <CapabilityLevelChips provider={connection.provider} levels={agentConnectionLevelsWithCeilingsOf(connection)} />
      <dl className="grid gap-3 text-sm sm:grid-cols-2">
        <div>
          <dt className="text-xs text-muted-foreground">{t("Workspace", { context: "agent-connection-slack" })}</dt>
          <dd className="font-medium">{connection.externalAddress ?? "—"}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">{t("Released channels", { context: "agent-connection-slack" })}</dt>
          <dd className="font-medium">{releasedCount}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">{t("Linked people", { context: "agent-connection-slack" })}</dt>
          <dd className="font-medium">{linkedCount}</dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">{t("Connected", { context: "agent-connection-date" })}</dt>
          <dd className="font-medium">
            <AgentConnectionRelativeTime value={connection.connectedAt} fallback="—" />
          </dd>
        </div>
        <div>
          <dt className="text-xs text-muted-foreground">{t("Last used")}</dt>
          <dd className="font-medium">
            <AgentConnectionRelativeTime value={connection.lastUsedAt} fallback={t("never", { context: "agent-connection-last-used" })} />
          </dd>
        </div>
      </dl>
      {connection.lastErrorText && <p className="text-sm text-destructive">{connection.lastErrorText}</p>}
    </div>
  );
};

/** The log: the latest audit rows of the connection (what was done, by whom, the outcome). */
const LogTab = ({ connection }: { connection: AgentConnectionSummary }) => {
  const { t } = useTranslate();
  const { api } = useAgentConnectionsContext();
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId: connection.connectionId });
  const actions = useMemo(() => wireElementsOf(detail?.actions), [detail]);
  if (actions.length === 0) return <p className="text-sm text-muted-foreground">{t("Nothing logged yet.", { context: "agent-connection-slack" })}</p>;
  return (
    <ul className="divide-y rounded-xl border" data-testid="agent-connection-slack-log">
      {actions.map((action, index) => (
        <li key={String(action.id ?? index)} className="flex flex-wrap gap-x-3 gap-y-0.5 p-3 text-sm">
          <span className="w-28 shrink-0 text-xs text-muted-foreground">
            <AgentConnectionRelativeTime value={wireCreatedTimeOf(action)} fallback="—" />
          </span>
          <span className="font-medium">{action.operation ?? "—"}</span>
          <span className="min-w-0 flex-1 text-muted-foreground">{action.outcomeText ?? action.outcome ?? ""}</span>
        </li>
      ))}
    </ul>
  );
};

/**
 * The agent's Slack connection opened from the list: header with status and "Pause" / "Resume"
 * (`POST connections/{id}/settings` `paused`), and the tabs Overview · Channels · Linked accounts · Log. The channels
 * and the people come from the bot's workspace (`GET connections/{id}/slack/channels`, `…/slack/users`); overview and
 * log from the connection's detail.
 */
export const AgentConnectionSlackDetail = ({ connection, tab: hostTab, onTabChange, onBack }: AgentConnectionSlackDetailProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const [ownTab, setOwnTab] = useState<AgentConnectionSlackTab>("channels");
  const tab = hostTab ?? ownTab;
  const setTab = (next: AgentConnectionSlackTab) => {
    setOwnTab(next);
    onTabChange?.(next);
  };
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();
  const isPaused = connection.status === "PAUSED";
  const name = agentConnectionNameOf(connection);

  const togglePause = async () => {
    if (!writesAllowed) return;
    try {
      await saveSettings({ connectionId: connection.connectionId, paused: !isPaused }).unwrap();
      notify.success(isPaused ? t("%name% works again", { replacements: { name } }) : t("%name% is paused", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The connection could not be changed")));
    }
  };

  return (
    <Card className="gap-0 py-0" data-testid="agent-connection-slack-detail" data-connection-id={connection.connectionId}>
      <CardContent className="space-y-5 p-4 sm:p-5">
        <div className="flex flex-wrap items-center gap-3">
          <Button type="button" variant="ghost" size="icon-sm" onClick={onBack} aria-label={t("Back to the connections")}>
            <ArrowLeft />
          </Button>
          <ProviderMark provider={connection.provider} />
          <div className="min-w-0 flex-1">
            <h2 className="truncate text-lg font-semibold">{name}</h2>
            {connection.externalAddress && <p className="truncate text-sm text-muted-foreground">{connection.externalAddress}</p>}
          </div>
          <AgentConnectionStatusBadge status={connection.status} />
          {(connection.status === "CONNECTED" || isPaused) && (
            <Button type="button" variant="outline" size="sm" onClick={() => void togglePause()} disabled={!writesAllowed || settingsState.isLoading}>
              {isPaused ? <Play aria-hidden /> : <Pause aria-hidden />}
              {isPaused ? t("Resume", { context: "agent-connection-slack" }) : t("Pause", { context: "agent-connection-slack" })}
            </Button>
          )}
        </div>
        <EntityTabs
          aria-label={t("Sections of the Slack connection")}
          variant="pill"
          activeId={tab}
          onSelect={(id) => {
            if (isAgentConnectionSlackTab(id)) setTab(id);
          }}
          tabs={[
            { id: "overview", label: m("Overview", { context: "agent-connection-slack" }), context: "agent-connection-slack" },
            { id: "channels", label: m("Channels", { context: "agent-connection-slack" }), context: "agent-connection-slack" },
            { id: "accounts", label: m("Linked accounts", { context: "agent-connection-slack" }), context: "agent-connection-slack" },
            { id: "log", label: m("Log", { context: "agent-connection-slack" }), context: "agent-connection-slack" },
          ]}
        />
        {tab === "overview" && <OverviewTab connection={connection} />}
        {tab === "channels" && <AgentConnectionSlackChannelsTab connection={connection} />}
        {tab === "accounts" && <AgentConnectionSlackAccountsTab connection={connection} />}
        {tab === "log" && <LogTab connection={connection} />}
      </CardContent>
    </Card>
  );
};
