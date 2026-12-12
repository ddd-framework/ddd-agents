import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EntityListBody, type EntityListColumn, EntityListToolbar, EntityListViewToggle } from "@mgamadeus/ddd-admin-ui/list";
import { type ListDisplayMode, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityListPage, EntityTabs, PageToolbar, StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight, Hand, Plug, Users } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useRef, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import {
  AGENT_CONNECTION_CAPABILITY_CONTEXT,
  AGENT_CONNECTION_CAPABILITY_LABEL,
  AGENT_CONNECTION_LEVEL_CONTEXT,
  agentConnectionLevelLabelKeyOf,
  agentConnectionLevelsWithCeilingsOf,
  agentConnectionNameOf,
} from "../agent-connection-format";
import { AGENT_CONNECTIONS_PAGE_SURFACE, type AgentConnectReturn, isAgentConnectCancelledReason, parsePendingAgentConnect, resolveAgentConnectReturn } from "../agent-connection-oauth";
import { agentConnectionChannelsOverviewOf, isAgentConnectionSlackBot } from "../agent-connection-slack";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionProfile, AgentConnectionPurpose, AgentConnectionsResponse, AgentConnectionSummary } from "../agent-connections-types";
import { AgentConnectionChannelsSummary } from "../AgentConnectionChannelsSummary";
import { ConnectGoogleDialog, ConnectImapDialog, ConnectSlackDialog } from "../ConnectDialogs";
import { CapabilityIcon, ProviderMark } from "../connection-logos";
import { AddConnectionMenu, AGENT_CONNECT_PROVIDERS, AgentConnectionRelativeTime, AgentConnectionStatusBadge, type AgentConnectProvider, CapabilityLevelChips } from "../connection-parts";
import { AGENT_CONNECTION_OWNER_PLACE_KEY, agentConnectionPlacesOf } from "../permissions/agent-connection-permissions-values";
import { AgentConnectionPermissionHistory } from "../permissions/AgentConnectionPermissionHistory";
import { LevelIcon, levelChipClassOf, usePermissionWords } from "../permissions/permission-parts";
import { type AgentConnectionPermissionsNavigation, PermissionsNavigationProvider } from "../permissions/permissions-navigation";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { AGENT_CONNECTIONS_LIST_TAB_LABEL } from "./agent-connection-account-texts";
import {
  type AgentConnectionsHrefs,
  type AgentConnectionsListTab,
  type AgentConnectionWhose,
  agentConnectionHrefOfPermissionsLocation,
  agentConnectionsHaveStandardChoice,
  agentConnectionsToConfirmOf,
  agentConnectionWhoseOf,
  agentConnectionWhoseRank,
  suggestedAgentConnectionPurposeOf,
} from "./agent-connection-account-values";
import { AgentConnectionStandardAccounts } from "./AgentConnectionStandardAccounts";
import { type AgentConnectionsHostProps, AgentConnectionsRoot } from "./AgentConnectionsRoot";


const CONNECTION_GRID_CLASS = "grid grid-cols-1 items-stretch gap-4 md:grid-cols-[repeat(auto-fill,minmax(320px,1fr))]";

export interface AgentConnectionsScreenProps extends AgentConnectionsHostProps {
  /** The host's addresses of the list and the account pages. */
  hrefs: AgentConnectionsHrefs;
  /** Navigates to an address of `hrefs` (a connect that returned opens the new account's page). */
  onNavigate: (href: string, options?: { replace?: boolean }) => void;
  /** The open tab (`?tab=`); default `accounts`. */
  tab?: AgentConnectionsListTab;
  title?: ReactNode;
  description?: ReactNode;
  /** The search term when the host keeps it (the URL); with it pass `onSearchChange`. */
  search?: string;
  onSearchChange?: (search: string) => void;
  /** Tiles or table, when the host keeps the choice. Default tiles. */
  displayMode?: ListDisplayMode;
  onDisplayModeChange?: (displayMode: ListDisplayMode) => void;
  /** The providers the connect menu offers. Default Google, IMAP/SMTP, Slack (system right). */
  connectProviders?: readonly AgentConnectProvider[];
}

