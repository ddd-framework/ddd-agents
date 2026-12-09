import { QuickFilterPills } from "@mgamadeus/ddd-admin-ui/glass";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EntityListBody, EntityListCard, type EntityListColumn, EntityListToolbar, EntityListViewToggle } from "@mgamadeus/ddd-admin-ui/list";
import { type ListDisplayMode, notify, toFormSubmitError, type UrlStateAdapter, useConfirm, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Plug } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
  AGENT_CONNECTION_STATUS_GROUP_LABEL,
  AGENT_CONNECTION_STATUS_GROUPS,
  type AgentConnectionsScope,
  agentConnectionLevelsWithCeilingsOf,
  agentConnectionNameOf,
  agentConnectionProviderName,
  agentConnectionsOfScope,
  agentConnectionStatusGroupContextOf,
  agentConnectionVisibilityOf,
  canManageAgentConnection,
  countAgentConnectionsByStatusGroup,
  filterAgentConnections,
  hasAgentConnectionDriveAccess,
  hasAgentConnectionMailAccess,
  isAgentConnectionStatusGroup,
  parseAgentConnectionLevels,
} from "./agent-connection-format";
import {
  AGENT_CONNECTIONS_PAGE_SURFACE,
  type AgentConnectionDriveSelection,
  type AgentConnectionLevelsRequest,
  type AgentConnectionReconnectRequest,
  type AgentConnectionsOAuthAdapter,
  type AgentConnectReturn,
  isAgentConnectCancelledReason,
  parsePendingAgentConnect,
  resolveAgentConnectReturn,
} from "./agent-connection-oauth";
import type { AgentConnectionsApi } from "./agent-connections-api";
import { type AgentConnectionsChatBindings, AgentConnectionsProvider, type AgentConnectionsTexts, useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionsResponse, AgentConnectionSummary } from "./agent-connections-types";
import { agentConnectionChannelsOverviewOf, isAgentConnectionSlackBot } from "./agent-connection-slack";
import { isAgentConnectionDriveScopeAsked } from "./agent-connection-drive-scope";
import { AgentConnectionCard, AgentConnectionChannelsSummary } from "./AgentConnectionCard";
import { AgentConnectionDriveScopeDialog } from "./AgentConnectionDriveScopeDialog";
import { AgentConnectionDrivesDrawer } from "./AgentConnectionDrivesDrawer";
import { AgentConnectionLevelsDrawer } from "./AgentConnectionLevelsDrawer";
import { AgentConnectionMailSignatureDrawer } from "./mail-signatures/AgentConnectionMailSignatureDrawer";
import { AgentConnectionSharingDialog } from "./AgentConnectionSharingDialog";
import { type AgentConnectionSlackChatView, AgentConnectionSlackDetail, type AgentConnectionSlackTab } from "./AgentConnectionSlackDetail";
import { ConnectGoogleDialog, ConnectImapDialog, ConnectSlackDialog } from "./ConnectDialogs";
import { type AgentConnectionLogos, ProviderMark } from "./connection-logos";
import {
  AddConnectionMenu,
  AGENT_CONNECT_PROVIDERS,
  type AgentConnectionActionHandlers,
  AgentConnectionActionsMenu,
  AgentConnectionName,
  AgentConnectionRelativeTime,
  AgentConnectionStatusBadge,
  AgentConnectionVisibilityBadge,
  type AgentConnectProvider,
  CapabilityLevelChips,
} from "./connection-parts";
import { useAgentConnect } from "./use-agent-connect";

/** The URL state of the panel: the status quick filter and the search. */
export const AGENT_CONNECTIONS_URL_KEYS = ["status", "q"] as const;

const EMPTY_CONNECTIONS: AgentConnectionSummary[] = [];

/** The parts of the panel, for a host frame that places them itself (`AgentConnectionsPanelProps.renderFrame`). */
export interface AgentConnectionsPanelParts {
  /** "Add connection" with the providers; `size` as the place needs it. */
  addMenu: (size: "sm" | "default") => ReactNode;
  /** The result of a provider's return (connected, renewed, merged, refused), `null` without one. */
  banner: ReactNode;
  /** The status quick filters, `null` without a connection. */
  filters: ReactNode;
  /** Search and the view toggle. */
  toolbar: ReactNode;
  /** The connections as tiles or table rows, with their loading, empty and error states. */
  body: ReactNode;
  /** The dialogs and drawers; they render nothing while closed. */
  overlays: ReactNode;
}

