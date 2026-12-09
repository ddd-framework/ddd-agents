import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, Check, Pencil, User } from "lucide-react";
import { useIsNarrowScreen } from "../../conversations/use-narrow-screen";
import { wireElementsOf } from "../../wire/admin-wire";
import type { AgentConnectionCapability, AgentConnectionChoiceEntry, AgentConnectionChoiceRow } from "../agent-connections-types";
import { CapabilityIcon, ProviderMark } from "../connection-logos";
import { agentConnectionPlaceKeyOfAgentSpace } from "./agent-connection-permissions-format";
import { PermissionsViewHeader } from "./AgentConnectionPermissionProfileView";
import { PermissionLevelChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/**
 * "Which connection does the agent take?": per capability in one space the main connection, the other
 * connections the agent may take there, and the ones it may not (a personal account only on its owner's request). A
 * connection the viewer may change leads into the cell of that space in its profile ("Change main connections").
 */
export const AgentConnectionPermissionChoice = ({ agentSpaceId }: { agentSpaceId: number | null }) => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel, limitLabel } = usePermissionWords();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const query = permissionsApi.useChoiceQuery({ agentSpaceId });
  const table = query.data?.choice ?? null;
  const agentSpaces = wireElementsOf(query.data?.agentSpaces);
  const rows = wireElementsOf(table?.rows);
  const shownSpaceId = table?.agentSpaceId ?? agentSpaceId;
  const isNarrowScreen = useIsNarrowScreen();

  const openCell = (entry: AgentConnectionChoiceEntry, capability: string) => {
    if (entry.agentConnectionId == null || shownSpaceId == null) return;
    navigation.navigate({ view: "profile", connectionId: entry.agentConnectionId, cell: { capability, placeKey: agentConnectionPlaceKeyOfAgentSpace(shownSpaceId), neededLevel: null } });
  };

  const entryLine = (entry: AgentConnectionChoiceEntry, row: AgentConnectionChoiceRow, isAllowed: boolean) => (
    <li key={entry.agentConnectionId} className="flex flex-wrap items-center gap-2 py-1" data-connection-id={entry.agentConnectionId}>
      <ProviderMark provider={entry.provider ?? null} size="sm" />
      <span className="min-w-0">
        <b className="block truncate text-sm text-foreground">{entry.label}</b>
        <span className="block truncate text-xs text-muted-foreground">{[entry.externalAddress, entry.ownerLabel].filter(Boolean).join(" · ")}</span>
      </span>
      {isAllowed ? (
        <PermissionLevelChip level={entry.effectiveLevel} capability={row.capability} size="sm" />
      ) : entry.isOwnerRequestOnly === true ? (
        <span className="inline-flex items-center gap-1 text-xs font-semibold text-brand-ink" data-testid="choice-owner-request-only">
          <User aria-hidden className="size-3" />
          {t("only on the owner's request", { context: "agent-connection-choice" })}
        </span>
      ) : (
        <span className="text-xs text-muted-foreground">{limitLabel(entry.limitKind)}</span>
      )}
      {entry.mayChange === true && (
        <Button type="button" variant="link" size="sm" className="ml-auto h-auto p-0" onClick={() => openCell(entry, row.capability ?? "")} data-testid="choice-open-cell">
          <Pencil aria-hidden />
          {t("Change", { context: "agent-connection-choice" })}
        </Button>
      )}
    </li>
  );

  /** The main connection of a row, or why there is none (table cell and phone card). */
  const mainOf = (row: AgentConnectionChoiceRow) =>
    row.mainConnection != null ? (
      <ul>
        <li className="mb-1 inline-flex items-center gap-0.5 rounded-full bg-success-soft px-1.5 text-[10.5px] font-bold text-success">
          <Check aria-hidden className="size-3" />
          {t("main", { context: "agent-connection-permissions" })}
        </li>
        {entryLine(row.mainConnection, row, true)}
      </ul>
    ) : (
      <span className="text-xs text-muted-foreground">
        {wireElementsOf(row.allowedConnections).length > 0
          ? t("none: %agentName% asks which one", { context: "agent-connection-choice", replacements: { agentName } })
          : t("none", { context: "agent-connection-choice" })}
      </span>
    );
  const entriesOf = (entries: readonly AgentConnectionChoiceEntry[], row: AgentConnectionChoiceRow, isAllowed: boolean) =>
    entries.length > 0 ? <ul>{entries.map((entry) => entryLine(entry, row, isAllowed))}</ul> : <span className="text-muted-foreground">—</span>;

  return (
    <div className="grid gap-4" data-testid="agent-connection-permission-choice">
      <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(null)} className="-ml-2 w-fit">
        <ArrowLeft aria-hidden />
        {t("Connections")}
      </Button>
      <PermissionsViewHeader
        title={t("Which connection does %agentName% take?", { context: "agent-connection-choice", replacements: { agentName } })}
        description={t("Per capability in one space: the main connection first, then the others %agentName% may take there. Change it in the profile of the connection.", { context: "agent-connection-choice", replacements: { agentName } })}
        actions={
          agentSpaces.length > 0 ? (
            <Select value={shownSpaceId != null ? String(shownSpaceId) : undefined} onValueChange={(value) => navigation.navigate({ view: "choice", agentSpaceId: Number(value) })}>
              <SelectTrigger className="h-8 w-auto min-w-44" aria-label={t("Space", { context: "agent-connection-choice" })} data-testid="choice-space">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {agentSpaces.map((agentSpace) => (
                  <SelectItem key={agentSpace.referenceId} value={String(agentSpace.referenceId)}>
                    {agentSpace.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          ) : undefined
        }
      />
      {query.isError && <StatusCallout tone="destructive" title={toFormSubmitError(query.error, t("The main connections could not be loaded", { context: "agent-connection-choice" })).message} />}
      {query.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
      {query.isSuccess && table === null && <p className="text-sm text-muted-foreground">{t("No connection reaches a space yet.", { context: "agent-connection-choice" })}</p>}
      {table !== null && table.agentSpaceDescription != null && table.agentSpaceDescription !== "" && <p className="text-sm text-muted-foreground">{table.agentSpaceDescription}</p>}
      {table !== null && rows.length === 0 && <p className="text-sm text-muted-foreground">{t("%agentName% takes no connection in this space.", { context: "agent-connection-choice", replacements: { agentName } })}</p>}
      {rows.length > 0 && isNarrowScreen && (
        <ul className="grid gap-3" data-testid="choice-cards">
          {rows.map((row) => (
            <li key={row.capability} className="grid gap-2.5 rounded-2xl border bg-card p-4 text-sm" data-capability={row.capability}>
              <span className="inline-flex items-center gap-2 font-semibold">
                <CapabilityIcon provider={null} capability={(row.capability ?? "MAIL") as AgentConnectionCapability} />
                {capabilityLabel(row.capability)}
              </span>
              {[
                { id: "main", title: t("Main connection", { context: "agent-connection-choice" }), content: mainOf(row) },
                { id: "allowed", title: t("Also allowed", { context: "agent-connection-choice" }), content: entriesOf(wireElementsOf(row.allowedConnections), row, true) },
                { id: "not-allowed", title: t("Not allowed here", { context: "agent-connection-choice" }), content: entriesOf(wireElementsOf(row.notAllowedConnections), row, false) },
              ].map((section) => (
                <div key={section.id} className="grid gap-1 border-t pt-2">
                  <span className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">{section.title}</span>
                  {section.content}
                </div>
              ))}
            </li>
          ))}
        </ul>
      )}
      {rows.length > 0 && !isNarrowScreen && (
        <div className="overflow-x-auto rounded-2xl border bg-card">
          <table className="w-full min-w-[52rem] text-sm">
            <thead>
              <tr className="border-b text-left text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                <th className="px-3 py-2">{t("Capability", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("Main connection", { context: "agent-connection-choice" })}</th>
                <th className="px-3 py-2">{t("Also allowed", { context: "agent-connection-choice" })}</th>
                <th className="px-3 py-2">{t("Not allowed here", { context: "agent-connection-choice" })}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const allowed = wireElementsOf(row.allowedConnections);
                const notAllowed = wireElementsOf(row.notAllowedConnections);
                return (
                  <tr key={row.capability} className="border-b align-top last:border-b-0" data-capability={row.capability}>
                    <th scope="row" className="px-3 py-2.5 text-left font-semibold">
                      <span className="inline-flex items-center gap-2">
                        <CapabilityIcon provider={null} capability={(row.capability ?? "MAIL") as AgentConnectionCapability} />
                        {capabilityLabel(row.capability)}
                      </span>
                    </th>
                    <td className="px-3 py-2.5" data-testid="choice-main">
                      {mainOf(row)}
                    </td>
                    <td className="px-3 py-2.5" data-testid="choice-allowed">
                      {entriesOf(allowed, row, true)}
                    </td>
                    <td className="px-3 py-2.5" data-testid="choice-not-allowed">
                      {entriesOf(notAllowed, row, false)}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
};
