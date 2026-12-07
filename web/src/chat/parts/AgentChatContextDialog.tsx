import { useEffect, useId, useMemo, useRef, useState } from "react";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type { AgentContextReads } from "../../context-composition/agent-context-reads";
import type { AgentCompactionThreshold, AgentInspectMessageArg } from "../../context-composition/agent-inspect-context-types";
import {
  type AgentContextCompositionEntry,
  type AgentContextSegmentView,
  agentContextCompositionOf,
  buildAgentContextCompositionEntries,
  buildAgentContextEntrySegmentViews,
  buildAgentContextSegmentViews,
  summarizeAgentContextComposition,
} from "../../context-composition/context-composition-grouping";
import {
  type AgentContextTranslateFn,
  formatAgentContextPluralText,
  translateAgentContextEntryLabel,
  translateAgentContextSegmentLabel,
} from "../../context-composition/context-segment-label-texts";
import { agentContextSegmentVariantsOf } from "../../context-composition/context-segment-labels";
import {
  compactionThresholdFillPercentOf,
  describeCompactionThresholdSource,
  formatCompactionThresholdFillShare,
} from "../../context-composition/compaction-threshold";
import { formatProportionShare } from "../../context-composition/proportion-share-format";
import { formatSentPayloadText } from "../../context-composition/sent-payload-text";
import type { ConversationTraceViewPolicy } from "../../contract/conversation-trace";
import { classNames } from "../../provider/class-names";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { useTraceFormat } from "../trace/trace-format";
import { resolveCanSeeAgentDebugParts } from "./agent-debug-parts";
import { type AgentChatContextClient, agentChatContextReadsOfClient } from "./agent-chat-context-reads";
import styles from "./chat-context-parts.module.scss";

/** What of a model call's request the chat shows: the context composition or the payload that was sent. */
export type AgentChatContextView = "composition" | "payload";

/** How many segments a text list draws before "Show more" (a whole context can hold hundreds of messages). */
const SEGMENT_WINDOW_SIZE = 25;

/**
 * The translate function of the context names in the chat: the host's texts (`AgentsEnvironment.texts.translate`,
 * the key's context passed on), with the ICU plurals of the counted names filled here.
 */
export const agentChatContextTranslate: AgentContextTranslateFn = (text, options) => {
  const translated = translateText(text, options?.replacements, options?.context);
  return options?.count === undefined ? translated : formatAgentContextPluralText(translated, options.count);
};

/** The reads the parts render from: the host's `api`, else the reads of the conversation client. */
const useAgentChatContextReads = (api: AgentContextReads | undefined, client: AgentChatContextClient | null | undefined): AgentContextReads | null => {
  const contextClient = useOptionalAgentsConversationClient();
  const readingClient = client ?? contextClient;
  return api ?? (readingClient?.getMessageContextComposition ? agentChatContextReadsOfClient(readingClient) : null);
};

/** A token figure: short form, `≈` before an estimate. */
const useTokenText = () => {
  const format = useTraceFormat();
  return (tokenCount: number | null, isEstimate: boolean): string =>
    tokenCount === null ? "–" : `${isEstimate ? "≈ " : ""}${format.count(tokenCount)}`;
};

const segmentCountText = (count: number): string =>
  count === 1 ? translateText("%count% segment", { count }, "one") : translateText("%count% segments", { count }, "other");

const rawMessageCountText = (count: number): string =>
  count === 1 ? translateText("%count% raw message", { count }, "one") : translateText("%count% raw messages", { count }, "other");

interface FillProps {
  family: string;
  positionInFamily: number;
}

/** The colour of a family at its step, as data attributes the stylesheet reads. */
const fillAttributesOf = ({ family, positionInFamily }: FillProps) => ({ "data-family": family, "data-step": String(positionInFamily % 3) });

