import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Ban, Bot, CircleHelp, Eye, Hand, Lock, Pause, PenLine, ShieldAlert, User, Users } from "lucide-react";
import { useCallback, useMemo } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { AGENT_CONNECTION_CAPABILITY_LABEL, agentConnectionLevelLabelKeyOf, isAgentConnectionCapability } from "../agent-connection-format";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionLevel, AgentConnectionPermissionPlace, AgentConnectionPermissionProfile } from "../agent-connections-types";
import {
  AGENT_CONNECTION_APPROVER_TEXT,
  AGENT_CONNECTION_CELL_LIMIT_LABEL,
  AGENT_CONNECTION_FOLLOWS_CONNECTION,
  AGENT_CONNECTION_PLACE_MODE_LABEL,
  AGENT_CONNECTION_PURPOSE_LABEL,
  agentConnectionCapabilityRowsOf,
  agentConnectionCellLimitToneOf,
  agentConnectionPermissionLevelOf,
  agentConnectionPlaceLevelRank,
  agentConnectionPlacesOf,
  isAgentConnectionApproverRule,
  isAgentConnectionPermissionLevel,
  isAgentConnectionPurpose,
} from "./agent-connection-permissions-format";

/** The words the permission screens share: the agent's name in every text, levels, capabilities, purposes, places. */
export const usePermissionWords = () => {
  const { t } = useTranslate();
  const { texts } = useAgentConnectionsContext();
  const agentName = texts.agentName;
  /** A level's name; with the capability its own name where it has one ("Invite with approval" for the calendar). */
  const levelLabel = useCallback(
    (level: string | null | undefined, capability?: string | null) => t(agentConnectionLevelLabelKeyOf(agentConnectionPermissionLevelOf(level), capability), { context: "agent-connection-level" }),
    [t],
  );
  const capabilityLabel = useCallback(
    (capability: string | null | undefined) => (isAgentConnectionCapability(capability ?? "") ? t(AGENT_CONNECTION_CAPABILITY_LABEL[capability as keyof typeof AGENT_CONNECTION_CAPABILITY_LABEL], { context: "agent-connection-capability" }) : (capability ?? "")),
    [t],
  );
  const purposeLabel = useCallback(
    (purpose: string | null | undefined) =>
      isAgentConnectionPurpose(purpose) ? t(AGENT_CONNECTION_PURPOSE_LABEL[purpose], { context: "agent-connection-purpose", replacements: { agentName } }) : t("Not chosen yet", { context: "agent-connection-permission-group" }),
    [t, agentName],
  );
  /** What a place gets: "follows the connection", "not released", or a level (of the capability). */
  const placeLevelLabel = useCallback(
    (value: string | null | undefined, capability?: string | null) =>
      value === AGENT_CONNECTION_FOLLOWS_CONNECTION
        ? t("follows the connection", { context: "agent-connection-place-mode" })
        : value === "OFF" || value === "RELEASED"
          ? value === "OFF"
            ? t("not released", { context: "agent-connection-place-mode" })
            : t("released", { context: "agent-connection-place-mode" })
          : levelLabel(value, capability),
    [t, levelLabel],
  );
  const approverLabel = useCallback(
    (rule: string | null | undefined, profile?: Pick<AgentConnectionPermissionProfile, "isViewerOwner" | "ownerLabel"> | null) => {
      if (!isAgentConnectionApproverRule(rule)) return rule ?? "";
      const text = AGENT_CONNECTION_APPROVER_TEXT[rule];
      if (profile?.isViewerOwner === true || rule === "ASKER") return t(text.titleForOwner, { context: "agent-connection-approver", replacements: { agentName } });
      // no owner to name (a preset, or an owner the viewer cannot see): the role alone, without a dangling comma
      const ownerLabel = profile?.ownerLabel ?? "";
      return ownerLabel === "" ? t("The owner", { context: "agent-connection-approver" }) : t(text.title, { context: "agent-connection-approver", replacements: { agentName, owner: ownerLabel } });
    },
    [t, agentName],
  );
  const limitLabel = useCallback((limitKind: string | null | undefined) => {
    const key = AGENT_CONNECTION_CELL_LIMIT_LABEL[limitKind ?? "SAME"];
    return key !== undefined ? t(key, { context: "agent-connection-cell-limit" }) : (limitKind ?? "");
  }, [t]);
  const placeModeLabel = useCallback((mode: string | null | undefined) => {
    const key = AGENT_CONNECTION_PLACE_MODE_LABEL[mode ?? ""];
    return key !== undefined ? t(key, { context: "agent-connection-place-mode" }) : (mode ?? "");
  }, [t]);
  return useMemo(
    () => ({ t, agentName, levelLabel, capabilityLabel, purposeLabel, placeLevelLabel, approverLabel, limitLabel, placeModeLabel }),
    [t, agentName, levelLabel, capabilityLabel, purposeLabel, placeLevelLabel, approverLabel, limitLabel, placeModeLabel],
  );
};

