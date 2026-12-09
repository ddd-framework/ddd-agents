import { FormActions, FormDrawer, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, cn, Label, SegmentedControl, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Switch } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, ShieldAlert, Sparkles } from "lucide-react";
import { useEffect, useId, useMemo, useState } from "react";
import {
  AGENT_CONNECTION_CAPABILITY_CONTEXT,
  AGENT_CONNECTION_CAPABILITY_LABEL,
  AGENT_CONNECTION_LEVEL_CONTEXT,
  agentConnectionLevelLabelKeyOf,
  AGENT_CONNECTION_LEVELS,
  agentConnectionLevelRank,
  agentConnectionLevelsWithCeilingsOf,
  agentConnectionLevelToneClass,
  agentConnectionMainCapabilitiesIn,
  agentConnectionNameOf,
  agentConnectionVisibilityOf,
  isAgentConnectionConsentRequiredMessage,
  isAgentConnectionLevel,
  parseAgentConnectionLevels,
} from "./agent-connection-format";
import { AgentConnectionShareCapabilitiesField } from "./AgentConnectionShareCapabilitiesField";
import { useAgentConnectionLevelHelp, useAgentConnectionsContext, useAgentConnectionVisibilityOptions } from "./agent-connections-context";
import type { AgentConnectionCapability, AgentConnectionLevel, AgentConnectionMainArg, AgentConnectionSummary, AgentConnectionVisibility } from "./agent-connections-types";
import { CapabilityIcon, ProviderMark } from "./connection-logos";
import { useAgentConnect } from "./use-agent-connect";
import { wireElementsOf } from "../wire/admin-wire";

/** Stands in for the main-connection mutation of an api object without it (the switch is then not shown). */
const NO_SET_MAIN_MUTATION = (): readonly [(arg: AgentConnectionMainArg) => { unwrap: () => Promise<unknown> }, { isLoading: boolean }] =>
  [() => ({ unwrap: () => Promise.resolve(undefined) }), { isLoading: false }] as const;

/** The server refused a level whose scopes the provider has not granted. */
const isConsentRequired = (error: unknown): boolean => isAgentConnectionConsentRequiredMessage(toFormSubmitError(error, "").message);

interface AgentConnectionLevelsDrawerProps {
  /** The connection being edited, `null` = closed. */
  connection: AgentConnectionSummary | null;
  /**
   * A capability and level the agent suggests (a deep link from the chat): shown as a suggestion beside the saved
   * level, saved only with its own "Apply"; the choice keeps the saved level.
   */
  preset?: { capability: AgentConnectionCapability; level: AgentConnectionLevel } | null;
  onClose: () => void;
}

/**
 * "Change levels": per capability the level the agent works with (the order by power, each level includes the ones
 * before it; the line under the choice says what it allows), and who sees the connection. Only what changed is sent:
 * the visibility with `POST connections/{id}/settings`, each changed level with `POST connections/{id}/level`. On a
 * Google connection a level above the current grant is marked and saved through Google's consent ("Save and ask
 * Google").
 *
 * Opened with a suggestion, the row of its capability carries it: the saved level and the suggested one with its own
 * "Apply", which saves that one level at once (Google: through the consent when the grant does not cover it). A check
 * in the level list only ever marks the saved level; a chosen but unsaved level names the saved one beside it.
 */
