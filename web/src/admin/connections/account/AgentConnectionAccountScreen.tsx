import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityTabs, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Skeleton, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { type ReactNode, useCallback, useEffect, useMemo, useState } from "react";
import { AGENT_CONNECTION_LAST_ERROR_CONTEXT, agentConnectionLastErrorSummaryOf, agentConnectionNameOf, canManageAgentConnection } from "../agent-connection-format";
import { wireElementsOf } from "../../wire/admin-wire";
import { agentConnectionChannelsOverviewOf } from "../agent-connection-slack";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionSlackUsersResponse, AgentConnectionSummary } from "../agent-connections-types";
import { AgentConnectionSlackAccountsTab } from "../AgentConnectionSlackAccountsTab";
import { AgentConnectionSlackChannelsTab, NO_SLACK_WORKSPACE_QUERY } from "../AgentConnectionSlackChannelsTab";
import { ProviderMark } from "../connection-logos";
import { AgentConnectionName, type AgentConnectionNameEditRequest, AgentConnectionStatusBadge } from "../connection-parts";
import { AgentConnectionMailSignatureDrawer } from "../mail-signatures/AgentConnectionMailSignatureDrawer";
import { type AgentConnectionPermissionsNavigation, PermissionsNavigationProvider } from "../permissions/permissions-navigation";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { useAgentConnect } from "../use-agent-connect";
import { AgentConnectionAccountProvider, type AgentConnectionAccountContextValue } from "./account-context";
import { AGENT_CONNECTION_ACCOUNT_TAB_LABEL } from "./agent-connection-account-texts";
import {
  type AgentConnectionAccountTab,
  agentConnectionAccountTabsOf,
  agentConnectionHrefOfPermissionsLocation,
  type AgentConnectionsHrefs,
  readAgentConnectionAccountChannel,
  readAgentConnectionAccountFolder,
  readAgentConnectionAccountNotice,
} from "./agent-connection-account-values";
import { AgentConnectionFoldersTab } from "./AgentConnectionFoldersTab";
import { AgentConnectionHistoryTab } from "./AgentConnectionHistoryTab";
import { AgentConnectionRightsTab } from "./AgentConnectionRightsTab";
import { type AgentConnectionsHostProps, AgentConnectionsRoot } from "./AgentConnectionsRoot";

/** What a host's breadcrumb names: the account and the open tab. */
export interface AgentConnectionAccountLabel {
  account: string;
  tab: string;
}

export interface AgentConnectionAccountScreenProps extends AgentConnectionsHostProps {
  connectionId: number;
  /** The open tab (the path segment); a tab the account does not have opens "Rechte". */
  tab: AgentConnectionAccountTab;
  /** The address's query: the refusal notice (`refusal`, `capability`, `place`, `needed`, `cell`), `channel`, `folder`, `reconnect`. */
  search: Pick<URLSearchParams, "get">;
  /** The host's addresses of the list and the account pages. */
  hrefs: AgentConnectionsHrefs;
  /** Navigates to an address of `hrefs` (`replace` for a parameter that was handled). */
  onNavigate: (href: string, options?: { replace?: boolean }) => void;
  /** The account's name and the tab's name, for the host's breadcrumb; called whenever they change. */
  onLabelChange?: (label: AgentConnectionAccountLabel | null) => void;
  /** The conversations of the agent's Slack bot (the agent's Slack screen), linked under the channels; null: no link. */
  slackConversationsHref?: string | null;
  /** Opens the agent's chat with a request to draft the signature of `address`. */
  onDraftSignatureWithAgent?: (connectionId: number, address: string) => void;
  /** The picker of "Ordner hinzufügen" searches by name (`driveItems/search`). Default true. */
  isItemSearchAvailable?: boolean;
  /** The picker lists the shared drives. Default true. */
  isSharedDrivesSectionAvailable?: boolean;
}

interface AccountContentProps extends Omit<AgentConnectionAccountScreenProps, keyof AgentConnectionsHostProps> {
  connection: AgentConnectionSummary;
  hasStandardTab: boolean;
}

