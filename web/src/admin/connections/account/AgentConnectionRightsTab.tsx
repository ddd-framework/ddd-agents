import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, Popover, PopoverContent, PopoverTrigger, SegmentedControl, Switch, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Folder, Hand, Lock, Pause, Play, RefreshCw, Star, Unplug, User, Users } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useRef, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { agentConnectionChannelsOverviewOf, isAgentConnectionSlackBot } from "../agent-connection-slack";
import { NO_SLACK_WORKSPACE_QUERY } from "../AgentConnectionSlackChannelsTab";
import { agentConnectionLevelRank, agentConnectionNameOf } from "../agent-connection-values";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionLevel, AgentConnectionPermissionCell, AgentConnectionSlackChannelsResponse, AgentConnectionPermissionPlace, AgentConnectionPermissionRow, AgentConnectionPlaceLevel } from "../agent-connections-types";
import { CapabilityIcon } from "../connection-logos";
import { AgentConnectionRelativeTime } from "../connection-parts";
import { useAgentConnect } from "../use-agent-connect";
import {
  AGENT_CONNECTION_FOLLOWS_CONNECTION,
  AGENT_CONNECTION_OWNER_PLACE_KEY,
  agentConnectionCellOf,
  agentConnectionPermissionLevelOf,
  agentConnectionPlacesOf,
  agentSpaceIdOfAgentConnectionPlaceKey,
} from "../permissions/agent-connection-permissions-values";
import { AgentConnectionOwnerRequestRulesDialog } from "../permissions/AgentConnectionOwnerRequest";
import { AgentConnectionPurposeDialog } from "../permissions/AgentConnectionPurposeDialog";
import { AgentConnectionReadBoundaryEditor } from "../permissions/AgentConnectionReadBoundaryEditor";
import { PermissionLevelChip, usePermissionWords } from "../permissions/permission-parts";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { useAgentConnectionAccount } from "./account-context";
import { agentConnectionLevelSentenceKeyOf } from "./agent-connection-account-texts";
import { type AgentConnectionAccountNotice, agentConnectionOnlyAccountCapabilitiesOf, agentConnectionStepsOf, sortAgentConnectionCapabilities } from "./agent-connection-account-values";
import { AgentConnectionStepPicker } from "./AgentConnectionStepPicker";
import { AgentConnectionPurposeSetup } from "./AgentConnectionPurposeSetup";
import { AgentConnectionWhyNotice } from "./AgentConnectionWhyNotice";


/** A white card with a numbered question as its heading. */
const QuestionCard = ({ number, title, aside, children, testId }: { number: number; title: string; aside?: ReactNode; children?: ReactNode; testId: string }) => (
  <section className="rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid={testId}>
    <div className="flex flex-wrap items-center gap-3">
      <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-foreground text-xs font-extrabold text-background">{number}</span>
      <h2 className="min-w-0 flex-1 text-base font-bold sm:text-lg">{title}</h2>
      {aside}
    </div>
    {children !== undefined && children !== null && <div className="mt-3 divide-y border-t">{children}</div>}
  </section>
);

/** A change the person must confirm first: a lowering names what lapses before it applies. */
interface PendingLowering {
  placeKey: string;
  capability: string;
  level: AgentConnectionPlaceLevel;
}

/** "Kalender im Admin-Team auf „Lesen“ senken?" with what ends (open requests, schedules), then Senken / Abbrechen. */
const LoweringConfirm = ({ pending, placeLabel, onDone }: { pending: PendingLowering; placeLabel: string; onDone: () => void }) => {
  const { t } = useTranslate();
  const { capabilityLabel, levelLabel } = usePermissionWords();
  const { connection } = useAgentConnectionAccount();
  const permissionsApi = usePermissionsApi();
  const preview = permissionsApi.usePlaceLevelPreviewQuery({ connectionId: connection.connectionId, placeKey: pending.placeKey, capability: pending.capability, level: pending.level });
  const [setPlaceLevel, state] = permissionsApi.useSetPlaceLevelMutation();
  const lapsing = wireElementsOf(preview.data?.preview?.lapsingApprovals);
  const schedules = wireElementsOf(preview.data?.preview?.stoppingSchedules);
  const levelName = pending.level === "OFF" ? t("Off", { context: "agent-connection-level" }) : levelLabel(pending.level, pending.capability);
  const parts: string[] = [];
  if (lapsing.length > 0) parts.push(t("%count% open request(s) (%names%)", { context: "agent-connection-account", replacements: { count: lapsing.length, names: lapsing.map((request) => request.summary ?? "").filter((summary) => summary !== "").join(", ") } }));
  if (schedules.length > 0) parts.push(t("%count% schedule(s) (%names%)", { context: "agent-connection-account", replacements: { count: schedules.length, names: schedules.join(", ") } }));
  const apply = async () => {
    try {
      await setPlaceLevel({ connectionId: connection.connectionId, placeKey: pending.placeKey, capability: pending.capability, level: pending.level }).unwrap();
      notify.success(t("Saved", { context: "agent-connection-account" }));
      onDone();
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The step could not be saved", { context: "agent-connection-account" })));
    }
  };
  return (
    <div className="my-2 rounded-xl bg-warning-soft p-3 text-sm sm:p-4" data-testid="agent-connection-lowering">
      <p className="font-semibold">
        {t("Lower %capability% in %place% to “%level%”?", { context: "agent-connection-account", replacements: { capability: capabilityLabel(pending.capability), place: placeLabel, level: levelName } })}
      </p>
      <p className="mt-1 text-muted-foreground">
        {preview.isLoading
          ? t("Checking what ends …", { context: "agent-connection-account" })
          : parts.length > 0
            ? t("This ends at once: %what%.", { context: "agent-connection-account", replacements: { what: parts.join(t(" and ", { context: "agent-connection-account" })) } })
            : t("Nothing open ends with it. It applies at once.", { context: "agent-connection-account" })}
      </p>
      <div className="mt-2 flex gap-2">
        <Button type="button" size="sm" onClick={() => void apply()} disabled={state.isLoading || preview.isLoading}>
          {t("Lower", { context: "agent-connection-account" })}
        </Button>
        <Button type="button" size="sm" variant="outline" onClick={onDone}>
          {t("Cancel")}
        </Button>
      </div>
    </div>
  );
};