/** "the agent's account" / "Ihrer" / … : whose the account is, on a tile. */
const useWhoseLabel = () => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  return (whose: AgentConnectionWhose, profile: AgentConnectionPermissionProfile | null): string => {
    switch (whose) {
      case "AGENT":
        return t("%agentName%'s account", { context: "agent-connection-account", replacements: { agentName } });
      case "TEAM":
        return t("Team account", { context: "agent-connection-account" });
      case "SHARED_BY_COLLEAGUE":
        return t("Shared by %owner%", { context: "agent-connection-account", replacements: { owner: profile?.ownerLabel ?? "" } });
      case "OPEN":
        return t("Still open", { context: "agent-connection-account" });
      default:
        return t("Yours", { context: "agent-connection-account" });
    }
  };
};

/** Who uses the account, in words: the teams it is shared with, or "Nur Sie" with the teams that get folders only. */
const useSharingLine = () => {
  const { t } = useTranslate();
  return (profile: AgentConnectionPermissionProfile | null): string | null => {
    if (profile === null) return null;
    const places = agentConnectionPlacesOf(profile).filter((place) => place.placeKey !== AGENT_CONNECTION_OWNER_PLACE_KEY && place.kind === "AGENT_SPACE");
    const shared = places.filter((place) => place.mode !== "NOT_RELEASED").map((place) => place.label ?? "");
    if (shared.length > 0) return shared.join(", ");
    const folderOnly = places.filter((place) => place.hasOnlyFolderReleases === true);
    if (folderOnly.length > 0) return t("Only you · folders for %teams%", { context: "agent-connection-account", replacements: { teams: folderOnly.map((place) => place.label ?? "").join(", ") } });
    return t("Only you", { context: "agent-connection-account" });
  };
};

/** The steps of an account, one row each: the capability on the left, its step as a chip on the right. */
const CapabilityLevelRows = ({ connection }: { connection: AgentConnectionSummary }) => {
  const { t } = useTranslate();
  const levels = agentConnectionLevelsWithCeilingsOf(connection);
  if (levels.length === 0) return null;
  return (
    <ul className="grid gap-1.5 border-t pt-3 text-sm" data-testid="agent-connection-tile-steps">
      {levels.map((entry) => (
        <li key={entry.capability} className="flex min-w-0 items-center gap-2" data-testid="agent-connection-capability">
          <CapabilityIcon provider={connection.provider} capability={entry.capability} className="size-4 shrink-0" />
          <span className="min-w-0 flex-1 truncate">{t(AGENT_CONNECTION_CAPABILITY_LABEL[entry.capability], { context: AGENT_CONNECTION_CAPABILITY_CONTEXT })}</span>
          <span className={cn("inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold", levelChipClassOf(entry.level))}>
            <LevelIcon level={entry.level} />
            {t(agentConnectionLevelLabelKeyOf(entry.level, entry.capability), { context: AGENT_CONNECTION_LEVEL_CONTEXT })}
          </span>
        </li>
      ))}
    </ul>
  );
};

interface TileProps {
  connection: AgentConnectionSummary;
  profile: AgentConnectionPermissionProfile | null;
  href: string;
  channelsOverview: ReturnType<typeof agentConnectionChannelsOverviewOf>;
}

