import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Info } from "lucide-react";
import { useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionPermissionChangeLine, AgentConnectionPurpose } from "../agent-connections-types";
import { usePermissionWords } from "../permissions/permission-parts";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { useAgentConnectionAccount } from "./account-context";


const CHOICE_TEXT: Readonly<Record<AgentConnectionPurpose, { title: string; text: string }>> = {
  PERSONAL: {
    title: m("Mine", { context: "agent-connection-account" }),
    text: m("Your own account. %agentName% uses it for you. A team only gets what you share.", { context: "agent-connection-account" }),
  },
  AGENT: {
    title: m("%agentName%'s", { context: "agent-connection-account" }),
    text: m("An account %agentName% runs itself. It works with it for the team, also in Slack.", { context: "agent-connection-account" }),
  },
  TEAM: {
    title: m("A team's", { context: "agent-connection-account" }),
    text: m("A shared mailbox or calendar. The team works with it through %agentName%.", { context: "agent-connection-account" }),
  },
};

/**
 * Question 1 of a new account: three answers with one line each, "Das stellt diese Wahl ein" with the
 * starting values the choice sets (from the purpose preview), and "So übernehmen". An account without an owner offers
 * only the agent's and a team's. Until it is answered the agent does not use the account.
 */
export const AgentConnectionPurposeSetup = () => {
  const { t } = useTranslate();
  const { writesAllowed } = useAgentConnectionsContext();
  const { connection, profile, mayChange } = useAgentConnectionAccount();
  const { agentName, capabilityLabel, levelLabel, placeLevelLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const choices: AgentConnectionPurpose[] = connection.ownership === "AGENT_OWNED" ? ["AGENT", "TEAM"] : ["PERSONAL", "AGENT", "TEAM"];
  const [chosen, setChosen] = useState<AgentConnectionPurpose | null>(connection.ownership === "AGENT_OWNED" ? "AGENT" : null);
  const preview = permissionsApi.usePurposePreviewQuery({ connectionId: connection.connectionId, purpose: chosen ?? "PERSONAL" }, { skip: chosen === null });
  const [setPurpose, state] = permissionsApi.useSetPurposeMutation();
  const lines = wireElementsOf(preview.data?.preview?.lines);
  const describe = (line: AgentConnectionPermissionChangeLine): string => {
    switch (line.field) {
      case "LEVEL":
        return `${capabilityLabel(line.capability)}: ${levelLabel(line.toValue, line.capability)}`;
      case "PLACE":
        return t("Shared with %place%: %value%", { context: "agent-connection-account", replacements: { place: line.placeLabel ?? "", value: placeLevelLabel(line.toValue, line.capability) } });
      case "APPROVER":
        return line.toValue === "ASKER" ? t("Who asks confirms.", { context: "agent-connection-account" }) : t("You confirm.", { context: "agent-connection-account" });
      case "MAIN":
        return t("%agentName% takes it first there for %capability%.", { context: "agent-connection-account", replacements: { agentName, capability: capabilityLabel(line.capability) } });
      default:
        return "";
    }
  };
  const apply = async () => {
    if (chosen === null) return;
    try {
      await setPurpose({
        connectionId: connection.connectionId,
        purpose: chosen,
        acceptedLineKeys: lines.filter((line) => line.isRaise === true && line.lineKey != null).map((line) => line.lineKey as string),
      }).unwrap();
      notify.success(t("Saved: %agentName% starts with these values", { context: "agent-connection-account", replacements: { agentName } }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The purpose could not be saved", { context: "agent-connection-purpose" })));
    }
  };
  const canWrite = mayChange && writesAllowed && profile !== null;
  return (
    <div className="grid gap-3 border-t pt-3" data-testid="agent-connection-purpose-setup">
      <div className={cn("grid gap-3", choices.length === 3 ? "sm:grid-cols-3" : "sm:grid-cols-2")}>
        {choices.map((purpose) => {
          const isChosen = chosen === purpose;
          return (
            <button
              key={purpose}
              type="button"
              disabled={!canWrite}
              aria-pressed={isChosen}
              onClick={() => setChosen(purpose)}
              className={cn("grid gap-1 rounded-xl border bg-card p-3 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring", isChosen ? "border-foreground ring-1 ring-foreground" : "hover:bg-muted")}
              data-purpose={purpose}
            >
              <span className="flex items-center gap-2 text-sm font-bold">
                <span className={cn("flex size-4 items-center justify-center rounded-full border", isChosen ? "border-foreground" : "border-input")}>{isChosen && <span className="size-2 rounded-full bg-foreground" />}</span>
                {t(CHOICE_TEXT[purpose].title, { context: "agent-connection-account", replacements: { agentName } })}
              </span>
              <span className="text-xs text-muted-foreground">{t(CHOICE_TEXT[purpose].text, { context: "agent-connection-account", replacements: { agentName } })}</span>
            </button>
          );
        })}
      </div>
      {chosen !== null && (
        <div className="flex gap-2.5 rounded-xl bg-muted p-3 text-sm">
          <Info aria-hidden className="mt-0.5 size-4 shrink-0" />
          <span className="grid gap-0.5">
            <b>{t("What this choice sets", { context: "agent-connection-account" })}</b>
            <span className="text-muted-foreground">{preview.isLoading ? t("Loading …", { context: "agent-connection-account" }) : lines.map(describe).filter((text) => text !== "").join(" · ")}</span>
          </span>
        </div>
      )}
      <div className="flex flex-wrap items-center gap-3">
        <Button type="button" onClick={() => void apply()} disabled={!canWrite || chosen === null || state.isLoading || preview.isLoading}>
          {t("Take it like this", { context: "agent-connection-account" })}
        </Button>
        <span className="text-sm text-muted-foreground">{t("Afterwards you can change every row.", { context: "agent-connection-account" })}</span>
      </div>
    </div>
  );
};
