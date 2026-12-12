import { ChevronRight } from "lucide-react";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import { useState } from "react";
import { wireElementsOf } from "../../wire/admin-wire";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionChoiceEntry, AgentConnectionChoiceRow } from "../agent-connections-types";
import { CapabilityIcon } from "../connection-logos";
import { usePermissionWords } from "../permissions/permission-parts";
import { usePermissionsApi } from "../permissions/use-permissions-api";
import { type AgentConnectionsHrefs, agentConnectionNotAllowedGroupsOf, sortAgentConnectionCapabilities } from "./agent-connection-account-values";


/** The select's value for "the agent asks every time" (no standard account). */
const ASK_EVERY_TIME = "ASK";

/** The place a table is shown for: the viewer's own conversations or a team. */
type ChoicePlace = { kind: "owner" } | { kind: "team"; agentSpaceId: number };

const placeValueOf = (place: ChoicePlace): string => (place.kind === "owner" ? "owner" : `space-${place.agentSpaceId}`);

/**
 * "Standard-Accounts": which account the agent takes first, per place (the viewer's own conversations, C4b,
 * or a team) and capability. The order in four steps, then a table: capability | "the agent takes first" (a select of the
 * accounts that may, or "the agent asks every time") | the others that can do it there too. The footnote names the accounts
 * that may not (a personal one only on its owner's request). A change sets `isMain` (C4, `agentSpaceId` null = own).
 */
