import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FormActions, FormDrawer, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { CircleHelp } from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { isAgentConnectionConsentRequiredMessage } from "../agent-connection-format";
import { useAgentConnectionLevelHelp, useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionLevel, AgentConnectionPermissionProfile, AgentConnectionPlaceLevel } from "../agent-connections-types";
import {
  AGENT_CONNECTION_FOLLOWS_CONNECTION,
  AGENT_CONNECTION_OWNER_PLACE_KEY,
  agentConnectionCellOf,
  agentConnectionLevelsUpTo,
  agentConnectionPermissionLevelOf,
  agentConnectionPlaceLevelOfCell,
  agentConnectionPlaceLevelRank,
  agentConnectionPlacesOf,
  agentConnectionRowOf,
  isAgentConnectionPermissionLevel,
} from "./agent-connection-permissions-format";
import { AgentConnectionChangeConsequences } from "./AgentConnectionPurposeDialog";
import { AgentConnectionReadBoundaryEditor } from "./AgentConnectionReadBoundaryEditor";
import { PermissionLevelChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/** The cell being edited and a level to start with (a way out of the explainer). */
export interface AgentConnectionPermissionCellEdit {
  capability: string;
  placeKey: string;
  suggestedLevel: string | null;
}

export interface AgentConnectionPermissionCellEditorProps {
  profile: AgentConnectionPermissionProfile | null;
  /** The cell, `null` = closed. */
  edit: AgentConnectionPermissionCellEdit | null;
  onClose: () => void;
  /** Opens the explainer of the same cell. */
  onExplain: (capability: string, placeKey: string) => void;
  /** Opens "Who approves". */
  onChangeApprover: () => void;
}

/**
 * Change one cell of a profile: in a space either its own ceiling or "follows the connection", the
 * ladder of levels up to what may be given there ("on its own" never for a personal account in a space), the
 * consequence in one sentence, the hint at an account for the agent that may already act there, who approves; before
 * a lowering what lapses at once (open approvals, schedules that stop; `GET …/placeLevel/preview`). In "only me" the
 * ladder is the connection's own level. `POST …/placeLevel`; a refusal (the connection's level fell in between) shows
 * the server's reason and the profile is read again.
 */
export const AgentConnectionPermissionCellEditor = ({ profile, edit, onClose, onExplain, onChangeApprover }: AgentConnectionPermissionCellEditorProps) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, levelLabel, approverLabel } = usePermissionWords();
  const levelHelp = useAgentConnectionLevelHelp();
  const { writesAllowed } = useAgentConnectionsContext();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const connectionId = profile?.agentConnectionId ?? 0;
  const placeKey = edit?.placeKey ?? AGENT_CONNECTION_OWNER_PLACE_KEY;
  const isOwnerPlace = placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY;
  const place = agentConnectionPlacesOf(profile).find((candidate) => candidate.placeKey === placeKey) ?? null;
  const row = agentConnectionRowOf(profile, edit?.capability ?? "");
  const cell = agentConnectionCellOf(row, placeKey);
  const current: AgentConnectionPlaceLevel = isOwnerPlace ? agentConnectionPermissionLevelOf(row?.connectionLevel) : agentConnectionPlaceLevelOfCell(cell, placeKey);
  const isPersonalInSpace = !isOwnerPlace && profile?.purpose === "PERSONAL";
  const allowedLevels = wireElementsOf(row?.allowedLevels).filter(isAgentConnectionPermissionLevel);
  const highestLevel: AgentConnectionLevel = isOwnerPlace
    ? (allowedLevels.at(-1) ?? agentConnectionPermissionLevelOf(row?.connectionLevel))
    : agentConnectionPermissionLevelOf(cell?.highestSelectableLevel);
  const ladder: AgentConnectionLevel[] = isOwnerPlace && allowedLevels.length > 0 ? ["OFF", ...allowedLevels.filter((level) => level !== "OFF")] : agentConnectionLevelsUpTo("SEND_BY_RULE");
  const [chosen, setChosen] = useState<AgentConnectionPlaceLevel>(current);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [setPlaceLevel, setPlaceLevelState] = permissionsApi.useSetPlaceLevelMutation();
  const profileQuery = permissionsApi.useProfileQuery({ connectionId }, { skip: profile === null });

  useEffect(() => {
    if (edit === null) return;
    const suggested = edit.suggestedLevel;
    setChosen(suggested !== null && (isAgentConnectionPermissionLevel(suggested) || suggested === AGENT_CONNECTION_FOLLOWS_CONNECTION) ? (suggested as AgentConnectionPlaceLevel) : current);
    setSubmitError(null);
    // a new cell starts over; a refetch of the profile keeps the choice
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [edit?.capability, edit?.placeKey, edit?.suggestedLevel]);

  const isFollowing = chosen === AGENT_CONNECTION_FOLLOWS_CONNECTION;
  const isChanged = chosen !== current;
  const isLowering = agentConnectionPlaceLevelRank(chosen) < agentConnectionPlaceLevelRank(current);
  const preview = permissionsApi.usePlaceLevelPreviewQuery({ connectionId, placeKey, capability: edit?.capability ?? "", level: chosen }, { skip: profile === null || edit === null || !isChanged });
  const changePreview = preview.data?.preview ?? null;
  const lapsing = wireElementsOf(changePreview?.lapsingApprovals);
  const stopping = wireElementsOf(changePreview?.stoppingSchedules);
  const lostMain = wireElementsOf(changePreview?.lostMainCapabilities);
  // a connection marked "for the agent" that may already act in this place (the explainer's first way out)
  const explanation = permissionsApi.useExplanationQuery({ connectionId, capability: edit?.capability ?? "", placeKey }, { skip: profile === null || edit === null || isOwnerPlace });
  const agentConnectionWay = useMemo(() => wireElementsOf(explanation.data?.explanation?.waysOut).find((wayOut) => wayOut.kind === "USE_AGENT_CONNECTION" && wayOut.agentConnectionId != null) ?? null, [explanation.data]);

  const isAboveHighest = (level: AgentConnectionLevel) => agentConnectionPlaceLevelRank(level) > agentConnectionPlaceLevelRank(highestLevel);
  const effectiveChosen: AgentConnectionLevel = isFollowing ? agentConnectionPermissionLevelOf(highestLevel) : agentConnectionPermissionLevelOf(chosen);
  const needsYes = effectiveChosen === "WRITE_WITH_APPROVAL" || effectiveChosen === "DELETE_WITH_APPROVAL" || effectiveChosen === "SEND_WITH_APPROVAL";
  const placeName = place?.label ?? "";

  const handleSubmit = async (level: AgentConnectionPlaceLevel = chosen) => {
    if (profile === null || edit === null || !writesAllowed) return;
    setSubmitError(null);
    try {
      await setPlaceLevel({ connectionId, placeKey, capability: edit.capability, level }).unwrap();
      notify.success(level === "OFF" && !isOwnerPlace ? t("Release taken back", { context: "agent-connection-permissions" }) : t("Saved"));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("Not changed", { context: "agent-connection-permissions" }));
      setSubmitError(failure);
      notify.submitError(failure);
      // the connection may have changed in between: read it again, the ladder then shows what goes now
      void profileQuery.refetch();
    }
  };

  const modeOptions = [
    { value: "OWN", label: t("Own limit", { context: "agent-connection-place-mode" }), translate: false },
    { value: "FOLLOWS", label: t("Follows the connection", { context: "agent-connection-place-mode" }), translate: false },
  ] as const;

  return (
    <FormDrawer
      open={profile !== null && edit !== null}
      onClose={onClose}
      title={
        <span className="block">
          <span className="block">
            {isOwnerPlace
              ? t("%capability% for you", { context: "agent-connection-permissions", replacements: { capability: capabilityLabel(edit?.capability) } })
              : t("%capability% for %place%", { context: "agent-connection-permissions", replacements: { capability: capabilityLabel(edit?.capability), place: placeName } })}
          </span>
          <span className="block truncate text-sm font-normal text-muted-foreground">
            {[profile?.label, profile?.externalAddress, isOwnerPlace ? t("level of the connection", { context: "agent-connection-permissions" }) : place?.description].filter(Boolean).join(" · ")}
          </span>
        </span>
      }
    >
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          event.stopPropagation();
          void handleSubmit();
        }}
        data-testid="agent-connection-cell-editor"
      >
        <FormErrors error={submitError} />
        {submitError !== null && isAgentConnectionConsentRequiredMessage(submitError.message) && navigation.requestConsent !== undefined && edit !== null && (
          <StatusCallout
            tone="warning"
            title={t("The provider has not granted this level yet.", { context: "agent-connection-permissions" })}
            actions={
              <Button type="button" size="sm" variant="outline" onClick={() => navigation.requestConsent?.(connectionId, edit.capability, String(chosen))}>
                {t("Ask for the consent", { context: "agent-connection-permissions" })}
              </Button>
            }
          />
        )}
        <span className="block text-xs font-bold tracking-wider text-muted-foreground uppercase">
          {isOwnerPlace ? t("What %agentName% may do with the account at most", { context: "agent-connection-permissions", replacements: { agentName } }) : t("What %place% gets", { context: "agent-connection-permissions", replacements: { place: placeName } })}
        </span>
        {!isOwnerPlace && (
          <SegmentedControl
            aria-label={t("What %place% gets", { context: "agent-connection-permissions", replacements: { place: placeName } })}
            translate={false}
            value={isFollowing ? "FOLLOWS" : "OWN"}
            onValueChange={(value) => setChosen(value === "FOLLOWS" ? AGENT_CONNECTION_FOLLOWS_CONNECTION : current === AGENT_CONNECTION_FOLLOWS_CONNECTION ? agentConnectionPermissionLevelOf(highestLevel) : current)}
            options={modeOptions.map((option) => ({ ...option, disabled: option.value === "FOLLOWS" && isPersonalInSpace, disabledReason: option.value === "FOLLOWS" && isPersonalInSpace ? t("A personal account gets its own limit in a space.", { context: "agent-connection-place-mode" }) : undefined }))}
            fullWidth
            height={36}
          />
        )}
        {isFollowing ? (
          <p className="rounded-xl bg-success-soft px-3 py-2 text-sm">
            {t("%place% follows the connection up and down: today “%level%”.", { context: "agent-connection-place-mode", replacements: { place: placeName, level: levelLabel(highestLevel, edit?.capability) } })}
          </p>
        ) : (
          <div role="radiogroup" aria-label={capabilityLabel(edit?.capability)} className="overflow-hidden rounded-xl border">
            {ladder.map((level) => {
              const isBlockedInSpace = isPersonalInSpace && level === "SEND_BY_RULE";
              const isDisabled = isAboveHighest(level) || isBlockedInSpace;
              const isChosen = chosen === level;
              return (
                <button
                  key={level}
                  type="button"
                  role="radio"
                  aria-checked={isChosen}
                  disabled={isDisabled}
                  onClick={() => setChosen(level)}
                  className={cn("flex min-h-10 w-full flex-wrap items-center gap-x-2.5 gap-y-1 border-b px-3 py-1.5 text-left text-sm last:border-b-0 sm:flex-nowrap", isChosen && "bg-brand-light/50", isDisabled && "bg-muted/40 opacity-60")}
                  data-level={level}
                >
                  <span aria-hidden className={cn("size-4 shrink-0 rounded-full border-2", isChosen ? "border-brand-emphasis bg-brand-emphasis shadow-[inset_0_0_0_3px_var(--card)]" : "border-input")} />
                  <PermissionLevelChip level={level} capability={edit?.capability} label={level === "OFF" && !isOwnerPlace ? t("Not released", { context: "agent-connection-place-mode" }) : undefined} />
                  <span className="order-last min-w-0 basis-full pl-[26px] text-xs text-muted-foreground sm:order-none sm:flex-1 sm:basis-auto sm:pl-0">{levelHelp(level)}</span>
                  {level === current && <span className="rounded-full bg-muted px-2 text-[10.5px] font-bold">{t("now", { context: "agent-connection-level-current" })}</span>}
                  {isBlockedInSpace && <span className="rounded-full bg-warning-soft px-2 text-[10.5px] font-bold text-warning">{t("never in spaces", { context: "agent-connection-place-mode" })}</span>}
                </button>
              );
            })}
          </div>
        )}
        {!isFollowing && (
          <p className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
            {t("Possible up to", { context: "agent-connection-permissions" })}
            <PermissionLevelChip level={highestLevel} capability={edit?.capability} size="sm" />
            {isPersonalInSpace && t("“On its own” is never offered for a personal account in a space.", { context: "agent-connection-approver" })}
          </p>
        )}
        {agentConnectionWay !== null && (
          <StatusCallout
            tone="info"
            title={t("Simpler: “%connection%” may already do this in %place%.", { context: "agent-connection-permissions", replacements: { connection: agentConnectionWay.connectionLabel ?? "", place: placeName } })}
            description={t("You do not need to open this account for it. For a single step from your account your request in the conversation is enough.", { context: "agent-connection-permissions" })}
            actions={
              <Button type="button" size="sm" variant="outline" onClick={() => navigation.navigate({ view: "compare", connectionIds: [connectionId, agentConnectionWay.agentConnectionId as number] })}>
                {t("Compare", { context: "agent-connection-permissions" })}
              </Button>
            }
          />
        )}
        {!isOwnerPlace && effectiveChosen !== "OFF" && (
          <div className="rounded-xl bg-warning-soft px-3.5 py-3 text-sm" data-testid="cell-editor-consequence">
            <p>
              <b>{t("That means:", { context: "agent-connection-permissions" })}</b>{" "}
              {t("Everyone working in %place% can have %agentName% use %connection% at “%level%”, also in its chat channels.", {
                context: "agent-connection-permissions",
                replacements: { place: placeName, agentName, connection: profile?.externalAddress ?? profile?.label ?? "", level: levelLabel(effectiveChosen, edit?.capability) },
              })}
              {needsYes && ` ${t("Each step needs a yes from: %approver%.", { context: "agent-connection-permissions", replacements: { approver: approverLabel(profile?.approverRule, profile) } })}`}
            </p>
            <ul className="mt-1 list-disc space-y-0.5 pl-5">
              {isPersonalInSpace && <li>{t("Reading is included: they can have %agentName% search and read in this account.", { context: "agent-connection-permissions", replacements: { agentName } })}</li>}
              <li>
                {isFollowing
                  ? t("If you raise the level of the connection later, %place% gets it too.", { context: "agent-connection-permissions", replacements: { place: placeName } })
                  : t("If you raise the level of the connection later, %place% stays at “%level%”.", { context: "agent-connection-permissions", replacements: { place: placeName, level: levelLabel(effectiveChosen, edit?.capability) } })}
              </li>
            </ul>
          </div>
        )}
        {isChanged && isLowering && (
          <>
            {preview.isLoading && <p className="text-sm text-muted-foreground">{t("Loading what changes…", { context: "agent-connection-purpose" })}</p>}
            {changePreview !== null && (lapsing.length > 0 || stopping.length > 0 || lostMain.length > 0) && (
              <AgentConnectionChangeConsequences
                lapsingApprovalSummaries={lapsing.map((approval) => approval.summary ?? approval.toolName ?? "")}
                stoppingSchedules={stopping}
                lostMainCount={lostMain.length}
                keepsReading={effectiveChosen !== "OFF"}
              />
            )}
          </>
        )}
        {edit !== null && profile !== null && <AgentConnectionReadBoundaryEditor connectionId={connectionId} capability={edit.capability} placeKey={placeKey} readBoundary={cell?.readBoundary} />}
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <span className="text-muted-foreground">{t("Who approves", { context: "agent-connection-permissions" })}</span>
          <b>{approverLabel(profile?.approverRule, profile)}</b>
          <span className="text-xs text-muted-foreground">{t("applies to the whole connection", { context: "agent-connection-approver" })}</span>
          {profile?.mayChange === true && (
            <Button type="button" variant="link" size="sm" className="ml-auto h-auto p-0" onClick={onChangeApprover}>
              {t("Change", { context: "agent-connection-permissions" })}
            </Button>
          )}
        </div>
        {edit !== null && (
          <Button type="button" variant="ghost" size="sm" onClick={() => onExplain(edit.capability, placeKey)}>
            <CircleHelp aria-hidden />
            {t("Why does it hold this?", { context: "agent-connection-permissions" })}
          </Button>
        )}
        <FormActions
          isDirty={isChanged}
          tertiary={
            !isOwnerPlace && current !== "OFF" ? (
              <Button type="button" variant="ghost" className="text-destructive" onClick={() => void handleSubmit("OFF")} disabled={!writesAllowed || setPlaceLevelState.isLoading}>
                {t("Take back the release", { context: "agent-connection-permissions" })}
              </Button>
            ) : undefined
          }
          secondary={
            <Button type="button" variant="outline" onClick={onClose} disabled={setPlaceLevelState.isLoading}>
              {t("Cancel")}
            </Button>
          }
          primary={
            <Button type="submit" className="h-auto min-h-9 whitespace-normal" disabled={!writesAllowed || !isChanged || setPlaceLevelState.isLoading}>
              {setPlaceLevelState.isLoading
                ? t("Saving…")
                : isLowering
                  ? t("Lower to “%level%”", { context: "agent-connection-permissions", replacements: { level: chosen === "OFF" && !isOwnerPlace ? t("Not released", { context: "agent-connection-place-mode" }) : levelLabel(chosen, edit?.capability) } })
                  : isOwnerPlace
                    ? t("Save")
                    : t("Release for %place%", { context: "agent-connection-permissions", replacements: { place: placeName } })}
            </Button>
          }
        />
      </form>
    </FormDrawer>
  );
};
