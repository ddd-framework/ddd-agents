import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { parseDddDateTime } from "@mgamadeus/ddd-web/contract";
import { Button, Checkbox, cn, Label } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight, Columns3, Hand, History, LayoutTemplate, Lock, Route } from "lucide-react";
import { type ReactNode, useId } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import {
  AGENT_CONNECTION_PERMISSION_GROUP_TEXT,
  type AgentConnectionPermissionGroup,
  agentConnectionPermissionGroupTitleContextOf,
  agentConnectionPlaceKeyOfAgentSpace,
  agentConnectionPlacesOf,
  isAgentConnectionCompareSelectionComplete,
  isAgentConnectionPurposeUnconfirmed,
} from "./agent-connection-permissions-format";
import { PlaceChips, PurposeChip, usePermissionWords, useProfileSentence } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/**
 * A callout inside a tile: the tile is narrow at every width, so text and action stack (the action under the text,
 * aligned with it) instead of sharing one row from the `sm` breakpoint on.
 */
const TILE_CALLOUT_CLASS = "sm:flex-col sm:items-stretch sm:gap-2 [&>div+div]:self-start [&>div+div]:pl-[30px]";

/** The heading of one group of the list: "For the agent", "Personal", "Team", "Shared with you by others". */
export const AgentConnectionPermissionGroupHeading = ({ group, count }: { group: AgentConnectionPermissionGroup; count: number }) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const text = AGENT_CONNECTION_PERMISSION_GROUP_TEXT[group];
  return (
    <div className="flex flex-wrap items-baseline gap-x-2.5 gap-y-0.5 px-1" data-permission-group={group}>
      <h3 className="text-[15px] font-bold">
        {t(text.title, { context: agentConnectionPermissionGroupTitleContextOf(group), replacements: { agentName } })}
        <span className="ml-1.5 font-normal text-muted-foreground">{count}</span>
      </h3>
      <span className="text-[12.5px] text-muted-foreground">{t(text.text, { context: "agent-connection-permission-group", replacements: { agentName } })}</span>
    </div>
  );
};

export interface AgentConnectionCardPermissionsProps {
  profile: AgentConnectionPermissionProfile;
  /** Opens "What is this account for?". */
  onChoosePurpose?: () => void;
  /** The comparison's pick of this tile; absent = no box. */
  compareSelection?: AgentConnectionCompareSelection;
}

/** One connection's box of the comparison's pick (2 to 4 connections). */
export interface AgentConnectionCompareSelection {
  isSelected: boolean;
  /** Four are picked already: another one cannot be added. */
  isFull: boolean;
  onToggle: () => void;
}

/** The box "Compare" of one connection (tile and table row). */
export const AgentConnectionCompareCheckbox = ({ selection, label }: { selection: AgentConnectionCompareSelection; label: string }) => {
  const { t } = useTranslate();
  const checkboxId = useId();
  return (
    <span className="inline-flex items-center gap-1.5">
      <Checkbox
        id={checkboxId}
        checked={selection.isSelected}
        disabled={!selection.isSelected && selection.isFull}
        onCheckedChange={() => selection.onToggle()}
        aria-label={t("Compare %name%", { context: "agent-connection-permissions", replacements: { name: label } })}
        data-testid="agent-connection-compare-pick"
      />
      <Label htmlFor={checkboxId} className="text-xs font-normal text-muted-foreground">
        {t("Compare", { context: "agent-connection-permissions" })}
      </Label>
    </span>
  );
};

/**
 * The permission part of a connection's tile: the chosen purpose, the places, one sentence on what
 * the agent may do with it and where, the way into the profile, and the states that need the person (not chosen yet,
 * not sorted yet, capped by the application).
 */
