import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Checkbox, Label, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, Info, X } from "lucide-react";
import { type ReactNode, useId, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { AGENT_CONNECTION_CAPABILITIES } from "../agent-connection-format";
import type { AgentConnectionPermissionProfile } from "../agent-connections-types";
import { ProviderMark } from "../connection-logos";
import {
  AGENT_CONNECTION_COMPARE_MAXIMUM,
  AGENT_CONNECTION_PURPOSE_CHOICE,
  agentConnectionCellOf,
  agentConnectionMainMarksOf,
  agentConnectionPlacesOf,
  agentConnectionRowOf,
  isAgentConnectionPurpose,
} from "./agent-connection-permissions-format";
import { PermissionsViewHeader } from "./AgentConnectionPermissionProfileView";
import { PermissionLevelChip, PlaceChips, PurposeChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/** One line of the comparison: a label, one value per profile, and a key per value to tell whether they differ. */
interface ComparisonLine {
  id: string;
  label: ReactNode;
  values: { key: string; content: ReactNode }[];
}

/**
 * Two to four connections side by side, from the profiles (`GET …/permissions?connectionIds=`): what each is
 * for, where the agent may use it, who approves, who can have the agent read in it, what it is taken first for, the
 * owner's per-request path, and per capability the connection's level with what holds in each space. "Only
 * differences" hides the lines where all agree. The selection is the address (`?compare=1,2`).
 */
export const AgentConnectionPermissionsComparison = ({ connectionIds }: { connectionIds: readonly number[] }) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, approverLabel, purposeLabel } = usePermissionWords();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const checkboxId = useId();
  const [isOnlyDifferences, setOnlyDifferences] = useState(false);
  const allProfiles = permissionsApi.usePermissionsQuery();
  const compared = permissionsApi.usePermissionsQuery({ connectionIds: [...connectionIds] });
  const profiles = connectionIds.map((connectionId) => wireElementsOf(compared.data?.profiles).find((profile) => profile.agentConnectionId === connectionId)).filter((profile): profile is AgentConnectionPermissionProfile => profile !== undefined);
  const candidates = wireElementsOf(allProfiles.data?.profiles).filter((profile) => !connectionIds.includes(profile.agentConnectionId));
  const setIds = (ids: number[]) => navigation.navigate({ view: "compare", connectionIds: ids });

  const spacesOf = (profile: AgentConnectionPermissionProfile) => agentConnectionPlacesOf(profile).filter((place) => place.kind === "AGENT_SPACE" && (place.mode === "FOLLOWS" || place.mode === "LIMITED"));
  const readersOf = (profile: AgentConnectionPermissionProfile): string => {
    const spaces = spacesOf(profile);
    if (spaces.length > 0) return t("everyone in %spaces%", { context: "agent-connection-permissions", replacements: { spaces: spaces.map((place) => place.label ?? "").join(", ") } });
    if (profile.ownerAccountId == null) return t("nobody yet", { context: "agent-connection-permissions" });
    return profile.isViewerOwner === true ? t("only you", { context: "agent-connection-owner-request" }) : t("only %owner%", { context: "agent-connection-permissions", replacements: { owner: profile.ownerLabel ?? "" } });
  };
  const ownerRequestOf = (profile: AgentConnectionPermissionProfile): string =>
    profile.isOwnerRequestAvailable !== true
      ? t("only for personal accounts", { context: "agent-connection-owner-request" })
      : profile.isOwnerRequestAllowed === true
        ? t("yes, only the owner, one step at a time", { context: "agent-connection-owner-request" })
        : t("off", { context: "agent-connection-switch" });
  const mainOf = (profile: AgentConnectionPermissionProfile): string => {
    const marks = agentConnectionMainMarksOf(profile);
    return marks.length === 0 ? t("nothing", { context: "agent-connection-permissions" }) : marks.map((mark) => t("%capability% in %place%", { context: "agent-connection-permissions", replacements: { capability: capabilityLabel(mark.capability), place: mark.place.label ?? "" } })).join(", ");
  };

  const profileLines: ComparisonLine[] = [
    {
      id: "purpose",
      label: t("What for (your choice)", { context: "agent-connection-permissions" }),
      values: profiles.map((profile) => ({
        key: String(profile.purpose ?? ""),
        content: (
          <span className="grid justify-items-start gap-1">
            <PurposeChip purpose={profile.purpose} isConfirmed={profile.isPurposeConfirmed !== false} className="h-auto max-w-full text-left whitespace-normal" />
            {isAgentConnectionPurpose(profile.purpose) && (
              <span className="text-xs text-muted-foreground">{t(AGENT_CONNECTION_PURPOSE_CHOICE[profile.purpose].text, { context: "agent-connection-purpose", replacements: { agentName } })}</span>
            )}
          </span>
        ),
      })),
    },
    {
      id: "places",
      label: t("Where %agentName% may use it", { context: "agent-connection-permissions", replacements: { agentName } }),
      values: profiles.map((profile) => ({ key: agentConnectionPlacesOf(profile).map((place) => `${place.placeKey}:${place.mode}`).join("|"), content: <PlaceChips places={agentConnectionPlacesOf(profile)} /> })),
    },
    { id: "approver", label: t("Who approves", { context: "agent-connection-permissions" }), values: profiles.map((profile) => ({ key: String(profile.approverRule), content: <b>{approverLabel(profile.approverRule, profile)}</b> })) },
    {
      id: "readers",
      label: t("Who can have %agentName% read in it", { context: "agent-connection-permissions", replacements: { agentName } }),
      values: profiles.map((profile) => ({ key: readersOf(profile), content: readersOf(profile) })),
    },
    { id: "main", label: t("%agentName% takes it first for", { context: "agent-connection-permissions", replacements: { agentName } }), values: profiles.map((profile) => ({ key: mainOf(profile), content: mainOf(profile) })) },
    { id: "ownerRequest", label: t("On your explicit request", { context: "agent-connection-owner-request" }), values: profiles.map((profile) => ({ key: ownerRequestOf(profile), content: ownerRequestOf(profile) })) },
  ];
  const capabilities = AGENT_CONNECTION_CAPABILITIES.filter((capability) => profiles.some((profile) => agentConnectionRowOf(profile, capability) !== null));
  const capabilityLines: ComparisonLine[] = capabilities.map((capability) => ({
    id: capability,
    label: capabilityLabel(capability),
    values: profiles.map((profile) => {
      const row = agentConnectionRowOf(profile, capability);
      if (row === null) return { key: "-", content: <span className="text-xs text-muted-foreground">{t("not connected", { context: "agent-connection-permissions" })}</span> };
      const spaces = agentConnectionPlacesOf(profile).filter((place) => place.kind === "AGENT_SPACE");
      const spaceLevels = spaces.map((place) => ({ place, level: agentConnectionCellOf(row, place.placeKey ?? "")?.effectiveLevel ?? null }));
      return {
        key: `${row.ownLevel}|${spaceLevels.map((entry) => `${entry.place.placeKey}:${entry.level}`).join("|")}`,
        content: (
          <span className="grid justify-items-start gap-1">
            <PermissionLevelChip level={row.ownLevel} capability={capability} />
            {spaceLevels.map((entry) => (
              <span key={entry.place.placeKey} className="text-xs text-muted-foreground">
                {entry.place.label}:{" "}
                <b className="text-foreground">{entry.level == null ? t("does not apply", { context: "agent-connection-permissions" }) : entry.level === "OFF" ? t("not released", { context: "agent-connection-place-mode" }) : <PermissionLevelChip level={entry.level} capability={capability} size="sm" />}</b>
              </span>
            ))}
          </span>
        ),
      };
    }),
  }));
  const differs = (line: ComparisonLine) => new Set(line.values.map((value) => value.key)).size > 1;
  const shown = (lines: ComparisonLine[]) => (isOnlyDifferences ? lines.filter(differs) : lines);
  const columns = `minmax(9rem,12rem) repeat(${Math.max(1, profiles.length)}, minmax(12rem,1fr))`;

  const section = (title: string, lines: ComparisonLine[]) => [
    <div key={`${title}-head`} role="row" className="col-span-full bg-muted/50 px-3.5 py-1.5 text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
      {title}
    </div>,
    ...shown(lines).map((line) => (
      <div key={line.id} role="row" className="contents" data-comparison-line={line.id} data-differs={differs(line) ? "" : undefined}>
        <div role="rowheader" className="border-b px-3.5 py-2.5 text-sm font-semibold">
          {line.label}
        </div>
        {line.values.map((value, index) => (
          <div key={index} role="cell" className="border-b px-3.5 py-2.5 text-sm">
            {value.content}
          </div>
        ))}
      </div>
    )),
  ];

  return (
    <div className="grid gap-4" data-testid="agent-connection-permissions-comparison">
      <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(null)} className="-ml-2 w-fit">
        <ArrowLeft aria-hidden />
        {t("Connections")}
      </Button>
      <PermissionsViewHeader
        title={t("Compare connections", { context: "agent-connection-permissions" })}
        description={t("The same capability, different accounts: side by side you see where %agentName% may do much and where little.", { context: "agent-connection-permissions", replacements: { agentName } })}
      />
      <div className="flex flex-wrap items-center gap-2">
        {profiles.map((profile) => (
          <span key={profile.agentConnectionId} className="inline-flex h-8 items-center gap-1.5 rounded-full bg-brand-light pr-1 pl-3 text-sm font-semibold text-brand-ink">
            {profile.label}
            <Button type="button" variant="ghost" size="icon" className="size-6 rounded-full" onClick={() => setIds(connectionIds.filter((id) => id !== profile.agentConnectionId))} aria-label={t("Remove %name%", { context: "agent-connection-permissions", replacements: { name: profile.label ?? "" } })}>
              <X aria-hidden className="size-3.5" />
            </Button>
          </span>
        ))}
        {connectionIds.length < AGENT_CONNECTION_COMPARE_MAXIMUM && candidates.length > 0 && (
          <Select value="" onValueChange={(value) => setIds([...connectionIds, Number(value)])}>
            <SelectTrigger className="h-8 w-56" aria-label={t("Add a connection", { context: "agent-connection-permissions" })}>
              <SelectValue placeholder={t("+ Connection", { context: "agent-connection-permissions" })} />
            </SelectTrigger>
            <SelectContent>
              {candidates.map((profile) => (
                <SelectItem key={profile.agentConnectionId} value={String(profile.agentConnectionId)}>
                  {profile.label} · {purposeLabel(profile.purpose)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        <span className="grow" />
        <span className="flex items-center gap-2">
          <Checkbox id={checkboxId} checked={isOnlyDifferences} onCheckedChange={(checked) => setOnlyDifferences(checked === true)} />
          <Label htmlFor={checkboxId} className="text-sm font-normal">
            {t("Only differences", { context: "agent-connection-permissions" })}
          </Label>
        </span>
      </div>
      {compared.isError && <StatusCallout tone="destructive" title={toFormSubmitError(compared.error, t("The permissions could not be loaded", { context: "agent-connection-permissions" })).message} />}
      {compared.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
      {profiles.length === 1 && <StatusCallout tone="info" title={t("Add a second connection to compare.", { context: "agent-connection-permissions" })} />}
      {profiles.length > 0 && (
        <div className="overflow-x-auto rounded-2xl border bg-card">
          <div role="table" aria-label={t("Compare connections", { context: "agent-connection-permissions" })} className="grid" style={{ gridTemplateColumns: columns, minWidth: `${9 + 12 * Math.max(1, profiles.length)}rem` }}>
            <div role="row" className="contents">
              <div role="columnheader" className="border-b bg-muted/30" />
              {profiles.map((profile) => (
                <div role="columnheader" key={profile.agentConnectionId} className="grid gap-1 border-b bg-muted/30 px-3.5 py-2.5">
                  <button type="button" className="flex items-center gap-2 text-left text-[15px] font-bold hover:underline" onClick={() => navigation.navigate({ view: "profile", connectionId: profile.agentConnectionId, cell: null })}>
                    <ProviderMark provider={profile.provider} size="sm" />
                    {profile.label}
                  </button>
                  <span className="text-xs text-muted-foreground">{profile.externalAddress}</span>
                </div>
              ))}
            </div>
            {section(t("The profile", { context: "agent-connection-permissions" }), profileLines)}
            {section(t("Capabilities: level of the connection, below it what holds in the spaces", { context: "agent-connection-permissions" }), capabilityLines)}
          </div>
        </div>
      )}
      <div className="flex gap-2.5 rounded-xl bg-warning-soft px-3.5 py-3 text-sm">
        <Info aria-hidden className="mt-0.5 size-4 shrink-0" />
        <span>
          <b>{t("In short:", { context: "agent-connection-permissions" })}</b>{" "}
          {t("From a space or a channel %agentName% works with the account you set up for it. Your own account stays with you until you open it for a space. If a single mail should come from you, ask %agentName% yourself.", { context: "agent-connection-permissions", replacements: { agentName } })}
        </span>
      </div>
    </div>
  );
};
