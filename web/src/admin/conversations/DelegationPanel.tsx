import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, StatusBadge, type StatusTone, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Card, CardContent, cn, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { ExternalLink, ListTree } from "lucide-react";
import { type ReactNode, useEffect, useMemo, useState } from "react";
import { createTraceFormat, describeTraceModelName, formatTraceClock, readTraceMoment, readTraceRunResultText, readTraceStateOfStatus } from "../../chat/trace/trace-format";
import type { TraceStepState } from "../../chat/trace/trace-types";
import { mapAgentInspectDelegationTree } from "./agent-inspect-mappers";
import type { AgentInspectDelegationBatch, AgentInspectSubAgent } from "./agent-inspect-types";
import { ChildConversationTrace } from "./ConversationTurns";
import { buildDelegationSwimlanes, summarizeDelegation } from "./delegation-swimlanes";
import { formatAgentInspectCount } from "./inspect-format";
import { AgentTraceFrame, InspectActionButton, InspectFactCard } from "./inspect-parts";
import { useAgentInspectScope } from "./inspect-scope";

const STATE_CONTEXT = "agent-sub-agent-state";

const STATE_BADGES: Readonly<Record<TraceStepState, { label: string; tone: StatusTone }>> = {
  running: { label: m("running", { context: "agent-sub-agent-state" }), tone: "info" },
  done: { label: m("done", { context: "agent-sub-agent-state" }), tone: "success" },
  failed: { label: m("failed", { context: "agent-sub-agent-state" }), tone: "danger" },
  waiting: { label: m("queued", { context: "agent-sub-agent-state" }), tone: "warning" },
  cancelled: { label: m("cancelled", { context: "agent-sub-agent-state" }), tone: "neutral" },
};

const BAR_CLASS_NAMES: Readonly<Record<TraceStepState, string>> = {
  running: "bg-info/25 shadow-[inset_0_0_0_1px_var(--info)]",
  done: "bg-success/25 shadow-[inset_0_0_0_1px_var(--success)]",
  failed: "bg-destructive/25 shadow-[inset_0_0_0_1px_var(--destructive)]",
  waiting: "bg-warning/20 shadow-[inset_0_0_0_1px_var(--warning)]",
  cancelled: "bg-muted shadow-[inset_0_0_0_1px_var(--border)]",
};

/** `#3 label`, or the label alone for a sub-agent without a number. */
const nameOf = (subAgent: AgentInspectSubAgent): string => (subAgent.number !== null ? `#${subAgent.number} ${subAgent.label}` : subAgent.label);

const keyOf = (subAgent: AgentInspectSubAgent, position: number): string => `${subAgent.childConversationId ?? "none"}:${subAgent.number ?? position}`;

interface LaneRowProps {
  label: ReactNode;
  detail?: ReactNode;
  isSelected?: boolean;
  onSelect?: () => void;
  children: ReactNode;
}

/** One lane: its name in a fixed column, its bars on the shared axis. */
const LaneRow = ({ label, detail, isSelected = false, onSelect, children }: LaneRowProps) => (
  <div className="grid grid-cols-[minmax(120px,220px)_minmax(0,1fr)] items-center gap-3" data-slot="agent-delegation-lane">
    <button
      type="button"
      onClick={onSelect}
      disabled={onSelect === undefined}
      className={cn("min-w-0 rounded-lg px-2 py-1 text-left", onSelect && "hover:bg-muted", isSelected && "bg-muted")}
    >
      <span className="block truncate text-[13px] font-semibold">{label}</span>
      {detail ? <span className="block truncate text-xs text-muted-foreground">{detail}</span> : null}
    </button>
    <div className="relative h-7 rounded-md bg-muted/60">{children}</div>
  </div>
);

interface BatchChipsProps {
  batches: readonly AgentInspectDelegationBatch[];
  timeOf: (value: string | null | undefined) => string | null;
}