/**
 * The compaction threshold as the admin banner shows it: its size and state, a fill bar of the context against it,
 * the context now with its share, the compaction nodes and where the threshold comes from.
 */
const CompactionThresholdLine = ({ threshold }: { threshold: AgentCompactionThreshold }) => {
  const format = useTraceFormat();
  const { locale } = useAgentsOwnerSettings();
  if (typeof threshold.thresholdTokens !== "number" || threshold.thresholdTokens <= 0) return null;
  const used = typeof threshold.latestContextInputTokens === "number" ? threshold.latestContextInputTokens : null;
  const fillPercent = compactionThresholdFillPercentOf(threshold);
  const fillShareText = fillPercent === null ? "" : formatCompactionThresholdFillShare(fillPercent, locale ?? undefined);
  const isDue = threshold.isDue === true;
  return (
    <div className={styles.threshold} data-testid="agent-chat-context-threshold" data-due={isDue ? "true" : "false"}>
      <div className={styles.thresholdHead}>
        <span>{translateText("Compaction at %tokens% tokens", { tokens: format.count(threshold.thresholdTokens) })}</span>
        <span className={classNames(styles.mark, isDue ? styles.markWarning : styles.markSuccess)} data-testid="agent-chat-context-threshold-state">
          {isDue ? translateText("Compaction due") : translateText("Under the threshold")}
        </span>
      </div>
      {fillPercent !== null ? (
        <div
          className={styles.thresholdMeter}
          role="meter"
          aria-label={translateText("Context fill of the compaction threshold")}
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={Math.min(100, Math.max(0, fillPercent))}
          aria-valuetext={fillShareText}
        >
          <div className={classNames(styles.thresholdFill, isDue && styles.thresholdFillDue)} style={{ width: `${Math.min(100, Math.max(0, fillPercent))}%` }} />
        </div>
      ) : null}
      <span className={styles.quiet}>
        {translateText("Context now")}: {used === null ? "–" : translateText("%tokens% tokens", { tokens: format.number(used) })}
        {fillPercent !== null ? ` (${translateText("%share% of the threshold", { share: fillShareText })})` : null}
        {" · "}
        {translateText("Compaction nodes")}: {format.number(threshold.compactionNodeCount ?? 0)}
      </span>
      <span className={styles.quiet}>{describeCompactionThresholdSource(threshold, agentChatContextTranslate, format.number)}</span>
    </div>
  );
};

interface SegmentTextsProps {
  title: string;
  segments: readonly AgentContextSegmentView[];
  onClose: () => void;
}

/** The texts of segments one below the other, as plain text (they come from prompts, tools and users). */
const SegmentTexts = ({ title, segments, onClose }: SegmentTextsProps) => {
  const tokenText = useTokenText();
  const [visibleCount, setVisibleCount] = useState(SEGMENT_WINDOW_SIZE);
  const hiddenCount = segments.length - Math.min(visibleCount, segments.length);
  return (
    <section className={styles.detail} data-testid="agent-chat-context-texts">
      <div className={styles.detailHead}>
        <h3 className={styles.detailTitle}>{title}</h3>
        <button type="button" className={styles.close} onClick={onClose} aria-label={translateText("Close")}>
          <Icon name="close" pixelSize={14} />
        </button>
      </div>
      {segments.slice(0, visibleCount).map((segmentView) => {
        const variants = Object.entries(agentContextSegmentVariantsOf(segmentView.segment));
        return (
          <article key={segmentView.key} className={styles.segment} data-segment-type={segmentView.segment.type}>
            <header className={styles.segmentHead}>
              <span className={styles.segmentName}>
                <span aria-hidden className={classNames(styles.swatch, styles.fill)} {...fillAttributesOf(segmentView)} />
                {translateAgentContextSegmentLabel(segmentView.segment, agentChatContextTranslate)}
              </span>
              <span className={styles.figure}>{translateText("%tokens% tokens", { tokens: tokenText(segmentView.tokenCount, segmentView.isEstimate) })}</span>
              {typeof segmentView.segment.sourceMessageIndex === "number" ? (
                <span className={styles.quiet}>{translateText("message %index%", { index: segmentView.segment.sourceMessageIndex })}</span>
              ) : null}
              {variants.map(([dimension, value]) => (
                <span key={dimension} className={styles.variant}>
                  {dimension}={value}
                </span>
              ))}
            </header>
            {segmentView.text === "" ? (
              <p className={classNames(styles.segmentEmpty, styles.quiet)}>{translateText("This segment has no text.")}</p>
            ) : (
              <pre className={styles.segmentText}>{segmentView.text}</pre>
            )}
          </article>
        );
      })}
      {hiddenCount > 0 ? (
        <button type="button" className={styles.more} onClick={() => setVisibleCount((current) => current + SEGMENT_WINDOW_SIZE)}>
          {translateText("Show more segments (%remaining% not shown)", { remaining: hiddenCount })}
        </button>
      ) : null}
    </section>
  );
};

