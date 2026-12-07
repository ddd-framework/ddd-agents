import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { MarkdownPreview } from "@mgamadeus/ddd-admin-ui/markdown";
import { Badge } from "@mgamadeus/ddd-admin-ui/primitives";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { type ReactNode, useMemo, useState } from "react";
import type { DetailModalView } from "../blocks/DetailModal";
import { parseJsonContainer } from "../blocks/json-tree";
import { JsonTree } from "../blocks/JsonTree";
import { TokenFigure } from "../blocks/TokenFigure";
import type { AgentContextSegmentView } from "../../context-composition/context-composition-grouping";
import { translateAgentContextSegmentLabel } from "../../context-composition/context-segment-label-texts";
import { agentContextSegmentVariantsOf } from "../../context-composition/context-segment-labels";

/** How many segments the list draws before "Show more" (a whole context can hold hundreds of messages). */
export const CONTEXT_SEGMENT_LIST_WINDOW_SIZE = 25;

export interface ContextSegmentListProps {
  segments: readonly AgentContextSegmentView[];
  /** `formatted`: markdown, or a tree for a text that is a JSON object or array. `raw`: the text as it is. */
  view: DetailModalView;
  /** Draws a markdown text; default the admin UI's markdown preview in its mode for texts of unknown origin. */
  renderMarkdown?: (source: string) => ReactNode;
  className?: string;
}

interface ContextSegmentBodyProps {
  text: string;
  view: DetailModalView;
  renderMarkdown?: (source: string) => ReactNode;
}

const ContextSegmentBody = ({ text, view, renderMarkdown }: ContextSegmentBodyProps) => {
  const { t } = useTranslate();
  const json = useMemo(() => (view === "formatted" ? parseJsonContainer(text) : undefined), [text, view]);
  if (text === "") return <p className="text-sm text-muted-foreground">{t("This segment has no text.")}</p>;
  if (view === "raw") {
    return (
      <pre data-slot="context-segment-raw" className="font-mono text-xs leading-relaxed break-words whitespace-pre-wrap">
        {text}
      </pre>
    );
  }
  if (json !== undefined) return <JsonTree value={json} defaultExpandDepth={3} />;
  return (
    <div data-slot="context-segment-markdown" className="min-w-0 text-sm">
      {renderMarkdown ? renderMarkdown(text) : <MarkdownPreview source={text} untrusted />}
    </div>
  );
};

/**
 * Segments of a model call's context one below the other, each under its colour mark, label and token count (and the
 * variants a loaded-skills segment was selected by). The text is prose (markdown) or JSON (a tree); `raw` shows it
 * unchanged. Texts come from prompts, tools and users: markdown is drawn by the renderer for texts of unknown origin,
 * JSON as text nodes.
 */
export const ContextSegmentList = ({ segments, view, renderMarkdown, className }: ContextSegmentListProps) => {
  const { t } = useTranslate();
  const [visibleCount, setVisibleCount] = useState(CONTEXT_SEGMENT_LIST_WINDOW_SIZE);
  const shownSegments = segments.slice(0, visibleCount);
  const hiddenCount = segments.length - shownSegments.length;
  return (
    <div data-slot="context-segment-list" className={cn("space-y-4", className)}>
      {shownSegments.map((segmentView) => {
        const variants = Object.entries(agentContextSegmentVariantsOf(segmentView.segment));
        return (
          <section key={segmentView.key} data-segment-type={segmentView.segment.type} className="min-w-0 rounded-xl border bg-card">
            <header className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-border px-3 py-2">
              <span className="inline-flex min-w-0 items-center gap-2 text-sm font-medium">
                <span aria-hidden className={cn("size-2.5 shrink-0 rounded-[3px]", segmentView.colorClassName)} />
                <span className="min-w-0 break-words">{translateAgentContextSegmentLabel(segmentView.segment, t)}</span>
              </span>
              <TokenFigure value={segmentView.tokenCount} isEstimate={segmentView.isEstimate} suffix={t("tokens")} className="text-xs" />
              {typeof segmentView.segment.sourceMessageIndex === "number" && (
                <span className="text-xs text-muted-foreground">
                  {t("message %index%", { replacements: { index: segmentView.segment.sourceMessageIndex } })}
                </span>
              )}
              {variants.map(([dimension, value]) => (
                <Badge key={dimension} variant="outline" className="font-mono text-[11px]">
                  {dimension}={value}
                </Badge>
              ))}
            </header>
            <div className="min-w-0 px-3 py-3">
              <ContextSegmentBody text={segmentView.text} view={view} renderMarkdown={renderMarkdown} />
            </div>
          </section>
        );
      })}
      {hiddenCount > 0 && (
        <div className="text-center">
          <Button type="button" variant="outline" size="sm" data-slot="context-segment-list-more" onClick={() => setVisibleCount((current) => current + CONTEXT_SEGMENT_LIST_WINDOW_SIZE)}>
            {t("Show more segments (%remaining% not shown)", { replacements: { remaining: hiddenCount } })}
          </Button>
        </div>
      )}
    </div>
  );
};
