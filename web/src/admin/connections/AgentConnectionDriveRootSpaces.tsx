import { FormDialog, FormErrors, FormFieldFrame } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { Lock, Share2, Undo2, Users, X } from "lucide-react";
import { useEffect, useState } from "react";
import {
  AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION,
  type AgentConnectionDriveRootActions,
  activeAgentConnectionDriveRootReleasesOf,
  agentConnectionDriveTeamShareFilesLevelChoicesUnder,
  agentConnectionDriveLabelOf,
  agentConnectionDriveRootIdOf,
  agentConnectionDriveRootReleaseIdOf,
  agentConnectionDriveRootSpaceStateOf,
  canRevokeAgentConnectionDriveRootRelease,
  isAgentConnectionDriveTeamShareAsConnection,
  releasableAgentSpaceIdsOfDriveRoot,
} from "./agent-connection-drives";
import { AGENT_CONNECTION_LEVEL_CONTEXT, AGENT_CONNECTION_LEVEL_LABEL } from "./agent-connection-format";
import { useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionDriveLabel, AgentConnectionDriveRoot, AgentConnectionDriveRootRelease, AgentConnectionLevel, AgentConnectionSummary } from "./agent-connections-types";

/** What a drive answer says about agent spaces: the releases of the roots, where the viewer may release to, what the connection is shared with, the host's names. */
export interface AgentConnectionDriveSpaces {
  releases: readonly AgentConnectionDriveRootRelease[];
  releasableAgentSpaceIds: readonly number[];
  connectionAgentSpaceIds: readonly number[];
  /** The spaces that use the connection only for the roots released to them (FILES alone). */
  driveRootsOnlyAgentSpaceIds?: readonly number[];
  agentSpaceLabels: readonly AgentConnectionDriveLabel[];
  /** The connection's own FILES level (a team share is never above it; absent from an older server). */
  connectionFilesLevel?: string | null;
}

/** The name of a team share's FILES level (a fixed level, or "as the connection") in the drive context. */
const teamShareFilesLevelLabelOf = (t: ReturnType<typeof useTranslate>["t"], level: string): string => {
  if (level === AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION) return t("As the connection", { context: "agent-connection-drive" });
  if (level === "WRITE_WITH_APPROVAL") return t("Read and write with approval", { context: "agent-connection-drive" });
  if (level === "DELETE_WITH_APPROVAL") return t("Also delete with approval", { context: "agent-connection-drive" });
  if (level === "READ") return t("Read only", { context: "agent-connection-drive" });
  // a fixed level the dialog does not offer (DRAFT, SEND_WITH_APPROVAL, … stored by an API client or before): its level name
  if (level in AGENT_CONNECTION_LEVEL_LABEL) return t(AGENT_CONNECTION_LEVEL_LABEL[level as AgentConnectionLevel], { context: AGENT_CONNECTION_LEVEL_CONTEXT });
  return t("Read only", { context: "agent-connection-drive" });
};

interface ReleaseToSpaceDialogProps {
  root: AgentConnectionDriveRoot;
  rootName: string;
  isOpen: boolean;
  /** The first release of a root that still follows the connection: it restricts the root to its released spaces. */
  isFirstRelease: boolean;
  /** The spaces the root can still be released to. */
  agentSpaceIds: readonly number[];
  connectionAgentSpaceIds: readonly number[];
  /** The connection's own FILES level: the dialog offers the fixed levels below it and "as the connection". */
  connectionFilesLevel?: string | null;
  spaceNameOf: (agentSpaceId: number) => string;
  onClose: () => void;
}

/**
 * "Release to a space": one root of the connection for one agent space (`POST driveRoots/{id}/releases`). The dialog
 * names the effect (the first release takes the root from the connection's other spaces); its submit is the
 * confirmation.
 */