/** "Liest alles · eingrenzen": what the agent reads of a capability in one place, with the editor in a popover. */
const ReadingLine = ({ cell, capability, placeKey }: { cell: AgentConnectionPermissionCell | null; capability: string; placeKey: string }) => {
  const { t } = useTranslate();
  const { connection, mayChange } = useAgentConnectionAccount();
  const readBoundary = cell?.readBoundary ?? null;
  if (readBoundary === null || capability === "FILES") return null;
  const values = wireElementsOf(readBoundary.values);
  const text =
    readBoundary.isAll !== false && values.length === 0
      ? t("Reads everything", { context: "agent-connection-account" })
      : t("Reads only %values%", { context: "agent-connection-account", replacements: { values: values.map((value) => `„${value.label ?? value.value ?? ""}“`).join(", ") } });
  return (
    <span className="text-xs text-muted-foreground">
      {text}
      {mayChange && readBoundary.mayChange !== false && (
        <>
          {" · "}
          <Popover>
            <PopoverTrigger asChild>
              <button type="button" className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
                {readBoundary.isAll !== false ? t("narrow", { context: "agent-connection-account" }) : t("change", { context: "agent-connection-account" })}
              </button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-[min(26rem,calc(100vw-2rem))] p-2">
              <AgentConnectionReadBoundaryEditor connectionId={connection.connectionId} capability={capability} placeKey={placeKey} readBoundary={readBoundary} />
            </PopoverContent>
          </Popover>
        </>
      )}
    </span>
  );
};

/** The rows of the account's capabilities (no folder sub-rows). */
const capabilityRowsOf = (rows: readonly AgentConnectionPermissionRow[]): AgentConnectionPermissionRow[] => sortAgentConnectionCapabilities(rows.filter((row) => row.driveRootId == null && row.capability != null));

export interface AgentConnectionRightsTabProps {
  /** The notice of a refusal link (`?refusal=`, `capability`, `place`). */
  notice: AgentConnectionAccountNotice | null;
  onNoticeClose: () => void;
  /** Start the reconnect once (`?reconnect=1`). */
  reconnectRequested?: boolean;
  onReconnectHandled?: () => void;
}

/**
 * The sentence of a team row about the standard: the capabilities this account is the standard for in the team, else
 * the ones it is the only account for (the agent takes it first there too, "only account"), else that the agent takes
 * it only when someone names it. Reads the team's choice table (`GET connections/choice?agentSpaceId=`).
 */
const TeamMainSentence = ({ connectionId, agentSpaceId, teamLabel, mainCapabilities, standardHref }: { connectionId: number; agentSpaceId: number | null; teamLabel: string; mainCapabilities: string[]; standardHref: string | null }) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const { agentName, capabilityLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const choiceQuery = permissionsApi.useChoiceQuery({ agentSpaceId: agentSpaceId ?? undefined }, { skip: agentSpaceId === null || mainCapabilities.length > 0 });
  const onlyCapabilities = mainCapabilities.length > 0 ? [] : agentConnectionOnlyAccountCapabilitiesOf(wireElementsOf(choiceQuery.data?.choice?.rows), connectionId).map((capability) => capabilityLabel(capability));
  const capabilities = mainCapabilities.length > 0 ? mainCapabilities : onlyCapabilities;
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" data-testid="agent-connection-main-sentence">
      <Star aria-hidden className="size-4 shrink-0 text-muted-foreground" />
      <span className="grid min-w-0 flex-[1_1_14rem] gap-0.5">
        <span className="text-sm font-semibold">
          {capabilities.length > 0
            ? t("%agentName% takes this account first in %team% for %capabilities%.", { context: "agent-connection-account", replacements: { agentName, team: teamLabel, capabilities: capabilities.join(", ") } })
            : t("%agentName% takes this account in %team% only when someone names it, or when it is the only one that can.", { context: "agent-connection-account", replacements: { agentName, team: teamLabel } })}
        </span>
        {onlyCapabilities.length > 0 && <span className="text-xs text-muted-foreground">{t("It is the only account that can do this there.", { context: "agent-connection-account" })}</span>}
      </span>
      {onlyCapabilities.length > 0 ? (
        <span className="inline-flex h-6 items-center rounded-full bg-muted px-2.5 text-xs font-medium text-muted-foreground" data-testid="agent-connection-only-account">
          {t("only account", { context: "agent-connection-account" })}
        </span>
      ) : (
        standardHref !== null && (
          <Link href={standardHref} className="text-sm font-semibold text-brand-emphasis underline-offset-2 hover:underline">
            {t("Standard accounts", { context: "agent-connection-account" })}
          </Link>
        )
      )}
    </div>
  );
};

/**
 * The tab "Rechte": three questions — whose account it is, what the agent may do with it (one step per
 * capability), for whom it works with it (the owner's own conversations, one row per team with a switch, the approver,
 * the standard account in words, the owner's explicit request) — and the box "Verbindung" with pause, reconnect and
 * disconnect. A refusal link shows the notice "Why may the agent not do this here?" on top.
 */
