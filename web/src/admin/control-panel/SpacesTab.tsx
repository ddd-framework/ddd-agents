import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Card, CardContent, cn, type PageLinkComponent, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import type { AdminPeriod } from "../period/admin-period";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import type { AgentControlPanelSpace } from "./agent-control-panel-types";

export interface SpacesTabProps {
  api: Pick<AgentControlPanelApi, "useControlPanelSpacesQuery">;
  period: AdminPeriod;
  /** How many spaces are listed, the busiest first (default 100, at most 200). */
  limit?: number;
  linkComponent?: PageLinkComponent;
  /** The host's screen of a space (the record behind it); `null` = no link. */
  buildSpaceHref?: (space: AgentControlPanelSpace) => string | null;
  buildAccountHref?: (accountId: number) => string | null;
  /** The host's name of a kind of space; default the kind as sent. Already translated. */
  describeSpaceKind?: (kind: string) => string;
  /** The host's name of a space when the label the server sends is its own English words; null = the label. Already translated. */
  describeSpaceLabel?: (space: AgentControlPanelSpace) => string | null;
}

/**
 * The agent spaces conversations were started for in a period, the busiest first: the label and kind the application
 * gives a space, its owner, its time zone, the conversations of the period (with a bar against the busiest space) and
 * when the newest one started. The line without a space counts the conversations at account level.
 */
export const SpacesTab = ({ api, period, limit = 100, linkComponent, buildSpaceHref, buildAccountHref, describeSpaceKind, describeSpaceLabel }: SpacesTabProps) => {
  const { t } = useTranslate();
  const query = api.useControlPanelSpacesQuery({ from: period.from, to: period.to, limit });
  const spaces = query.data?.spaces == null ? null : wireElementsOf(query.data.spaces);
  if (query.isLoading || (spaces === null && query.isFetching)) return <Skeleton className="h-72 w-full rounded-2xl" />;
  if (query.isError || spaces === null) {
    return <StatusCallout tone="destructive" title={t("The agent spaces could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} />;
  }
  const busiest = spaces.reduce((largest, space) => Math.max(largest, space.conversationCount ?? 0), 0);
  return (
    <Card data-slot="agent-spaces-tab" className={cn("gap-0 py-0 transition-opacity motion-reduce:transition-none", query.isFetching && "opacity-80")}>
      <CardContent className="px-2 py-4">
        <div className="px-3 pb-2">
          <h3 className="text-base font-semibold">{t("Agent spaces")}</h3>
          <p className="text-sm text-muted-foreground">{t("Where conversations were started in the period, the busiest first.")}</p>
        </div>
        {spaces.length === 0 ? (
          <p className="px-3 py-8 text-center text-sm text-muted-foreground">{t("No conversation was started in this period.")}</p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Space", { context: "agent-space" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Kind", { context: "agent-space" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Owner", { context: "agent-space" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Time zone")}</TableHead>
                <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Conversations", { context: "agent-statistics" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Newest conversation")}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {spaces.map((space) => {
                const spaceId = space.agentSpaceId ?? null;
                const ownerAccountId = space.ownerAccountId ?? null;
                const label =
                  spaceId === null
                    ? t("Account level (no space)")
                    : (describeSpaceLabel?.(space) ?? (space.label !== undefined && space.label !== "" ? space.label : `#${spaceId}`));
                const count = space.conversationCount ?? 0;
                return (
                  <TableRow key={spaceId ?? "account"} data-space={spaceId ?? "account"} className="hover:bg-transparent">
                    <TableCell className="max-w-80 px-3 py-2.5 whitespace-normal">
                      <AdminHrefLink href={spaceId === null ? null : (buildSpaceHref?.(space) ?? null)} linkComponent={linkComponent} className="text-sm font-medium break-words">
                        {label}
                      </AdminHrefLink>
                      {spaceId !== null && <div className="font-mono text-xs text-muted-foreground">#{spaceId}</div>}
                    </TableCell>
                    <TableCell className="px-3 py-2.5">
                      {typeof space.kind === "string" && space.kind !== "" ? (
                        <Badge variant="secondary" className="text-[11px]">
                          {describeSpaceKind?.(space.kind) ?? space.kind}
                        </Badge>
                      ) : (
                        <span className="text-muted-foreground">–</span>
                      )}
                    </TableCell>
                    <TableCell className="px-3 py-2.5 text-sm">
                      {ownerAccountId === null ? (
                        <span className="text-muted-foreground">–</span>
                      ) : (
                        <AdminHrefLink href={buildAccountHref?.(ownerAccountId) ?? null} linkComponent={linkComponent}>
                          {typeof space.ownerLabel === "string" && space.ownerLabel !== "" ? space.ownerLabel : t("Account #%id%", { replacements: { id: String(ownerAccountId) } })}
                        </AdminHrefLink>
                      )}
                    </TableCell>
                    <TableCell className="px-3 py-2.5 text-sm text-muted-foreground">{space.timezone ?? "–"}</TableCell>
                    <TableCell className="w-40 px-3 py-2.5 text-right">
                      <span className="font-semibold tabular-nums">{formatUiNumber(count)}</span>
                      <span aria-hidden className="mt-1 ml-auto block h-1 rounded-full bg-[color:var(--series-1,var(--brand))]" style={{ width: `${busiest > 0 ? Math.max(3, (count / busiest) * 100) : 0}%` }} />
                    </TableCell>
                    <TableCell className="px-3 py-2.5">
                      <DateCell value={space.newestConversationAt} />
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  );
};