const ReleaseToSpaceDialog = ({ root, rootName, isOpen, isFirstRelease, agentSpaceIds, connectionAgentSpaceIds, connectionFilesLevel, spaceNameOf, onClose }: ReleaseToSpaceDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const [release, releaseState] = api.useReleaseAgentConnectionDriveRootToAgentSpaceMutation();
  const firstAgentSpaceId = agentSpaceIds[0] ?? null;
  // fixed levels below the connection's, then "as the connection"; the first is the default (READ where it is below)
  const filesLevelChoices = agentConnectionDriveTeamShareFilesLevelChoicesUnder(connectionFilesLevel);
  const defaultFilesLevelChoice = filesLevelChoices[0] ?? AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION;
  const [agentSpaceId, setAgentSpaceId] = useState<number | null>(firstAgentSpaceId);
  const [filesLevel, setFilesLevel] = useState<string>(defaultFilesLevelChoice);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setAgentSpaceId(firstAgentSpaceId);
    setFilesLevel(defaultFilesLevelChoice);
    setSubmitError(null);
  }, [isOpen, firstAgentSpaceId, defaultFilesLevelChoice]);

  const filesLevelLabelOf = (level: string): string => teamShareFilesLevelLabelOf(t, level);

  const driveRootId = agentConnectionDriveRootIdOf(root);
  const isSharedWithSpace = agentSpaceId === null || connectionAgentSpaceIds.includes(agentSpaceId);

  const handleSubmit = async () => {
    if (driveRootId === null || agentSpaceId === null || !writesAllowed) return;
    setSubmitError(null);
    try {
      await release({ driveRootId, agentSpaceId, filesLevel: isSharedWithSpace || filesLevel === AGENT_CONNECTION_DRIVE_TEAM_SHARE_AS_CONNECTION ? null : filesLevel }).unwrap();
      notify.success(t("“%name%” released to %spaceName%", { replacements: { name: rootName, spaceName: spaceNameOf(agentSpaceId) } }));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("The release to the space could not be created"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={isOpen}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      title={t("Release “%name%” to a space", { replacements: { name: rootName } })}
      description={
        isFirstRelease
          ? t("From now on only the spaces you release it to use “%name%”; the connection’s other spaces lose it.", { replacements: { name: rootName } })
          : t("The space uses “%name%” through this connection, beside the spaces it is released to already.", { replacements: { name: rootName } })
      }
      submitLabel={t("Release", { context: "agent-connection-drive" })}
      pendingLabel={t("Releasing…")}
      isPending={releaseState.isLoading}
      isDirty={false}
      submitDisabled={!writesAllowed || agentSpaceId === null || driveRootId === null}
      data-testid="agent-connection-drive-release-to-space"
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        <FormFieldFrame
          label={t("Space", { context: "agent-connection-drive" })}
          description={
            isSharedWithSpace
              ? undefined
              : t("The connection is not shared with this space: it gets “%name%” and the other folders released to it, files only at the level below — no mail, calendar or contacts.", { replacements: { name: rootName } })
          }
        >
          {(control) => (
            <Select value={agentSpaceId === null ? "" : String(agentSpaceId)} onValueChange={(value) => setAgentSpaceId(Number(value))}>
              <SelectTrigger {...control} className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {agentSpaceIds.map((id) => (
                  <SelectItem key={id} value={String(id)}>
                    {spaceNameOf(id)}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </FormFieldFrame>
        {!isSharedWithSpace && (
          <FormFieldFrame
            label={t("Files in this space", { context: "agent-connection-drive" })}
            description={t("Holds for every folder released to this space; never more than the connection itself allows. “As the connection” follows every later change of the connection’s level.")}
          >
            {(control) => (
              <Select value={filesLevel} onValueChange={setFilesLevel}>
                <SelectTrigger {...control} className="w-full" data-testid="agent-connection-drive-release-files-level">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {filesLevelChoices.map((level) => (
                    <SelectItem key={level} value={level}>
                      {filesLevelLabelOf(level)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          </FormFieldFrame>
        )}
      </div>
    </FormDialog>
  );
};

export interface AgentConnectionDriveRootSpacesProps {
  /** An ACTIVE root. */
  root: AgentConnectionDriveRoot;
  connection: AgentConnectionSummary;
  /** What the viewer may do with the root (`agentConnectionDriveRootActionsOf`). */
  actions: AgentConnectionDriveRootActions;
  spaces: AgentConnectionDriveSpaces;
}

/**
 * "Released to" of one active root: which agent spaces use it. By default it follows the connection's sharing; once
 * released to a space or set to "only for the owner" it is restricted to the spaces of its active releases. Whoever
 * manages the connection releases it to a space, restricts it and lets it follow the connection again; a release is
 * taken back by the person who released it or with the system right. Every write names its effect and is off without
 * write access.
 */
export const AgentConnectionDriveRootSpaces = ({ root, connection, actions, spaces }: AgentConnectionDriveRootSpacesProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const { api, writesAllowed, viewer } = useAgentConnectionsContext();
  const [revokeRelease, revokeState] = api.useRevokeAgentConnectionDriveRootReleaseMutation();
  const [restrict, restrictState] = api.useRestrictAgentConnectionDriveRootMutation();
  const [followConnection, followState] = api.useFollowAgentConnectionSharingWithDriveRootMutation();
  const [releaseAgain, releaseAgainState] = api.useReleaseAgentConnectionDriveRootToAgentSpaceMutation();
  const [isReleasing, setIsReleasing] = useState(false);

  const driveRootId = agentConnectionDriveRootIdOf(root);
  const name = root.itemName || root.itemId || "";
  const state = agentConnectionDriveRootSpaceStateOf(root, spaces.releases);
  const activeReleases = activeAgentConnectionDriveRootReleasesOf(root, spaces.releases);
  const releasableAgentSpaceIds = releasableAgentSpaceIdsOfDriveRoot(root, spaces.releases, spaces.releasableAgentSpaceIds);
  const isBusy = revokeState.isLoading || restrictState.isLoading || followState.isLoading || releaseAgainState.isLoading;
  const isOwnConnection = viewer.accountId !== null && connection.ownerAccountId != null && String(connection.ownerAccountId) === String(viewer.accountId);

  const spaceNameOf = (agentSpaceId: number): string => agentConnectionDriveLabelOf(spaces.agentSpaceLabels, agentSpaceId) ?? t("Space #%id%", { replacements: { id: agentSpaceId } });
  const connectionSpaceNames = spaces.connectionAgentSpaceIds.map(spaceNameOf);
  const driveRootsOnlyAgentSpaceIds = spaces.driveRootsOnlyAgentSpaceIds ?? [];
  // a release that works nowhere yet: its space has neither a share of the whole connection nor one for its released roots
  const unsharedReleases = activeReleases.filter(
    (release) => release.agentSpaceId != null && !spaces.connectionAgentSpaceIds.includes(release.agentSpaceId) && !driveRootsOnlyAgentSpaceIds.includes(release.agentSpaceId),
  );

  const handleMakeReleaseWork = async (release: AgentConnectionDriveRootRelease) => {
    if (driveRootId === null || release.agentSpaceId == null || !writesAllowed) return;
    const spaceName = spaceNameOf(release.agentSpaceId);
    try {
      await releaseAgain({ driveRootId, agentSpaceId: release.agentSpaceId }).unwrap();
      notify.success(t("“%name%” works in %spaceName% now, files only", { replacements: { name, spaceName } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The release to the space could not be created")));
    }
  };

  const handleRevokeRelease = async (release: AgentConnectionDriveRootRelease) => {
    const driveRootReleaseId = agentConnectionDriveRootReleaseIdOf(release);
    if (driveRootReleaseId === null || release.agentSpaceId == null || !writesAllowed) return;
    const spaceName = spaceNameOf(release.agentSpaceId);
    const isLastRelease = activeReleases.length === 1;
    const confirmed = await confirm({
      title: t("Take “%name%” back from %spaceName%?", { replacements: { name, spaceName } }),
      description: isLastRelease
        ? t("%spaceName% stops using “%name%” at once. It is the last space: afterwards only the owner uses it.", { replacements: { name, spaceName } })
        : t("%spaceName% stops using “%name%” at once. The other spaces it is released to keep it.", { replacements: { name, spaceName } }),
      confirmLabel: t("Take back", { context: "agent-connection-drive" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await revokeRelease({ driveRootReleaseId }).unwrap();
      notify.success(t("“%name%” taken back from %spaceName%", { replacements: { name, spaceName } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The release to the space could not be taken back")));
    }
  };

  const handleRestrict = async () => {
    if (driveRootId === null || !writesAllowed) return;
    const confirmed = await confirm({
      title: t("Use “%name%” only for the owner?", { replacements: { name } }),
      description: t("No space uses “%name%” any more, the spaces the connection is shared with included. The owner’s own use stays as it is.", { replacements: { name } }),
      confirmLabel: t("Only for the owner", { context: "agent-connection-drive" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await restrict({ driveRootId }).unwrap();
      notify.success(t("“%name%” is only for the owner now", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be restricted")));
    }
  };

  const handleFollowConnection = async () => {
    if (driveRootId === null || !writesAllowed) return;
    const confirmed = await confirm({
      title: t("Let “%name%” follow the connection again?", { replacements: { name } }),
      description: t("Every space the connection is shared with uses “%name%” again, and its own releases to spaces end.", { replacements: { name } }),
      confirmLabel: t("Follow the connection again", { context: "agent-connection-drive" }),
    });
    if (!confirmed) return;
    try {
      await followConnection({ driveRootId }).unwrap();
      notify.success(t("“%name%” follows the connection again", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The folder could not be set to follow the connection")));
    }
  };

  const hasActions = actions.canReleaseToSpace || actions.canRestrict || actions.canFollowConnection;

  return (
    <div className="mt-3 space-y-2 border-t pt-2 text-xs" data-testid="agent-connection-drive-root-spaces" data-space-state={state}>
      <div className="flex min-w-0 flex-wrap items-center gap-1.5">
        <span className="font-medium text-muted-foreground">{t("Released to", { context: "agent-connection-drive" })}</span>
        {state === "connection" && (
          <span className="min-w-0">
            {t("Follows the connection’s sharing")}
            <span className="text-muted-foreground">
              {" · "}
              {connectionSpaceNames.length > 0
                ? connectionSpaceNames.join(", ")
                : isOwnConnection
                  ? t("only you", { context: "agent-connection-drive" })
                  : t("only the owner", { context: "agent-connection-drive" })}
            </span>
          </span>
        )}
        {state === "none" && (
          <span className="inline-flex items-center gap-1">
            <Lock aria-hidden className="size-3 text-muted-foreground" />
            {t("No space — only the owner uses it")}
          </span>
        )}
        {state === "spaces" &&
          activeReleases.map((release) => {
            const driveRootReleaseId = agentConnectionDriveRootReleaseIdOf(release);
            const spaceName = release.agentSpaceId == null ? "" : spaceNameOf(release.agentSpaceId);
            const isNotInEffect = unsharedReleases.includes(release);
            const isFilesOnly = release.agentSpaceId != null && driveRootsOnlyAgentSpaceIds.includes(release.agentSpaceId);
            const isAsConnection = isFilesOnly && isAgentConnectionDriveTeamShareAsConnection(release);
            const fixedTeamFilesLevel = isFilesOnly && !isAsConnection ? (release.teamFilesLevel ?? null) : null;
            return (
              <span
                key={driveRootReleaseId ?? spaceName}
                className={`inline-flex max-w-full items-center gap-1 rounded-full border px-2 py-0.5 font-medium ${isNotInEffect ? "border-dashed text-muted-foreground" : "bg-muted"}`}
                data-drive-root-release={driveRootReleaseId ?? undefined}
                data-release-state={isNotInEffect ? "not-in-effect" : isFilesOnly ? "files-only" : "connection"}
              >
                <Users aria-hidden className="size-3 shrink-0 text-muted-foreground" />
                <span className="truncate">{spaceName}</span>
                {isNotInEffect && <span className="shrink-0 font-normal">{t("· not in effect yet", { context: "agent-connection-drive" })}</span>}
                {isFilesOnly && <span className="shrink-0 font-normal text-muted-foreground">{t("· files only", { context: "agent-connection-drive" })}</span>}
                {isAsConnection && (
                  <span className="shrink-0 font-normal text-muted-foreground" data-team-files-level="as-connection">
                    {t("· as the connection", { context: "agent-connection-drive" })}
                  </span>
                )}
                {fixedTeamFilesLevel !== null && (
                  <span className="shrink-0 font-normal text-muted-foreground" data-team-files-level={fixedTeamFilesLevel}>
                    {" · "}
                    {teamShareFilesLevelLabelOf(t, fixedTeamFilesLevel)}
                  </span>
                )}
                {canRevokeAgentConnectionDriveRootRelease(release, viewer) && (
                  <button
                    type="button"
                    className="shrink-0 rounded-full p-0.5 text-muted-foreground hover:text-foreground disabled:pointer-events-none disabled:opacity-50"
                    aria-label={t("Take “%name%” back from %spaceName%", { replacements: { name, spaceName } })}
                    disabled={!writesAllowed || isBusy}
                    onClick={() => void handleRevokeRelease(release)}
                  >
                    <X aria-hidden className="size-3" />
                  </button>
                )}
              </span>
            );
          })}
      </div>
      {unsharedReleases.map((release) => (
        <div key={agentConnectionDriveRootReleaseIdOf(release) ?? release.agentSpaceId} className="flex flex-wrap items-center gap-1.5 text-muted-foreground" data-testid="agent-connection-drive-release-not-in-effect">
          <span>
            {t("%spaceName% does not use “%name%” yet: the space has neither the connection nor its released folders.", {
              replacements: { name, spaceName: release.agentSpaceId == null ? "" : spaceNameOf(release.agentSpaceId) },
            })}
          </span>
          {actions.canReleaseToSpace && (
            <Button type="button" variant="outline" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleMakeReleaseWork(release)}>
              <Share2 aria-hidden />
              {t("Put it in effect, files only", { context: "agent-connection-drive" })}
            </Button>
          )}
        </div>
      ))}
      {hasActions && (
        <div className="flex flex-wrap items-center gap-1.5">
          {actions.canReleaseToSpace && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={!writesAllowed || isBusy || releasableAgentSpaceIds.length === 0}
              title={releasableAgentSpaceIds.length === 0 ? t("There is no further space you can release it to.") : undefined}
              onClick={() => setIsReleasing(true)}
            >
              <Share2 aria-hidden />
              {t("Release to a space")}
            </Button>
          )}
          {actions.canRestrict && (
            <Button type="button" variant="ghost" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleRestrict()}>
              <Lock aria-hidden />
              {t("Only for the owner", { context: "agent-connection-drive" })}
            </Button>
          )}
          {actions.canFollowConnection && (
            <Button type="button" variant="ghost" size="sm" disabled={!writesAllowed || isBusy} onClick={() => void handleFollowConnection()}>
              <Undo2 aria-hidden />
              {t("Follow the connection again", { context: "agent-connection-drive" })}
            </Button>
          )}
        </div>
      )}
      {actions.canReleaseToSpace && (
        <ReleaseToSpaceDialog
          root={root}
          rootName={name}
          isOpen={isReleasing}
          isFirstRelease={state === "connection"}
          agentSpaceIds={releasableAgentSpaceIds}
          connectionAgentSpaceIds={spaces.connectionAgentSpaceIds}
          connectionFilesLevel={spaces.connectionFilesLevel}
          spaceNameOf={spaceNameOf}
          onClose={() => setIsReleasing(false)}
        />
      )}
    </div>
  );
};
