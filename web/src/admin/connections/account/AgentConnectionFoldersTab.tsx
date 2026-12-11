import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, cn, SegmentedControl, Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, Switch, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight, Folder, HardDrive, Info, Plus, RefreshCw } from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { AGENT_CONNECTION_DRIVE_CONTEXT, agentConnectionDriveReleaseTargetsOf, agentConnectionDriveRootIdOf, AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL, isAgentConnectionDriveRootEnded } from "../agent-connection-drives";
import { AGENT_CONNECTION_DRIVE_RULE_LABEL, isAgentConnectionDriveRuleKind, supportedAgentConnectionDriveSearchFiltersOf } from "../agent-connection-drive-scope";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionDrivePlaceFilesLevel, AgentConnectionDriveRoot, AgentConnectionDriveRootPlaceLevel, AgentConnectionSummary } from "../agent-connections-types";
import { AgentConnectionDriveItemPicker } from "../AgentConnectionDriveItemPicker";
import { AgentConnectionDriveScopeDialog } from "../AgentConnectionDriveScopeDialog";
import { AgentConnectionRelativeTime } from "../connection-parts";
import { AGENT_CONNECTION_OWNER_PLACE_KEY } from "../permissions/agent-connection-permissions-values";
import { PermissionLevelChip, usePermissionWords } from "../permissions/permission-parts";
import { useAgentConnectionAccount } from "./account-context";


/** "Wie der Account" in the segmented control (the request sends null). */
const AS_ACCOUNT = "AS_ACCOUNT";

/** The owner line (`driveRoots/{id}/filesLevel`): its own level words. */
const OWNER_STEPS: readonly string[] = ["READ", "WRITE_WITH_APPROVAL"];

/** A team line (`driveRoots/{id}/teamLevel`, C7): FILES capability levels; "Ändern mit Rückfrage" (delete included) = DELETE_WITH_APPROVAL. */
const TEAM_STEPS: readonly string[] = ["READ", "DELETE_WITH_APPROVAL"];

const STEP_LABEL: Readonly<Record<string, string>> = {
  AS_ACCOUNT: m("As the account", { context: "agent-connection-account" }),
  READ: m("Read only", { context: "agent-connection-account" }),
  WRITE_WITH_APPROVAL: m("Change with approval", { context: "agent-connection-account" }),
  DELETE_WITH_APPROVAL: m("Change with approval", { context: "agent-connection-account" }),
  SEND_BY_RULE: m("On its own", { context: "agent-connection-account" }),
};

const placeLevelsOf = (root: AgentConnectionDriveRoot): AgentConnectionDriveRootPlaceLevel[] => wireElementsOf(root.placeLevels);

export interface AgentConnectionFoldersTabProps {
  /** A folder whose drawer opens once the folders are there (`?folder=<driveRootId>`). */
  openFolderId?: number | null;
  isItemSearchAvailable?: boolean;
  isSharedDrivesSectionAvailable?: boolean;
}

interface FolderDrawerProps {
  connection: AgentConnectionSummary;
  root: AgentConnectionDriveRoot | null;
  teamLabels: Readonly<Record<number, string>>;
  /** The teams the whole account is shared with: the folder is theirs through the account. */
  accountTeamIds: readonly number[];
  releasableTeamIds: readonly number[];
  releaseIdOf: (root: AgentConnectionDriveRoot, agentSpaceId: number) => number | null;
  onClose: () => void;
  name: string;
}

/**
 * One folder: "For whom, and what may the agent do there?" — one line per recipient: the owner ("Für Sie") and each
 * team, each with its step ("Wie der Account" / "Nur lesen" / "Ändern mit Rückfrage"). A team line has a switch: on
 * shares the folder with the team (a release of the root), off takes it back. Saving sends only what changed: the owner
 * line through `driveRoots/{id}/filesLevel`, a team line through `driveRoots/{id}/teamLevel` (C7).
 */