export const AgentConnectionRightsTab = ({ notice, onNoticeClose, reconnectRequested = false, onReconnectHandled }: AgentConnectionRightsTabProps) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const confirm = useConfirm();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const { connection, detail, profile, mayChange, hrefs, tabs, hasStandardTab } = useAgentConnectionAccount();
  const { agentName, levelLabel, capabilityLabel, purposeLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const [setPlaceLevel, placeLevelState] = permissionsApi.useSetPlaceLevelMutation();
  const [setApprover, approverState] = permissionsApi.useSetApproverMutation();
  const [setOwnerRequest, ownerRequestState] = permissionsApi.useSetOwnerRequestMutation();
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();
  const [disconnect, disconnectState] = api.useDisconnectAgentConnectionMutation();
  const connect = useAgentConnect();
  const [isPurposeOpen, setPurposeOpen] = useState(false);
  const [isRulesOpen, setRulesOpen] = useState(false);
  const [pending, setPending] = useState<PendingLowering | null>(null);
  const [limitedPlaces, setLimitedPlaces] = useState<string[]>([]);
  const [focus, setFocus] = useState<{ capability: string; placeKey: string; level: string | null } | null>(
    notice?.opensPicker === true && notice.capability !== null ? { capability: notice.capability, placeKey: notice.placeKey ?? AGENT_CONNECTION_OWNER_PLACE_KEY, level: notice.neededLevel } : null,
  );
  const canWrite = mayChange && writesAllowed;
  const connectionId = connection.connectionId;
  const name = agentConnectionNameOf(connection);
  const places = agentConnectionPlacesOf(profile);
  const ownerPlace = places.find((place) => place.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY && place.mode !== "NOT_APPLICABLE") ?? null;
  const teamPlaces = places.filter((place) => place.kind === "AGENT_SPACE");
  const rows = capabilityRowsOf(wireElementsOf(profile?.rows));
  const isAgentAccount = profile?.purpose === "AGENT" || connection.ownership === "AGENT_OWNED";
  // the Slack bot: set up by superadmins only; its box names the workspace and the bot's name there
  const isSlackBot = isAgentConnectionSlackBot(connection);
  const slackChannelsQuery = (api.useAgentConnectionSlackChannelsQuery ?? NO_SLACK_WORKSPACE_QUERY<AgentConnectionSlackChannelsResponse>)({ connectionId, refresh: undefined }, { skip: !isSlackBot });
  const slackBotName = slackChannelsQuery.currentData?.botName ?? null;
  const slackWorkspace = (connection.externalAddress ?? "").replace(/\s*\(.*\)\s*$/, "") || agentConnectionNameOf(connection);
  const isPersonal = profile?.purpose === "PERSONAL";
  const hasPurpose = profile?.purpose != null;
  const grantedByCapability = useMemo(() => new Map((detail?.grantedLevels ?? []).map((entry) => [entry.capability, entry.level])), [detail?.grantedLevels]);
  const hasFiles = tabs.includes("folders");
  const rootsQuery = api.useAgentConnectionDriveRootsQuery({ connectionId, includeRevoked: false }, { skip: !hasFiles });
  const activeRoots = wireElementsOf(rootsQuery.data?.driveRoots).filter((root) => root.status === "ACTIVE");
  // the Slack bot's chat row names its channels, from the list the page loads anyway
  const listQuery = api.useAgentConnectionsQuery();
  const channelCount = tabs.includes("channels") ? (agentConnectionChannelsOverviewOf(listQuery.data, connectionId)?.releasedChannelCount ?? null) : null;

  // `?reconnect=1`: the provider's consent once
  const startedReconnect = useRef(false);
  useEffect(() => {
    if (!reconnectRequested || startedReconnect.current) return;
    startedReconnect.current = true;
    onReconnectHandled?.();
    void reconnect();
    // reconnect reads the connection, which is stable here
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [reconnectRequested]);

  const saveLevel = async (placeKey: string, capability: string, level: AgentConnectionPlaceLevel) => {
    try {
      await setPlaceLevel({ connectionId, placeKey, capability, level }).unwrap();
      notify.success(t("Saved", { context: "agent-connection-account" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The step could not be saved", { context: "agent-connection-account" })));
    }
  };

  /** A raise applies at once, a lowering names what ends first. */
  const chooseLevel = (placeKey: string, capability: string, current: string, next: string) => {
    setFocus(null);
    const nextRank = next === AGENT_CONNECTION_FOLLOWS_CONNECTION ? Number.POSITIVE_INFINITY : agentConnectionLevelRank(agentConnectionPermissionLevelOf(next));
    const currentRank = current === AGENT_CONNECTION_FOLLOWS_CONNECTION ? Number.POSITIVE_INFINITY : agentConnectionLevelRank(agentConnectionPermissionLevelOf(current));
    if (nextRank < currentRank) setPending({ placeKey, capability, level: next as AgentConnectionPlaceLevel });
    else void saveLevel(placeKey, capability, next as AgentConnectionPlaceLevel);
  };

  const reconnect = async () => {
    try {
      await connect.start({
        provider: connection.provider ?? "GOOGLE",
        displayName: connection.name ?? "",
        capabilities: rows.map((row) => row.capability as never),
        visibility: "OWNER_ONLY",
        reconnectOf: connectionId,
      });
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The account could not be connected again", { context: "agent-connection-account" })));
    }
  };

  const consent = async (capability: string, level: string) => {
    try {
      await connect.extend(connection.provider ?? "GOOGLE", connectionId, [{ capability: capability as never, level: level as never }]);
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The consent could not be started", { context: "agent-connection-account" })));
    }
  };

  const togglePause = async () => {
    const isPaused = connection.status === "PAUSED";
    try {
      await saveSettings({ connectionId, paused: !isPaused }).unwrap();
      notify.success(isPaused ? t("%name% works again", { replacements: { name } }) : t("%name% is paused", { replacements: { name } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The connection could not be changed")));
    }
  };

  const handleDisconnect = async () => {
    const confirmed = await confirm({
      title: t("Disconnect %name%?", { replacements: { name } }),
      description: t("%agentName% loses access at once. The access is revoked at the provider and the stored keys are deleted. The history stays.", { context: "agent-connection-account", replacements: { agentName } }),
      confirmLabel: t("Disconnect", { context: "agent-connection" }),
      confirmVariant: "destructive",
    });
    if (!confirmed) return;
    try {
      await disconnect({ connectionId }).unwrap();
      notify.success(t("Connection disconnected"));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The connection could not be disconnected")));
    }
  };

  /** Switch a team on (every capability follows the account) or off (every capability out of the share). */
  const setTeamShared = async (place: AgentConnectionPermissionPlace, isShared: boolean) => {
    if (!isShared) {
      const confirmed = await confirm({
        title: t("Stop sharing with %team%?", { context: "agent-connection-account", replacements: { team: place.label ?? "" } }),
        description: t("%agentName% no longer uses the account there. Open requests there lapse.", { context: "agent-connection-account", replacements: { agentName } }),
        confirmLabel: t("Stop sharing", { context: "agent-connection-account" }),
        confirmVariant: "destructive",
      });
      if (!confirmed) return;
    }
    try {
      for (const row of rows) {
        const cell = agentConnectionCellOf(row, place.placeKey ?? "");
        const isIn = cell?.effectiveLevel != null && cell.limitKind !== "NOT_RELEASED" && cell.effectiveLevel !== "OFF";
        if (isShared && cell?.isFollowing !== true) await setPlaceLevel({ connectionId, placeKey: place.placeKey ?? "", capability: row.capability ?? "", level: AGENT_CONNECTION_FOLLOWS_CONNECTION }).unwrap();
        if (!isShared && (isIn || cell?.isFollowing === true)) await setPlaceLevel({ connectionId, placeKey: place.placeKey ?? "", capability: row.capability ?? "", level: "OFF" }).unwrap();
      }
      notify.success(isShared ? t("Shared with %team%", { context: "agent-connection-account", replacements: { team: place.label ?? "" } }) : t("No longer shared with %team%", { context: "agent-connection-account", replacements: { team: place.label ?? "" } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The sharing could not be saved", { context: "agent-connection-account" })));
    }
  };

  const ownerLevelOf = (row: AgentConnectionPermissionRow): AgentConnectionLevel => agentConnectionPermissionLevelOf(row.connectionLevel ?? row.ownLevel);
  const highestOf = (row: AgentConnectionPermissionRow): AgentConnectionLevel | null => {
    const allowed = wireElementsOf(row.allowedLevels).map(agentConnectionPermissionLevelOf);
    return allowed.length === 0 ? null : allowed.reduce((highest, level) => (agentConnectionLevelRank(level) > agentConnectionLevelRank(highest) ? level : highest), "OFF" as AgentConnectionLevel);
  };
  const capLabelOf = (level: AgentConnectionLevel | null, capability: string) =>
    level === null ? null : t("Limited by the application: at most “%level%”.", { context: "agent-connection-account", replacements: { level: levelLabel(level, capability) } });

  // ---- question 1
  const whoseLabel = isAgentAccount
    ? t("%agentName%'s", { context: "agent-connection-account", replacements: { agentName } })
    : profile?.purpose === "TEAM"
      ? t("A team's", { context: "agent-connection-account" })
      : profile?.isViewerOwner === false
        ? (profile.ownerLabel ?? t("A colleague's", { context: "agent-connection-account" }))
        : t("Yours", { context: "agent-connection-account" });
  const question1 = (
    <QuestionCard
      number={1}
      title={t("Whose account is this?", { context: "agent-connection-account" })}
      testId="agent-connection-question-whose"
      aside={
        <span className="flex flex-wrap items-center justify-end gap-2">
          {isSlackBot && (
            <span className="inline-flex h-7 items-center gap-1 rounded-full bg-muted px-2.5 text-xs font-medium text-muted-foreground" data-testid="agent-connection-superadmins-only">
              <Lock aria-hidden className="size-3" />
              {t("only superadmins", { context: "agent-connection-account" })}
            </span>
          )}
          {hasPurpose && (
            <span className="inline-flex h-8 items-center gap-1.5 rounded-full bg-muted px-3 text-sm font-semibold">
              {isAgentAccount ? <Users aria-hidden className="size-3.5" /> : <User aria-hidden className="size-3.5" />}
              {profile?.isPurposeConfirmed === false ? purposeLabel(profile.purpose) : whoseLabel}
            </span>
          )}
          {canWrite && profile !== null && hasPurpose && (
            <Button type="button" variant="link" size="sm" className="h-auto p-0 font-semibold text-brand-emphasis" onClick={() => setPurposeOpen(true)}>
              {t("Change", { context: "agent-connection-account" })}
            </Button>
          )}
        </span>
      }
    >
      {hasPurpose ? null : <AgentConnectionPurposeSetup />}
    </QuestionCard>
  );

  // ---- question 2
  const question2Rows = rows.map((row) => {
    const capability = row.capability ?? "";
    const level = ownerLevelOf(row);
    const ownerCell = agentConnectionCellOf(row, AGENT_CONNECTION_OWNER_PLACE_KEY);
    const highest = highestOf(row);
    const granted = grantedByCapability.get(capability);
    const isFocused = focus !== null && focus.capability === capability && focus.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY;
    const isPending = pending !== null && pending.capability === capability && pending.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY;
    return (
      <div key={capability} className="py-3" data-testid="agent-connection-capability-row" data-capability={capability}>
        <div className="flex flex-wrap items-start gap-x-4 gap-y-2">
          <span className="flex w-28 shrink-0 items-center gap-2 pt-0.5 text-sm font-semibold">
            <CapabilityIcon provider={connection.provider} capability={capability as never} className="size-4" />
            {capabilityLabel(capability)}
          </span>
          <span className="grid min-w-0 flex-[1_1_16rem] gap-0.5">
            <span className="text-sm">{t(agentConnectionLevelSentenceKeyOf(capability, level), { context: "agent-connection-account", replacements: { agentName } })}</span>
            {capability === "FILES" && hasFiles ? (
              <span className="text-xs text-muted-foreground">
                {activeRoots.length === 1 ? t("In 1 folder", { context: "agent-connection-account" }) : t("In %count% folders", { context: "agent-connection-account", replacements: { count: activeRoots.length } })}
                {" · "}
                <Link href={hrefs.account(connectionId, "folders")} className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
                  {t("View folders", { context: "agent-connection-account" })}
                </Link>
              </span>
            ) : capability === "CHAT" && channelCount !== null ? (
              <span className="text-xs text-muted-foreground">
                {t("In %count% channels", { context: "agent-connection-account", replacements: { count: channelCount } })}
                {" · "}
                <Link href={hrefs.account(connectionId, "channels")} className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
                  {t("View channels", { context: "agent-connection-account" })}
                </Link>
              </span>
            ) : (
              <ReadingLine cell={ownerCell} capability={capability} placeKey={AGENT_CONNECTION_OWNER_PLACE_KEY} />
            )}
          </span>
          <AgentConnectionStepPicker
            capability={capability}
            value={level}
            steps={agentConnectionStepsOf(row, capability)}
            highestSelectable={highest}
            lockReason={capLabelOf(highest, capability)}
            highestConsented={granted !== undefined ? agentConnectionPermissionLevelOf(granted) : null}
            onConsent={() => void consent(capability, focus?.level ?? "SEND_BY_RULE")}
            consentLabel={t("Agree at %provider%", { context: "agent-connection-account", replacements: { provider: connection.provider === "GOOGLE" ? "Google" : (connection.provider ?? "") } })}
            onChoose={(next) => chooseLevel(AGENT_CONNECTION_OWNER_PLACE_KEY, capability, level, next)}
            disabled={!canWrite || placeLevelState.isLoading}
            defaultOpen={isFocused}
            aria-label={t("Step for %capability%", { context: "agent-connection-account", replacements: { capability: capabilityLabel(capability) } })}
          />
        </div>
        {isPending && pending !== null && <LoweringConfirm pending={pending} placeLabel={t("your account", { context: "agent-connection-account" })} onDone={() => setPending(null)} />}
      </div>
    );
  });

  // ---- question 3
  const teamRows = teamPlaces.map((place) => {
    const placeKey = place.placeKey ?? "";
    const isShared = place.mode !== "NOT_RELEASED";
    const isLimited = place.mode === "LIMITED" || limitedPlaces.includes(placeKey);
    const folderCount = activeRoots.filter((root) => wireElementsOf(root.placeLevels).some((placeLevel) => placeLevel.placeKey === placeKey)).length;
    const mainCapabilities = rows.filter((row) => agentConnectionCellOf(row, placeKey)?.isMain === true).map((row) => capabilityLabel(row.capability));
    return (
      <div key={placeKey} className="py-3" data-testid="agent-connection-team-row" data-place={placeKey}>
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
          <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-light text-brand-ink">
            <Users aria-hidden className="size-4" />
          </span>
          <span className="grid min-w-0 flex-[1_1_14rem] gap-0.5">
            <span className="text-sm font-semibold">{place.label}</span>
            <span className="text-xs text-muted-foreground">
              {!isShared && place.hasOnlyFolderReleases === true
                ? t("Not shared, only %count% folder(s). The switch shares the whole account. The folders stay either way, in the tab “Folders”.", { context: "agent-connection-account", replacements: { count: Math.max(folderCount, 1) } })
                : (place.description ?? "")}
            </span>
          </span>
          {!isShared && place.hasOnlyFolderReleases === true && tabs.includes("folders") && (
            <Link href={hrefs.account(connectionId, "folders")} className="inline-flex items-center gap-1 rounded-full bg-brand-light px-2.5 py-1 text-xs font-semibold text-brand-ink">
              <Folder aria-hidden className="size-3" />
              {t("Folders only · %count%", { context: "agent-connection-account", replacements: { count: Math.max(folderCount, 1) } })}
            </Link>
          )}
          {isShared && (
            <SegmentedControl
              aria-label={t("How the team gets the account", { context: "agent-connection-account" })}
              value={isLimited ? "limited" : "same"}
              onValueChange={(value) => {
                if (value === "limited") setLimitedPlaces((current) => [...current, placeKey]);
                else {
                  setLimitedPlaces((current) => current.filter((key) => key !== placeKey));
                  void setTeamShared(place, true);
                }
              }}
              options={[
                { value: "same", label: m("same rights", { context: "agent-connection-account" }), context: "agent-connection-account", disabled: !canWrite },
                { value: "limited", label: m("limited", { context: "agent-connection-account" }), context: "agent-connection-account", disabled: !canWrite },
              ]}
            />
          )}
          <Switch
            checked={isShared}
            onCheckedChange={(checked) => void setTeamShared(place, checked)}
            disabled={!canWrite || place.mayChange === false || placeLevelState.isLoading}
            aria-label={t("Share with %team%", { context: "agent-connection-account", replacements: { team: place.label ?? "" } })}
          />
        </div>
        {isShared && isLimited && (
          <div className="mt-2 divide-y sm:ml-12">
            {rows.map((row) => {
              const capability = row.capability ?? "";
              const cell = agentConnectionCellOf(row, placeKey);
              const ownerLevel = ownerLevelOf(row);
              const value = cell?.isFollowing === true ? AGENT_CONNECTION_FOLLOWS_CONNECTION : cell?.limitKind === "NOT_RELEASED" || cell?.effectiveLevel == null ? "OFF" : agentConnectionPermissionLevelOf(cell.releaseCeiling ?? cell.effectiveLevel);
              const highest = agentConnectionPermissionLevelOf(cell?.highestSelectableLevel ?? ownerLevel);
              const steps = agentConnectionStepsOf(row, capability).filter((level) => agentConnectionLevelRank(level) <= agentConnectionLevelRank(ownerLevel));
              const isPendingHere = pending !== null && pending.capability === capability && pending.placeKey === placeKey;
              const isPersonalCap = cell?.limitKind === "PERSONAL_IN_SPACE";
              const sentence =
                value === "OFF"
                  ? t("Not shared.", { context: "agent-connection-account" })
                  : value === AGENT_CONNECTION_FOLLOWS_CONNECTION
                    ? t("As above.", { context: "agent-connection-account" })
                    : t(agentConnectionLevelSentenceKeyOf(capability, agentConnectionPermissionLevelOf(value)), { context: "agent-connection-account", replacements: { agentName } });
              return (
                <div key={capability} className="py-2.5" data-testid="agent-connection-team-capability" data-capability={capability}>
                  <div className="flex flex-wrap items-start gap-x-4 gap-y-2">
                    <span className="flex w-24 shrink-0 items-center gap-2 pt-0.5 text-sm font-medium">
                      <CapabilityIcon provider={connection.provider} capability={capability as never} className="size-4" />
                      {capabilityLabel(capability)}
                    </span>
                    <span className="grid min-w-0 flex-[1_1_14rem] gap-0.5 text-sm">
                      <span>{sentence}</span>
                      {isPersonalCap && (
                        <span className="text-xs font-medium text-warning">
                          {t("Never alone in a team: the account belongs to a person. “%alone%” becomes “%asked%” there.", {
                            context: "agent-connection-account",
                            replacements: { alone: levelLabel("SEND_BY_RULE", capability), asked: levelLabel(cell?.effectiveLevel, capability) },
                          })}
                        </span>
                      )}
                      {capability === "FILES" && tabs.includes("folders") ? (
                        <Link href={hrefs.account(connectionId, "folders")} className="text-xs font-semibold text-brand-emphasis underline-offset-2 hover:underline">
                          {t("View folders", { context: "agent-connection-account" })}
                        </Link>
                      ) : (
                        value !== "OFF" && <ReadingLine cell={cell} capability={capability} placeKey={placeKey} />
                      )}
                    </span>
                    {value === AGENT_CONNECTION_FOLLOWS_CONNECTION && cell?.effectiveLevel != null && <PermissionLevelChip level={cell.effectiveLevel} capability={capability} size="sm" className="self-center" />}
                    <AgentConnectionStepPicker
                      capability={capability}
                      value={value}
                      steps={steps}
                      highestSelectable={highest}
                      lockReason={isPersonalCap ? t("Never alone in a team: the account belongs to a person.", { context: "agent-connection-account" }) : capLabelOf(highest, capability)}
                      extraChoices={[{ value: AGENT_CONNECTION_FOLLOWS_CONNECTION, label: t("as above", { context: "agent-connection-account" }), help: t("Follows the step of the account, also later.", { context: "agent-connection-account" }) }]}
                      extraLabel={t("as above", { context: "agent-connection-account" })}
                      onChoose={(next) => chooseLevel(placeKey, capability, value, next)}
                      disabled={!canWrite || cell?.mayChange === false}
                      size="sm"
                      defaultOpen={focus !== null && focus.capability === capability && focus.placeKey === placeKey}
                      aria-label={t("Step for %capability% in %team%", { context: "agent-connection-account", replacements: { capability: capabilityLabel(capability), team: place.label ?? "" } })}
                    />
                  </div>
                  {isPendingHere && pending !== null && <LoweringConfirm pending={pending} placeLabel={place.label ?? ""} onDone={() => setPending(null)} />}
                </div>
              );
            })}
          </div>
        )}
        {isShared && (
          <div className="mt-2 grid gap-0 divide-y sm:ml-12">
            {connection.ownership === "AGENT_OWNED" && (
              <div className="flex items-start gap-x-4 py-2.5" data-testid="agent-connection-approver">
                <Check aria-hidden className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                <span className="grid min-w-0 gap-0.5">
                  <span className="text-sm font-semibold">{t("Who asks %agentName% confirms its steps too.", { context: "agent-connection-account", replacements: { agentName } })}</span>
                  <span className="text-xs text-muted-foreground">{t("The account belongs to nobody alone.", { context: "agent-connection-account" })}</span>
                </span>
              </div>
            )}
            {connection.ownership !== "AGENT_OWNED" && (
              <div className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" data-testid="agent-connection-approver">
                <Check aria-hidden className="size-4 shrink-0 text-muted-foreground" />
                <span className="grid min-w-0 flex-[1_1_14rem] gap-0.5">
                  <span className="text-sm font-semibold">{t("Who confirms %agentName%'s steps in the team?", { context: "agent-connection-account", replacements: { agentName } })}</span>
                  <span className="text-xs text-muted-foreground">
                    {profile?.approverRule === "ASKER" ? t("The person who asks says yes.", { context: "agent-connection-account" }) : t("Your account: you say yes, also when a colleague asks.", { context: "agent-connection-account" })}
                  </span>
                </span>
                <SegmentedControl
                  aria-label={t("Who confirms", { context: "agent-connection-account" })}
                  value={profile?.approverRule === "ASKER" ? "ASKER" : "OWNER"}
                  onValueChange={(value) => {
                    void setApprover({ connectionId, approverRule: value })
                      .unwrap()
                      .then(() => notify.success(t("Saved", { context: "agent-connection-account" })))
                      .catch((error: unknown) => notify.submitError(toFormSubmitError(error, t("The step could not be saved", { context: "agent-connection-account" }))));
                  }}
                  options={[
                    { value: "ASKER", label: m("Who asks", { context: "agent-connection-account" }), context: "agent-connection-account", disabled: !canWrite || approverState.isLoading },
                    { value: "OWNER", label: m("You", { context: "agent-connection-account" }), context: "agent-connection-account", disabled: !canWrite || approverState.isLoading },
                  ]}
                />
              </div>
            )}
            <TeamMainSentence
              connectionId={connectionId}
              agentSpaceId={agentSpaceIdOfAgentConnectionPlaceKey(placeKey)}
              teamLabel={place.label ?? ""}
              mainCapabilities={mainCapabilities}
              standardHref={hasStandardTab ? hrefs.list("standard") : null}
            />
          </div>
        )}
      </div>
    );
  });

  const sharedTeams = teamPlaces.filter((place) => place.mode !== "NOT_RELEASED");
  const question3 = (
    <QuestionCard number={3} title={t("For whom does %agentName% work with it?", { context: "agent-connection-account", replacements: { agentName } })} testId="agent-connection-question-whom">
      {ownerPlace !== null && !isAgentAccount && (
        <div className="flex items-start gap-4 py-3" data-testid="agent-connection-owner-row">
          <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-muted">
            <User aria-hidden className="size-4" />
          </span>
          <span className="grid gap-0.5">
            <span className="text-sm font-semibold">{t("In your own conversations", { context: "agent-connection-account" })}</span>
            <span className="text-xs text-muted-foreground">{t("Only you and %agentName%: everything above applies here. If a team reads along, its row counts.", { context: "agent-connection-account", replacements: { agentName } })}</span>
          </span>
        </div>
      )}
      {teamRows}
      {isAgentAccount && sharedTeams.length === 0 && <p className="py-3 text-sm text-muted-foreground">{t("Nobody uses it: share it with a team.", { context: "agent-connection-account" })}</p>}
      {isPersonal && profile?.isOwnerRequestAvailable === true && (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3" data-testid="agent-connection-owner-request">
          <span className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-muted">
            <Hand aria-hidden className="size-4" />
          </span>
          <span className="grid min-w-0 flex-[1_1_16rem] gap-0.5">
            <span className="text-sm font-semibold">{t("Also without sharing, when you ask yourself", { context: "agent-connection-account" })}</span>
            <span className="text-xs text-muted-foreground">
              {t("Write in a team “send it with my account”: %agentName% makes exactly this one step, after your yes. Nothing is read.", { context: "agent-connection-account", replacements: { agentName } })}
            </span>
          </span>
          <Button type="button" variant="link" size="sm" className="h-auto p-0 font-semibold text-brand-emphasis" onClick={() => setRulesOpen(true)}>
            {t("How it works", { context: "agent-connection-owner-request" })}
          </Button>
          <Switch
            checked={profile.isOwnerRequestAllowed === true}
            onCheckedChange={(checked) => {
              void setOwnerRequest({ connectionId, isAllowed: checked })
                .unwrap()
                .then(() => notify.success(t("Saved", { context: "agent-connection-account" })))
                .catch((error: unknown) => notify.submitError(toFormSubmitError(error, t("The switch could not be saved", { context: "agent-connection-owner-request" }))));
            }}
            disabled={!canWrite || ownerRequestState.isLoading}
            aria-label={t("Also without sharing, when you ask yourself", { context: "agent-connection-account" })}
          />
        </div>
      )}
    </QuestionCard>
  );

  const isPaused = connection.status === "PAUSED";
  const needsReconnect = connection.status === "EXPIRED" || connection.status === "GRANT_REVOKED";
  const grantedNames = (detail?.grantedLevels ?? []).map((entry) => capabilityLabel(entry.capability)).join(", ");
  const box = (
    <aside className="h-fit rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid="agent-connection-box">
      <p className="text-[11px] font-bold tracking-wider text-brand-emphasis uppercase">{t("Connection", { context: "agent-connection-account" })}</p>
      <dl className="mt-3 divide-y text-sm">
        <div className="grid gap-0.5 pb-2.5">
          <dt className="text-xs text-muted-foreground">{t("Connected since", { context: "agent-connection-account" })}</dt>
          <dd className="font-semibold">
            <AgentConnectionRelativeTime value={connection.connectedAt} fallback="—" />
          </dd>
        </div>
        <div className="grid gap-0.5 py-2.5">
          <dt className="text-xs text-muted-foreground">{t("Last used", { context: "agent-connection-account" })}</dt>
          <dd className="font-semibold">
            <AgentConnectionRelativeTime value={connection.lastUsedAt} fallback={t("not yet", { context: "agent-connection-account" })} />
          </dd>
        </div>
        {isSlackBot ? (
          <div className="grid gap-0.5 pt-2.5" data-testid="agent-connection-workspace">
            <dt className="text-xs text-muted-foreground">{t("Workspace", { context: "agent-connection-account" })}</dt>
            <dd className="font-semibold">
              {slackBotName !== null
                ? t("%workspace% · Bot “%botName%”", { context: "agent-connection-account", replacements: { workspace: slackWorkspace, botName: slackBotName } })
                : slackWorkspace}
            </dd>
          </div>
        ) : (
          grantedNames !== "" && (
            <div className="grid gap-0.5 pt-2.5">
              <dt className="text-xs text-muted-foreground">{t("Access at the provider", { context: "agent-connection-account" })}</dt>
              <dd className="font-semibold">{grantedNames}</dd>
            </div>
          )
        )}
      </dl>
      {mayChange && connection.status !== "REVOKED" && (
        <div className="mt-3 grid gap-2">
          <div className="flex flex-wrap gap-2">
            {(connection.status === "CONNECTED" || isPaused) && (
              <Button type="button" variant="outline" size="sm" onClick={() => void togglePause()} disabled={!writesAllowed || settingsState.isLoading}>
                {isPaused ? <Play aria-hidden /> : <Pause aria-hidden />}
                {isPaused ? t("Resume", { context: "agent-connection-account" }) : t("Pause", { context: "agent-connection-account" })}
              </Button>
            )}
            {connection.provider === "GOOGLE" && (
              <Button type="button" variant={needsReconnect ? "default" : "outline"} size="sm" onClick={() => void reconnect()} disabled={!writesAllowed || connect.isPending}>
                <RefreshCw aria-hidden />
                {t("Reconnect", { context: "agent-connection-account" })}
              </Button>
            )}
          </div>
          <Button type="button" variant="ghost" size="sm" className="w-fit px-0 text-destructive hover:text-destructive" onClick={() => void handleDisconnect()} disabled={!writesAllowed || disconnectState.isLoading}>
            <Unplug aria-hidden />
            {t("Disconnect", { context: "agent-connection" })}
          </Button>
        </div>
      )}
    </aside>
  );

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]" data-testid="agent-connection-rights">
      <div className="grid min-w-0 gap-4">
        {/* an account the viewer only sees (a colleague's, or the agent's own without the superadmin right) */}
        {!mayChange && profile !== null && (
          <div className="flex items-start gap-3 rounded-2xl bg-muted p-4 text-sm" data-testid="agent-connection-view-only">
            <Lock aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span className="grid gap-0.5">
              <b>
                {isAgentAccount || profile.ownerLabel == null
                  ? t("Only superadmins can change this account", { context: "agent-connection-account" })
                  : t("This account belongs to %owner%", { context: "agent-connection-account", replacements: { owner: profile.ownerLabel } })}
              </b>
              <span className="text-muted-foreground">
                {isAgentAccount || profile.ownerLabel == null
                  ? t("You see what %agentName% may do with it.", { context: "agent-connection-account", replacements: { agentName } })
                  : t("You see what %agentName% may do with it. Only %owner% can change it.", { context: "agent-connection-account", replacements: { agentName, owner: profile.ownerLabel } })}
              </span>
            </span>
          </div>
        )}
        {notice !== null && (
          <AgentConnectionWhyNotice
            notice={notice}
            onClose={onNoticeClose}
            onOpenRow={(capability, placeKey, level) => {
              if (placeKey !== AGENT_CONNECTION_OWNER_PLACE_KEY) setLimitedPlaces((current) => [...current, placeKey]);
              setFocus({ capability, placeKey, level });
            }}
            onConsent={(capability, level) => void consent(capability, level)}
          />
        )}
        {!hasPurpose && profile !== null && (
          <div className="flex items-start gap-2.5 rounded-2xl border bg-card p-4 text-sm shadow-xs" data-testid="agent-connection-setup-notice">
            <Check aria-hidden className="mt-0.5 size-4 shrink-0 text-success" />
            <span className="grid gap-0.5">
              <b>{t("Connected. One more question, then %agentName% starts.", { context: "agent-connection-account", replacements: { agentName } })}</b>
              <span className="text-muted-foreground">{t("Until you chose, %agentName% does not use this account.", { context: "agent-connection-account", replacements: { agentName } })}</span>
            </span>
          </div>
        )}
        {question1}
        {hasPurpose && rows.length > 0 && <QuestionCard number={2} title={t("What may %agentName% do with it?", { context: "agent-connection-account", replacements: { agentName } })} testId="agent-connection-question-what">{question2Rows}</QuestionCard>}
        {hasPurpose && question3}
        {!hasPurpose && (
          <>
            <QuestionCard number={2} title={t("What may %agentName% do with it?", { context: "agent-connection-account", replacements: { agentName } })} testId="agent-connection-question-what-pending" aside={<span className="text-xs text-muted-foreground">{t("comes with your choice", { context: "agent-connection-account" })}</span>} />
            <QuestionCard number={3} title={t("For whom does %agentName% work with it?", { context: "agent-connection-account", replacements: { agentName } })} testId="agent-connection-question-whom-pending" aside={<span className="text-xs text-muted-foreground">{t("comes with your choice", { context: "agent-connection-account" })}</span>} />
          </>
        )}
      </div>
      {box}
      <AgentConnectionPurposeDialog profile={isPurposeOpen ? profile : null} onClose={() => setPurposeOpen(false)} />
      <AgentConnectionOwnerRequestRulesDialog open={isRulesOpen} onClose={() => setRulesOpen(false)} />
    </div>
  );
};
