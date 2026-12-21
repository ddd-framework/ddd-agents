import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { type EntityListColumn, EntityListTable, EntityListToolbar } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useMemoryUrlState, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityListPage, EntityTabs } from "@mgamadeus/ddd-admin-ui/page";
import { Button, type PageLinkComponent, SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { type ReactNode, useMemo } from "react";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentChronicleApi } from "./agent-chronicle-api";
import { CHRONICLE_INTERVAL_CONTEXT, CHRONICLE_INTERVAL_VALUES, CHRONICLE_INTERVALS, chronicleAreaLabelOf, chronicleIntervalOf, chroniclePeriodLabel } from "./agent-chronicle-format";
import type { ChronicleInterval, ChronicleNodeWire } from "./agent-chronicle-types";
import { ChronicleAreaTag, ChronicleAttentionCount, ChronicleImportance } from "./AgentChronicleParts";

/** The URL keys of the screen: the area (absent = the first readable, `ALL` = every area mixed), the interval, the page. */
export const AGENT_CHRONICLE_URL_KEYS = ["area", "interval", "page"] as const;

/** The tab that lists every readable area mixed (`?area=ALL`). */
export const ALL_CHRONICLE_AREAS = "ALL";

/** Entries per page when the host names none. One more is read to know whether a next page exists. */
export const DEFAULT_CHRONICLE_PAGE_SIZE = 50;

export interface AgentChronicleScreenProps {
  /** `createAgentChronicleApi(…)` of the host. */
  api: AgentChronicleApi;
  /** Where the area, interval and page live: the host's URL adapter. Without one they live in component state. */
  urlStateAdapter?: UrlStateAdapter;
  /** The host's route of one entry (`AgentChronicleEntryScreen`); `null` / absent = the rows are no links. */
  buildEntryHref?: (chronicleNodeId: number) => string | null;
  /** Called when a row is opened (a host router's `push`); without it a row opens only through its link. */
  onOpenEntry?: (chronicleNodeId: number) => void;
  /** The name of a host area for a person (`SALES` → "Sales"); null = the area's name in words. */
  describeArea?: (area: string) => string | null;
  /** The page title; default "Chronicle". Already translated. */
  title?: ReactNode;
  /** Default: "What happened per area and period, newest first." */
  description?: ReactNode;
  headerActions?: ReactNode;
  linkComponent?: PageLinkComponent;
  /** Entries per page (default 50, at most 100). */
  pageSize?: number;
}

const nodeIdOf = (node: ChronicleNodeWire): number | null => {
  const id = Number(node.id);
  return Number.isInteger(id) && id > 0 ? id : null;
};

const pageOf = (value: string | null | undefined): number => {
  const page = Number(value);
  return Number.isInteger(page) && page > 1 ? page : 1;
};

/** The period cell: the period on top, its weekday or range muted below. */
const ChroniclePeriodCell = ({ node }: { node: ChronicleNodeWire }) => {
  const { t } = useTranslate();
  const { primary, secondary } = chroniclePeriodLabel(node, t);
  return (
    <div className="min-w-0 whitespace-nowrap">
      <p className="font-semibold tabular-nums">{primary}</p>
      {secondary && <p className="text-xs text-muted-foreground tabular-nums">{secondary}</p>}
    </div>
  );
};

/**
 * The agent's chronicle (`ChronicleNodesControllerTrait`: `GET /areas`, `GET /list`), newest period first, per area
 * (tabs: the areas the account reads, OVERALL first; "All" = every readable area mixed) and interval (day, week,
 * month, year). The rows' rights decide what is listed. Read-only.
 */
