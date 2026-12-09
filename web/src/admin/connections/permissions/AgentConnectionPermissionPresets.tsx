import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, Check, CircleCheck, Lock, Minus, Settings2 } from "lucide-react";
import type { ReactNode } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import type { AgentConnectionCapability, AgentConnectionPurpose, AgentConnectionPurposePreset } from "../agent-connections-types";
import { CapabilityIcon } from "../connection-logos";
import { AGENT_CONNECTION_PRESET_MAIN_LABEL, AGENT_CONNECTION_PRESET_PLACES_LABEL, AGENT_CONNECTION_PURPOSE_CHOICE } from "./agent-connection-permissions-format";
import { PermissionsViewHeader } from "./AgentConnectionPermissionProfileView";
import { PermissionLevelChip, PurposeChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/** The capabilities a preset sets, in the order of the profile. */
const PRESET_CAPABILITIES: readonly AgentConnectionCapability[] = ["MAIL", "CALENDAR", "CONTACTS", "FILES", "CHAT"];

const isKnownPurpose = (purpose: string | undefined): purpose is AgentConnectionPurpose => purpose === "PERSONAL" || purpose === "AGENT" || purpose === "TEAM";

/** The order of the cards: the agent's own account first, the standard way for spaces and channels. */
const PRESET_ORDER: readonly AgentConnectionPurpose[] = ["AGENT", "PERSONAL", "TEAM"];

/** The three facts below the cards: when a preset applies, what it cannot do, where it is kept. */
const PRESET_FACTS: readonly { id: string; icon: typeof Check; title: string; items: readonly string[] }[] = [
  {
    id: "applies",
    icon: CircleCheck,
    title: m("When a preset applies", { context: "agent-connection-presets" }),
    items: [m("When connecting, after your choice “What is this account for?”", { context: "agent-connection-presets" }), m("When the purpose changes, never silently: you confirm every line", { context: "agent-connection-presets" }), m("In the profile: “Reset to the preset”", { context: "agent-connection-presets" })],
  },
  {
    id: "cannot",
    icon: Lock,
    title: m("What it cannot do", { context: "agent-connection-presets" }),
    items: [m("Raise above the ceiling of the application", { context: "agent-connection-presets" }), m("Allow more than the provider consented to", { context: "agent-connection-presets" }), m("Change existing profiles when the preset is adjusted later", { context: "agent-connection-presets" })],
  },
  {
    id: "kept",
    icon: Settings2,
    title: m("Where it is kept", { context: "agent-connection-presets" }),
    items: [m("The values belong to the application (configuration); the package brings a default", { context: "agent-connection-presets" }), m("The profile remembers its preset and shows every deviation", { context: "agent-connection-presets" })],
  },
];

/**
 * The presets of the purposes, read-only: three cards (the agent's own account first, marked as the standard
 * way for spaces and channels), each with the level every capability starts with, where the connection is released,
 * whether a release follows the connection, who approves, whether it becomes the main connection and whether its owner
 * may ask for one step; below them what a preset is: when it applies, what it cannot do, where it is kept. A purpose
 * sets these once, when it is chosen; every line can be changed afterwards in the profile.
 */
export const AgentConnectionPermissionPresets = () => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, approverLabel } = usePermissionWords();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const query = permissionsApi.usePresetsQuery();
  const presets = wireElementsOf(query.data?.presets)
    .filter((preset) => isKnownPurpose(preset.purpose))
    .sort((first, second) => PRESET_ORDER.indexOf(first.purpose as AgentConnectionPurpose) - PRESET_ORDER.indexOf(second.purpose as AgentConnectionPurpose));

  const yesNo = (value: boolean | undefined): ReactNode =>
    value === true ? (
      <span className="inline-flex items-center gap-1 text-sm font-semibold text-success">
        <Check aria-hidden className="size-3.5" />
        {t("yes", { context: "agent-connection-presets" })}
      </span>
    ) : (
      <span className="inline-flex items-center gap-1 text-sm text-muted-foreground">
        <Minus aria-hidden className="size-3.5" />
        {t("no", { context: "agent-connection-presets" })}
      </span>
    );
  const levelOf = (preset: AgentConnectionPurposePreset, capability: string): string | null => wireElementsOf(preset.levels).find((entry) => entry.capability === capability)?.level ?? null;
  const lines: { id: string; label: ReactNode; valueOf: (preset: AgentConnectionPurposePreset) => ReactNode }[] = [
    ...PRESET_CAPABILITIES.map((capability) => ({
      id: capability,
      label: (
        <span className="inline-flex items-center gap-2">
          <CapabilityIcon provider={null} capability={capability} />
          {capabilityLabel(capability)}
        </span>
      ),
      valueOf: (preset: AgentConnectionPurposePreset) => <PermissionLevelChip level={levelOf(preset, capability)} capability={capability} size="sm" />,
    })),
    {
      id: "places",
      label: t("Released to", { context: "agent-connection-presets" }),
      valueOf: (preset) => <span className="text-sm">{t(AGENT_CONNECTION_PRESET_PLACES_LABEL[preset.places ?? ""] ?? preset.places ?? "—", { context: "agent-connection-presets" })}</span>,
    },
    { id: "follows", label: t("Release follows the connection", { context: "agent-connection-presets" }), valueOf: (preset) => yesNo(preset.releaseFollowsConnection) },
    { id: "approver", label: t("Who approves", { context: "agent-connection-presets" }), valueOf: (preset) => <span className="text-sm">{approverLabel(preset.approverRule ?? null)}</span> },
    {
      id: "main",
      label: t("Becomes the main connection", { context: "agent-connection-presets" }),
      valueOf: (preset) => <span className="text-sm">{t(AGENT_CONNECTION_PRESET_MAIN_LABEL[preset.becomesMain ?? ""] ?? preset.becomesMain ?? "—", { context: "agent-connection-presets", replacements: { agentName } })}</span>,
    },
    { id: "ownerRequest", label: t("On the owner's request", { context: "agent-connection-presets" }), valueOf: (preset) => yesNo(preset.ownerRequestAllowed) },
  ];

  /** What a purpose is: its title, its chip (the agent's own account marked as the standard way) and one sentence. */
  const presetHead = (purpose: AgentConnectionPurpose) => (
    <span className="grid justify-items-start gap-1.5">
      <b className="text-base text-foreground">{t(AGENT_CONNECTION_PURPOSE_CHOICE[purpose].title, { context: "agent-connection-purpose", replacements: { agentName } })}</b>
      <span className="flex flex-wrap items-center gap-2">
        <PurposeChip purpose={purpose} isConfirmed />
        {purpose === "AGENT" && <span className="text-xs font-semibold text-brand-ink">{t("the standard way for spaces and channels", { context: "agent-connection-presets" })}</span>}
      </span>
      <span className="text-sm text-muted-foreground">{t(AGENT_CONNECTION_PURPOSE_CHOICE[purpose].text, { context: "agent-connection-purpose", replacements: { agentName } })}</span>
    </span>
  );

  return (
    <div className="grid gap-4" data-testid="agent-connection-permission-presets">
      <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(null)} className="-ml-2 w-fit">
        <ArrowLeft aria-hidden />
        {t("Connections")}
      </Button>
      <PermissionsViewHeader
        title={t("Presets of the purposes", { context: "agent-connection-presets" })}
        description={t("What a purpose sets once when you choose it. Afterwards you change every line in the profile of the connection.", { context: "agent-connection-presets" })}
        actions={
          <span className="inline-flex h-7 items-center gap-1.5 rounded-full bg-muted px-3 text-xs font-semibold">
            <Lock aria-hidden className="size-3.5" />
            {t("View only", { context: "agent-connection-permissions" })}
          </span>
        }
      />
      {query.isError && <StatusCallout tone="destructive" title={toFormSubmitError(query.error, t("The presets could not be loaded", { context: "agent-connection-presets" })).message} />}
      {query.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
      {presets.length > 0 && (
        <ul className="grid gap-3 md:grid-cols-3" data-testid="permission-presets-cards">
          {presets.map((preset) => (
            <li
              key={preset.purpose}
              className={cn("grid content-start gap-3 rounded-2xl border bg-card p-4", preset.purpose === "AGENT" && "border-brand-ink/40 ring-1 ring-brand-ink/20")}
              data-purpose={preset.purpose}
            >
              {presetHead(preset.purpose as AgentConnectionPurpose)}
              <dl className="grid grid-cols-[minmax(0,1fr)_minmax(min-content,1fr)] items-center gap-x-3 gap-y-2 border-t pt-3 text-sm">
                {lines.map((line) => [
                  <dt key={`${line.id}-label`} className="text-muted-foreground" data-preset-line={line.id}>
                    {line.label}
                  </dt>,
                  <dd key={`${line.id}-value`} className="min-w-0 font-semibold" data-preset-value={line.id}>
                    {line.valueOf(preset)}
                  </dd>,
                ])}
              </dl>
            </li>
          ))}
        </ul>
      )}
      {presets.length > 0 && (
        <ul className="grid gap-3 md:grid-cols-3" data-testid="permission-presets-facts">
          {PRESET_FACTS.map((fact) => (
            <li key={fact.id} className="grid content-start gap-2 rounded-2xl border bg-card p-4" data-preset-fact={fact.id}>
              <h3 className="inline-flex items-center gap-2 text-sm font-bold">
                <fact.icon aria-hidden className="size-4 text-muted-foreground" />
                {t(fact.title, { context: "agent-connection-presets" })}
              </h3>
              <ul className="grid list-disc gap-1 pl-5 text-sm text-muted-foreground">
                {fact.items.map((item) => (
                  <li key={item}>{t(item, { context: "agent-connection-presets" })}</li>
                ))}
              </ul>
            </li>
          ))}
        </ul>
      )}
      {query.isSuccess && presets.length === 0 && <p className="text-sm text-muted-foreground">{t("No presets.", { context: "agent-connection-presets" })}</p>}
    </div>
  );
};
