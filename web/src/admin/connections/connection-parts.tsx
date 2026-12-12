import { parseDddDateTime } from "@mgamadeus/ddd-web/contract";
import { useFormatLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { formatRelativeTime, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, cn, DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger, Input } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronDown, FolderTree, Hash, Lock, MoreHorizontal, Pencil, Plus, RefreshCw, Signature, SlidersHorizontal, Unplug, Users } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import {
  AGENT_CONNECTION_DAY_TIME_CONTEXT,
  AGENT_CONNECTION_DAY_TIME_LABEL,
  agentConnectionDayKindOf,
  AGENT_CONNECTION_CAPABILITY_CONTEXT,
  AGENT_CONNECTION_CAPABILITY_LABEL,
  AGENT_CONNECTION_LEVEL_CONTEXT,
  agentConnectionLevelLabelKeyOf,
  AGENT_CONNECTION_OWNER_ONLY_LABEL,
  AGENT_CONNECTION_STATUS,
  AGENT_CONNECTION_VISIBILITY_CONTEXT,
  agentConnectionLevelToneClass,
} from "./agent-connection-format";
import { useAgentConnectionLevelHelp, useAgentConnectionsContext } from "./agent-connections-context";
import type { AgentConnectionCapabilityLevel, AgentConnectionLevel } from "./agent-connections-types";
import { CapabilityIcon, ProviderMark } from "./connection-logos";

/** Who may let the agent use the connection: only its owner (lock) or the shared space (people, brand tint). */
export const AgentConnectionVisibilityBadge = ({ visibility }: { visibility: string | null | undefined }) => {
  const { t } = useTranslate();
  const { texts } = useAgentConnectionsContext();
  const isShared = visibility === "AGENT_SPACE";
  return (
    <StatusBadge
      tone={isShared ? "brand" : "neutral"}
      icon={isShared ? Users : Lock}
      label={isShared ? texts.sharedVisibilityLabel : t(AGENT_CONNECTION_OWNER_ONLY_LABEL, { context: AGENT_CONNECTION_VISIBILITY_CONTEXT })}
    />
  );
};

/** The connection's status (connected, expired, paused, error, disconnected, connecting). */
export const AgentConnectionStatusBadge = ({ status }: { status: string | null | undefined }) => <StatusBadge value={status} map={AGENT_CONNECTION_STATUS} />;

/** "5 minutes ago" of an offsetless UTC backend time; `fallback` without one. */
export const AgentConnectionRelativeTime = ({ value, fallback }: { value: string | null | undefined; fallback: string }) => {
  const locale = useFormatLocale();
  const date = parseDddDateTime(value ?? null);
  if (!date) return <>{fallback}</>;
  return (
    <time dateTime={date.toISOString()} title={date.toLocaleString(locale ?? undefined)}>
      {formatRelativeTime(date, undefined, locale ?? undefined)}
    </time>
  );
};

/**
 * The day and time of an offsetless UTC backend time as a list shows it: "today, 14:02", "yesterday, 18:44",
 * "9 Dec, 16:20" (with the year when it is another year); `fallback` without one.
 */
export const AgentConnectionDayTime = ({ value, fallback, now = () => new Date() }: { value: string | null | undefined; fallback: string; now?: () => Date }) => {
  const { t } = useTranslate();
  const locale = useFormatLocale();
  const date = parseDddDateTime(value ?? null);
  if (!date) return <>{fallback}</>;
  const kind = agentConnectionDayKindOf(date, now());
  const time = date.toLocaleTimeString(locale ?? undefined, { hour: "2-digit", minute: "2-digit" });
  const text =
    kind === "today" || kind === "yesterday"
      ? t(AGENT_CONNECTION_DAY_TIME_LABEL[kind], { context: AGENT_CONNECTION_DAY_TIME_CONTEXT, replacements: { time } })
      : `${date.toLocaleDateString(locale ?? undefined, kind === "thisYear" ? { day: "numeric", month: "short" } : { day: "numeric", month: "short", year: "numeric" })}, ${time}`;
  return (
    <time dateTime={date.toISOString()} title={date.toLocaleString(locale ?? undefined)}>
      {text}
    </time>
  );
};