/** One account as a tile: whose it is and its state, the mark, name and address, the steps, who uses it, when last. */
const AgentConnectionTile = ({ connection, profile, href, channelsOverview }: TileProps) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const whoseLabel = useWhoseLabel();
  const sharingLine = useSharingLine();
  const whose = agentConnectionWhoseOf(profile, connection);
  const sharing = sharingLine(profile);
  const isSlackBot = isAgentConnectionSlackBot(connection);
  return (
    <Link
      href={href}
      className="group flex h-full flex-col gap-3 rounded-2xl border bg-card p-4 shadow-xs outline-none transition-colors hover:border-foreground/30 focus-visible:ring-2 focus-visible:ring-ring"
      data-testid="agent-connection-tile"
      data-connection-id={connection.connectionId}
    >
      <span className="flex items-center gap-2 text-xs">
        <span className={cn("rounded-full px-2 py-0.5 font-semibold", whose === "OPEN" ? "bg-warning-soft text-warning" : "bg-muted text-foreground")}>{whoseLabel(whose, profile)}</span>
        <span className="ml-auto">
          <AgentConnectionStatusBadge status={connection.status} />
        </span>
      </span>
      <span className="flex items-center gap-3">
        <ProviderMark provider={connection.provider} />
        <span className="min-w-0">
          <span className="block truncate font-bold">{agentConnectionNameOf(connection)}</span>
          <span className="block truncate text-sm text-muted-foreground">{connection.externalAddress ?? ""}</span>
        </span>
      </span>
      <CapabilityLevelRows connection={connection} />
      {isSlackBot && <AgentConnectionChannelsSummary overview={channelsOverview} />}
      <span className="mt-auto flex items-center gap-2 border-t pt-3 text-xs text-muted-foreground">
        {sharing !== null && (
          <span className="flex min-w-0 items-center gap-1.5">
            <Users aria-hidden className="size-3.5 shrink-0" />
            <span className="truncate">{sharing}</span>
          </span>
        )}
        <span className="ml-auto shrink-0">
          <AgentConnectionRelativeTime value={connection.lastUsedAt} fallback={t("not used yet", { context: "agent-connection-account" })} />
        </span>
        <ChevronRight aria-hidden className="size-3.5 shrink-0 opacity-60 group-hover:opacity-100" />
      </span>
    </Link>
  );
};

/** Stands in for the confirm hook of an api without it (the notice then hides). */
const NO_CONFIRM_PURPOSES = (() => [() => ({ unwrap: () => Promise.reject(new Error("This server does not confirm purposes.")) }), { isLoading: false }]) as unknown as NonNullable<
  ReturnType<typeof useAgentConnectionsContext>["api"]["useConfirmAgentConnectionPurposesMutation"]
>;

/**
 * "Zwei Accounts von früher: Stimmt, wessen sie sind?": the accounts connected before the purposes, each
 * with the suggested answer in a select; one button confirms them all (C1, no level changes).
 */
