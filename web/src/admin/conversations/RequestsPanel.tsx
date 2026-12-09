import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, Card, CardContent, cn, Skeleton, Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronsUp, FileJson } from "lucide-react";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { createTraceFormat, readTraceMoment } from "../../chat/trace/trace-format";
import { mapAgentInspectTrace } from "./agent-inspect-mappers";
import type { AgentInspectConversationHeader, AgentInspectTrace } from "./agent-inspect-types";
import { formatAgentInspectCount } from "./inspect-format";
import { LiveDot } from "./inspect-parts";
import { RoundFilter } from "./RoundFilter";
import { useAgentInspectScope } from "./inspect-scope";
import {
  AGENT_INSPECT_REQUESTS_PAGE_SIZE,
  type AgentInspectModelCallRow,
  buildAgentInspectModelCallRows,
  previousAgentInspectTracePage,
  readAgentInspectTraceCoverage,
  summarizeAgentInspectModelCalls,
} from "./model-call-rows";
import { wordsOfIdentifier } from "./step-descriptions";
import { type AgentInspectTurnWindow, mergeAgentInspectTurns } from "./turn-paging";

const COLUMN_CONTEXT = "agent-request-column";

const END_CONTEXT = "model-call-end";

/** How a model call ended, in words; another reason shows as its id in words. */
const END_LABELS: Readonly<Record<string, string>> = {
  toolCalls: m("called tools", { context: "model-call-end" }),
  answer: m("answered", { context: "model-call-end" }),
  empty: m("empty answer", { context: "model-call-end" }),
};

/** Earlier pages read on their own, one after the other; beyond them the reader asks for each. */
const MAX_PAGES_READ_UNASKED = 4;

interface EarlierPageLoaderProps {
  window: AgentInspectTurnWindow;
  onLoaded: (fromTurnNumber: number, trace: AgentInspectTrace) => void;
}

/** Reads one earlier page of turns at the debug level and hands its trace up; draws only a failure. */
const EarlierPageLoader = ({ window, onLoaded }: EarlierPageLoaderProps) => {
  const { t } = useTranslate();
  const { api, conversationId } = useAgentInspectScope();
  const query = api.useTraceQuery({ conversationId, detailLevel: "DEBUG", fromTurnNumber: window.fromTurnNumber, limit: window.limit });
  const { currentData } = query;
  useEffect(() => {
    if (currentData !== undefined) onLoaded(window.fromTurnNumber, mapAgentInspectTrace(currentData));
  }, [currentData, onLoaded, window.fromTurnNumber]);
  if (!query.isError) return null;
  return <p className="text-xs text-destructive">{normalizeDddError(query.error, t("The earlier turns could not be loaded.")).message}</p>;
};

/** The costs of the whole conversation by where they came from, as its header names them. */
export type AgentInspectConversationCosts = Pick<
  AgentInspectConversationHeader,
  "modelCallsCostInUSD" | "toolExecutionCostInUSD" | "overheadCostInUSD" | "subAgentsCostInUSD" | "treeCostInUSD"
>;

/** The parts of the cost split, in order. */
const COST_PARTS: readonly { key: keyof AgentInspectConversationCosts; label: string }[] = [
  { key: "modelCallsCostInUSD", label: m("Model calls %cost%", { context: "agent-conversation-cost" }) },
  { key: "toolExecutionCostInUSD", label: m("Tools %cost%", { context: "agent-conversation-cost" }) },
  { key: "overheadCostInUSD", label: m("Overhead %cost%", { context: "agent-conversation-cost" }) },
  { key: "subAgentsCostInUSD", label: m("Sub-agents %cost%", { context: "agent-conversation-cost" }) },
];

export interface RequestsPanelProps {
  /** The cost split of the whole conversation (all turns, not only the loaded ones), below the table. */
  conversationCosts?: AgentInspectConversationCosts | null;
  /** Conversations of sub-agents below this one: their model calls are listed on their own pages. */
  subAgentConversationCount?: number;
  /** Reads the newest turns again while a turn runs, every n ms (0 = off). */
  livePollingIntervalMs?: number;
  /** Turns read per page, at most 100. */
  pageSize?: number;
  /** The round the table is narrowed to; null for every loaded round. */
  turnNumber?: number | null;
  /** Without it the table shows no round filter. */
  onTurnNumberChange?: (turnNumber: number | null) => void;
}