/** What the text list shows: the segments of one bar entry, or of the whole context. */
type OpenTexts = { kind: "entry"; key: string } | { kind: "whole" };

interface CompositionViewProps {
  reads: AgentContextReads;
  arg: AgentInspectMessageArg;
  showCompactionThreshold: boolean;
}

const CompositionView = ({ reads, arg, showCompactionThreshold }: CompositionViewProps) => {
  const query = reads.useContextCompositionQuery(arg);
  const tokenText = useTokenText();
  const { locale } = useAgentsOwnerSettings();
  const [openTexts, setOpenTexts] = useState<OpenTexts | null>(null);
  const composition = useMemo(() => agentContextCompositionOf(query.data), [query.data]);
  const entries = useMemo(() => buildAgentContextCompositionEntries(composition), [composition]);
  const summary = useMemo(() => summarizeAgentContextComposition(composition), [composition]);
  const threshold = showCompactionThreshold ? (query.data?.compactionThreshold ?? null) : null;

  if (query.isLoading) {
    return (
      <div className={styles.panel} data-testid="agent-chat-context" aria-busy="true">
        <div className={styles.barLoading} />
        <span className={styles.quiet}>{translateText("Loading the context…")}</span>
      </div>
    );
  }
  if (query.isError) {
    return (
      <div className={styles.panel} data-testid="agent-chat-context">
        <span className={styles.failed}>{translateText("The context composition could not be loaded.")}</span>
      </div>
    );
  }

  const isUnavailable = composition === null || composition.isUnavailable === true || summary.segmentCount === 0;
  const entryLabelOf = (entry: AgentContextCompositionEntry): string => translateAgentContextEntryLabel(entry, agentChatContextTranslate);
  const totalTokens = Math.max(summary.totalTokens, 1);
  // the part's share of the whole context, as the admin legend writes it (`35%`, German `35 %`, `<0.1%`)
  const shareTextOf = (entry: AgentContextCompositionEntry): string => formatProportionShare(entry.tokenCount / totalTokens, locale ?? undefined);
  const entryFigureOf = (entry: AgentContextCompositionEntry): string => `${tokenText(entry.tokenCount, entry.isEstimate)} · ${shareTextOf(entry)}`;
  const openEntry = openTexts?.kind === "entry" ? entries.find((entry) => entry.key === openTexts.key) : undefined;
  const toggleEntry = (key: string) => setOpenTexts((current) => (current?.kind === "entry" && current.key === key ? null : { kind: "entry", key }));
  return (
    <div className={styles.panel} data-testid="agent-chat-context">
      {threshold !== null ? <CompactionThresholdLine threshold={threshold} /> : null}
      {isUnavailable ? (
        <span className={styles.quiet} data-testid="agent-chat-context-unavailable">
          {translateText("No composition for this message: it made no model call (no request snapshot).")}
        </span>
      ) : (
        <>
          <div className={styles.bar} role="group" aria-label={translateText("Context of this model call by segment, in tokens")}>
            {entries.map((entry) => (
              <button
                key={entry.key}
                type="button"
                className={classNames(styles.barPart, styles.fill)}
                {...fillAttributesOf(entry)}
                style={{ flexGrow: entry.tokenCount / totalTokens, flexBasis: 0 }}
                title={`${entryLabelOf(entry)}: ${entryFigureOf(entry)}`}
                aria-label={`${entryLabelOf(entry)}: ${entryFigureOf(entry)}`}
                onClick={() => toggleEntry(entry.key)}
              />
            ))}
          </div>
          <ul className={styles.legend} data-testid="agent-chat-context-legend">
            {entries.map((entry) => (
              <li key={entry.key}>
                <button
                  type="button"
                  className={classNames(styles.chip, openEntry?.key === entry.key && styles.chipOn)}
                  aria-pressed={openEntry?.key === entry.key}
                  data-context-entry={entry.key}
                  onClick={() => toggleEntry(entry.key)}
                >
                  <span aria-hidden className={classNames(styles.swatch, styles.fill)} {...fillAttributesOf(entry)} />
                  <span className={styles.chipLabel}>{entryLabelOf(entry)}</span>
                  {entry.segmentCount > 1 ? <span className={styles.figure}>×{entry.segmentCount}</span> : null}
                  <span className={styles.figure} data-context-share={shareTextOf(entry)}>
                    {entryFigureOf(entry)}
                  </span>
                </button>
              </li>
            ))}
          </ul>
          <div className={styles.summary} data-testid="agent-chat-context-summary">
            <span>
              {segmentCountText(summary.segmentCount)} (
              {rawMessageCountText(summary.messageSegmentCount)}) ·{" "}
              {translateText("%tokens% tokens", { tokens: tokenText(summary.totalTokens, summary.isEstimate) })}
            </span>
            {composition?.isReconstructed === true ? (
              <span
                className={classNames(styles.mark, styles.markWarning)}
                title={translateText("Rebuilt from the stored messages and the current prompt, skills and memory. It may differ from what was sent if those changed since.")}
              >
                {translateText("Reconstructed", undefined, "agent-context")}
              </span>
            ) : null}
            {composition?.isReconstructed === false ? (
              <span className={classNames(styles.mark, styles.markSuccess)} title={translateText("The breakdown of the request as it was sent to the model.")}>
                {translateText("As sent", undefined, "agent-context")}
              </span>
            ) : null}
            <button type="button" className={styles.link} data-testid="agent-chat-context-whole" onClick={() => setOpenTexts({ kind: "whole" })}>
              {translateText("View whole context")}
            </button>
          </div>
          {openTexts?.kind === "whole" ? (
            <SegmentTexts
              key="whole"
              title={translateText("Whole context of this model call")}
              segments={buildAgentContextSegmentViews(composition, entries)}
              onClose={() => setOpenTexts(null)}
            />
          ) : null}
          {openEntry !== undefined ? (
            <SegmentTexts
              key={openEntry.key}
              title={openEntry.segmentCount > 1 ? `${entryLabelOf(openEntry)} ×${openEntry.segmentCount}` : entryLabelOf(openEntry)}
              segments={buildAgentContextEntrySegmentViews(openEntry)}
              onClose={() => setOpenTexts(null)}
            />
          ) : null}
        </>
      )}
    </div>
  );
};