export type PermissionWords = ReturnType<typeof usePermissionWords>;

/** The purpose a person chose for the connection, as a chip; without one "Not chosen yet". */
export const PurposeChip = ({ purpose, isConfirmed = true, className }: { purpose: string | null | undefined; isConfirmed?: boolean; className?: string }) => {
  const { t } = useTranslate();
  const { purposeLabel } = usePermissionWords();
  if (!isAgentConnectionPurpose(purpose)) return <StatusBadge tone="warning" icon={CircleHelp} label={purposeLabel(null)} className={className} />;
  const label = isConfirmed ? purposeLabel(purpose) : `${purposeLabel(purpose)} · ${t("not sorted yet", { context: "agent-connection-purpose" })}`;
  return <StatusBadge tone={purpose === "AGENT" ? "brand" : purpose === "TEAM" ? "highlight" : "neutral"} icon={purpose === "AGENT" ? Bot : purpose === "TEAM" ? Users : User} label={label} className={className} />;
};

/** The look of a level: off dashed, reading plain, "… with approval" in the warning tone, "on its own" in the brand tone. */
export const levelChipClassOf = (level: AgentConnectionLevel): string => {
  switch (level) {
    case "OFF":
      return "border border-dashed border-input bg-transparent text-muted-foreground font-medium";
    case "READ":
    case "DRAFT":
      return "bg-muted text-foreground";
    case "SEND_BY_RULE":
      return "bg-brand-light text-brand-ink";
    default:
      return "bg-warning-soft text-warning";
  }
};

export const LevelIcon = ({ level }: { level: AgentConnectionLevel }) => {
  const className = "size-3 shrink-0";
  switch (level) {
    case "OFF":
      return null;
    case "READ":
      return <Eye aria-hidden className={className} />;
    case "DRAFT":
      return <PenLine aria-hidden className={className} />;
    case "SEND_BY_RULE":
      return <Bot aria-hidden className={className} />;
    default:
      return <Hand aria-hidden className={className} />;
  }
};

/**
 * One level as a chip; `capability` names it as that capability does ("Invite with approval"), `label` replaces the
 * name ("not released"). `struck` marks the value before a change.
 */
export const PermissionLevelChip = ({
  level,
  capability,
  label,
  size = "default",
  struck = false,
  className,
}: {
  level: string | null | undefined;
  capability?: string | null;
  label?: string;
  size?: "default" | "sm";
  struck?: boolean;
  className?: string;
}) => {
  const { levelLabel } = usePermissionWords();
  const known = agentConnectionPermissionLevelOf(level);
  return (
    <span
      className={cn(
        "inline-flex shrink-0 items-center gap-1 rounded-lg font-semibold whitespace-nowrap",
        size === "sm" ? "h-5 px-1.5 text-[11.5px]" : "h-6 px-2 text-xs",
        levelChipClassOf(known),
        struck && "line-through opacity-70",
        className,
      )}
      data-level={known}
    >
      <LevelIcon level={known} />
      {label ?? levelLabel(known, capability)}
    </span>
  );
};

/**
 * The level as six steps: filled = holds here; hatched = the connection allows it, but it does not arrive here (as in
 * the legend). Decorative: the chip beside it says the level.
 */
export const PermissionLevelMeter = ({ effectiveLevel, connectionLevel }: { effectiveLevel: string | null | undefined; connectionLevel: string | null | undefined }) => {
  const effectiveRank = Math.max(0, agentConnectionPlaceLevelRank(agentConnectionPermissionLevelOf(effectiveLevel)));
  const connectionRank = Math.max(effectiveRank, agentConnectionPlaceLevelRank(agentConnectionPermissionLevelOf(connectionLevel)));
  return (
    <span aria-hidden className="inline-flex shrink-0 gap-0.5" data-testid="permission-level-meter">
      {[1, 2, 3, 4, 5, 6].map((step) => (
        <i
          key={step}
          className={cn(
            "block h-1 w-3 rounded-full",
            step <= effectiveRank ? "bg-brand-emphasis" : step <= connectionRank ? "bg-[repeating-linear-gradient(135deg,var(--warning)_0_2px,transparent_2px_4px)]" : "bg-muted",
          )}
          data-step={step <= effectiveRank ? "on" : step <= connectionRank ? "cut" : "off"}
        />
      ))}
    </span>
  );
};