export interface AgentConnectionsPanelProps {
  /** `createAgentConnectionsApi(…)` of the host. */
  api: AgentConnectionsApi;
  /** The signed-in account: its own connections are the ones it may change. */
  accountId: number | string | null;
  /** False: every control that changes something is off. Default true. */
  writesAllowed?: boolean;
  /** `all` (default): every connection the account sees; `manageable`: only the ones it may change. */
  scope?: AgentConnectionsScope;
  /** The providers the add menu offers, in this order. Default: Google, IMAP/SMTP, Slack (the system right). */
  connectProviders?: readonly AgentConnectProvider[];
  /**
   * The way to a provider and back (storage, address, navigation). Without it the OAuth connects are off: the add menu
   * offers no OAuth provider and no connection reconnects or asks for more scopes.
   */
  oauth?: AgentConnectionsOAuthAdapter | null;
  /**
   * Which panel this is on the way back from a provider: a connect started here is stored with it, and only a panel
   * of the same surface shows its result. Default: the page of the connections.
   */
  surface?: string;
  /** The host's words: the agent's name, what "shared" means here. */
  texts?: AgentConnectionsTexts;
  /** Marks of providers and products beside the package's (Google, Slack). */
  logos?: AgentConnectionLogos;
  /** Search and status filter in the host's URL; default: in the panel's own state. */
  urlStateAdapter?: UrlStateAdapter;
  /** Tiles or table, when the host keeps the choice; default: the panel's own state, starting with tiles. */
  displayMode?: ListDisplayMode;
  onDisplayModeChange?: (displayMode: ListDisplayMode) => void;
  /** False: tiles only, no view toggle (a narrow column). Default true. */
  tableView?: boolean;
  /** A request to open the levels drawer of a connection (a deep link); handled once the list is loaded. */
  levelsRequest?: AgentConnectionLevelsRequest | null;
  onLevelsRequestHandled?: () => void;
  /**
   * A request to reconnect a connection (the deep link `?connection=<id>&reconnect=1`, e.g. "Reconnect" of a screen that
   * found the connection expired): once the list is loaded the panel scrolls to the connection and starts its
   * reconnect once; `onReconnectRequestHandled` then lets the host drop the parameters, so a reload does not start it
   * again.
   */
  reconnectRequest?: AgentConnectionReconnectRequest | null;
  onReconnectRequestHandled?: () => void;
  /**
   * Opens the agent's chat with a prefilled request to draft the signature of `address` from the sent mails (the
   * host's chat launcher; since 0.43.0). Left out: the signature drawer offers no "Let the agent design it".
   */
  onDraftSignatureWithAgent?: (connectionId: number, address: string) => void;
  /** False: no "Drives and folders" (a host that does not mount the drive routes). Default true. */
  driveRoots?: boolean;
  /** The connection whose drives and folders are open, when the host keeps it (the URL); with it pass the callback. */
  selectedDrive?: AgentConnectionDriveSelection | null;
  onSelectedDriveChange?: (selection: AgentConnectionDriveSelection | null) => void;
  /**
   * EXTENSION POINT (item search): true shows the search field in the picker of "Drives and folders" (folders and
   * shared drives by name, `GET connections/{id}/driveItems/search`). A host passes true once its backend mounts that
   * route; until then the picker only browses. Default false.
   */
  isItemSearchAvailable?: boolean;
  /**
   * EXTENSION POINT (shared drives): true shows the section "Shared drives" in the picker of "Drives and folders" (the
   * shared drives the account is a member of, `GET connections/{id}/driveItems?section=SHARED_DRIVES`). A host passes
   * true once its backend lists them; until then the picker offers the account's own drive and what was shared with
   * it. Default false.
   */
  isSharedDrivesSectionAvailable?: boolean;
  /**
   * False: no channel screens for the agent's Slack bot (a host whose backend does not answer the Slack routes yet).
   * Default true; the screens also need the hooks of the api (`useAgentConnectionSlackChannelsQuery`, since 0.32.0).
   */
  slackChannels?: boolean;
  /**
   * The Slack connection whose channels, people and log are open in place of the list, when the host keeps it (the
   * URL); with it pass the callback. `null` = the list.
   */
  selectedSlackConnectionId?: number | null;
  onSelectedSlackConnectionChange?: (connectionId: number | null) => void;
  /** The open tab of that view, when the host keeps it; default the view's own, starting with "channels". */
  slackTab?: AgentConnectionSlackTab;
  onSlackTabChange?: (tab: AgentConnectionSlackTab) => void;
  /**
   * The conversations of one channel or one conversation open in that view in place of its tabs, when the host keeps it
   * (the URL); with it pass the callback. `null` = the tabs.
   */
  slackChatView?: AgentConnectionSlackChatView | null;
  onSlackChatViewChange?: (view: AgentConnectionSlackChatView | null) => void;
  /** The host's route of one agent conversation: the link "Whole run" of a chat conversation. */
  buildConversationHref?: (aiConversationId: number) => string | null;
  /** A model's name in words in the chat conversation screens; default the stored name without its provider prefix. */
  describeModelName?: (modelName: string) => string | null;
  /** The read-only client of a chat conversation's transcript (`AgentConnectionsChatBindings.buildTranscriptClient`). */
  buildTranscriptClient?: AgentConnectionsChatBindings["buildTranscriptClient"];
  /** The selector of the host's mapping of the `--agents-*` colours around a transcript. */
  transcriptFrameAttributes?: AgentConnectionsChatBindings["transcriptFrameAttributes"];
  /** Places the parts itself (a page puts the add menu into its header). Default: stacked, the add menu above the list. */
  renderFrame?: (parts: AgentConnectionsPanelParts) => ReactNode;
  className?: string;
}

