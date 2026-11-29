import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import type { CodeHighlighterLoader } from "@mgamadeus/ddd-admin-ui/files";
import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, SegmentedControl, type SegmentedControlOption, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { Download } from "lucide-react";
import { useEffect, useState } from "react";
import { CodeBlock } from "../blocks/CodeBlock";
import type { AgentQualityApi } from "./agent-quality-api";
import { evalCaseFileNameOf } from "./agent-quality-format";
import type { AgentQualityEvalCaseDraft } from "./agent-quality-types";

export interface SaveAsEvalCaseDialogProps {
  /** `createAgentQualityApi(…)` of the host (the dialog uses its `useDraftEvalCaseMutation`). */
  api: Pick<AgentQualityApi, "useDraftEvalCaseMutation">;
  /** The conversation the case is made from. */
  conversationId: number;
  /**
   * A message of the turn (the owner's message or any row after it). The route needs this or `messageIndex`: without
   * both it refuses the draft and the dialog shows its message.
   */
  messageId?: number;
  /** Without `messageId`: the position of a message of the turn in the conversation. */
  messageIndex?: number;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Colours the JSON with the host's highlighter; without it the JSON stays plain. */
  loadCodeHighlighter?: CodeHighlighterLoader;
}

type DraftView = "case" | "fixture";

const VIEW_OPTIONS: readonly SegmentedControlOption<DraftView>[] = [
  { value: "case", label: m("Case", { context: "agent-eval-draft" }), context: "agent-eval-draft" },
  { value: "fixture", label: m("Fixture file", { context: "agent-eval-draft" }), context: "agent-eval-draft" },
];

/** Hands a text to the browser as a file to save. */
const downloadTextFile = (fileName: string, text: string) => {
  const url = URL.createObjectURL(new Blob([text], { type: "application/json" }));
  const anchor = document.createElement("a");
  anchor.href = url;
  anchor.download = fileName;
  document.body.append(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(url);
};

/**
 * Drafts an evaluation case from one stored turn and shows it for a person to keep: the prompt, the skills the agent
 * loaded and the tools it called in the turn, and the case as JSON (alone, or as a fixture file with this one case)
 * with copy and "Download". The draft is asked for when the dialog opens; nothing is written on the server, and what
 * the agent did is not necessarily what it should have done, so the JSON is reviewed before it goes into a fixture
 * folder.
 */
export const SaveAsEvalCaseDialog = ({ api, conversationId, messageId, messageIndex, open, onOpenChange, loadCodeHighlighter }: SaveAsEvalCaseDialogProps) => {
  const { t } = useTranslate();
  const [draftEvalCase] = api.useDraftEvalCaseMutation();
  const [draft, setDraft] = useState<AgentQualityEvalCaseDraft | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [view, setView] = useState<DraftView>("case");

  useEffect(() => {
    if (!open) return;
    let isCurrent = true;
    setDraft(null);
    setError(null);
    const call = draftEvalCase({ conversationId, messageId, messageIndex });
    call
      .unwrap()
      .then((response) => {
        if (!isCurrent) return;
        if (response.evalCase) setDraft(response.evalCase);
        else setError(t("No case could be made from this turn."));
      })
      .catch((caught: unknown) => {
        if (isCurrent) setError(normalizeDddError(caught, t("The case could not be drafted.")).message);
      });
    return () => {
      isCurrent = false;
    };
    // biome-ignore lint/correctness/useExhaustiveDependencies: one draft per opening and turn; the trigger and `t` change identity between renders
  }, [open, conversationId, messageId, messageIndex]);

  const json = draft === null ? "" : view === "fixture" ? (draft.fixtureJson ?? "") : (draft.caseJson ?? "");
  const skillNames = draft?.skillNames ?? [];
  const toolNames = draft?.toolNames ?? [];
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent data-slot="save-as-eval-case-dialog" className="flex max-h-[90vh] flex-col sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>{t("Save as eval case")}</DialogTitle>
          <DialogDescription>
            {t("A draft made from this turn: its prompt, and what the agent did as the expectation. Nothing was saved. Review it and keep the JSON in the fixture folder of the application.")}
          </DialogDescription>
        </DialogHeader>
        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto">
          {error !== null ? (
            <StatusCallout size="compact" tone="destructive" title={error} />
          ) : draft === null ? (
            <div className="space-y-2">
              <Skeleton className="h-5 w-64" />
              <Skeleton className="h-48 w-full" />
            </div>
          ) : (
            <>
              <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
                <dt className="text-muted-foreground">{t("Case id")}</dt>
                <dd className="font-mono text-xs break-all">{draft.caseId ?? "–"}</dd>
                <dt className="text-muted-foreground">{t("Prompt", { context: "agent-eval-draft" })}</dt>
                <dd className="line-clamp-4 whitespace-pre-line">{draft.prompt ?? ""}</dd>
                {typeof draft.purposeName === "string" && draft.purposeName !== "" && (
                  <>
                    <dt className="text-muted-foreground">{t("Purpose", { context: "agent-eval-draft" })}</dt>
                    <dd className="font-mono text-xs">{draft.purposeName}</dd>
                  </>
                )}
                <dt className="text-muted-foreground">{t("Skills loaded")}</dt>
                <dd className="flex flex-wrap gap-1">
                  {skillNames.length === 0 ? (
                    <span className="text-muted-foreground">{t("none", { context: "agent-eval-draft" })}</span>
                  ) : (
                    skillNames.map((name) => (
                      <Badge key={name} variant="outline" className="font-mono text-[11px]">
                        {name}
                      </Badge>
                    ))
                  )}
                </dd>
                <dt className="text-muted-foreground">{t("Tools called")}</dt>
                <dd className="flex flex-wrap gap-1">
                  {toolNames.length === 0 ? (
                    <span className="text-muted-foreground">{t("none", { context: "agent-eval-draft" })}</span>
                  ) : (
                    toolNames.map((name) => (
                      <Badge key={name} variant="outline" className="font-mono text-[11px]">
                        {name}
                      </Badge>
                    ))
                  )}
                </dd>
              </dl>
              <CodeBlock
                code={json}
                language="json"
                loadCodeHighlighter={loadCodeHighlighter}
                defaultWrap={false}
                aria-label={view === "fixture" ? t("The fixture file as JSON") : t("The case as JSON")}
                caption={<SegmentedControl<DraftView> aria-label={t("What the JSON holds")} value={view} onValueChange={setView} options={VIEW_OPTIONS} />}
              />
            </>
          )}
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            {t("Close", { context: "agent-eval-draft" })}
          </Button>
          <Button type="button" data-slot="save-as-eval-case-download" disabled={draft === null || json === ""} onClick={() => downloadTextFile(evalCaseFileNameOf(draft?.caseId, view), json)}>
            <Download aria-hidden />
            {t("Download as file")}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
};