/** The delegation batches of the conversation, one line of chips each. */
const BatchChips = ({ batches, timeOf }: BatchChipsProps) => {
  const { t } = useTranslate();
  if (batches.length === 0) return null;
  return (
    <div className="flex flex-col gap-1.5" data-slot="agent-delegation-batches">
      {batches.map((batch, position) => (
        <div key={batch.delegationBatchId ?? position} className="flex flex-wrap items-center gap-1.5">
          <Tag size="sm" tone="brand">
            {t("Batch #%id%", { replacements: { id: batch.delegationBatchId ?? position + 1 } })}
          </Tag>
          <Tag size="sm">{t("expects %count%", { replacements: { count: batch.expectedDelegationCount ?? 0 } })}</Tag>
          {batch.delegateWakeCondition ? <Tag size="sm">{t("wakes on %condition%", { replacements: { condition: batch.delegateWakeCondition } })}</Tag> : null}
          {batch.quorumSuccessThreshold != null ? <Tag size="sm">{t("quorum %count%", { replacements: { count: batch.quorumSuccessThreshold } })}</Tag> : null}
          {timeOf(batch.deadlineAt) ? (
            <Tag size="sm">
              {t("deadline %time% (%seconds% s)", { replacements: { time: timeOf(batch.deadlineAt) ?? "", seconds: formatUiNumber(batch.timeoutSeconds ?? 0) } })}
            </Tag>
          ) : null}
          {timeOf(batch.settledAt) ? <Tag size="sm">{t("settled %time%", { replacements: { time: timeOf(batch.settledAt) ?? "" } })}</Tag> : <Tag size="sm">{t("open", { context: "agent-delegation-batch" })}</Tag>}
        </div>
      ))}
    </div>
  );
};

/**
 * The delegation of a conversation: what its sub-agents cost together, the batches, a timeline with one lane per
 * sub-agent (its runs as bars on a shared axis, the parent's waiting windows above) and a card per sub-agent with its
 * task, result and figures. A lane, a bar or "Show trace" opens the sub-agent's own trace below the cards.
 */
