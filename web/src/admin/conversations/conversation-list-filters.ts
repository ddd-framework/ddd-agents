import {
  AGENT_INSPECT_RUN_STATES,
  AGENT_INSPECT_SEGMENTS,
  AGENT_INSPECT_SORT_ORDERS,
  type AgentInspectListArg,
  type AgentInspectSegment,
  type AgentInspectSortOrder,
} from "./agent-inspect-types";

/**
 * The filters of the conversations list as the URL holds them: one search parameter per key, each a string (`""` =
 * unset), lists comma-separated. Pure, so the mapping between the URL and the request is covered by tests.
 */
export const AGENT_CONVERSATION_LIST_KEYS = [
  "segment",
  "q",
  "period",
  "from",
  "to",
  "accounts",
  "spaces",
  "purpose",
  "states",
  "origin",
  "channel",
  "model",
  "tool",
  "skill",
  "minCost",
  "evalRuns",
  "sort",
  "page",
] as const;

export type AgentConversationListKey = (typeof AGENT_CONVERSATION_LIST_KEYS)[number];
export type AgentConversationListValues = Readonly<Record<AgentConversationListKey, string>>;

/** The keys that are no filter of the toolbar's count: the search has its own clear button, the segment and the page are places, the order is no filter. */
export const AGENT_CONVERSATION_LIST_UNCOUNTED_KEYS: readonly AgentConversationListKey[] = ["q", "segment", "sort", "page"];

/** The periods the list offers; `custom` shows the two day fields, `all` has no bounds. */
export const AGENT_CONVERSATION_LIST_PERIODS = ["today", "7d", "30d", "all", "custom"] as const;
export type AgentConversationListPeriod = (typeof AGENT_CONVERSATION_LIST_PERIODS)[number];

/** The period of a list whose URL names none: the one the metrics default to. */
export const AGENT_CONVERSATION_LIST_DEFAULT_PERIOD: AgentConversationListPeriod = "7d";

const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const isDay = (value: string): boolean => DAY_PATTERN.test(value) && !Number.isNaN(Date.parse(`${value}T00:00:00Z`));

/** `day` moved by `days` calendar days (`YYYY-MM-DD`, no clock involved). */
export const shiftAgentInspectDay = (day: string, days: number): string => {
  const moment = Date.parse(`${day}T00:00:00Z`);
  return Number.isNaN(moment) ? "" : new Date(moment + days * 86_400_000).toISOString().slice(0, 10);
};

/** The period the values name: the URL's, else the default; a custom period needs at least one valid day. */
export const readAgentConversationListPeriod = (values: Pick<AgentConversationListValues, "period" | "from" | "to">): AgentConversationListPeriod => {
  const period = AGENT_CONVERSATION_LIST_PERIODS.find((candidate) => candidate === values.period);
  if (period !== undefined && period !== "custom") return period;
  if (isDay(values.from) || isDay(values.to)) return "custom";
  return period === "custom" ? "custom" : AGENT_CONVERSATION_LIST_DEFAULT_PERIOD;
};

/** The first and the last day (inclusive) of the values' period on `today`; an open bound is left out. */
export const resolveAgentConversationListPeriod = (
  values: Pick<AgentConversationListValues, "period" | "from" | "to">,
  today: string,
): { from?: string; to?: string } => {
  switch (readAgentConversationListPeriod(values)) {
    case "today":
      return { from: today, to: today };
    case "7d":
      return { from: shiftAgentInspectDay(today, -6), to: today };
    case "30d":
      return { from: shiftAgentInspectDay(today, -29), to: today };
    case "all":
      return {};
    default:
      return { ...(isDay(values.from) ? { from: values.from } : {}), ...(isDay(values.to) ? { to: values.to } : {}) };
  }
};

/** The values of a comma-separated key, trimmed, without empty ones and repeats. */
export const readAgentConversationListValues = (value: string): string[] => [
  ...new Set(
    value
      .split(",")
      .map((part) => part.trim())
      .filter((part) => part !== ""),
  ),
];

/** The ids of a comma-separated key; anything that is no positive whole number is dropped. */
export const readAgentConversationListIds = (value: string): number[] =>
  readAgentConversationListValues(value)
    .filter((part) => /^\d+$/.test(part))
    .map(Number)
    .filter((id) => id > 0);

/** The segment the values name; an unknown one reads as all. */
export const readAgentConversationListSegment = (value: string): AgentInspectSegment =>
  AGENT_INSPECT_SEGMENTS.find((segment) => segment === value) ?? "ALL";

/** The order the values name; an unknown one reads as last activity first. */
export const readAgentConversationListSort = (value: string): AgentInspectSortOrder =>
  AGENT_INSPECT_SORT_ORDERS.find((sortOrder) => sortOrder === value) ?? "LAST_ACTIVITY";

/** The page the values name, from 1. */
export const readAgentConversationListPage = (value: string): number => {
  const page = /^\d+$/.test(value) ? Number(value) : 1;
  return page >= 1 ? page : 1;
};

