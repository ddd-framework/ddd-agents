import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { NoteList } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Button, Card, CardContent, cn, Skeleton, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { useState } from "react";
import type { AdminPeriod } from "../period/admin-period";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentSkillCatalogApi } from "./agent-skill-catalog-api";
import type { AgentSkillLoadSource } from "./agent-skill-catalog-types";

export interface SkillLoadSourcesPanelProps {
  api: Pick<AgentSkillCatalogApi, "useSkillLoadSourcesQuery">;
  /** The period the loads are counted over. */
  period: Pick<AdminPeriod, "from" | "to">;
  className?: string;
}

/** The rows the card shows before "show all". */
export const SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT = 12;

/** A skill the chat model loaded itself while no preload brought it in the period: a preload candidate. */
export const isSkillPreloadCandidate = (loadSource: AgentSkillLoadSource): boolean =>
  (loadSource.modelLoadCount ?? 0) > 0 && (loadSource.preloadCount ?? 0) + (loadSource.subPassPreloadCount ?? 0) === 0;

const CountCell = ({ value }: { value: number }) => (
  <TableCell className={cn("px-3 py-2 text-right align-top tabular-nums", value === 0 && "text-muted-foreground")}>{formatUiNumber(value)}</TableCell>
);

/**
 * How the skills came into conversations in a period, by source: the decision model's preloads (first pass and the
 * follow-up pass under a preloaded root) and the chat model's own calls of the skill-loading tool, with the share of
 * the preloading turns that used what was preloaded. A skill the model loads itself that no preload brought is
 * marked as a preload candidate.
 */
export const SkillLoadSourcesPanel = ({ api, period, className }: SkillLoadSourcesPanelProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const [isShowingAll, setIsShowingAll] = useState(false);
  const query = api.useSkillLoadSourcesQuery({ from: period.from, to: period.to });
  const response = query.data ?? null;
  const loadSources = response?.loadSources ?? null;
  const rows = loadSources === null ? null : wireElementsOf(loadSources);
  if (query.isLoading || (rows === null && query.isFetching)) return <Skeleton className={cn("h-48 w-full rounded-2xl", className)} />;
  if (query.isError || rows === null || loadSources === null) {
    return (
      <StatusCallout
        tone="destructive"
        title={t("The skill load sources could not be loaded.")}
        description={query.isError ? normalizeDddError(query.error, "").message : undefined}
        className={className}
      />
    );
  }
  const percent = new Intl.NumberFormat(locale, { style: "percent", maximumFractionDigits: 0 });
  const usedTurnCount = loadSources.preloadUsedTurnCount ?? 0;
  const unusedTurnCount = loadSources.preloadUnusedTurnCount ?? 0;
  const usedShare = typeof loadSources.preloadUsedShare === "number" ? Math.min(1, Math.max(0, loadSources.preloadUsedShare)) : null;
  const shownRows = isShowingAll ? rows : rows.slice(0, SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT);
  const notes = [
    ...(response?.isLoadSourceDataAvailable === false ? [{ id: "sourcesUnavailable", tone: "warning" as const, text: t("The turn events cannot be read on this database: no load sources.") }] : []),
    ...(loadSources.isModelLoadCountAvailable === false ? [{ id: "modelLoadsUnavailable", tone: "warning" as const, text: t("The loads of the chat model cannot be counted on this database: only the preloads are shown.") }] : []),
    ...(loadSources.isTruncated === true ? [{ id: "sourcesTruncated", tone: "warning" as const, text: t("The period holds more rows than one read counts: the newest were counted.") }] : []),
  ];
  return (
    <Card data-slot="skill-load-sources-panel" className={cn("gap-0 py-0 transition-opacity motion-reduce:transition-none", query.isFetching && "opacity-80", className)}>
      <CardContent className="space-y-3 px-2 py-4">
        <div className="flex flex-wrap items-start justify-between gap-4 px-3">
          <div className="max-w-2xl">
            <h2 className="text-lg font-semibold">{t("Loads by source")}</h2>
            <p className="text-sm text-muted-foreground">
              {t("How each skill came into the conversations: preloaded by the decision model (first pass, or the follow-up pass under a preloaded root) or loaded by the chat model itself with load_skills. A skill the model loads itself that no preload brought is a preload candidate.")}
            </p>
          </div>
          <div data-slot="skill-preload-outcome" className="w-60 shrink-0">
            <span className="text-xs text-muted-foreground">{t("Preloads used")}</span>
            {usedShare === null ? (
              <p className="text-sm text-muted-foreground">{t("no preloading turn")}</p>
            ) : (
              <>
                <span className="flex items-baseline justify-between gap-2 text-sm">
                  <span className="font-semibold tabular-nums">{percent.format(usedShare)}</span>
                  <span className="text-xs text-muted-foreground tabular-nums">
                    {t("%used% used, %unused% unused", { replacements: { used: formatUiNumber(usedTurnCount), unused: formatUiNumber(unusedTurnCount) } })}
                  </span>
                </span>
                <span
                  role="meter"
                  aria-label={t("Preloads used")}
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-valuenow={Math.round(usedShare * 100)}
                  className="mt-1 block h-1.5 overflow-hidden rounded-full bg-muted"
                >
                  <span className="block h-full rounded-full bg-[color:var(--series-1,var(--brand))]" style={{ width: `${usedShare * 100}%` }} />
                </span>
              </>
            )}
          </div>
        </div>
        {notes.length > 0 && (
          <div className="px-3">
            <NoteList notes={notes} />
          </div>
        )}
        {rows.length === 0 ? (
          <p className="px-3 py-6 text-center text-sm text-muted-foreground">{t("No skill was loaded in this period.")}</p>
        ) : (
          <>
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="px-3 text-xs text-muted-foreground">{t("Skill", { context: "skill-catalog" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Preload", { context: "skill-load-source" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Follow-up pass", { context: "skill-load-source" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground"><span className="font-mono">{"load_skills"}</span></TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Preload used", { context: "skill-load-source" })}</TableHead>
                  <TableHead className="px-3 text-right text-xs text-muted-foreground">{t("Preload unused", { context: "skill-load-source" })}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {shownRows.map((loadSource) => (
                  <TableRow key={loadSource.skillName} data-slot="skill-load-source" data-skill={loadSource.skillName} className="hover:bg-transparent">
                    <TableCell className="px-3 py-2 align-top whitespace-normal">
                      <span className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-sm break-all">{loadSource.skillName}</span>
                        {isSkillPreloadCandidate(loadSource) && (
                          <Badge variant="warning" className="text-[10px]">
                            {t("preload candidate")}
                          </Badge>
                        )}
                      </span>
                    </TableCell>
                    <CountCell value={loadSource.preloadCount ?? 0} />
                    <CountCell value={loadSource.subPassPreloadCount ?? 0} />
                    <CountCell value={loadSource.modelLoadCount ?? 0} />
                    <CountCell value={loadSource.preloadUsedCount ?? 0} />
                    <CountCell value={loadSource.preloadUnusedCount ?? 0} />
                  </TableRow>
                ))}
              </TableBody>
            </Table>
            {rows.length > SKILL_LOAD_SOURCES_COLLAPSED_ROW_COUNT && (
              <div className="px-3">
                <Button type="button" variant="outline" size="sm" data-slot="skill-load-sources-toggle" onClick={() => setIsShowingAll((value) => !value)}>
                  {isShowingAll ? t("Show fewer skills") : t("{count, plural, one {Show all # skill} other {Show all # skills}}", { count: rows.length })}
                </Button>
              </div>
            )}
          </>
        )}
      </CardContent>
    </Card>
  );
};
