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

export interface AgentConnectionDriveItemPickerProps {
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
export const AgentConnectionDriveItemPicker = ({ connection, roots, releaseTargets, isItemSearchAvailable, isSharedDrivesSectionAvailable, supportedSearchFilters, onBack }: AgentConnectionDriveItemPickerProps) => {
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