/** A cost threshold as typed (`0.10`, `0,10`); undefined for no or an unreadable value. */
export const readAgentConversationListCost = (value: string): number | undefined => {
  const text = value.trim().replace(",", ".");
  if (text === "" || !/^\d*\.?\d+$/.test(text)) return undefined;
  const cost = Number(text);
  return Number.isFinite(cost) && cost > 0 ? cost : undefined;
};

const textOrUndefined = (value: string): string | undefined => (value.trim() === "" ? undefined : value.trim());

export interface AgentConversationListArgOptions {
  /** The viewer's day (`YYYY-MM-DD`) the periods are resolved on. */
  today: string;
  /** Conversations per page. */
  pageSize: number;
}

/**
 * The request of the list for the URL's values. A value the route would refuse (an unknown segment or run state, a
 * day that is none, a cost that is no number) is left out, so a hand-edited URL still lists.
 */
export const buildAgentConversationListArg = (values: AgentConversationListValues, { today, pageSize }: AgentConversationListArgOptions): AgentInspectListArg => {
  const segment = readAgentConversationListSegment(values.segment);
  const accountIds = readAgentConversationListIds(values.accounts);
  const agentSpaceIds = readAgentConversationListIds(values.spaces);
  const runStates = readAgentConversationListValues(values.states).filter((state) => (AGENT_INSPECT_RUN_STATES as readonly string[]).includes(state));
  const page = readAgentConversationListPage(values.page);
  const sortOrder = readAgentConversationListSort(values.sort);
  return {
    ...resolveAgentConversationListPeriod(values, today),
    ...(accountIds.length > 0 ? { accountIds } : {}),
    ...(agentSpaceIds.length > 0 ? { agentSpaceIds } : {}),
    ...(runStates.length > 0 ? { runStates } : {}),
    purposeName: textOrUndefined(values.purpose),
    origin: textOrUndefined(values.origin),
    chatChannelId: values.origin === "SLACK" ? textOrUndefined(values.channel ?? "") : undefined,
    modelName: textOrUndefined(values.model),
    toolName: textOrUndefined(values.tool),
    loadedSkillName: textOrUndefined(values.skill),
    minimumCostInUSD: readAgentConversationListCost(values.minCost),
    search: textOrUndefined(values.q),
    ...(segment === "ALL" ? {} : { segment }),
    ...(sortOrder === "LAST_ACTIVITY" ? {} : { sortBy: sortOrder }),
    ...(values.evalRuns === "1" ? { includeEvalRuns: true } : {}),
    limit: pageSize,
    offset: (page - 1) * pageSize,
  };
};

/**
 * The request of the metrics and the segment counts: the list's filters without its page and its order (neither
 * changes a figure). The segment stays: the metrics follow it, the counts ignore it.
 */
export const buildAgentConversationMetricsArg = (values: AgentConversationListValues, today: string): AgentInspectListArg => {
  const { limit: _limit, offset: _offset, sortBy: _sortBy, ...filters } = buildAgentConversationListArg(values, { today, pageSize: 1 });
  return filters;
};

/**
 * The URL values that stand for a request (the reverse of `buildAgentConversationListArg` for a custom period): what
 * a link to a filtered list carries. Keys the request does not set are `""`.
 */
export const buildAgentConversationListValues = (arg: AgentInspectListArg): AgentConversationListValues => {
  const pageSize = arg.limit !== undefined && arg.limit > 0 ? arg.limit : 0;
  const page = pageSize > 0 && arg.offset !== undefined ? Math.floor(arg.offset / pageSize) + 1 : 1;
  const hasBounds = arg.from !== undefined || arg.to !== undefined;
  return {
    segment: arg.segment !== undefined && arg.segment !== "ALL" ? arg.segment : "",
    q: arg.search ?? "",
    period: hasBounds ? "custom" : "all",
    from: arg.from ?? "",
    to: arg.to ?? "",
    accounts: (arg.accountIds ?? []).join(","),
    spaces: (arg.agentSpaceIds ?? []).join(","),
    purpose: arg.purposeName ?? "",
    states: (arg.runStates ?? []).join(","),
    origin: arg.origin ?? "",
    channel: arg.chatChannelId ?? "",
    model: arg.modelName ?? "",
    tool: arg.toolName ?? "",
    skill: arg.loadedSkillName ?? "",
    minCost: arg.minimumCostInUSD !== undefined ? String(arg.minimumCostInUSD) : "",
    evalRuns: arg.includeEvalRuns === true ? "1" : "",
    sort: arg.sortBy !== undefined && arg.sortBy !== "LAST_ACTIVITY" ? arg.sortBy : "",
    page: page > 1 ? String(page) : "",
  };
};

/** The query string of a link to the list with these values (`?segment=RUNNING&q=…`), `""` without any. */
export const buildAgentConversationListSearch = (values: Partial<AgentConversationListValues>): string => {
  const parameters = new URLSearchParams();
  for (const key of AGENT_CONVERSATION_LIST_KEYS) {
    const value = values[key];
    if (value !== undefined && value !== "") parameters.set(key, value);
  }
  const search = parameters.toString();
  return search === "" ? "" : `?${search}`;
};
