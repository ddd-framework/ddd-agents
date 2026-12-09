import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent } from "@mgamadeus/ddd-admin-ui/primitives";
import { ArrowLeft, History, Lock } from "lucide-react";
import { wireElementsOf } from "../../wire/admin-wire";
import { agentConnectionProviderName } from "../agent-connection-format";
import { CapabilityIcon, ProviderMark } from "../connection-logos";
import type { AgentConnectionCapability } from "../agent-connections-types";
import { PermissionsViewHeader } from "./AgentConnectionPermissionProfileView";
import { PermissionLevelChip, usePermissionWords } from "./permission-parts";
import { usePermissionsNavigation } from "./permissions-navigation";
import { usePermissionsApi } from "./use-permissions-api";

/**
 * The application's ceilings, read-only: per capability the highest level for all providers and per
 * provider, what they cap now (with the connections above a ceiling), and how a ceiling works. Changed only in the
 * application's configuration, with a release.
 */
export const AgentConnectionPermissionCeilings = () => {
  const { t } = useTranslate();
  const { agentName, capabilityLabel } = usePermissionWords();
  const navigation = usePermissionsNavigation();
  const permissionsApi = usePermissionsApi();
  const query = permissionsApi.useCeilingsQuery();
  const ceilings = wireElementsOf(query.data?.ceilings);
  const providers = [...new Set(ceilings.flatMap((ceiling) => wireElementsOf(ceiling.providerLevels).map((entry) => entry.capability ?? "")))].filter((provider) => provider !== "");
  const capped = ceilings.flatMap((ceiling) => wireElementsOf(ceiling.cappedConnections));

  return (
    <div className="grid gap-4" data-testid="agent-connection-permission-ceilings">
      <Button type="button" variant="ghost" size="sm" onClick={() => navigation.navigate(null)} className="-ml-2 w-fit">
        <ArrowLeft aria-hidden />
        {t("Connections")}
      </Button>
      <PermissionsViewHeader
        title={t("Ceilings of the application", { context: "agent-connection-permissions" })}
        description={t("The most %agentName% may do in this application, per capability and provider. No level and no release goes above it.", { context: "agent-connection-permissions", replacements: { agentName } })}
        actions={
          <span className="inline-flex h-7 items-center gap-1.5 rounded-full bg-muted px-3 text-xs font-semibold">
            <Lock aria-hidden className="size-3.5" />
            {t("View only", { context: "agent-connection-permissions" })}
          </span>
        }
      />
      {query.isError && <StatusCallout tone="destructive" title={toFormSubmitError(query.error, t("The ceilings could not be loaded", { context: "agent-connection-permissions" })).message} />}
      {query.isLoading && <p className="text-sm text-muted-foreground">{t("Loading…")}</p>}
      {ceilings.length > 0 && (
        <div className="overflow-x-auto rounded-2xl border bg-card">
          <table className="w-full min-w-[40rem] text-sm">
            <thead>
              <tr className="border-b text-left text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                <th className="sticky left-0 z-10 bg-card px-3 py-2">{t("Capability", { context: "agent-connection-permissions" })}</th>
                <th className="px-3 py-2">{t("All providers", { context: "agent-connection-permissions" })}</th>
                {providers.map((provider) => (
                  <th key={provider} className="px-3 py-2">
                    {agentConnectionProviderName(provider)}
                  </th>
                ))}
                <th className="px-3 py-2">{t("Effect now", { context: "agent-connection-permissions" })}</th>
              </tr>
            </thead>
            <tbody>
              {ceilings.map((ceiling) => {
                const cappedCount = wireElementsOf(ceiling.cappedConnections).length;
                const providerLevels = wireElementsOf(ceiling.providerLevels);
                return (
                  <tr key={ceiling.capability} className="border-b last:border-b-0" data-capability={ceiling.capability}>
                    <td className="sticky left-0 z-10 bg-card px-3 py-2.5">
                      <span className="flex items-center gap-2 font-semibold">
                        <CapabilityIcon provider={null} capability={(ceiling.capability ?? "MAIL") as AgentConnectionCapability} />
                        {capabilityLabel(ceiling.capability)}
                      </span>
                    </td>
                    <td className="px-3 py-2.5">
                      <PermissionLevelChip level={ceiling.allProvidersLevel} capability={ceiling.capability} label={ceiling.allProvidersLevel === "OFF" ? t("Not offered", { context: "agent-connection-permissions" }) : undefined} />
                    </td>
                    {providers.map((provider) => {
                      const level = providerLevels.find((entry) => entry.capability === provider)?.level ?? null;
                      return (
                        <td key={provider} className="px-3 py-2.5">
                          {level === null ? <span className="text-muted-foreground">—</span> : <PermissionLevelChip level={level} capability={ceiling.capability} label={level === "OFF" ? t("Not offered", { context: "agent-connection-permissions" }) : undefined} />}
                        </td>
                      );
                    })}
                    <td className="px-3 py-2.5 text-muted-foreground">
                      {ceiling.allProvidersLevel === "OFF" ? (
                        t("tools not offered", { context: "agent-connection-permissions" })
                      ) : cappedCount === 0 ? (
                        t("caps nothing", { context: "agent-connection-permissions" })
                      ) : (
                        <b className="text-warning">{cappedCount === 1 ? t("caps 1 connection", { context: "agent-connection-permissions" }) : t("caps %count% connections", { context: "agent-connection-permissions", replacements: { count: cappedCount } })}</b>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      <div className="grid items-start gap-3 md:grid-cols-2">
        <Card className="gap-0 py-0">
          <CardContent className="grid gap-3 p-4">
            <h3 className="text-[15px] font-bold">
              {capped.length === 0
                ? t("No connection is above a ceiling", { context: "agent-connection-permissions" })
                : capped.length === 1
                  ? t("1 connection is above a ceiling", { context: "agent-connection-permissions" })
                  : t("%count% connections are above a ceiling", { context: "agent-connection-permissions", replacements: { count: capped.length } })}
            </h3>
            {capped.map((entry) => (
              <button
                key={`${entry.agentConnectionId}-${entry.capability}`}
                type="button"
                className="flex flex-wrap items-center gap-2.5 rounded-xl p-1 text-left hover:bg-muted/40"
                onClick={() => entry.agentConnectionId !== undefined && navigation.navigate({ view: "profile", connectionId: entry.agentConnectionId, cell: null })}
              >
                <ProviderMark provider={entry.provider} size="sm" />
                <span className="grid min-w-0 flex-1">
                  <b>
                    {entry.label} · {capabilityLabel(entry.capability)}
                  </b>
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <PermissionLevelChip level={entry.storedLevel} capability={entry.capability} struck />
                  <span aria-hidden>→</span>
                  <PermissionLevelChip level={entry.effectiveLevel} capability={entry.capability} />
                </span>
              </button>
            ))}
            {capped.length > 0 && <p className="text-xs text-muted-foreground">{t("The set level stays stored. Once the operator raises the ceiling it applies again, without anyone doing anything.", { context: "agent-connection-permissions" })}</p>}
          </CardContent>
        </Card>
        <Card className="gap-0 py-0">
          <CardContent className="grid gap-2 p-4 text-sm">
            <h3 className="text-[15px] font-bold">{t("The cap over everything", { context: "agent-connection-permissions" })}</h3>
            <dl className="grid gap-x-3 gap-y-0.5 sm:grid-cols-[9rem_1fr] sm:gap-y-1.5">
              <dt className="text-muted-foreground">{t("When setting", { context: "agent-connection-permissions" })}</dt>
              <dd className="font-semibold">{t("Nobody can choose levels and releases above the ceiling.", { context: "agent-connection-permissions" })}</dd>
              <dt className="text-muted-foreground">{t("When working", { context: "agent-connection-permissions" })}</dt>
              <dd className="font-semibold">{t("%agentName% does not even offer tools above the ceiling.", { context: "agent-connection-permissions", replacements: { agentName } })}</dd>
              <dt className="text-muted-foreground">{t("Older values", { context: "agent-connection-permissions" })}</dt>
              <dd className="font-semibold">{t("Apply up to the ceiling and show the lock.", { context: "agent-connection-permissions" })}</dd>
              <dt className="text-muted-foreground">{t("Change", { context: "agent-connection-permissions" })}</dt>
              <dd className="font-semibold">{t("Only in the configuration of the application, with a release. Read only here.", { context: "agent-connection-permissions" })}</dd>
            </dl>
            <Button type="button" variant="link" size="sm" className="h-auto w-fit p-0 has-[>svg]:px-0" onClick={() => navigation.navigate({ view: "history", connectionId: null })}>
              <History aria-hidden />
              {t("Changes in the history", { context: "agent-connection-permissions" })}
            </Button>
          </CardContent>
        </Card>
      </div>
    </div>
  );
};