interface PayloadViewProps {
  useSentPayloadQuery: NonNullable<AgentContextReads["useSentPayloadQuery"]>;
  arg: AgentInspectMessageArg;
}

const PayloadView = ({ useSentPayloadQuery, arg }: PayloadViewProps) => {
  const query = useSentPayloadQuery(arg);
  const payloadText = useMemo(() => formatSentPayloadText(query.data?.payload), [query.data]);
  if (query.isLoading) return <span className={styles.quiet}>{translateText("Loading the sent payload…")}</span>;
  if (query.isError) return <span className={styles.failed}>{translateText("The sent payload could not be loaded.")}</span>;
  return (
    <div className={styles.panel} data-testid="agent-chat-context-payload">
      {query.data?.isStoredPayload === true ? (
        <span className={classNames(styles.mark, styles.markSuccess)}>{translateText("As sent", undefined, "agent-context")}</span>
      ) : null}
      {query.data?.isStoredPayload === false ? (
        <span className={classNames(styles.mark, styles.markWarning)}>{translateText("Reconstructed", undefined, "agent-context")}</span>
      ) : null}
      <pre className={classNames(styles.segmentText, styles.payload)}>{payloadText}</pre>
    </div>
  );
};

export interface AgentChatContextPanelProps {
  conversationId: number | string;
  /** The message whose model call is shown (an assistant message; another message has no composition). */
  messageId: number | string;
  /**
   * The context reads (`AgentContextReads`; the admin entry's `AgentInspectContextApi` fits). Default the reads of the
   * conversation client (`agentChatContextReadsOfClient`): the breakdown through `getMessageContextComposition`.
   */
  api?: AgentContextReads;
  /** The conversation client of the default reads; default the one of the chat around. */
  client?: AgentChatContextClient | null;
  /** `composition` (default) or `payload` (shown only when `api` has `useSentPayloadQuery`). */
  view?: AgentChatContextView;
  /** Shows the conversation's compaction threshold above the composition (the side pane). Default false. */
  showCompactionThreshold?: boolean;
  /** The host's debug gate; default the rule of `traceViewPolicy` (the DEBUG level allowed). */
  canSeeAgentDebugParts?: boolean;
  traceViewPolicy?: ConversationTraceViewPolicy | null;
  className?: string;
}