const AccountContent = ({
  connection,
  tab: requestedTab,
  search,
  hrefs,
  onNavigate,
  onLabelChange,
  slackConversationsHref = null,
  onDraftSignatureWithAgent,
  isItemSearchAvailable = true,
  isSharedDrivesSectionAvailable = true,
  hasStandardTab,
}: AccountContentProps) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const { api, viewer, oauth, texts } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const connect = useAgentConnect();
  const connectionId = connection.connectionId;
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId });
  const profileQuery = permissionsApi.useProfileQuery({ connectionId });
  const profile = profileQuery.data?.profile ?? null;
  const tabs = useMemo(() => agentConnectionAccountTabsOf(connection), [connection]);
  // the counts on the tabs: channels from the list, folders from the roots the tab "Rechte" reads too
  const listQuery = api.useAgentConnectionsQuery();
  // the same read the tab "Personen" makes (Slack's cached member list), for its count
  const usersQuery = (api.useAgentConnectionSlackUsersQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackUsersResponse>)({ connectionId, refresh: undefined }, { skip: !tabs.includes("people") });
  const rootsQuery = api.useAgentConnectionDriveRootsQuery({ connectionId, includeRevoked: false }, { skip: !tabs.includes("folders") });
  const tabCounts: Partial<Record<AgentConnectionAccountTab, number | null>> = {
    channels: agentConnectionChannelsOverviewOf(listQuery.data, connectionId)?.releasedChannelCount ?? null,
    people: tabs.includes("people") ? (wireElementsOf(usersQuery.currentData?.users).length || null) : null,
    folders: tabs.includes("folders") ? wireElementsOf(rootsQuery.data?.driveRoots).filter((root) => root.status === "ACTIVE").length : null,
  };
  const tab = tabs.includes(requestedTab) ? requestedTab : "rights";
  const mayChange = canManageAgentConnection(connection, viewer) && profile?.mayChange !== false;
  const name = agentConnectionNameOf(connection);
  const tabLabel = t(AGENT_CONNECTION_ACCOUNT_TAB_LABEL[tab], { context: "agent-connection-account" });
  const [renameRequest, setRenameRequest] = useState<AgentConnectionNameEditRequest | null>(null);

  useEffect(() => {
    onLabelChange?.({ account: name, tab: tabLabel });
  }, [onLabelChange, name, tabLabel]);
  useEffect(() => () => onLabelChange?.(null), [onLabelChange]);

  const queryOf = (names: readonly string[]): Record<string, string> => {
    const query: Record<string, string> = {};
    for (const key of names) {
      const value = search.get(key);
      if (value !== null) query[key] = value;
    }
    return query;
  };
  const noticeKey = ["refusal", "capability", "place", "needed", "cell"].map((key) => search.get(key) ?? "").join("|");
  // biome-ignore lint/correctness/useExhaustiveDependencies: the notice follows its own parameters only
  const notice = useMemo(() => readAgentConnectionAccountNotice(search), [noticeKey]);
  const channelId = readAgentConnectionAccountChannel(search);
  const folderId = readAgentConnectionAccountFolder(search);
  const isReconnectRequested = search.get("reconnect") === "1";

  const openTab = useCallback((next: AgentConnectionAccountTab, query?: Readonly<Record<string, string>> | null) => onNavigate(hrefs.account(connectionId, next, query)), [onNavigate, hrefs, connectionId]);
  const context: AgentConnectionAccountContextValue = { connection, detail, profile, mayChange, hrefs, openTab, tabs, hasStandardTab };

  // the permission views a reused part opens (a "Why?" of the history, the history of one connection) become addresses
  const navigation: AgentConnectionPermissionsNavigation = {
    location: null,
    navigate: (location) => {
      const href = agentConnectionHrefOfPermissionsLocation(location, hrefs);
      if (href !== null) onNavigate(href);
    },
    reconnect: oauth !== null ? () => openTab("rights", { reconnect: "1" }) : undefined,
    requestConsent: (targetId, capability, level) =>
      targetId === connectionId ? void connect.extend(connection.provider ?? "GOOGLE", connectionId, [{ capability: capability as never, level: level as never }]) : onNavigate(hrefs.account(targetId)),
    addSpace: () => openTab("rights"),
  };

  let body: ReactNode;
  if (tab === "rights" && profileQuery.isLoading) body = <Skeleton className="h-96 w-full rounded-2xl" />;
  else if (tab === "rights")
    body = (
      <AgentConnectionRightsTab
        notice={notice}
        onNoticeClose={() => onNavigate(hrefs.account(connectionId, "rights"), { replace: true })}
        reconnectRequested={isReconnectRequested && oauth !== null}
        onReconnectHandled={() => onNavigate(hrefs.account(connectionId, "rights", queryOf(["refusal", "capability", "place", "needed"])), { replace: true })}
      />
    );
  else if (tab === "channels")
    body = (
      <div className="rounded-2xl border bg-card p-4 shadow-xs sm:p-5">
        <AgentConnectionSlackChannelsTab
          connection={connection}
          openChannelId={channelId}
          footer={
            slackConversationsHref !== null ? (
              <p className="text-sm text-muted-foreground">
                {t("What %agentName% discussed in the channels:", { context: "agent-connection-account", replacements: { agentName: texts.agentName } })}{" "}
                <Link href={slackConversationsHref} className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
                  {t("Slack conversations", { context: "agent-connection-account" })}
                </Link>
              </p>
            ) : null
          }
        />
      </div>
    );
  else if (tab === "people")
    body = (
      <div className="rounded-2xl border bg-card p-4 shadow-xs sm:p-5">
        <AgentConnectionSlackAccountsTab connection={connection} />
      </div>
    );
  else if (tab === "folders") body = <AgentConnectionFoldersTab openFolderId={folderId} isItemSearchAvailable={isItemSearchAvailable} isSharedDrivesSectionAvailable={isSharedDrivesSectionAvailable} />;
  else if (tab === "signature")
    body = (
      <AgentConnectionMailSignatureDrawer
        variant="inline"
        connection={connection}
        onClose={() => undefined}
        onAskAgentToDesign={onDraftSignatureWithAgent}
        onGrantSignaturePermission={connection.provider === "GOOGLE" && oauth !== null ? () => openTab("rights", { reconnect: "1" }) : undefined}
      />
    );
  else body = <AgentConnectionHistoryTab />;

  const addressLine = connection.externalAddress ?? "";
  return (
    <AgentConnectionAccountProvider value={context}>
      <PermissionsNavigationProvider navigation={navigation}>
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-4" data-testid="agent-connection-account" data-connection-id={connectionId}>
          <header className="flex flex-wrap items-center gap-3">
            <ProviderMark provider={connection.provider} />
            <div className="min-w-0 flex-[1_1_16rem]">
              <AgentConnectionName connectionId={connectionId} name={name} canRename={mayChange && connection.status !== "REVOKED"} editRequest={renameRequest} onEditRequestHandled={() => setRenameRequest(null)} size="lg" />
              {addressLine !== "" && <p className="truncate text-sm text-muted-foreground">{addressLine}</p>}
            </div>
            <AgentConnectionStatusBadge status={connection.status} />
          </header>
          {tabs.length > 1 && (
            <EntityTabs
              aria-label={t("Sections of the account", { context: "agent-connection-account" })}
              variant="segmented"
              activeId={tab}
              tabs={tabs.map((entry) => ({ id: entry, label: AGENT_CONNECTION_ACCOUNT_TAB_LABEL[entry], context: "agent-connection-account", href: hrefs.account(connectionId, entry), count: tabCounts[entry] ?? null }))}
              className="w-fit max-w-full overflow-x-auto"
            />
          )}
          {connection.lastErrorText && (
            <div className="space-y-1 text-sm" data-testid="agent-connection-last-error" data-last-error-kind={connection.lastErrorKind ?? undefined}>
              <p className="text-destructive">{t(agentConnectionLastErrorSummaryOf(connection.lastErrorKind), { context: AGENT_CONNECTION_LAST_ERROR_CONTEXT })}</p>
              <details className="text-xs text-muted-foreground">
                <summary className="cursor-pointer">{t("Details", { context: "agent-connection-last-error" })}</summary>
                <p className="mt-1 break-words">{connection.lastErrorText}</p>
              </details>
            </div>
          )}
          {tab === "rights" && profileQuery.isError && <StatusCallout tone="warning" title={toFormSubmitError(profileQuery.error, t("The rights could not be loaded", { context: "agent-connection-account" })).message} />}
          {body}
        </div>
      </PermissionsNavigationProvider>
    </AgentConnectionAccountProvider>
  );
};

