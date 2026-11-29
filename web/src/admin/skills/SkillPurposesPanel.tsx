import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Card, CardContent, cn, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { CalendarClock } from "lucide-react";
import type { AdminPeriod } from "../period/admin-period";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentSkillCatalogApi } from "./agent-skill-catalog-api";
import { describeSkillPurposeText } from "./skill-purpose-texts";

export interface SkillPurposesPanelProps {
  api: Pick<AgentSkillCatalogApi, "useSkillPurposesQuery">;
  /** The period the runs are counted over. */
  period: Pick<AdminPeriod, "from" | "to">;
  /** The host's description of a purpose it registered (its purpose files are English), already translated; null: the server's. */
  describeSkillPurpose?: (purposeName: string) => string | null | undefined;
  className?: string;
}

const SkillNames = ({ names }: { names: readonly string[] }) => (
  <span className="flex flex-wrap gap-1">
    {names.map((name) => (
      <Badge key={name} variant="outline" className="font-mono text-[11px]">
        {name}
      </Badge>
    ))}
  </span>
);

/**
 * The registered conversation purposes: what each declares (its description, the skills it preloads, the skills it
 * may load, whether the runs of a schedule may start with it) and how it was used in a period (runs started, and the
 * share of them closed as completed).
 */
export const SkillPurposesPanel = ({ api, period, describeSkillPurpose, className }: SkillPurposesPanelProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const query = api.useSkillPurposesQuery({ from: period.from, to: period.to });
  const purposes = query.data?.purposes == null ? null : wireElementsOf(query.data.purposes);
  if (query.isLoading || (purposes === null && query.isFetching)) return <Skeleton className={cn("h-72 w-full rounded-2xl", className)} />;
  if (query.isError || purposes === null) {
    return <StatusCallout tone="destructive" title={t("The purposes could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} className={className} />;
  }
  const percent = new Intl.NumberFormat(locale, { style: "percent", maximumFractionDigits: 0 });
  return (
    <Card data-slot="skill-purposes-panel" className={cn("gap-0 py-0 transition-opacity motion-reduce:transition-none", query.isFetching && "opacity-80", className)}>
      <CardContent className="px-2 py-4">
        <div className="px-3 pb-2">
          <h2 className="text-lg font-semibold">{t("Purposes", { context: "skill-catalog-section" })}</h2>
          <p className="text-sm text-muted-foreground">
            {t("Conversations with a fixed course. A run is a conversation started with the purpose; it counts as finished once it is closed as completed.")}
          </p>
        </div>
        {purposes.length === 0 ? (
          <p className="px-3 py-8 text-center text-sm text-muted-foreground">{t("No purpose is registered.")}</p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Purpose", { context: "skill-catalog" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Preloads")}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("May load")}</TableHead>
                <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Runs", { context: "skill-catalog" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Finished", { context: "skill-catalog" })}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {purposes.map((purpose) => {
                const preloadSkillNames = purpose.preloadSkillNames ?? [];
                const allowedLoadSkillNames = purpose.allowedLoadSkillNames ?? [];
                const runCount = purpose.runCount ?? 0;
                const finishRate = typeof purpose.finishRate === "number" ? Math.min(1, Math.max(0, purpose.finishRate)) : null;
                const purposeDescription = describeSkillPurposeText(purpose.purposeName, purpose.description, t, describeSkillPurpose);
                return (
                  <TableRow key={purpose.purposeName} data-slot="skill-purpose" data-purpose={purpose.purposeName} className="hover:bg-transparent">
                    <TableCell className="max-w-80 px-3 py-2.5 align-top whitespace-normal">
                      <span className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-sm font-semibold break-all">{purpose.purposeName}</span>
                        {purpose.isScheduleRunPurpose === true && (
                          <Badge variant="info" className="gap-1 text-[10px]">
                            <CalendarClock aria-hidden className="size-3" />
                            {t("scheduled runs", { context: "skill-catalog" })}
                          </Badge>
                        )}
                        {purpose.isDefined === false && <Badge variant="destructive">{t("no purpose definition")}</Badge>}
                      </span>
                      {purposeDescription !== "" && <p className="text-sm text-muted-foreground">{purposeDescription}</p>}
                    </TableCell>
                    <TableCell className="max-w-56 px-3 py-2.5 align-top text-sm whitespace-normal">
                      {preloadSkillNames.length > 0 ? <SkillNames names={preloadSkillNames} /> : <span className="text-muted-foreground">{t("nothing")}</span>}
                    </TableCell>
                    <TableCell className="max-w-64 px-3 py-2.5 align-top text-sm whitespace-normal">
                      {allowedLoadSkillNames.length > 0 ? <SkillNames names={allowedLoadSkillNames} /> : <span className="text-muted-foreground">{t("every skill the account is entitled to")}</span>}
                    </TableCell>
                    <TableCell className={cn("px-3 py-2.5 text-right align-top tabular-nums", runCount === 0 && "text-muted-foreground")}>{formatUiNumber(runCount)}</TableCell>
                    <TableCell className="w-44 px-3 py-2.5 align-top">
                      {finishRate === null ? (
                        <span className="text-sm text-muted-foreground">{t("no run")}</span>
                      ) : (
                        <>
                          <span className="flex items-baseline justify-between gap-2 text-sm">
                            <span className="font-semibold tabular-nums">{percent.format(finishRate)}</span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                              {t("%finished% of %runs%", { replacements: { finished: formatUiNumber(purpose.finishedRunCount ?? 0), runs: formatUiNumber(runCount) } })}
                            </span>
                          </span>
                          <span
                            role="meter"
                            aria-label={t("Finished runs of %purpose%", { replacements: { purpose: purpose.purposeName } })}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={Math.round(finishRate * 100)}
                            className="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted"
                          >
                            <span className="block h-full rounded-full bg-[color:var(--series-1,var(--brand))]" style={{ width: `${finishRate * 100}%` }} />
                          </span>
                        </>
                      )}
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