interface NameEditRequest {
  connectionId: number;
  suggestedName: string | null;
  requestKey: number;
}

const LastUsedCell = ({ lastUsedAt }: { lastUsedAt: string | null | undefined }) => {
  const { t } = useTranslate();
  return (
    <span className="text-sm whitespace-nowrap text-muted-foreground">
      <AgentConnectionRelativeTime value={lastUsedAt} fallback={t("never", { context: "agent-connection-last-used" })} />
    </span>
  );
};

interface PanelContentProps extends Pick<
  AgentConnectionsPanelProps,
  "scope" | "connectProviders" | "urlStateAdapter" | "displayMode" | "onDisplayModeChange" | "tableView" | "levelsRequest" | "onLevelsRequestHandled" | "reconnectRequest" | "onReconnectRequestHandled" | "driveRoots" | "selectedDrive" | "onSelectedDriveChange" | "isItemSearchAvailable" | "isSharedDrivesSectionAvailable" | "slackChannels" | "selectedSlackConnectionId" | "onSelectedSlackConnectionChange" | "slackTab" | "onSlackTabChange" | "slackChatView" | "onSlackChatViewChange" | "renderFrame" | "className" | "onDraftSignatureWithAgent"
> {
  connections: AgentConnectionSummary[];
  channelsOverviews: AgentConnectionsResponse["channelsOverviews"];
  connectableProviders: readonly string[];
  isLoading: boolean;
  isSuccess: boolean;
  loadError: unknown;
}

