import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Combobox } from "@mgamadeus/ddd-admin-ui/list";
import { useCopyToClipboard } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Button, SegmentedControl, Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@mgamadeus/ddd-admin-ui/primitives";
import { ClipboardCheck, Code, Copy } from "lucide-react";
import { useMemo } from "react";
import { describeTraceEffort } from "../../chat/trace/trace-format";
import { formatSentPayloadText, readSentPayloadValue, type SentPayloadComparableMessage, SentPayloadPanel } from "../context/SentPayloadPanel";
import { useAgentInspectScope } from "./inspect-scope";
import { RequestCompositionRows } from "./RequestCompositionRows";
import type { AgentInspectModelCallReference } from "./turn-paging";

/**
 * The outline of a request body in one short JSON line: the model, the reasoning effort and how many tools and input
 * items it sent (`{ "model": "gpt-6-luna", "reasoning": { "effort": "medium" }, "tools": [ … 22 ], "input": [ … 31 ] }`);
 * null for a body that is no JSON object. Pure.
 */
export const describeRequestOutline = (payload: unknown): string | null => {
  const value = readSentPayloadValue(payload);
  if (value === null || typeof value !== "object" || Array.isArray(value)) return null;
  const envelope = value as Record<string, unknown>;
  // A rebuilt request comes as `{ reconstructed, body }`.
  const body = envelope.body !== null && typeof envelope.body === "object" && !Array.isArray(envelope.body) ? (envelope.body as Record<string, unknown>) : envelope;
  const parts: string[] = [];
  if (typeof body.model === "string") parts.push(`"model": ${JSON.stringify(body.model)}`);
  const reasoning = body.reasoning;
  if (reasoning !== null && typeof reasoning === "object" && typeof (reasoning as Record<string, unknown>).effort === "string") {
    parts.push(`"reasoning": { "effort": ${JSON.stringify((reasoning as Record<string, unknown>).effort)} }`);
  } else if (typeof body.reasoning_effort === "string") {
    parts.push(`"reasoning_effort": ${JSON.stringify(body.reasoning_effort)}`);
  }
  for (const key of ["tools", "input", "messages"]) {
    const list = body[key];
    if (Array.isArray(list)) parts.push(`"${key}": [ … ${list.length} ]`);
  }
  return parts.length > 0 ? `{ ${parts.join(", ")} }` : null;
};

/** The tabs of the drawer: the composition of the request, its raw JSON, its difference to the call before. */
export type ModelContextView = "composition" | "payload" | "diff";

export interface ModelContextDialogProps {
  /** The message whose model call is shown; null closes the drawer. */
  messageId: number | null;
  view: ModelContextView;
  /** The model calls of the loaded turns: the picker's choices and what a payload is compared with. */
  modelCalls: readonly AgentInspectModelCallReference[];
  onMessageIdChange: (messageId: number | null) => void;
  onViewChange: (view: ModelContextView) => void;
  /** The model and the reasoning effort of the call in words, for the line under the title; null when unknown. */
  describeCall?: (modelCall: AgentInspectModelCallReference) => { modelLabel: string | null; effort: string | null } | null;
}

/**
 * The request one model call sent, in a drawer at the right: its composition (the segments with their tokens, each
 * opening to its text), at the debug level its raw JSON and its difference to the call before. The line under the
 * title says whether the request is the snapshot stored when the call was made or rebuilt, and which model and effort
 * it ran with. A picker steps to the other model calls of the loaded turns; the footer copies the JSON and saves the
 * turn as an evaluation case.
 */
