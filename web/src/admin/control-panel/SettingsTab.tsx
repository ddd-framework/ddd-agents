import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell } from "@mgamadeus/ddd-admin-ui/list";
import { notify } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import {
  Badge,
  Button,
  Card,
  CardContent,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  Input,
  type PageLinkComponent,
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
  Skeleton,
  Switch,
} from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowRight, RotateCcw } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useState } from "react";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireCreatedTimeOf, wireElementsOf } from "../wire/admin-wire";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import type { AgentRuntimeSettingChange, AgentRuntimeSettingName, AgentRuntimeSettingsResponse } from "./agent-control-panel-types";
import {
  diffRuntimeSettings,
  isRuntimeSettingName,
  isRuntimeSettingSwitch,
  parseCompactionTriggerText,
  type RuntimeSettingChangeEntry,
  type RuntimeSettingsFormValues,
  runtimeSettingsFormValuesOf,
  type RuntimeSettingsProblem,
  runtimeSettingValueAsText,
  validateRuntimeSettings,
} from "./runtime-settings-form";

export interface SettingsTabProps {
  api: Pick<AgentControlPanelApi, "useRuntimeSettingsQuery" | "useUpdateRuntimeSettingsMutation">;
  /** False: the form is shown, the save is off. Default true. */
  writesAllowed?: boolean;
  /** Why writes are off, shown beside the save button; already translated. */
  writesBlockedReason?: ReactNode;
  linkComponent?: PageLinkComponent;
  buildAccountHref?: (accountId: number) => string | null;
  /** The host's display name of a model by its catalog name; null = the catalog name. */
  describeModelName?: (modelName: string) => string | null;
  /** The host's words for the environment (its name and the server's English label); null = the label as sent. */
  describeEnvironment?: (environment: string, environmentLabel: string | null) => string | null;
}

/** The select value that stands for "uses the default" (a select cannot hold an empty value). */
const DEFAULT_OPTION = "__default__";

const SETTING_LABELS: Readonly<Record<AgentRuntimeSettingName, string>> = {
  defaultModelName: m("Default model"),
  defaultReasoningEffort: m("Default effort"),
  reasoningEffortCeiling: m("Effort ceiling"),
  compactionTriggerTokens: m("Compaction trigger"),
  storeRequestSnapshot: m("Store sent requests"),
  decisionModelEnabled: m("Decision model"),
};

const SETTING_HINTS: Readonly<Record<AgentRuntimeSettingName, string>> = {
  defaultModelName: m("The model a new conversation runs on, unless one was picked for it."),
  defaultReasoningEffort: m("The effort a model call is sent with when nothing raises it."),
  reasoningEffortCeiling: m("The highest effort a model call may be sent with."),
  compactionTriggerTokens: m("The size of the working context, in tokens, at which a conversation summarises its older turns."),
  storeRequestSnapshot: m("Every model call keeps the full request as sent and the raw answer of the model, for the debug view."),
  decisionModelEnabled: m("The small decisions before a turn (language, preloading a skill, a direct widget). Off switches every decision site off."),
};

const EFFORT_LABELS: Readonly<Record<string, string>> = {
  low: m("Low", { context: "agent-effort" }),
  medium: m("Medium", { context: "agent-effort" }),
  high: m("High", { context: "agent-effort" }),
};

const PROBLEM_TEXTS: Readonly<Record<RuntimeSettingsProblem, string>> = {
  compactionTriggerNotWhole: m("Enter a whole number of tokens."),
  compactionTriggerTooSmall: m("At least %tokens% tokens."),
  compactionTriggerTooLarge: m("At most %tokens% tokens."),
  effortAboveCeiling: m("The default effort lies above the ceiling."),
};

/** How one stored value shows: a switch as On / Off, an effort by its name, the rest as text. */
const useSettingValueText = (describeModelName?: (modelName: string) => string | null) => {
  const { t } = useTranslate();
  return (name: string, valueText: string | null): string => {
    if (valueText === null || valueText === "") return t("Default", { context: "agent-setting-value" });
    if (name === "defaultModelName") return describeModelName?.(valueText) ?? valueText;
    if (isRuntimeSettingSwitch(name)) return valueText === "true" ? t("On", { context: "agent-setting-value" }) : t("Off", { context: "agent-setting-value" });
    if (name === "defaultReasoningEffort" || name === "reasoningEffortCeiling") return EFFORT_LABELS[valueText] !== undefined ? t(EFFORT_LABELS[valueText], { context: "agent-effort" }) : valueText;
    if (name === "compactionTriggerTokens" && /^\d+$/.test(valueText)) return formatUiNumber(Number(valueText));
    return valueText;
  };
};