/**
 * The requests of a conversation: every model call as one row — turn, call number, model, effort, tokens in, out and
 * from the cache, cost, duration, how it ended and the tools it called — with the totals below. It reads the trace at
 * the debug level itself, whatever the Debug switch says (the tab is offered to a reader with the debug right), the
 * newest turns first and the earlier pages after them. A row opens what the model was sent at that call; the button
 * at its end opens the sent payload.
 */
export const RequestsPanel = ({
  conversationCosts = null,
  subAgentConversationCount = 0,
  livePollingIntervalMs = 0,
  pageSize = AGENT_INSPECT_REQUESTS_PAGE_SIZE,
  turnNumber = null,
  onTurnNumberChange,
}: RequestsPanelProps) => {
  const { t } = useTranslate();
  const { api, conversationId, locale, formatCost, openModelContext } = useAgentInspectScope();
  const turnsPerPage = Math.min(100, Math.max(1, Math.floor(pageSize)));
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  // Every part, also one of 0, so the parts add up to the whole.
  const costSplit =
    conversationCosts !== null && COST_PARTS.some((part) => typeof conversationCosts[part.key] === "number")
      ? COST_PARTS.map((part) => t(part.label, { context: "agent-conversation-cost", replacements: { cost: formatCost(conversationCosts[part.key] ?? 0) } }))
      : [];

  const [isRunLive, setIsRunLive] = useState(false);
  const newestQuery = api.useTraceQuery(
    { conversationId, detailLevel: "DEBUG", limit: turnsPerPage },
    { pollingInterval: isRunLive && livePollingIntervalMs > 0 ? livePollingIntervalMs : 0 },
  );
  const newestTrace = useMemo(() => (newestQuery.data ? mapAgentInspectTrace(newestQuery.data) : null), [newestQuery.data]);
  useEffect(() => setIsRunLive(newestTrace?.isRunLive === true), [newestTrace]);

  const [windows, setWindows] = useState<AgentInspectTurnWindow[]>([]);
  const [earlierPages, setEarlierPages] = useState<ReadonlyMap<number, AgentInspectTrace>>(new Map());
  // A page that answers again with what it held (a refetch) keeps its object, so nothing below it renders again.
  const addEarlierPage = useCallback(
    (fromTurnNumber: number, trace: AgentInspectTrace) =>
      setEarlierPages((pages) => {
        const heldPage = pages.get(fromTurnNumber);
        return heldPage !== undefined && JSON.stringify(heldPage) === JSON.stringify(trace) ? pages : new Map(pages).set(fromTurnNumber, trace);
      }),
    [],
  );

  // The newest page moves on while the conversation runs: the turns it held before stay, so no turn drops out between
  // it and the earlier pages.
  const newestTurnsSeenRef = useRef<AgentInspectTrace["turns"]>([]);
  const newestTurnsSeen = useMemo(() => {
    if (newestTrace !== null) newestTurnsSeenRef.current = mergeAgentInspectTurns(newestTurnsSeenRef.current, newestTrace.turns);
    return newestTurnsSeenRef.current;
  }, [newestTrace]);

  const pages = useMemo(() => (newestTrace === null ? [] : [newestTrace, ...earlierPages.values()]), [newestTrace, earlierPages]);
  const coverage = useMemo(() => readAgentInspectTraceCoverage(pages), [pages]);
  const turns = useMemo(
    () => pages.reduce<AgentInspectTrace["turns"]>((merged, page) => mergeAgentInspectTurns(merged, page.turns), newestTurnsSeen),
    [pages, newestTurnsSeen],
  );
  const allRows = useMemo(() => buildAgentInspectModelCallRows(turns), [turns]);
  // the round filter counts the loaded rounds' calls; the table and its sums follow the chosen round
  const roundCounts = useMemo(() => {
    const countsByTurnNumber = new Map<number, number>();
    for (const row of allRows) countsByTurnNumber.set(row.turnNumber, (countsByTurnNumber.get(row.turnNumber) ?? 0) + 1);
    return [...countsByTurnNumber.entries()].sort(([left], [right]) => left - right).map(([roundNumber, count]) => ({ turnNumber: roundNumber, count }));
  }, [allRows]);
  const rows = useMemo(() => (turnNumber === null ? allRows : allRows.filter((row) => row.turnNumber === turnNumber)), [allRows, turnNumber]);
  const totals = useMemo(() => summarizeAgentInspectModelCalls(rows), [rows]);

  const isReadingEarlier = windows.some((window) => !earlierPages.has(window.fromTurnNumber));
  const earlierWindow = isReadingEarlier ? null : previousAgentInspectTracePage(coverage, turnsPerPage);
  const earlierFrom = earlierWindow?.fromTurnNumber ?? null;
  const earlierLimit = earlierWindow?.limit ?? null;
  const readsEarlierUnasked = earlierFrom !== null && windows.length < MAX_PAGES_READ_UNASKED;
  const addWindow = useCallback(
    (fromTurnNumber: number, limit: number) =>
      setWindows((current) => (current.some((window) => window.fromTurnNumber === fromTurnNumber) ? current : [...current, { fromTurnNumber, limit }])),
    [],
  );
  useEffect(() => {
    if (readsEarlierUnasked && earlierFrom !== null && earlierLimit !== null) addWindow(earlierFrom, earlierLimit);
  }, [readsEarlierUnasked, earlierFrom, earlierLimit, addWindow]);

  if (newestQuery.isError) {
    return <StatusCallout tone="destructive" title={t("The trace could not be loaded")} description={normalizeDddError(newestQuery.error, t("The trace could not be loaded.")).message} />;
  }
  if (newestTrace === null) return <Skeleton className="h-48 w-full rounded-2xl" data-testid="agent-requests-loading" />;
  if (newestTrace.turns.length === 0 && rows.length === 0) {
    return <StatusCallout tone="info" title={t("No turn yet")} description={t("The conversation holds no message that started a turn.")} />;
  }

  const count = (value: number | null) => (value === null ? <EmptyValue /> : formatAgentInspectCount(value, locale));
  const percent = (value: number | null) => (value === null ? <EmptyValue /> : `${formatUiNumber(Math.round(value))} %`);
  const totalTurnCount = Math.max(newestTrace.totalTurnCount, coverage.lastTurnNumber ?? 0);
  const coveredTurns =
    coverage.firstTurnNumber !== null && coverage.lastTurnNumber !== null
      ? t("Turns %from%–%to% of %total%", { replacements: { from: coverage.firstTurnNumber, to: coverage.lastTurnNumber, total: totalTurnCount } })
      : null;
  const timingsOf = (row: AgentInspectModelCallRow): string | undefined =>
    row.providerCallMs === null
      ? undefined
      : row.loopOverheadMs === null
        ? t("provider %duration%", { replacements: { duration: format.duration(row.providerCallMs) } })
        : `${t("provider %duration%", { replacements: { duration: format.duration(row.providerCallMs) } })} · ${t("loop %duration%", { replacements: { duration: format.duration(row.loopOverheadMs) } })}`;
  const startedAtOf = (row: AgentInspectModelCallRow): string | undefined => {
    const startedAt = readTraceMoment(row.startedAt);
    return startedAt === null ? undefined : new Intl.DateTimeFormat(locale, { dateStyle: "medium", timeStyle: "medium" }).format(startedAt);
  };

  return (
    <div className="flex flex-col gap-3" data-testid="agent-requests-panel">
      {onTurnNumberChange ? <RoundFilter roundCounts={roundCounts} allCount={allRows.length} value={turnNumber} onChange={onTurnNumberChange} /> : null}
      {windows.map((window) => (
        <EarlierPageLoader key={`${window.fromTurnNumber}:${window.limit}`} window={window} onLoaded={addEarlierPage} />
      ))}
      <Card className="gap-0 py-0">
        <CardContent className="flex flex-col gap-3 px-2 py-3.5">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3">
            <div className="min-w-0">
              <h3 className="flex items-center gap-2 text-sm font-bold">
                {t("Model calls of this conversation")}
                {isRunLive ? <LiveDot label={t("A turn runs right now")} /> : null}
              </h3>
              <p className="text-xs text-muted-foreground">
                {t("A row opens what the model was sent at that call.")}
                {subAgentConversationCount > 0
                  ? ` ${t(
                      "{count, plural, one {The calls of the sub-agent's conversation are listed in that conversation (tab Delegation).} other {The calls of the # sub-agent conversations are listed in those conversations (tab Delegation).}}",
                      { count: subAgentConversationCount },
                    )}`
                  : null}
              </p>
            </div>
            <div className="ml-auto flex flex-wrap items-center gap-3">
              {coveredTurns !== null ? (
                <span className="text-xs text-muted-foreground tabular-nums" data-testid="agent-requests-coverage">
                  {coveredTurns}
                </span>
              ) : null}
              {isReadingEarlier ? <span className="text-xs text-muted-foreground">{t("Reading earlier turns…")}</span> : null}
              {earlierFrom !== null && earlierLimit !== null && !readsEarlierUnasked ? (
                <Button type="button" variant="outline" size="sm" data-testid="agent-requests-load-earlier" onClick={() => addWindow(earlierFrom, earlierLimit)}>
                  <ChevronsUp />
                  {t("Load earlier turns")}
                </Button>
              ) : null}
            </div>
          </div>

          {rows.length === 0 ? (
            <p className="px-3 text-sm text-muted-foreground" data-testid="agent-requests-empty">
              {t("The loaded turns hold no model call.")}
            </p>
          ) : (
            <Table className="min-w-[1080px]" data-testid="agent-requests-table">
              <TableHeader>
                <TableRow>
                  <TableHead className="text-right">{t("Turn", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Call", { context: "agent-request-column" })}</TableHead>
                  <TableHead>{t("Model", { context: "agent-request-column" })}</TableHead>
                  <TableHead>{t("Effort", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Tokens in", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Tokens out", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("From the cache", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Cache", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Cost", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="text-right">{t("Duration", { context: "agent-request-column" })}</TableHead>
                  <TableHead>{t("Ended with", { context: "agent-request-column" })}</TableHead>
                  <TableHead>{t("Tools called", { context: "agent-request-column" })}</TableHead>
                  <TableHead className="w-10">
                    <span className="sr-only">{t("Sent payload")}</span>
                  </TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {rows.map((row, position) => {
                  const contextMessageId = row.contextMessageId;
                  const isFirstOfTurn = position === 0 || rows[position - 1].turnNumber !== row.turnNumber;
                  const endLabel = row.stopReason === null ? null : Object.hasOwn(END_LABELS, row.stopReason) ? t(END_LABELS[row.stopReason], { context: END_CONTEXT }) : wordsOfIdentifier(row.stopReason);
                  const toolNames = row.toolNames.join(", ");
                  const callName = t("Turn %turn%, call %call%", { replacements: { turn: row.turnNumber, call: row.callNumber } });
                  const payloadTitle = row.hasStoredPayload ? t("Sent payload") : `${t("Sent payload")} · ${t("payload can only be rebuilt")}`;
                  return (
                    <TableRow
                      key={row.key}
                      className={cn(contextMessageId !== null && "cursor-pointer", row.isTruncated && "opacity-60", isFirstOfTurn && position > 0 && "border-t-2")}
                      onClick={contextMessageId !== null ? () => openModelContext(contextMessageId, "composition") : undefined}
                      data-testid="agent-requests-row"
                      data-step-id={row.stepId}
                    >
                      <TableCell className="text-right text-[13px] font-semibold tabular-nums" title={startedAtOf(row)}>
                        {isFirstOfTurn ? row.turnNumber : <span className="sr-only">{row.turnNumber}</span>}
                      </TableCell>
                      <TableCell className="text-right text-[13px] text-muted-foreground tabular-nums">{row.callNumber}</TableCell>
                      <TableCell className="max-w-48">
                        {contextMessageId !== null ? (
                          <button
                            type="button"
                            className="block max-w-full truncate text-left text-[13px] font-semibold hover:underline"
                            title={row.modelName ?? undefined}
                            aria-label={`${callName}: ${t("What the model saw")}`}
                          >
                            {row.modelLabel ?? row.modelName ?? "—"}
                          </button>
                        ) : (
                          <span className="block truncate text-[13px] font-semibold" title={row.modelName ?? undefined}>
                            {row.modelLabel ?? row.modelName ?? <EmptyValue />}
                          </span>
                        )}
                      </TableCell>
                      <TableCell className="text-[13px] text-muted-foreground">{row.effort ?? <EmptyValue />}</TableCell>
                      <TableCell className="text-right text-[13px] tabular-nums">{count(row.inputTokens)}</TableCell>
                      <TableCell className="text-right text-[13px] tabular-nums">{count(row.outputTokens)}</TableCell>
                      <TableCell className="text-right text-[13px] tabular-nums">{count(row.cachedInputTokens)}</TableCell>
                      <TableCell className="text-right text-[13px] tabular-nums">{percent(row.cachePercent)}</TableCell>
                      <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums">{row.costInUsd === null ? <EmptyValue /> : formatCost(row.costInUsd)}</TableCell>
                      <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums" title={timingsOf(row)}>
                        {row.durationMs === null ? <EmptyValue /> : format.duration(row.durationMs)}
                      </TableCell>
                      <TableCell className="text-[13px] whitespace-nowrap">
                        <span className="inline-flex items-center gap-1.5">
                          {endLabel ?? <EmptyValue />}
                          {row.retryCount > 0 ? (
                            <StatusBadge tone="warning" label={t("{count, plural, one {# retry} other {# retries}}", { count: row.retryCount })} />
                          ) : null}
                        </span>
                      </TableCell>
                      <TableCell className="max-w-0 w-[22%]">
                        {toolNames === "" ? (
                          <EmptyValue />
                        ) : (
                          <span className="block truncate font-mono text-xs text-muted-foreground" title={toolNames}>
                            {toolNames}
                          </span>
                        )}
                      </TableCell>
                      <TableCell className="w-10 text-right">
                        {contextMessageId !== null ? (
                          <button
                            type="button"
                            className="inline-flex size-7 items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                            title={payloadTitle}
                            aria-label={`${callName}: ${payloadTitle}`}
                            data-testid="agent-requests-open-payload"
                            onClick={(event) => {
                              event.stopPropagation();
                              openModelContext(contextMessageId, "payload");
                            }}
                          >
                            <FileJson className="size-3.5" aria-hidden />
                          </button>
                        ) : null}
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
              <TableFooter>
                <TableRow data-testid="agent-requests-totals">
                  <TableCell colSpan={4} className="text-[13px]">
                    <span className="font-bold">{t("Total", { context: "agent-request-column" })}</span>
                    <span className="font-normal text-muted-foreground">
                      {" · "}
                      {t("{count, plural, one {# model call} other {# model calls}}", { count: totals.callCount })}
                      {coveredTurns !== null ? ` · ${coveredTurns}` : null}
                    </span>
                  </TableCell>
                  <TableCell className="text-right text-[13px] tabular-nums">{count(totals.inputTokens)}</TableCell>
                  <TableCell className="text-right text-[13px] tabular-nums">{count(totals.outputTokens)}</TableCell>
                  <TableCell className="text-right text-[13px] tabular-nums">{count(totals.cachedInputTokens)}</TableCell>
                  <TableCell className="text-right text-[13px] tabular-nums">{percent(totals.cachePercent)}</TableCell>
                  <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums">{totals.costInUsd === null ? <EmptyValue /> : formatCost(totals.costInUsd)}</TableCell>
                  <TableCell className="text-right text-[13px] whitespace-nowrap tabular-nums">{totals.durationMs === null ? <EmptyValue /> : format.duration(totals.durationMs)}</TableCell>
                  <TableCell className="text-[13px] whitespace-nowrap">
                    {totals.retryCount > 0 ? t("{count, plural, one {# retry} other {# retries}}", { count: totals.retryCount }) : null}
                  </TableCell>
                  <TableCell colSpan={2} />
                </TableRow>
              </TableFooter>
            </Table>
          )}
          {costSplit.length > 0 ? (
            <p className="mt-3 px-3 text-xs text-muted-foreground tabular-nums" data-testid="agent-requests-cost-split">
              <span className="font-semibold text-foreground">
                {t("Whole conversation %cost%", { replacements: { cost: formatCost(conversationCosts?.treeCostInUSD ?? 0) } })}
              </span>
              {" = "}
              {costSplit.join(" + ")}
            </p>
          ) : null}
        </CardContent>
      </Card>
    </div>
  );
};
