import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FormDialog, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Checkbox, cn, Label } from "@mgamadeus/ddd-admin-ui/primitives";
import { useEffect, useId, useMemo, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionChangeLine, AgentConnectionPermissionProfile, AgentConnectionPurpose } from "../agent-connections-types";
import { ProviderMark } from "../connection-logos";
import { AGENT_CONNECTION_PURPOSE_CHOICE, AGENT_CONNECTION_PURPOSES, isAgentConnectionPurpose } from "./agent-connection-permissions-format";
import { ChangeValues, PurposeChip, usePermissionWords } from "./permission-parts";
import { usePermissionsApi } from "./use-permissions-api";

export interface AgentConnectionPurposeDialogProps {
  /** The connection whose purpose is chosen or changed, `null` = closed. */
  profile: AgentConnectionPermissionProfile | null;
  /** `reset`: the current purpose again (back to its preset); `choose` (default): pick a purpose, then confirm its lines. */
  mode?: "choose" | "reset";
  onClose: () => void;
  /** Closed without a saved choice (after `onClose`): the panel gives a new connection the purpose "personal". */
  onDismiss?: (profile: AgentConnectionPermissionProfile) => void;
}

/** The words of one line: what it is about. */
const useLineLabel = () => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel } = usePermissionWords();
  return (line: AgentConnectionPermissionChangeLine): string => {
    switch (line.field) {
      case "LEVEL":
        return line.placeLabel != null && line.placeLabel !== "" ? `${capabilityLabel(line.capability)} · ${line.placeLabel}` : capabilityLabel(line.capability);
      case "PLACE":
        return line.placeLabel ?? t("A space", { context: "agent-connection-permissions" });
      case "APPROVER":
        return t("Who approves", { context: "agent-connection-permissions" });
      case "MAIN":
        return t("%agentName% takes it first for %capability% in %place%", { context: "agent-connection-permissions", replacements: { agentName, capability: capabilityLabel(line.capability), place: line.placeLabel ?? "" } });
      case "OWNER_REQUEST":
        return t("On your explicit request", { context: "agent-connection-owner-request" });
      case "PERSONAL_CAP_LIFTED":
        return `${capabilityLabel(line.capability)} · ${line.placeLabel ?? ""}`;
      default:
        return line.field ?? "";
    }
  };
};

/**
 * "What is this account for?" and the change of the purpose later, one dialog: first the three
 * purposes with what each means and what its preset does (nothing preselected for a connection without one; a prefilled
 * purpose of the provider is marked), then the preset's lines from `GET …/purpose/preview`: every raise with a tick
 * (unticked lines stay as they are), every lowering listed with what lapses at once (open approvals, schedules that
 * stop, main marks), the choice to keep a release of a narrower purpose. `POST …/purpose` takes the ticked raises.
 * The same purpose again resets the profile to its preset (`mode="reset"`).
 */