export const AgentChronicleScreen = ({
  api,
  urlStateAdapter,
  buildEntryHref,
  onOpenEntry,
  describeArea,
  title,
  description,
  headerActions,
  linkComponent,
  pageSize = DEFAULT_CHRONICLE_PAGE_SIZE,
}: AgentChronicleScreenProps) => {
  const { t } = useTranslate();
  const memory = useMemoryUrlState();
  const list = useUrlListState(AGENT_CHRONICLE_URL_KEYS, { adapter: urlStateAdapter ?? memory.urlStateAdapter, debounceMs: 0 });
  const areasQuery = api.useChronicleAreasQuery();
  const readableAreas = wireElementsOf(areasQuery.currentData?.chronicleAreas)
    .map((area) => area.name ?? "")
    .filter((name) => name !== "");
  const requestedArea = list.debounced.area;
  const area = requestedArea === ALL_CHRONICLE_AREAS ? null : readableAreas.includes(requestedArea) ? requestedArea : (readableAreas[0] ?? null);
  const interval = chronicleIntervalOf(list.debounced.interval);
  const page = pageOf(list.debounced.page);
  const boundedPageSize = Math.min(Math.max(1, pageSize), 100);
  const skip = (page - 1) * boundedPageSize;
  const nodesArg = useMemo(() => ({ area, interval, top: boundedPageSize + 1, skip }), [area, interval, boundedPageSize, skip]);
  const nodesQuery = api.useChronicleNodesQuery(nodesArg, { skip: !areasQuery.currentData });
  const loaded = wireElementsOf(nodesQuery.currentData?.chronicleNodes);
  const nodes = loaded.slice(0, boundedPageSize);
  const hasNext = loaded.length > boundedPageSize;
  const setPage = (nextPage: number) => list.setValue("page", nextPage > 1 ? String(nextPage) : "");

  const columns: EntityListColumn<ChronicleNodeWire>[] = [
    { id: "period", header: t("Period", { context: "column-header" }), cell: (node) => <ChroniclePeriodCell node={node} />, width: "content" },
    { id: "area", header: t("Area", { context: "column-header" }), cell: (node) => <ChronicleAreaTag area={node.area} describeArea={describeArea} />, width: "content" },
    { id: "importance", header: t("Importance", { context: "column-header" }), cell: (node) => <ChronicleImportance importance={node.importance} />, width: "content" },
    {
      id: "headline",
      header: t("Headline", { context: "column-header" }),
      cell: (node) => {
        const id = nodeIdOf(node);
        return (
          <AdminHrefLink href={id === null ? null : (buildEntryHref?.(id) ?? null)} linkComponent={linkComponent} className="line-clamp-2 font-medium">
            {node.headline || t("No headline")}
          </AdminHrefLink>
        );
      },
      width: "1fr",
      minWidth: 280,
    },
    { id: "attention", header: t("Attention", { context: "column-header" }), cell: (node) => <ChronicleAttentionCount count={node.attention?.items?.length ?? 0} />, align: "end", width: "content" },
  ];

  const tabs = [
    ...readableAreas.map((name) => ({ id: name, label: chronicleAreaLabelOf(name, t, describeArea), context: "chronicle-area" })),
    ...(readableAreas.length > 1 ? [{ id: ALL_CHRONICLE_AREAS, label: m("All", { context: "chronicle-area" }), context: "chronicle-area" }] : []),
  ];
  const loadFailure = areasQuery.isError ? areasQuery.error : nodesQuery.isError ? nodesQuery.error : null;

  return (
    <EntityListPage
      title={title ?? t("Chronicle")}
      description={description ?? t("What happened per area and period, newest first.")}
      headerActions={headerActions}
      belowHeader={
        tabs.length > 0 ? (
          <EntityTabs
            tabs={tabs}
            aria-label={t("Chronicle areas")}
            activeId={area ?? ALL_CHRONICLE_AREAS}
            onSelect={(id) => list.setValues({ area: id === readableAreas[0] ? "" : id, page: "" })}
          />
        ) : undefined
      }
      isRefetching={nodesQuery.isFetching && !!nodesQuery.currentData}
      toolbar={
        <EntityListToolbar
          trailing={
            <SegmentedControl<ChronicleInterval>
              aria-label={m("Interval")}
              value={interval}
              onValueChange={(value) => list.setValues({ interval: value === "DAY" ? "" : value, page: "" })}
              options={CHRONICLE_INTERVAL_VALUES.map((value) => ({ value, label: CHRONICLE_INTERVALS[value], context: CHRONICLE_INTERVAL_CONTEXT }))}
            />
          }
        />
      }
    >
      <EntityListTable
        columns={columns}
        items={nodes}
        getRowKey={(node) => String(node.id)}
        rowAction={(node) => {
          const id = nodeIdOf(node);
          return id === null || !onOpenEntry ? null : () => onOpenEntry(id);
        }}
        isLoading={(areasQuery.isFetching && !areasQuery.currentData) || (nodesQuery.isFetching && !nodesQuery.currentData)}
        emptyMessage={
          areasQuery.currentData && readableAreas.length === 0 ? t("No chronicle area is readable for this account.") : t("No chronicle entries for this area and interval yet.")
        }
        loadingMessage={t("Loading chronicle entries")}
        error={loadFailure ? normalizeDddError(loadFailure, t("The chronicle could not be loaded.")).message : undefined}
      />
      <div className="flex items-center justify-end gap-2 px-4 py-3 text-sm text-muted-foreground tabular-nums">
        <span>{nodes.length > 0 ? t("%from%–%to%", { context: "chronicle-pager", replacements: { from: String(skip + 1), to: String(skip + nodes.length) } }) : null}</span>
        <Button variant="ghost" size="icon" aria-label={t("Previous page")} disabled={page <= 1 || nodesQuery.isFetching} onClick={() => setPage(page - 1)}>
          <ChevronLeft aria-hidden />
        </Button>
        <Button variant="ghost" size="icon" aria-label={t("Next page")} disabled={!hasNext || nodesQuery.isFetching} onClick={() => setPage(page + 1)}>
          <ChevronRight aria-hidden />
        </Button>
      </div>
    </EntityListPage>
  );
};