const PanelContent = ({
  connections,
  connectableProviders,
  isLoading,
  isSuccess,
  loadError,
  scope = "all",
  connectProviders = AGENT_CONNECT_PROVIDERS,
  urlStateAdapter,
  displayMode: hostDisplayMode,
  onDisplayModeChange,
  tableView = true,
  levelsRequest: hostLevelsRequest = null,
  onLevelsRequestHandled,
  reconnectRequest = null,
  onReconnectRequestHandled,
  driveRoots = true,
  selectedDrive: hostSelectedDrive,
  onSelectedDriveChange,
  isItemSearchAvailable = false,
  isSharedDrivesSectionAvailable = false,
  slackChannels = true,
  selectedSlackConnectionId: hostSelectedSlackConnectionId,
  onSelectedSlackConnectionChange,
  slackTab,
  onSlackTabChange,
  slackChatView,
  onSlackChatViewChange,
  channelsOverviews,
  renderFrame,
  className,
  onDraftSignatureWithAgent,
}: PanelContentProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed, viewer, sharedAgentSpaceId, texts, oauth, surface } = useAgentConnectionsContext();
  const agentName = texts.agentName;
  const memory = useMemoryUrlState();
  const listState = useUrlListState(AGENT_CONNECTIONS_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, uncounted: ["status", "q"] });
  const { values, debounced, setValue } = listState;
  const [ownDisplayMode, setOwnDisplayMode] = useState<ListDisplayMode>("grid");
  const displayMode: ListDisplayMode = !tableView ? "grid" : (hostDisplayMode ?? ownDisplayMode);
  const setDisplayMode = (mode: ListDisplayMode) => {
    setOwnDisplayMode(mode);
    onDisplayModeChange?.(mode);
  };

  const [connectProvider, setConnectProvider] = useState<AgentConnectProvider | null>(null);
  const [levelsRequest, setLevelsRequest] = useState<AgentConnectionLevelsRequest | null>(null);
  const setLevelsId = (connectionId: number | null) => setLevelsRequest(connectionId === null ? null : { connectionId, preset: null });
  const [sharingId, setSharingId] = useState<number | null>(null);
  const [signatureConnectionId, setSignatureConnectionId] = useState<number | null>(null);
  const [nameEditRequest, setNameEditRequest] = useState<NameEditRequest | null>(null);
  const [ownSelectedDrive, setOwnSelectedDrive] = useState<AgentConnectionDriveSelection | null>(null);
  const selectedDrive = !driveRoots ? null : hostSelectedDrive !== undefined ? hostSelectedDrive : ownSelectedDrive;
  const setSelectedDrive = (selection: AgentConnectionDriveSelection | null) => {
    setOwnSelectedDrive(selection);
    onSelectedDriveChange?.(selection);
  };
  // the channel screens of the agent's Slack bot need the host's switch and the hooks of the api
  const isSlackAvailable = slackChannels && api.useAgentConnectionSlackChannelsQuery !== undefined;
  const [ownSelectedSlackConnectionId, setOwnSelectedSlackConnectionId] = useState<number | null>(null);
  const selectedSlackConnectionId = !isSlackAvailable ? null : hostSelectedSlackConnectionId !== undefined ? hostSelectedSlackConnectionId : ownSelectedSlackConnectionId;
  const setSelectedSlackConnectionId = (connectionId: number | null) => {
    setOwnSelectedSlackConnectionId(connectionId);
    onSelectedSlackConnectionChange?.(connectionId);
  };
  const channelsOverviewOf = (connection: AgentConnectionSummary) => (isAgentConnectionSlackBot(connection) ? agentConnectionChannelsOverviewOf({ channelsOverviews }, connection.connectionId) : null);
  const findConnection = (connectionId: number | null) => connections.find((connection) => connection.connectionId === connectionId) ?? null;
  // "What may the agent see?" of a drive connection, and the picker request it leaves when "Certain areas" was saved
  const [scopeConnectionId, setScopeConnectionId] = useState<number | null>(null);
  const [pickerRequest, setPickerRequest] = useState<number | null>(null);

  const [disconnect] = api.useDisconnectAgentConnectionMutation();
  const connect = useAgentConnect();
  const isOAuthAvailable = oauth !== null;

  // ---- the way back from the provider: read once, by the panel of the surface that started the connect
  const [connectReturn, setConnectReturn] = useState<AgentConnectReturn | null>(null);
  const returnParameters = oauth?.returnParameters ?? null;
  const returnConnected = returnParameters?.connected ?? null;
  const returnConnectError = returnParameters?.connectError ?? null;
  const hasReturn = returnParameters !== null;
  const readReturnOf = useRef<string | null>(null);
  useEffect(() => {
    if (oauth === null || !hasReturn) return;
    const signature = `${returnConnected ?? ""}|${returnConnectError ?? ""}`;
    if (readReturnOf.current === signature) return;
    const pending = parsePendingAgentConnect(oauth.readPending());
    if ((pending?.surface ?? AGENT_CONNECTIONS_PAGE_SURFACE) !== surface) return;
    readReturnOf.current = signature;
    oauth.writePending(null);
    setConnectReturn(resolveAgentConnectReturn({ connected: returnConnected, connectError: returnConnectError }, pending));
    oauth.clearReturnParameters();
  }, [oauth, hasReturn, returnConnected, returnConnectError, surface]);

  // A new drive connection asks at once what the agent may see (once per return; the list must know the connection)
  const askedScopeOf = useRef<number | null>(null);
  useEffect(() => {
    if (!driveRoots || !isSuccess || connectReturn?.kind !== "connected" || askedScopeOf.current === connectReturn.connectionId) return;
    const connected = connections.find((connection) => connection.connectionId === connectReturn.connectionId) ?? null;
    if (connected === null || !isAgentConnectionDriveScopeAsked(connected) || !canManageAgentConnection(connected, viewer)) return;
    askedScopeOf.current = connectReturn.connectionId;
    setScopeConnectionId(connectReturn.connectionId);
  }, [driveRoots, isSuccess, connectReturn, connections, viewer]);

  // A levels request of the host (the chat's deep link): the drawer of that connection with the suggestion, once the
  // list is there; then the host drops the request.
  useEffect(() => {
    if (!isSuccess || hostLevelsRequest === null) return;
    onLevelsRequestHandled?.();
    if (connections.some((connection) => connection.connectionId === hostLevelsRequest.connectionId)) setLevelsRequest(hostLevelsRequest);
    else notify.error(t("This connection is not in your list."));
  }, [isSuccess, hostLevelsRequest, connections, onLevelsRequestHandled, t]);

  // ---- rights and actions
  const canManage = (connection: AgentConnectionSummary): boolean => canManageAgentConnection(connection, viewer);

  const requestRename = useCallback((connectionId: number, suggestedName: string | null) => {
    setNameEditRequest({ connectionId, suggestedName, requestKey: Date.now() });
  }, []);
  const clearNameEditRequest = useCallback(() => setNameEditRequest(null), []);

  const handleDisconnect = async (connection: AgentConnectionSummary) => {
    if (!writesAllowed) return;
    const confirmed = await confirm({
      title: t("Disconnect %name%?", { replacements: { name: connection.name ?? "" } }),
      description: t("%agentName% loses access at once. The access is revoked at the provider and the stored keys are deleted.", { replacements: { agentName } }),
      confirmLabel: t("Disconnect", { context: "agent-connection" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await disconnect({ connectionId: connection.connectionId }).unwrap();
      notify.success(t("Connection disconnected"));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The connection could not be disconnected")));
    }
  };

  const handleReconnect = async (connection: AgentConnectionSummary) => {
    if (!writesAllowed) return;
    try {
      await connect.start({
        provider: "GOOGLE",
        displayName: connection.name ?? "",
        capabilities: parseAgentConnectionLevels(connection.levels).map((entry) => entry.capability),
        visibility: agentConnectionVisibilityOf(connection),
        targetAgentSpaceId: sharedAgentSpaceId,
        reconnectOf: connection.connectionId,
      });
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("Google could not be connected")));
    }
  };

  // A reconnect request of the host (the deep link `?connection=<id>&reconnect=1`): once the list is there, scroll to
  // the connection and start its reconnect once; the host then drops the parameters (a reload starts nothing).
  const startedReconnectOf = useRef<number | null>(null);
  useEffect(() => {
    if (!isSuccess || reconnectRequest === null || startedReconnectOf.current === reconnectRequest.connectionId) return;
    startedReconnectOf.current = reconnectRequest.connectionId;
    onReconnectRequestHandled?.();
    const connection = connections.find((candidate) => candidate.connectionId === reconnectRequest.connectionId) ?? null;
    if (connection === null) {
      notify.error(t("This connection is not in your list."));
      return;
    }
    if (typeof document !== "undefined") document.querySelector(`[data-connection-id="${connection.connectionId}"]`)?.scrollIntoView?.({ block: "center", behavior: "smooth" });
    if (!writesAllowed || !canManageAgentConnection(connection, viewer) || connection.provider !== "GOOGLE" || !isOAuthAvailable) {
      notify.error(t("This connection cannot be reconnected here."));
      return;
    }
    void handleReconnect(connection);
    // handleReconnect is a plain function of this render; the request and the list decide when it runs
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isSuccess, reconnectRequest, connections, onReconnectRequestHandled, writesAllowed, viewer, isOAuthAvailable, t]);

  const handlersFor = (connection: AgentConnectionSummary): AgentConnectionActionHandlers => ({
    onChangeLevels: () => setLevelsId(connection.connectionId),
    onChangeSharing: () => setSharingId(connection.connectionId),
    onRename: () => requestRename(connection.connectionId, null),
    onReconnect: connection.provider === "GOOGLE" && isOAuthAvailable ? () => void handleReconnect(connection) : undefined,
    onOpenDrives: driveRoots && hasAgentConnectionDriveAccess(connection) ? () => setSelectedDrive({ connectionId: connection.connectionId, driveRootId: null }) : undefined,
    onOpenChannels: isSlackAvailable && isAgentConnectionSlackBot(connection) ? () => setSelectedSlackConnectionId(connection.connectionId) : undefined,
    onOpenSignature: api.useAgentConnectionMailSignaturesQuery !== undefined && hasAgentConnectionMailAccess(connection) ? () => setSignatureConnectionId(connection.connectionId) : undefined,
    onDisconnect: () => void handleDisconnect(connection),
  });

  const editRequestFor = (connection: AgentConnectionSummary) => (nameEditRequest !== null && nameEditRequest.connectionId === connection.connectionId ? nameEditRequest : null);

  // ---- filters (client side: an account has a handful of connections)
  const statusFilter = isAgentConnectionStatusGroup(values.status) ? values.status : "";
  const scopedConnections = useMemo(() => agentConnectionsOfScope(connections, scope, viewer), [connections, scope, viewer]);
  const countByGroup = useMemo(() => countAgentConnectionsByStatusGroup(scopedConnections), [scopedConnections]);
  const shownConnections = useMemo(
    () => filterAgentConnections(connections, { scope, statusGroup: statusFilter, searchTerm: debounced.q }, viewer),
    [connections, scope, statusFilter, debounced.q, viewer],
  );

  const offeredProviders = isOAuthAvailable ? connectProviders : connectProviders.filter((provider) => provider !== "GOOGLE");
  const addMenu = (size: "sm" | "default") => (
    <AddConnectionMenu providers={offeredProviders} connectableProviders={connectableProviders} disabled={!writesAllowed || !isSuccess} onChoose={setConnectProvider} size={size} />
  );

  const columns: EntityListColumn<AgentConnectionSummary>[] = [
    { id: "provider", header: <span className="sr-only">{t("Provider")}</span>, cell: (connection) => <ProviderMark provider={connection.provider} size="sm" />, className: "w-14" },
    {
      id: "name",
      header: t("Name", { context: "column-header" }),
      cell: (connection) => (
        <AgentConnectionName
          connectionId={connection.connectionId}
          name={agentConnectionNameOf(connection)}
          canRename={canManage(connection) && connection.status !== "REVOKED"}
          editRequest={editRequestFor(connection)}
          onEditRequestHandled={clearNameEditRequest}
          size="sm"
        />
      ),
      className: "min-w-56",
    },
    {
      id: "account",
      header: t("Account", { context: "agent-connection" }),
      cell: (connection) => (
        <span className="block min-w-0">
          <span className="block text-sm">{connection.externalAddress ?? "—"}</span>
          <AgentConnectionChannelsSummary overview={channelsOverviewOf(connection)} className="text-xs" />
        </span>
      ),
      className: "min-w-48",
    },
    { id: "providerName", header: t("Provider"), cell: (connection) => <span className="text-sm text-muted-foreground">{agentConnectionProviderName(connection.provider)}</span> },
    {
      id: "levels",
      header: t("Levels", { context: "agent-connection" }),
      cell: (connection) => <CapabilityLevelChips provider={connection.provider} levels={agentConnectionLevelsWithCeilingsOf(connection)} compact />,
      className: "min-w-80",
    },
    { id: "visibility", header: t("Visible to", { context: "agent-connection" }), cell: (connection) => <AgentConnectionVisibilityBadge visibility={connection.visibility} /> },
    { id: "status", header: t("Status"), cell: (connection) => <AgentConnectionStatusBadge status={connection.status} /> },
    { id: "lastUsed", header: t("Last used"), cell: (connection) => <LastUsedCell lastUsedAt={connection.lastUsedAt} /> },
    {
      id: "actions",
      header: <span className="sr-only">{t("Actions")}</span>,
      className: "w-14 text-right",
      cell: (connection) =>
        canManage(connection) && connection.status !== "REVOKED" ? (
          <div className="flex justify-end">
            <AgentConnectionActionsMenu name={connection.name ?? ""} {...handlersFor(connection)} />
          </div>
        ) : null,
    },
  ];

  const returnedConnection = connectReturn !== null && connectReturn.kind !== "error" ? findConnection(connectReturn.connectionId) : null;
  const returnedName = returnedConnection?.name ?? "";
  // The callback's rare refusal after the consent: the started connection exists (connected), only the share failed.
  const startedConnection = connectReturn?.kind === "error" ? findConnection(connectReturn.startedConnectionId) : null;
  const connectedButNotShared = startedConnection?.status === "CONNECTED" ? startedConnection : null;
  const hideBanner = <StatusCalloutAction onClick={() => setConnectReturn(null)}>{t("Hide")}</StatusCalloutAction>;

  const banner =
    connectReturn === null ? null : connectReturn.kind === "extensionRefused" ? (
      <StatusCallout
        tone="warning"
        title={t("Google did not grant everything")}
        description={connectReturn.reason}
        actions={
          <StatusCalloutAction
            onClick={() => {
              setLevelsId(connectReturn.connectionId);
              setConnectReturn(null);
            }}
            disabled={!writesAllowed}
          >
            {t("Change levels")}
          </StatusCalloutAction>
        }
      />
    ) : connectReturn.kind === "error" && connectedButNotShared !== null ? (
      <StatusCallout
        tone="warning"
        title={t("Connected as “%name%”, but not shared", { replacements: { name: connectedButNotShared.name ?? "" } })}
        description={connectReturn.reason}
        actions={
          <StatusCalloutAction
            onClick={() => {
              setSharingId(connectedButNotShared.connectionId);
              setConnectReturn(null);
            }}
            disabled={!writesAllowed}
          >
            {t("Sharing", { context: "agent-connection" })}
          </StatusCalloutAction>
        }
      />
    ) : connectReturn.kind === "error" ? (
      <StatusCallout
        tone="destructive"
        title={t("Google could not be connected")}
        description={isAgentConnectCancelledReason(connectReturn.reason) ? t("The consent at Google was cancelled.") : connectReturn.reason}
        actions={hideBanner}
      />
    ) : connectReturn.kind === "merged" ? (
      <StatusCallout
        tone="info"
        title={t("Already connected as “%name%”", { replacements: { name: returnedName } })}
        description={
          connectReturn.typedName !== "" && connectReturn.typedName !== returnedName
            ? t("Google confirmed the account again: the permissions are updated. Name and levels stay; the name you typed (“%typed%”) was not used.", { replacements: { typed: connectReturn.typedName } })
            : t("Google confirmed the account again: the permissions are updated. Name and levels stay.")
        }
        actions={
          <StatusCalloutAction
            onClick={() => {
              requestRename(connectReturn.connectionId, connectReturn.typedName !== "" ? connectReturn.typedName : null);
              setConnectReturn(null);
            }}
            disabled={!writesAllowed || returnedConnection === null}
          >
            {connectReturn.typedName !== "" && connectReturn.typedName !== returnedName ? t("Rename to “%typed%”", { replacements: { typed: connectReturn.typedName } }) : t("Rename", { context: "agent-connection" })}
          </StatusCalloutAction>
        }
      />
    ) : (
      <StatusCallout
        tone="success"
        title={connectReturn.kind === "extended" ? t("Permissions extended") : connectReturn.kind === "renewed" ? t("Access renewed") : t("Google account connected")}
        description={
          connectReturn.kind === "extended"
            ? t("Google confirmed the new permissions; %agentName% works with the new levels of “%name%”.", { replacements: { agentName, name: returnedName } })
            : connectReturn.kind === "renewed"
              ? t("%agentName% can use “%name%” again.", { replacements: { agentName, name: returnedName } })
              : t("%agentName% starts with read access. Raise the levels under “Change levels”.", { replacements: { agentName } })
        }
        actions={hideBanner}
      />
    );

  const filters =
    scopedConnections.length > 0 ? (
      <QuickFilterPills
        aria-label={t("Status quick filters")}
        allLabel={t("All (%count%)", { replacements: { count: scopedConnections.length } })}
        translate={false}
        size="sm"
        options={AGENT_CONNECTION_STATUS_GROUPS.filter((group) => countByGroup[group] > 0 || group === statusFilter).map((group) => ({
          value: group,
          label: t(AGENT_CONNECTION_STATUS_GROUP_LABEL[group], { context: agentConnectionStatusGroupContextOf(group) }),
          count: countByGroup[group],
        }))}
        value={statusFilter}
        onChange={(value) => setValue("status", value)}
      />
    ) : null;

  const toolbar = (
    <EntityListToolbar
      search={{ value: values.q, onChange: (value) => setValue("q", value), placeholder: t("Search by name or account…"), "aria-label": t("Search connections") }}
      activeFilterCount={listState.activeFilterCount}
      onClearFilters={listState.clear}
      viewToggle={tableView ? <EntityListViewToggle displayMode={displayMode} onDisplayModeChange={(mode) => setDisplayMode(mode)} /> : undefined}
    />
  );

  const slackConnection = selectedSlackConnectionId !== null && isSuccess ? findConnection(selectedSlackConnectionId) : null;
  const listBody = (
    <EntityListBody
      displayMode={displayMode}
      renderCard={({ item, rowKey }) => (
        <AgentConnectionCard
          connection={item}
          rowKey={rowKey}
          canManage={canManage(item)}
          handlers={handlersFor(item)}
          nameEditRequest={editRequestFor(item)}
          onNameEditRequestHandled={clearNameEditRequest}
          channelsOverview={channelsOverviewOf(item)}
        />
      )}
      columns={columns}
      items={shownConnections}
      getRowKey={(connection) => String(connection.connectionId)}
      isLoading={isLoading}
      emptyMessage={t("No connections yet. Connect your Google account so %agentName% can read your mail, calendar, contacts and files for you.", { replacements: { agentName } })}
      emptyIcon={<Plug className="size-8 text-muted-foreground" aria-hidden />}
      emptyAction={addMenu("sm")}
      noResultsMessage={t("No connection matches.")}
      isSearchActive={listState.isActive}
      onClearSearch={listState.clear}
      loadingMessage={t("Loading connections")}
      error={loadError !== undefined ? toFormSubmitError(loadError, t("The connections could not be loaded")).message : undefined}
    />
  );
  // the Slack bot's channels, people and log in place of the list
  const body =
    slackConnection !== null && canManage(slackConnection) ? (
      <AgentConnectionSlackDetail
        connection={slackConnection}
        tab={slackTab}
        onTabChange={onSlackTabChange}
        chatView={slackChatView}
        onChatViewChange={onSlackChatViewChange}
        onBack={() => setSelectedSlackConnectionId(null)}
      />
    ) : (
      listBody
    );

  const drivesConnection = selectedDrive !== null && isSuccess ? findConnection(selectedDrive.connectionId) : null;
  const overlays = (
    <>
      <ConnectGoogleDialog open={connectProvider === "GOOGLE"} onOpenChange={(open) => setConnectProvider(open ? "GOOGLE" : null)} />
      <ConnectImapDialog open={connectProvider === "IMAP"} onOpenChange={(open) => setConnectProvider(open ? "IMAP" : null)} />
      <ConnectSlackDialog open={connectProvider === "SLACK"} onOpenChange={(open) => setConnectProvider(open ? "SLACK" : null)} />
      <AgentConnectionLevelsDrawer connection={findConnection(levelsRequest?.connectionId ?? null)} preset={levelsRequest?.preset ?? null} onClose={() => setLevelsRequest(null)} />
      <AgentConnectionSharingDialog connection={findConnection(sharingId)} onClose={() => setSharingId(null)} />
      <AgentConnectionMailSignatureDrawer
        connection={findConnection(signatureConnectionId)}
        onClose={() => setSignatureConnectionId(null)}
        onAskAgentToDesign={onDraftSignatureWithAgent}
        onGrantSignaturePermission={(() => {
          const signatureConnection = findConnection(signatureConnectionId);
          return signatureConnection !== null && signatureConnection.provider === "GOOGLE" && isOAuthAvailable ? () => void handleReconnect(signatureConnection) : undefined;
        })()}
      />
      {driveRoots && (
        <AgentConnectionDrivesDrawer
          connection={drivesConnection}
          connections={connections}
          highlightedDriveRootId={selectedDrive?.driveRootId ?? null}
          isItemSearchAvailable={isItemSearchAvailable}
          isSharedDrivesSectionAvailable={isSharedDrivesSectionAvailable}
          onOpenScope={drivesConnection !== null ? () => setScopeConnectionId(drivesConnection.connectionId) : undefined}
          pickerRequest={pickerRequest}
          onClose={() => setSelectedDrive(null)}
        />
      )}
      {driveRoots && (
        <AgentConnectionDriveScopeDialog
          connection={isSuccess ? findConnection(scopeConnectionId) : null}
          onPickAreas={(connectionId) => {
            setSelectedDrive({ connectionId, driveRootId: null });
            setPickerRequest(Date.now());
          }}
          onClose={() => setScopeConnectionId(null)}
        />
      )}
    </>
  );

  // a selected drive of the host (a deep link) that is not in the list: say so once and drop it
  const hostSelectedConnectionId = hostSelectedDrive?.connectionId ?? null;
  useEffect(() => {
    if (!isSuccess || hostSelectedConnectionId === null || !driveRoots) return;
    if (connections.some((connection) => connection.connectionId === hostSelectedConnectionId)) return;
    notify.error(t("This connection is not in your list."));
    onSelectedDriveChange?.(null);
  }, [isSuccess, hostSelectedConnectionId, driveRoots, connections, onSelectedDriveChange, t]);

  // a selected Slack connection of the host (a deep link) that is not in the list or not manageable: say so once and drop it
  useEffect(() => {
    if (!isSuccess || !isSlackAvailable || hostSelectedSlackConnectionId === undefined || hostSelectedSlackConnectionId === null) return;
    const selected = connections.find((connection) => connection.connectionId === hostSelectedSlackConnectionId) ?? null;
    if (selected !== null && isAgentConnectionSlackBot(selected) && canManageAgentConnection(selected, viewer)) return;
    notify.error(t("This connection is not in your list."));
    onSelectedSlackConnectionChange?.(null);
  }, [isSuccess, isSlackAvailable, hostSelectedSlackConnectionId, connections, viewer, onSelectedSlackConnectionChange, t]);

  const isSlackDetailOpen = slackConnection !== null && body !== listBody;
  const parts: AgentConnectionsPanelParts = { addMenu, banner, filters: isSlackDetailOpen ? null : filters, toolbar: isSlackDetailOpen ? null : toolbar, body, overlays };
  if (renderFrame) return <>{renderFrame(parts)}</>;
  if (isSlackDetailOpen) {
    return (
      <div className={cn("flex min-w-0 flex-col gap-3", className)} data-slot="agent-connections-panel">
        {banner}
        {body}
        {overlays}
      </div>
    );
  }
  return (
    <div className={cn("flex min-w-0 flex-col gap-3", className)} data-slot="agent-connections-panel">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="min-w-0">{filters}</div>
        <div className="ml-auto shrink-0">{addMenu("sm")}</div>
      </div>
      {banner}
      <EntityListCard label={t("Connections")} toolbar={toolbar}>
        {body}
      </EntityListCard>
      {overlays}
    </div>
  );
};