const LimitIcon = ({ limitKind }: { limitKind: string }) => {
  const className = "size-3 shrink-0";
  switch (limitKind) {
    case "RELEASE":
    case "NOT_RELEASED":
      return <Ban aria-hidden className={className} />;
    case "APPLICATION_CEILING":
    case "PERSONAL_IN_SPACE":
    case "STAYS_WITH_OWNER":
      return <Lock aria-hidden className={className} />;
    case "OWNER_ONLY":
      return <User aria-hidden className={className} />;
    case "PROVIDER_CONSENT":
      return <ShieldAlert aria-hidden className={className} />;
    case "RESTING":
      return <Pause aria-hidden className={className} />;
    default:
      return null;
  }
};

/** Why a cell holds what it holds, as a short mark. */
export const CellLimitMark = ({ limitKind, text }: { limitKind: string | null | undefined; text?: string }) => {
  const { limitLabel } = usePermissionWords();
  const kind = limitKind ?? "SAME";
  const tone = agentConnectionCellLimitToneOf(kind);
  return (
    <span
      className={cn("inline-flex items-center gap-1 text-[11.5px] leading-4 whitespace-nowrap", tone === "warning" ? "font-semibold text-warning" : tone === "strong" ? "font-semibold text-foreground" : "text-muted-foreground")}
      data-limit={kind}
    >
      <LimitIcon limitKind={kind} />
      {text ?? limitLabel(kind)}
    </span>
  );
};

/** How a place reaches the connection, as a small tag. */
export const PlaceModeTag = ({ mode }: { mode: string | null | undefined }) => {
  const { placeModeLabel } = usePermissionWords();
  return (
    <span
      className={cn(
        "inline-flex h-[18px] items-center rounded-full px-2 text-[10.5px] font-bold whitespace-nowrap",
        mode === "FOLLOWS" ? "bg-success-soft text-success" : mode === "ALWAYS" ? "bg-muted text-foreground" : mode === "LIMITED" ? "bg-warning-soft text-warning" : "bg-muted/60 text-muted-foreground",
      )}
      data-mode={mode ?? ""}
    >
      {placeModeLabel(mode)}
    </span>
  );
};

/** The places of a connection as chips: full (always, follows), limited, not released; a place that does not apply is left out. */
export const PlaceChips = ({ places }: { places: readonly AgentConnectionPermissionPlace[] }) => {
  const { t } = useTranslate();
  const shown = places.filter((place) => place.mode !== "NOT_APPLICABLE");
  if (shown.length === 0) return null;
  return (
    <ul className="flex flex-wrap items-center gap-1.5" aria-label={t("Where it may be used", { context: "agent-connection-permissions" })}>
      {shown.map((place) => {
        const isFull = place.mode === "ALWAYS" || place.mode === "FOLLOWS";
        const isLimited = place.mode === "LIMITED";
        return (
          <li
            key={place.placeKey}
            className={cn(
              "inline-flex h-6 items-center gap-1 rounded-lg px-2 text-xs font-semibold whitespace-nowrap",
              isFull ? "bg-success-soft text-success" : isLimited ? "bg-warning-soft text-warning" : "border border-dashed border-input font-medium text-muted-foreground",
            )}
            data-place-key={place.placeKey}
          >
            {place.kind === "OWNER_ONLY" ? <User aria-hidden className="size-3" /> : <Users aria-hidden className="size-3" />}
            {place.label}
            {isLimited && <span className="font-normal">{t("limited", { context: "agent-connection-place-mode" })}</span>}
          </li>
        );
      })}
    </ul>
  );
};

/**
 * One sentence on what the agent may do with the connection and where: the levels, then the places. Built
 * from the profile, in the viewer's words.
 */
export const useProfileSentence = (): ((profile: AgentConnectionPermissionProfile) => string) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, levelLabel } = usePermissionWords();
  return useCallback(
    (profile: AgentConnectionPermissionProfile) => {
      if (profile.purpose == null || profile.purpose === "") return t("Not in use until you choose what it is for.", { context: "agent-connection-permissions" });
      const levels = agentConnectionCapabilityRowsOf(profile)
        .filter((row) => isAgentConnectionPermissionLevel(row.ownLevel) && row.ownLevel !== "OFF")
        .map((row) => `${capabilityLabel(row.capability)}: ${levelLabel(row.ownLevel, row.capability)}`);
      const places = agentConnectionPlacesOf(profile);
      const spaces = places.filter((place) => place.kind === "AGENT_SPACE" && (place.mode === "FOLLOWS" || place.mode === "LIMITED"));
      const spaceNames = spaces
        // the quotation marks of the reader's language (German „…“)
        .map((place) => `${t("“%name%”", { context: "agent-connection-quoted-name", replacements: { name: place.label ?? "" } })}${place.mode === "LIMITED" ? ` ${t("(limited)", { context: "agent-connection-permissions" })}` : ""}`)
        .join(", ");
      const hasOwnerPlace = places.some((place) => place.kind === "OWNER_ONLY" && place.mode !== "NOT_APPLICABLE");
      const where =
        spaces.length === 0
          ? hasOwnerPlace
            ? t("Only for you.", { context: "agent-connection-permissions" })
            : t("Not released to any space yet.", { context: "agent-connection-permissions" })
          : // the space named with the word "space" (a name alone takes no article in every language)
            hasOwnerPlace
            ? spaces.length === 1
              ? t("For you and in the space %space%.", { context: "agent-connection-permissions", replacements: { space: spaceNames } })
              : t("For you and in the spaces %spaces%.", { context: "agent-connection-permissions", replacements: { spaces: spaceNames } })
            : spaces.length === 1
              ? t("In the space %space%; its channels inherit.", { context: "agent-connection-permissions", replacements: { space: spaceNames } })
              : t("In the spaces %spaces%; their channels inherit.", { context: "agent-connection-permissions", replacements: { spaces: spaceNames } });
      const what = levels.length === 0 ? t("%agentName% does not use it.", { context: "agent-connection-permissions", replacements: { agentName } }) : `${levels.join(" · ")}.`;
      return `${what} ${where}`;
    },
    [t, agentName, capabilityLabel, levelLabel],
  );
};