interface SettingRowProps {
  name: AgentRuntimeSettingName;
  /** The control's id, for the label. */
  controlId: string;
  usesDefault: boolean;
  /** What applies while the setting uses its default, as text; null = not known. */
  defaultText: string | null;
  onReset: () => void;
  isResetDisabled: boolean;
  problem?: string;
  extraHint?: ReactNode;
  children: ReactNode;
}

const SettingRow = ({ name, controlId, usesDefault, defaultText, onReset, isResetDisabled, problem, extraHint, children }: SettingRowProps) => {
  const { t } = useTranslate();
  return (
    <div data-slot="runtime-setting" data-setting={name} className="grid gap-x-8 gap-y-2 py-4 md:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
      <div className="min-w-0">
        <label htmlFor={controlId} className="text-sm font-semibold">
          {t(SETTING_LABELS[name])}
        </label>
        <p className="text-sm text-muted-foreground">{t(SETTING_HINTS[name])}</p>
        {extraHint}
      </div>
      <div className="min-w-0 space-y-1.5">
        {children}
        {problem !== undefined && (
          <p role="alert" className="text-xs text-destructive">
            {problem}
          </p>
        )}
        <div className="flex min-h-6 flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
          {usesDefault ? (
            <span data-slot="runtime-setting-default">{defaultText !== null ? t("Uses the default: %value%", { replacements: { value: defaultText } }) : t("Uses the default")}</span>
          ) : (
            <>
              {defaultText !== null && <span>{t("Default: %value%", { replacements: { value: defaultText } })}</span>}
              <Button type="button" variant="ghost" size="xs" disabled={isResetDisabled} onClick={onReset} data-slot="runtime-setting-reset">
                <RotateCcw aria-hidden />
                {t("Use the default")}
              </Button>
            </>
          )}
        </div>
      </div>
    </div>
  );
};

interface RecentChangesCardProps extends Pick<SettingsTabProps, "linkComponent" | "buildAccountHref" | "describeModelName"> {
  changes: readonly AgentRuntimeSettingChange[];
}

const RecentChangesCard = ({ changes, linkComponent, buildAccountHref, describeModelName }: RecentChangesCardProps) => {
  const { t } = useTranslate();
  const valueText = useSettingValueText(describeModelName);
  return (
    <Card data-slot="runtime-setting-changes" className="gap-0 py-0">
      <CardContent className="px-5 py-4">
        <h3 className="text-base font-semibold">{t("Recent changes")}</h3>
        {changes.length === 0 ? (
          <p className="py-4 text-sm text-muted-foreground">{t("No setting was changed yet.")}</p>
        ) : (
          <ul className="divide-y divide-border">
            {changes.map((change, index) => {
              const name = change.settingName ?? "";
              const accountId = change.changedByAccountId ?? null;
              return (
                <li key={change.id ?? index} data-slot="runtime-setting-change" className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5 text-sm">
                  <span className="min-w-40 font-medium">{isRuntimeSettingName(name) ? t(SETTING_LABELS[name]) : name}</span>
                  <span className="inline-flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                    <span className="font-mono text-xs text-muted-foreground">{valueText(name, change.oldValue ?? null)}</span>
                    <ArrowRight aria-hidden className="size-3.5 shrink-0 text-muted-foreground" />
                    <span className="font-mono text-xs font-semibold">{valueText(name, change.newValue ?? null)}</span>
                  </span>
                  <span className="text-xs text-muted-foreground">
                    {accountId === null ? (
                      t("without a signed-in account")
                    ) : (
                      <AdminHrefLink href={buildAccountHref?.(accountId) ?? null} linkComponent={linkComponent}>
                        {t("Account #%id%", { replacements: { id: String(accountId) } })}
                      </AdminHrefLink>
                    )}
                  </span>
                  <DateCell value={wireCreatedTimeOf(change)} className="text-xs text-muted-foreground" />
                </li>
              );
            })}
          </ul>
        )}
      </CardContent>
    </Card>
  );
};

