import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { formatUiNumber, m, useFormatLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, StatusBadge, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { type UrlStateAdapter, useUrlListState } from "@mgamadeus/ddd-admin-ui/logic";
import { type EntityDetailBack, EntityDetailShell, type EntityTab, EntityTabs, MoreActionsMenu, StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, cn, Label, type PageLinkComponent, Switch, useLinkComponent } from "@mgamadeus/ddd-admin-ui/primitives";
import type { CodeHighlighterLoader } from "@mgamadeus/ddd-admin-ui/files";
import { Bug, RefreshCw } from "lucide-react";
import { type ReactNode, useCallback, useEffect, useId, useMemo, useRef, useState } from "react";
import { createTraceFormat, describeTraceEffort, readTraceMoment } from "../../chat/trace/trace-format";
import type { TraceDescribeMount, TraceEntityDescription, TraceEntityReference, TraceFileChange, TraceHostBindings, TraceViewMode } from "../../chat/trace/trace-types";
import { TraceViewModeSwitch } from "../../chat/trace/TraceViewModeSwitch";
import type { ConversationTraceLevel } from "../../contract/conversation-trace";
import type { AgentQualityApi } from "../quality/agent-quality-api";
import { SaveAsEvalCaseDialog } from "../quality/SaveAsEvalCaseDialog";
import type { AgentInspectApi } from "./agent-inspect-api";
import { mapAgentInspectSandboxChronicle } from "./agent-inspect-mappers";
import type {
  AgentInspectConversationHeader,
  AgentInspectFileChange,
  AgentInspectFileChangeArg,
  AgentInspectFileChangeDiffResponse,
  AgentInspectStep,
  AgentInspectTrace,
  AgentInspectTurn,
} from "./agent-inspect-types";
import { BackgroundJobsPanel } from "./BackgroundJobsPanel";
import { ReadOnlyViewNote } from "./ReadOnlyViewNote";
import { ContextPanel } from "./ContextPanel";
import { useConversationActions } from "./ConversationActions";
import { ConversationTurns } from "./ConversationTurns";
import { DebugBarSwitch, DebugSwitchBar } from "./DebugSwitchBar";
import {
  AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS,
  type AgentInspectDebugSwitches,
  readAgentInspectDebugSwitches,
  writeAgentInspectDebugSwitches,
} from "./debug-switches";
import { DelegationPanel } from "./DelegationPanel";
import { readAgentInspectModelLabel, readAgentInspectPlanProgress } from "./header-facts";
import {
  AGENT_LIVE_RUN_STATES,
  AGENT_ORIGIN_CONTEXT,
  AGENT_ORIGIN_LABELS,
  AGENT_CONVERSATION_RUN_STATE,
  AGENT_CONVERSATION_RUN_STATE_CONTEXT,
  agentOriginOf,
  formatAgentInspectCost,
  formatAgentInspectCount,
  isKnownAgentRunState,
} from "./inspect-format";
import { AgentTraceFrame, type AgentTraceFrameAttributes, InspectFactCard, InspectMeter, LiveDot } from "./inspect-parts";
import { type AgentInspectFileSelection, type AgentInspectScope, AgentInspectScopeProvider, type AgentInspectSubjectFilter } from "./inspect-scope";
import { ModelContextDialog, type ModelContextView } from "./ModelContextDialog";
import { RequestsPanel } from "./RequestsPanel";
import { FilesPanel, SandboxPanel } from "./SandboxPanel";
import { StepDetailDialog } from "./StepDetailDialog";
import { AGENT_INSPECT_TURN_PAGE_SIZE, collectAgentInspectModelCalls, findAgentInspectStep, newestAgentInspectModelCallMessageId } from "./turn-paging";
import { readSubjectFilter, SubjectFilterNote, WorkedRecordsPanel } from "./WorkedRecordsPanel";
import { useQueryLoader } from "./use-query-loader";
import { useInspectLiveSignal } from "./use-inspect-live-signal";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { createReadOnlyConversationClient } from "../../chat/transcript/read-only-conversation-client";

/** The tabs of the conversation detail, in order. */
export const AGENT_CONVERSATION_DETAIL_TABS = ["conversation", "delegation", "sandbox", "files", "records", "backgroundJobs", "requests", "context"] as const;
export type AgentConversationDetailTab = (typeof AGENT_CONVERSATION_DETAIL_TABS)[number];

/**
 * What the detail keeps in the URL: the tab, the debug switch, the view mode of the steps, the switches of the debug
 * bar (unless the host keeps them, `debugSwitches`) and its truncated rows, the model call whose context is open (`call` = its message id, `callView` = `payload`), the message
 * a link names (`message`: its turn is marked and scrolled to), the step whose detail is open (`step` = its id) and
 * the file of the sandbox and files tabs (`file` = its path, `change` = the id of one of its changes) and the record
 * whose steps the conversation tab shows (`subject` = `<class>#<id>`, from the worked records).
 */
export const AGENT_CONVERSATION_DETAIL_KEYS = ["tab", "debug", "view", "switches", "truncated", "call", "callView", "message", "step", "file", "change", "subject"] as const;

/**
 * The query of a link to a file of a conversation's sandbox tab: `tab=sandbox&file=<path>&change=<id>`. A host adds
 * it to its route of the conversation detail; the tab opens with that file picked and that change shown.
 */
export const buildAgentConversationSandboxQuery = ({ path, fileChangeId }: { path?: string | null; fileChangeId?: number | null }): string => {
  const query = new URLSearchParams({ tab: "sandbox" });
  if (path) query.set("file", path);
  if (fileChangeId != null) query.set("change", String(fileChangeId));
  return query.toString();
};

const TAB_CONTEXT = "agent-conversation-tab";

const TAB_LABELS: Readonly<Record<AgentConversationDetailTab, string>> = {
  conversation: m("Conversation", { context: "agent-conversation-tab" }),
  delegation: m("Delegation", { context: "agent-conversation-tab" }),
  sandbox: m("Sandbox", { context: "agent-conversation-tab" }),
  files: m("Files", { context: "agent-conversation-tab" }),
  records: m("Worked records", { context: "agent-conversation-tab" }),
  backgroundJobs: m("Background jobs", { context: "agent-conversation-tab" }),
  requests: m("Requests", { context: "agent-conversation-tab" }),
  context: m("Context", { context: "agent-conversation-tab" }),
};

const TRACE_VIEW_MODES: readonly TraceViewMode[] = ["summary", "normal", "verbose"];

const diffKeyOf = (arg: AgentInspectFileChangeArg): string => `${arg.conversationId}:${arg.fileChangeId}`;

export interface AgentConversationDetailScreenProps {
  /** The hooks of the inspection routes (`createAgentInspectApi`, or `createStaticAgentInspectApi` over fixtures). */
  api: AgentInspectApi;
  conversationId: number;
  /** Where the tab, the debug switch and the open model call are kept (the host's URL adapter). */
  urlStateAdapter: UrlStateAdapter;
  /** The list the back button leads to. */
  back?: EntityDetailBack;
  /** The app's router link; default the admin UI provider's. */
  linkComponent?: PageLinkComponent;
  /** The detail route of another conversation (a sub-agent's, the parent's); without it they are not linked. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** The record behind an id argument of a tool call, as a chip (`describeEntity` of the trace blocks). */
  describeEntity?: (reference: TraceEntityReference) => TraceEntityDescription | null;
  /** The detail route of the record behind an id argument (`worldId`, 12); null for an argument without a screen. */
  buildEntityHref?: (argumentName: string, id: number) => string | null;
  /** The host's label and tint of a mount of the sandbox. */
  describeMount?: TraceDescribeMount;
  /** Opens a changed file in the host's viewer. */
  openFileInViewer?: (fileChange: TraceFileChange) => void;
  /** Formats an amount in US dollars; default four digits for small amounts. */
  formatCost?: (costInUsd: number) => string;
  /** Draws the markdown of an answer; without it answers are shown as plain text. */
  renderMarkdown?: (source: string) => ReactNode;
  /**
   * The attributes of the element around the chat's trace blocks: the selector the host maps the package's
   * `--agents-*` properties to its theme below (`{ "data-agent-window": "" }` for a host that themes its chat window).
   */
  traceFrameAttributes?: AgentTraceFrameAttributes;
  /** How the agent is named beside its answers; default "Agent". */
  agentDisplayName?: string;
  /** The reader may switch to the debug level (arguments, results, costs, the sent payload). */
  isDebugAllowed?: boolean;
  /** The reader may drive the conversation: continue as admin, truncate, replay, stop, cancel. */
  isDriveAllowed?: boolean;
  /** False: the drive controls show, disabled (the environment locks writes). */
  writesAllowed?: boolean;
  /** The models "Continue as admin" offers beside the conversation's own. */
  selectableModelNames?: readonly string[];
  /** How often a running conversation is read again, in ms; 0 switches it off. Default 4000. */
  livePollingIntervalMs?: number;
  /** How many turns are read at once. Default 10, at most 100. */
  turnPageSize?: number;
  /** More actions right of the title, before the package's own. */
  headerActions?: ReactNode;
  /**
   * The preview of a changed file as it is stored, for the "Preview" side of the sandbox and files tabs (the host's
   * own file viewer on the stored version, read under the reader's rights). It answers null for a change without a
   * stored version; without the prop the tabs show the diff alone. Its second argument carries `fallback`: the file's
   * content rebuilt from the recorded change (null when the diff does not hold the whole file), which the host shows
   * in place of its own "cannot show this file" state (file gone, no read right, not released by the malware check);
   * for a change the host answers null for, the tabs show that fallback themselves.
   */
  renderFilePreview?: AgentInspectScope["renderFilePreview"];
  /** The facts of the conversation's live workspace (state, usage, a link to its screen), above the sandbox tab. */
  renderSandboxFacts?: (header: AgentInspectConversationHeader) => ReactNode;
  /** The display name of a model by its catalog name ("GPT-6 Luna"), for the models the trace does not name itself. */
  describeModelName?: (modelName: string) => string | null;
  /** The label of a record's kind by its class ("Order"), for the worked records; null or absent: the short class name. */
  describeSubjectKind?: (subjectEntityClass: string) => string | null;
  /** The hooks of the quality routes: with them a debug reader saves a turn as an evaluation case. */
  qualityApi?: Pick<AgentQualityApi, "useDraftEvalCaseMutation">;
  /** Colours the JSON of the evaluation case draft, and the source of a file rebuilt from a recorded change, with the host's highlighter. */
  loadCodeHighlighter?: CodeHighlighterLoader;
  /**
   * The switches of the debug bar, kept by the host (its stored preference, so they hold across conversations); with
   * `onDebugSwitchesChange` the bar is controlled, without it the switches live in the URL (`switches`).
   */
  debugSwitches?: AgentInspectDebugSwitches;
  onDebugSwitchesChange?: (switches: AgentInspectDebugSwitches) => void;
  /**
   * The read-only client of the conversation tab's transcript (`createAgentInspectReadClient`): the messages render
   * through the chat's renderer and their widgets read through it (a stored step with who answered it). With its
   * `subscribeToConversationChanges` (the host's realtime transport on the inspector's grant) the screen follows a
   * running conversation live ("Live" in the head) instead of reading at an interval. Without it the widgets that
   * read show that they cannot be read here.
   */
  transcriptClient?: AgentsConversationClient;
}

interface HeaderCardsProps {
  header: AgentInspectConversationHeader;
  /** The loaded turns: the next step of the task plan comes from the newest plan among them. */
  turns: readonly AgentInspectTurn[];
  isRunLive: boolean;
  isDebug: boolean;
  locale: string | undefined;
  formatCost: (costInUsd: number) => string;
}

/** The facts of the conversation in five cards in one row: model, cost, state, progress, context. */
const HeaderCards = ({ header, turns, isRunLive, isDebug, locale, formatCost }: HeaderCardsProps) => {
  const { t } = useTranslate();
  const format = useMemo(() => createTraceFormat(locale), [locale]);
  const runState = header.runState ?? null;
  const heartbeatAt = readTraceMoment(header.runHeartbeatAt);
  const lastInboundAt = readTraceMoment(header.lastInboundMessageAt);
  const tokens = (header.treeInputTokens ?? 0) + (header.treeOutputTokens ?? 0);
  const failedRowCount = header.failedRowCount ?? 0;
  const contextFillPercent = header.contextFillPercent ?? null;
  const planProgress = useMemo(() => readAgentInspectPlanProgress(header, turns), [header, turns]);
  const shownModelName = header.modelNameOverride ?? header.modelName ?? null;
  const count = (value: number | null | undefined) => formatAgentInspectCount(value ?? 0, locale);
  // Token counts from 10,000 in thousands, so a card's lines fit its width: the locale's short form where it has one
  // ("72K"), else the translated word ("72 Tsd."; German has no short form for thousands).
  const compactCount = (value: number | null | undefined) => {
    if ((value ?? 0) < 10_000) return count(value);
    const localeShortForm = new Intl.NumberFormat(locale, { notation: "compact", maximumFractionDigits: (value ?? 0) >= 1_000_000 ? 1 : 0 }).format(value ?? 0);
    return /\p{L}/u.test(localeShortForm)
      ? localeShortForm
      : t("%count% thousand", { context: "agent-count-short", replacements: { count: formatAgentInspectCount(Math.round((value ?? 0) / 1000), locale) } });
  };
  const runStateWords = isKnownAgentRunState(runState) ? t(AGENT_CONVERSATION_RUN_STATE[runState].label, { context: AGENT_CONVERSATION_RUN_STATE_CONTEXT }) : runState;
  const costParts: { value: number; label: string }[] = [
    { value: header.modelCallsCostInUSD, label: m("Model calls %cost%", { context: "agent-conversation-cost" }) },
    { value: header.toolExecutionCostInUSD, label: m("Tools %cost%", { context: "agent-conversation-cost" }) },
    { value: header.overheadCostInUSD, label: m("Overhead %cost%", { context: "agent-conversation-cost" }) },
    { value: header.subAgentsCostInUSD, label: m("Sub-agents %cost%", { context: "agent-conversation-cost" }) },
  ].flatMap((part) => (typeof part.value === "number" && part.value > 0 ? [{ value: part.value, label: part.label as string }] : []));

  return (
    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5" data-testid="agent-inspect-header-cards">
      <InspectFactCard
        caption={t("Model", { context: "agent-conversation-fact" })}
        value={
          shownModelName !== null ? (
            <span title={shownModelName}>
              {/* The server names the configured model; an override is another model, named from the loaded answers. */}
              {(header.modelNameOverride ? null : header.modelLabel) || readAgentInspectModelLabel(shownModelName, turns)}
            </span>
          ) : (
            <EmptyValue />
          )
        }
        detail={[
          header.reasoningEffort ? t("Effort %effort%", { replacements: { effort: describeTraceEffort(header.reasoningEffort) ?? header.reasoningEffort } }) : null,
          header.modelNameOverride ? t("set by an admin") : null,
          header.budgetBypass ? t("budget lifted") : null,
          (header.runSettingsOverrideCount ?? 0) > 0
            ? t("{count, plural, one {# override} other {# overrides}}", { count: header.runSettingsOverrideCount ?? 0 })
            : null,
        ]
          .filter(Boolean)
          .join(" · ")}
      />
      <InspectFactCard
        caption={t("Cost", { context: "agent-conversation-fact" })}
        value={header.treeCostInUSD != null ? formatCost(header.treeCostInUSD) : <EmptyValue />}
        detail={[
          t("{count, plural, one {# turn} other {# turns}}", { count: header.turnCount ?? 0 }),
          t("{count, plural, one {# model call} other {# model calls}}", { count: header.modelCallCount ?? 0 }),
          t("%count% tokens", { replacements: { count: compactCount(tokens) } }),
        ].join(" · ")}
      >
        {isDebug && costParts.length > 0 ? (
          <span
            className="text-xs leading-5 text-muted-foreground"
            data-testid="agent-inspect-cost-split"
            title={t("%input% in · %output% out · %cached% cached", {
              replacements: { input: count(header.treeInputTokens), output: count(header.treeOutputTokens), cached: count(header.treeCachedInputTokens) },
            })}
          >
            {costParts.map((part) => t(part.label, { context: "agent-conversation-cost", replacements: { cost: formatCost(part.value) } })).join(" · ")}
          </span>
        ) : null}
      </InspectFactCard>
      <InspectFactCard
        caption={t("State", { context: "agent-conversation-fact" })}
        value={
          <span className="inline-flex items-center gap-2">
            {isRunLive ? <LiveDot label={t("A turn runs right now")} /> : null}
            {runStateWords ?? <EmptyValue />}
          </span>
        }
        detail={[
          isRunLive && heartbeatAt !== null
            ? t("Heartbeat %duration% ago", { replacements: { duration: format.duration(Math.max(0, Date.now() - heartbeatAt)) } })
            : lastInboundAt !== null
              ? t("Last message %time%", { replacements: { time: new Intl.DateTimeFormat(locale, { dateStyle: "short", timeStyle: "short" }).format(lastInboundAt) } })
              : null,
          (header.resumeAttempts ?? 0) > 0 ? t("{count, plural, one {resumed # time} other {resumed # times}}", { count: header.resumeAttempts ?? 0 }) : null,
        ]
          .filter(Boolean)
          .join(" · ")}
        tone={runState === "FAILED" || failedRowCount > 0 ? "danger" : runState === "AWAITING_DELEGATES" ? "warning" : undefined}
      >
        {failedRowCount > 0 ? (
          <span className="text-xs font-semibold text-destructive">{t("{count, plural, one {# failed step} other {# failed steps}}", { count: failedRowCount })}</span>
        ) : null}
      </InspectFactCard>
      <InspectFactCard
        caption={t("Progress", { context: "agent-conversation-fact" })}
        value={
          planProgress !== null ? (
            t("%done% of %total%", { replacements: { done: planProgress.doneCount, total: planProgress.itemCount } })
          ) : (
            <span className="text-muted-foreground">{t("No task plan")}</span>
          )
        }
        detail={
          planProgress === null
            ? t("The agent worked without a task plan.")
            : planProgress.nextItemTitle !== null
              ? t("Next step: %step%", { replacements: { step: planProgress.nextItemTitle } })
              : planProgress.doneCount >= planProgress.itemCount
                ? t("Every step is done.")
                : planProgress.blockedCount > 0
                  ? t("{count, plural, one {# step is blocked.} other {# steps are blocked.}}", { count: planProgress.blockedCount })
                  : (planProgress.title ?? undefined)
        }
      >
        {planProgress !== null ? (
          <InspectMeter
            percent={(planProgress.doneCount / planProgress.itemCount) * 100}
            label={t("%done% of %total% items of the task plan are done", { replacements: { done: planProgress.doneCount, total: planProgress.itemCount } })}
          />
        ) : null}
      </InspectFactCard>
      <InspectFactCard
        caption={t("Context", { context: "agent-conversation-fact" })}
        value={
          header.contextTokens != null && header.contextThresholdTokens != null
            ? t("%used% / %threshold%", { replacements: { used: compactCount(header.contextTokens), threshold: compactCount(header.contextThresholdTokens) } })
            : contextFillPercent !== null
              ? `${formatUiNumber(Math.round(contextFillPercent))} %`
              : <EmptyValue />
        }
        detail={[
          t("{count, plural, =0 {not compacted} one {# compaction} other {# compactions}}", { count: header.compactionNodeCount ?? 0 }),
          header.loadedSkillCount != null ? t("{count, plural, one {# skill loaded} other {# skills loaded}}", { count: header.loadedSkillCount }) : null,
        ]
          .filter(Boolean)
          .join(" · ")}
        tone={contextFillPercent !== null && contextFillPercent >= 90 ? "warning" : undefined}
      >
        {contextFillPercent !== null ? (
          <InspectMeter
            percent={contextFillPercent}
            tone={contextFillPercent >= 100 ? "danger" : contextFillPercent >= 90 ? "warning" : undefined}
            label={t("The context is %percent% % of the compaction threshold", { replacements: { percent: Math.round(contextFillPercent) } })}
          />
        ) : null}
      </InspectFactCard>
    </div>
  );
};

/**
 * One agent conversation for an admin: its facts in the header, a Debug switch for a reader who may, and six tabs
 * kept in the URL.
 *
 * - **Conversation**: turn by turn — the message that started the turn, its steps in the chosen view mode with the
 *   texts the assistant wrote between them, the answers. Every text comes from the trace read itself (a long one is
 *   cut and read whole on demand), so a host needs no messages read of its own; a turn the owner stopped is marked. A tool reached through `call_tool` shows as that tool (with the quiet "via call_tool" mark in the
 *   verbose view); a delegation shows inline at its delegate call and opens the sub-agent's own trace; every model
 *   call and every answer opens what the model was sent ("What the model saw"), with Debug also the sent payload.
 * - **Delegation**: totals, batches, a swimlane per sub-agent, a card per sub-agent with its trace.
 * - **Sandbox** (only for a conversation that ran a command or changed a file): chronicle, touched files, the
 *   history of the picked file with its preview or its diff. A link names the file and the change
 *   (`buildAgentConversationSandboxQuery`).
 * - **Files**: every file change with its preview or its diff.
 * - **Requests** (only for a reader with the debug right): every model call as a row — model, effort, tokens, cache
 *   share, cost, duration, how it ended, the tools it called — with the totals; a row opens what the model was sent.
 * - **Context**: the composition of the newest model call and the compaction nodes.
 *
 * Every step of a turn opens to its detail beside the conversation (`?step=<id>`): a side decision with its input and
 * output, a model call with the context of that very call, a tool call with arguments and result. A link to a step
 * the loaded level does not hold (a skill preload, a decision, a model call exist at the debug level only) switches a
 * reader who may to that level, looks through earlier pages, and says plainly when the step cannot be found.
 *
 * Styles: the admin parts use the host's Tailwind tokens. The steps, terminal and diff blocks are the chat's, so the
 * host imports the package stylesheet and its theme mapping once — `import "@mgamadeus/ddd-agents/styles.css"` and
 * the css file that maps the `--agents-*` properties to its tokens — and names the selector of that mapping in
 * `traceFrameAttributes`. The texts of the chat blocks come from the agents environment (`setAgentsEnvironment`).
 */
export const AgentConversationDetailScreen = ({
  api,
  conversationId,
  urlStateAdapter,
  back,
  linkComponent,
  buildConversationHref,
  describeEntity,
  buildEntityHref,
  describeMount,
  openFileInViewer,
  formatCost,
  renderMarkdown,
  traceFrameAttributes,
  agentDisplayName,
  isDebugAllowed = false,
  isDriveAllowed = false,
  writesAllowed = true,
  selectableModelNames = [],
  livePollingIntervalMs = 4000,
  turnPageSize = AGENT_INSPECT_TURN_PAGE_SIZE,
  headerActions,
  renderFilePreview,
  renderSandboxFacts,
  describeModelName,
  describeSubjectKind,
  qualityApi,
  loadCodeHighlighter,
  debugSwitches: debugSwitchesOfHost,
  onDebugSwitchesChange,
  transcriptClient: transcriptClientOfHost,
}: AgentConversationDetailScreenProps) => {
  const { t } = useTranslate();
  const locale = useFormatLocale();
  const providerLink = useLinkComponent();
  const Link = linkComponent ?? providerLink;
  const debugSwitchId = useId();
  const url = useUrlListState(AGENT_CONVERSATION_DETAIL_KEYS, { adapter: urlStateAdapter, pushKeys: ["tab", "step"], debounceMs: 0 });
  const isDebug = isDebugAllowed && url.values.debug === "1";
  const level: ConversationTraceLevel = isDebug ? "DEBUG" : "STEPS";
  const pageSize = Math.min(100, Math.max(1, Math.floor(turnPageSize)));
  const costOf = useMemo(() => formatCost ?? ((costInUsd: number) => formatAgentInspectCost(costInUsd, locale)), [formatCost, locale]);

  const transcriptClient = useMemo(() => transcriptClientOfHost ?? createReadOnlyConversationClient({}), [transcriptClientOfHost]);
  // Live: the conversation's change signal (the chat's, read-only); every signal reads the head and the turns again.
  const { liveState, signalCount } = useInspectLiveSignal(transcriptClient, conversationId);
  const isLiveSubscribed = liveState === "live";
  // the end of the turns: "To the newest" of the read-only note brings it into view
  const newestAnchorRef = useRef<HTMLDivElement>(null);
  // The header is read again while a run is live (at an interval only without the signal); the first answer says whether it is.
  const [isRunLive, setIsRunLive] = useState(false);
  const conversationQuery = api.useConversationQuery(
    { conversationId },
    { pollingInterval: isRunLive && livePollingIntervalMs > 0 && !isLiveSubscribed ? Math.max(livePollingIntervalMs, 5000) : 0 },
  );
  const { refetch: refetchHeader } = conversationQuery;
  useEffect(() => {
    if (signalCount > 0) void refetchHeader();
  }, [signalCount, refetchHeader]);
  const header = conversationQuery.data?.header ?? null;
  const [trace, setTrace] = useState<AgentInspectTrace | null>(null);
  const isHeaderRunLive = header?.isRunLive === true || AGENT_LIVE_RUN_STATES.includes(header?.runState ?? "");
  useEffect(() => setIsRunLive(isHeaderRunLive || trace?.isRunLive === true), [isHeaderRunLive, trace]);

  const sandboxQuery = api.useSandboxQuery({ conversationId });
  const hasSandbox = useMemo(() => {
    if (!sandboxQuery.data) return false;
    const chronicle = mapAgentInspectSandboxChronicle(sandboxQuery.data);
    return chronicle.entries.length > 0 || chronicle.mounts.some((mount) => mount.files.length > 0);
  }, [sandboxQuery.data]);

  const [loadDiff, diffRunners] = useQueryLoader<AgentInspectFileChangeArg, AgentInspectFileChangeDiffResponse>(api.useFileChangeDiffQuery, diffKeyOf);
  const loadFullDiff = useCallback(
    async (fileChange: TraceFileChange): Promise<string> => {
      if (fileChange.id == null) return fileChange.diffPreview ?? "";
      const ownerConversationId = (fileChange as { conversationId?: number | null }).conversationId ?? conversationId;
      const answer = await loadDiff({ conversationId: ownerConversationId, fileChangeId: fileChange.id });
      return answer.diff ?? fileChange.diffPreview ?? "";
    },
    [conversationId, loadDiff],
  );

  const debugSwitches: AgentInspectDebugSwitches =
    onDebugSwitchesChange !== undefined ? (debugSwitchesOfHost ?? AGENT_INSPECT_DEBUG_SWITCH_DEFAULTS) : readAgentInspectDebugSwitches(url.values.switches);
  const setDebugSwitches = (switches: AgentInspectDebugSwitches) => {
    if (onDebugSwitchesChange !== undefined) onDebugSwitchesChange(switches);
    else url.setValue("switches", writeAgentInspectDebugSwitches(switches));
  };
  // The turns are read again on "Refresh"; the counter tells the turns list to.
  const [refreshCount, setRefreshCount] = useState(0);

  const { actions, headerActions: driveActions, menuItems: driveMenuItems, dialogs } = useConversationActions({
    api,
    conversationId,
    isDriveAllowed,
    writesAllowed,
    selectableModelNames,
    configuredModelName: header?.modelNameOverride ?? header?.modelName ?? null,
    isRunActive: isRunLive,
  });

  const { setValues } = url;
  const openModelContext = useCallback(
    (messageId: number, view: ModelContextView = "composition") => setValues({ call: String(messageId), callView: view === "composition" ? "" : view }),
    [setValues],
  );

  const openStepDetail = useCallback((stepId: string) => setValues({ step: stepId }), [setValues]);
  const [evalCaseMessageId, setEvalCaseMessageId] = useState<number | null>(null);
  const openEvalCase = useMemo(() => (qualityApi && isDebug ? (messageId: number) => setEvalCaseMessageId(messageId) : undefined), [qualityApi, isDebug]);
  const selectedFilePath = url.values.file === "" ? null : url.values.file;
  const selectedFileChangeId = /^\d+$/.test(url.values.change) ? Number(url.values.change) : null;
  const fileSelection = useMemo(
    (): AgentInspectFileSelection => ({
      filePath: selectedFilePath,
      fileChangeId: selectedFileChangeId,
      select: (filePath, fileChangeId = null) => setValues({ file: filePath ?? "", change: fileChangeId === null ? "" : String(fileChangeId) }),
    }),
    [selectedFilePath, selectedFileChangeId, setValues],
  );
  const onlySubject = useMemo(() => readSubjectFilter(url.values.subject), [url.values.subject]);
  const showStepsOfSubject = useCallback(
    (subject: AgentInspectSubjectFilter | null) =>
      setValues(subject === null ? { subject: "" } : { tab: "", subject: `${subject.subjectEntityClass}#${subject.subjectEntityId}`, message: "", step: "" }),
    [setValues],
  );
  const sandboxFacts = useMemo(() => (renderSandboxFacts && header ? () => renderSandboxFacts(header) : undefined), [renderSandboxFacts, header]);

  const host = useMemo(
    (): TraceHostBindings => ({
      linkComponent: Link,
      describeEntity,
      buildEntityHref,
      describeMount,
      formatCost: costOf,
      loadFullDiff,
      openFileInViewer,
      buildChildConversationHref: buildConversationHref,
    }),
    [Link, describeEntity, buildEntityHref, describeMount, costOf, loadFullDiff, openFileInViewer, buildConversationHref],
  );
  const shownAgentName = agentDisplayName ?? t("Agent", { context: "agent-turn-author" });
  const scope = useMemo(
    (): AgentInspectScope => ({
      api,
      conversationId,
      level,
      isDebug,
      locale,
      formatCost: costOf,
      linkComponent: Link,
      host,
      describeMount,
      loadFullDiff,
      renderMarkdown,
      frameAttributes: traceFrameAttributes,
      transcriptClient,
      agentSpaceId: header?.agentSpaceId ?? undefined,
      agentDisplayName: shownAgentName,
      buildConversationHref,
      actions,
      canReadModelContext: isDebugAllowed,
      openModelContext,
      openStepDetail,
      openEvalCase,
      fileSelection,
      renderFilePreview,
      loadCodeHighlighter,
      renderSandboxFacts: sandboxFacts,
      describeModelName,
      describeSubjectKind,
      onlySubject,
      showStepsOfSubject,
    }),
    [
      api,
      conversationId,
      level,
      isDebug,
      locale,
      costOf,
      Link,
      host,
      describeMount,
      loadFullDiff,
      renderMarkdown,
      traceFrameAttributes,
      transcriptClient,
      header?.agentSpaceId,
      shownAgentName,
      buildConversationHref,
      actions,
      isDebugAllowed,
      openModelContext,
      openStepDetail,
      openEvalCase,
      fileSelection,
      renderFilePreview,
      loadCodeHighlighter,
      sandboxFacts,
      describeModelName,
      describeSubjectKind,
      onlySubject,
      showStepsOfSubject,
    ],
  );

  const availableTabs = AGENT_CONVERSATION_DETAIL_TABS.filter((tab) => (tab !== "sandbox" || hasSandbox) && (tab !== "requests" || isDebugAllowed));
  const requestedTab = url.values.tab as AgentConversationDetailTab;
  const activeTab: AgentConversationDetailTab = availableTabs.includes(requestedTab) ? requestedTab : "conversation";
  const subAgentConversationCount = Math.max(0, (header?.treeConversationCount ?? 1) - 1);
  const tabs: EntityTab[] = availableTabs.map((tab) => ({
    id: tab,
    label: TAB_LABELS[tab],
    context: TAB_CONTEXT,
    count: tab === "delegation" && subAgentConversationCount > 0 ? subAgentConversationCount : tab === "context" && (header?.compactionNodeCount ?? 0) > 0 ? header?.compactionNodeCount : tab === "requests" && (header?.modelCallCount ?? 0) > 0 ? header?.modelCallCount : undefined,
  }));

  // With Debug on the steps always show verbose (the switches of the debug bar choose what); Short and Normal are the
  // views without Debug.
  const requestedViewMode = url.values.view as TraceViewMode;
  const viewMode: TraceViewMode = isDebug ? "verbose" : requestedViewMode === "summary" ? "summary" : "normal";
  const includeTruncated = isDebug && url.values.truncated === "1";
  const newestModelCallMessageId = useMemo(() => newestAgentInspectModelCallMessageId(trace?.turns ?? []), [trace]);
  // The model and effort of a model call for the request drawer: from its step, the model as the catalog names it.
  const describeModelCall = useCallback(
    (modelCall: { messageId: number }) => {
      const turns = trace?.turns ?? [];
      for (const turn of turns) {
        const step = turn.steps.find((candidate) => candidate.kind === "MODEL_CALL" && candidate.messageId === modelCall.messageId);
        if (step) return { modelLabel: readAgentInspectModelLabel(step.modelCall?.modelName ?? null, [turn]) ?? step.modelLabel, effort: step.modelCall?.effort ?? null };
      }
      return null;
    },
    [trace],
  );

  const openCallMessageId = /^\d+$/.test(url.values.call) ? Number(url.values.call) : null;
  const modelCalls = useMemo(() => collectAgentInspectModelCalls(trace?.turns ?? []), [trace]);
  const openStepId = url.values.step === "" ? null : url.values.step;
  const openStep = useMemo((): AgentInspectStep | null => findAgentInspectStep(trace?.turns ?? [], openStepId), [openStepId, trace]);
  // A linked step that the loaded level does not hold (a skill preload, a side decision, a model call exist at the
  // debug level only): a reader who may switches to that level once per link; the turns then look for it in earlier
  // pages, and the detail says so plainly when it stays unresolved.
  const debugTriedForStepId = useRef<string | null>(null);
  const isStepMissing = activeTab === "conversation" && openStepId !== null && trace !== null && openStep === null;
  const switchesToDebugForStep = isStepMissing && !isDebug && isDebugAllowed && trace.level === "STEPS" && debugTriedForStepId.current !== openStepId;
  useEffect(() => {
    if (!switchesToDebugForStep) return;
    debugTriedForStepId.current = openStepId;
    setValues({ debug: "1", view: "", truncated: "" });
  }, [switchesToDebugForStep, openStepId, setValues]);
  const [isSearchingFocus, setIsSearchingFocus] = useState(false);
  const focusStepId = activeTab === "conversation" && !switchesToDebugForStep ? openStepId : null;
  // The trace of the level just switched to is still on its way while the held one is of the level before.
  const isStepStillLoading = trace === null || trace.level !== level || switchesToDebugForStep || isSearchingFocus;

  const accountLabel = conversationQuery.data?.accountLabel ?? null;
  const agentSpaceLabel = conversationQuery.data?.agentSpaceLabel ?? null;
  const origin = header ? agentOriginOf(header) : null;
  const parentHref = header?.rootConversationId != null && header.rootConversationId !== conversationId ? (buildConversationHref?.(header.rootConversationId) ?? null) : null;
  const fallbackTitle = t("Conversation #%id%", { replacements: { id: conversationId } });
  const runState = header?.runState ?? null;
  const originWords = origin ? (Object.hasOwn(AGENT_ORIGIN_LABELS, origin) ? t(AGENT_ORIGIN_LABELS[origin], { context: AGENT_ORIGIN_CONTEXT }) : origin) : null;
  const refresh = () => {
    void conversationQuery.refetch();
    void sandboxQuery.refetch();
    setRefreshCount((current) => current + 1);
  };
  const moreActions = [
    ...driveMenuItems,
    {
      id: "copyId",
      label: t("Copy the conversation ID"),
      onSelect: () => void navigator.clipboard?.writeText(String(conversationId)),
      separatorBefore: driveMenuItems.length > 0,
    },
  ];

  return (
    <AgentInspectScopeProvider value={scope}>
      <EntityDetailShell
        title={header?.title}
        fallbackTitle={fallbackTitle}
        back={back}
        linkComponent={Link}
        isLoading={conversationQuery.isLoading}
        error={
          conversationQuery.isError
            ? normalizeDddError(conversationQuery.error, t("The conversation could not be loaded.")).message
            : !conversationQuery.isLoading && conversationQuery.data !== undefined && header === null
              ? t("The conversation does not exist.")
              : undefined
        }
        description={
          header ? (
            <span className="inline-flex flex-wrap items-center justify-center gap-1.5" data-testid="agent-inspect-chips">
              {isRunLive ? <LiveDot label={t("A turn runs right now")} /> : null}
              {isKnownAgentRunState(runState) ? (
                <StatusBadge
                  tone={AGENT_CONVERSATION_RUN_STATE[runState].tone}
                  label={t(AGENT_CONVERSATION_RUN_STATE[runState].label, { context: AGENT_CONVERSATION_RUN_STATE_CONTEXT })}
                />
              ) : runState ? (
                <StatusBadge tone="neutral" label={runState} />
              ) : null}
              {agentSpaceLabel?.label ? <Tag size="sm">{agentSpaceLabel.label}</Tag> : null}
              {accountLabel?.label ? (
                <Tag size="sm">{t("started by %name%", { replacements: { name: accountLabel.label } })}</Tag>
              ) : header.accountId != null ? (
                <Tag size="sm">{t("started by account #%id%", { replacements: { id: header.accountId } })}</Tag>
              ) : null}
              {header.purposeName ? (
                <Tag size="sm" tone="brand">
                  {t("Purpose", { context: "agent-conversation-chip" })} <span className="font-mono">{header.purposeName}</span>
                </Tag>
              ) : null}
              {originWords ? <Tag size="sm">{originWords}</Tag> : null}
              <Tag size="sm">{t("ID %id%", { replacements: { id: conversationId } })}</Tag>
              {header.storesFullRequestSnapshots ? <Tag size="sm">{t("stores sent payloads")}</Tag> : null}
              {parentHref !== null ? (
                <Link href={parentHref} className="text-xs font-semibold text-brand-emphasis hover:underline">
                  {t("Parent conversation #%id%", { replacements: { id: header.rootConversationId ?? 0 } })}
                </Link>
              ) : null}
            </span>
          ) : undefined
        }
        actions={
          <div className="flex flex-wrap items-center justify-end gap-2">
            {driveActions}
            {headerActions}
            {isLiveSubscribed ? (
              <span className="inline-flex h-8 items-center gap-2 rounded-full bg-card px-3 text-xs shadow-sm" data-testid="agent-inspect-live" title={t("New steps and messages appear here without a refresh.")}>
                <LiveDot label={t("Live", { context: "agent-inspect-live" })} />
                <span className="font-semibold">{t("Live", { context: "agent-inspect-live" })}</span>
                <span className="hidden text-muted-foreground sm:inline">{t("follows the conversation", { context: "agent-inspect-live" })}</span>
              </span>
            ) : (
              <Button type="button" variant="outline" size="sm" onClick={refresh} disabled={conversationQuery.isFetching} data-testid="agent-inspect-refresh">
                <RefreshCw className={cn(conversationQuery.isFetching && "animate-spin motion-reduce:animate-none")} />
                {liveState === "disconnected" ? t("Disconnected · Refresh", { context: "agent-inspect-live" }) : t("Refresh")}
              </Button>
            )}
            {isDebugAllowed ? (
              <div className={cn("inline-flex h-8 items-center gap-2 rounded-full px-3 shadow-sm", isDebug ? "bg-foreground text-background dark:bg-muted dark:text-foreground" : "bg-card")}>
                <Bug className={cn("size-3.5", isDebug ? "text-brand" : "text-muted-foreground")} aria-hidden />
                <Label htmlFor={debugSwitchId} className="text-xs font-semibold">
                  {isDebug ? t("Debug on", { context: "agent-conversation-switch" }) : t("Debug off", { context: "agent-conversation-switch" })}
                </Label>
                <Switch
                  id={debugSwitchId}
                  size="sm"
                  checked={isDebug}
                  onCheckedChange={(checked) => url.setValues({ debug: checked ? "1" : "", view: "", truncated: "", callView: "" })}
                  data-testid="agent-inspect-debug-switch"
                />
              </div>
            ) : null}
            <MoreActionsMenu items={moreActions} label={t("More actions on the conversation")} />
          </div>
        }
      >
        {header ? (
          <div className="flex flex-col gap-4" data-testid="agent-conversation-detail" data-debug={isDebug ? "on" : "off"}>
            <HeaderCards header={header} turns={trace?.turns ?? []} isRunLive={isRunLive} isDebug={isDebug} locale={locale} formatCost={costOf} />
            <EntityTabs tabs={tabs} aria-label={t("Sections of the conversation")} activeId={activeTab} onSelect={(tab) => url.setValue("tab", tab === "conversation" ? "" : tab)} align="center" />

            {activeTab === "conversation" ? (
              <>
                {isDebug ? (
                  <DebugSwitchBar
                    switches={debugSwitches}
                    onSwitchChange={(name, isOn) => setDebugSwitches({ ...debugSwitches, [name]: isOn })}
                    onViewRequest={newestModelCallMessageId !== null ? () => openModelContext(newestModelCallMessageId, "composition") : null}
                    extraSwitches={
                      <DebugBarSwitch
                        label={t("Truncated rows", { context: "agent-conversation-switch" })}
                        checked={includeTruncated}
                        onCheckedChange={(checked) => url.setValue("truncated", checked ? "1" : "")}
                        testId="agent-inspect-truncated-switch"
                      />
                    }
                  />
                ) : (
                  <div className="flex flex-wrap items-center gap-x-4 gap-y-2" data-testid="agent-inspect-toolbar">
                    <AgentTraceFrame frameAttributes={traceFrameAttributes}>
                      <TraceViewModeSwitch viewMode={viewMode} onViewModeChange={(nextViewMode) => url.setValue("view", nextViewMode === "normal" ? "" : nextViewMode)} isVerboseAllowed={false} />
                    </AgentTraceFrame>
                    {isDebugAllowed ? (
                      <div className="flex min-w-0 flex-1 items-center gap-2 rounded-xl bg-muted px-3 py-2 text-xs text-muted-foreground" data-testid="agent-inspect-debug-hint">
                        <Bug className="size-3.5 shrink-0" aria-hidden />
                        <span>
                          {t("Debug shows skills, tool calls with arguments and results, compaction, model and effort per turn, tokens, costs, times, sub-agents and the request that was sent.")}
                        </span>
                      </div>
                    ) : null}
                  </div>
                )}
                {onlySubject !== null ? <SubjectFilterNote onlySubject={onlySubject} describeSubjectKind={describeSubjectKind} onClear={() => showStepsOfSubject(null)} /> : null}
                <ConversationTurns
                  viewMode={viewMode}
                  debugSwitches={isDebug ? debugSwitches : null}
                  refreshCount={refreshCount + signalCount}
                  includeTruncated={includeTruncated}
                  ownerLabel={accountLabel?.label ?? t("Owner", { context: "agent-turn-author" })}
                  focusStepId={focusStepId}
                  onFocusSearchChange={setIsSearchingFocus}
                  livePollingIntervalMs={isLiveSubscribed ? 0 : livePollingIntervalMs}
                  turnPageSize={pageSize}
                  onTraceChange={setTrace}
                  focusMessageId={/^\d+$/.test(url.values.message) ? Number(url.values.message) : null}
                />
                <div ref={newestAnchorRef} aria-hidden />
                <ReadOnlyViewNote ownerName={accountLabel?.label ?? null} isLive={isLiveSubscribed || isRunLive} newestAnchorRef={newestAnchorRef} />
              </>
            ) : null}
            {activeTab === "delegation" ? <DelegationPanel /> : null}
            {activeTab === "sandbox" ? <SandboxPanel /> : null}
            {activeTab === "files" ? <FilesPanel /> : null}
            {activeTab === "records" ? <WorkedRecordsPanel /> : null}
            {activeTab === "backgroundJobs" ? <BackgroundJobsPanel /> : null}
            {activeTab === "requests" ? <RequestsPanel conversationCosts={header} subAgentConversationCount={subAgentConversationCount} livePollingIntervalMs={livePollingIntervalMs} /> : null}
            {activeTab === "context" ? <ContextPanel turnPageSize={pageSize} /> : null}
          </div>
        ) : conversationQuery.isLoading ? null : (
          <StatusCallout tone="info" title={fallbackTitle} description={t("The conversation does not exist.")} />
        )}
        <ModelContextDialog
          messageId={openCallMessageId}
          view={url.values.callView === "payload" || url.values.callView === "diff" ? url.values.callView : "composition"}
          modelCalls={modelCalls}
          onMessageIdChange={(messageId) => url.setValues(messageId === null ? { call: "", callView: "" } : { call: String(messageId) })}
          onViewChange={(view) => url.setValue("callView", view === "composition" ? "" : view)}
          describeCall={describeModelCall}
        />
        <StepDetailDialog
          stepId={activeTab === "conversation" ? openStepId : null}
          step={openStep}
          isLoading={isStepStillLoading}
          canSwitchToDebug={isDebugAllowed && !isDebug}
          onClose={() => url.setValue("step", "")}
        />
        {qualityApi ? (
          <SaveAsEvalCaseDialog
            api={qualityApi}
            conversationId={conversationId}
            messageId={evalCaseMessageId ?? undefined}
            open={evalCaseMessageId !== null}
            onOpenChange={(open) => !open && setEvalCaseMessageId(null)}
            loadCodeHighlighter={loadCodeHighlighter}
          />
        ) : null}
        {dialogs}
        {diffRunners}
      </EntityDetailShell>
    </AgentInspectScopeProvider>
  );
};
