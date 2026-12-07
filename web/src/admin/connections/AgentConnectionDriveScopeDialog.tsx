import { FormDialog, FormErrors, FormFieldFrame } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { cn, SegmentedControl, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { CalendarClock, FolderTree, Globe, HardDrive, ShieldAlert, UserRound, type LucideIcon } from "lucide-react";
import { useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../wire/admin-wire";
import {
  AGENT_CONNECTION_DRIVE_FILES_LEVELS,
  AGENT_CONNECTION_DRIVE_RULE_LABEL,
  AGENT_CONNECTION_DRIVE_SCOPE_CHOICES,
  type AgentConnectionDriveScopeBlocker,
  type AgentConnectionDriveScopeChoice,
  agentConnectionDriveRuleResolutionOf,
  agentConnectionDriveScopeBlockerOf,
  agentConnectionDriveScopeChoiceOf,
  agentConnectionFilesLevelOf,
  findActiveAgentConnectionDriveRuleRoot,
  isAgentConnectionDriveRuleRoot,
  isAgentConnectionMyDriveShareable,
  myDriveRootShareableAgentSpaceIdsOf,
  planAgentConnectionDriveScope,
  supportedAgentConnectionDriveRuleKindsOf,
} from "./agent-connection-drive-scope";
import { AGENT_CONNECTION_DRIVE_CONTEXT, AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL, AGENT_CONNECTION_DRIVE_ITEMS_SECTIONS, isAgentConnectionDriveRootEnded } from "./agent-connection-drives";
import {
  AGENT_CONNECTION_LEVEL_CONTEXT,
  AGENT_CONNECTION_LEVEL_LABEL,
  agentConnectionLevelRank,
  agentConnectionNameOf,
  agentConnectionVisibilityOf,
  canManageAgentConnection,
  isAgentConnectionConsentRequiredMessage,
  isAgentConnectionLevel,
} from "./agent-connection-format";
import { useAgentConnectionLevelHelp, useAgentConnectionsContext, useAgentConnectionVisibilityOptions } from "./agent-connections-context";
import type { AgentConnectionLevel, AgentConnectionSummary, AgentConnectionVisibility } from "./agent-connections-types";
import { useAgentConnect } from "./use-agent-connect";

const CHOICE_ICON: Readonly<Record<AgentConnectionDriveScopeChoice, LucideIcon>> = {
  AREAS: FolderTree,
  MY_DRIVE: UserRound,
  ALL_SHARED_DRIVES: HardDrive,
  WHOLE_ACCOUNT: Globe,
  LATER: CalendarClock,
};

export interface AgentConnectionDriveScopeDialogProps {
  /** The drive connection the dialog decides for, `null` = closed. */
  connection: AgentConnectionSummary | null;
  /** "Certain areas" was saved: the host opens the picker of "Drives and folders" of this connection. */
  onPickAreas: (connectionId: number) => void;
  onClose: () => void;
}

/**
 * "What may the agent see?" of one drive connection, right after it was connected and again from "Drives and
 * folders": certain areas (the default; picked next in the three sections of the picker), My Drive (a rule: the
 * account's whole own drive, new folders automatically; with a warning, and only while the connection is visible to its
 * owner alone unless the application allows it for the share, `myDriveRootShareableAgentSpaceIds`), all shared drives
 * (a rule: new ones automatically), everything (the account's own drive and all shared drives; only with a warning and
 * only while the connection is visible to its owner alone), or later; with the visibility and the level of Files in the
 * same form. A rule the server does not support for the connection (`supportedRootKinds`) is shown off as "comes
 * soon". Saving runs in this order: the visibility (`POST settings`), the level (`POST level`; a level the grant does
 * not cover goes through the provider's consent last, the browser leaves), the rule (`POST driveRoots` with
 * `rootKind`), then the picker opens for certain areas. Only whoever manages the connection changes anything (as in
 * the drawer); without write access the form is read only.
 */
export const AgentConnectionDriveScopeDialog = ({ connection, onPickAreas, onClose }: AgentConnectionDriveScopeDialogProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, viewer, sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const visibilityOptions = useAgentConnectionVisibilityOptions();
  const levelHelp = useAgentConnectionLevelHelp();
  const connect = useAgentConnect();
  const groupName = useId();
  const connectionId = connection?.connectionId;
  const isOpen = connection !== null;
  const rootsQuery = api.useAgentConnectionDriveRootsQuery({ connectionId: connectionId ?? 0 }, { skip: connectionId === undefined });
  const isGoogle = connection?.provider === "GOOGLE";
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId: connectionId ?? 0 }, { skip: connectionId === undefined });
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();
  const [saveLevel, levelState] = api.useSetAgentConnectionLevelMutation();
  const [addRoot, addState] = api.useAddAgentConnectionDriveRootMutation();
  const [removeRoot, removeState] = api.useRemoveAgentConnectionDriveRootMutation();
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);

  const roots = useMemo(() => wireElementsOf(rootsQuery.currentData?.driveRoots), [rootsQuery.currentData]);
  const supportedRuleKinds = useMemo(() => supportedAgentConnectionDriveRuleKindsOf(rootsQuery.currentData), [rootsQuery.currentData]);
  const savedVisibility = agentConnectionVisibilityOf(connection);
  const savedFilesLevel = agentConnectionFilesLevelOf(connection);
  const savedChoice = agentConnectionDriveScopeChoiceOf(roots);
  const [choice, setChoice] = useState<AgentConnectionDriveScopeChoice>("AREAS");
  const [visibility, setVisibility] = useState<AgentConnectionVisibility>(savedVisibility);
  const [filesLevel, setFilesLevel] = useState<AgentConnectionLevel>(savedFilesLevel);
  const isLoaded = rootsQuery.currentData !== undefined;

  // a connection opened, or its roots arrived: start from what is saved
  useEffect(() => {
    if (!isOpen) return;
    setVisibility(savedVisibility);
    setFilesLevel(savedFilesLevel);
    setSubmitError(null);
  }, [isOpen, savedVisibility, savedFilesLevel]);
  useEffect(() => {
    if (isOpen && isLoaded) setChoice(savedChoice);
  }, [isOpen, isLoaded, savedChoice]);

  const isAgentOwned = connection?.ownership === "AGENT_OWNED";
  const canManage = connection !== null && canManageAgentConnection(connection, viewer);
  // the application may let a share keep the whole My Drive (by default it never does)
  const isMyDriveShareable = isAgentConnectionMyDriveShareable({
    shareableAgentSpaceIds: myDriveRootShareableAgentSpaceIdsOf(rootsQuery.currentData),
    sharedAgentSpaceId,
    isAgentOwned,
    connectionAgentSpaceIds: rootsQuery.currentData?.connectionAgentSpaceIds,
  });
  const blockerOf = (option: AgentConnectionDriveScopeChoice): AgentConnectionDriveScopeBlocker | null =>
    agentConnectionDriveScopeBlockerOf(option, {
      supportedRuleKinds,
      visibility,
      isAgentOwned,
      isMyDriveShareable,
    });
  // the whole account (and My Drive, unless the application allows its share) keeps the connection its owner's: sharing
  // is off while it is chosen (an active one ends first otherwise)
  const hasWholeAccountRoot = findActiveAgentConnectionDriveRuleRoot(roots, "WHOLE_ACCOUNT") !== null;
  const hasMyDriveRoot = findActiveAgentConnectionDriveRuleRoot(roots, "MY_DRIVE") !== null;
  const keepsWholeAccount = choice === "WHOLE_ACCOUNT" || (choice === "LATER" && hasWholeAccountRoot);
  const keepsMyDrive = !isMyDriveShareable && (choice === "MY_DRIVE" || (choice === "LATER" && hasMyDriveRoot));
  const keepsOwnerAlone = keepsWholeAccount || keepsMyDrive;

  // a choice that became impossible (the visibility changed) falls back to certain areas
  useEffect(() => {
    const hasChosenRoot = choice === "WHOLE_ACCOUNT" ? hasWholeAccountRoot : choice === "MY_DRIVE" ? hasMyDriveRoot : true;
    if (
      (choice === "WHOLE_ACCOUNT" || choice === "MY_DRIVE") &&
      !hasChosenRoot &&
      agentConnectionDriveScopeBlockerOf(choice, {
        supportedRuleKinds,
        visibility,
        isAgentOwned,
        isMyDriveShareable,
      }) !== null
    )
      setChoice("AREAS");
  }, [choice, hasWholeAccountRoot, hasMyDriveRoot, supportedRuleKinds, visibility, isAgentOwned, isMyDriveShareable]);

  const grantedFilesLevel = useMemo(() => {
    const entry = detail?.grantedLevels?.find((granted) => granted.capability === "FILES");
    return entry?.level !== undefined && isAgentConnectionLevel(entry.level) ? entry.level : null;
  }, [detail]);
  // the highest Files level the application allows (`allowedLevels`): a level above it is not offered
  const allowedFilesLevel = useMemo(() => {
    const entry = wireElementsOf(detail?.allowedLevels).find((allowed) => allowed.capability === "FILES");
    return entry?.level !== undefined && isAgentConnectionLevel(entry.level) ? entry.level : null;
  }, [detail]);
  const needsConsent = isGoogle && detail !== undefined && filesLevel !== "OFF" && (grantedFilesLevel === null || agentConnectionLevelRank(filesLevel) > agentConnectionLevelRank(grantedFilesLevel));
  const plan = planAgentConnectionDriveScope({
    choice,
    visibility,
    savedVisibility,
    filesLevel,
    savedFilesLevel,
    roots,
  });
  const isPending = settingsState.isLoading || levelState.isLoading || addState.isLoading || removeState.isLoading || connect.isPending;
  const isDirty = plan.visibility !== null || plan.filesLevel !== null || plan.ruleKind !== null || plan.removeRuleKinds.length > 0;
  const itemRootCount = roots.filter((root) => !isAgentConnectionDriveRootEnded(root) && !isAgentConnectionDriveRuleRoot(root)).length;
  const agentName = texts.agentName;
  // a saved level outside the usual ones (a provider of its own) stays choosable, else the select would be empty
  const filesLevelOptions = AGENT_CONNECTION_DRIVE_FILES_LEVELS.includes(savedFilesLevel) ? AGENT_CONNECTION_DRIVE_FILES_LEVELS : [...AGENT_CONNECTION_DRIVE_FILES_LEVELS, savedFilesLevel];
  const levelLabel = (level: AgentConnectionLevel) =>
    t(AGENT_CONNECTION_LEVEL_LABEL[level], {
      context: AGENT_CONNECTION_LEVEL_CONTEXT,
    });

  const handleSubmit = async () => {
    if (connectionId === undefined || !writesAllowed || !canManage) return;
    setSubmitError(null);
    try {
      for (const ruleKind of plan.removeRuleKinds) {
        await removeRoot({ connectionId, rootKind: ruleKind }).unwrap();
      }
      if (plan.visibility !== null) {
        await saveSettings({
          connectionId,
          visibility: plan.visibility,
          targetAgentSpaceId: plan.visibility === "AGENT_SPACE" ? sharedAgentSpaceId : null,
          // the drive dialog shares the files of the connection, nothing else
          sharedCapabilities: plan.visibility === "AGENT_SPACE" ? ["FILES"] : null,
        }).unwrap();
      }
      let consentLevel: AgentConnectionLevel | null = plan.filesLevel !== null && needsConsent ? plan.filesLevel : null;
      if (plan.filesLevel !== null && consentLevel === null) {
        try {
          await saveLevel({
            connectionId,
            capability: "FILES",
            level: plan.filesLevel,
          }).unwrap();
        } catch (error) {
          if (!isGoogle || !isAgentConnectionConsentRequiredMessage(toFormSubmitError(error, "").message)) throw error;
          consentLevel = plan.filesLevel;
        }
      }
      if (plan.ruleKind !== null) {
        await addRoot({
          connectionId,
          rootKind: plan.ruleKind,
          releaseWay: isAgentOwned ? "OWN_IDENTITY" : "PERSON_ROOT",
        }).unwrap();
      }
      if (consentLevel !== null) {
        // the browser leaves for the provider: the picker is opened from "Drives and folders" after the return
        await connect.extend("GOOGLE", connectionId, [{ capability: "FILES", level: consentLevel }]);
        return;
      }
      if (isDirty)
        notify.success(
          t("Saved: %agentName% sees what you chose", {
            replacements: { agentName },
          }),
        );
      onClose();
      if (plan.pickAreas) onPickAreas(connectionId);
    } catch (error) {
      const failure = toFormSubmitError(error, t("The choice could not be saved"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  const submitLabel =
    needsConsent && plan.filesLevel !== null
      ? t("Save and ask Google")
      : plan.pickAreas
        ? t("Continue to the folders", {
            context: "agent-connection-drive-scope",
          })
        : isDirty
          ? t("Save")
          : t("Done", { context: "agent-connection-drive-scope" });

  const choiceTexts: Readonly<Record<AgentConnectionDriveScopeChoice, { title: string; description: string }>> = {
    AREAS: {
      title: t("Certain areas", { context: "agent-connection-drive-scope" }),
      description: t("You pick folders and shared drives next. Only these, nothing else.", { context: "agent-connection-drive-scope" }),
    },
    MY_DRIVE: {
      title: t("My Drive", { context: "agent-connection-drive-scope" }),
      description: t("All of My Drive of this account, new folders automatically. Shared drives and what was shared with you stay out.", { context: "agent-connection-drive-scope" }),
    },
    ALL_SHARED_DRIVES: {
      title: t("All shared drives", {
        context: "agent-connection-drive-scope",
      }),
      description: t("Every shared drive of this account, new ones automatically. My Drive and what was shared with you stay out.", { context: "agent-connection-drive-scope" }),
    },
    WHOLE_ACCOUNT: {
      title: t("Everything", { context: "agent-connection-drive-scope" }),
      description: t("My Drive and every shared drive of this account, new ones automatically.", { context: "agent-connection-drive-scope" }),
    },
    LATER: {
      title: t("Later", { context: "agent-connection-drive-scope" }),
      description:
        itemRootCount > 0 || savedChoice !== "AREAS"
          ? t("Nothing changes now. You decide in “Drives and folders” whenever you like.", { context: "agent-connection-drive-scope" })
          : t("%agentName% sees no file of this drive until you add folders in “Drives and folders”.", {
              context: "agent-connection-drive-scope",
              replacements: { agentName },
            }),
    },
  };

  const blockerText = (blocker: AgentConnectionDriveScopeBlocker): string =>
    blocker === "comingSoon"
      ? t("Comes soon for this connection.", {
          context: "agent-connection-drive-scope",
        })
      : isAgentOwned
        ? t("Never for a connection of %agentName% itself.", {
            context: "agent-connection-drive-scope",
            replacements: { agentName },
          })
        : t("Only while the connection is visible to you alone (“%label%”).", {
            context: "agent-connection-drive-scope",
            replacements: { label: visibilityOptions[0]?.label ?? "" },
          });

  const factOf = (option: AgentConnectionDriveScopeChoice): string | null => {
    if (option === "AREAS")
      return itemRootCount > 0
        ? t("{count, plural, one {Now: # folder or shared drive} other {Now: # folders and shared drives}}", { context: "agent-connection-drive-scope", count: itemRootCount })
        : null;
    if (option !== "ALL_SHARED_DRIVES" && option !== "WHOLE_ACCOUNT" && option !== "MY_DRIVE") return null;
    const activeRule = findActiveAgentConnectionDriveRuleRoot(roots, option);
    if (activeRule === null) return null;
    // My Drive covers no shared drive: no count
    if (option === "MY_DRIVE") return t("Active", { context: "agent-connection-drive-scope" });
    const count = agentConnectionDriveRuleResolutionOf(rootsQuery.currentData, activeRule)?.resolvedDriveCount;
    return count == null
      ? t("Active", { context: "agent-connection-drive-scope" })
      : t("{count, plural, one {Active · now # shared drive} other {Active · now # shared drives}}", { context: "agent-connection-drive-scope", count });
  };

  return (
    <FormDialog
      open={isOpen}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      title={t("What may %agentName% see?", { replacements: { agentName } })}
      description={[agentConnectionNameOf(connection), connection?.externalAddress].filter(Boolean).join(" · ")}
      submitLabel={submitLabel}
      pendingLabel={t("Saving…")}
      isPending={isPending}
      isDirty={isDirty}
      submitDisabled={!writesAllowed || !canManage || !isLoaded}
      className="sm:max-w-xl"
      data-testid="agent-connection-drive-scope-dialog"
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
    >
      <div className="space-y-5">
        <FormErrors error={submitError} />
        {!canManage && <p className="text-sm text-muted-foreground">{t("Only whoever manages this connection decides what %agentName% sees.", { replacements: { agentName } })}</p>}
        {rootsQuery.isError ? (
          <StatusCallout size="compact" tone="destructive" title={t("The folders could not be loaded")} description={toFormSubmitError(rootsQuery.error, "").message} />
        ) : !isLoaded ? (
          <div className="space-y-2">
            <Skeleton className="h-16 w-full" />
            <Skeleton className="h-16 w-full" />
            <Skeleton className="h-16 w-full" />
          </div>
        ) : (
          <div
            role="radiogroup"
            aria-label={t("What may %agentName% see?", {
              replacements: { agentName },
            })}
            className="space-y-2"
            data-testid="agent-connection-drive-scope-choices"
          >
            {AGENT_CONNECTION_DRIVE_SCOPE_CHOICES.map((option) => {
              const blocker = option === savedChoice && option !== "AREAS" ? null : blockerOf(option);
              const isChosen = choice === option;
              const isDisabled = blocker !== null || !canManage || !writesAllowed;
              const ChoiceIcon = CHOICE_ICON[option];
              const fact = factOf(option);
              return (
                <label
                  key={option}
                  className={cn(
                    "flex cursor-pointer gap-3 rounded-xl border p-3 transition-colors",
                    isChosen ? "border-brand-emphasis bg-brand-light/40" : "bg-card hover:bg-muted/40",
                    isDisabled && !isChosen && "cursor-not-allowed opacity-60 hover:bg-card",
                  )}
                  data-scope-choice={option}
                  data-blocker={blocker ?? undefined}
                >
                  <input
                    type="radio"
                    name={groupName}
                    value={option}
                    checked={isChosen}
                    disabled={isDisabled}
                    onChange={() => setChoice(option)}
                    className="mt-1 size-4 shrink-0 accent-brand-emphasis"
                  />
                  <ChoiceIcon aria-hidden className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                  <span className="min-w-0 flex-1 space-y-1">
                    <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <span className="text-sm font-semibold">{choiceTexts[option].title}</span>
                      {option === "AREAS" && (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                          {t("Recommended", {
                            context: "agent-connection-drive-scope",
                          })}
                        </span>
                      )}
                      {blocker === "comingSoon" && (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                          {t("comes soon", {
                            context: "agent-connection-drive-search",
                          })}
                        </span>
                      )}
                    </span>
                    <span className="block text-sm text-muted-foreground">{choiceTexts[option].description}</span>
                    {option === "AREAS" && (
                      <span className="flex flex-wrap gap-1.5 pt-1" data-testid="agent-connection-drive-scope-sections">
                        {AGENT_CONNECTION_DRIVE_ITEMS_SECTIONS.map((section) => (
                          <span key={section} className="rounded-md border bg-background px-2 py-0.5 text-xs font-medium">
                            {t(AGENT_CONNECTION_DRIVE_ITEMS_SECTION_LABEL[section], { context: AGENT_CONNECTION_DRIVE_CONTEXT })}
                          </span>
                        ))}
                      </span>
                    )}
                    {fact !== null && <span className="block text-xs font-medium text-foreground">{fact}</span>}
                    {blocker !== null && blocker !== "comingSoon" && <span className="block text-xs text-muted-foreground">{blockerText(blocker)}</span>}
                    {blocker === "comingSoon" && <span className="block text-xs text-muted-foreground">{blockerText(blocker)}</span>}
                  </span>
                </label>
              );
            })}
          </div>
        )}
        {choice === "MY_DRIVE" && (
          <StatusCallout
            size="compact"
            tone="warning"
            icon={ShieldAlert}
            title={t("%agentName% may then open every file of My Drive", {
              context: "agent-connection-drive-scope",
              replacements: { agentName },
            })}
            description={
              isMyDriveShareable
                ? t("Private documents too, also for everyone the connection is shared with.", { context: "agent-connection-drive-scope" })
                : t("Private documents too. It stays visible to you alone: sharing the connection is off while “My Drive” is chosen.", { context: "agent-connection-drive-scope" })
            }
          />
        )}
        {choice === "WHOLE_ACCOUNT" && (
          <StatusCallout
            size="compact"
            tone="warning"
            icon={ShieldAlert}
            title={t("%agentName% may then open every file of this account", {
              context: "agent-connection-drive-scope",
              replacements: { agentName },
            })}
            description={t("Private documents too. It stays visible to you alone: sharing the connection is off while “Everything” is chosen.", { context: "agent-connection-drive-scope" })}
          />
        )}
        <div className="grid gap-4 border-t pt-4 sm:grid-cols-2">
          <FormFieldFrame
            label={t("Visible to", { context: "agent-connection" })}
            description={
              keepsWholeAccount
                ? t("“Everything” keeps the connection yours alone.", {
                    context: "agent-connection-drive-scope",
                  })
                : keepsMyDrive
                  ? t("“My Drive” keeps the connection yours alone.", {
                      context: "agent-connection-drive-scope",
                    })
                  : `${texts.sharedVisibilityHelp} ${t("Shared from here: the files only, for reading; mail, calendar and contacts stay with you.", { context: "agent-connection-drive-scope" })}`
            }
          >
            {() => (
              <SegmentedControl
                aria-label={t("Visible to", { context: "agent-connection" })}
                value={visibility}
                onValueChange={setVisibility}
                options={visibilityOptions.map((option) => {
                  const isOff =
                    !canManage || !writesAllowed || (option.value === "OWNER_ONLY" && isAgentOwned) || (option.value === "AGENT_SPACE" && (sharedAgentSpaceId === null || keepsOwnerAlone));
                  return isOff ? { ...option, disabled: true } : option;
                })}
                height={36}
                fullWidth
              />
            )}
          </FormFieldFrame>
          <FormFieldFrame
            label={t("Level of Files", {
              context: "agent-connection-drive-scope",
            })}
            description={levelHelp(filesLevel)}
          >
            {(control) => (
              <Select
                value={filesLevel}
                disabled={!canManage || !writesAllowed}
                onValueChange={(value) => {
                  if (isAgentConnectionLevel(value)) setFilesLevel(value);
                }}
              >
                <SelectTrigger {...control} className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {filesLevelOptions.map((level) => (
                    <SelectItem key={level} value={level} disabled={allowedFilesLevel !== null && agentConnectionLevelRank(level) > agentConnectionLevelRank(allowedFilesLevel)}>
                      {levelLabel(level)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          </FormFieldFrame>
        </div>
        {plan.removeRuleKinds.length > 0 && (
          <p className="text-xs text-muted-foreground" data-testid="agent-connection-drive-scope-ends">
            {t("Saving ends: %names%", {
              context: "agent-connection-drive-scope",
              replacements: {
                names: plan.removeRuleKinds
                  .map((kind) =>
                    t(AGENT_CONNECTION_DRIVE_RULE_LABEL[kind], {
                      context: AGENT_CONNECTION_DRIVE_CONTEXT,
                    }),
                  )
                  .join(", "),
              },
            })}
          </p>
        )}
        {needsConsent && plan.filesLevel !== null && (
          <p className="flex items-center gap-1.5 text-xs font-medium text-warning">
            <ShieldAlert aria-hidden className="size-3.5 shrink-0" />
            {t("Needs your consent at Google")}
          </p>
        )}
        {plan.pickAreas === false && choice === "AREAS" && filesLevel === "OFF" && (
          <p className="text-xs text-muted-foreground">
            {t("With Files off %agentName% sees no file, whatever is chosen above.", {
              context: "agent-connection-drive-scope",
              replacements: { agentName },
            })}
          </p>
        )}
      </div>
    </FormDialog>
  );
};
