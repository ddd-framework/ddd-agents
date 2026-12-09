import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FormDrawer } from "@mgamadeus/ddd-admin-ui/form";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, History, X } from "lucide-react";
import { wireElementsOf } from "../../wire/admin-wire";
import { agentConnectionProviderName } from "../agent-connection-format";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionLimit, AgentConnectionPermissionProfile, AgentConnectionPermissionWayOut } from "../agent-connections-types";
import { AgentConnectionRelativeTime } from "../connection-parts";
import {
  AGENT_CONNECTION_LIMIT_TEXT,
  AGENT_CONNECTION_OWNER_PLACE_KEY,
  AGENT_CONNECTION_WAY_OUT_TEXT,
  type AgentConnectionPermissionsCell,
} from "./agent-connection-permissions-format";
import { ChangeValues, PermissionLevelChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

export interface AgentConnectionPermissionExplainerProps {
  /** The connection the cell belongs to. */
  profile: AgentConnectionPermissionProfile | null;
  /** The cell to explain, `null` = closed. With `neededLevel` (a refusal's deep link) it says whether the step may run now. */
  cell: AgentConnectionPermissionsCell | null;
  onClose: () => void;
  /** Opens the cell editor of a cell with a level to suggest (a way out "release" or "raise"). */
  onEditCell: (capability: string, placeKey: string, level: string | null) => void;
}

/** The words of a limit's reason, when the server names one. */
const useLimitReason = () => {
  const { t } = useTranslate();
  return (limit: AgentConnectionPermissionLimit): string | null => {
    switch (limit.reasonKind) {
      case "NOT_RELEASED":
        return t("Not released for this place.", { context: "agent-connection-limit" });
      case "OWNER_ONLY":
        return t("Only for you: others read this conversation.", { context: "agent-connection-limit" });
      case "RELEASE":
        return t("The release for this place caps it.", { context: "agent-connection-limit" });
      case "PROVIDER_CONSENT":
        return t("The provider has not granted it yet: the level below applies.", { context: "agent-connection-limit" });
      case "PERSONAL_IN_SPACE":
        return t("“On its own” is never offered for a personal account in a space.", { context: "agent-connection-limit" });
      case "RESTING":
        return t("The connection rests: paused, access revoked or not connected.", { context: "agent-connection-limit" });
      case null:
      case undefined:
        return null;
      default:
        return null;
    }
  };
};

/**
 * "Why may the agent not do this here?" (also for a stale link): one cell of a profile, from the
 * profile or from the deep link of a refusal (`?profile=<id>&capability=…&place=…&needed=…`). The chain of the three
 * limits with the one that stops, a change that had no effect there, who may change it, and the ways out, each with
 * the step that resolves it where there is one (never a button that does nothing).
 */
export const AgentConnectionPermissionExplainer = ({ profile, cell, onClose, onEditCell }: AgentConnectionPermissionExplainerProps) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, levelLabel } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const limitReason = useLimitReason();
  const connectionId = profile?.agentConnectionId ?? 0;
  const query = permissionsApi.useExplanationQuery(
    { connectionId, capability: cell?.capability ?? "", placeKey: cell?.placeKey ?? AGENT_CONNECTION_OWNER_PLACE_KEY, neededLevel: cell?.neededLevel ?? null },
    { skip: profile === null || cell === null },
  );
  const explanation = query.data?.explanation ?? null;
  const limits = wireElementsOf(explanation?.limits);
  const waysOut = wireElementsOf(explanation?.waysOut);
  const stops = explanation?.stoppingLimitKind ?? null;
  const neededLevel = explanation?.neededLevel ?? cell?.neededLevel ?? null;
  const placeLabel = explanation?.placeLabel ?? (cell?.placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY ? t("Only me", { context: "agent-connection-place" }) : "");
  const isStaleLink = explanation !== null && neededLevel !== null && stops === null;

  const title = stops !== null ? t("Why may %agentName% not do this here?", { context: "agent-connection-permissions", replacements: { agentName } }) : t("What %agentName% may do here", { context: "agent-connection-permissions", replacements: { agentName } });

  const wayOutAction = (wayOut: AgentConnectionPermissionWayOut) => {
    if (cell === null) return null;
    switch (wayOut.kind) {
      case "USE_AGENT_CONNECTION":
        return wayOut.agentConnectionId != null ? (
          <div className="flex flex-wrap gap-2">
            <Button type="button" size="sm" variant="outline" onClick={() => navigation.navigate({ view: "profile", connectionId: wayOut.agentConnectionId as number, cell: null })}>
              {t("Open its profile", { context: "agent-connection-way-out" })}
            </Button>
            <Button type="button" size="sm" variant="ghost" onClick={() => navigation.navigate({ view: "compare", connectionIds: [connectionId, wayOut.agentConnectionId as number] })}>
              {t("Compare", { context: "agent-connection-permissions" })}
            </Button>
          </div>
        ) : null;
      case "RELEASE":
        return explanation?.isViewerAbleToChange === true ? (
          <Button type="button" size="sm" onClick={() => onEditCell(cell.capability, cell.placeKey, wayOut.level ?? null)} disabled={!writesAllowed}>
            {t("Release", { context: "agent-connection-way-out" })}
          </Button>
        ) : null;
      case "RAISE_LEVEL":
        return explanation?.isViewerAbleToChange === true ? (
          <Button type="button" size="sm" onClick={() => onEditCell(cell.capability, AGENT_CONNECTION_OWNER_PLACE_KEY, wayOut.level ?? null)} disabled={!writesAllowed}>
            {t("Raise", { context: "agent-connection-way-out" })}
          </Button>
        ) : null;
      case "VIEW_CEILINGS":
        return (
          <Button type="button" size="sm" variant="outline" onClick={() => navigation.navigate({ view: "ceilings" })}>
            {t("View the ceilings", { context: "agent-connection-way-out" })}
          </Button>
        );
      case "PROVIDER_CONSENT":
        return navigation.requestConsent !== undefined && explanation?.isViewerAbleToChange === true ? (
          <Button type="button" size="sm" onClick={() => navigation.requestConsent?.(connectionId, cell.capability, wayOut.level ?? neededLevel ?? "READ")} disabled={!writesAllowed}>
            {t("Consent at %provider%", { context: "agent-connection-way-out", replacements: { provider: agentConnectionProviderName(profile?.provider) } })}
          </Button>
        ) : null;
      default:
        return null;
    }
  };

  return (
    <FormDrawer
      open={profile !== null && cell !== null}
      onClose={onClose}
      title={
        <span className="block">
          <span className="block">{title}</span>
          <span className="block truncate text-sm font-normal text-muted-foreground">{[capabilityLabel(cell?.capability), profile?.label, placeLabel].filter(Boolean).join(" · ")}</span>
        </span>
      }
    >
      <div className="space-y-4" data-testid="agent-connection-permission-explainer">
        {query.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
        {query.isError && <StatusCallout tone="destructive" title={toFormSubmitError(query.error, t("The explanation could not be loaded", { context: "agent-connection-permissions" })).message} />}
        {isStaleLink && (
          <StatusCallout
            tone="success"
            title={t("That is allowed by now.", { context: "agent-connection-permissions" })}
            description={t("The link pointed at %capability% in %place%. Today it holds “%level%”.", {
              context: "agent-connection-permissions",
              replacements: { capability: capabilityLabel(cell?.capability), place: placeLabel, level: levelLabel(explanation?.effectiveLevel, cell?.capability) },
            })}
          />
        )}
        {neededLevel !== null && !isStaleLink && explanation !== null && (
          <div className="flex flex-wrap items-center gap-2 rounded-xl bg-muted/50 px-3 py-2 text-sm">
            {t("The step needed", { context: "agent-connection-permissions" })}
            <PermissionLevelChip level={neededLevel} capability={cell?.capability} size="sm" />
          </div>
        )}
        {explanation?.changeWithoutEffect != null && (
          <StatusCallout
            tone="warning"
            title={t("That is why this change made no difference here:", { context: "agent-connection-permissions" })}
            description={
              <span className="flex flex-wrap items-center gap-2">
                <ChangeValues kindOrField={explanation.changeWithoutEffect.kind} fromValue={explanation.changeWithoutEffect.fromValue} toValue={explanation.changeWithoutEffect.toValue} profile={profile} capability={cell?.capability} />
                <AgentConnectionRelativeTime value={explanation.changeWithoutEffect.changeHistory?.createdTime ?? explanation.changeWithoutEffect.created ?? null} fallback="" />
              </span>
            }
          />
        )}
        {limits.length > 0 && (
          <ol className="grid gap-1.5" aria-label={t("The three limits", { context: "agent-connection-limit" })}>
            {limits.map((limit, index) => {
              const isStopping = limit.kind === stops || limit.isEnough === false;
              const text = AGENT_CONNECTION_LIMIT_TEXT[limit.kind ?? ""];
              const reason = limitReason(limit);
              return (
                <li
                  key={limit.kind ?? index}
                  className={cn("grid grid-cols-[1.5rem_minmax(0,1fr)_auto] items-center gap-x-2.5 gap-y-0.5 rounded-xl px-3 py-2.5", isStopping ? "bg-destructive/10 ring-1 ring-destructive" : "bg-muted/50")}
                  data-limit-kind={limit.kind}
                  data-stops={isStopping ? "" : undefined}
                >
                  <span className={cn("row-span-2 flex size-[22px] items-center justify-center self-start rounded-full text-[11.5px] font-extrabold", isStopping ? "bg-destructive text-white" : "bg-card ring-1 ring-input")}>{index + 1}</span>
                  <span className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                    {text !== undefined ? t(text.title, { context: "agent-connection-limit" }) : limit.kind}
                    <PermissionLevelChip
                      level={limit.level}
                      size="sm"
                      label={limit.kind === "RELEASE" && limit.level === "OFF" ? t("not released", { context: "agent-connection-place-mode" }) : limit.kind === "APPLICATION_CEILING" ? t("at most %level%", { context: "agent-connection-limit", replacements: { level: levelLabel(limit.level, cell?.capability) } }) : undefined}
                    />
                  </span>
                  <span className={cn("inline-flex items-center gap-1 text-xs font-bold whitespace-nowrap", isStopping ? "text-destructive" : "text-success")}>
                    {isStopping ? <X aria-hidden className="size-3.5" /> : <Check aria-hidden className="size-3.5" />}
                    {isStopping ? t("stops", { context: "agent-connection-limit" }) : t("enough", { context: "agent-connection-limit" })}
                  </span>
                  <span className={cn("col-span-2 text-xs", isStopping ? "text-foreground" : "text-muted-foreground")}>
                    {[reason, limit.detail, text !== undefined ? t(text.text, { context: "agent-connection-limit", replacements: { agentName } }) : null]
                      .filter((part): part is string => typeof part === "string" && part !== "")
                      // a sentence's own full stop does not stand before the separator
                      .map((part) => part.replace(/\.\s*$/, ""))
                      .join(" · ")}
                  </span>
                </li>
              );
            })}
            <li className="flex flex-wrap items-center gap-2 px-3 pt-1 text-sm font-semibold" data-testid="explainer-result">
              {t("Holds here:", { context: "agent-connection-permissions" })}
              <PermissionLevelChip level={explanation?.effectiveLevel} capability={cell?.capability} size="sm" />
              {neededLevel !== null && (
                <span className="font-normal text-muted-foreground">{t("needed: %level%", { context: "agent-connection-permissions", replacements: { level: levelLabel(neededLevel, cell?.capability) } })}</span>
              )}
            </li>
          </ol>
        )}
        {explanation !== null && stops !== null && (
          <p className="text-sm" data-testid="explainer-who-changes">
            {explanation.isChangeableByNobody === true
              ? t("Nobody changes it here: only the operator, with a release of the application.", { context: "agent-connection-permissions" })
              : explanation.isViewerAbleToChange === true
                ? t("You can change it.", { context: "agent-connection-permissions" })
                : t("Only %name% can change it.", { context: "agent-connection-permissions", replacements: { name: explanation.changeableByLabel ?? profile?.ownerLabel ?? "" } })}
          </p>
        )}
        {waysOut.length > 0 && (
          <section className="grid gap-2">
            <h3 className="text-xs font-bold tracking-wider text-muted-foreground uppercase">{t("This is how it works", { context: "agent-connection-way-out" })}</h3>
            {waysOut.map((wayOut, index) => {
              const text = AGENT_CONNECTION_WAY_OUT_TEXT[wayOut.kind ?? ""];
              const replacements = {
                agentName,
                connection: [wayOut.connectionLabel, wayOut.connectionAddress].filter(Boolean).join(" · "),
                level: levelLabel(wayOut.level, cell?.capability),
                owner: explanation?.changeableByLabel ?? profile?.ownerLabel ?? "",
              };
              return (
                <div key={`${wayOut.kind}-${index}`} className={cn("grid gap-1 rounded-xl border p-3", index === 0 && "border-brand-emphasis bg-brand-light/30")} data-way-out={wayOut.kind}>
                  <span className="flex flex-wrap items-center gap-2 font-semibold">
                    {text !== undefined ? t(text.title, { context: "agent-connection-way-out", replacements }) : wayOut.kind}
                    {index === 0 && <span className="rounded-full bg-success-soft px-2 text-[10.5px] font-bold text-success">{t("suggestion", { context: "agent-connection-way-out" })}</span>}
                  </span>
                  {text !== undefined && <span className="text-sm text-muted-foreground">{t(text.text, { context: "agent-connection-way-out", replacements })}</span>}
                  {wayOutAction(wayOut)}
                </div>
              );
            })}
          </section>
        )}
        <div className="flex flex-wrap gap-2 border-t pt-3">
          <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate({ view: "history", connectionId })}>
            <History aria-hidden />
            {t("History", { context: "agent-connection-permissions" })}
          </Button>
        </div>
      </div>
    </FormDrawer>
  );
};