export const AgentConnectionCardPermissions = ({ profile, onChoosePurpose, compareSelection }: AgentConnectionCardPermissionsProps) => {
  const { t } = useTranslate();
  const { agentName, purposeLabel } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const navigation = usePermissionsNavigation();
  const sentenceOf = useProfileSentence();
  const capped = wireElementsOf(profile.cappedCapabilities);
  const canChange = profile.mayChange === true && writesAllowed;
  return (
    <div className="grid gap-2.5 border-t pt-3" data-testid="agent-connection-card-permissions">
      <div className="flex flex-wrap items-center gap-1.5">
        <PurposeChip purpose={profile.purpose} isConfirmed={profile.isPurposeConfirmed !== false} />
        <PlaceChips places={agentConnectionPlacesOf(profile)} />
      </div>
      <p className="text-[13px] leading-5">{sentenceOf(profile)}</p>
      {profile.purpose == null && (
        <StatusCallout
          size="compact"
          className={TILE_CALLOUT_CLASS}
          tone="warning"
          title={t("Not in use yet.", { context: "agent-connection-permissions" })}
          description={t("Choose what the account is for. Until then %agentName% does not use it.", { context: "agent-connection-permissions", replacements: { agentName } })}
          actions={canChange && onChoosePurpose !== undefined ? <StatusCalloutAction onClick={onChoosePurpose}>{t("What is this account for?", { context: "agent-connection-purpose" })}</StatusCalloutAction> : undefined}
        />
      )}
      {profile.purpose != null && isAgentConnectionPurposeUnconfirmed(profile) && (
        <StatusCallout
          size="compact"
          className={TILE_CALLOUT_CLASS}
          tone="warning"
          title={t("Not sorted yet.", { context: "agent-connection-permissions" })}
          description={t("Connected before this page, so it stands on “%purpose%”. Is it an account for %agentName% or for a team?", { context: "agent-connection-permissions", replacements: { purpose: purposeLabel(profile.purpose), agentName } })}
          actions={canChange && onChoosePurpose !== undefined ? <StatusCalloutAction onClick={onChoosePurpose}>{t("What is this account for?", { context: "agent-connection-purpose" })}</StatusCalloutAction> : undefined}
        />
      )}
      {capped.length > 0 && (
        <StatusCallout
          size="compact"
          className={TILE_CALLOUT_CLASS}
          tone="info"
          icon={Lock}
          title={t("Ceiling of the application.", { context: "agent-connection-permissions" })}
          description={t("The set level stays stored and applies again once the ceiling is raised.", { context: "agent-connection-permissions" })}
          actions={<StatusCalloutAction onClick={() => navigation.navigate({ view: "ceilings" })}>{t("View the ceilings", { context: "agent-connection-way-out" })}</StatusCalloutAction>}
        />
      )}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Button type="button" variant="outline" size="sm" onClick={() => navigation.navigate({ view: "profile", connectionId: profile.agentConnectionId, cell: null })} data-testid="agent-connection-open-profile">
          {profile.mayChange === true ? t("Profile", { context: "agent-connection-permissions" }) : t("View", { context: "agent-connection-permissions" })}
          <ChevronRight aria-hidden />
        </Button>
        {compareSelection !== undefined && <AgentConnectionCompareCheckbox selection={compareSelection} label={profile.label ?? ""} />}
      </div>
    </div>
  );
};

/**
 * The way from the list into the views that span connections: comparison of the 2 to 4 picked connections, "which
 * connection does the agent take", history, presets, ceilings.
 */