/** The capabilities of a profile whose own level waits for the provider's consent or is capped by the application. */
export const profileStateOf = (profile: AgentConnectionPermissionProfile) => ({
  consentMissing: wireElementsOf(profile.consentMissingCapabilities),
  capped: wireElementsOf(profile.cappedCapabilities),
  needsReconnect: profile.status === "EXPIRED" || profile.status === "GRANT_REVOKED",
  isPaused: profile.status === "PAUSED",
  isDisconnected: profile.status === "REVOKED",
});

/**
 * A value of a change line or a history entry in words, by what it is: a purpose, a level or what a place gets, who
 * approves, the switch, the main mark. `kindOrField` is a line's field (`LEVEL`, `PLACE`, …) or an entry's kind.
 */
export const useChangeValueText = (): ((kindOrField: string | null | undefined, value: string | null | undefined, profile?: Pick<AgentConnectionPermissionProfile, "isViewerOwner" | "ownerLabel"> | null, capability?: string | null) => string) => {
  const { t } = useTranslate();
  const { purposeLabel, placeLevelLabel, approverLabel } = usePermissionWords();
  return useCallback(
    (kindOrField, value, profile, capability) => {
      if (value == null || value === "") return "—";
      switch (kindOrField) {
        case "PURPOSE":
        case "PRESET":
          return purposeLabel(value);
        case "APPROVER":
          return approverLabel(value, profile ?? null);
        case "OWNER_REQUEST":
        case "OWNER_REQUEST_SWITCH":
          return value === "ON" ? t("on", { context: "agent-connection-switch" }) : t("off", { context: "agent-connection-switch" });
        case "MAIN":
        case "MAIN_CONNECTION":
          return value === "YES" ? t("main connection", { context: "agent-connection-permissions" }) : t("not the main connection", { context: "agent-connection-permissions" });
        case "READ_BOUNDARY":
          return value === "ALL" ? t("everything", { context: "agent-connection-read-boundary" }) : value;
        default:
          return placeLevelLabel(value, capability);
      }
    },
    [t, purposeLabel, placeLevelLabel, approverLabel],
  );
};

/** A value before → after; levels as chips, everything else as words. */
export const ChangeValues = ({
  kindOrField,
  fromValue,
  toValue,
  profile,
  capability,
}: {
  kindOrField: string | null | undefined;
  fromValue: string | null | undefined;
  toValue: string | null | undefined;
  profile?: Pick<AgentConnectionPermissionProfile, "isViewerOwner" | "ownerLabel"> | null;
  /** The capability of the line: its own level names. */
  capability?: string | null;
}) => {
  const valueText = useChangeValueText();
  const isLevelLike = (value: string | null | undefined) =>
    kindOrField !== "PURPOSE" && kindOrField !== "PRESET" && kindOrField !== "APPROVER" && kindOrField !== "READ_BOUNDARY" && isAgentConnectionPermissionLevel(value) && kindOrField !== "OWNER_REQUEST_SWITCH";
  const render = (value: string | null | undefined, struck: boolean) =>
    isLevelLike(value) ? (
      <PermissionLevelChip level={value} capability={capability} size="sm" struck={struck} label={value === "OFF" && kindOrField !== "LEVEL" ? valueText(kindOrField, value, profile, capability) : undefined} />
    ) : (
      <span className={cn("text-sm font-semibold", struck && "text-muted-foreground line-through")}>{valueText(kindOrField, value, profile, capability)}</span>
    );
  return (
    <span className="inline-flex flex-wrap items-center gap-1.5" data-testid="permission-change-values">
      {render(fromValue, true)}
      <span aria-hidden className="text-muted-foreground">
        →
      </span>
      {render(toValue, false)}
    </span>
  );
};