export const DelegationPanel = () => {
  const { t } = useTranslate();
  const { api, conversationId, locale, formatCost, isDebug, buildConversationHref, linkComponent: Link, frameAttributes, describeModelName } = useAgentInspectScope();
  const modelLabelOf = (subAgent: { modelLabel?: string | null; modelName: string | null }): string | null =>
    subAgent.modelLabel || (subAgent.modelName ? describeModelName?.(subAgent.modelName) : null) || describeTraceModelName(subAgent.modelName);
  const query = api.useDelegationsQuery({ conversationId });
  const tree = useMemo(() => (query.data ? mapAgentInspectDelegationTree(query.data) : null), [query.data]);
  const [selectedKey, setSelectedKey] = useState<string | null>(null);
  const format = useMemo(() => createTraceFormat(locale), [locale]);

  const hasRunningRun = (tree?.subAgents ?? []).some((subAgent) => readTraceStateOfStatus(subAgent.status) === "running") || (tree?.waitingWindows ?? []).some((window) => !window.endedAt);
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    setNow(Date.now());
    if (!hasRunningRun) return undefined;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [hasRunningRun, tree]);

  const swimlanes = useMemo(() => (tree ? buildDelegationSwimlanes({ subAgents: tree.subAgents, waitingWindows: tree.waitingWindows, now }) : null), [tree, now]);
  const totals = useMemo(() => summarizeDelegation(tree?.subAgents ?? []), [tree]);
  // The windows come from delegation batches, or — for runs without a batch row — from the times of the runs.
  const isWaitingDerivedFromRuns = (swimlanes?.waitingWindows ?? []).length > 0 && (swimlanes?.waitingWindows ?? []).every((window) => window.isDerivedFromRuns);

  if (query.isError) {
    return <StatusCallout tone="destructive" title={t("The delegation could not be loaded")} description={normalizeDddError(query.error, t("The delegation could not be loaded.")).message} />;
  }
  if (tree === null) return <Skeleton className="h-48 w-full rounded-2xl" />;
  if (tree.subAgents.length === 0) {
    return <StatusCallout tone="info" title={t("No sub-agents")} description={t("This conversation delegated nothing to a sub-agent.")} />;
  }

  const timeOf = (value: string | null | undefined): string | null => {
    const moment = readTraceMoment(value);
    return moment === null ? null : format.time(moment);
  };
  const selectedSubAgent = tree.subAgents.find((subAgent, position) => keyOf(subAgent, position) === selectedKey) ?? null;
  const tokensOf = (subAgent: AgentInspectSubAgent): number | null =>
    subAgent.inputTokens === null && subAgent.outputTokens === null ? null : (subAgent.inputTokens ?? 0) + (subAgent.outputTokens ?? 0);

  return (
    <div className="flex flex-col gap-4" data-testid="agent-delegation-panel">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <InspectFactCard
          caption={t("Sub-agents", { context: "agent-delegation-total" })}
          value={formatUiNumber(totals.subAgentCount)}
          detail={[
            totals.runningCount > 0 ? t("%count% running", { replacements: { count: totals.runningCount } }) : null,
            totals.failedCount > 0 ? t("%count% failed", { replacements: { count: totals.failedCount } }) : null,
          ]
            .filter(Boolean)
            .join(" · ")}
          tone={totals.failedCount > 0 ? "danger" : undefined}
        />
        <InspectFactCard caption={t("Runs", { context: "agent-delegation" })} value={formatUiNumber(totals.runCount)} detail={t("continued sub-agents run more than once")} />
        <InspectFactCard
          caption={t("Cost of the sub-agents", { context: "agent-delegation" })}
          value={totals.costInUsd !== null ? formatCost(totals.costInUsd) : <EmptyValue />}
          detail={isDebug ? undefined : t("shown with Debug")}
        />
        <InspectFactCard
          caption={t("Tokens of the sub-agents", { context: "agent-delegation" })}
          value={totals.inputTokens !== null || totals.outputTokens !== null ? formatAgentInspectCount((totals.inputTokens ?? 0) + (totals.outputTokens ?? 0), locale) : <EmptyValue />}
          detail={
            totals.inputTokens !== null
              ? t("%input% in, %output% out", {
                  replacements: { input: formatAgentInspectCount(totals.inputTokens ?? 0, locale), output: formatAgentInspectCount(totals.outputTokens ?? 0, locale) },
                })
              : isDebug
                ? undefined
                : t("shown with Debug")
          }
        />
      </div>

      <Card className="gap-0 py-0">
        <CardContent className="flex flex-col gap-3 px-5 py-4">
          <BatchChips batches={tree.batches} timeOf={timeOf} />
          {swimlanes === null ? (
            <p className="text-sm text-muted-foreground">{t("No run of a sub-agent has started yet.")}</p>
          ) : (
            <div className="flex flex-col gap-1.5" data-testid="agent-delegation-swimlanes">
              <div className="grid grid-cols-[minmax(120px,220px)_minmax(0,1fr)] gap-3">
                <span className="px-2 text-xs text-muted-foreground">{t("from %time%", { replacements: { time: format.time(swimlanes.startedAt) } })}</span>
                <div className="relative h-4 text-[11px] text-muted-foreground tabular-nums">
                  {swimlanes.ticks.map((tick) => (
                    <span key={tick.offsetMs} className="absolute top-0 -translate-x-1/2 first:translate-x-0" style={{ left: `${tick.leftPercent}%` }}>
                      {formatTraceClock(tick.offsetMs)}
                    </span>
                  ))}
                </div>
              </div>
              <LaneRow
                label={t("This conversation", { context: "agent-delegation-lane" })}
                detail={t("waits for its sub-agents")}
              >
                {swimlanes.waitingWindows.map((window) => {
                  const title = [
                    window.endedAt === null ? t("waits for sub-agents") : t("waited for sub-agents"),
                    format.duration(window.durationMs),
                    window.isDerivedFromRuns ? t("derived from the run times") : null,
                  ]
                    .filter(Boolean)
                    .join(" · ");
                  return (
                    <span
                      key={window.key}
                      role="img"
                      aria-label={title}
                      className={cn(
                        "absolute inset-y-1 overflow-hidden rounded-sm px-1.5 text-[11px] leading-5 font-semibold whitespace-nowrap text-foreground",
                        BAR_CLASS_NAMES.waiting,
                        window.endedAt === null && "animate-pulse motion-reduce:animate-none",
                      )}
                      style={{ left: `${window.leftPercent}%`, width: `${window.widthPercent}%` }}
                      title={title}
                      data-testid="agent-delegation-waiting-window"
                      data-source={window.source ?? undefined}
                    >
                      {window.widthPercent > 12 ? format.duration(window.durationMs) : null}
                    </span>
                  );
                })}
              </LaneRow>
              {swimlanes.lanes.map((lane, position) => {
                const laneKey = keyOf(lane.subAgent, position);
                return (
                  <LaneRow
                    key={lane.key}
                    label={nameOf(lane.subAgent)}
                    detail={[
                      lane.subAgent.childConversationId !== null ? `#${lane.subAgent.childConversationId}` : null,
                      modelLabelOf(lane.subAgent),
                      lane.subAgent.costInUsd !== null ? formatCost(lane.subAgent.costInUsd) : null,
                    ]
                      .filter(Boolean)
                      .join(" · ")}
                    isSelected={laneKey === selectedKey}
                    onSelect={() => setSelectedKey(laneKey === selectedKey ? null : laneKey)}
                  >
                    {lane.bars.map((bar) => {
                      const state = readTraceStateOfStatus(bar.status);
                      const title = `${t("Run %number%", { replacements: { number: bar.runNumber ?? 1 } })} · ${t(STATE_BADGES[state].label, { context: STATE_CONTEXT })} · ${format.duration(bar.durationMs)}`;
                      return (
                        <button
                          type="button"
                          key={bar.key}
                          onClick={() => setSelectedKey(laneKey)}
                          className={cn(
                            "absolute inset-y-1 overflow-hidden rounded-sm px-1.5 text-left text-[11px] leading-5 font-semibold whitespace-nowrap text-foreground",
                            BAR_CLASS_NAMES[state],
                            bar.endedAt === null && "animate-pulse motion-reduce:animate-none",
                          )}
                          style={{ left: `${bar.leftPercent}%`, width: `${bar.widthPercent}%` }}
                          title={title}
                          aria-label={`${nameOf(lane.subAgent)}: ${title}`}
                          data-testid="agent-delegation-bar"
                        >
                          {bar.widthPercent > 12 ? format.duration(bar.durationMs) : null}
                        </button>
                      );
                    })}
                  </LaneRow>
                );
              })}
            </div>
          )}
          {isWaitingDerivedFromRuns ? (
            <p className="mt-2 text-[11px] text-muted-foreground" data-testid="agent-delegation-waiting-source">
              {t("No delegation batch recorded these waits: the windows are derived from when the sub-agents' runs started and ended.", { context: "agent-delegation-note" })}
            </p>
          ) : null}
        </CardContent>
      </Card>

      <div className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        {tree.subAgents.map((subAgent, position) => {
          const subAgentKey = keyOf(subAgent, position);
          const state = readTraceStateOfStatus(subAgent.status);
          const newestRun = subAgent.runs[subAgent.runs.length - 1];
          const startedAt = readTraceMoment(newestRun?.startedAt);
          const finishedAt = readTraceMoment(newestRun?.finishedAt);
          const tokens = tokensOf(subAgent);
          const childHref = subAgent.childConversationId !== null ? (buildConversationHref?.(subAgent.childConversationId) ?? null) : null;
          return (
            <Card key={subAgentKey} className={cn("gap-0 py-0", subAgentKey === selectedKey && "shadow-[inset_0_0_0_2px_var(--brand-emphasis)]")} data-testid="agent-delegation-card">
              <CardContent className="flex h-full flex-col gap-2.5 px-4 py-3.5">
                <div className="flex items-start justify-between gap-2">
                  <span className="min-w-0 text-sm font-bold break-words">{nameOf(subAgent)}</span>
                  <StatusBadge tone={STATE_BADGES[state].tone} label={t(STATE_BADGES[state].label, { context: STATE_CONTEXT })} />
                </div>
                <dl className="grid grid-cols-[72px_minmax(0,1fr)] gap-x-3 gap-y-1 text-[13px]">
                  <dt className="text-muted-foreground">{t("Task", { context: "agent-delegation" })}</dt>
                  <dd className="line-clamp-4 break-words" title={subAgent.taskText ?? undefined}>
                    {subAgent.taskText || <EmptyValue />}
                  </dd>
                  {subAgent.modelName ? (
                    <>
                      <dt className="text-muted-foreground">{t("Model", { context: "agent-delegation" })}</dt>
                      <dd className="truncate font-semibold" title={subAgent.modelName}>
                        {modelLabelOf(subAgent)}
                      </dd>
                    </>
                  ) : null}
                  <dt className="text-muted-foreground">{t("Duration", { context: "agent-delegation" })}</dt>
                  <dd className="font-semibold tabular-nums">
                    {startedAt === null ? <EmptyValue /> : format.duration((finishedAt ?? now) - startedAt)}
                    {subAgent.runs.length > 1 ? <span className="font-normal text-muted-foreground"> · {t("%count% runs", { replacements: { count: subAgent.runs.length } })}</span> : null}
                  </dd>
                  {subAgent.costInUsd !== null ? (
                    <>
                      <dt className="text-muted-foreground">{t("Cost", { context: "agent-delegation" })}</dt>
                      <dd className="font-semibold tabular-nums">{formatCost(subAgent.costInUsd)}</dd>
                    </>
                  ) : null}
                  {tokens !== null ? (
                    <>
                      <dt className="text-muted-foreground">{t("Tokens", { context: "agent-delegation" })}</dt>
                      <dd className="tabular-nums">
                        <span className="font-semibold">{formatAgentInspectCount(tokens, locale)}</span>
                        {subAgent.tokensAreChildConversationTotal ? <span className="text-muted-foreground"> · {t("whole conversation of the sub-agent")}</span> : null}
                      </dd>
                    </>
                  ) : null}
                  <dt className="text-muted-foreground">{t("Result", { context: "agent-delegation" })}</dt>
                  <dd className="line-clamp-5 break-words" title={newestRun?.verdict ?? undefined}>
                    {readTraceRunResultText(newestRun?.verdict) || newestRun?.failureReason || <span className="text-muted-foreground">{t("no result yet")}</span>}
                  </dd>
                </dl>
                <div className="mt-auto flex flex-wrap items-center gap-1.5 pt-1">
                  {subAgent.childConversationId !== null ? (
                    <InspectActionButton icon={<ListTree aria-hidden />} onClick={() => setSelectedKey(subAgentKey === selectedKey ? null : subAgentKey)} testId="agent-delegation-show-trace">
                      {subAgentKey === selectedKey ? t("Hide trace") : t("Show trace")}
                    </InspectActionButton>
                  ) : null}
                  {childHref !== null ? (
                    <Link href={childHref} className="inline-flex h-7 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold text-brand-emphasis hover:underline">
                      <ExternalLink className="size-3.5" aria-hidden />
                      {t("Conversation #%id%", { replacements: { id: subAgent.childConversationId ?? 0 } })}
                    </Link>
                  ) : null}
                </div>
              </CardContent>
            </Card>
          );
        })}
      </div>

      {selectedSubAgent !== null && selectedSubAgent.childConversationId !== null ? (
        <Card className="gap-0 py-0" data-testid="agent-delegation-trace">
          <CardContent className="flex flex-col gap-3 px-5 py-4">
            <h3 className="text-sm font-bold">{t("Trace of %name%", { replacements: { name: nameOf(selectedSubAgent) } })}</h3>
            <AgentTraceFrame frameAttributes={frameAttributes}>
              <ChildConversationTrace key={selectedSubAgent.childConversationId} conversationId={selectedSubAgent.childConversationId} />
            </AgentTraceFrame>
          </CardContent>
        </Card>
      ) : null}
    </div>
  );
};