export const ModelContextDialog = ({ messageId, view, modelCalls, onMessageIdChange, onViewChange, describeCall }: ModelContextDialogProps) => {
  const { t } = useTranslate();
  const { api, conversationId, isDebug, renderMarkdown, openEvalCase } = useAgentInspectScope();
  const { copy, copied } = useCopyToClipboard();
  const labelOf = (modelCall: AgentInspectModelCallReference): string =>
    t("Turn %turn%, call %call%", { replacements: { turn: modelCall.turnNumber, call: modelCall.callNumber } });
  const options = useMemo(
    () =>
      modelCalls.map((modelCall) => ({
        value: String(modelCall.messageId),
        label: labelOf(modelCall),
        description: modelCall.modelName ?? undefined,
        translate: false,
      })),
    // The labels follow the UI language through `t`.
    // biome-ignore lint/correctness/useExhaustiveDependencies: `labelOf` only wraps `t`
    [modelCalls, t],
  );
  const position = modelCalls.findIndex((modelCall) => modelCall.messageId === messageId);
  const shownCall = position >= 0 ? modelCalls[position] : null;
  const previousCall = position > 0 ? modelCalls[position - 1] : null;
  const comparableMessages: SentPayloadComparableMessage[] = modelCalls
    .filter((modelCall) => modelCall.messageId !== messageId)
    .map((modelCall) => ({ messageId: modelCall.messageId, label: labelOf(modelCall) }));
  const shownView: ModelContextView = !isDebug ? "composition" : view === "diff" && previousCall === null ? "payload" : view;

  // The payload is read once here for the line under the title and "Copy JSON"; the panels read it from the same cache.
  const payloadQuery = api.context.useSentPayloadQuery({ conversationId, messageId: messageId ?? 0 }, { skip: messageId === null || !isDebug });
  const payload = payloadQuery.data?.payload;
  const hasPayload = payload !== undefined && payload !== null;
  const isStoredPayload = payloadQuery.data?.isStoredPayload === true;
  const outline = useMemo(() => (hasPayload ? describeRequestOutline(payload) : null), [hasPayload, payload]);
  const callWords = shownCall !== null ? (describeCall?.(shownCall) ?? null) : null;
  const descriptionParts = [
    isDebug && hasPayload ? (isStoredPayload ? t("Stored snapshot (complete)") : t("Rebuilt, not the stored snapshot")) : null,
    callWords?.modelLabel ?? shownCall?.modelName ?? null,
    callWords?.effort ? t("Effort %effort%", { replacements: { effort: describeTraceEffort(callWords.effort) ?? callWords.effort } }) : null,
  ].filter((part): part is string => part !== null && part !== "");

  const viewOptions = [
    { value: "composition" as const, label: t("Composition", { context: "agent-request-view" }), translate: false },
    { value: "payload" as const, label: t("Raw JSON", { context: "agent-request-view" }), translate: false },
    ...(previousCall !== null
      ? [{ value: "diff" as const, label: t("Difference to call %call%", { context: "agent-request-view", replacements: { call: previousCall.callNumber } }), translate: false }]
      : []),
  ];

  return (
    <Sheet open={messageId !== null} onOpenChange={(open) => !open && onMessageIdChange(null)}>
      <SheetContent side="right" className="flex w-full flex-col gap-0 p-0 sm:max-w-[640px]" data-testid="agent-model-context-drawer">
        <SheetHeader className="flex-row items-start gap-3 border-b border-border px-6 py-4 pr-12">
          <Code className="mt-1 size-4 shrink-0 text-muted-foreground" aria-hidden />
          <div className="flex min-w-0 flex-col gap-0.5">
            <SheetTitle className="text-base">
              {shownCall !== null
                ? t("Sent request · %call%", { replacements: { call: labelOf(shownCall) } })
                : t("Sent request of message #%id%", { replacements: { id: messageId ?? 0 } })}
            </SheetTitle>
            <SheetDescription className="text-[12.5px]">{descriptionParts.join(" · ") || t("What the model was sent at this call.")}</SheetDescription>
          </div>
        </SheetHeader>
        <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-4">
          <div className="flex flex-wrap items-center gap-2" data-testid="agent-model-context-toolbar">
            {isDebug ? (
              <SegmentedControl aria-label={t("What of the request is shown")} height={32} value={shownView} onValueChange={onViewChange} options={viewOptions} />
            ) : null}
            {options.length > 1 ? (
              <Combobox
                aria-label={t("Model call", { context: "agent-step-kind" })}
                size="sm"
                className="ml-auto w-48"
                options={options}
                value={messageId !== null ? String(messageId) : ""}
                onChange={(value) => value !== "" && onMessageIdChange(Number(value))}
                translate={false}
              />
            ) : null}
          </div>
          {messageId === null ? null : shownView === "composition" ? (
            <>
              <RequestCompositionRows key={messageId} api={api.context} conversationId={conversationId} messageId={messageId} renderMarkdown={renderMarkdown} />
              {outline !== null ? (
                <pre className="rounded-lg bg-muted px-3 py-2 font-mono text-xs break-words whitespace-pre-wrap text-foreground" data-testid="agent-request-outline">
                  {outline}
                </pre>
              ) : null}
            </>
          ) : (
            <SentPayloadPanel
              key={`${messageId}:${shownView}`}
              api={api.context}
              conversationId={conversationId}
              messageId={messageId}
              comparableMessages={comparableMessages}
              defaultMode={shownView === "diff" ? "diff" : "raw"}
              defaultComparedMessageId={previousCall?.messageId}
              isEmbedded
            />
          )}
          {isDebug ? (
            <StatusCallout
              size="compact"
              tone="info"
              title={t("Only admins with the debug right see the request. Without a stored snapshot it is rebuilt and marked as such.")}
            />
          ) : null}
        </div>
        {isDebug ? (
          <SheetFooter className="flex-row justify-end gap-2 border-t border-border px-6 py-3">
            <Button type="button" variant="outline" size="sm" disabled={!hasPayload} onClick={() => copy(formatSentPayloadText(payload))} data-testid="agent-model-context-copy">
              <Copy />
              {copied ? t("Copied", { context: "agent-request-view" }) : t("Copy JSON", { context: "agent-request-view" })}
            </Button>
            {openEvalCase && messageId !== null ? (
              <Button type="button" variant="outline" size="sm" onClick={() => openEvalCase(messageId)} data-testid="agent-model-context-eval-case">
                <ClipboardCheck />
                {t("Save as evaluation case")}
              </Button>
            ) : null}
          </SheetFooter>
        ) : null}
      </SheetContent>
    </Sheet>
  );
};