const PurposeConfirmNotice = ({ profiles }: { profiles: AgentConnectionPermissionProfile[] }) => {
  const { t } = useTranslate();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const { agentName } = usePermissionWords();
  const [answers, setAnswers] = useState<Record<number, AgentConnectionPurpose>>({});
  const useConfirmPurposes = api.useConfirmAgentConnectionPurposesMutation ?? NO_CONFIRM_PURPOSES;
  const [confirmPurposes, state] = useConfirmPurposes();
  if (profiles.length === 0 || api.useConfirmAgentConnectionPurposesMutation === undefined) return null;
  const answerOf = (profile: AgentConnectionPermissionProfile): AgentConnectionPurpose => answers[profile.agentConnectionId] ?? suggestedAgentConnectionPurposeOf(profile);
  const confirmAll = async () => {
    try {
      await confirmPurposes({ confirmations: profiles.map((profile) => ({ connectionId: profile.agentConnectionId, purpose: answerOf(profile) })) }).unwrap();
      notify.success(t("Confirmed", { context: "agent-connection-account" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The answers could not be saved", { context: "agent-connection-account" })));
    }
  };
  const options: { value: AgentConnectionPurpose; label: string }[] = [
    { value: "AGENT", label: t("%agentName%'s account", { context: "agent-connection-account", replacements: { agentName } }) },
    { value: "PERSONAL", label: t("Mine", { context: "agent-connection-account" }) },
    { value: "TEAM", label: t("A team's", { context: "agent-connection-account" }) },
  ];
  return (
    <section className="grid gap-3 rounded-2xl bg-warning-soft p-4" data-testid="agent-connection-purpose-confirm">
      <p className="text-sm">
        <b>
          {profiles.length === 1
            ? t("One account from before: is it right whose it is?", { context: "agent-connection-account" })
            : t("%count% accounts from before: is it right whose they are?", { context: "agent-connection-account", replacements: { count: profiles.length } })}
        </b>{" "}
        {t("Nothing changes in the steps, only the answer is stored.", { context: "agent-connection-account" })}
      </p>
      <ul className="grid gap-2">
        {profiles.map((profile) => (
          <li key={profile.agentConnectionId} className="flex flex-wrap items-center gap-3">
            <ProviderMark provider={profile.provider} size="sm" />
            <span className="min-w-0 flex-[1_1_12rem]">
              <b className="block truncate text-sm">{profile.label}</b>
              <span className="block truncate text-xs text-muted-foreground">{profile.externalAddress ?? ""}</span>
            </span>
            <Select value={answerOf(profile)} onValueChange={(value) => setAnswers((current) => ({ ...current, [profile.agentConnectionId]: value as AgentConnectionPurpose }))}>
              <SelectTrigger className="h-8 w-48" aria-label={t("Whose account is %name%?", { context: "agent-connection-account", replacements: { name: profile.label ?? "" } })}>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {options.map((option) => (
                  <SelectItem key={option.value} value={option.value}>
                    {option.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </li>
        ))}
      </ul>
      <Button type="button" size="sm" className="w-fit" onClick={() => void confirmAll()} disabled={!writesAllowed || state.isLoading}>
        {profiles.length === 1 ? t("Confirm", { context: "agent-connection-account" }) : t("Confirm all", { context: "agent-connection-account" })}
      </Button>
    </section>
  );
};

/** "the agent was held back today": the latest refusals of today, each leading to its account's notice. */
const StoppedTodayNotice = ({ hrefs, nameOf }: { hrefs: AgentConnectionsHrefs; nameOf: (connectionId: number) => string }) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const { agentName, capabilityLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const today = new Date().toISOString().slice(0, 10);
  const query = permissionsApi.useChangesQuery({ kinds: ["REFUSED"], since: today, limit: 5 });
  const refusals = wireElementsOf(query.data?.changes).filter((change) => change.agentConnectionId != null);
  if (refusals.length === 0) return null;
  return (
    <section className="grid gap-1.5 rounded-2xl border bg-card p-4 text-sm shadow-xs" data-testid="agent-connections-stopped-today">
      <p className="flex items-center gap-2 font-bold">
        <Hand aria-hidden className="size-4" />
        {t("%agentName% was stopped today", { context: "agent-connection-account", replacements: { agentName } })}
      </p>
      <ul className="grid gap-1">
        {refusals.map((change) => (
          <li key={String(change.id)} className="flex flex-wrap gap-x-2">
            <span>
              {capabilityLabel(change.capability)} · {nameOf(change.agentConnectionId as number)}
              {change.placeLabel != null && change.placeLabel !== "" ? ` · ${change.placeLabel}` : ""}
            </span>
            <Link href={hrefs.account(change.agentConnectionId as number, "rights", { refusal: String(change.id) })} className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
              {t("Why?", { context: "agent-connection-account" })}
            </Link>
          </li>
        ))}
      </ul>
    </section>
  );
};

interface ListContentProps extends Omit<AgentConnectionsScreenProps, keyof AgentConnectionsHostProps> {
  response: AgentConnectionsResponse | undefined;
  isLoading: boolean;
  isSuccess: boolean;
  error: unknown;
}

const ListContent = ({
  response,
  isLoading,
  isSuccess,
  error,
  hrefs,
  onNavigate,
  tab = "accounts",
  title,
  description,
  search: hostSearch,
  onSearchChange,
  displayMode: hostDisplayMode,
  onDisplayModeChange,
  connectProviders = AGENT_CONNECT_PROVIDERS,
}: ListContentProps) => {
  const { t } = useTranslate();
  const { writesAllowed, viewer, oauth, surface } = useAgentConnectionsContext();
  const { agentName } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const permissionsQuery = permissionsApi.usePermissionsQuery();
  const profiles = useMemo(() => wireElementsOf(permissionsQuery.data?.profiles), [permissionsQuery.data]);
  const profileOf = (connectionId: number) => profiles.find((profile) => profile.agentConnectionId === connectionId) ?? null;
  const [ownSearch, setOwnSearch] = useState("");
  const search = hostSearch ?? ownSearch;
  const setSearch = (value: string) => {
    setOwnSearch(value);
    onSearchChange?.(value);
  };
  const [ownDisplayMode, setOwnDisplayMode] = useState<ListDisplayMode>("grid");
  const displayMode = hostDisplayMode ?? ownDisplayMode;
  const [connectProvider, setConnectProvider] = useState<AgentConnectProvider | null>(null);

  // the list never shows an account that is still signing in (C sweep)
  const connections = useMemo(() => (response?.connections ?? []).filter((connection) => connection.status !== "IN_PROGRESS"), [response]);
  const term = search.trim().toLowerCase();
  const matches = (connection: AgentConnectionSummary) => term === "" || [connection.name, connection.externalAddress, connection.provider].some((value) => (value ?? "").toLowerCase().includes(term));
  const ordered = useMemo(
    () =>
      [...connections].sort(
        (first, second) => agentConnectionWhoseRank(agentConnectionWhoseOf(profileOf(first.connectionId), first)) - agentConnectionWhoseRank(agentConnectionWhoseOf(profileOf(second.connectionId), second)),
      ),
    // profileOf reads profiles
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [connections, profiles],
  );
  const open = ordered.filter((connection) => connection.status !== "REVOKED" && matches(connection));
  const closed = ordered.filter((connection) => connection.status === "REVOKED" && matches(connection));
  const toConfirm = agentConnectionsToConfirmOf(profiles).filter((profile) => profile.purpose != null);
  const hasStandardTab = agentConnectionsHaveStandardChoice(connections);

  // ---- the provider's return: a new account opens its page (question 1 waits there); the rest is a notice here
  const [connectReturn, setConnectReturn] = useState<AgentConnectReturn | null>(null);
  const returnParameters = oauth?.returnParameters ?? null;
  const returnSignature = returnParameters === null ? null : `${returnParameters.connected ?? ""}|${returnParameters.connectError ?? ""}`;
  const readReturnOf = useRef<string | null>(null);
  useEffect(() => {
    if (oauth === null || returnParameters === null || returnSignature === null || readReturnOf.current === returnSignature) return;
    const pending = parsePendingAgentConnect(oauth.readPending());
    if ((pending?.surface ?? AGENT_CONNECTIONS_PAGE_SURFACE) !== surface) return;
    readReturnOf.current = returnSignature;
    oauth.writePending(null);
    const resolved = resolveAgentConnectReturn({ connected: returnParameters.connected ?? null, connectError: returnParameters.connectError ?? null }, pending);
    oauth.clearReturnParameters();
    if (resolved === null) return;
    if (resolved.kind === "connected") onNavigate(hrefs.account(resolved.connectionId, "rights"), { replace: true });
    else setConnectReturn(resolved);
  }, [oauth, returnParameters, returnSignature, surface, onNavigate, hrefs]);

  const hide = <StatusCalloutAction onClick={() => setConnectReturn(null)}>{t("Hide")}</StatusCalloutAction>;
  const banner =
    connectReturn === null ? null : connectReturn.kind === "error" ? (
      <StatusCallout tone="destructive" title={t("Google could not be connected")} description={isAgentConnectCancelledReason(connectReturn.reason) ? t("The consent at Google was cancelled.") : connectReturn.reason} actions={hide} />
    ) : connectReturn.kind === "extensionRefused" ? (
      <StatusCallout
        tone="warning"
        title={t("Google did not grant everything")}
        description={connectReturn.reason}
        actions={<StatusCalloutAction onClick={() => onNavigate(hrefs.account(connectReturn.connectionId, "rights"))}>{t("Open the account", { context: "agent-connection-account" })}</StatusCalloutAction>}
      />
    ) : (
      <StatusCallout
        tone={connectReturn.kind === "merged" ? "info" : "success"}
        title={
          connectReturn.kind === "merged" ? t("Already connected: the permissions are updated", { context: "agent-connection-account" }) : connectReturn.kind === "renewed" ? t("Access renewed") : t("Permissions extended")
        }
        actions={
          <>
            <StatusCalloutAction onClick={() => onNavigate(hrefs.account(connectReturn.connectionId, "rights"))}>{t("Open the account", { context: "agent-connection-account" })}</StatusCalloutAction>
            {hide}
          </>
        }
      />
    );

  const addMenu = (size: "sm" | "default") => (
    <AddConnectionMenu
      providers={oauth !== null ? connectProviders : connectProviders.filter((provider) => provider !== "GOOGLE")}
      connectableProviders={response?.connectableProviders ?? []}
      disabled={!writesAllowed || !isSuccess}
      onChoose={setConnectProvider}
      size={size}
    />
  );
  const openAccount = (connectionId: number) => onNavigate(hrefs.account(connectionId, "rights"));

  const tile = (connection: AgentConnectionSummary) => (
    <AgentConnectionTile
      key={connection.connectionId}
      connection={connection}
      profile={profileOf(connection.connectionId)}
      href={hrefs.account(connection.connectionId)}
      channelsOverview={isAgentConnectionSlackBot(connection) ? agentConnectionChannelsOverviewOf({ channelsOverviews: response?.channelsOverviews }, connection.connectionId) : null}
    />
  );
  const whoseLabel = useWhoseLabel();
  const sharingLine = useSharingLine();
  const columns: EntityListColumn<AgentConnectionSummary>[] = [
    { id: "provider", header: <span className="sr-only">{t("Provider")}</span>, cell: (connection) => <ProviderMark provider={connection.provider} size="sm" />, className: "w-14" },
    {
      id: "name",
      header: t("Account", { context: "agent-connection-account" }),
      cell: (connection) => (
        <span className="block min-w-0">
          <b className="block truncate text-sm">{agentConnectionNameOf(connection)}</b>
          <span className="block truncate text-xs text-muted-foreground">{connection.externalAddress ?? ""}</span>
        </span>
      ),
      className: "min-w-56",
    },
    { id: "whose", header: t("Whose", { context: "agent-connection-account" }), cell: (connection) => <span className="text-sm">{whoseLabel(agentConnectionWhoseOf(profileOf(connection.connectionId), connection), profileOf(connection.connectionId))}</span> },
    { id: "levels", header: t("Steps", { context: "agent-connection-account" }), cell: (connection) => <CapabilityLevelChips provider={connection.provider} levels={agentConnectionLevelsWithCeilingsOf(connection)} compact />, className: "min-w-72" },
    { id: "sharing", header: t("Shared with", { context: "agent-connection-account" }), cell: (connection) => <span className="text-sm text-muted-foreground">{sharingLine(profileOf(connection.connectionId)) ?? "—"}</span> },
    { id: "status", header: t("Status"), cell: (connection) => <AgentConnectionStatusBadge status={connection.status} /> },
    {
      id: "lastUsed",
      header: t("Last used"),
      cell: (connection) => (
        <span className="text-sm whitespace-nowrap text-muted-foreground">
          <AgentConnectionRelativeTime value={connection.lastUsedAt} fallback="—" />
        </span>
      ),
    },
  ];

  let body: ReactNode;
  if (tab === "standard") body = <AgentConnectionStandardAccounts hrefs={hrefs} />;
  else if (tab === "history") body = <AgentConnectionPermissionHistory connectionId={null} embedded />;
  else
    body = (
      <div className="grid gap-4">
        {open.length > 0 && displayMode === "grid" ? (
          <div className={CONNECTION_GRID_CLASS} data-testid="agent-connections-tiles">
            {open.map(tile)}
          </div>
        ) : (
          <EntityListBody
            displayMode={displayMode}
            renderCard={({ item }) => tile(item)}
            columns={columns}
            items={open}
            getRowKey={(connection) => String(connection.connectionId)}
            rowAction={(connection) => () => openAccount(connection.connectionId)}
            isLoading={isLoading}
            emptyMessage={t("No account yet. Connect one so %agentName% can work with your mail, calendar, contacts and files.", { context: "agent-connection-account", replacements: { agentName } })}
            emptyIcon={<Plug className="size-8 text-muted-foreground" aria-hidden />}
            emptyAction={addMenu("sm")}
            noResultsMessage={t("No account matches.", { context: "agent-connection-account" })}
            isSearchActive={term !== ""}
            onClearSearch={() => setSearch("")}
            loadingMessage={t("Loading connections")}
            error={error !== undefined ? toFormSubmitError(error, t("The connections could not be loaded")).message : undefined}
          />
        )}
        {closed.length > 0 && (
          <details className="rounded-2xl border bg-card p-4 shadow-xs" data-testid="agent-connections-closed">
            <summary className="cursor-pointer text-sm font-semibold">
              {t("Disconnected (%count%)", { context: "agent-connection-account", replacements: { count: closed.length } })}
            </summary>
            <div className={cn(CONNECTION_GRID_CLASS, "mt-3 opacity-80")}>{closed.map(tile)}</div>
          </details>
        )}
      </div>
    );

  const listTabs: AgentConnectionsListTab[] = hasStandardTab ? ["accounts", "standard", "history"] : ["accounts", "history"];
  const navigation: AgentConnectionPermissionsNavigation = {
    location: null,
    navigate: (location) => onNavigate(agentConnectionHrefOfPermissionsLocation(location, hrefs)),
  };
  return (
    <PermissionsNavigationProvider navigation={navigation}>
      <EntityListPage
        title={title ?? t("Connections")}
        description={description ?? t("The accounts %agentName% works with. Open one to decide what it may do and for whom.", { context: "agent-connection-account", replacements: { agentName } })}
        headerActions={<PageToolbar primaryAction={addMenu("default")} />}
        belowHeader={
          <div className="grid gap-3">
            {banner}
            {tab === "accounts" && <PurposeConfirmNotice profiles={toConfirm} />}
            {tab === "accounts" && <StoppedTodayNotice hrefs={hrefs} nameOf={(connectionId) => agentConnectionNameOf(connections.find((connection) => connection.connectionId === connectionId) ?? { name: null, provider: null })} />}
            <EntityTabs
              aria-label={t("Sections of the connections", { context: "agent-connection-account" })}
              variant="segmented"
              activeId={tab}
              tabs={listTabs.map((entry) => ({ id: entry, label: AGENT_CONNECTIONS_LIST_TAB_LABEL[entry], context: "agent-connection-account", href: hrefs.list(entry), count: entry === "accounts" ? open.length : null }))}
              className="w-fit max-w-full overflow-x-auto"
            />
          </div>
        }
        toolbar={
          tab === "accounts" ? (
            <EntityListToolbar
              search={{ value: search, onChange: setSearch, placeholder: t("Search by name or account…"), "aria-label": t("Search connections") }}
              viewToggle={
                <EntityListViewToggle
                  displayMode={displayMode}
                  onDisplayModeChange={(mode) => {
                    setOwnDisplayMode(mode);
                    onDisplayModeChange?.(mode);
                  }}
                />
              }
            />
          ) : undefined
        }
      >
        <div className={tab === "accounts" ? "p-4" : "p-0"}>{body}</div>
        <ConnectGoogleDialog open={connectProvider === "GOOGLE"} onOpenChange={(isOpen) => setConnectProvider(isOpen ? "GOOGLE" : null)} />
        <ConnectImapDialog open={connectProvider === "IMAP"} onOpenChange={(isOpen) => setConnectProvider(isOpen ? "IMAP" : null)} onConnected={openAccount} />
        <ConnectSlackDialog open={connectProvider === "SLACK"} onOpenChange={(isOpen) => setConnectProvider(isOpen ? "SLACK" : null)} onConnected={openAccount} />
      </EntityListPage>
    </PermissionsNavigationProvider>
  );
};

/**
 * The accounts the agent works with: tabs "Accounts" (tiles or a table, the agent's
 * own first, then the viewer's, the teams', those shared by colleagues and the unanswered; the disconnected ones in a
 * closed group; the notice of accounts from before and of today's refusals), "Standard-Accounts" (only while there is
 * a choice) and "Verlauf" (every change). A tile opens the account's page (`hrefs.account`). "Account verbinden"
 * connects Google, another mailbox or the agent's Slack bot; a new account opens its page, where question 1 waits.
 */
export const AgentConnectionsScreen = ({ api, accountId, writesAllowed, oauth, texts, logos, chat, ...content }: AgentConnectionsScreenProps) => (
  <AgentConnectionsRoot api={api} accountId={accountId} writesAllowed={writesAllowed} oauth={oauth} texts={texts} logos={logos} chat={chat}>
    {(list) => <ListContent {...content} {...list} />}
  </AgentConnectionsRoot>
);
