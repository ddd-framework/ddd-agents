import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { formatDate } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, cn, type PageLinkComponent, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { CircleAlert, TriangleAlert, Wallet } from "lucide-react";
import { useMemo } from "react";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import type { AgentControlPanelApi } from "./agent-control-panel-api";
import { type BudgetMeterView, buildBudgetMeterViews } from "./budget-meters";
import { formatShare, formatUsdAmount } from "./control-panel-statistics";

export interface BudgetsTabProps {
  api: Pick<AgentControlPanelApi, "useBudgetsQuery">;
  linkComponent?: PageLinkComponent;
  buildAccountHref?: (accountId: number) => string | null;
}

const FILL_CLASS_NAMES = {
  none: "bg-[color:var(--series-1,var(--brand))]",
  normal: "bg-[color:var(--series-1,var(--brand))]",
  warning: "bg-warning",
  over: "bg-destructive",
} as const;

interface BudgetMeterRowProps extends Pick<BudgetsTabProps, "linkComponent" | "buildAccountHref"> {
  meter: BudgetMeterView;
}

const BudgetMeterRow = ({ meter, linkComponent, buildAccountHref }: BudgetMeterRowProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const kindLabel =
    meter.kind === "TOTAL"
      ? t("Total", { context: "agent-budget" })
      : meter.kind === "SCHEDULED_RUNS"
        ? t("Scheduled runs", { context: "agent-origin" })
        : meter.kind === "ACCOUNT" && meter.accountId !== null
          ? t("Account #%id%", { replacements: { id: String(meter.accountId) } })
          : meter.kind;
  const name = meter.label ?? kindLabel;
  const spentText = meter.spentInUSD === null ? t("no spend named") : formatUsdAmount(meter.spentInUSD, locale);
  return (
    <li data-slot="budget-meter" data-meter={meter.key} data-level={meter.level} className="space-y-1.5 py-3">
      <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
        <span className="min-w-0 flex-1 text-sm font-semibold">
          {meter.kind === "ACCOUNT" && meter.accountId !== null ? (
            <AdminHrefLink href={buildAccountHref?.(meter.accountId) ?? null} linkComponent={linkComponent} className="font-semibold">
              {name}
            </AdminHrefLink>
          ) : (
            name
          )}
          {meter.label !== null && meter.kind === "ACCOUNT" && meter.accountId !== null && <span className="ml-2 font-mono text-xs font-normal text-muted-foreground">#{meter.accountId}</span>}
        </span>
        <span className="text-sm tabular-nums">
          {meter.capInUSD !== null ? t("%spent% of %cap%", { replacements: { spent: spentText, cap: formatUsdAmount(meter.capInUSD, locale) } }) : spentText}
        </span>
        <span className="w-40 text-right text-xs text-muted-foreground tabular-nums">
          {meter.shareOfCap !== null ? (
            <span className={cn("inline-flex items-center gap-1", meter.level === "over" && "font-semibold text-destructive", meter.level === "warning" && "font-semibold text-warning")}>
              {meter.level === "over" && <CircleAlert aria-hidden className="size-3.5" />}
              {meter.level === "warning" && <TriangleAlert aria-hidden className="size-3.5" />}
              {t("%share% of the cap", { replacements: { share: formatShare(meter.shareOfCap, locale) } })}
            </span>
          ) : meter.shareOfTotal !== null ? (
            t("%share% of the total", { replacements: { share: formatShare(meter.shareOfTotal, locale) } })
          ) : (
            t("No cap set", { context: "agent-budget" })
          )}
        </span>
      </div>
      {/* without a cap the total has nothing to fill against: a full bar would read as an exhausted budget */}
      {!(meter.kind === "TOTAL" && meter.capInUSD === null) && <div
        role="meter"
        aria-label={name}
        aria-valuemin={0}
        aria-valuemax={meter.capInUSD ?? undefined}
        aria-valuenow={meter.spentInUSD ?? 0}
        aria-valuetext={meter.capInUSD !== null ? t("%spent% of %cap%", { replacements: { spent: spentText, cap: formatUsdAmount(meter.capInUSD, locale) } }) : spentText}
        className="h-2 overflow-hidden rounded-full bg-muted"
      >
        <span className={cn("block h-full rounded-full", FILL_CLASS_NAMES[meter.level])} style={{ width: `${meter.fillFraction * 100}%` }} />
      </div>}
    </li>
  );
};

/**
 * The budget meters of the current period (read-only): the agent's total spend and the runs of schedules, then the
 * accounts that spent most. A meter with a cap fills against the cap and warns from 80 %; one without fills by its
 * share of the total spend.
 */
export const BudgetsTab = ({ api, linkComponent, buildAccountHref }: BudgetsTabProps) => {
  const { t } = useTranslate();
  const query = api.useBudgetsQuery();
  const budgets = query.data?.budgets ?? null;
  const views = useMemo(() => buildBudgetMeterViews(budgets), [budgets]);
  if (query.isLoading) return <Skeleton className="h-64 w-full rounded-2xl" />;
  if (query.isError) return <StatusCallout tone="destructive" title={t("The budgets could not be loaded.")} description={normalizeDddError(query.error, "").message} />;
  if (views.general.length === 0 && views.accounts.length === 0) {
    return (
      <Card data-slot="agent-budgets-tab" className="py-0">
        <CardContent className="flex flex-col items-center gap-2 px-5 py-12 text-center">
          <Wallet aria-hidden className="size-6 text-muted-foreground" />
          <p className="text-sm font-semibold">{t("No budget meters")}</p>
          <p className="max-w-md text-sm text-muted-foreground">{t("The application reports no budget and no spend for the current period.")}</p>
        </CardContent>
      </Card>
    );
  }
  const periodText =
    budgets?.periodFrom !== null && budgets?.periodFrom !== undefined
      ? budgets.periodTo !== null && budgets.periodTo !== undefined
        ? t("Period: %from% to %to%", { replacements: { from: formatDate(budgets.periodFrom), to: formatDate(budgets.periodTo) } })
        : t("Period: since %from%", { replacements: { from: formatDate(budgets.periodFrom) } })
      : null;
  return (
    <div data-slot="agent-budgets-tab" className="space-y-4">
      {!views.hasCaps && (
        <StatusCallout tone="info" size="compact" title={t("No spending cap is set.")} description={t("The figures show what was spent in the period. An account's bar is its share of the total spend.")} />
      )}
      <div className="grid items-start gap-4 xl:grid-cols-2">
        <Card className="gap-0 py-0">
          <CardContent className="px-5 py-4">
            <h3 className="text-base font-semibold">{t("Budgets", { context: "agent-budget" })}</h3>
            {periodText !== null && <p className="text-sm text-muted-foreground">{periodText}</p>}
            <ul className="divide-y divide-border">
              {views.general.map((meter) => (
                <BudgetMeterRow key={meter.key} meter={meter} linkComponent={linkComponent} buildAccountHref={buildAccountHref} />
              ))}
            </ul>
          </CardContent>
        </Card>
        <Card className="gap-0 py-0">
          <CardContent className="px-5 py-4">
            <h3 className="text-base font-semibold">{t("Accounts by spend")}</h3>
            {views.accounts.length === 0 ? (
              <p className="py-4 text-sm text-muted-foreground">{t("No account spent anything in this period.")}</p>
            ) : (
              <ul className="divide-y divide-border">
                {views.accounts.map((meter) => (
                  <BudgetMeterRow key={meter.key} meter={meter} linkComponent={linkComponent} buildAccountHref={buildAccountHref} />
                ))}
              </ul>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
};