export const AgentConnectionLevelsDrawer = ({ connection, preset = null, onClose }: AgentConnectionLevelsDrawerProps) => {
  const { t } = useTranslate();
  const { api, writesAllowed, sharedAgentSpaceId, texts } = useAgentConnectionsContext();
  const visibilityOptions = useAgentConnectionVisibilityOptions();
  const levelHelp = useAgentConnectionLevelHelp();
  const [saveSettings, settingsState] = api.useUpdateAgentConnectionSettingsMutation();
  const [saveLevel, levelState] = api.useSetAgentConnectionLevelMutation();
  // the main-connection switch needs the route (an api object a host builds itself may lack it) and the screen's space
  const useSetMain = api.useSetAgentConnectionMainMutation ?? NO_SET_MAIN_MUTATION;
  const [saveMain, mainState] = useSetMain();
  const switchIdPrefix = useId();
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const connect = useAgentConnect();
  const connectionId = connection?.connectionId;
  // What Google's current grant covers per capability (`grantedLevels`; Google only: a connect asks for read scopes, a
  // higher level needs a consent first).
  const isGoogle = connection?.provider === "GOOGLE";
  const { currentData: detail } = api.useAgentConnectionQuery({ connectionId: connectionId ?? 0 }, { skip: connectionId === undefined });
  const grantedLevelOf = useMemo(() => {
    const granted = new Map<string, AgentConnectionLevel>();
    for (const entry of detail?.grantedLevels ?? []) {
      if (entry.capability !== undefined && entry.level !== undefined && isAgentConnectionLevel(entry.level)) granted.set(entry.capability, entry.level);
    }
    return granted;
  }, [detail]);
  // What the application allows per capability (`allowedLevels`): a level above it is not offered.
  const allowedLevelOf = useMemo(() => {
    const allowed = new Map<string, AgentConnectionLevel>();
    for (const entry of wireElementsOf(detail?.allowedLevels)) {
      if (entry.capability !== undefined && entry.level !== undefined && isAgentConnectionLevel(entry.level)) allowed.set(entry.capability, entry.level);
    }
    return allowed;
  }, [detail]);
  const isAboveAllowed = (capability: AgentConnectionCapability, level: AgentConnectionLevel): boolean => {
    const allowed = allowedLevelOf.get(capability);
    return allowed !== undefined && agentConnectionLevelRank(level) > agentConnectionLevelRank(allowed);
  };
  /** The level needs Google's consent first: above what the grant covers (nothing granted = only OFF is free). */
  const needsConsent = (capability: AgentConnectionCapability, level: AgentConnectionLevel): boolean => {
    if (!isGoogle || detail === undefined || level === "OFF") return false;
    const granted = grantedLevelOf.get(capability);
    return granted === undefined || agentConnectionLevelRank(level) > agentConnectionLevelRank(granted);
  };

  const initialVisibility = agentConnectionVisibilityOf(connection);
  // The connection's capabilities, plus the preset's when the connection does not list it yet (a new capability: off).
  const initialLevels = useMemo(() => {
    const parsed = parseAgentConnectionLevels(connection?.levels);
    if (preset === null || parsed.some((entry) => entry.capability === preset.capability)) return parsed;
    return [...parsed, { capability: preset.capability, level: "OFF" as const }];
  }, [connection?.levels, preset]);
  const [visibility, setVisibility] = useState<AgentConnectionVisibility>(initialVisibility);
  const [sharedCapabilities, setSharedCapabilities] = useState<AgentConnectionCapability[]>([]);
  const [levels, setLevels] = useState<Partial<Record<AgentConnectionCapability, AgentConnectionLevel>>>({});
  const [isSuggestionApplied, setSuggestionApplied] = useState(false);

  useEffect(() => {
    if (connection === null) return;
    setVisibility(initialVisibility);
    setSharedCapabilities([]);
    setLevels(Object.fromEntries(initialLevels.map((entry) => [entry.capability, entry.level])));
    setSubmitError(null);
  }, [connection, initialVisibility, initialLevels]);
  // a new suggestion or connection shows the suggestion again
  // biome-ignore lint/correctness/useExhaustiveDependencies: the dependencies are the triggers
  useEffect(() => {
    setSuggestionApplied(false);
  }, [preset, connectionId]);

  const savedLevelOf = (capability: AgentConnectionCapability): AgentConnectionLevel => initialLevels.find((entry) => entry.capability === capability)?.level ?? "OFF";
  /** The suggestion while it is above the saved level and was not applied here. */
  const suggestion = preset !== null && !isSuggestionApplied && agentConnectionLevelRank(preset.level) > agentConnectionLevelRank(savedLevelOf(preset.capability)) ? preset : null;
  /** The suggestion the saved level already covers (an older chat button): the row says so instead of offering it. */
  const coveredSuggestion = preset !== null && !isSuggestionApplied && agentConnectionLevelRank(preset.level) <= agentConnectionLevelRank(savedLevelOf(preset.capability)) ? preset : null;

  const isSystemConnection = connection?.ownership === "AGENT_OWNED";
  const visibilityChanged = visibility !== initialVisibility;
  const changedLevels = initialLevels.filter((entry) => {
    const level = levels[entry.capability];
    return level !== undefined && level !== entry.level;
  });
  const isDirty = visibilityChanged || changedLevels.length > 0;
  // a share names what the space gets: nothing is ticked by default
  const isShareIncomplete = visibilityChanged && visibility === "AGENT_SPACE" && sharedCapabilities.length === 0;
  const consentLevels = changedLevels.flatMap((entry) => {
    const level = levels[entry.capability];
    return level !== undefined && needsConsent(entry.capability, level) ? [{ capability: entry.capability, level }] : [];
  });
  const isPending = settingsState.isLoading || levelState.isLoading || mainState.isLoading || connect.isPending;
  // the cap of each level here (the application's ceilings and the share's), and where the connection is the main one
  const ceilingOf = useMemo(() => new Map(agentConnectionLevelsWithCeilingsOf(connection).map((entry) => [entry.capability, entry.ceiling])), [connection]);
  const mainCapabilities = useMemo(() => (sharedAgentSpaceId === null ? [] : agentConnectionMainCapabilitiesIn(connection, sharedAgentSpaceId)), [connection, sharedAgentSpaceId]);
  const canChooseMain = api.useSetAgentConnectionMainMutation !== undefined && sharedAgentSpaceId !== null && initialVisibility === "AGENT_SPACE";

  /** Makes the connection the main one of a capability in the screen's space, or clears that; saved at once. */
  const toggleMain = async (capability: AgentConnectionCapability, isMain: boolean) => {
    if (connectionId === undefined || sharedAgentSpaceId === null || !writesAllowed) return;
    setSubmitError(null);
    try {
      await saveMain({ connectionId, agentSpaceId: sharedAgentSpaceId, capability, isMain }).unwrap();
      notify.success(isMain ? t("Now the main connection here", { context: "agent-connection-main" }) : t("No longer the main connection here", { context: "agent-connection-main" }));
    } catch (error) {
      const failure = toFormSubmitError(error, t("The main connection could not be changed", { context: "agent-connection-main" }));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };
  const levelLabel = (level: AgentConnectionLevel, capability?: string) => t(agentConnectionLevelLabelKeyOf(level, capability), { context: AGENT_CONNECTION_LEVEL_CONTEXT });

  /**
   * "Apply": saves the suggested level alone (`POST level`), or asks Google first when the grant does not cover it
   * (also when the server answers `consent_required:`). Other unsaved changes in the drawer stay as they are.
   */
  const applySuggestion = async () => {
    if (connectionId === undefined || suggestion === null || !writesAllowed) return;
    const request = { capability: suggestion.capability, level: suggestion.level };
    setSubmitError(null);
    try {
      if (needsConsent(request.capability, request.level)) {
        await connect.extend("GOOGLE", connectionId, [request]);
        return;
      }
      try {
        await saveLevel({ connectionId, ...request }).unwrap();
      } catch (error) {
        if (!isGoogle || !isConsentRequired(error)) throw error;
        await connect.extend("GOOGLE", connectionId, [request]);
        return;
      }
      setSuggestionApplied(true);
      setLevels((current) => ({ ...current, [request.capability]: request.level }));
      notify.success(t("Level saved", { context: "agent-connection" }));
    } catch (error) {
      const failure = toFormSubmitError(error, t("The level could not be saved"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  /**
   * Saves in this order: the visibility, the levels the grant covers (`POST level`), then, when a level needs more
   * scopes, Google's consent for those (`POST oauth/google/start` with `connectionId` + `requestedLevels`; the browser
   * leaves, the callback sets them). A level the server refuses with `consent_required:` (the grant changed since the
   * drawer read it) joins the consent.
   */
  const handleSubmit = async () => {
    if (connectionId === undefined || !writesAllowed || !isDirty || isShareIncomplete) return;
    setSubmitError(null);
    try {
      if (visibilityChanged) {
        await saveSettings({
          connectionId,
          visibility,
          targetAgentSpaceId: visibility === "AGENT_SPACE" ? sharedAgentSpaceId : null,
          sharedCapabilities: visibility === "AGENT_SPACE" ? sharedCapabilities : null,
        }).unwrap();
      }
      const toConsent = [...consentLevels];
      for (const entry of changedLevels) {
        const level = levels[entry.capability];
        if (level === undefined || toConsent.some((consent) => consent.capability === entry.capability)) continue;
        try {
          await saveLevel({ connectionId, capability: entry.capability, level }).unwrap();
        } catch (error) {
          if (!isGoogle || !isConsentRequired(error)) throw error;
          toConsent.push({ capability: entry.capability, level });
        }
      }
      if (toConsent.length > 0) {
        await connect.extend("GOOGLE", connectionId, toConsent);
        return;
      }
      notify.success(t("Connection saved"));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("The connection could not be saved"));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  const name = agentConnectionNameOf(connection);
  const consentNote = (
    <p className="flex items-center gap-1.5 text-xs font-medium text-warning">
      <ShieldAlert aria-hidden className="size-3.5 shrink-0" />
      {t("Needs your consent at Google")}
    </p>
  );

  return (
    <FormDrawer
      open={connection !== null}
      onClose={onClose}
      title={
        <span className="flex items-center gap-3">
          <ProviderMark provider={connection?.provider} size="sm" />
          <span className="min-w-0">
            <span className="block">{t("Change levels")}</span>
            <span className="block truncate text-sm font-normal text-muted-foreground">{[name, connection?.externalAddress].filter(Boolean).join(" · ")}</span>
          </span>
        </span>
      }
    >
      <form
        className="space-y-5"
        onSubmit={(event) => {
          event.preventDefault();
          event.stopPropagation();
          void handleSubmit();
        }}
      >
        <FormErrors error={submitError} />
        <ul className="divide-y">
          {initialLevels.map((entry) => {
            const level = levels[entry.capability] ?? entry.level;
            const savedLevel = entry.level;
            const rowSuggestion = suggestion?.capability === entry.capability ? suggestion : null;
            const capabilityLabel = t(AGENT_CONNECTION_CAPABILITY_LABEL[entry.capability], { context: AGENT_CONNECTION_CAPABILITY_CONTEXT });
            return (
              <li
                key={entry.capability}
                className={cn("grid gap-2 py-4 first:pt-0 sm:grid-cols-[9rem_1fr] sm:items-start", rowSuggestion !== null && "rounded-lg bg-brand-light/40 px-2 first:pt-4")}
                data-suggestion={rowSuggestion !== null ? "" : undefined}
              >
                <span className="flex items-center gap-2 pt-2 font-semibold">
                  <CapabilityIcon provider={connection?.provider} capability={entry.capability} />
                  {capabilityLabel}
                </span>
                <div className="space-y-1.5">
                  <Select
                    name={`level-${entry.capability}`}
                    value={level}
                    onValueChange={(value) => {
                      if (isAgentConnectionLevel(value)) setLevels((current) => ({ ...current, [entry.capability]: value }));
                    }}
                  >
                    <SelectTrigger className="w-full" aria-label={capabilityLabel}>
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      {AGENT_CONNECTION_LEVELS.map((option) => (
                        <SelectItem
                          key={option}
                          value={option}
                          disabled={option !== savedLevel && isAboveAllowed(entry.capability, option)}
                          className={option !== savedLevel ? "[&>[data-slot=select-item-indicator]]:hidden" : undefined}
                        >
                          {levelLabel(option, entry.capability)}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  <p className="text-xs text-muted-foreground">{levelHelp(level)}</p>
                  {ceilingOf.get(entry.capability) !== undefined && ceilingOf.get(entry.capability) !== savedLevel && agentConnectionLevelRank(ceilingOf.get(entry.capability) ?? "OFF") < agentConnectionLevelRank(savedLevel) && (
                    <p className="text-xs text-muted-foreground" data-testid="connection-level-ceiling">
                      {t("At most: %level%", { context: "agent-connection-level-ceiling", replacements: { level: levelLabel(ceilingOf.get(entry.capability) ?? "OFF", entry.capability) } })}
                    </p>
                  )}
                  {canChooseMain && savedLevel !== "OFF" && (
                    <div className="flex items-center gap-2 pt-1">
                      <Switch
                        id={`${switchIdPrefix}-main-${entry.capability}`}
                        checked={mainCapabilities.includes(entry.capability)}
                        onCheckedChange={(isChecked) => void toggleMain(entry.capability, isChecked)}
                        disabled={!writesAllowed || isPending}
                        data-testid="connection-main-switch"
                      />
                      <Label htmlFor={`${switchIdPrefix}-main-${entry.capability}`} className="text-xs font-normal">
                        {t("Main connection for %capability% here", { context: "agent-connection-main", replacements: { capability: capabilityLabel } })}
                      </Label>
                    </div>
                  )}
                  {level !== savedLevel && (
                    <p className="text-xs text-muted-foreground" data-testid="connection-level-current">
                      {t("Current: %level%", { context: "agent-connection-level", replacements: { level: levelLabel(savedLevel, entry.capability) } })}
                    </p>
                  )}
                  {needsConsent(entry.capability, level) && consentNote}
                  {coveredSuggestion?.capability === entry.capability && (
                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground" data-testid="connection-level-suggestion-covered">
                      <Check aria-hidden className="size-3.5 shrink-0 text-success" />
                      {t("%agentName%'s suggestion (%level%) is already covered.", {
                        context: "agent-connection-level",
                        replacements: { agentName: texts.agentName, level: levelLabel(coveredSuggestion.level) },
                      })}
                    </p>
                  )}
                  {rowSuggestion !== null && (
                    <div className="mt-3 space-y-2 rounded-lg border border-brand-emphasis/50 bg-card p-3" data-testid="connection-level-suggestion">
                      <p className="flex items-center gap-1.5 text-sm">
                        <Sparkles aria-hidden className="size-4 shrink-0 text-brand-emphasis" />
                        <span>
                          {t("Suggestion", { context: "agent-connection-level" })}: <span className={cn("font-semibold", agentConnectionLevelToneClass(rowSuggestion.level))}>{levelLabel(rowSuggestion.level)}</span>
                        </span>
                      </p>
                      <p className="text-xs text-muted-foreground">{levelHelp(rowSuggestion.level)}</p>
                      <p className="text-xs text-muted-foreground">{t("Current: %level%", { context: "agent-connection-level", replacements: { level: levelLabel(savedLevel, entry.capability) } })}</p>
                      {needsConsent(rowSuggestion.capability, rowSuggestion.level) && consentNote}
                      <Button type="button" size="sm" onClick={() => void applySuggestion()} disabled={!writesAllowed || isPending} data-testid="connection-level-suggestion-apply">
                        {needsConsent(rowSuggestion.capability, rowSuggestion.level) ? t("Apply and ask Google", { context: "agent-connection-suggestion" }) : t("Apply", { context: "agent-connection-suggestion" })}
                      </Button>
                    </div>
                  )}
                </div>
              </li>
            );
          })}
        </ul>
        <div className="grid gap-2 border-t pt-4 sm:grid-cols-[9rem_1fr] sm:items-start">
          <span className="pt-2 font-semibold">{t("Visible to", { context: "agent-connection" })}</span>
          <div className="space-y-1.5">
            <SegmentedControl
              aria-label={t("Visible to", { context: "agent-connection" })}
              value={visibility}
              onValueChange={setVisibility}
              options={visibilityOptions.map((option) => {
                if (option.value === "OWNER_ONLY" && isSystemConnection) return { ...option, disabled: true };
                if (option.value === "AGENT_SPACE" && sharedAgentSpaceId === null) return { ...option, disabled: true };
                return option;
              })}
              height={36}
            />
            <p className="text-xs text-muted-foreground">{texts.sharedVisibilityHelp}</p>
            {connection !== null && visibilityChanged && visibility === "AGENT_SPACE" && (
              <AgentConnectionShareCapabilitiesField connection={connection} selectedCapabilities={sharedCapabilities} onSelectedCapabilitiesChange={setSharedCapabilities} />
            )}
          </div>
        </div>
        <FormActions
          isDirty={isDirty}
          secondary={
            <Button type="button" variant="outline" onClick={onClose} disabled={isPending}>
              {t("Cancel")}
            </Button>
          }
          primary={
            <Button type="submit" disabled={!writesAllowed || !isDirty || isShareIncomplete || isPending}>
              {isPending ? t("Saving…") : consentLevels.length > 0 ? t("Save and ask Google") : t("Save")}
            </Button>
          }
        />
      </form>
    </FormDrawer>
  );
};