const FolderDrawer = ({ connection, root, teamLabels, accountTeamIds, releasableTeamIds, releaseIdOf, onClose, name }: FolderDrawerProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const { mayChange } = useAgentConnectionAccount();
  const { agentName } = usePermissionWords();
  const [setOwnerLevel, ownerState] = (api.useSetAgentConnectionDriveRootFilesLevelMutation ?? NO_OWNER_LEVEL)();
  const [setTeamLevel, teamState] = (api.useSetAgentConnectionDriveRootTeamLevelMutation ?? NO_TEAM_LEVEL)();
  const [release, releaseState] = api.useReleaseAgentConnectionDriveRootToAgentSpaceMutation();
  const [revoke, revokeState] = api.useRevokeAgentConnectionDriveRootReleaseMutation();
  const [removeRoot, removeState] = api.useRemoveAgentConnectionDriveRootMutation();
  const lines = root === null ? [] : placeLevelsOf(root);
  const ownerLine = lines.find((line) => line.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY) ?? null;
  const teamIds = Array.from(new Set([...lines.filter((line) => line.agentSpaceId != null).map((line) => line.agentSpaceId as number), ...releasableTeamIds]));
  const initial = useMemo(() => {
    const values: Record<string, { isShared: boolean; level: string }> = {};
    values[AGENT_CONNECTION_OWNER_PLACE_KEY] = { isShared: true, level: (ownerLine?.filesLevel ?? root?.filesLevel) || AS_ACCOUNT };
    for (const teamId of teamIds) {
      const line = lines.find((candidate) => candidate.agentSpaceId === teamId);
      values[String(teamId)] = { isShared: line !== undefined, level: line?.filesLevel || AS_ACCOUNT };
    }
    return values;
    // the lines of the root decide; teamIds follows from them
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [root]);
  const [values, setValues] = useState(initial);
  useEffect(() => setValues(initial), [initial]);
  const canWrite = mayChange && writesAllowed;
  const driveRootId = root !== null ? agentConnectionDriveRootIdOf(root) : null;
  const isBusy = ownerState.isLoading || teamState.isLoading || releaseState.isLoading || revokeState.isLoading || removeState.isLoading;
  const levelOrNull = (level: string): AgentConnectionDrivePlaceFilesLevel | null => (level === AS_ACCOUNT ? null : (level as AgentConnectionDrivePlaceFilesLevel));
  const teamLevelOrNull = (level: string): string | null => (level === AS_ACCOUNT ? null : level);

  const save = async () => {
    if (driveRootId === null) return;
    try {
      const owner = values[AGENT_CONNECTION_OWNER_PLACE_KEY];
      if (owner !== undefined && owner.level !== initial[AGENT_CONNECTION_OWNER_PLACE_KEY]?.level) await setOwnerLevel({ driveRootId, filesLevel: levelOrNull(owner.level) }).unwrap();
      for (const teamId of teamIds) {
        const key = String(teamId);
        const before = initial[key];
        const after = values[key];
        if (after === undefined || before === undefined) continue;
        if (after.isShared && !before.isShared) {
          await release({ driveRootId, agentSpaceId: teamId }).unwrap();
          if (after.level !== AS_ACCOUNT) await setTeamLevel({ driveRootId, agentSpaceId: teamId, filesLevel: teamLevelOrNull(after.level) }).unwrap();
        }
        else if (!after.isShared && before.isShared && !accountTeamIds.includes(teamId)) {
          const releaseId = releaseIdOf(root as AgentConnectionDriveRoot, teamId);
          if (releaseId !== null) await revoke({ driveRootReleaseId: releaseId }).unwrap();
        } else if (after.isShared && after.level !== before.level) await setTeamLevel({ driveRootId, agentSpaceId: teamId, filesLevel: teamLevelOrNull(after.level) }).unwrap();
      }
      notify.success(t("Saved", { context: "agent-connection-account" }));
      onClose();
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be saved", { context: "agent-connection-account" })));
    }
  };

  const remove = async () => {
    if (root === null) return;
    const confirmed = await confirm({
      title: t("Remove “%name%”?", { context: "agent-connection-account", replacements: { name } }),
      description: t("%agentName% no longer sees this folder, nobody sees it through %agentName%. The folder itself stays at the provider.", { context: "agent-connection-account", replacements: { agentName } }),
      confirmLabel: t("Remove folder", { context: "agent-connection-account" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      const ruleKind = isAgentConnectionDriveRuleKind(root.rootKind) ? root.rootKind : undefined;
      await removeRoot({ connectionId: connection.connectionId, itemId: ruleKind === undefined ? (root.itemId ?? undefined) : undefined, rootKind: ruleKind }).unwrap();
      notify.success(t("Folder removed", { context: "agent-connection-account" }));
      onClose();
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be removed", { context: "agent-connection-account" })));
    }
  };

  const stepControl = (key: string, disabled: boolean, steps: readonly string[]) => (
    <SegmentedControl
      aria-label={t("Step", { context: "agent-connection-account" })}
      value={values[key]?.level ?? AS_ACCOUNT}
      onValueChange={(level) => setValues((current) => ({ ...current, [key]: { isShared: current[key]?.isShared ?? true, level } }))}
      options={[AS_ACCOUNT, ...steps].map((level) => ({ value: level, label: STEP_LABEL[level] ?? level, context: "agent-connection-account", disabled: disabled || !canWrite }))}
      fullWidth
    />
  );

  return (
    <Sheet open={root !== null} onOpenChange={(open) => (open ? undefined : onClose())}>
      <SheetContent className="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-lg" data-testid="agent-connection-folder-drawer">
        <SheetHeader>
          <SheetTitle className="flex items-center gap-2">
            <Folder aria-hidden className="size-4" />
            {name}
          </SheetTitle>
          <SheetDescription>{root?.path ?? ""}</SheetDescription>
        </SheetHeader>
        <div className="grid gap-5 px-4 pb-4">
          <p className="text-sm font-semibold">{t("For whom, and what may %agentName% do there?", { context: "agent-connection-account", replacements: { agentName } })}</p>
          <div className="grid gap-2">
            <span className="text-sm font-semibold">{t("For you", { context: "agent-connection-account" })}</span>
            {stepControl(AGENT_CONNECTION_OWNER_PLACE_KEY, false, OWNER_STEPS)}
          </div>
          {teamIds.map((teamId) => {
            const key = String(teamId);
            const isThroughAccount = accountTeamIds.includes(teamId);
            const isShared = values[key]?.isShared === true || isThroughAccount;
            return (
              <div key={teamId} className="grid gap-2 border-t pt-4" data-team-id={teamId}>
                <div className="flex items-center gap-3">
                  <span className="min-w-0 flex-1 text-sm font-semibold">{teamLabels[teamId] ?? `#${teamId}`}</span>
                  <Switch
                    checked={isShared}
                    disabled={!canWrite || isThroughAccount}
                    onCheckedChange={(checked) => setValues((current) => ({ ...current, [key]: { level: current[key]?.level ?? AS_ACCOUNT, isShared: checked } }))}
                    aria-label={t("Share with %team%", { context: "agent-connection-account", replacements: { team: teamLabels[teamId] ?? "" } })}
                  />
                </div>
                {isThroughAccount && <span className="text-xs text-muted-foreground">{t("The team has the whole account: this folder comes with it.", { context: "agent-connection-account" })}</span>}
                {isShared && stepControl(key, false, TEAM_STEPS)}
              </div>
            );
          })}
          <div className="flex gap-2.5 rounded-xl bg-muted p-3 text-sm">
            <Info aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span className="text-muted-foreground">
              {t("A folder is never above the account: “As the account” follows the step of Files in the tab “Rights”. The strictest line counts.", { context: "agent-connection-account" })}
            </span>
          </div>
          <dl className="grid gap-1 text-xs text-muted-foreground">
            {root?.lastCheckedAt != null && (
              <div className="flex gap-1">
                <dt>{t("Checked at the provider", { context: "agent-connection-account" })}</dt>
                <dd>
                  <AgentConnectionRelativeTime value={root.lastCheckedAt} fallback="" />
                </dd>
              </div>
            )}
          </dl>
          <div className="flex flex-wrap gap-2 border-t pt-4">
            <Button type="button" onClick={() => void save()} disabled={!canWrite || isBusy}>
              {t("Save", { context: "agent-connection-account" })}
            </Button>
            <Button type="button" variant="outline" onClick={onClose}>
              {t("Cancel")}
            </Button>
            <Button type="button" variant="ghost" className="ml-auto text-destructive hover:text-destructive" onClick={() => void remove()} disabled={!canWrite || isBusy}>
              {t("Remove folder", { context: "agent-connection-account" })}
            </Button>
          </div>
        </div>
      </SheetContent>
    </Sheet>
  );
};

type ContextApi = ReturnType<typeof useAgentConnectionsContext>["api"];

/** Stands in for a mutation hook the host's api lacks: every call fails with the server's word. */
const failingMutation = () => [() => ({ unwrap: () => Promise.reject(new Error("This server does not support it yet.")) }), { isLoading: false }];
const NO_OWNER_LEVEL = failingMutation as unknown as NonNullable<ContextApi["useSetAgentConnectionDriveRootFilesLevelMutation"]>;
const NO_TEAM_LEVEL = failingMutation as unknown as NonNullable<ContextApi["useSetAgentConnectionDriveRootTeamLevelMutation"]>;

/**
 * The tab "Ordner": the folders the agent sees, one row each with the owner's line ("Für Sie") and the
 * teams' lines ("Für Teams"), its state at the provider; "Ordner hinzufügen" opens the picker, "Mehr zeigen" the scope
 * choice (My Drive, all shared drives, everything), "Bei Google prüfen" checks every folder again. A row opens the
 * folder's drawer.
 */
export const AgentConnectionFoldersTab = ({ openFolderId = null, isItemSearchAvailable = true, isSharedDrivesSectionAvailable = true }: AgentConnectionFoldersTabProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, viewer } = useAgentConnectionsContext();
  const { connection, mayChange } = useAgentConnectionAccount();
  const { agentName, levelLabel } = usePermissionWords();
  const connectionId = connection.connectionId;
  const query = api.useAgentConnectionDriveRootsQuery({ connectionId });
  const listQuery = api.useAgentConnectionsQuery();
  const [checkRoots, checkState] = api.useCheckAgentConnectionDriveRootsMutation();
  const [isPicking, setPicking] = useState(false);
  const [isScopeOpen, setScopeOpen] = useState(false);
  const [openRootId, setOpenRootId] = useState<number | null>(null);
  const data = query.currentData;
  const roots = useMemo(() => wireElementsOf(data?.driveRoots), [data]);
  const shownRoots = roots.filter((root) => !isAgentConnectionDriveRootEnded(root) || root.status === "LOST");
  const releases = wireElementsOf(data?.driveRootReleases);
  const teamLabels = useMemo(() => Object.fromEntries(wireElementsOf(data?.agentSpaceLabels).map((label) => [Number(label.id), label.label ?? ""])) as Record<number, string>, [data]);
  const accountTeamIds = (data?.connectionAgentSpaceIds ?? []).filter((teamId) => !(data?.driveRootsOnlyAgentSpaceIds ?? []).includes(teamId));
  const releasableTeamIds = data?.releasableAgentSpaceIds ?? [];
  const connectionFilesLevel = data?.connectionFilesLevel ?? null;
  const releaseIdOf = (root: AgentConnectionDriveRoot, agentSpaceId: number): number | null => {
    const rootId = agentConnectionDriveRootIdOf(root);
    const found = releases.find((candidate) => Number(candidate.agentConnectionDriveRootId) === rootId && candidate.agentSpaceId === agentSpaceId && candidate.revokedAt == null);
    return found?.id != null ? Number(found.id) : null;
  };
  const lastChecked = shownRoots.map((root) => root.lastCheckedAt ?? "").filter((value) => value !== "").sort().pop() ?? null;
  const canWrite = mayChange && writesAllowed;

  const openedFolder = useRef<number | null>(null);
  useEffect(() => {
    if (openFolderId === null || openedFolder.current === openFolderId || data === undefined) return;
    openedFolder.current = openFolderId;
    setOpenRootId(openFolderId);
  }, [openFolderId, data]);

  const nameOf = (root: AgentConnectionDriveRoot): string =>
    isAgentConnectionDriveRuleKind(root.rootKind) ? t(AGENT_CONNECTION_DRIVE_RULE_LABEL[root.rootKind], { context: AGENT_CONNECTION_DRIVE_CONTEXT }) : root.itemName || root.itemId || "";
  const lineLevel = (line: AgentConnectionDriveRootPlaceLevel | undefined) => line?.effectiveFilesLevel ?? connectionFilesLevel ?? "READ";

  const check = async () => {
    try {
      await checkRoots({ connectionId }).unwrap();
      notify.success(t("Checked at the provider", { context: "agent-connection-account" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folders could not be checked", { context: "agent-connection-account" })));
    }
  };

  if (isPicking) {
    const connections = listQuery.data?.connections ?? [];
    return (
      <div className="rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid="agent-connection-folders-picker">
        <AgentConnectionDriveItemPicker
          connection={connection}
          roots={roots}
          releaseTargets={agentConnectionDriveReleaseTargetsOf(connection, connections, viewer)}
          isItemSearchAvailable={isItemSearchAvailable}
          isSharedDrivesSectionAvailable={isSharedDrivesSectionAvailable}
          supportedSearchFilters={supportedAgentConnectionDriveSearchFiltersOf(data)}
          onBack={() => setPicking(false)}
        />
      </div>
    );
  }

  const openRoot = openRootId === null ? null : (roots.find((root) => agentConnectionDriveRootIdOf(root) === openRootId) ?? null);
  return (
    <div className="grid gap-4 rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid="agent-connection-folders-tab">
      <div className="flex flex-wrap items-start gap-3">
        <p className="min-w-0 flex-[1_1_20rem] text-sm">
          {t("%agentName% sees only these folders. Everything else of the account stays closed to it.", { context: "agent-connection-account", replacements: { agentName } })}{" "}
          {canWrite && (
            <button type="button" className="font-semibold text-brand-emphasis underline-offset-2 hover:underline" onClick={() => setScopeOpen(true)}>
              {t("Show more …", { context: "agent-connection-account" })}
            </button>
          )}
        </p>
        <Button type="button" size="sm" onClick={() => setPicking(true)} disabled={!canWrite}>
          <Plus aria-hidden />
          {t("Add folder", { context: "agent-connection-account" })}
        </Button>
      </div>
      {query.isLoading ? (
        <p className="text-sm text-muted-foreground">{t("Loading …", { context: "agent-connection-account" })}</p>
      ) : shownRoots.length === 0 ? (
        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("No folder yet: %agentName% sees nothing of the files.", { context: "agent-connection-account", replacements: { agentName } })}</p>
      ) : (
        <div className="overflow-x-auto rounded-xl border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{t("Folder", { context: "agent-connection-account" })}</TableHead>
                <TableHead>{t("For you", { context: "agent-connection-account" })}</TableHead>
                <TableHead>{t("For teams", { context: "agent-connection-account" })}</TableHead>
                <TableHead>{t("State", { context: "agent-connection-account" })}</TableHead>
                <TableHead>
                  <span className="sr-only">{t("Open", { context: "agent-connection-account" })}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {shownRoots.map((root) => {
                const rootId = agentConnectionDriveRootIdOf(root);
                const lines = placeLevelsOf(root);
                const ownerLine = lines.find((line) => line.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY);
                const teamLines = lines.filter((line) => line.agentSpaceId != null);
                const isLost = root.status === "LOST";
                const sectionLabel = AGENT_CONNECTION_DRIVE_ROOT_SECTION_LABEL[root.section ?? ""];
                return (
                  <TableRow key={String(root.id)} className="cursor-pointer" onClick={() => setOpenRootId(rootId)} data-drive-root-id={rootId ?? undefined}>
                    <TableCell>
                      <span className="flex items-center gap-2 font-medium">
                        {root.rootKind === "SHARED_DRIVE" ? <HardDrive aria-hidden className="size-4 text-muted-foreground" /> : <Folder aria-hidden className="size-4 text-muted-foreground" />}
                        {nameOf(root)}
                      </span>
                      <span className="block text-xs text-muted-foreground">{root.path ?? (sectionLabel !== undefined ? t(sectionLabel, { context: AGENT_CONNECTION_DRIVE_CONTEXT }) : "")}</span>
                    </TableCell>
                    <TableCell>
                      <span className="flex flex-wrap items-center gap-1.5">
                        <PermissionLevelChip level={lineLevel(ownerLine)} capability="FILES" size="sm" />
                        {(ownerLine?.filesLevel ?? root.filesLevel) == null && <span className="text-xs text-muted-foreground">{t("as the account", { context: "agent-connection-account" })}</span>}
                      </span>
                    </TableCell>
                    <TableCell>
                      {teamLines.length === 0 ? (
                        <span className="text-sm text-muted-foreground">—</span>
                      ) : (
                        <span className="grid gap-1">
                          {teamLines.map((line) => (
                            <span key={line.placeKey} className="flex flex-wrap items-center gap-1.5 text-sm">
                              {teamLabels[line.agentSpaceId as number] ?? ""}
                              <PermissionLevelChip level={lineLevel(line)} capability="FILES" size="sm" />
                            </span>
                          ))}
                        </span>
                      )}
                    </TableCell>
                    <TableCell className="text-sm whitespace-nowrap">
                      <span className={cn("inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap", isLost ? "bg-warning-soft text-warning" : "bg-success-soft text-success")}>
                        <span aria-hidden className="size-1.5 rounded-full bg-current" />
                        {isLost ? t("no longer at the provider", { context: "agent-connection-account" }) : t("active", { context: "agent-connection-account" })}
                      </span>
                    </TableCell>
                    <TableCell className="text-right">
                      <ChevronRight aria-hidden className="ml-auto size-4 text-muted-foreground" />
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}
      <div className="flex flex-wrap items-center gap-3 text-sm text-muted-foreground">
        <span>
          {lastChecked !== null ? (
            <>
              {t("Last checked at the provider", { context: "agent-connection-account" })} <AgentConnectionRelativeTime value={lastChecked} fallback="" />
            </>
          ) : (
            t("Not checked at the provider yet.", { context: "agent-connection-account" })
          )}
        </span>
        <Button type="button" variant="outline" size="sm" onClick={() => void check()} disabled={!canWrite || checkState.isLoading}>
          <RefreshCw aria-hidden className={checkState.isLoading ? "animate-spin" : undefined} />
          {t("Check at the provider", { context: "agent-connection-account" })}
        </Button>
        {connectionFilesLevel !== null && <span className="ml-auto">{t("Files of the account: %level%", { context: "agent-connection-account", replacements: { level: levelLabel(connectionFilesLevel, "FILES") } })}</span>}
      </div>
      <FolderDrawer
        connection={connection}
        root={openRoot}
        name={openRoot !== null ? nameOf(openRoot) : ""}
        teamLabels={teamLabels}
        accountTeamIds={accountTeamIds}
        releasableTeamIds={releasableTeamIds}
        releaseIdOf={releaseIdOf}
        onClose={() => setOpenRootId(null)}
      />
      <AgentConnectionDriveScopeDialog
        connection={isScopeOpen ? connection : null}
        onPickAreas={() => setPicking(true)}
        onClose={() => setScopeOpen(false)}
      />
    </div>
  );
};