export interface CapabilityLevelChipsProps {
  provider: string | null | undefined;
  /** Each level, with its cap when known (`agentConnectionLevelsWithCeilingsOf`): a cap above the level is named in the tooltip. */
  levels: readonly (AgentConnectionCapabilityLevel & { ceiling?: AgentConnectionLevel })[];
  /** Table rows: smaller chips. */
  compact?: boolean;
  className?: string;
}

/**
 * The capabilities of a connection with the agent's level per capability ("Mail · with approval"): the product mark
 * (Gmail, Calendar, Contacts, Drive on Google; neutral icons elsewhere), the capability and the level in its tone. The
 * level's meaning is the chip's tooltip.
 */
export const CapabilityLevelChips = ({ provider, levels, compact = false, className }: CapabilityLevelChipsProps) => {
  const { t } = useTranslate();
  const levelHelp = useAgentConnectionLevelHelp();
  if (levels.length === 0) return null;
  return (
    <ul className={cn("flex flex-wrap gap-1.5", className)} aria-label={t("Levels", { context: "agent-connection" })}>
      {levels.map((entry) => {
        const capabilityLabel = t(AGENT_CONNECTION_CAPABILITY_LABEL[entry.capability], { context: AGENT_CONNECTION_CAPABILITY_CONTEXT });
        const levelLabel = t(agentConnectionLevelLabelKeyOf(entry.level, entry.capability), { context: AGENT_CONNECTION_LEVEL_CONTEXT });
        const ceilingNote =
          entry.ceiling !== undefined && entry.ceiling !== entry.level
            ? ` ${t("At most: %level%", { context: "agent-connection-level-ceiling", replacements: { level: t(agentConnectionLevelLabelKeyOf(entry.ceiling, entry.capability), { context: AGENT_CONNECTION_LEVEL_CONTEXT }) } })}`
            : "";
        return (
          <li
            key={entry.capability}
            title={`${capabilityLabel} · ${levelLabel}: ${levelHelp(entry.level)}${ceilingNote}`}
            data-level-ceiling={entry.ceiling}
            className={cn("inline-flex items-center gap-1.5 rounded-lg border bg-card", compact ? "h-7 px-2 text-xs" : "h-8 px-2.5 text-[13px]", entry.level === "OFF" && "opacity-60")}
            data-testid="agent-connection-capability"
          >
            <CapabilityIcon provider={provider} capability={entry.capability} className={compact ? "size-3.5" : "size-4"} />
            <span className="font-semibold">{capabilityLabel}</span>
            <span aria-hidden className="text-muted-foreground">
              ·
            </span>
            <span className={cn("font-medium", agentConnectionLevelToneClass(entry.level))}>{levelLabel}</span>
          </li>
        );
      })}
    </ul>
  );
};

/** A rename opened from outside the name (the "…" menu, the merge banner), with an optional suggested name. */
export interface AgentConnectionNameEditRequest {
  suggestedName: string | null;
  requestKey: number;
}

export interface AgentConnectionNameProps {
  connectionId: number | undefined;
  name: string;
  canRename: boolean;
  editRequest: AgentConnectionNameEditRequest | null;
  onEditRequestHandled: () => void;
  /** `lg`: the title of an account's page, with the worded "Rename" button. */
  size?: "lg" | "md" | "sm";
}

/**
 * The connection's name, renamed in place: the pencil opens a field with Save / Cancel, Enter saves, Esc cancels. The
 * field takes the width of the line (at least 12rem, never below 10rem); on a narrow card Save / Cancel wrap below it. Only
 * the name is sent (`POST connections/{id}/settings`, `displayName`): the route leaves every field it does not get
 * unchanged.
 */