const defaultTextOf = (response: AgentRuntimeSettingsResponse, name: AgentRuntimeSettingName, valueText: (name: string, valueText: string | null) => string): string | null => {
  const text = runtimeSettingValueAsText(response.effectiveDefaults?.[name]);
  return text === null ? null : valueText(name, text);
};

/**
 * The runtime settings of the current environment: a form of the six settings (each shows what applies while it has
 * no value of its own, and goes back to that with "Use the default"), a save that names what changes and that only
 * new conversations take it, and the newest recorded changes.
 */
export const SettingsTab = ({ api, writesAllowed = true, writesBlockedReason, linkComponent, buildAccountHref, describeModelName, describeEnvironment }: SettingsTabProps) => {
  const { t } = useTranslate();
  const valueText = useSettingValueText(describeModelName);
  const idPrefix = useId();
  const query = api.useRuntimeSettingsQuery();
  const [updateSettings, updateState] = api.useUpdateRuntimeSettingsMutation();
  const response = query.data ?? null;
  // the host's words first, then the application's label, else the name conversations are stamped with
  const environmentLabel = typeof response?.environmentLabel === "string" && response.environmentLabel !== "" ? response.environmentLabel : null;
  const environmentText = describeEnvironment?.(response?.environment ?? "", environmentLabel) ?? environmentLabel ?? response?.environment ?? "";
  const stored = useMemo(() => runtimeSettingsFormValuesOf(response?.settings), [response]);
  const [edited, setEdited] = useState<RuntimeSettingsFormValues>(stored);
  const [triggerText, setTriggerText] = useState(stored.compactionTriggerTokens === null ? "" : String(stored.compactionTriggerTokens));
  const [isConfirmOpen, setIsConfirmOpen] = useState(false);
  const [saveError, setSaveError] = useState<string | null>(null);

  // the form follows the stored values whenever they arrive anew (first load, after a save, a refetch)
  // (keyed by the values, not the object: a host hook may answer a new object of the same values on every render)
  const storedKey = JSON.stringify(stored);
  useEffect(() => {
    const next = JSON.parse(storedKey) as RuntimeSettingsFormValues;
    setEdited(next);
    setTriggerText(next.compactionTriggerTokens === null ? "" : String(next.compactionTriggerTokens));
  }, [storedKey]);

  if (query.isLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-96 w-full rounded-2xl" />
        <Skeleton className="h-40 w-full rounded-2xl" />
      </div>
    );
  }
  if (query.isError || response === null) {
    return <StatusCallout tone="destructive" title={t("The settings could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} />;
  }

  const isTableAvailable = response.isSettingsTableAvailable !== false;
  const changes = diffRuntimeSettings(stored, edited);
  const problems = validateRuntimeSettings(edited, response);
  const problemTextOf = (name: AgentRuntimeSettingName): string | undefined => {
    const problem = problems[name];
    if (problem === undefined) return undefined;
    const limit = problem === "compactionTriggerTooSmall" ? response.minCompactionTriggerTokens : problem === "compactionTriggerTooLarge" ? response.maxCompactionTriggerTokens : undefined;
    return t(PROBLEM_TEXTS[problem], { replacements: { tokens: limit !== undefined ? formatUiNumber(limit) : "" } });
  };
  const hasProblems = Object.keys(problems).length > 0;
  const isFormDisabled = !isTableAvailable || updateState.isLoading;
  const canSave = writesAllowed && isTableAvailable && changes.length > 0 && !hasProblems && !updateState.isLoading;
  const setValue = <TName extends AgentRuntimeSettingName>(name: TName, value: RuntimeSettingsFormValues[TName]) => setEdited((current) => ({ ...current, [name]: value }));
  const modelNames = [...new Set([...(response.selectableModelNames ?? []), ...(edited.defaultModelName !== null ? [edited.defaultModelName] : [])])];
  const efforts = response.selectableReasoningEfforts ?? [];
  const effortLabelOf = (effort: string) => (EFFORT_LABELS[effort] !== undefined ? t(EFFORT_LABELS[effort], { context: "agent-effort" }) : effort);
  const defaultOptionLabelOf = (name: AgentRuntimeSettingName) => {
    const text = defaultTextOf(response, name, valueText);
    return text !== null ? t("Default (%value%)", { replacements: { value: text } }) : t("Default", { context: "agent-setting-value" });
  };
  const rowPropsOf = (name: AgentRuntimeSettingName) => ({
    name,
    controlId: `${idPrefix}-${name}`,
    usesDefault: edited[name] === null,
    defaultText: defaultTextOf(response, name, valueText),
    isResetDisabled: isFormDisabled,
    problem: problemTextOf(name),
  });
  const switchValueOf = (name: "storeRequestSnapshot" | "decisionModelEnabled"): boolean => edited[name] ?? response.effectiveDefaults?.[name] ?? (name === "decisionModelEnabled");

  const save = async () => {
    setSaveError(null);
    try {
      await updateSettings(edited).unwrap();
      setIsConfirmOpen(false);
      notify.success(t("The settings were saved."));
    } catch (error) {
      setSaveError(normalizeDddError(error, t("The settings could not be saved.")).message);
    }
  };
  const changeLineOf = (change: RuntimeSettingChangeEntry) => (
    <li key={change.name} data-slot="runtime-setting-pending-change" className="flex flex-wrap items-center gap-x-2 gap-y-0.5 py-1.5 text-sm">
      <span className="min-w-36 font-medium text-foreground">{t(SETTING_LABELS[change.name])}</span>
      <span className="font-mono text-xs text-muted-foreground">{valueText(change.name, runtimeSettingValueAsText(change.from))}</span>
      <ArrowRight aria-hidden className="size-3.5 shrink-0 text-muted-foreground" />
      <span className="font-mono text-xs font-semibold text-foreground">{valueText(change.name, runtimeSettingValueAsText(change.to))}</span>
    </li>
  );

  return (
    <div data-slot="agent-settings-tab" className="space-y-4">
      {!isTableAvailable && (
        <StatusCallout
          tone="warning"
          title={t("This installation has no runtime settings table.")}
          description={t("The defaults of the package and the configuration apply. Settings cannot be stored until the table exists.")}
        />
      )}
      <Card className="gap-0 py-0">
        <CardContent className="px-5 py-2">
          <div className="flex flex-wrap items-center gap-2 border-b border-border py-3">
            <h3 className="text-base font-semibold">{t("Runtime settings")}</h3>
            {environmentText !== "" && (
              <Badge variant="secondary" data-slot="runtime-settings-environment" title={response.environment} className={environmentText === response.environment ? "font-mono text-[11px]" : "text-[11px]"}>
                {environmentText}
              </Badge>
            )}
            <span className="text-sm text-muted-foreground">{t("They apply to conversations created after a change. A running conversation keeps the settings it was created with.")}</span>
          </div>
          <div className="divide-y divide-border">
            <SettingRow {...rowPropsOf("defaultModelName")} onReset={() => setValue("defaultModelName", null)}>
              <Select value={edited.defaultModelName ?? DEFAULT_OPTION} onValueChange={(value) => setValue("defaultModelName", value === DEFAULT_OPTION ? null : value)} disabled={isFormDisabled}>
                <SelectTrigger id={`${idPrefix}-defaultModelName`} className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={DEFAULT_OPTION}>{defaultOptionLabelOf("defaultModelName")}</SelectItem>
                  {modelNames.map((modelName) => (
                    <SelectItem key={modelName} value={modelName}>
                      {describeModelName?.(modelName) ?? modelName}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </SettingRow>
            {(["defaultReasoningEffort", "reasoningEffortCeiling"] as const).map((name) => (
              <SettingRow key={name} {...rowPropsOf(name)} onReset={() => setValue(name, null)}>
                <Select value={edited[name] ?? DEFAULT_OPTION} onValueChange={(value) => setValue(name, value === DEFAULT_OPTION ? null : value)} disabled={isFormDisabled}>
                  <SelectTrigger id={`${idPrefix}-${name}`} className="w-full">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value={DEFAULT_OPTION}>{defaultOptionLabelOf(name)}</SelectItem>
                    {[...new Set([...efforts, ...(edited[name] !== null ? [edited[name] as string] : [])])].map((effort) => (
                      <SelectItem key={effort} value={effort}>
                        {effortLabelOf(effort)}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </SettingRow>
            ))}
            <SettingRow
              {...rowPropsOf("compactionTriggerTokens")}
              defaultText={defaultTextOf(response, "compactionTriggerTokens", valueText) ?? t("the model's effective context")}
              onReset={() => {
                setTriggerText("");
                setValue("compactionTriggerTokens", null);
              }}
            >
              <Input
                id={`${idPrefix}-compactionTriggerTokens`}
                type="text"
                inputMode="numeric"
                value={triggerText}
                disabled={isFormDisabled}
                aria-invalid={problems.compactionTriggerTokens !== undefined}
                placeholder={defaultTextOf(response, "compactionTriggerTokens", valueText) ?? t("the model's effective context")}
                onChange={(event) => {
                  setTriggerText(event.target.value);
                  setValue("compactionTriggerTokens", parseCompactionTriggerText(event.target.value));
                }}
              />
              {response.minCompactionTriggerTokens !== undefined && response.maxCompactionTriggerTokens !== undefined && (
                <p className="text-xs text-muted-foreground">
                  {t("Between %min% and %max% tokens.", { replacements: { min: formatUiNumber(response.minCompactionTriggerTokens), max: formatUiNumber(response.maxCompactionTriggerTokens) } })}
                </p>
              )}
            </SettingRow>
            {(["storeRequestSnapshot", "decisionModelEnabled"] as const).map((name) => (
              <SettingRow
                key={name}
                {...rowPropsOf(name)}
                onReset={() => setValue(name, null)}
                extraHint={
                  name === "storeRequestSnapshot" && typeof response.requestSnapshotRetentionDays === "number" ? (
                    <p className="text-sm text-muted-foreground">
                      {t("{count, plural, one {Stored requests are removed after # day.} other {Stored requests are removed after # days.}}", { count: response.requestSnapshotRetentionDays })}
                    </p>
                  ) : undefined
                }
              >
                <span className="flex items-center gap-2.5">
                  <Switch id={`${idPrefix}-${name}`} checked={switchValueOf(name)} onCheckedChange={(isChecked) => setValue(name, isChecked)} disabled={isFormDisabled} />
                  <span className="text-sm">{switchValueOf(name) ? t("On", { context: "agent-setting-value" }) : t("Off", { context: "agent-setting-value" })}</span>
                </span>
              </SettingRow>
            ))}
          </div>
          <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border py-3">
            <span data-slot="runtime-settings-state" className="mr-auto text-sm text-muted-foreground">
              {!writesAllowed
                ? (writesBlockedReason ?? t("Changes are switched off here."))
                : changes.length > 0
                  ? t("{count, plural, one {# setting changed} other {# settings changed}}", { count: changes.length })
                  : t("No changes")}
            </span>
            <Button type="button" variant="outline" disabled={changes.length === 0 || updateState.isLoading} onClick={() => {
                setEdited(stored);
                setTriggerText(stored.compactionTriggerTokens === null ? "" : String(stored.compactionTriggerTokens));
              }}>
              {t("Discard")}
            </Button>
            <Button type="button" data-slot="runtime-settings-save" disabled={!canSave} onClick={() => setIsConfirmOpen(true)}>
              {t("Save settings")}
            </Button>
          </div>
        </CardContent>
      </Card>

      <RecentChangesCard changes={wireElementsOf<AgentRuntimeSettingChange>(response.recentChanges)} linkComponent={linkComponent} buildAccountHref={buildAccountHref} describeModelName={describeModelName} />

      <Dialog
        open={isConfirmOpen}
        onOpenChange={(isOpen) => {
          if (!updateState.isLoading) {
            setIsConfirmOpen(isOpen);
            if (!isOpen) setSaveError(null);
          }
        }}
      >
        <DialogContent data-slot="runtime-settings-confirm" className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{t("Save the runtime settings?")}</DialogTitle>
            <DialogDescription>
              {environmentText !== ""
                ? t("New conversations in %environment% take the settings from now on. A running conversation keeps the settings it was created with.", { replacements: { environment: environmentText } })
                : t("New conversations take the settings from now on. A running conversation keeps the settings it was created with.")}
            </DialogDescription>
          </DialogHeader>
          <ul className="divide-y divide-border rounded-lg border border-border px-3">{changes.map(changeLineOf)}</ul>
          {saveError !== null && <StatusCallout size="compact" tone="destructive" title={saveError} />}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={updateState.isLoading} onClick={() => setIsConfirmOpen(false)}>
              {t("Cancel")}
            </Button>
            <Button type="button" data-slot="runtime-settings-confirm-save" disabled={updateState.isLoading || !canSave} onClick={() => void save()}>
              {updateState.isLoading ? t("Saving…") : t("Save settings")}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
};
