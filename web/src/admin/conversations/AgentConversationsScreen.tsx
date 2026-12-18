import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { DeltaText, MetricGrid, MetricTile } from "@mgamadeus/ddd-admin-ui/data";
import { formatUiNumber, m, useFormatLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import {
  EmptyValue,
  EntityListBody,
  type EntityListColumn,
  EntityListToolbar,
  FilterDateRange,
  FilterField,
  type FilterOption,
  FilterMultiSelect,
  FilterPanel,
  FilterSelect,
  FilterText,
  StatusBadge,
  Tag,
} from "@mgamadeus/ddd-admin-ui/list";
import { type DateRangePreset, localToday, notify, type UrlStateAdapter, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { EntityListPage } from "@mgamadeus/ddd-admin-ui/page";
import {
  Button,
  cn,
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuTrigger,
  type PageLinkComponent,
  SegmentedControl,
  Switch,
  useLinkComponent,
} from "@mgamadeus/ddd-admin-ui/primitives";
import { AlertTriangle, Check, ChevronDown, ChevronLeft, ChevronRight, Columns3, CornerDownRight, Download, RefreshCw, User } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useRef, useState } from "react";
import { describeTraceModelName, readTraceMoment } from "../../chat/trace/trace-format";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentInspectApi } from "./agent-inspect-api";
import {
  AGENT_INSPECT_ORIGINS,
  AGENT_INSPECT_RUN_STATES,
  AGENT_INSPECT_SORT_ORDERS,
  type AgentInspectConversationsResponse,
  type AgentInspectedConversation,
  type AgentInspectLabel,
  type AgentInspectListArg,
  type AgentInspectMetric,
  type AgentInspectSegment,
  type AgentInspectSortOrder,
} from "./agent-inspect-types";
import {
  AGENT_CONVERSATION_EXPORT_MAX_ROWS,
  AGENT_CONVERSATION_EXPORT_PAGE_SIZE,
  type AgentConversationExportColumn,
  type AgentConversationExportRow,
  buildAgentConversationExportCsv,
  buildAgentConversationExportFileName,
  buildAgentConversationExportRow,
  readAgentConversationExcerpt,
  readAgentConversationExportProgress,
} from "./conversation-list-export";
import {
  AGENT_CONVERSATION_LIST_KEYS,
  AGENT_CONVERSATION_LIST_UNCOUNTED_KEYS,
  type AgentConversationListKey,
  buildAgentConversationListArg,
  buildAgentConversationMetricsArg,
  readAgentConversationListIds,
  readAgentConversationListPage,
  readAgentConversationListPeriod,
  readAgentConversationListSegment,
  readAgentConversationListSort,
  readAgentConversationListValues,
  resolveAgentConversationListPeriod,
  shiftAgentInspectDay,
} from "./conversation-list-filters";
import {
  AGENT_ORIGIN_CONTEXT,
  AGENT_ORIGIN_LABELS,
  AGENT_CONVERSATION_RUN_STATE,
  AGENT_CONVERSATION_RUN_STATE_CONTEXT,
  agentInspectLabelsById,
  agentInspectMetricChange,
  agentInspectMetricRelativeChange,
  agentOriginOf,
  describeAgentInspectMomentRelative,
  formatAgentInspectCost,
  formatAgentInspectCount,
  formatAgentInspectSeconds,
  isAgentRunLive,
  isKnownAgentRunState,
} from "./inspect-format";
import { AgentChatPlaceChip, type AgentChatConversationHrefBuilder } from "./chat-links";
import { LiveDot } from "./inspect-parts";
import { useQueryLoader } from "./use-query-loader";

export interface AgentConversationsScreenProps {
  /** `createAgentInspectApi(…)` of the host. */
  api: AgentInspectApi;
  /** The host's URL adapter (`useNextUrlStateAdapter({ listId })`): segment, search, filters and page live in the URL. */
  urlStateAdapter: UrlStateAdapter;
  /** Default "Agent conversations". Already translated. */
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  /** Drawn under the page head, before the screen's figures (e.g. the host's route tabs). */
  belowHeader?: ReactNode;
  /** The route of a conversation's detail; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** Opens a conversation from a click anywhere on its row (the host's `router.push`). */
  onOpenConversation?: (conversationId: number) => void;
  /** The route of a conversation in its chat connection's view (the Slack page): the channel chip of a row links there. */
  buildChatConversationHref?: AgentChatConversationHrefBuilder;
  /** The host's router link; default `AdminUiProvider.linkComponent`, else a plain `<a>`. */
  linkComponent?: PageLinkComponent;
  /** A cost in the host's currency and format. Default: US dollars. */
  formatCost?: (costInUsd: number) => string;
  /** Conversations per page (default 50, at most 200). */
  pageSize?: number;
  /** The choices of a filter; without them the filter is a text field (purpose, model, tool, skill). */
  purposeOptions?: readonly FilterOption[];
  modelOptions?: readonly FilterOption[];
  toolOptions?: readonly FilterOption[];
  skillOptions?: readonly FilterOption[];
  /** The accounts and spaces to pick from; default: the ones of the listed page. */
  accountOptions?: readonly FilterOption[];
  agentSpaceOptions?: readonly FilterOption[];
  /** Origins of the application beside the package's (its own initiator types). */
  originOptions?: readonly FilterOption[];
  /** Refetches the list while it shows a running conversation, every n ms (default 15000; 0 = off). */
  livePollingIntervalMs?: number;
  /**
   * The columns the reader switched off (`AGENT_CONVERSATION_COLUMN_IDS`), kept by the host (its stored preference);
   * with `onHiddenColumnIdsChange` the column chooser is controlled, without it the screen keeps the choice itself.
   */
  hiddenColumnIds?: readonly string[];
  onHiddenColumnIdsChange?: (hiddenColumnIds: string[]) => void;
}

/** The columns a reader may switch off in the column chooser (the conversation column always shows). */
export const AGENT_CONVERSATION_COLUMN_IDS = ["space", "purpose", "state", "turns", "errors", "cost", "lastActivity"] as const;