/**
 * What one model call of the conversation was sent, in the chat's look (`--agents-*` roles, no admin UI): the bar by
 * tokens, a legend chip per part (the wire messages grouped by role), the segment texts on a click and "View whole
 * context"; or the sent payload. A debug part: nothing is drawn without the gate. The context tab of
 * `AgentSidePaneBody` (`renderContext`) and the body of `AgentChatContextDialog`.
 */
export const AgentChatContextPanel = (props: AgentChatContextPanelProps) => {
  const { conversationId, messageId, api, client, view = "composition", showCompactionThreshold = false, className } = props;
  const reads = useAgentChatContextReads(api, client);
  const arg = useMemo(() => ({ conversationId, messageId }), [conversationId, messageId]);
  if (!resolveCanSeeAgentDebugParts(props.canSeeAgentDebugParts, props.traceViewPolicy)) return null;
  if (reads === null) {
    return <span className={classNames(styles.quiet, className)}>{translateText("The context of this model call cannot be read here.")}</span>;
  }
  return (
    <div className={className} data-context-message={String(messageId)}>
      {view === "payload" && reads.useSentPayloadQuery ? (
        <PayloadView key={String(messageId)} useSentPayloadQuery={reads.useSentPayloadQuery} arg={arg} />
      ) : (
        <CompositionView key={String(messageId)} reads={reads} arg={arg} showCompactionThreshold={showCompactionThreshold} />
      )}
    </div>
  );
};

export interface AgentChatContextDialogProps {
  conversationId: number | null;
  /** The message whose model call is shown; null closes the dialog (the `messageId` of `onOpenContext`). */
  messageId: number | null;
  onClose: () => void;
  /** The context reads; default the reads of the conversation client (see `AgentChatContextPanel`). */
  api?: AgentContextReads;
  client?: AgentChatContextClient | null;
  /** The view the dialog opens on. Default the composition. */
  defaultView?: AgentChatContextView;
  /** Shows the compaction threshold above the composition. Default true. */
  showCompactionThreshold?: boolean;
  /** The host's debug gate; default the rule of `traceViewPolicy`. Without it the dialog does not open. */
  canSeeAgentDebugParts?: boolean;
  traceViewPolicy?: ConversationTraceViewPolicy | null;
  className?: string;
}

