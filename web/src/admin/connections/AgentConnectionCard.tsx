import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { FolderTree, RefreshCw } from "lucide-react";
import { agentConnectionLevelsWithCeilingsOf, agentConnectionNameOf, agentConnectionProviderName } from "./agent-connection-format";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionSummary } from "./agent-connections-types";
import { ProviderMark } from "./connection-logos";
import {
  type AgentConnectionActionHandlers,
  AgentConnectionActionsMenu,
  AgentConnectionName,
  type AgentConnectionNameEditRequest,
  AgentConnectionRelativeTime,
  AgentConnectionStatusBadge,
  AgentConnectionVisibilityBadge,
  CapabilityLevelChips,
} from "./connection-parts";

export interface AgentConnectionCardProps {
  connection: AgentConnectionSummary;
  /** The signed-in account may change it (its owner, or a holder of the system right for a connection of the agent). */
  canManage: boolean;
  handlers: AgentConnectionActionHandlers;
  nameEditRequest: AgentConnectionNameEditRequest | null;
  onNameEditRequestHandled: () => void;
  /** The grid's row key, set on the tile's root (`data-row-key`). */
  rowKey?: string;
}

/** The secondary line: the account, the provider and, for the agent's own connections, that note. */
export const useAgentConnectionSubline = (connection: AgentConnectionSummary): string => {
  const { t } = useTranslate();
  const { texts } = useAgentConnectionsContext();
  return [
    connection.externalAddress,
    agentConnectionProviderName(connection.provider),
    connection.ownership === "AGENT_OWNED" ? t("%agentName%’s own connection", { replacements: { agentName: texts.agentName } }) : null,
  ]
    .filter(Boolean)
    .join(" · ");
};

/**
 * One connection as a tile: the provider's mark, the name (renamed in place), the account, visibility and status, the
 * level per capability with the product marks, what needs doing (expired access, a failing login), the drives and
 * folders of a drive connection, when it was connected and last used; the actions in the "…" menu. Expired and failing
 * connections get a coloured edge.
 */
export const AgentConnectionCard = ({ connection, canManage, handlers, nameEditRequest, onNameEditRequestHandled, rowKey }: AgentConnectionCardProps) => {
  const { t } = useTranslate();
  const { writesAllowed, texts } = useAgentConnectionsContext();
  const levels = agentConnectionLevelsWithCeilingsOf(connection);
  const subline = useAgentConnectionSubline(connection);
  const isRevoked = connection.status === "REVOKED";
  const name = agentConnectionNameOf(connection);

  return (
    <Card
      className={cn(
        "h-full gap-0 py-0 transition-shadow hover:shadow-md",
        connection.status === "EXPIRED" && "border-l-4 border-l-warning",
        connection.status === "GRANT_REVOKED" && "border-l-4 border-l-destructive",
        connection.status === "ERROR" && "border-l-4 border-l-destructive",
        isRevoked && "opacity-70",
      )}
      data-connection-id={connection.connectionId}
      data-row-key={rowKey}
    >
      <CardContent className="flex flex-1 flex-col gap-4 p-4 sm:p-5">
        <div className="flex items-start gap-3">
          <ProviderMark provider={connection.provider} />
          <div className="min-w-0 flex-1">
            <AgentConnectionName connectionId={connection.connectionId} name={name} canRename={canManage && !isRevoked} editRequest={nameEditRequest} onEditRequestHandled={onNameEditRequestHandled} />
            <p className="truncate text-sm text-muted-foreground" title={subline}>
              {subline}
            </p>
          </div>
          {canManage && !isRevoked && <AgentConnectionActionsMenu name={name} {...handlers} />}
        </div>

        <div className="flex flex-wrap items-center gap-1.5">
          <AgentConnectionVisibilityBadge visibility={connection.visibility} />
          <AgentConnectionStatusBadge status={connection.status} />
        </div>

        {!isRevoked && <CapabilityLevelChips provider={connection.provider} levels={levels} />}

        {connection.status === "EXPIRED" && (
          <StatusCallout
            size="compact"
            tone="warning"
            title={t("Access expired")}
            description={t("%agentName% can use this account again once you reconnect it.", { replacements: { agentName: texts.agentName } })}
            actions={
              handlers.onReconnect && canManage ? (
                <StatusCalloutAction onClick={handlers.onReconnect} disabled={!writesAllowed}>
                  <RefreshCw aria-hidden />
                  {t("Reconnect")}
                </StatusCalloutAction>
              ) : undefined
            }
          />
        )}
        {connection.status === "GRANT_REVOKED" && (
          <StatusCallout
            size="compact"
            tone="destructive"
            title={t("Access revoked", { context: "agent-connection-status" })}
            description={t("The provider no longer accepts this connection: its access was taken back there. %agentName% can use this account again once you reconnect it.", { replacements: { agentName: texts.agentName } })}
            actions={
              handlers.onReconnect && canManage ? (
                <StatusCalloutAction onClick={handlers.onReconnect} disabled={!writesAllowed}>
                  <RefreshCw aria-hidden />
                  {t("Reconnect")}
                </StatusCalloutAction>
              ) : undefined
            }
          />
        )}
        {connection.status === "ERROR" && connection.lastErrorText && (
          <StatusCallout
            size="compact"
            tone="destructive"
            title={t("Last error")}
            description={connection.lastErrorText}
            actions={
              handlers.onReconnect && canManage ? (
                <StatusCalloutAction onClick={handlers.onReconnect} disabled={!writesAllowed}>
                  {t("Renew access")}
                </StatusCalloutAction>
              ) : undefined
            }
          />
        )}

        {handlers.onOpenDrives && !isRevoked && (
          <div>
            <Button type="button" variant="outline" size="sm" onClick={handlers.onOpenDrives} data-testid="agent-connection-drives">
              <FolderTree aria-hidden />
              {t("Drives and folders", { context: "agent-connection" })}
            </Button>
          </div>
        )}

        <dl className="mt-auto flex flex-wrap gap-x-5 gap-y-1 border-t pt-3 text-xs text-muted-foreground">
          <div className="flex gap-1">
            <dt>{t("Connected", { context: "agent-connection-date" })}</dt>
            <dd className="font-medium text-foreground">
              <AgentConnectionRelativeTime value={connection.connectedAt} fallback="—" />
            </dd>
          </div>
          <div className="flex gap-1">
            <dt>{t("Last used")}</dt>
            <dd className="font-medium text-foreground">
              <AgentConnectionRelativeTime value={connection.lastUsedAt} fallback={t("never", { context: "agent-connection-last-used" })} />
            </dd>
          </div>
        </dl>
      </CardContent>
    </Card>
  );
};
