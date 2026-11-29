import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { useCopyToClipboard } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { SegmentedControl, type SegmentedControlOption } from "@mgamadeus/ddd-admin-ui/primitives";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@mgamadeus/ddd-admin-ui/primitives";
import { Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Copy } from "lucide-react";
import { useMemo, useState } from "react";
import { formatJsonText, parseJsonContainer } from "../blocks/json-tree";
import { JsonTree } from "../blocks/JsonTree";
import { diffLines } from "../blocks/line-diff";
import { LineDiffView } from "../blocks/LineDiffView";
import type { AgentInspectContextApi } from "./agent-inspect-context-api";

/** Another model call the payload can be compared with. */
export interface SentPayloadComparableMessage {
  messageId: number | string;
  /** How the picker names it ("Turn 4, call 2"), already translated. */
  label: string;
}

export type SentPayloadPanelMode = "tree" | "raw" | "diff";

export interface SentPayloadPanelProps {
  /** `createAgentInspectContextApi(…)` of the host. */
  api: AgentInspectContextApi;
  conversationId: number | string;
  messageId: number | string;
  /** The other model calls of the conversation; with at least one the panel offers the diff mode. */
  comparableMessages?: readonly SentPayloadComparableMessage[];
  /** The mode shown first (default `tree`). */
  defaultMode?: SentPayloadPanelMode;
  /** The message compared with at first, one of `comparableMessages`. */
  defaultComparedMessageId?: number | string;
  /**
   * For a host that draws the mode switch, the origin and the copy action itself (the request drawer of the
   * conversation detail): the panel shows only the content of `defaultMode` and, in the diff, the call it compares with.
   */
  isEmbedded?: boolean;
  className?: string;
}

/** The payload as a value: an object as it is, a JSON text parsed, anything else unchanged. */
export const readSentPayloadValue = (payload: unknown): unknown => {
  if (typeof payload !== "string") return payload ?? null;
  return parseJsonContainer(payload) ?? payload;
};

/** The payload as indented JSON text (a text that is not JSON stays as it is): what Raw shows, Copy writes and the diff compares. */
export const formatSentPayloadText = (payload: unknown): string => {
  const value = readSentPayloadValue(payload);
  return typeof value === "string" ? value : formatJsonText(value);
};

/**
 * The request body of one model call: as a tree, as raw JSON, or as a line diff against another model call of the
 * conversation. A badge says whether this is the payload stored when the call was made or one rebuilt from the stored
 * rows and the current state. The diff compares the two indented JSON texts line by line: `−` marks a line only this
 * call sent, `+` a line only the other call sent.
 */