export const AgentConnectionName = ({ connectionId, name, canRename, editRequest, onEditRequestHandled, size = "md" }: AgentConnectionNameProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const [isEditing, setIsEditing] = useState(false);
  const [draft, setDraft] = useState(name);
  const inputRef = useRef<HTMLInputElement>(null);
  const [saveSettings, saveState] = api.useUpdateAgentConnectionSettingsMutation();

  useEffect(() => {
    if (editRequest === null) return;
    setDraft(editRequest.suggestedName ?? name);
    setIsEditing(true);
    onEditRequestHandled();
  }, [editRequest, name, onEditRequestHandled]);

  useEffect(() => {
    if (!isEditing) return;
    inputRef.current?.focus();
    inputRef.current?.select();
  }, [isEditing]);

  const cancel = () => {
    setDraft(name);
    setIsEditing(false);
  };

  const save = async () => {
    const trimmed = draft.trim();
    if (connectionId === undefined || !writesAllowed || trimmed === "" || trimmed === name) {
      cancel();
      return;
    }
    try {
      await saveSettings({ connectionId, displayName: trimmed }).unwrap();
      notify.success(t("Name saved"));
      setIsEditing(false);
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The name could not be saved")));
    }
  };

  if (isEditing) {
    return (
      <form
        className="flex w-full min-w-0 flex-wrap items-center gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          event.stopPropagation();
          void save();
        }}
      >
        <Input
          ref={inputRef}
          value={draft}
          onChange={(event) => setDraft(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Escape") {
              event.stopPropagation();
              cancel();
            }
          }}
          maxLength={100}
          aria-label={t("Name", { context: "agent-connection" })}
          className={cn("min-w-40 flex-[1_1_12rem]", size === "md" ? "h-9" : "h-8")}
        />
        <Button type="submit" size="sm" disabled={!writesAllowed || saveState.isLoading}>
          {t("Save")}
        </Button>
        <Button type="button" size="sm" variant="ghost" onClick={cancel} disabled={saveState.isLoading}>
          {t("Cancel")}
        </Button>
      </form>
    );
  }

  return (
    <div className={cn("flex min-w-0 items-center", size === "lg" ? "gap-3" : "gap-1")}>
      <span className={cn("truncate", size === "lg" ? "text-2xl font-bold tracking-tight" : "font-semibold", size === "md" && "text-base", size === "sm" && "text-sm")}>{name}</span>
      {canRename && size === "lg" && (
        <Button
          type="button"
          variant="ghost"
          size="sm"
          className="h-7 shrink-0 gap-1.5 px-2 font-semibold"
          onClick={() => {
            setDraft(name);
            setIsEditing(true);
          }}
          disabled={!writesAllowed}
          aria-label={t("Rename %name%", { replacements: { name } })}
        >
          <Pencil aria-hidden className="size-3.5" />
          {t("Rename", { context: "agent-connection-account" })}
        </Button>
      )}
      {canRename && size !== "lg" && (
        <Button
          type="button"
          variant="ghost"
          size="icon-sm"
          className="size-7 shrink-0 text-muted-foreground"
          onClick={() => {
            setDraft(name);
            setIsEditing(true);
          }}
          disabled={!writesAllowed}
          aria-label={t("Rename %name%", { replacements: { name } })}
        >
          <Pencil className="size-3.5" />
        </Button>
      )}
    </div>
  );
};

export interface AgentConnectionActionHandlers {
  onChangeLevels: () => void;
  onChangeSharing: () => void;
  onRename: () => void;
  /** Left out where the connection cannot be renewed here (only an OAuth provider connects again from the browser). */
  onReconnect?: () => void;
  /** Left out where the connection carries no drive (no capability FILES) or the host has no drive routes. */
  onOpenDrives?: () => void;
  /** The channels and people of the agent's Slack bot (since 0.32.0); left out for any other connection or without the routes. */
  onOpenChannels?: () => void;
  /** The mail signatures of the connection (since 0.43.0); left out for a connection without mail or without the routes. */
  onOpenSignature?: () => void;
  onDisconnect: () => void;
}

interface AgentConnectionActionsMenuProps extends AgentConnectionActionHandlers {
  name: string;
}

/**
 * The actions of one connection: change levels, sharing, drives and folders, rename, reconnect, and disconnect last
 * (destructive, confirmed). One ghost "…" button on the tile and in the table row.
 */