export const AgentConnectionStandardAccounts = ({ hrefs }: { hrefs: AgentConnectionsHrefs }) => {
  const { t } = useTranslate();
  const Link = useLinkComponent();
  const { api, writesAllowed } = useAgentConnectionsContext();
  const { agentName, capabilityLabel, levelLabel } = usePermissionWords();
  const permissionsApi = usePermissionsApi();
  const [place, setPlace] = useState<ChoicePlace | null>(null);
  const teamsQuery = permissionsApi.useChoiceQuery({});
  const teams = wireElementsOf(teamsQuery.data?.agentSpaces).filter((space) => space.referenceId != null);
  const shownPlace: ChoicePlace = place ?? (teams[0]?.referenceId != null ? { kind: "team", agentSpaceId: teams[0].referenceId } : { kind: "owner" });
  const query = permissionsApi.useChoiceQuery(shownPlace.kind === "owner" ? { ownPlace: true } : { agentSpaceId: shownPlace.agentSpaceId });
  const table = query.data?.choice ?? null;
  const rows = sortAgentConnectionCapabilities(wireElementsOf(table?.rows));
  const [setMain, mainState] = (api.useSetAgentConnectionMainMutation ?? NO_SET_MAIN)();
  const agentSpaceId = shownPlace.kind === "owner" ? null : shownPlace.agentSpaceId;
  const placeLabel = shownPlace.kind === "owner" ? t("your own conversations", { context: "agent-connection-account" }) : (teams.find((team) => team.referenceId === shownPlace.agentSpaceId)?.label ?? "");

  const choose = async (row: AgentConnectionChoiceRow, value: string) => {
    const capability = row.capability ?? "";
    try {
      if (value === ASK_EVERY_TIME) {
        const current = row.mainConnection?.agentConnectionId;
        if (current != null) await setMain({ connectionId: current, agentSpaceId, capability, isMain: false }).unwrap();
      } else await setMain({ connectionId: Number(value), agentSpaceId, capability, isMain: true }).unwrap();
      notify.success(t("Saved", { context: "agent-connection-account" }));
    } catch (error) {
      notify.submitError(toFormSubmitError(error, t("The standard account could not be saved", { context: "agent-connection-account" })));
    }
  };

  const steps = [
    t("the account you name", { context: "agent-connection-account" }),
    t("the standard here", { context: "agent-connection-account" }),
    t("the only one that can", { context: "agent-connection-account" }),
    t("otherwise %agentName% asks", { context: "agent-connection-account", replacements: { agentName } }),
  ];
  const entryName = (entry: AgentConnectionChoiceEntry) => entry.label ?? entry.externalAddress ?? "";
  // one line per account and reason, its capabilities together ("Google · Jana (Mail, Calendar, Contacts, not shared here)")
  const notAllowed = agentConnectionNotAllowedGroupsOf(rows);
  return (
    <div className="grid gap-4 p-4" data-testid="agent-connection-standard-accounts">
      {/* the order in one line */}
      <section className="grid gap-2">
        <h2 className="text-lg font-bold tracking-tight">{t("Which account does %agentName% take?", { context: "agent-connection-account", replacements: { agentName } })}</h2>
        <ol className="flex flex-wrap items-center gap-x-2 gap-y-1.5 text-sm text-muted-foreground" data-testid="agent-connection-standard-order">
          {steps.map((step, index) => (
            <li key={step} className="flex items-center gap-2">
              {index > 0 && <ChevronRight aria-hidden className="size-3.5 opacity-60" />}
              <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-[11px] font-bold text-foreground">{index + 1}</span>
              {step}
            </li>
          ))}
        </ol>
      </section>
      <section className="grid gap-3 rounded-2xl border bg-card p-4 shadow-xs">
        {/* the place choice only when there is more than one team; otherwise the table is the one team's */}
        {teams.length > 1 && (
        <div className="flex flex-wrap items-center gap-3">
          <span className="text-sm font-semibold">{t("Where", { context: "agent-connection-account" })}</span>
          <Select
            value={placeValueOf(shownPlace)}
            onValueChange={(value) => setPlace(value === "owner" ? { kind: "owner" } : { kind: "team", agentSpaceId: Number(value.replace("space-", "")) })}
          >
            <SelectTrigger className="h-8 w-60" aria-label={t("Where", { context: "agent-connection-account" })}>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {teams.map((team) => (
                <SelectItem key={team.referenceId} value={`space-${team.referenceId}`}>
                  {team.label}
                </SelectItem>
              ))}
              <SelectItem value="owner">{t("Your own conversations", { context: "agent-connection-account" })}</SelectItem>
            </SelectContent>
          </Select>
        </div>
        )}
        {query.isLoading ? (
          <p className="text-sm text-muted-foreground">{t("Loading …", { context: "agent-connection-account" })}</p>
        ) : rows.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t("No account works in %place% yet.", { context: "agent-connection-account", replacements: { place: placeLabel } })}</p>
        ) : (
          <div className="overflow-x-auto rounded-xl border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{t("In %place% for", { context: "agent-connection-account", replacements: { place: placeLabel } })}</TableHead>
                  <TableHead>{t("%agentName% takes first", { context: "agent-connection-account", replacements: { agentName } })}</TableHead>
                  <TableHead>{t("Can do it there too", { context: "agent-connection-account" })}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((row) => {
                  const allowed = wireElementsOf(row.allowedConnections);
                  const candidates = [...(row.mainConnection != null ? [row.mainConnection] : []), ...allowed.filter((entry) => entry.agentConnectionId !== row.mainConnection?.agentConnectionId)];
                  const others = row.mainConnection == null && candidates.length === 1 ? [] : candidates.filter((entry) => entry.agentConnectionId !== row.mainConnection?.agentConnectionId);
                  const mayChange = candidates.some((entry) => entry.mayChange === true);
                  return (
                    <TableRow key={row.capability} data-capability={row.capability}>
                      <TableCell>
                        <span className="flex items-center gap-2 font-medium">
                          <CapabilityIcon provider={row.mainConnection?.provider ?? "GOOGLE"} capability={row.capability as never} className="size-4" />
                          {capabilityLabel(row.capability)}
                        </span>
                      </TableCell>
                      <TableCell>
                        {row.mainConnection == null && candidates.length === 1 ? (
                          // step 3 of the order: the only account that can is taken first anyway, nothing to choose
                          <span className="inline-flex flex-wrap items-center gap-2 text-sm font-medium" data-testid="agent-connection-standard-only">
                            {entryName(candidates[0] as AgentConnectionChoiceEntry)} · {levelLabel(candidates[0]?.effectiveLevel, row.capability)}
                            <span className="inline-flex h-6 items-center rounded-full bg-muted px-2.5 text-xs font-medium text-muted-foreground">{t("only account", { context: "agent-connection-account" })}</span>
                          </span>
                        ) : (
                        <Select value={row.mainConnection?.agentConnectionId != null ? String(row.mainConnection.agentConnectionId) : ASK_EVERY_TIME} onValueChange={(value) => void choose(row, value)} disabled={!writesAllowed || !mayChange || mainState.isLoading}>
                          <SelectTrigger className="h-8 w-64" aria-label={t("Standard account for %capability%", { context: "agent-connection-account", replacements: { capability: capabilityLabel(row.capability) } })}>
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            {candidates.map((entry) => (
                              <SelectItem key={entry.agentConnectionId} value={String(entry.agentConnectionId)}>
                                {entryName(entry)} · {levelLabel(entry.effectiveLevel, row.capability)}
                              </SelectItem>
                            ))}
                            <SelectItem value={ASK_EVERY_TIME}>{t("%agentName% asks every time", { context: "agent-connection-account", replacements: { agentName } })}</SelectItem>
                          </SelectContent>
                        </Select>
                        )}
                      </TableCell>
                      <TableCell className="text-sm text-muted-foreground">
                        {others.length === 0
                          ? "—"
                          : others.map((entry, index) => (
                              <span key={entry.agentConnectionId}>
                                {index > 0 && ", "}
                                <Link href={hrefs.account(entry.agentConnectionId as number)} className="underline-offset-2 hover:underline">
                                  {entryName(entry)}
                                </Link>
                              </span>
                            ))}
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
          </div>
        )}
        {notAllowed.length > 0 && (
          <p className="text-xs text-muted-foreground">
            {t("Not in it:", { context: "agent-connection-account" })}{" "}
            {notAllowed
              .map(({ entry, capabilities, isOwnerRequestOnly }) => {
                const capability = capabilities.map((value) => capabilityLabel(value)).join(", ");
                return isOwnerRequestOnly
                  ? t("%name% (%capability%, only when its owner asks)", { context: "agent-connection-account", replacements: { name: entryName(entry), capability } })
                  : t("%name% (%capability%, not shared here)", { context: "agent-connection-account", replacements: { name: entryName(entry), capability } });
              })
              .join(" · ")}
          </p>
        )}
      </section>
    </div>
  );
};

/** Stands in for the main hook of an api without it: every change fails. */
const NO_SET_MAIN = (() => [() => ({ unwrap: () => Promise.reject(new Error("This server does not set standard accounts.")) }), { isLoading: false }]) as unknown as NonNullable<
  ReturnType<typeof useAgentConnectionsContext>["api"]["useSetAgentConnectionMainMutation"]
>;