export const AgentConnectionPermissionsActions = ({ compareConnectionIds, onClearCompare }: { compareConnectionIds: readonly number[]; onClearCompare?: () => void }) => {
  const { t } = useTranslate();
  const navigation = usePermissionsNavigation();
  const isComplete = isAgentConnectionCompareSelectionComplete(compareConnectionIds);
  return (
    <>
      <Button
        type="button"
        variant="outline"
        onClick={() => navigation.navigate({ view: "compare", connectionIds: [...compareConnectionIds] })}
        disabled={!isComplete}
        title={isComplete ? undefined : t("Pick 2 to 4 connections to compare", { context: "agent-connection-permissions" })}
        data-testid="agent-connections-compare"
      >
        <Columns3 aria-hidden />
        {compareConnectionIds.length > 0
          ? t("Compare (%count%)", { context: "agent-connection-permissions", replacements: { count: compareConnectionIds.length } })
          : t("Compare", { context: "agent-connection-permissions" })}
      </Button>
      {compareConnectionIds.length > 0 && onClearCompare !== undefined && (
        <Button type="button" variant="ghost" size="sm" onClick={onClearCompare} data-testid="agent-connections-compare-clear">
          {t("Clear the pick", { context: "agent-connection-permissions" })}
        </Button>
      )}
      <Button type="button" variant="outline" onClick={() => navigation.navigate({ view: "choice", agentSpaceId: null })} data-testid="agent-connections-choice">
        <Route aria-hidden />
        {t("Main connections", { context: "agent-connection-permissions" })}
      </Button>
      <Button type="button" variant="outline" onClick={() => navigation.navigate({ view: "history", connectionId: null })} data-testid="agent-connections-history">
        <History aria-hidden />
        {t("History", { context: "agent-connection-permissions" })}
      </Button>
      <Button type="button" variant="outline" onClick={() => navigation.navigate({ view: "presets" })} data-testid="agent-connections-presets">
        <LayoutTemplate aria-hidden />
        {t("Presets", { context: "agent-connection-permissions" })}
      </Button>
      <Button type="button" variant="outline" onClick={() => navigation.navigate({ view: "ceilings" })} data-testid="agent-connections-ceilings">
        <Lock aria-hidden />
        {t("Ceilings", { context: "agent-connection-permissions" })}
      </Button>
    </>
  );
};

const ONE_DAY_MILLISECONDS = 24 * 60 * 60 * 1000;

/**
 * "Stopped today": the steps the permissions refused in the last day, the newest with its capability and
 * place, and "Why?" into the explainer of that cell. Nothing without a refusal.
 */
export const AgentConnectionRecentlyStopped = ({ now = () => Date.now() }: { now?: () => number }) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel } = usePermissionWords();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const query = permissionsApi.useChangesQuery({ kinds: ["REFUSED"], limit: 20 });
  const names = wireElementsOf(query.data?.names);
  const recent = wireElementsOf(query.data?.changes).filter((change) => {
    const created = parseDddDateTime(change.changeHistory?.createdTime ?? change.created ?? null);
    return created !== null && now() - created.getTime() < ONE_DAY_MILLISECONDS;
  });
  const newest = recent[0];
  if (newest === undefined || newest.agentConnectionId == null) return null;
  const connectionName = names.find((name) => name.kind === "CONNECTION" && name.referenceId === newest.agentConnectionId)?.label ?? "";
  const askerName = names.find((name) => name.kind === "ACCOUNT" && name.referenceId === newest.actingAccountId)?.label ?? "";
  const place = newest.placeLabel ?? names.find((name) => name.kind === "AGENT_SPACE" && name.referenceId === newest.agentSpaceId)?.label ?? "";
  const placeKey = newest.agentSpaceId != null ? agentConnectionPlaceKeyOfAgentSpace(newest.agentSpaceId) : "owner";
  const why: ReactNode = (
    <StatusCalloutAction
      onClick={() =>
        navigation.navigate({ view: "profile", connectionId: newest.agentConnectionId as number, cell: { capability: newest.capability ?? "MAIL", placeKey, neededLevel: newest.neededValue ?? null } })
      }
    >
      {t("Why?", { context: "agent-connection-permissions" })}
    </StatusCalloutAction>
  );
  return (
    <div className={cn("grid")} data-testid="agent-connections-recently-stopped">
      <StatusCallout
        tone="warning"
        icon={Hand}
        title={
          recent.length === 1
            ? t("%agentName% was stopped once today", { context: "agent-connection-permissions", replacements: { agentName } })
            : t("%agentName% was stopped %count% times today", { context: "agent-connection-permissions", replacements: { agentName, count: recent.length } })
        }
        description={t("%asker% asked for %capability% over “%connection%” in %place%.", {
          context: "agent-connection-permissions",
          replacements: { asker: askerName !== "" ? askerName : t("Someone", { context: "agent-connection-permissions" }), capability: capabilityLabel(newest.capability), connection: connectionName, place },
        })}
        actions={why}
      />
    </div>
  );
};