const VIEWS: readonly AgentChatContextView[] = ["composition", "payload"];
const VIEW_LABELS: Readonly<Record<AgentChatContextView, () => string>> = {
  composition: () => translateText("Composition", undefined, "agent-model-context"),
  payload: () => translateText("Sent payload", undefined, "agent-model-context"),
};

/**
 * "What the model saw" for one model call, over the page in the chat's look: what the context ring of the composer
 * opens (`AgentContextFillRing` › `onOpenContext`) in a host without the admin UI. The composition and, when the reads
 * offer it, the sent payload. Escape, the scrim and the close button close it. A debug part like the ring: hidden
 * without the gate.
 */
export const AgentChatContextDialog = (props: AgentChatContextDialogProps) => {
  const { conversationId, messageId, onClose, api, client, defaultView = "composition", showCompactionThreshold = true, className } = props;
  const reads = useAgentChatContextReads(api, client);
  const [view, setView] = useState<AgentChatContextView>(defaultView);
  const dialogRef = useRef<HTMLDivElement | null>(null);
  const titleId = useId();
  const canSee = resolveCanSeeAgentDebugParts(props.canSeeAgentDebugParts, props.traceViewPolicy);
  const isOpen = canSee && conversationId !== null && messageId !== null;
  const onCloseRef = useRef(onClose);
  onCloseRef.current = onClose;

  useEffect(() => {
    if (!isOpen) return undefined;
    dialogRef.current?.focus();
    const ownerDocument = dialogRef.current?.ownerDocument ?? document;
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") onCloseRef.current();
    };
    ownerDocument.addEventListener("keydown", onKeyDown);
    return () => ownerDocument.removeEventListener("keydown", onKeyDown);
  }, [isOpen]);

  if (!isOpen) return null;
  const offersPayload = reads?.useSentPayloadQuery !== undefined;
  const shownView = offersPayload ? view : "composition";
  return (
    <div className={classNames(styles.dialogLayer, className)}>
      <button type="button" className={styles.dialogScrim} aria-label={translateText("Close")} tabIndex={-1} onClick={onClose} />
      <div ref={dialogRef} className={styles.dialog} role="dialog" aria-modal="true" aria-labelledby={titleId} tabIndex={-1} data-testid="agent-chat-context-dialog">
        <div className={styles.dialogHead}>
          <div>
            <h2 id={titleId} className={styles.dialogTitle}>
              {translateText("What the model saw")}
            </h2>
            <p className={styles.dialogDescription}>{translateText("The request of the model call behind message #%id%.", { id: messageId })}</p>
          </div>
          <button type="button" className={styles.close} onClick={onClose} aria-label={translateText("Close")}>
            <Icon name="close" pixelSize={16} />
          </button>
        </div>
        {offersPayload ? (
          <div className={styles.views} role="tablist" aria-label={translateText("What of the request is shown")}>
            {VIEWS.map((offeredView) => (
              <button
                key={offeredView}
                type="button"
                role="tab"
                aria-selected={offeredView === shownView}
                className={classNames(styles.view, offeredView === shownView && styles.viewOn)}
                onClick={() => setView(offeredView)}
              >
                {VIEW_LABELS[offeredView]()}
              </button>
            ))}
          </div>
        ) : null}
        <div className={styles.dialogBody}>
          <AgentChatContextPanel
            conversationId={conversationId}
            messageId={messageId}
            api={api}
            client={client}
            view={shownView}
            showCompactionThreshold={showCompactionThreshold && shownView === "composition"}
            canSeeAgentDebugParts={canSee}
          />
        </div>
      </div>
    </div>
  );
};
