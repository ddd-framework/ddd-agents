import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, SegmentedControl, type SegmentedControlOption } from "@mgamadeus/ddd-admin-ui/primitives";
import { useState } from "react";
import type { AgentInspectContextApi } from "./agent-inspect-context-api";
import { ContextCompositionPanel } from "./ContextCompositionPanel";
import { SentPayloadPanel } from "./SentPayloadPanel";

/** What of a model call's request is shown: the context composition or the payload that was sent. */
export type AgentContextView = "composition" | "payload";

export interface AgentContextPanelsProps {
  /** The context reads of the host's chat routes (`createAgentInspectContextApi`, or the host's own bound api). */
  api: AgentInspectContextApi;
  conversationId: number | string;
  /** The message whose model call is shown. */
  messageId: number | string;
  view: AgentContextView;
  /** Shows the conversation's compaction threshold above the composition (the side pane). Default false. */
  showCompactionThreshold?: boolean;
}

/**
 * What one model call of a conversation was sent: the context composition (compaction threshold, the stacked bar by
 * tokens, the segment chips, "View whole context") or the sent payload. The context tab of `AgentSidePaneBody`
 * (`renderContext`) and the body of `AgentContextDialog`.
 */
export const AgentContextPanels = ({ api, conversationId, messageId, view, showCompactionThreshold = false }: AgentContextPanelsProps) =>
  view === "payload" ? (
    <SentPayloadPanel key={String(messageId)} api={api} conversationId={conversationId} messageId={messageId} />
  ) : (
    <ContextCompositionPanel
      key={String(messageId)}
      api={api}
      conversationId={conversationId}
      messageId={messageId}
      showCompactionThreshold={showCompactionThreshold}
    />
  );

const VIEW_OPTIONS: readonly SegmentedControlOption<AgentContextView>[] = [
  { value: "composition", label: m("Composition", { context: "agent-model-context" }), context: "agent-model-context" },
  { value: "payload", label: m("Sent payload", { context: "agent-model-context" }), context: "agent-model-context" },
];

export interface AgentContextDialogProps {
  api: AgentInspectContextApi;
  conversationId: number | null;
  /** The message whose model call is shown; null closes the dialog. */
  messageId: number | null;
  onClose: () => void;
  /** The view the dialog opens on. Default the composition. */
  defaultView?: AgentContextView;
  /** Shows the compaction threshold above the composition. Default true. */
  showCompactionThreshold?: boolean;
}

/**
 * "What the model saw" for one model call of the chat (the context ring of the composer, the "Context of this call" of
 * a model call's detail): the context composition and, on its second tab, the payload that was sent. A debug view: the
 * host opens it only for a reader who may see the agent's debug parts (`canSeeAgentDebugPartsOfPolicy`).
 */
export const AgentContextDialog = (props: AgentContextDialogProps) => {
  const { api, conversationId, messageId, onClose, defaultView = "composition", showCompactionThreshold = true } = props;
  const { t } = useTranslate();
  const [view, setView] = useState<AgentContextView>(defaultView);
  const isOpen = conversationId !== null && messageId !== null;
  return (
    <Dialog open={isOpen} onOpenChange={(open) => (open ? undefined : onClose())}>
      <DialogContent className="flex max-h-[85vh] flex-col gap-4 sm:max-w-4xl" data-testid="agent-context-dialog">
        <DialogHeader>
          <DialogTitle>{t("What the model saw")}</DialogTitle>
          <DialogDescription>{t("The request of the model call behind message #%id%.", { replacements: { id: messageId ?? 0 } })}</DialogDescription>
        </DialogHeader>
        <SegmentedControl<AgentContextView>
          aria-label={t("What of the request is shown")}
          value={view}
          onValueChange={setView}
          options={VIEW_OPTIONS}
          className="self-start"
        />
        <div className="min-h-0 min-w-0 flex-1 overflow-y-auto">
          {isOpen ? (
            <AgentContextPanels
              api={api}
              conversationId={conversationId}
              messageId={messageId}
              view={view}
              showCompactionThreshold={showCompactionThreshold && view === "composition"}
            />
          ) : null}
        </div>
      </DialogContent>
    </Dialog>
  );
};