export const AgentConnectionActionsMenu = ({ name, onChangeLevels, onChangeSharing, onRename, onReconnect, onOpenDrives, onOpenChannels, onOpenSignature, onDisconnect }: AgentConnectionActionsMenuProps) => {
  const { t } = useTranslate();
  const { writesAllowed } = useAgentConnectionsContext();
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon-sm" aria-label={t("Actions for %name%", { replacements: { name } })} data-testid="agent-connection-actions">
          <MoreHorizontal />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="min-w-56">
        <DropdownMenuItem onSelect={onChangeLevels} disabled={!writesAllowed}>
          <SlidersHorizontal aria-hidden />
          {t("Change levels")}
        </DropdownMenuItem>
        <DropdownMenuItem onSelect={onChangeSharing} disabled={!writesAllowed}>
          <Users aria-hidden />
          {t("Sharing", { context: "agent-connection" })}
        </DropdownMenuItem>
        {onOpenChannels && (
          <DropdownMenuItem onSelect={onOpenChannels}>
            <Hash aria-hidden />
            {t("Manage channels", { context: "agent-connection-slack" })}
          </DropdownMenuItem>
        )}
        {onOpenDrives && (
          <DropdownMenuItem onSelect={onOpenDrives}>
            <FolderTree aria-hidden />
            {t("Drives and folders", { context: "agent-connection" })}
          </DropdownMenuItem>
        )}
        {onOpenSignature && (
          <DropdownMenuItem onSelect={onOpenSignature}>
            <Signature aria-hidden />
            {t("Signature", { context: "mail-signature" })}
          </DropdownMenuItem>
        )}
        <DropdownMenuItem onSelect={onRename} disabled={!writesAllowed}>
          <Pencil aria-hidden />
          {t("Rename", { context: "agent-connection" })}
        </DropdownMenuItem>
        {onReconnect && (
          <DropdownMenuItem onSelect={onReconnect} disabled={!writesAllowed}>
            <RefreshCw aria-hidden />
            {t("Reconnect")}
          </DropdownMenuItem>
        )}
        <DropdownMenuSeparator />
        <DropdownMenuItem variant="destructive" onSelect={onDisconnect} disabled={!writesAllowed}>
          <Unplug aria-hidden />
          {t("Disconnect", { context: "agent-connection" })}
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
};

/** The providers the add menu can offer: an OAuth account (Google), a mailbox (IMAP/SMTP), the agent's Slack bot. */
export type AgentConnectProvider = "GOOGLE" | "IMAP" | "SLACK";

export const AGENT_CONNECT_PROVIDERS: readonly AgentConnectProvider[] = ["GOOGLE", "IMAP", "SLACK"];

interface AddConnectionMenuProps {
  /** The providers the host offers here, in this order. */
  providers: readonly AgentConnectProvider[];
  /** The providers the server can connect here (`connectableProviders`). */
  connectableProviders: readonly string[];
  disabled: boolean;
  onChoose: (provider: AgentConnectProvider) => void;
  /** `sm` under the empty state and in a panel, default in a page header. */
  size?: "sm" | "default";
}

/**
 * "Account verbinden": the one primary action, a menu of the providers with their marks. Google and IMAP/SMTP connect an
 * account of the person; Slack is the agent's own bot (only with the system right). A provider the server cannot
 * connect here is shown but off.
 */
export const AddConnectionMenu = ({ providers, connectableProviders, disabled, onChoose, size = "default" }: AddConnectionMenuProps) => {
  const { t } = useTranslate();
  const { viewer, texts } = useAgentConnectionsContext();
  const entries = providers.flatMap((provider): { provider: AgentConnectProvider; label: string; description: string; available: boolean }[] => {
    if (provider === "GOOGLE") return [{ provider, label: "Google", description: t("Gmail, Calendar, Contacts, Drive"), available: connectableProviders.includes("GOOGLE") }];
    if (provider === "IMAP") return [{ provider, label: "IMAP / SMTP", description: t("Any other mailbox"), available: connectableProviders.includes("IMAP") }];
    return viewer.mayManageSystemConnections ? [{ provider, label: "Slack", description: t("%agentName%’s bot in your Slack", { replacements: { agentName: texts.agentName } }), available: true }] : [];
  });

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button size={size} disabled={disabled} data-testid="agent-connection-add">
          <Plus aria-hidden />
          {t("Connect account", { context: "agent-connection-account" })}
          <ChevronDown aria-hidden className="opacity-70" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-72">
        <DropdownMenuLabel className="text-xs text-muted-foreground">{t("New connection")}</DropdownMenuLabel>
        {entries.map((entry) => (
          <DropdownMenuItem key={entry.provider} disabled={!entry.available} onSelect={() => onChoose(entry.provider)} className="gap-3 py-2">
            <ProviderMark provider={entry.provider} size="sm" />
            <span className="min-w-0 flex-1">
              <span className="block font-semibold">{entry.label}</span>
              <span className="block truncate text-xs text-muted-foreground">{entry.available ? entry.description : t("Not set up on this server")}</span>
            </span>
          </DropdownMenuItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
};