/** The most conversations one page shows (the route's cap). */
export const AGENT_CONVERSATIONS_MAX_PAGE_SIZE = 200;

/** One page of the export is one request: its filters and its offset name it. */
const exportPageKeyOf = (arg: AgentInspectListArg): string => JSON.stringify(arg);

/** Hands a text to the browser as a file to save. */
const downloadCsvFile = (fileName: string, text: string) => {
  const url = URL.createObjectURL(new Blob([text], { type: "text/csv;charset=utf-8" }));
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = fileName;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
};

interface ExcerptLineProps {
  icon: ReactNode;
  /** Whose text it is, for a reader who does not see the icon. */
  label: string;
  text: string;
  className?: string;
}

/** One excerpt of a conversation's row: whose text it is as a small icon, the text on one line, all of it as the tooltip. */
const ExcerptLine = ({ icon, label, text, className }: ExcerptLineProps) => (
  <span className={cn("flex min-w-0 items-center gap-1.5 text-xs", className)} title={text} data-slot="agent-conversation-excerpt">
    {icon}
    <span className="sr-only">{label}: </span>
    <span className="min-w-0 truncate">{text}</span>
  </span>
);

const SEGMENT_OPTIONS: readonly { value: AgentInspectSegment; label: string; context: string }[] = [
  { value: "ALL", label: m("All", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
  { value: "RUNNING", label: m("Running now", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
  { value: "AWAITING_OWNER", label: m("Waiting for the admin", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
  { value: "WITH_PROBLEMS", label: m("With problems", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
  { value: "SCHEDULED", label: m("Scheduled runs", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
  { value: "SUB_AGENTS", label: m("Sub-agents", { context: "agent-conversation-segment" }), context: "agent-conversation-segment" },
];

const SORT_CONTEXT = "agent-conversation-sort";

/** The orders of the list in words, as the line above the table names them. */
const SORT_LABELS: Readonly<Record<AgentInspectSortOrder, string>> = {
  LAST_ACTIVITY: m("Last activity", { context: "agent-conversation-sort" }),
  CREATED: m("Newest first", { context: "agent-conversation-sort" }),
  COST: m("Highest cost", { context: "agent-conversation-sort" }),
};

const COLUMN_CONTEXT = "agent-conversation-column";

/** The names of the columns of the chooser. */
const COLUMN_LABELS: Readonly<Record<(typeof AGENT_CONVERSATION_COLUMN_IDS)[number], string>> = {
  space: m("Space", { context: "agent-conversation-column" }),
  purpose: m("Purpose", { context: "agent-conversation-column" }),
  state: m("State", { context: "agent-conversation-column" }),
  turns: m("Turns", { context: "agent-conversation-column" }),
  errors: m("Errors", { context: "agent-conversation-column" }),
  cost: m("Cost", { context: "agent-conversation-column" }),
  lastActivity: m("Last activity", { context: "agent-conversation-column" }),
};

/** The period of the metrics in words (the caption of a tile names it: "Conversations · 7 days"). */
const PERIOD_CAPTIONS: Readonly<Record<string, string>> = {
  today: m("today", { context: "agent-conversation-metric-period" }),
  "7d": m("7 days", { context: "agent-conversation-metric-period" }),
  "30d": m("30 days", { context: "agent-conversation-metric-period" }),
  // the whole time: the list and the metrics read without bounds
  all: m("all time", { context: "agent-conversation-metric-period" }),
};

const PERIOD_PRESETS: readonly DateRangePreset[] = [
  { id: "today", label: m("Today", { context: "agent-conversation-period" }), context: "agent-conversation-period", resolve: (today) => ({ from: today, to: today }) },
  {
    id: "7d",
    label: m("7 days", { context: "agent-conversation-period" }),
    context: "agent-conversation-period",
    resolve: (today) => ({ from: shiftAgentInspectDay(today, -6), to: today }),
  },
  {
    id: "30d",
    label: m("30 days", { context: "agent-conversation-period" }),
    context: "agent-conversation-period",
    resolve: (today) => ({ from: shiftAgentInspectDay(today, -29), to: today }),
  },
  { id: "all", label: m("All time", { context: "agent-conversation-period" }), context: "agent-conversation-period", resolve: () => ({ from: "", to: "" }) },
  { id: "custom", label: m("Custom", { context: "agent-conversation-period" }), context: "agent-conversation-period" },
];

interface MetricTilesProps {
  metricOf: (name: MetricName) => AgentInspectMetric | null;
  isLoading: boolean;
  formatCost: (costInUsd: number) => string;
  locale: string | undefined;
  /** The period of the figures in words ("7 days"), already translated. */
  periodCaption: string;
  /** A quiet line under the cost (where it comes from, since when it is covered), already translated; null for none. */
  costHint: string | null;
}

type MetricName = "conversationCount" | "costInUSD" | "averageCostInUSD" | "conversationWithErrorsCount" | "cacheHitPercent" | "medianAnswerSeconds";

/** The six figures of the period, each with its change against the period of equal length before. */
const MetricTiles = ({ metricOf, isLoading, formatCost, locale, periodCaption, costHint }: MetricTilesProps) => {
  const { t } = useTranslate();
  const comparedWith = t("Against the period of equal length before.");
  const valueOf = (name: MetricName, format: (value: number) => string): ReactNode => {
    const value = metricOf(name)?.value ?? null;
    return value === null ? <EmptyValue /> : format(value);
  };
  const secondsChange = agentInspectMetricChange(metricOf("medianAnswerSeconds"));
  return (
    <MetricGrid columns={6} isLoading={isLoading} size="compact">
      <MetricTile
        size="compact"
        label={t("Conversations · %period%", { context: "agent-conversation-metric", replacements: { period: periodCaption } })}
        value={valueOf("conversationCount", (value) => formatUiNumber(value))}
        delta={<DeltaText value={agentInspectMetricRelativeChange(metricOf("conversationCount"))} format="percent" preference="none" title={comparedWith} />}
      />
      <MetricTile
        size="compact"
        label={t("Cost · %period%", { context: "agent-conversation-metric", replacements: { period: periodCaption } })}
        value={valueOf("costInUSD", formatCost)}
        delta={<DeltaText value={agentInspectMetricRelativeChange(metricOf("costInUSD"))} format="percent" preference="lower" title={comparedWith} />}
        hint={costHint !== null ? <span data-testid="agent-conversations-cost-hint">{costHint}</span> : undefined}
      />
      <MetricTile
        size="compact"
        label={t("Avg. per conversation", { context: "agent-conversation-metric" })}
        value={valueOf("averageCostInUSD", formatCost)}
        delta={<DeltaText value={agentInspectMetricRelativeChange(metricOf("averageCostInUSD"))} format="percent" preference="lower" title={comparedWith} />}
      />
      <MetricTile
        size="compact"
        label={t("With errors", { context: "agent-conversation-metric" })}
        value={valueOf("conversationWithErrorsCount", (value) => formatUiNumber(value))}
        delta={<DeltaText value={agentInspectMetricChange(metricOf("conversationWithErrorsCount"))} preference="lower" title={comparedWith} />}
        className={(metricOf("conversationWithErrorsCount")?.value ?? 0) > 0 ? "shadow-[inset_3px_0_0_var(--destructive)]" : undefined}
      />
      <MetricTile
        size="compact"
        label={t("Cache hits", { context: "agent-conversation-metric" })}
        value={valueOf("cacheHitPercent", (value) => `${formatUiNumber(Math.round(value))} %`)}
        delta={
          <DeltaText
            value={agentInspectMetricChange(metricOf("cacheHitPercent"))}
            format={{ maximumFractionDigits: 0 }}
            epsilon={0.5}
            title={comparedWith}
          />
        }
      />
      <MetricTile
        size="compact"
        label={t("Answer time (p50)", { context: "agent-conversation-metric" })}
        value={valueOf("medianAnswerSeconds", (value) => formatAgentInspectSeconds(value, locale))}
        delta={
          secondsChange === null ? null : (
            <DeltaText
              text={`${secondsChange > 0 ? "+" : secondsChange < 0 ? "−" : ""}${formatAgentInspectSeconds(Math.abs(secondsChange), locale)}`}
              direction={Math.abs(secondsChange) < 0.05 ? "flat" : secondsChange > 0 ? "up" : "down"}
              preference="lower"
              title={comparedWith}
            />
          )
        }
      />
    </MetricGrid>
  );
};

/**
 * The conversations of the agent as an analysis list: the figures of the period with their change against the period
 * before, the segments (all, running, awaiting owner, with problems, scheduled runs, sub-agents), a search, filters
 * (period, account, space, purpose, run state, origin, model, tool, skill, cost, evaluation runs) and a table with what each
 * conversation is about (its title, the start of the owner's first message and of the newest answer), whose it is,
 * what it cost and where it stands. Segment, search, filters and page live in the URL through `urlStateAdapter`; a row
 * opens the conversation's detail (`buildConversationHref`, `onOpenConversation`). The runs of evaluation suites are
 * left out unless the filter "Include evaluation runs" is on. "Export CSV" writes the filtered list as a file, every
 * page of it up to `AGENT_CONVERSATION_EXPORT_MAX_ROWS` conversations.
 * Needs `AdminAgentConversationsInspectTrait` mounted at the api's prefix; which conversations a reader sees is the
 * server's scope. Render it inside `<Suspense>` when the adapter reads search parameters.
 */
export const AgentConversationsScreen = ({
  api,
  urlStateAdapter,
  title,
  description,
  headerActions,
  belowHeader,
  buildConversationHref,
  onOpenConversation,
  buildChatConversationHref,
  linkComponent,
  formatCost: formatCostOfHost,
  pageSize = 50,
  purposeOptions,
  modelOptions,
  toolOptions,
  skillOptions,
  accountOptions,
  agentSpaceOptions,
  originOptions,
  livePollingIntervalMs = 15_000,
  hiddenColumnIds: hiddenColumnIdsOfHost,
  onHiddenColumnIdsChange,
}: AgentConversationsScreenProps) => {
  const { t } = useTranslate();
  const locale = useFormatLocale();
  const evalRunsSwitchId = useId();
  const Link = useLinkComponent(linkComponent);
  const formatCost = useMemo(() => formatCostOfHost ?? ((costInUsd: number) => formatAgentInspectCost(costInUsd, locale)), [formatCostOfHost, locale]);
  const list = useUrlListState(AGENT_CONVERSATION_LIST_KEYS, { adapter: urlStateAdapter, uncounted: AGENT_CONVERSATION_LIST_UNCOUNTED_KEYS });
  const conversationsPerPage = Math.min(Math.max(Math.floor(pageSize), 1), AGENT_CONVERSATIONS_MAX_PAGE_SIZE);
  const today = localToday();

  const listArg = useMemo(
    () => buildAgentConversationListArg(list.debounced, { today, pageSize: conversationsPerPage }),
    [list.debounced, today, conversationsPerPage],
  );
  const metricsArg = useMemo(() => buildAgentConversationMetricsArg(list.debounced, today), [list.debounced, today]);
  const page = readAgentConversationListPage(list.debounced.page);
  const segment = readAgentConversationListSegment(list.values.segment);
  const period = readAgentConversationListPeriod(list.values);
  const shownRange = resolveAgentConversationListPeriod(list.values, today);
  // The period the reader picked last: a preset's bounds follow its id, and only a custom period stores days.
  const pickedPeriod = useRef(period);
  pickedPeriod.current = period;

  const sortOrder = readAgentConversationListSort(list.values.sort);
  const [ownHiddenColumnIds, setOwnHiddenColumnIds] = useState<readonly string[]>([]);
  const hiddenColumnIds = onHiddenColumnIdsChange !== undefined ? (hiddenColumnIdsOfHost ?? []) : ownHiddenColumnIds;
  const setHiddenColumnIds = (nextHiddenColumnIds: string[]) => {
    if (onHiddenColumnIdsChange !== undefined) onHiddenColumnIdsChange(nextHiddenColumnIds);
    else setOwnHiddenColumnIds(nextHiddenColumnIds);
  };
  const periodCaption =
    period === "custom"
      ? shownRange.from !== undefined && shownRange.to !== undefined
        ? t("{count, plural, one {# day} other {# days}}", {
            count: Math.round((Date.parse(`${shownRange.to}T00:00:00Z`) - Date.parse(`${shownRange.from}T00:00:00Z`)) / 86_400_000) + 1,
          })
        : t("Custom", { context: "agent-conversation-period" })
      : t(PERIOD_CAPTIONS[period] ?? PERIOD_CAPTIONS["7d"], { context: "agent-conversation-metric-period" });

  const metricsQuery = api.useMetricsQuery(metricsArg);
  const segmentCountOf = (segmentOfCount: AgentInspectSegment): number | null => {
    const count = wireElementsOf(metricsQuery.data?.segmentCounts).find((segmentCount) => segmentCount.segment === segmentOfCount)?.conversationCount;
    return typeof count === "number" ? count : null;
  };
  const segmentOptions = SEGMENT_OPTIONS.map((option) => {
    const count = segmentCountOf(option.value);
    return count === null ? option : { ...option, badge: formatUiNumber(count), description: t("{count, plural, one {# conversation} other {# conversations}}", { count }) };
  });
  const shownSegmentCount = segmentCountOf(segment);
  const listProbe = api.useConversationsQuery(listArg);
  const hasLiveRow = wireElementsOf(listProbe.data?.conversations).some((conversation) => isAgentRunLive(conversation.runState, conversation.runHeartbeatAt, Date.now()));
  // The same arguments answer from the same cache entry: the second subscription only adds the polling while a row is live.
  const listQuery = api.useConversationsQuery(listArg, { pollingInterval: hasLiveRow ? livePollingIntervalMs : 0 });

  const conversations = wireElementsOf(listQuery.data?.conversations);
  // the channels of the filter: those the listed Slack conversations run in, the picked one kept while it lists none
  const seenChatChannelsRef = useRef(new Map<string, string>());
  for (const conversation of conversations) {
    const chatPlace = conversation.chatPlace ?? null;
    if (chatPlace?.channelId && chatPlace.scope !== "DIRECT") seenChatChannelsRef.current.set(chatPlace.channelId, chatPlace.place || chatPlace.channelId);
  }
  const chatChannelOptions: FilterOption[] = [...seenChatChannelsRef.current].map(([value, label]) => ({ value, label: `#${label}` }));
  if (list.values.channel !== "" && !seenChatChannelsRef.current.has(list.values.channel)) chatChannelOptions.push({ value: list.values.channel, label: list.values.channel });
  const hasMore = listQuery.data?.hasMore === true;
  const accountLabelById = useMemo(() => agentInspectLabelsById(listQuery.data?.accountLabels), [listQuery.data?.accountLabels]);
  const agentSpaceLabelById = useMemo(() => agentInspectLabelsById(listQuery.data?.agentSpaceLabels), [listQuery.data?.agentSpaceLabels]);
  const highestCost = conversations.reduce((highest, conversation) => Math.max(highest, conversation.costInUSD ?? 0), 0);

  /** A filter change starts at the first page again. */
  const setFilter = (key: AgentConversationListKey, value: string) => list.setValues({ [key]: value, page: "" });
  const setPage = (nextPage: number) => list.setValue("page", nextPage > 1 ? String(nextPage) : "");

  const optionsWithPicked = (hostOptions: readonly FilterOption[] | undefined, labelById: Map<number, { label?: string | null }>, pickedIds: readonly number[]): FilterOption[] => {
    if (hostOptions !== undefined) return [...hostOptions];
    const options = new Map<string, FilterOption>();
    for (const [id, label] of labelById) options.set(String(id), { value: String(id), label: label.label || `#${id}` });
    for (const id of pickedIds) if (!options.has(String(id))) options.set(String(id), { value: String(id), label: `#${id}` });
    return [...options.values()];
  };
  const pickedAccountIds = readAgentConversationListIds(list.values.accounts);
  const pickedAgentSpaceIds = readAgentConversationListIds(list.values.spaces);

  const runStateOptions = AGENT_INSPECT_RUN_STATES.map((runState) => ({
    value: runState,
    label: t(AGENT_CONVERSATION_RUN_STATE[runState].label, { context: AGENT_CONVERSATION_RUN_STATE_CONTEXT }),
  }));
  const describeOrigin = (origin: string): string =>
    Object.hasOwn(AGENT_ORIGIN_LABELS, origin)
      ? t(AGENT_ORIGIN_LABELS[origin], { context: AGENT_ORIGIN_CONTEXT })
      : (originOptions?.find((option) => option.value === origin)?.label ?? origin);
  const allOriginOptions = [
    ...AGENT_INSPECT_ORIGINS.map((origin) => ({ value: origin as string, label: describeOrigin(origin) })),
    ...(originOptions ?? []).filter((option) => !(AGENT_INSPECT_ORIGINS as readonly string[]).includes(option.value)),
  ];

  const textOrSelect = (key: AgentConversationListKey, label: string, placeholder: string, options: readonly FilterOption[] | undefined) =>
    options !== undefined ? (
      <FilterSelect label={label} value={list.values[key]} onChange={(value) => setFilter(key, value)} options={options} allLabel={t("All", { context: "agent-conversation-filter" })} />
    ) : (
      <FilterText label={label} placeholder={placeholder} value={list.values[key]} onChange={(value) => setFilter(key, value)} />
    );

  // The export reads the filtered list page by page, whatever page the table shows; a run that was overtaken (a new
  // export, the screen gone) stops at its next page.
  const [loadExportPage, exportRunners] = useQueryLoader<AgentInspectListArg, AgentInspectConversationsResponse>(api.useConversationsQuery, exportPageKeyOf);
  const [exportedCount, setExportedCount] = useState<number | null>(null);
  const exportRun = useRef(0);
  useEffect(
    () => () => {
      exportRun.current += 1;
    },
    [],
  );
  const exportCsv = async () => {
    exportRun.current += 1;
    const run = exportRun.current;
    setExportedCount(0);
    const exported: AgentInspectedConversation[] = [];
    const accountLabels = new Map<number, AgentInspectLabel>();
    const agentSpaceLabels = new Map<number, AgentInspectLabel>();
    let wasCut = false;
    try {
      for (let offset = 0; ; offset += AGENT_CONVERSATION_EXPORT_PAGE_SIZE) {
        const answer = await loadExportPage({
          ...metricsArg,
          ...(listArg.sortBy !== undefined ? { sortBy: listArg.sortBy } : {}),
          limit: AGENT_CONVERSATION_EXPORT_PAGE_SIZE,
          offset,
        });
        if (exportRun.current !== run) return;
        const pageConversations = wireElementsOf(answer.conversations);
        exported.push(...pageConversations);
        for (const [id, label] of agentInspectLabelsById(answer.accountLabels)) accountLabels.set(id, label);
        for (const [id, label] of agentInspectLabelsById(answer.agentSpaceLabels)) agentSpaceLabels.set(id, label);
        setExportedCount(Math.min(exported.length, AGENT_CONVERSATION_EXPORT_MAX_ROWS));
        const progress = readAgentConversationExportProgress(exported.length, { rowCount: pageConversations.length, hasMore: answer.hasMore === true });
        if (progress.isDone) {
          wasCut = progress.wasCut;
          break;
        }
      }
    } catch (caught) {
      if (exportRun.current === run) {
        setExportedCount(null);
        notify.error(normalizeDddError(caught, t("The conversations could not be exported.")).message);
      }
      return;
    }
    const rows: AgentConversationExportRow[] = exported.slice(0, AGENT_CONVERSATION_EXPORT_MAX_ROWS).map((conversation) =>
      buildAgentConversationExportRow(conversation, {
        accountLabelById: accountLabels,
        agentSpaceLabelById: agentSpaceLabels,
        describeOrigin: (exportedConversation) => describeOrigin(agentOriginOf(exportedConversation)),
        describeRunState: (runState) =>
          isKnownAgentRunState(runState) ? t(AGENT_CONVERSATION_RUN_STATE[runState].label, { context: AGENT_CONVERSATION_RUN_STATE_CONTEXT }) : runState,
        accountLevelLabel: t("Account level", { context: "agent-conversation-space" }),
      }),
    );
    const headerByColumn: Record<AgentConversationExportColumn, string> = {
      id: t("ID", { context: "agent-conversation-export" }),
      title: t("Title", { context: "agent-conversation-export" }),
      firstOwnerText: t("First message of the owner", { context: "agent-conversation-excerpt" }),
      lastAnswerText: t("Last answer", { context: "agent-conversation-excerpt" }),
      space: t("Space", { context: "agent-conversation-column" }),
      account: t("Account", { context: "agent-conversation-filter" }),
      purpose: t("Purpose", { context: "agent-conversation-column" }),
      origin: t("Origin", { context: "agent-conversation-filter" }),
      runState: t("State", { context: "agent-conversation-column" }),
      turns: t("Turns", { context: "agent-conversation-column" }),
      inputTokens: t("Tokens in", { context: "agent-conversation-export" }),
      outputTokens: t("Tokens out", { context: "agent-conversation-export" }),
      cachedInputTokens: t("Tokens from the cache", { context: "agent-conversation-export" }),
      problems: t("Errors", { context: "agent-conversation-column" }),
      costInUsd: t("Cost (USD)", { context: "agent-conversation-export" }),
      models: t("Models", { context: "agent-conversation-export" }),
      subAgents: t("Sub-agents", { context: "agent-conversation-segment" }),
      created: t("Created", { context: "agent-conversation-export" }),
      lastActivity: t("Last activity", { context: "agent-conversation-column" }),
    };
    downloadCsvFile(buildAgentConversationExportFileName({ from: metricsArg.from, to: metricsArg.to }), buildAgentConversationExportCsv(headerByColumn, rows));
    setExportedCount(null);
    if (wasCut) {
      notify.info(
        t("The export holds the first %count% conversations of the filtered list. Narrow the filters to export the rest.", {
          replacements: { count: formatUiNumber(rows.length) },
        }),
      );
    } else {
      notify.success(t("{count, plural, one {# conversation exported.} other {# conversations exported.}}", { count: rows.length }));
    }
  };
  const isExporting = exportedCount !== null;

  const allColumns: EntityListColumn<AgentInspectedConversation>[] = [
    {
      id: "conversation",
      header: t("Conversation", { context: "agent-conversation-column" }),
      width: "2.4fr",
      minWidth: 260,
      cell: (conversation) => {
        const conversationId = conversation.aiConversationId ?? 0;
        const href = buildConversationHref?.(conversationId) ?? null;
        const name = conversation.title || t("Conversation #%id%", { replacements: { id: conversationId } });
        const firstOwnerText = readAgentConversationExcerpt(conversation.firstOwnerTextExcerpt);
        const lastAnswerText = readAgentConversationExcerpt(conversation.lastAnswerTextExcerpt);
        const modelNames = conversation.modelNames ?? [];
        return (
          <div className="flex min-w-0 flex-col gap-0.5">
            {href !== null ? (
              <Link href={href} className="block truncate font-semibold text-foreground hover:underline">
                {name}
              </Link>
            ) : (
              <span className="block truncate font-semibold">{name}</span>
            )}
            {firstOwnerText !== null ? (
              <ExcerptLine
                icon={<User className="size-3 shrink-0 text-muted-foreground" aria-hidden />}
                label={t("First message of the owner", { context: "agent-conversation-excerpt" })}
                text={firstOwnerText}
                className="text-foreground/80"
              />
            ) : null}
            {lastAnswerText !== null ? (
              <ExcerptLine
                icon={<CornerDownRight className="size-3 shrink-0 text-brand-emphasis" aria-hidden />}
                label={t("Last answer", { context: "agent-conversation-excerpt" })}
                text={lastAnswerText}
                className="text-muted-foreground"
              />
            ) : null}
            <span className="block truncate text-[11px] text-muted-foreground">
              #{conversationId}
              {(conversation.subAgentCount ?? 0) > 0 &&
                ` · ${t("{count, plural, one {# sub-agent} other {# sub-agents}}", { count: conversation.subAgentCount ?? 0 })}`}
              {modelNames.length > 0 ? (
                <span title={modelNames.join(", ")}>
                  {" · "}
                  {modelNames.map((modelName, position) => conversation.modelLabels?.[position] || describeTraceModelName(modelName) || modelName).join(", ")}
                </span>
              ) : null}
            </span>
          </div>
        );
      },
    },
    {
      id: "space",
      header: t("Space", { context: "agent-conversation-column" }),
      width: "1.1fr",
      minWidth: 165,
      cell: (conversation) => {
        const spaceLabel = conversation.agentSpaceId ? agentSpaceLabelById.get(conversation.agentSpaceId) : undefined;
        const accountLabel = conversation.accountId ? accountLabelById.get(conversation.accountId) : undefined;
        return (
          <div className="min-w-0 text-[13px]">
            <span className="block truncate">
              {conversation.agentSpaceId
                ? spaceLabel?.label || `#${conversation.agentSpaceId}`
                : t("Account level", { context: "agent-conversation-space" })}
              {spaceLabel?.description && !(spaceLabel.label ?? "").toLowerCase().includes(spaceLabel.description.toLowerCase()) ? (
                <span className="text-muted-foreground"> · {spaceLabel.description}</span>
              ) : null}
            </span>
            <span className="block truncate text-xs text-muted-foreground">
              {conversation.accountId ? accountLabel?.label || `#${conversation.accountId}` : "—"}
            </span>
          </div>
        );
      },
    },
    {
      id: "purpose",
      header: t("Purpose", { context: "agent-conversation-column" }),
      width: "0.9fr",
      minWidth: 110,
      cell: (conversation) => (
        <div className="flex min-w-0 flex-col items-start gap-1">
          <Tag size="sm">{describeOrigin(agentOriginOf(conversation))}</Tag>
          {conversation.purposeName ? (
            <span className="max-w-full truncate font-mono text-[11px] text-muted-foreground" title={conversation.purposeName}>
              {conversation.purposeName}
            </span>
          ) : null}
        </div>
      ),
    },
    {
      id: "channel",
      header: t("Channel", { context: "agent-conversation-column" }),
      width: "0.8fr",
      minWidth: 120,
      cell: (conversation) => {
        const chatPlace = conversation.chatPlace ?? null;
        if (chatPlace === null) return <EmptyValue />;
        const href =
          chatPlace.agentConnectionId && chatPlace.agentConnectionThreadId
            ? (buildChatConversationHref?.({ agentConnectionId: chatPlace.agentConnectionId, agentConnectionThreadId: chatPlace.agentConnectionThreadId }) ?? null)
            : null;
        return <AgentChatPlaceChip provider={chatPlace.provider} place={chatPlace.place} scope={chatPlace.scope} href={href} linkComponent={Link} />;
      },
    },
    {
      id: "state",
      header: t("State", { context: "agent-conversation-column" }),
      width: "content",
      cell: (conversation) => (
        <span className="inline-flex items-center gap-1.5">
          {isAgentRunLive(conversation.runState, conversation.runHeartbeatAt, Date.now()) ? <LiveDot label={t("A turn runs right now")} /> : null}
          {isKnownAgentRunState(conversation.runState) ? (
            <StatusBadge value={conversation.runState} map={AGENT_CONVERSATION_RUN_STATE} />
          ) : conversation.runState ? (
            <StatusBadge tone="neutral" label={conversation.runState} />
          ) : (
            <EmptyValue />
          )}
        </span>
      ),
    },
    {
      id: "turns",
      header: t("Turns", { context: "agent-conversation-column" }),
      width: "content",
      align: "end",
      cell: (conversation) => <span className="tabular-nums">{formatUiNumber(conversation.turnCount ?? 0)}</span>,
    },
    {
      id: "errors",
      header: t("Errors", { context: "agent-conversation-column" }),
      width: "content",
      align: "end",
      cell: (conversation) =>
        (conversation.failedRowCount ?? 0) > 0 ? (
          <span className="inline-flex items-center gap-1 font-semibold text-destructive tabular-nums">
            <AlertTriangle className="size-3.5" aria-hidden />
            {formatUiNumber(conversation.failedRowCount ?? 0)}
          </span>
        ) : (
          <EmptyValue />
        ),
    },
    {
      id: "cost",
      header: t("Cost", { context: "agent-conversation-column" }),
      width: "content",
      align: "end",
      cell: (conversation) => {
        const cost = conversation.costInUSD ?? 0;
        const tokens = (conversation.inputTokens ?? 0) + (conversation.outputTokens ?? 0);
        return (
          <span className="inline-flex min-w-16 flex-col items-end gap-0.5">
            <span className="tabular-nums">{formatCost(cost)}</span>
            {tokens > 0 ? (
              <span
                className="text-[11px] whitespace-nowrap text-muted-foreground tabular-nums"
                title={t("%input% in, %output% out, %cached% from the cache", {
                  replacements: {
                    input: formatUiNumber(conversation.inputTokens ?? 0),
                    output: formatUiNumber(conversation.outputTokens ?? 0),
                    cached: formatUiNumber(conversation.cachedInputTokens ?? 0),
                  },
                })}
              >
                {t("%count% tokens", { replacements: { count: formatAgentInspectCount(tokens, locale) } })}
              </span>
            ) : null}
            <span
              className="block h-1 rounded-full bg-brand"
              style={{ width: `${highestCost > 0 ? Math.max(4, Math.round((cost / highestCost) * 48)) : 0}px` }}
              aria-hidden
            />
          </span>
        );
      },
    },
    {
      id: "lastActivity",
      header: t("Last activity", { context: "agent-conversation-column" }),
      width: "content",
      align: "end",
      cell: (conversation) => {
        const moment = readTraceMoment(conversation.lastMessageAt ?? conversation.lastActivityAt ?? conversation.created);
        if (moment === null) return <EmptyValue />;
        return (
          <span
            className="whitespace-nowrap text-xs text-muted-foreground tabular-nums"
            title={new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "short" }).format(moment)}
            data-slot="agent-conversation-last-activity"
          >
            {describeAgentInspectMomentRelative(moment, Date.now(), locale, t("just now", { context: "agent-conversation-moment" }))}
          </span>
        );
      },
    },
  ];
  const columns = allColumns.filter((column) => !hiddenColumnIds.includes(column.id));
  const shownColumnIds = AGENT_CONVERSATION_COLUMN_IDS.filter((columnId) => !hiddenColumnIds.includes(columnId));

  const metrics = metricsQuery.data?.metrics ?? null;
  // The cost of the period comes from the usage log (the same figure as the statistics of the control panel), a
  // narrowed list sums the conversation trees instead; the log may start after the window does.
  const costCoveredFrom = metrics?.costDataAvailableFrom?.slice(0, 10) ?? null;
  const windowStart = metrics?.activeFrom?.slice(0, 10) ?? null;
  const costHintParts = [
    metrics?.costSource === "CONVERSATION_TREES" ? t("summed over the listed conversations") : null,
    costCoveredFrom !== null && /^\d{4}-\d{2}-\d{2}$/.test(costCoveredFrom) && (windowStart === null || costCoveredFrom > windowStart)
      ? t("covered since %date%", {
          replacements: { date: new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeZone: "UTC" }).format(new Date(`${costCoveredFrom}T00:00:00Z`)) },
        })
      : null,
  ].filter((part): part is string => part !== null);
  const costHint = costHintParts.length > 0 ? costHintParts.join(" · ") : null;
  return (
    <EntityListPage
      title={title ?? t("Agent conversations")}
      label={t("Agent conversations")}
      description={description ?? t("Every conversation with the agent: whose it is, what it is about, what it cost and where it stands. A row opens the conversation.")}
      headerActions={
        <div className="flex flex-wrap items-center gap-2">
          {headerActions}
          <Button
            type="button"
            variant="outline"
            data-testid="agent-conversations-export"
            data-exporting={isExporting ? "true" : undefined}
            onClick={() => void exportCsv()}
            disabled={isExporting || listQuery.isLoading || conversations.length === 0}
            title={t("Exports the filtered list, every page of it, up to %count% conversations.", {
              replacements: { count: formatUiNumber(AGENT_CONVERSATION_EXPORT_MAX_ROWS) },
            })}
          >
            <Download className={cn(isExporting && "animate-pulse motion-reduce:animate-none")} />
            {isExporting
              ? t("Exporting… %count%", { replacements: { count: formatUiNumber(exportedCount ?? 0) }, context: "agent-conversation-export" })
              : t("Export CSV", { context: "agent-conversation-export" })}
          </Button>
          <Button
            type="button"
            variant="outline"
            data-testid="agent-conversations-refresh"
            onClick={() => {
              void listQuery.refetch();
              void metricsQuery.refetch();
            }}
            disabled={listQuery.isFetching}
          >
            <RefreshCw className={cn(listQuery.isFetching && "animate-spin")} />
            {t("Refresh")}
          </Button>
        </div>
      }
      belowHeader={
        <>
          {/* the host's block: 12 px under the head (the frame's own offset), 24 px over the tiles */}
          {belowHeader != null && (
            <div data-slot="screen-below-header" className="mb-6">
              {belowHeader}
            </div>
          )}
          <div className="space-y-3" data-testid="agent-conversations-summary">
            <MetricTiles
              metricOf={(name) => metrics?.[name] ?? null}
              isLoading={metricsQuery.isLoading}
              formatCost={formatCost}
              locale={locale}
              periodCaption={periodCaption}
              costHint={costHint}
            />
            <SegmentedControl
              aria-label={t("Segment of the conversations")}
              value={segment}
              onValueChange={(value) => setFilter("segment", value === "ALL" ? "" : value)}
              options={segmentOptions}
              height={36}
            />
          </div>
        </>
      }
      isRefetching={listQuery.isFetching && !listQuery.isLoading}
      toolbar={
        <EntityListToolbar
          search={{
            value: list.values.q,
            onChange: (value) => setFilter("q", value),
            placeholder: t("Title, summary or conversation ID"),
          }}
          activeFilterCount={list.activeFilterCount}
          onClearFilters={list.clear}
          filters={
            <FilterPanel>
              <FilterDateRange
                label={t("Last activity", { context: "agent-conversation-filter" })}
                presets={PERIOD_PRESETS}
                preset={period}
                onPresetChange={(preset) => {
                  pickedPeriod.current = readAgentConversationListPeriod({ period: preset, from: "", to: "" });
                  list.setValues(preset === "custom" ? { period: preset, page: "" } : { period: preset, from: "", to: "", page: "" });
                }}
                from={shownRange.from ?? ""}
                to={shownRange.to ?? ""}
                onFromChange={(from) => pickedPeriod.current === "custom" && list.setValues({ from, page: "" })}
                onToChange={(to) => pickedPeriod.current === "custom" && list.setValues({ to, page: "" })}
                onRangeChange={(range) => pickedPeriod.current === "custom" && list.setValues({ from: range.from, to: range.to, page: "" })}
                today={today}
              />
              <FilterMultiSelect
                label={t("Account", { context: "agent-conversation-filter" })}
                allLabel={t("All accounts")}
                value={pickedAccountIds.map(String)}
                onChange={(values) => setFilter("accounts", values.join(","))}
                options={optionsWithPicked(accountOptions, accountLabelById, pickedAccountIds)}
              />
              <FilterMultiSelect
                label={t("Space", { context: "agent-conversation-filter" })}
                allLabel={t("All spaces")}
                value={pickedAgentSpaceIds.map(String)}
                onChange={(values) => setFilter("spaces", values.join(","))}
                options={optionsWithPicked(agentSpaceOptions, agentSpaceLabelById, pickedAgentSpaceIds)}
              />
              {textOrSelect("purpose", t("Purpose", { context: "agent-conversation-filter" }), t("Purpose name"), purposeOptions)}
              <FilterMultiSelect
                label={t("Run state", { context: "agent-conversation-filter" })}
                allLabel={t("All states")}
                value={readAgentConversationListValues(list.values.states)}
                onChange={(values) => setFilter("states", values.join(","))}
                options={runStateOptions}
              />
              <FilterSelect
                label={t("Origin", { context: "agent-conversation-filter" })}
                allLabel={t("All", { context: "agent-conversation-filter" })}
                value={list.values.origin}
                onChange={(value) => list.setValues({ origin: value, channel: value === "SLACK" ? list.values.channel : "", page: "" })}
                options={allOriginOptions}
              />
              {list.values.origin === "SLACK" ? (
                <FilterSelect
                  label={t("Channel", { context: "agent-conversation-filter" })}
                  allLabel={t("All", { context: "agent-conversation-filter" })}
                  value={list.values.channel}
                  onChange={(value) => setFilter("channel", value)}
                  options={chatChannelOptions}
                />
              ) : null}
              {textOrSelect("model", t("Model", { context: "agent-conversation-filter" }), t("Model name"), modelOptions)}
              {textOrSelect("tool", t("Tool", { context: "agent-conversation-filter" }), t("Tool name"), toolOptions)}
              {textOrSelect("skill", t("Loaded skill", { context: "agent-conversation-filter" }), t("Skill name"), skillOptions)}
              <FilterText
                label={t("Cost at least (USD)", { context: "agent-conversation-filter" })}
                placeholder="0.10"
                value={list.values.minCost}
                onChange={(value) => setFilter("minCost", value.replace(/[^\d.,]/g, ""))}
              />
              <FilterField label={t("Include evaluation runs", { context: "agent-conversation-filter" })} htmlFor={evalRunsSwitchId}>
                <div className="flex h-8 items-center">
                  <Switch
                    id={evalRunsSwitchId}
                    size="sm"
                    checked={list.values.evalRuns === "1"}
                    onCheckedChange={(checked) => setFilter("evalRuns", checked ? "1" : "")}
                    data-testid="agent-conversations-eval-runs"
                  />
                </div>
              </FilterField>
            </FilterPanel>
          }
          trailing={
            page > 1 || hasMore ? (
              <div className="flex items-center gap-1.5" data-testid="agent-conversations-pagination">
                <span className="text-xs text-muted-foreground tabular-nums">{t("Page %page%", { replacements: { page: formatUiNumber(page) } })}</span>
                <Button
                  type="button"
                  variant="outline"
                  size="icon-sm"
                  aria-label={t("Previous page")}
                  disabled={page <= 1 || listQuery.isFetching}
                  onClick={() => setPage(page - 1)}
                >
                  <ChevronLeft />
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="icon-sm"
                  aria-label={t("Next page")}
                  disabled={!hasMore || listQuery.isFetching}
                  onClick={() => setPage(page + 1)}
                >
                  <ChevronRight />
                </Button>
              </div>
            ) : undefined
          }
        />
      }
    >
      <div className="flex flex-wrap items-center gap-x-2 gap-y-1 px-2 pt-1 pb-2 text-[13px] tabular-nums" data-testid="agent-conversations-order-line">
        <span className="text-muted-foreground">
          {shownSegmentCount !== null
            ? t("{count, plural, one {# conversation · sorted by} other {# conversations · sorted by}}", { count: shownSegmentCount })
            : t("Sorted by", { context: "agent-conversation-sort" })}
        </span>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button type="button" className="inline-flex items-center gap-1 font-semibold text-foreground hover:underline" data-testid="agent-conversations-sort">
              {t(SORT_LABELS[sortOrder], { context: SORT_CONTEXT })}
              <ChevronDown className="size-3.5" aria-hidden />
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start">
            {AGENT_INSPECT_SORT_ORDERS.map((order) => (
              <DropdownMenuItem key={order} onSelect={() => setFilter("sort", order === "LAST_ACTIVITY" ? "" : order)}>
                <Check className={cn("size-3.5", order === sortOrder ? "opacity-100" : "opacity-0")} aria-hidden />
                {t(SORT_LABELS[order], { context: SORT_CONTEXT })}
              </DropdownMenuItem>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
        <span className="grow" />
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button type="button" className="inline-flex items-center gap-1.5 text-muted-foreground hover:text-foreground" data-testid="agent-conversations-columns">
              {t("Columns", { context: "agent-conversation-column" })}
              <Columns3 className="size-3.5" aria-hidden />
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuLabel>{t("Shown columns", { context: "agent-conversation-column" })}</DropdownMenuLabel>
            {AGENT_CONVERSATION_COLUMN_IDS.map((columnId) => (
              <DropdownMenuCheckboxItem
                key={columnId}
                checked={shownColumnIds.includes(columnId)}
                onSelect={(event) => event.preventDefault()}
                onCheckedChange={(checked) =>
                  setHiddenColumnIds(checked ? hiddenColumnIds.filter((hiddenColumnId) => hiddenColumnId !== columnId) : [...hiddenColumnIds, columnId])
                }
              >
                {t(COLUMN_LABELS[columnId], { context: COLUMN_CONTEXT })}
              </DropdownMenuCheckboxItem>
            ))}
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
      <EntityListBody
        displayMode="table"
        columns={columns}
        items={conversations}
        getRowKey={(conversation) => String(conversation.aiConversationId)}
        rowAction={onOpenConversation ? (conversation) => () => onOpenConversation(conversation.aiConversationId ?? 0) : undefined}
        isLoading={listQuery.isLoading}
        emptyMessage={t("No conversation in this period.")}
        noResultsMessage={t("No conversation matches the search and the filters.")}
        isSearchActive={list.isActive}
        onClearSearch={list.clear}
        loadingMessage={t("Loading the conversations")}
        error={listQuery.isError ? normalizeDddError(listQuery.error, t("The conversations could not be loaded.")).message : undefined}
      />
      {exportRunners}
    </EntityListPage>
  );
};