export const SentPayloadPanel = ({
  api,
  conversationId,
  messageId,
  comparableMessages = [],
  defaultMode = "tree",
  defaultComparedMessageId,
  isEmbedded = false,
  className,
}: SentPayloadPanelProps) => {
  const { t } = useTranslate();
  const { copy, copied } = useCopyToClipboard();
  const canCompare = comparableMessages.length > 0;
  const [mode, setMode] = useState<SentPayloadPanelMode>(defaultMode === "diff" && !canCompare ? "tree" : defaultMode);
  const [comparedMessageId, setComparedMessageId] = useState<string>(defaultComparedMessageId === undefined ? "" : String(defaultComparedMessageId));
  const query = api.useSentPayloadQuery({ conversationId, messageId });
  const comparedMessage = comparableMessages.find((message) => String(message.messageId) === comparedMessageId);
  const comparedQuery = api.useSentPayloadQuery(
    { conversationId, messageId: comparedMessage?.messageId ?? messageId },
    { skip: mode !== "diff" || comparedMessage === undefined },
  );

  const payloadValue = useMemo(() => readSentPayloadValue(query.data?.payload), [query.data]);
  const payloadText = useMemo(() => formatSentPayloadText(query.data?.payload), [query.data]);
  const comparedText = useMemo(() => (comparedQuery.data ? formatSentPayloadText(comparedQuery.data.payload) : null), [comparedQuery.data]);
  const diff = useMemo(
    () => (mode === "diff" && comparedMessage !== undefined && comparedText !== null ? diffLines(payloadText, comparedText) : null),
    [mode, comparedMessage, comparedText, payloadText],
  );

  const modeOptions: SegmentedControlOption<SentPayloadPanelMode>[] = [
    { value: "tree", label: m("Tree", { context: "payload-view" }), context: "payload-view" },
    { value: "raw", label: m("Raw", { context: "payload-view" }), context: "payload-view" },
    ...(canCompare ? [{ value: "diff" as const, label: m("Diff", { context: "payload-view" }), context: "payload-view" }] : []),
  ];

  if (query.isLoading) {
    return (
      <div data-slot="sent-payload" className={cn("space-y-2", className)}>
        <Skeleton className="h-8 w-64" />
        <Skeleton className="h-40 w-full rounded-lg" />
      </div>
    );
  }
  if (query.isError) {
    return (
      <StatusCallout
        size="compact"
        tone="destructive"
        className={className}
        title={t("The sent payload could not be loaded.")}
        description={normalizeDddError(query.error, "").message}
      />
    );
  }
  if (query.data?.payload === undefined || query.data.payload === null) {
    return (
      <p data-slot="sent-payload-unavailable" className={cn("text-sm text-muted-foreground", className)}>
        {t("No payload for this message: it made no model call.")}
      </p>
    );
  }

  const isStoredPayload = query.data.isStoredPayload === true;
  return (
    <div data-slot="sent-payload" className={cn("min-w-0 space-y-3", className)}>
      <div className={cn("flex flex-wrap items-center gap-2", isEmbedded && mode !== "diff" && "hidden")}>
        {!isEmbedded && <SegmentedControl<SentPayloadPanelMode> aria-label={m("Payload view")} value={mode} onValueChange={setMode} options={modeOptions} />}
        {!isEmbedded && (
          <Badge
            variant={isStoredPayload ? "success" : "warning"}
            data-slot="sent-payload-origin"
            title={
              isStoredPayload
                ? t("The request body stored when the model call was made.")
                : t("Rebuilt from the stored messages and the current prompt, skills and memory. It may differ from what was sent.")
            }
          >
            {isStoredPayload ? t("Stored payload") : t("Rebuilt payload")}
          </Badge>
        )}
        {mode === "diff" && (
          <Select value={comparedMessageId} onValueChange={setComparedMessageId}>
            <SelectTrigger size="sm" aria-label={t("Compare with another model call")} className="min-w-56">
              <SelectValue placeholder={t("Compare with another model call")} />
            </SelectTrigger>
            <SelectContent>
              {comparableMessages.map((message) => (
                <SelectItem key={String(message.messageId)} value={String(message.messageId)}>
                  {message.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        )}
        {!isEmbedded && (
          <Button type="button" variant="outline" size="sm" className="ml-auto" data-slot="sent-payload-copy" onClick={() => void copy(payloadText)}>
            {copied ? <Check aria-hidden className="text-success" /> : <Copy aria-hidden />}
            {copied ? t("Copied") : t("Copy JSON")}
          </Button>
        )}
      </div>

      {mode === "tree" &&
        (typeof payloadValue === "string" ? (
          <pre className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/40 p-3 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap">{payloadValue}</pre>
        ) : (
          <div className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/40 p-3">
            <JsonTree value={payloadValue} defaultExpandDepth={1} aria-label={t("Sent payload")} />
          </div>
        ))}
      {mode === "raw" && (
        <pre data-slot="sent-payload-raw" className="max-h-[32rem] overflow-auto rounded-lg border bg-muted/40 p-3 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap">
          {payloadText}
        </pre>
      )}
      {mode === "diff" && (
        <div data-slot="sent-payload-diff" className="space-y-2">
          {comparedMessage === undefined ? (
            <p className="text-sm text-muted-foreground">{t("Choose the model call to compare this payload with.")}</p>
          ) : comparedQuery.isError ? (
            <StatusCallout size="compact" tone="destructive" title={t("The payload to compare with could not be loaded.")} description={normalizeDddError(comparedQuery.error, "").message} />
          ) : diff === null ? (
            <Skeleton className="h-40 w-full rounded-lg" />
          ) : (
            <>
              <p className="text-xs text-muted-foreground">
                <span className="font-medium text-destructive tabular-nums">−{diff.removedCount}</span>{" "}
                <span className="font-medium text-success tabular-nums">+{diff.addedCount}</span>
                {" · "}
                {t("− only in this call, + only in %label%", { replacements: { label: comparedMessage.label } })}
                {comparedQuery.data?.isStoredPayload === false && ` · ${t("the other payload is rebuilt")}`}
                {diff.isApproximate && ` · ${t("the changed part is too large to align line by line")}`}
              </p>
              {diff.addedCount === 0 && diff.removedCount === 0 ? (
                <p className="text-sm text-muted-foreground">{t("Both payloads are identical.")}</p>
              ) : (
                <LineDiffView diff={diff} aria-label={t("Line diff of the two payloads")} className="max-h-[32rem] overflow-auto" />
              )}
            </>
          )}
        </div>
      )}
    </div>
  );
};
