import { FormDialog, FormDrawer, FormErrors, FormFieldFrame } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { SearchField, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { type FormSubmitError, notify, toFormSubmitError, useConfirm, useDebouncedValue } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, SegmentedControl, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, ChevronRight, Eye, File, Folder, FolderOpen, FolderPlus, HardDrive, Layers, type LucideIcon, RefreshCw, SearchCheck, Share2 } from "lucide-react";
import { useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_DRIVE_PICKER_SEARCH_FILTER_FIELDS,
  AGENT_CONNECTION_DRIVE_PICKER_SEARCH_TYPES,
  AGENT_CONNECTION_DRIVE_RULE_LABEL,
  AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL,
  type AgentConnectionDriveSearchFilterName,
  type AgentConnectionDriveSearchFilters,
  agentConnectionDriveRuleResolutionOf,
  agentConnectionDriveSearchFilterArgsOf,
  countActiveAgentConnectionDriveSearchFilters,
  EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS,
  isAgentConnectionDriveRuleKind,
  isAgentConnectionDriveSearchLeavingSharedDrivesOut,
  supportedAgentConnectionDriveSearchFiltersOf,
} from "./agent-connection-drive-scope";
import { AgentConnectionDriveSearchFiltersPanel, AgentConnectionDriveSearchFilterToggle } from "./AgentConnectionDriveSearchFilters";
import {
  AGENT_CONNECTION_DRIVE_CONTEXT,
  AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL,
  AGENT_CONNECTION_DRIVE_RELEASE_ROLES,
  AGENT_CONNECTION_DRIVE_ROLE_LABEL,
  AGENT_CONNECTION_DRIVE_ROOT_GROUP_LABEL,
  AGENT_CONNECTION_DRIVE_ROOT_KIND_LABEL,
  AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL,
  AGENT_CONNECTION_DRIVE_ROOT_STATUS,
  AGENT_CONNECTION_DRIVE_ROOT_WAY_LABEL,
  AGENT_CONNECTION_DRIVE_SEARCH_MAX_LENGTH,
  AGENT_CONNECTION_DRIVE_SEARCH_MIN_LENGTH,
  agentConnectionDriveItemKindOf,
  agentConnectionDriveItemsSectionsOf,
  agentConnectionDriveLabelOf,
  agentConnectionDriveReleaseTargetsOf,
  agentConnectionDriveRootActionsOf,
  canSetAgentConnectionDrivePlaceFilesLevel,
  agentConnectionDriveRootAttachWayOf,
  agentConnectionDriveRootGroupsOf,
  agentConnectionDriveRootIdOf,
  agentConnectionDriveSearchQueryOf,
  attachableAgentConnectionDriveItemsOf,
  canReleaseAgentConnectionDriveItemToAgent,
  findAgentConnectionDriveRootOfItem,
  isAgentConnectionDriveReleaseRole,
  isAgentConnectionDriveRootEnded,
} from "./agent-connection-drives";
import { agentConnectionNameOf, canManageAgentConnection } from "./agent-connection-format";
import { agentConnectionDriveRootDomId } from "./agent-connection-oauth";
import { useAgentConnectionsContext } from "./agent-connections-context";
import { AgentConnectionDrivePlaceLevel } from "./AgentConnectionDrivePlaceLevel";
import { AgentConnectionDriveRootSpaces, type AgentConnectionDriveSpaces } from "./AgentConnectionDriveRootSpaces";
import type {
  AgentConnectionDriveItem,
  AgentConnectionDriveItemsSection,
  AgentConnectionDriveReleaseRole,
  AgentConnectionDriveRoot,
  AgentConnectionDriveRootRuleResolution,
  AgentConnectionSummary,
} from "./agent-connections-types";
import { ProviderMark } from "./connection-logos";
import { AgentConnectionRelativeTime } from "./connection-parts";

/** The mark of what a root or an item is at the provider; a folder for a kind nobody stored. */
const DRIVE_KIND_ICON: Readonly<Record<string, LucideIcon>> = { SHARED_DRIVE: HardDrive, FOLDER: Folder, FILE: File };

interface DriveFolderStep {
  itemId: string;
  name: string;
}

interface ReleaseToAgentDialogProps {
  source: AgentConnectionSummary;
  /** The item to release, `null` = closed. */
  item: AgentConnectionDriveItem | null;
  targets: readonly AgentConnectionSummary[];
  onClose: () => void;
}

/**
 * "Release to the agent": shares a folder or shared drive of the person's own connection with the agent's own drive
 * identity at a role (`POST connections/{id}/releaseToAgent`; the share is created at the provider with the person's
 * token) and adds it as a root of the agent's connection. The dialog names the effect; its submit is the confirmation.
 */