/**
 * One account: header with the provider's mark, the name (renamed in place), the address and the state;
 * the tabs the account has ("Rechte", Slack: "Kanäle", "Personen", files: "Ordner", mail: "Signatur", "Verlauf"),
 * each an address of its own (`hrefs.account`). The host routes the page (`<base>/<connectionId>/<tab>`) and names it in
 * its breadcrumb (`onLabelChange`). An account the viewer does not see, or one that is still signing in, says so.
 */
export const AgentConnectionAccountScreen = ({ api, accountId, writesAllowed, oauth, texts, logos, chat, ...content }: AgentConnectionAccountScreenProps) => {
  const { t } = useTranslate();
  return (
    <AgentConnectionsRoot api={api} accountId={accountId} writesAllowed={writesAllowed} oauth={oauth} texts={texts} logos={logos} chat={chat}>
      {({ response, isLoading, error }) => {
        if (isLoading) return <Skeleton className="h-96 rounded-2xl" />;
        if (error !== undefined) return <StatusCallout tone="warning" title={toFormSubmitError(error, t("The connections could not be loaded")).message} />;
        const connection = (response?.connections ?? []).find((candidate) => candidate.connectionId === content.connectionId && candidate.status !== "IN_PROGRESS") ?? null;
        if (connection === null)
          return (
            <div>
              <StatusCallout tone="info" title={t("This account is not in your list.", { context: "agent-connection-account" })} />
            </div>
          );
        const hasStandardTab = (response?.connections ?? []).filter((candidate) => candidate.status === "CONNECTED").length > 1;
        return <AccountContent {...content} connection={connection} hasStandardTab={hasStandardTab} />;
      }}
    </AgentConnectionsRoot>
  );
};
