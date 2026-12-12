import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { Hand } from "lucide-react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionChange, AgentConnectionPermissionWayOut } from "../agent-connections-types";
import { AgentConnectionDayTime } from "../connection-parts";
import { AGENT_CONNECTION_OWNER_PLACE_KEY, agentConnectionPlaceKeyOfAgentSpace, agentSpaceIdOfAgentConnectionPlaceKey } from "../permissions/agent-connection-permissions-values";
import { usePermissionWords } from "../permissions/permission-parts";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { useAgentConnectionAccount } from "./account-context";
import type { AgentConnectionAccountNotice } from "./agent-connection-account-values";
import { useAgentConnectionTeamNameOf } from "./use-team-names";


export interface AgentConnectionWhyNoticeProps {
  notice: AgentConnectionAccountNotice;
  onClose: () => void;
  /** Opens the row of a capability in a place with the step preselected (the fix "share" / "raise"). */
  onOpenRow: (capability: string, placeKey: string, level: string | null) => void;
  /** Starts the provider's consent for a capability up to a level. */
  onConsent: (capability: string, level: string) => void;
}

/**
 * "Why may the agent not do this here?": the notice a refusal link opens on top of the account. One sentence
 * names what stopped the agent (who asked, where, when — from the REFUSED change the link carries), one button fixes the
 * cause (share or raise opens the row with the step preselected; missing consent goes to the provider), the other ways
 * out are text. Opened by someone who cannot change the account, it has no button.
 */