const ReleaseToAgentDialog = ({ source, item, targets, onClose }: ReleaseToAgentDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const [release, releaseState] = api.useReleaseAgentConnectionDriveItemToAgentMutation();
  const [role, setRole] = useState<AgentConnectionDriveReleaseRole>("reader");
  const [targetId, setTargetId] = useState<number | null>(targets[0]?.connectionId ?? null);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const firstTargetId = targets[0]?.connectionId ?? null;

  useEffect(() => {
    if (item === null) return;
    setRole("reader");
    setTargetId(firstTargetId);
    setSubmitError(null);
  }, [item, firstTargetId]);

  const target = targets.find((connection) => connection.connectionId === targetId) ?? null;
  const itemName = item?.name || item?.itemId || "";

  const handleSubmit = async () => {
    if (item === null || target === null || !writesAllowed) return;
    setSubmitError(null);
    try {
      await release({ connectionId: source.connectionId, itemId: item.itemId, agentConnectionId: target.connectionId, role }).unwrap();
      notify.success(t("“%name%” released to %agentName%", { replacements: { name: itemName, agentName: texts.agentName } }));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("The release could not be created"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={item !== null}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      title={t("Release “%name%” to %agentName%", { replacements: { name: itemName, agentName: texts.agentName } })}
      description={t("The item is shared with %agentName%’s own account (%address%) at the provider, with your access, and becomes one of its folders. Everyone who may use that connection reaches it through %agentName%.", {
        replacements: { agentName: texts.agentName, address: target?.externalAddress ?? "–" },
      })}
      submitLabel={t("Release", { context: "agent-connection-drive" })}
      pendingLabel={t("Releasing…")}
      isPending={releaseState.isLoading}
      isDirty={false}
      submitDisabled={!writesAllowed || target === null}
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        {targets.length > 1 && (
          <FormFieldFrame label={t("Account of %agentName%", { replacements: { agentName: texts.agentName } })}>
            {(control) => (
              <Select value={targetId === null ? "" : String(targetId)} onValueChange={(value) => setTargetId(Number(value))}>
                <SelectTrigger {...control} className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {targets.map((connection) => (
                    <SelectItem key={connection.connectionId} value={String(connection.connectionId)}>
                      {[agentConnectionNameOf(connection), connection.externalAddress].filter(Boolean).join(" · ")}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          </FormFieldFrame>
        )}
        <FormFieldFrame label={t("Role at the provider", { context: "agent-connection-drive" })} description={t("What %agentName%’s account may do with the item. The level of the connection can only narrow it.", { replacements: { agentName: texts.agentName } })}>
          {(control) => (
            <Select
              value={role}
              onValueChange={(value) => {
                if (isAgentConnectionDriveReleaseRole(value)) setRole(value);
              }}
            >
              <SelectTrigger {...control} className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {AGENT_CONNECTION_DRIVE_RELEASE_ROLES.map((option) => (
                  <SelectItem key={option} value={option}>
                    {t(AGENT_CONNECTION_DRIVE_ROLE_LABEL[option] ?? option, { context: AGENT_CONNECTION_DRIVE_CONTEXT })}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </FormFieldFrame>
      </div>
    </FormDialog>
  );
};

interface DriveItemPickerProps {
  connection: AgentConnectionSummary;
  roots: readonly AgentConnectionDriveRoot[];
  releaseTargets: readonly AgentConnectionSummary[];
  /** The search field over the names of folders and shared drives (`AgentConnectionDrivesDrawerProps.isItemSearchAvailable`). */
  isItemSearchAvailable: boolean;
  /** The section "Shared drives" of the switch (`AgentConnectionDrivesDrawerProps.isSharedDrivesSectionAvailable`). */
  isSharedDrivesSectionAvailable: boolean;
  /** The filters the item search applies (`supportedSearchFilters` of the drive answers); the others are shown off. */
  supportedSearchFilters: readonly AgentConnectionDriveSearchFilterName[];
  onBack: () => void;
}

/** What an empty top of a section says; a folder level and a page between others say "No folders here." */
const EMPTY_SECTION_TEXT: Readonly<Record<AgentConnectionDriveItemsSection, string>> = {
  MY_DRIVE: "No folders here.",
  SHARED_DRIVES: "This account is in no shared drive.",
  SHARED_WITH_ME: "Nothing was shared with this account as a folder.",
};

/**
 * The folders and shared drives of the connection as its own account sees them (`GET connections/{id}/driveItems`,
 * page by page), to pick a root. A switch picks the top that is listed: the account's own drive, the shared drives it
 * is a member of (each added as a whole or opened to pick a folder in it), the folders shared with it; the trail
 * starts at that section and leads back up. Only folders and shared drives are offered: a folder opens, "Add" makes
 * it a root of this connection, "Release" shares it with the agent's own account; single files of a level are left
 * out. With the search switched on, a name of two characters or more lists the matching shared drives and folders of
 * every section instead (`GET connections/{id}/driveItems/search`), page by page; a result is added like a row of a
 * listing and opens as a folder.
 */
const DriveItemPicker = ({ connection, roots, releaseTargets, isItemSearchAvailable, isSharedDrivesSectionAvailable, supportedSearchFilters, onBack }: DriveItemPickerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed, texts } = useAgentConnectionsContext();
  const [section, setSection] = useState<AgentConnectionDriveItemsSection>("MY_DRIVE");
  const [trail, setTrail] = useState<DriveFolderStep[]>([]);
  const [pageTokens, setPageTokens] = useState<string[]>([]);
  const [releaseItem, setReleaseItem] = useState<AgentConnectionDriveItem | null>(null);
  const [searchText, setSearchText] = useState("");
  const [searchPageTokens, setSearchPageTokens] = useState<string[]>([]);
  const [searchFilters, setSearchFilters] = useState<AgentConnectionDriveSearchFilters>(EMPTY_AGENT_CONNECTION_DRIVE_SEARCH_FILTERS);
  const [isFilterPanelOpen, setFilterPanelOpen] = useState(false);
  const filterPanelId = useId();
  // only what the server applies is sent; a place below a folder the trail left is dropped
  const searchFilterArgs = useMemo(() => agentConnectionDriveSearchFilterArgsOf(searchFilters, supportedSearchFilters), [searchFilters, supportedSearchFilters]);
  const activeFilterCount = countActiveAgentConnectionDriveSearchFilters(searchFilters, supportedSearchFilters);
  // an emptied field leaves the search at once, typing waits for a pause
  const settledSearchText = useDebouncedValue(searchText, 350, searchText.trim() === "");
  const searchQueryText = isItemSearchAvailable ? agentConnectionDriveSearchQueryOf(settledSearchText) : null;
  const isSearching = searchQueryText !== null;
  const folderId = trail[trail.length - 1]?.itemId ?? null;
  // the section names the top that is listed; below it the folder alone says what is asked for
  const folderQuery = api.useAgentConnectionDriveItemsQuery(
    { connectionId: connection.connectionId, section: folderId === null ? section : null, folderId, pageToken: pageTokens[pageTokens.length - 1] ?? null },
    { skip: isSearching },
  );
  const searchQuery = api.useSearchDriveItemsQuery(
    { connectionId: connection.connectionId, query: searchQueryText ?? "", pageToken: searchPageTokens[searchPageTokens.length - 1] ?? null, ...searchFilterArgs },
    { skip: !isSearching },
  );
  const query = isSearching ? searchQuery : folderQuery;
  const shownPageTokens = isSearching ? searchPageTokens : pageTokens;
  const setShownPageTokens = isSearching ? setSearchPageTokens : setPageTokens;
  const [addRoot, addState] = api.useAddAgentConnectionDriveRootMutation();
  const listedItems = query.currentData?.driveItems?.elements ?? null;
  // single files are not picked here: only folders and shared drives become roots in the picker
  const items = useMemo(() => (listedItems === null ? null : attachableAgentConnectionDriveItemsOf(listedItems)), [listedItems]);
  const nextPageToken = query.currentData?.driveItems?.nextPageToken ?? null;
  const isAgentOwned = connection.ownership === "AGENT_OWNED";
  const isSearchTextTooShort = isItemSearchAvailable && searchText.trim() !== "" && agentConnectionDriveSearchQueryOf(searchText) === null;
  const sections = agentConnectionDriveItemsSectionsOf(isSharedDrivesSectionAvailable);
  const sectionOptions = sections.map((value) => ({ value, label: AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL[value], context: AGENT_CONNECTION_DRIVE_CONTEXT }));
  // a page between others can hold no folder; only the whole top of a section is empty in the section's own words
  const isOnlyPage = shownPageTokens.length === 0 && nextPageToken === null;
  const emptyText = isSearching
    ? activeFilterCount > 0
      ? t("No folder or shared drive matches the name and the filters.", { context: "agent-connection-drive-search" })
      : t("No folder or shared drive has a name with a word that begins like this.")
    : folderId === null && isOnlyPage
      ? t(EMPTY_SECTION_TEXT[section])
      : t("No folders here.");

  const handleSearchTextChange = (text: string) => {
    setSearchText(text);
    setSearchPageTokens([]);
  };

  const handleSearchFiltersChange = (filters: AgentConnectionDriveSearchFilters) => {
    setSearchFilters(filters);
    setSearchPageTokens([]);
  };

  // the places a search can stay below: the folders of the trail; one the trail left is no place any more
  const searchLocations = useMemo(() => trail.map((step) => ({ folderId: step.itemId, label: step.name })), [trail]);
  useEffect(() => {
    if (searchFilters.inFolderId !== null && !trail.some((step) => step.itemId === searchFilters.inFolderId)) setSearchFilters((current) => ({ ...current, inFolderId: null }));
  }, [trail, searchFilters.inFolderId]);

  // a folder opens below its section, also from a search result: the search ends
  const openFolder = (step: DriveFolderStep | null, depth: number) => {
    setTrail((current) => (step === null ? current.slice(0, depth) : [...current.slice(0, depth), step]));
    setPageTokens([]);
    handleSearchTextChange("");
  };

  // another section starts at its top
  const handleSectionChange = (next: AgentConnectionDriveItemsSection) => {
    setSection(next);
    setTrail([]);
    setPageTokens([]);
  };

  const handleAdd = async (item: AgentConnectionDriveItem) => {
    if (!writesAllowed) return;
    const name = item.name || item.itemId;
    const confirmed = await confirm({
      title: t("Add “%name%”?", { replacements: { name } }),
      description: t("%agentName% may use “%name%” and everything in it through this connection, at the level of the capability Files. Nothing outside the listed folders is read.", {
        replacements: { agentName: texts.agentName, name },
      }),
      confirmLabel: t("Add", { context: "agent-connection-drive" }),
    });
    if (!confirmed) return;
    try {
      await addRoot({ connectionId: connection.connectionId, itemId: item.itemId, releaseWay: isAgentOwned ? "OWN_IDENTITY" : "PERSON_ROOT" }).unwrap();
      notify.success(t("“%name%” added", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be added")));
    }
  };

  return (
    <div className="space-y-4" data-testid="agent-connection-drive-picker">
      <div className="flex flex-wrap items-center gap-2">
        <Button type="button" variant="ghost" size="sm" onClick={onBack}>
          <ArrowLeft aria-hidden />
          {t("Back to the folders of the connection")}
        </Button>
      </div>
      {isItemSearchAvailable && (
        <div className="space-y-1.5" data-testid="agent-connection-drive-search">
          <div className="flex items-center gap-2">
            <div className="min-w-0 flex-1">
              <SearchField
                value={searchText}
                onChange={handleSearchTextChange}
                clearable
                size="sm"
                maxLength={AGENT_CONNECTION_DRIVE_SEARCH_MAX_LENGTH}
                placeholder={t("Search folders and shared drives by name")}
                aria-label={t("Search folders and shared drives by name")}
              />
            </div>
            <AgentConnectionDriveSearchFilterToggle isOpen={isFilterPanelOpen} activeCount={activeFilterCount} controlsId={filterPanelId} onToggle={() => setFilterPanelOpen((current) => !current)} />
          </div>
          <p className="text-xs text-muted-foreground">
            {isSearchTextTooShort
              ? t("Type at least %count% characters to search.", { replacements: { count: AGENT_CONNECTION_DRIVE_SEARCH_MIN_LENGTH } })
              : t("The provider matches the beginnings of words in names: “off” finds “Offers 2027”, “fers” does not.")}
          </p>
          {isFilterPanelOpen && (
            <AgentConnectionDriveSearchFiltersPanel
              id={filterPanelId}
              filters={searchFilters}
              onChange={handleSearchFiltersChange}
              supported={supportedSearchFilters}
              typeOptions={AGENT_CONNECTION_DRIVE_PICKER_SEARCH_TYPES}
              locations={searchLocations}
              fields={AGENT_CONNECTION_DRIVE_PICKER_SEARCH_FILTER_FIELDS}
            />
          )}
          {isAgentConnectionDriveSearchLeavingSharedDrivesOut(searchFilterArgs) && (
            <p className="text-xs text-muted-foreground" data-testid="agent-connection-drive-search-no-shared-drives">
              {t("Shared drives are left out while a date or place filter is set: the provider tells no dates or places for them.", { context: "agent-connection-drive-search" })}
            </p>
          )}
        </div>
      )}
      {isSearching ? (
        <p className="text-sm font-medium" data-testid="agent-connection-drive-search-results">
          {t("Folders and shared drives matching “%query%”", { replacements: { query: searchQueryText } })}
        </p>
      ) : (
        <>
          <div data-testid="agent-connection-drive-sections">
            <SegmentedControl<AgentConnectionDriveItemsSection> aria-label={t("Part of the drive")} value={section} onValueChange={handleSectionChange} options={sectionOptions} height={36} fullWidth />
          </div>
          <nav aria-label={t("Folder path")} className="flex flex-wrap items-center gap-1 text-sm">
            <button type="button" className={cn("rounded px-1 font-medium hover:underline", trail.length === 0 && "text-foreground")} onClick={() => openFolder(null, 0)}>
              {t(AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL[section], { context: AGENT_CONNECTION_DRIVE_CONTEXT })}
            </button>
            {trail.map((step, index) => (
              <span key={step.itemId} className="flex items-center gap-1">
                <ChevronRight aria-hidden className="size-3.5 text-muted-foreground" />
                <button type="button" className="max-w-56 truncate rounded px-1 font-medium hover:underline" onClick={() => openFolder(null, index + 1)}>
                  {step.name}
                </button>
              </span>
            ))}
          </nav>
        </>
      )}
      {query.isError ? (
        <StatusCallout size="compact" tone="destructive" title={isSearching ? t("The search could not be run") : t("The folder could not be listed")} description={toFormSubmitError(query.error, "").message} />
      ) : items === null ? (
        <div className="space-y-2">
          <Skeleton className="h-11 w-full" />
          <Skeleton className="h-11 w-full" />
          <Skeleton className="h-11 w-full" />
        </div>
      ) : items.length === 0 ? (
        <p className="py-6 text-center text-sm text-muted-foreground" data-testid="agent-connection-drive-picker-empty">
          {emptyText}
        </p>
      ) : (
        <ul className="divide-y rounded-xl border">
          {items.map((item) => {
            const itemKind = agentConnectionDriveItemKindOf(item);
            const KindIcon = DRIVE_KIND_ICON[itemKind] ?? Folder;
            const existingRoot = findAgentConnectionDriveRootOfItem(roots, item.itemId);
            const name = item.name || item.itemId;
            const canShare = canReleaseAgentConnectionDriveItemToAgent(item, isSearching);
            // a result of the search opens at the top of its section's trail, a row of a listing below its folder
            const open = () => openFolder({ itemId: item.itemId, name }, isSearching ? 0 : trail.length);
            // every row of the section "Shared drives" is one: the word is said only where kinds are mixed
            const isKindNamed = itemKind === "SHARED_DRIVE" && (isSearching || folderId !== null || section !== "SHARED_DRIVES");
            return (
              <li key={item.itemId} className="flex min-w-0 flex-wrap items-center gap-2 px-3 py-2" data-drive-item={item.itemId} data-drive-item-kind={itemKind}>
                <KindIcon aria-hidden className="size-4 shrink-0 text-muted-foreground" />
                <button type="button" className="min-w-0 flex-1 truncate text-left text-sm font-medium hover:underline" onClick={open}>
                  {name}
                </button>
                {isKindNamed && <span className="shrink-0 text-xs text-muted-foreground">{t(AGENT_CONNECTION_DRIVE_ROOT_KIND_LABEL.SHARED_DRIVE ?? "", { context: AGENT_CONNECTION_DRIVE_CONTEXT })}</span>}
                <Button type="button" variant="ghost" size="sm" aria-label={t("Open “%name%”", { replacements: { name } })} onClick={open}>
                  <FolderOpen aria-hidden />
                  {t("Open", { context: "agent-connection-drive" })}
                </Button>
                {existingRoot !== null ? (
                  <StatusBadge value={existingRoot.status ?? null} map={AGENT_CONNECTION_DRIVE_ROOT_STATUS} />
                ) : (
                  <span className="flex shrink-0 items-center gap-1.5">
                    {releaseTargets.length > 0 && (
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={!writesAllowed || !canShare}
                        title={canShare ? undefined : itemKind === "SHARED_DRIVE" ? t("Releasing it needs the manager role of the shared drive.") : t("The provider does not let you share this item.")}
                        onClick={() => setReleaseItem(item)}
                      >
                        <Share2 aria-hidden />
                        {t("Release", { context: "agent-connection-drive" })}
                      </Button>
                    )}
                    <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || addState.isLoading} onClick={() => void handleAdd(item)}>
                      {t("Add", { context: "agent-connection-drive" })}
                    </Button>
                  </span>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {(shownPageTokens.length > 0 || nextPageToken !== null) && (
        <div className="flex justify-between gap-2">
          <Button type="button" variant="ghost" size="sm" disabled={shownPageTokens.length === 0} onClick={() => setShownPageTokens((current) => current.slice(0, -1))}>
            {t("Previous page")}
          </Button>
          <Button type="button" variant="ghost" size="sm" disabled={nextPageToken === null} onClick={() => nextPageToken !== null && setShownPageTokens((current) => [...current, nextPageToken])}>
            {t("Next page")}
          </Button>
        </div>
      )}
      <ReleaseToAgentDialog source={connection} item={releaseItem} targets={releaseTargets} onClose={() => setReleaseItem(null)} />
    </div>
  );
};

export interface AgentConnectionDrivesDrawerProps {
  /** The connection whose drives and folders are open, `null` = closed. */
  connection: AgentConnectionSummary | null;
  /** Every connection the viewer sees: the names of releasing connections and the agent's own drive identities. */
  connections: readonly AgentConnectionSummary[];
  /** The root to scroll to and mark (a deep link). */
  highlightedDriveRootId: number | null;
  /**
   * EXTENSION POINT (item search): true shows the search field of the picker (folders and shared drives by name,
   * `GET connections/{id}/driveItems/search` through `useSearchDriveItemsQuery`). A host passes true once its backend
   * mounts that route; until then the picker only browses. Default false.
   */
  isItemSearchAvailable?: boolean;
  /**
   * EXTENSION POINT (shared drives): true shows the section "Shared drives" in the switch of the picker (the shared
   * drives the account is a member of, `GET connections/{id}/driveItems?section=SHARED_DRIVES`). A host passes true
   * once its backend lists them; until then the picker offers the account's own drive and what was shared with it.
   * Default false.
   */
  isSharedDrivesSectionAvailable?: boolean;
  /** "What may the agent see?" for this connection (`AgentConnectionDriveScopeDialog`); without it the drawer offers no button. */
  onOpenScope?: () => void;
  /** A request to open the picker (a changing number, e.g. a time stamp): "Certain areas" of that dialog was saved. */
  pickerRequest?: number | null;
  onClose: () => void;
}

interface DriveRuleRootDetailsProps {
  root: AgentConnectionDriveRoot;
  resolution: AgentConnectionDriveRootRuleResolution | null;
}

/**
 * What a rule root covers now (`driveRootRuleResolutions` of the answer): "automatic, now N shared drives", and on
 * request the drives themselves (for the whole account the account's own drive first).
 */
const DriveRuleRootDetails = ({ root, resolution }: DriveRuleRootDetailsProps) => {
  const { t } = useTranslate();
  const [isExpanded, setExpanded] = useState(false);
  const items = wireElementsOf(resolution?.resolvedItems);
  const count = resolution?.resolvedDriveCount ?? null;
  if (root.status !== "ACTIVE") return null;
  return (
    <div className="mt-2 space-y-2" data-testid="agent-connection-drive-rule-items">
      <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
        <span>
          {count === null
            ? t("Automatic · the provider could not be asked just now", { context: "agent-connection-drive" })
            : t("{count, plural, one {Automatic · now # shared drive} other {Automatic · now # shared drives}}", { context: "agent-connection-drive", count })}
        </span>
        {items.length > 0 && (
          <Button type="button" variant="ghost" size="sm" aria-expanded={isExpanded} onClick={() => setExpanded((current) => !current)}>
            <ChevronRight aria-hidden className={cn("transition-transform", isExpanded && "rotate-90")} />
            {isExpanded ? t("Hide the drives", { context: "agent-connection-drive" }) : t("Show the drives", { context: "agent-connection-drive" })}
          </Button>
        )}
      </div>
      {isExpanded && (
        <ul className="divide-y rounded-lg border bg-background">
          {items.map((item) => {
            const isSharedDrive = item.driveId != null && item.driveId === item.itemId;
            const ItemIcon = isSharedDrive ? HardDrive : FolderOpen;
            return (
              <li key={item.itemId} className="flex min-w-0 items-center gap-2 px-3 py-1.5 text-sm" data-rule-item={item.itemId}>
                <ItemIcon aria-hidden className="size-4 shrink-0 text-muted-foreground" />
                <span className="min-w-0 flex-1 truncate">{item.name || item.itemId}</span>
                <span className="shrink-0 text-xs text-muted-foreground">
                  {isSharedDrive ? t("Shared drive", { context: "agent-connection-drive" }) : t("My Drive", { context: "agent-connection-drive" })}
                </span>
              </li>
            );
          })}
        </ul>
      )}
      <p className="text-xs text-muted-foreground">{t("Follows the sharing of the connection: it is not released to single spaces.", { context: "agent-connection-drive" })}</p>
    </div>
  );
};

/**
 * "Drives and folders" of one drive connection: its roots (`GET connections/{id}/driveRoots`), the only places the
 * agent reaches through the connection: name, kind (shared drive, folder, file), how each came, the provider's role,
 * its status, and for an active root which agent spaces use it (`AgentConnectionDriveRootSpaces`). They are grouped
 * by kind, the shared drives first; the ended roots (revoked by a person, lost at the provider) stay listed below the
 * others of their group, greyed, with who and when. Whoever manages
 * the connection adds a root from the drive's folders, removes one, attaches an ended one again, has the provider
 * checked, and with the system right assigns the unassigned shares of the agent's own account and looks for new ones;
 * a release to the agent is taken back by the person who released it or with the system right. Every write is
 * confirmed with its effect and is off without write access.
 */
export const AgentConnectionDrivesDrawer = ({
  connection,
  connections,
  highlightedDriveRootId,
  isItemSearchAvailable = false,
  isSharedDrivesSectionAvailable = false,
  onOpenScope,
  pickerRequest = null,
  onClose,
}: AgentConnectionDrivesDrawerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed, viewer, texts } = useAgentConnectionsContext();
  const connectionId = connection?.connectionId;
  const query = api.useAgentConnectionDriveRootsQuery({ connectionId: connectionId ?? 0 }, { skip: connectionId === undefined });
  const [removeRoot, removeState] = api.useRemoveAgentConnectionDriveRootMutation();
  const [assignRoot, assignState] = api.useAssignAgentConnectionDriveRootMutation();
  const [revokeRelease, revokeState] = api.useRevokeAgentConnectionDriveReleaseMutation();
  const [discover, discoverState] = api.useDiscoverAgentConnectionDriveItemsMutation();
  const [addRoot, addState] = api.useAddAgentConnectionDriveRootMutation();
  const [checkRoots, checkState] = api.useCheckAgentConnectionDriveRootsMutation();
  const [isPicking, setIsPicking] = useState(false);

  // biome-ignore lint/correctness/useExhaustiveDependencies: another connection starts on its roots
  useEffect(() => {
    setIsPicking(false);
  }, [connectionId]);
  // after the reset above: a request of the host opens the picker
  useEffect(() => {
    if (pickerRequest !== null) setIsPicking(true);
  }, [pickerRequest]);

  const roots = useMemo(() => (connectionId === undefined ? null : query.currentData === undefined ? null : wireElementsOf(query.currentData.driveRoots)), [connectionId, query.currentData]);
  // by what they are at the provider, shared drives first; in a group the roots in use first, the ended ones below them
  const rootGroups = useMemo(() => (roots === null ? null : agentConnectionDriveRootGroupsOf(roots)), [roots]);
  const spaces = useMemo<AgentConnectionDriveSpaces>(
    () => ({
      releases: wireElementsOf(query.currentData?.driveRootReleases),
      releasableAgentSpaceIds: query.currentData?.releasableAgentSpaceIds ?? [],
      connectionAgentSpaceIds: query.currentData?.connectionAgentSpaceIds ?? [],
      driveRootsOnlyAgentSpaceIds: query.currentData?.driveRootsOnlyAgentSpaceIds ?? [],
      agentSpaceLabels: wireElementsOf(query.currentData?.agentSpaceLabels),
      connectionFilesLevel: query.currentData?.connectionFilesLevel ?? null,
    }),
    [query.currentData],
  );
  const accountLabels = query.currentData?.accountLabels == null ? null : wireElementsOf(query.currentData.accountLabels);
  const canManage = connection !== null && canManageAgentConnection(connection, viewer);
  const isAgentOwned = connection?.ownership === "AGENT_OWNED";
  const releaseTargets = useMemo(() => (connection === null ? [] : agentConnectionDriveReleaseTargetsOf(connection, connections, viewer)), [connection, connections, viewer]);
  const isBusy = removeState.isLoading || assignState.isLoading || revokeState.isLoading || discoverState.isLoading || addState.isLoading || checkState.isLoading;
  // where a root lies: the path when the provider named it; the section alone when only that is known
  const sectionLabelOf = (root: AgentConnectionDriveRoot): string => {
    const label = AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL[root.section ?? ""];
    return label !== undefined ? t(label, { context: AGENT_CONNECTION_DRIVE_CONTEXT }) : "";
  };
  const usedRootCount = roots?.filter((root) => !isAgentConnectionDriveRootEnded(root)).length ?? 0;
  const agentName = texts.agentName;

  // the deep link's root: into view once its row is there
  useEffect(() => {
    if (connectionId === undefined || highlightedDriveRootId === null || roots === null || isPicking) return;
    document.getElementById(agentConnectionDriveRootDomId(connectionId, highlightedDriveRootId))?.scrollIntoView({ block: "center" });
  }, [connectionId, highlightedDriveRootId, roots, isPicking]);

  // a rule root is named by its kind (the stored name is the same English key); My Drive with the account it belongs to
  const nameOf = (root: AgentConnectionDriveRoot): string => {
    if (!isAgentConnectionDriveRuleKind(root.rootKind)) return root.itemName || root.itemId || "";
    const ruleName = t(AGENT_CONNECTION_DRIVE_RULE_LABEL[root.rootKind], { context: AGENT_CONNECTION_DRIVE_CONTEXT });
    const account = connection?.externalAddress ?? "";
    return root.rootKind === "MY_DRIVE" && account !== ""
      ? t(AGENT_CONNECTION_DRIVE_RULE_WITH_ACCOUNT_LABEL, { context: AGENT_CONNECTION_DRIVE_CONTEXT, replacements: { name: ruleName, account } })
      : ruleName;
  };
  const supportedSearchFilters = useMemo(() => supportedAgentConnectionDriveSearchFiltersOf(query.currentData), [query.currentData]);
  const accountNameOf = (accountId: number): string => agentConnectionDriveLabelOf(accountLabels, accountId) ?? t("Account #%id%", { replacements: { id: accountId } });

  const handleRemove = async (root: AgentConnectionDriveRoot) => {
    const ruleKind = isAgentConnectionDriveRuleKind(root.rootKind) ? root.rootKind : null;
    if (connectionId === undefined || !writesAllowed || (ruleKind === null && !root.itemId)) return;
    const name = nameOf(root);
    const confirmed = await confirm({
      title: t("Remove “%name%”?", { replacements: { name } }),
      description:
        ruleKind !== null
          ? t("%agentName% loses the drives of “%name%” through this connection at once, except the ones you added on their own. Nothing at the provider is touched.", { replacements: { agentName, name } })
          : t("%agentName% loses access to “%name%” through this connection at once. The folder itself and its files are not touched.", { replacements: { agentName, name } }),
      confirmLabel: t("Remove", { context: "agent-connection-drive" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await removeRoot(ruleKind !== null ? { connectionId, rootKind: ruleKind } : { connectionId, itemId: root.itemId ?? "" }).unwrap();
      notify.success(t("“%name%” removed", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be removed")));
    }
  };

  const handleAssign = async (root: AgentConnectionDriveRoot) => {
    if (connectionId === undefined || !writesAllowed || !root.itemId) return;
    const name = nameOf(root);
    const confirmed = await confirm({
      title: t("Assign “%name%”?", { replacements: { name } }),
      description: t("“%name%” was shared with %agentName%’s own account and nobody can use it yet. Assigned, %agentName% reaches it through this connection for everyone who may use the connection.", {
        replacements: { agentName, name },
      }),
      confirmLabel: t("Assign", { context: "agent-connection-drive" }),
    });
    if (!confirmed) return;
    try {
      await assignRoot({ connectionId, itemId: root.itemId }).unwrap();
      notify.success(t("“%name%” assigned", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The item could not be assigned")));
    }
  };

  const handleRevokeRelease = async (root: AgentConnectionDriveRoot) => {
    const driveRootId = agentConnectionDriveRootIdOf(root);
    if (driveRootId === null || !writesAllowed) return;
    const name = nameOf(root);
    const confirmed = await confirm({
      title: t("Take the release of “%name%” back?", { replacements: { name } }),
      description: t("The share with %agentName%’s own account is deleted at the provider (while the releasing connection still works) and %agentName% loses “%name%” at once.", { replacements: { agentName, name } }),
      confirmLabel: t("Take back", { context: "agent-connection-drive" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      const response = await revokeRelease({ driveRootId }).unwrap();
      // the server's sentence says whether the share at the provider could be deleted
      notify.success(response.note?.trim() || t("Release taken back"));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The release could not be taken back")));
    }
  };

  const handleDiscover = async () => {
    if (connectionId === undefined || !writesAllowed) return;
    const confirmed = await confirm({
      title: t("Look for new shares?"),
      description: t("Items that were shared with %agentName%’s own account at the provider are listed here as unassigned. Nobody can use them until you assign them.", { replacements: { agentName } }),
      confirmLabel: t("Look for shares"),
    });
    if (!confirmed) return;
    const knownCount = roots?.length ?? 0;
    try {
      const response = await discover({ connectionId }).unwrap();
      const newCount = Math.max(0, wireElementsOf(response.driveRoots).length - knownCount);
      notify.success(newCount === 0 ? t("No new shares found") : t("%count% new shares found, unassigned", { replacements: { count: newCount } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The shares could not be read")));
    }
  };

  const handleAttachAgain = async (root: AgentConnectionDriveRoot) => {
    const ruleKind = isAgentConnectionDriveRuleKind(root.rootKind) ? root.rootKind : null;
    if (connectionId === undefined || !writesAllowed || (ruleKind === null && !root.itemId)) return;
    const name = nameOf(root);
    const confirmed = await confirm({
      title: t("Attach “%name%” again?", { replacements: { name } }),
      description:
        root.restrictedToAgentSpaces === true
          ? t("%agentName% uses “%name%” and everything in it through this connection again. It stays restricted: no space uses it until you release it to one again.", { replacements: { agentName, name } })
          : t("%agentName% uses “%name%” and everything in it through this connection again, for everyone who may use the connection.", { replacements: { agentName, name } }),
      confirmLabel: t("Attach again", { context: "agent-connection-drive" }),
    });
    if (!confirmed) return;
    try {
      await addRoot(ruleKind !== null ? { connectionId, rootKind: ruleKind, releaseWay: agentConnectionDriveRootAttachWayOf(root) } : { connectionId, itemId: root.itemId ?? "", releaseWay: agentConnectionDriveRootAttachWayOf(root) }).unwrap();
      notify.success(t("“%name%” attached again", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be attached again")));
    }
  };

  const handleCheck = async () => {
    if (connectionId === undefined || !writesAllowed) return;
    const confirmed = await confirm({
      title: t("Check the folders at the provider?"),
      description: t("The provider is asked for every folder listed here. One it no longer has is marked “Lost at the provider” and %agentName% stops using it.", { replacements: { agentName } }),
      confirmLabel: t("Check at the provider"),
    });
    if (!confirmed) return;
    const lostCountOf = (list: readonly AgentConnectionDriveRoot[]) => list.filter((root) => root.status === "LOST").length;
    const knownLostCount = lostCountOf(roots ?? []);
    try {
      const response = await checkRoots({ connectionId }).unwrap();
      const newLostCount = Math.max(0, lostCountOf(wireElementsOf(response.driveRoots)) - knownLostCount);
      notify.success(newLostCount === 0 ? t("Every folder is still there at the provider") : t("%count% folders are lost at the provider", { replacements: { count: newLostCount } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folders could not be checked at the provider")));
    }
  };

  const name = agentConnectionNameOf(connection);

  return (
    <FormDrawer
      open={connection !== null}
      onClose={onClose}
      title={
        <span className="flex items-center gap-3">
          <ProviderMark provider={connection?.provider} size="sm" />
          <span className="min-w-0">
            <span className="block">{t("Drives and folders", { context: "agent-connection" })}</span>
            <span className="block truncate text-sm font-normal text-muted-foreground">{[name, connection?.externalAddress].filter(Boolean).join(" · ")}</span>
          </span>
        </span>
      }
    >
      <div className="space-y-5" data-testid="agent-connection-drives-drawer">
        {connection !== null && isPicking && roots !== null ? (
          <DriveItemPicker
            connection={connection}
            roots={roots}
            releaseTargets={releaseTargets}
            isItemSearchAvailable={isItemSearchAvailable}
            isSharedDrivesSectionAvailable={isSharedDrivesSectionAvailable}
            supportedSearchFilters={supportedSearchFilters}
            onBack={() => setIsPicking(false)}
          />
        ) : (
          <>
            <p className="text-sm text-muted-foreground">
              {t("The shared drives and folders %agentName% reaches through this connection. Nothing outside them is listed, searched or read.", { replacements: { agentName } })}
            </p>
            {query.isError ? (
              <StatusCallout size="compact" tone="destructive" title={t("The folders could not be loaded")} description={toFormSubmitError(query.error, "").message} />
            ) : rootGroups === null ? (
              <div className="space-y-2">
                <Skeleton className="h-16 w-full" />
                <Skeleton className="h-16 w-full" />
              </div>
            ) : rootGroups.length === 0 ? (
              <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-6 py-8 text-center">
                <HardDrive aria-hidden className="size-7 text-muted-foreground" />
                <p className="text-sm font-medium">{t("No folder yet")}</p>
                <p className="max-w-md text-sm text-muted-foreground">{t("Without a folder %agentName% reads no file of this drive. Add the shared drives and folders it should work in.", { replacements: { agentName } })}</p>
              </div>
            ) : (
              <div className="space-y-4">
                {rootGroups.map((group) => (
                  <section key={group.kind} className="space-y-2" data-drive-root-group={group.kind}>
                    <h3 className="text-sm font-medium text-muted-foreground">{t(AGENT_CONNECTION_DRIVE_ROOT_GROUP_LABEL[group.kind], { context: AGENT_CONNECTION_DRIVE_CONTEXT })}</h3>
                    <ul className="space-y-2">
                      {group.roots.map((root) => {
                        const driveRootId = agentConnectionDriveRootIdOf(root);
                        const hasEnded = isAgentConnectionDriveRootEnded(root);
                        const isRule = group.kind === "RULE";
                        const KindIcon = isRule ? Layers : (DRIVE_KIND_ICON[root.rootKind ?? ""] ?? Folder);
                        const kindLabel = isRule ? undefined : AGENT_CONNECTION_DRIVE_ROOT_KIND_LABEL[root.rootKind ?? ""];
                        const actions = connection === null ? null : agentConnectionDriveRootActionsOf(root, connection, viewer);
                        const isHighlighted = highlightedDriveRootId !== null && driveRootId === highlightedDriveRootId;
                        const source = root.sourceAgentConnectionId != null ? (connections.find((entry) => entry.connectionId === root.sourceAgentConnectionId) ?? null) : null;
                        const wayLabel = AGENT_CONNECTION_DRIVE_ROOT_WAY_LABEL[root.releaseWay ?? ""];
                        const roleLabel = AGENT_CONNECTION_DRIVE_ROLE_LABEL[root.providerRole ?? ""];
                        // a rule says what it stands for; an item how it came, from where and the provider's role
                        const facts = isRule
                          ? [
                              root.rootKind === "WHOLE_ACCOUNT"
                                ? t("My Drive and every shared drive, new ones automatically", { context: "agent-connection-drive" })
                                : root.rootKind === "MY_DRIVE"
                                  ? t("All of My Drive, new folders automatically", { context: "agent-connection-drive" })
                                  : t("Every shared drive, new ones automatically", { context: "agent-connection-drive" }),
                            ]
                          : [
                              wayLabel !== undefined ? t(wayLabel, { context: AGENT_CONNECTION_DRIVE_CONTEXT, replacements: { agentName } }) : (root.releaseWay ?? null),
                              source !== null ? t("from “%name%”", { context: "agent-connection-drive", replacements: { name: agentConnectionNameOf(source) } }) : null,
                              root.providerRole ? (roleLabel !== undefined ? t(roleLabel, { context: AGENT_CONNECTION_DRIVE_CONTEXT }) : root.providerRole) : null,
                            ].filter(Boolean);
                        return (
                          <li
                            key={root.itemId || `${root.rootKind ?? ""}-${String(root.id)}`}
                            id={connectionId !== undefined && driveRootId !== null ? agentConnectionDriveRootDomId(connectionId, driveRootId) : undefined}
                            className={cn("min-w-0 rounded-xl border p-3", hasEnded ? "bg-muted/40" : "bg-card", isHighlighted && "ring-2 ring-brand-emphasis")}
                            data-drive-root={driveRootId ?? undefined}
                            data-drive-root-status={root.status ?? undefined}
                            data-highlighted={isHighlighted ? "" : undefined}
                          >
                            <div className="flex min-w-0 flex-wrap items-center gap-3">
                              <KindIcon aria-hidden className={cn("size-5 shrink-0 text-muted-foreground", hasEnded && "opacity-60")} />
                              <div className="min-w-0 flex-1 basis-48">
                                <p className={cn("truncate text-sm font-semibold", hasEnded && "text-muted-foreground")} title={nameOf(root)}>
                                  {nameOf(root)}
                                </p>
                                {!hasEnded && (root.path || sectionLabelOf(root)) && (
                                  <p className="truncate text-xs text-muted-foreground" title={root.path ?? undefined} data-testid="agent-connection-drive-root-path">
                                    {root.path || sectionLabelOf(root)}
                                  </p>
                                )}
                                <p className="truncate text-xs text-muted-foreground" title={facts.join(" · ")}>
                                  {facts.join(" · ")}
                                </p>
                                {!hasEnded && root.lastCheckedAt != null && (
                                  <p className="truncate text-xs text-muted-foreground" data-testid="agent-connection-drive-root-checked">
                                    {t("Checked", { context: "agent-connection-drive" })} <AgentConnectionRelativeTime value={root.lastCheckedAt} fallback="" />
                                  </p>
                                )}
                              </div>
                              {kindLabel !== undefined && <StatusBadge tone="neutral" label={t(kindLabel, { context: AGENT_CONNECTION_DRIVE_CONTEXT })} />}
                              <StatusBadge value={root.status ?? null} map={AGENT_CONNECTION_DRIVE_ROOT_STATUS} />
                              {actions !== null && (actions.canAssign || actions.canRevokeRelease || actions.canRemove || actions.canAttachAgain) && (
                                <span className="flex shrink-0 items-center gap-1.5">
                                  {actions.canAttachAgain && (
                                    <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleAttachAgain(root)}>
                                      {t("Attach again", { context: "agent-connection-drive" })}
                                    </Button>
                                  )}
                                  {actions.canAssign && (
                                    <Button type="button" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleAssign(root)}>
                                      {t("Assign", { context: "agent-connection-drive" })}
                                    </Button>
                                  )}
                                  {actions.canRevokeRelease && (
                                    <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleRevokeRelease(root)}>
                                      {t("Take back", { context: "agent-connection-drive" })}
                                    </Button>
                                  )}
                                  {actions.canRemove && (
                                    <Button type="button" variant="ghost" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleRemove(root)}>
                                      {t("Remove", { context: "agent-connection-drive" })}
                                    </Button>
                                  )}
                                </span>
                              )}
                            </div>
                            {hasEnded && (
                              <div className="mt-2 space-y-1 text-xs text-muted-foreground" data-testid="agent-connection-drive-root-ended">
                                <p>
                                  <span>
                                    {root.status === "LOST"
                                      ? t("The provider no longer has it; noticed at a check")
                                      : root.revokedByAccountId != null
                                        ? t("Revoked by %name%", { replacements: { name: accountNameOf(root.revokedByAccountId) } })
                                        : t("Revoked; %agentName% no longer uses it", { replacements: { agentName } })}
                                  </span>
                                  {root.revokedAt != null && (
                                    <>
                                      {" · "}
                                      <AgentConnectionRelativeTime value={root.revokedAt} fallback="" />
                                    </>
                                  )}
                                </p>
                                {root.releaseWay === "RELEASED_TO_AGENT" && <p>{t("To bring it back, release it to %agentName% again from the connection it came from.", { replacements: { agentName } })}</p>}
                              </div>
                            )}
                            {isRule && <DriveRuleRootDetails root={root} resolution={agentConnectionDriveRuleResolutionOf(query.currentData, root)} />}
                            {root.status === "ACTIVE" && query.currentData?.placeFilesLevelsAvailable === true && (
                              <AgentConnectionDrivePlaceLevel
                                root={root}
                                connectionFilesLevel={query.currentData.connectionFilesLevel}
                                canChange={canSetAgentConnectionDrivePlaceFilesLevel(root, canManage, query.currentData)}
                              />
                            )}
                            {!isRule && root.status === "ACTIVE" && connection !== null && actions !== null && <AgentConnectionDriveRootSpaces root={root} connection={connection} actions={actions} spaces={spaces} />}
                          </li>
                        );

                      })}
                    </ul>
                  </section>
                ))}
              </div>
            )}
            {canManage && (
              <div className="flex flex-wrap gap-2 border-t pt-4">
                {onOpenScope !== undefined && (
                  <Button type="button" variant="outline" disabled={roots === null} onClick={onOpenScope} data-testid="agent-connection-drive-scope-open">
                    <Eye aria-hidden />
                    {t("What may %agentName% see?", { replacements: { agentName } })}
                  </Button>
                )}
                <Button type="button" disabled={!writesAllowed || roots === null} onClick={() => setIsPicking(true)} data-testid="agent-connection-drive-add">
                  <FolderPlus aria-hidden />
                  {t("Add a folder or shared drive")}
                </Button>
                <Button type="button" variant="outline" disabled={!writesAllowed || isBusy || usedRootCount === 0} onClick={() => void handleCheck()} data-testid="agent-connection-drive-check">
                  <SearchCheck aria-hidden />
                  {t("Check at the provider")}
                </Button>
                {isAgentOwned && viewer.mayManageSystemConnections && (
                  <Button type="button" variant="outline" disabled={!writesAllowed || isBusy} onClick={() => void handleDiscover()}>
                    <RefreshCw aria-hidden />
                    {t("Look for shares")}
                  </Button>
                )}
              </div>
            )}
            {!canManage && connection !== null && <p className="text-xs text-muted-foreground">{t("Only whoever manages this connection changes its folders.")}</p>}
          </>
        )}
      </div>
    </FormDrawer>
  );
};