export const AgentConnectionPurposeDialog = ({ profile, mode = "choose", onClose, onDismiss }: AgentConnectionPurposeDialogProps) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const lineLabel = useLineLabel();
  const idPrefix = useId();
  const currentPurpose = isAgentConnectionPurpose(profile?.purpose) ? profile.purpose : null;
  const isNew = profile !== null && currentPurpose === null;
  const isPrefilled = profile !== null && currentPurpose !== null && profile.isPurposeConfirmed !== true;
  const [chosenPurpose, setChosenPurpose] = useState<AgentConnectionPurpose | null>(null);
  const [step, setStep] = useState<"choose" | "confirm">("choose");
  const [uncheckedLineKeys, setUncheckedLineKeys] = useState<string[]>([]);
  const [keepReleases, setKeepReleases] = useState(false);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [setPurpose, setPurposeState] = permissionsApi.useSetPurposeMutation();
  const connectionId = profile?.agentConnectionId ?? 0;

  useEffect(() => {
    if (profile === null) return;
    setChosenPurpose(mode === "reset" || isPrefilled ? currentPurpose : null);
    setStep(mode === "reset" ? "confirm" : "choose");
    setUncheckedLineKeys([]);
    setKeepReleases(false);
    setSubmitError(null);
    // a new open of the dialog starts over; the profile's later refetches do not
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [profile?.agentConnectionId, mode]);

  const preview = permissionsApi.usePurposePreviewQuery({ connectionId, purpose: chosenPurpose ?? "PERSONAL" }, { skip: profile === null || chosenPurpose === null || step !== "confirm" });
  const changePreview = preview.data?.preview ?? null;
  const lines = useMemo(() => wireElementsOf(changePreview?.lines), [changePreview]);
  // the cap of a personal account in a space ends with the purpose: shown, never ticked
  const liftedCaps = lines.filter((line) => line.field === "PERSONAL_CAP_LIFTED");
  const raises = lines.filter((line) => line.isRaise === true && line.field !== "PERSONAL_CAP_LIFTED");
  const lowerings = lines.filter((line) => line.isRaise !== true && line.field !== "PERSONAL_CAP_LIFTED");
  const acceptedLineKeys = raises.map((line) => line.lineKey ?? "").filter((lineKey) => lineKey !== "" && !uncheckedLineKeys.includes(lineKey));
  const lapsingApprovals = wireElementsOf(changePreview?.lapsingApprovals);
  const stoppingSchedules = wireElementsOf(changePreview?.stoppingSchedules);
  const lostMainCapabilities = wireElementsOf(changePreview?.lostMainCapabilities);

  const handleSubmit = async () => {
    if (profile === null || chosenPurpose === null || !writesAllowed) return;
    if (step === "choose") {
      setStep("confirm");
      return;
    }
    setSubmitError(null);
    try {
      await setPurpose({ connectionId, purpose: chosenPurpose, acceptedLineKeys, keepReleases }).unwrap();
      notify.success(mode === "reset" ? t("Reset to the preset", { context: "agent-connection-purpose" }) : t("Purpose saved", { context: "agent-connection-purpose" }));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("The purpose could not be saved", { context: "agent-connection-purpose" }));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  const purposeChoiceLabel = (purpose: AgentConnectionPurpose) => t(AGENT_CONNECTION_PURPOSE_CHOICE[purpose].title, { context: "agent-connection-purpose", replacements: { agentName } });
  const title =
    mode === "reset"
      ? t("Reset to the preset?", { context: "agent-connection-purpose" })
      : isNew
        ? t("What is this account for?", { context: "agent-connection-purpose" })
        : t("Change the purpose", { context: "agent-connection-purpose" });
  const submitLabel =
    step === "choose"
      ? t("Continue")
      : mode === "reset"
        ? t("Reset to the preset", { context: "agent-connection-purpose" })
        : isNew || isPrefilled
          ? t("Confirm levels and use it", { context: "agent-connection-purpose" })
          : raises.length > 0
            ? t("Change the purpose, take over %count% lines", { context: "agent-connection-purpose", replacements: { count: acceptedLineKeys.length } })
            : t("Change the purpose", { context: "agent-connection-purpose" });

  return (
    <FormDialog
      open={profile !== null}
      onOpenChange={(open) => {
        if (open || profile === null) return;
        onClose();
        onDismiss?.(profile);
      }}
      title={title}
      description={
        profile !== null ? (
          <span className="flex items-center gap-2">
            <ProviderMark provider={profile.provider} size="sm" />
            <span className="min-w-0 truncate">{[profile.label, profile.externalAddress].filter(Boolean).join(" · ")}</span>
          </span>
        ) : undefined
      }
      submitLabel={submitLabel}
      pendingLabel={t("Saving…")}
      isPending={setPurposeState.isLoading}
      isDirty={chosenPurpose !== null && chosenPurpose !== currentPurpose}
      submitDisabled={!writesAllowed || chosenPurpose === null || (step === "confirm" && (preview.isLoading || preview.isError))}
      submitOnEnter={false}
      footerStart={
        step === "confirm" && mode !== "reset" ? (
          <Button type="button" variant="ghost" onClick={() => setStep("choose")}>
            {t("Other choice", { context: "agent-connection-purpose" })}
          </Button>
        ) : undefined
      }
      className="max-h-[90dvh] overflow-y-auto sm:max-w-2xl"
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
      data-testid="agent-connection-purpose-dialog"
    >
      <div className="space-y-4">
        <FormErrors error={submitError} />
        {step === "choose" && (
          <>
            {isNew && (
              <p className="text-sm text-muted-foreground">
                {t("Nobody can tell this from the sign-in: for the provider it is an account like any other. So nothing is preselected.", { context: "agent-connection-purpose" })}
              </p>
            )}
            {isPrefilled && <p className="text-sm text-muted-foreground">{t("The choice is prefilled. It stays visible and you can change it.", { context: "agent-connection-purpose" })}</p>}
            <div role="radiogroup" aria-label={title} className="grid gap-2">
              {AGENT_CONNECTION_PURPOSES.map((purpose) => {
                const isChosen = chosenPurpose === purpose;
                const choice = AGENT_CONNECTION_PURPOSE_CHOICE[purpose];
                return (
                  <button
                    key={purpose}
                    type="button"
                    role="radio"
                    aria-checked={isChosen}
                    onClick={() => setChosenPurpose(purpose)}
                    className={cn("flex items-start gap-3 rounded-xl border p-3 text-left transition-colors", isChosen ? "border-brand-emphasis bg-brand-light/40" : "hover:bg-muted/40")}
                    data-purpose={purpose}
                  >
                    <span aria-hidden className={cn("mt-0.5 size-4 shrink-0 rounded-full border-2", isChosen ? "border-brand-emphasis bg-brand-emphasis shadow-[inset_0_0_0_3px_var(--card)]" : "border-input")} />
                    <span className="grid gap-0.5">
                      <span className="flex flex-wrap items-center gap-2 font-semibold">
                        {purposeChoiceLabel(purpose)}
                        {purpose === currentPurpose && isPrefilled && <span className="rounded-full bg-muted px-2 text-[10.5px] font-bold">{t("prefilled", { context: "agent-connection-purpose" })}</span>}
                        {purpose === currentPurpose && !isPrefilled && <span className="rounded-full bg-muted px-2 text-[10.5px] font-bold">{t("now", { context: "agent-connection-level-current" })}</span>}
                      </span>
                      <span className="text-sm text-muted-foreground">{t(choice.text, { context: "agent-connection-purpose", replacements: { agentName } })}</span>
                      <span className="text-sm">{t(choice.preset, { context: "agent-connection-purpose", replacements: { agentName } })}</span>
                    </span>
                  </button>
                );
              })}
            </div>
            {isNew && <StatusCallout size="compact" tone="info" title={t("Without a choice it does not go on. Until then %agentName% does not use the account.", { context: "agent-connection-purpose", replacements: { agentName } })} />}
          </>
        )}
        {step === "confirm" && chosenPurpose !== null && (
          <>
            <div className="flex flex-wrap items-center gap-2 text-sm">
              {currentPurpose !== null && currentPurpose !== chosenPurpose && (
                <>
                  <PurposeChip purpose={currentPurpose} />
                  <span aria-hidden>→</span>
                </>
              )}
              <PurposeChip purpose={chosenPurpose} />
            </div>
            {preview.isLoading && <p className="text-sm text-muted-foreground">{t("Loading what changes…", { context: "agent-connection-purpose" })}</p>}
            {preview.isError && (
              <StatusCallout size="compact" tone="destructive" title={toFormSubmitError(preview.error, t("What changes could not be loaded", { context: "agent-connection-purpose" })).message} />
            )}
            {changePreview !== null && lines.length === 0 && (
              <p className="text-sm text-muted-foreground" data-testid="purpose-no-lines">
                {t("The profile already matches the preset. Only the purpose is stored.", { context: "agent-connection-purpose" })}
              </p>
            )}
            {raises.length > 0 && (
              <section className="grid gap-1">
                <h3 className="text-sm font-semibold">
                  {t("The preset “%purpose%” allows more. Confirm each line:", { context: "agent-connection-purpose", replacements: { purpose: purposeChoiceLabel(chosenPurpose) } })}
                </h3>
                <ul className="divide-y rounded-xl border bg-muted/30 px-3">
                  {raises.map((line) => {
                    const lineKey = line.lineKey ?? "";
                    const checkboxId = `${idPrefix}-${lineKey}`;
                    return (
                      <li key={lineKey} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-line-key={lineKey}>
                        <Checkbox
                          id={checkboxId}
                          checked={!uncheckedLineKeys.includes(lineKey)}
                          onCheckedChange={(checked) => setUncheckedLineKeys((current) => (checked === true ? current.filter((key) => key !== lineKey) : [...current, lineKey]))}
                          aria-label={lineLabel(line)}
                        />
                        <Label htmlFor={checkboxId} className="w-40 shrink-0 font-semibold">
                          {lineLabel(line)}
                        </Label>
                        <ChangeValues kindOrField={line.field} fromValue={line.fromValue} toValue={line.toValue} profile={profile} capability={line.capability} />
                      </li>
                    );
                  })}
                </ul>
                <p className="text-xs text-muted-foreground">{t("Without a tick the line stays as it is. The purpose changes anyway.", { context: "agent-connection-purpose" })}</p>
              </section>
            )}
            {lowerings.length > 0 && (
              <section className="grid gap-1">
                <h3 className="text-sm font-semibold">{t("What is lowered:", { context: "agent-connection-purpose" })}</h3>
                <ul className="divide-y rounded-xl border bg-muted/30 px-3">
                  {lowerings.map((line) => (
                    <li key={line.lineKey ?? lineLabel(line)} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-line-key={line.lineKey ?? ""}>
                      <span className="w-40 shrink-0 text-sm font-semibold">{lineLabel(line)}</span>
                      <ChangeValues kindOrField={line.field} fromValue={line.fromValue} toValue={line.toValue} profile={profile} capability={line.capability} />
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {liftedCaps.length > 0 && (
              <section className="grid gap-1" data-testid="purpose-lifted-caps">
                <h3 className="text-sm font-semibold">
                  {t("No longer capped at “… with approval” in these spaces (that cap holds for a personal account only):", { context: "agent-connection-purpose" })}
                </h3>
                <ul className="divide-y rounded-xl border bg-muted/30 px-3">
                  {liftedCaps.map((line) => (
                    <li key={line.lineKey ?? lineLabel(line)} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" data-line-key={line.lineKey ?? ""}>
                      <span className="w-40 shrink-0 text-sm font-semibold">{lineLabel(line)}</span>
                      <ChangeValues kindOrField="LEVEL" fromValue={line.fromValue} toValue={line.toValue} profile={profile} capability={line.capability} />
                    </li>
                  ))}
                </ul>
              </section>
            )}
            {(lapsingApprovals.length > 0 || stoppingSchedules.length > 0 || lostMainCapabilities.length > 0) && (
              <AgentConnectionChangeConsequences lapsingApprovalSummaries={lapsingApprovals.map((approval) => approval.summary ?? approval.toolName ?? "")} stoppingSchedules={stoppingSchedules} lostMainCount={lostMainCapabilities.length} />
            )}
            {changePreview?.canKeepReleases === true && (
              <div className="flex items-start gap-2">
                <Checkbox id={`${idPrefix}-keep`} checked={keepReleases} onCheckedChange={(checked) => setKeepReleases(checked === true)} />
                <Label htmlFor={`${idPrefix}-keep`} className="text-sm font-normal">
                  {t("Keep the releases to spaces: then you approve every step there", { context: "agent-connection-purpose" })}
                </Label>
              </div>
            )}
            {(isNew || isPrefilled) && <StatusCallout size="compact" tone="info" title={t("Nothing of it applies before you confirm.", { context: "agent-connection-purpose" })} />}
          </>
        )}
      </div>
    </FormDialog>
  );
};

/** What changes at once with a lowering: the open approvals that lapse, the schedules that stop, the main marks that go. */
export const AgentConnectionChangeConsequences = ({ lapsingApprovalSummaries, stoppingSchedules, lostMainCount, keepsReading = false }: { lapsingApprovalSummaries: readonly string[]; stoppingSchedules: readonly string[]; lostMainCount: number; keepsReading?: boolean }) => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  return (
    <div className="rounded-xl bg-warning-soft px-3.5 py-3 text-sm" data-testid="permission-change-consequences">
      <p className="font-semibold">{t("This changes at once:", { context: "agent-connection-permissions" })}</p>
      <ul className="mt-1 list-disc space-y-0.5 pl-5">
        {lapsingApprovalSummaries.length > 0 && (
          <li>
            {lapsingApprovalSummaries.length === 1
              ? t("1 open approval lapses: %titles%", { context: "agent-connection-permissions", replacements: { titles: lapsingApprovalSummaries.filter(Boolean).join(", ") } })
              : t("%count% open approvals lapse: %titles%", { context: "agent-connection-permissions", replacements: { count: lapsingApprovalSummaries.length, titles: lapsingApprovalSummaries.filter(Boolean).join(", ") } })}
          </li>
        )}
        {stoppingSchedules.length > 0 && (
          <li>
            {stoppingSchedules.length === 1
              ? t("1 schedule stops and reports the reason on its next run: %titles%", { context: "agent-connection-permissions", replacements: { titles: stoppingSchedules.join(", ") } })
              : t("%count% schedules stop and report the reason on their next run: %titles%", { context: "agent-connection-permissions", replacements: { count: stoppingSchedules.length, titles: stoppingSchedules.join(", ") } })}
          </li>
        )}
        {lostMainCount > 0 && <li>{t("Where it was the main connection, %agentName% asks again which account to take.", { context: "agent-connection-permissions", replacements: { agentName } })}</li>}
        {keepsReading && <li>{t("Reading stays: %agentName% still finds and quotes.", { context: "agent-connection-permissions", replacements: { agentName } })}</li>}
      </ul>
    </div>
  );
};