export const AgentConnectionWhyNotice = ({ notice, onClose, onOpenRow, onConsent }: AgentConnectionWhyNoticeProps) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const { writesAllowed } = useAgentConnectionsContext();
  const { connection, mayChange, hrefs } = useAgentConnectionAccount();
  const { agentName, capabilityLabel, levelLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const changesQuery = permissionsApi.useChangesQuery({ connectionId: connection.connectionId, kinds: ["REFUSED"], limit: 50 }, { skip: notice.refusalChangeId === null });
  const refusal: AgentConnectionPermissionChange | null =
    notice.refusalChangeId === null ? null : (wireElementsOf(changesQuery.data?.changes).find((change) => Number(change.id) === notice.refusalChangeId) ?? null);
  const names = wireElementsOf(changesQuery.data?.names);
  const capability = notice.capability ?? refusal?.capability ?? null;
  const placeKey = notice.placeKey ?? (refusal?.agentSpaceId != null ? agentConnectionPlaceKeyOfAgentSpace(refusal.agentSpaceId) : AGENT_CONNECTION_OWNER_PLACE_KEY);
  const neededLevel = notice.neededLevel ?? refusal?.neededValue ?? null;
  const explanationQuery = permissionsApi.useExplanationQuery({ connectionId: connection.connectionId, capability: capability ?? "", placeKey, neededLevel }, { skip: capability === null });
  const explanation = explanationQuery.data?.explanation ?? null;
  const waysOut = wireElementsOf(explanation?.waysOut);
  const askerLabel = refusal?.actingAccountId != null ? (names.find((name) => name.kind === "ACCOUNT" && name.referenceId === refusal.actingAccountId)?.label ?? null) : null;
  // a team by its name, read on the client: never the server's English description of a space
  const teamNameOf = useAgentConnectionTeamNameOf();
  const placeLabel = teamNameOf(agentSpaceIdOfAgentConnectionPlaceKey(placeKey)) ?? explanation?.placeLabel ?? refusal?.placeLabel ?? "";
  // the wire carries the time of a change in its change history, not in `created`
  const refusedAt = refusal?.changeHistory?.createdTime ?? refusal?.created ?? null;
  // the owner's place has its own sentence ("in deinen eigenen Gesprächen"), not the server's row label ("Nur ich")
  const isOwnerPlace = placeKey === AGENT_CONNECTION_OWNER_PLACE_KEY;
  const capabilityName = capability !== null ? capabilityLabel(capability) : "";
  const isNowAllowed = explanation !== null && (explanation.stoppingLimitKind ?? null) === null && neededLevel !== null;
  const canFix = mayChange && writesAllowed && explanation?.isViewerAbleToChange !== false;

  const stopSentence = (() => {
    switch (explanation?.stoppingLimitKind) {
      case "RELEASE":
        return t("%capability% is not shared with %place%.", { context: "agent-connection-account", replacements: { capability: capabilityName, place: placeLabel } });
      case "CONNECTION_LEVEL":
        return t("%capability% stands at “%level%”.", { context: "agent-connection-account", replacements: { capability: capabilityName, level: levelLabel(explanation.effectiveLevel, capability) } });
      case "APPLICATION_CEILING":
        return t("The application allows %capability% at most at “%level%”. Only the operator changes that.", { context: "agent-connection-account", replacements: { capability: capabilityName, level: levelLabel(explanation.effectiveLevel, capability) } });
      default:
        return null;
    }
  })();

  const primary = (() => {
    if (!canFix || capability === null) return null;
    const fix = waysOut.find((wayOut) => wayOut.kind === "RELEASE" || wayOut.kind === "RAISE_LEVEL" || wayOut.kind === "PROVIDER_CONSENT");
    if (fix === undefined) return null;
    if (fix.kind === "PROVIDER_CONSENT") {
      return (
        <Button type="button" size="sm" onClick={() => onConsent(capability, fix.level ?? neededLevel ?? "SEND_BY_RULE")}>
          {t("Agree at the provider", { context: "agent-connection-account" })}
        </Button>
      );
    }
    const label =
      fix.kind === "RELEASE"
        ? t("Share %capability% with %place% …", { context: "agent-connection-account", replacements: { capability: capabilityName, place: placeLabel } })
        : t("Choose a step …", { context: "agent-connection-account" });
    return (
      <Button type="button" size="sm" onClick={() => onOpenRow(capability, fix.kind === "RAISE_LEVEL" ? AGENT_CONNECTION_OWNER_PLACE_KEY : placeKey, fix.level ?? neededLevel)}>
        {label}
      </Button>
    );
  })();

  const otherWay = (wayOut: AgentConnectionPermissionWayOut) => {
    if (wayOut.kind === "USE_AGENT_CONNECTION" && wayOut.agentConnectionId != null) {
      return (
        <li key={`${wayOut.kind}-${wayOut.agentConnectionId}`}>
          <b>{t("Already works:", { context: "agent-connection-account" })}</b> {t("%name% may do it in %place%.", { context: "agent-connection-account", replacements: { name: wayOut.connectionLabel ?? "", place: placeLabel } })}{" "}
          <Link href={hrefs.account(wayOut.agentConnectionId)} className="font-semibold text-brand-emphasis underline-offset-2 hover:underline">
            {t("Open", { context: "agent-connection-account" })}
          </Link>
        </li>
      );
    }
    if (wayOut.kind === "OWNER_REQUEST") {
      return (
        <li key={wayOut.kind}>
          <b>{t("Just this once:", { context: "agent-connection-account" })}</b> {t("Write yourself in the conversation “send it with my account”. %agentName% makes exactly this step after your yes.", { context: "agent-connection-account", replacements: { agentName } })}
        </li>
      );
    }
    if (wayOut.kind === "ASK_OWNER") {
      return (
        <li key={wayOut.kind}>
          {t("The account belongs to %owner%. Only they can change this.", { context: "agent-connection-account", replacements: { owner: explanation?.changeableByLabel ?? "" } })}
        </li>
      );
    }
    return null;
  };

  return (
    <section className="rounded-2xl bg-warning-soft p-4 sm:p-5" data-testid="agent-connection-why-notice" role="status">
      <p className="flex flex-wrap items-center gap-2 text-sm font-bold">
        <Hand aria-hidden className="size-4" />
        {isNowAllowed ? t("This works now", { context: "agent-connection-account" }) : t("%agentName% was stopped here", { context: "agent-connection-account", replacements: { agentName } })}
        {refusedAt != null && (
          <span className="font-semibold">
            · <AgentConnectionDayTime value={refusedAt} fallback="" />
          </span>
        )}
      </p>
      <p className="mt-1.5 text-sm">
        {askerLabel !== null && capability !== null && isOwnerPlace
          ? t("%asker% asked %agentName% in your own conversations for a step with %capability% of this account.", { context: "agent-connection-account", replacements: { asker: askerLabel, agentName, capability: capabilityName } })
          : askerLabel !== null && capability !== null
          ? t("%asker% asked %agentName% in %place% for a step with %capability% of this account.", { context: "agent-connection-account", replacements: { asker: askerLabel, agentName, place: placeLabel, capability: capabilityName } })
          : capability !== null && isOwnerPlace
            ? t("%agentName% needed %capability% of this account in your own conversations.", { context: "agent-connection-account", replacements: { agentName, capability: capabilityName } })
          : capability !== null
            ? t("%agentName% needed %capability% of this account in %place%.", { context: "agent-connection-account", replacements: { agentName, place: placeLabel, capability: capabilityName } })
            : null}{" "}
        {stopSentence !== null && <b>{stopSentence}</b>}
      </p>
      <div className="mt-3 flex flex-wrap gap-2">
        {!isNowAllowed && primary}
        <Button type="button" size="sm" variant="outline" onClick={onClose}>
          {t("Close", { context: "agent-connection-account" })}
        </Button>
      </div>
      {waysOut.length > 0 && <ul className="mt-3 grid gap-1 text-sm">{waysOut.map(otherWay)}</ul>}
    </section>
  );
};