/**
 * The connections of the signed-in account as one embeddable block, without a page header: the accounts the agent
 * works with for it (`GET connections`: its own, the ones released to a space it belongs to, and with the system right
 * the agent's system connections), as tiles (default; the provider's mark is the identity) or as a table. Quick
 * filters by status, search by name and account. "Add connection" connects Google (consent), an IMAP/SMTP mailbox or
 * the agent's Slack bot; per connection: rename in place, levels and visibility, sharing, the drives and folders of a
 * drive connection, the channels, linked people and log of the agent's Slack bot (in place of the list), reconnect,
 * disconnect. What the account may not change has no control: the rights are the server's
 * (`canManageAgentConnection` mirrors them), the panel only hides what the server would refuse.
 *
 * The same block serves a page (`AgentConnectionsScreen`) and a column of a dialog (~640 px). A provider's return
 * lands on one route of the host; the panel whose `surface` started the connect shows the result (a new connection, a
 * renewed one, a consent merged into an existing connection, a refusal, a connection the server could not share),
 * wherever it is mounted, and then removes the return parameters through the adapter.
 */
export const AgentConnectionsPanel = ({ api, accountId, writesAllowed = true, oauth = null, surface = AGENT_CONNECTIONS_PAGE_SURFACE, texts, logos, buildConversationHref, describeModelName, buildTranscriptClient, transcriptFrameAttributes, ...content }: AgentConnectionsPanelProps) => {
  const query = api.useAgentConnectionsQuery();
  const chat = useMemo(
    (): AgentConnectionsChatBindings => ({ buildConversationHref, describeModelName, buildTranscriptClient, transcriptFrameAttributes }),
    [buildConversationHref, describeModelName, buildTranscriptClient, transcriptFrameAttributes],
  );
  const connections = query.data?.connections ?? EMPTY_CONNECTIONS;
  const viewer = useMemo(() => ({ accountId, mayManageSystemConnections: query.data?.mayManageSystemConnections ?? false }), [accountId, query.data?.mayManageSystemConnections]);
  return (
    <AgentConnectionsProvider api={api} writesAllowed={writesAllowed} viewer={viewer} sharedAgentSpaceId={query.data?.shareableAgentSpaceIds?.[0] ?? null} texts={texts} logos={logos} oauth={oauth} surface={surface} chat={chat}>
      <PanelContent
        {...content}
        connections={connections}
        channelsOverviews={query.data?.channelsOverviews}
        connectableProviders={query.data?.connectableProviders ?? []}
        isLoading={query.isLoading}
        isSuccess={query.isSuccess}
        loadError={query.isError ? query.error : undefined}
      />
    </AgentConnectionsProvider>
  );
};
