import { useConfirmDialog } from "@mgamadeus/ddd-admin-ui/form";
import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { CircleStop } from "lucide-react";
import { formatUsdAmount } from "../control-panel/control-panel-statistics";
import { effectiveEvalRunStatusOf, evalRunProgressFiguresOf } from "./agent-evals-format";
import type { AgentEvalRun } from "./agent-evals-types";

export interface EvalStopDialogProps {
  /** The run as last read (its progress names what ends and what still finishes). */
  run: AgentEvalRun;
  /** Sends the stop (`useStopEvalRunMutation`); called after the person confirmed. */
  onStop: () => Promise<unknown> | void;
  /** True while the stop is sent: the button waits. */
  isStopping?: boolean;
  /** How many of the running case runs write (they finish and restore their state); null = unknown. */
  writingRunningCaseRuns?: number | null;
  /** `sm` in a phone header or a callout; default `default`. */
  size?: "sm" | "default";
  className?: string;
}

/**
 * The stop of an eval run, with its question first: "Stop run #N?" with the cost measured so far against the cap, the
 * finished case runs (kept), the running ones that end at once and count as not run, the writing ones that finish and
 * restore their state (which can still raise the total) and the waiting ones that no longer start; "Keep running" /
 * "Stop run". For a run still being prepared it cancels the start ("nothing ran, nothing was charged"). Nothing is
 * sent before the person confirms.
 */
export const EvalStopDialog = ({ run, onStop, isStopping = false, writingRunningCaseRuns = null, size = "default", className }: EvalStopDialogProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const { confirm, dialog } = useConfirmDialog();
  const status = effectiveEvalRunStatusOf(run);
  const isPreparing = status === "PREPARING";
  const evalRunId = String(run.id ?? "");
  const figures = evalRunProgressFiguresOf(run);
  const writing = writingRunningCaseRuns !== null ? Math.min(writingRunningCaseRuns, figures.running) : null;
  const endingAtOnce = writing !== null ? figures.running - writing : null;

  const ask = async () => {
    const confirmed = isPreparing
      ? await confirm({
          title: t("Cancel the start of run #%id%?", { replacements: { id: evalRunId } }),
          description: t("Nothing has run and nothing was charged yet. The run ends as cancelled."),
          confirmLabel: t("Cancel start", { context: "agent-eval-run" }),
          cancelLabel: t("Keep it", { context: "agent-eval-run" }),
          confirmVariant: "destructive",
        })
      : await confirm({
          title: t("Stop run #%id%?", { replacements: { id: evalRunId } }),
          description: (
            <div data-slot="eval-stop-dialog-facts" className="space-y-2 text-sm">
              <p>
                <span className="font-semibold tabular-nums">{formatUsdAmount(figures.costAgainstCapInUSD, locale)}</span>{" "}
                {typeof run.maxCostInUSD === "number" ? t("measured so far, of a %cap% cap", { replacements: { cap: formatUsdAmount(run.maxCostInUSD, locale) } }) : t("measured so far")}
              </p>
              <ul className="list-disc space-y-1 pl-5">
                <li>{t("{count, plural, one {# finished case run stays saved, with its result and cost.} other {# finished case runs stay saved, with their results and costs.}}", { count: figures.finished })}</li>
                {endingAtOnce === null ? (
                  figures.running > 0 && (
                    <li>{t("{count, plural, one {# running case run ends: if it writes, it finishes and restores its state, else it counts as not run.} other {# running case runs end: writing ones finish and restore their state, the others count as not run.}}", { count: figures.running })}</li>
                  )
                ) : (
                  <>
                    {endingAtOnce > 0 && <li>{t("{count, plural, one {# running case run ends at once and counts as not run; what it cost so far stays in the total.} other {# running case runs end at once and count as not run; what they cost so far stays in the total.}}", { count: endingAtOnce })}</li>}
                    {writing !== null && writing > 0 && <li>{t("{count, plural, one {# running case run writes: it finishes and restores its state, which can still raise the total.} other {# running case runs write: they finish and restore their state, which can still raise the total.}}", { count: writing })}</li>}
                  </>
                )}
                {figures.queued > 0 && <li>{t("{count, plural, one {# waiting case run no longer starts; it counts as not run, neither passed nor failed.} other {# waiting case runs no longer start; they count as not run, neither passed nor failed.}}", { count: figures.queued })}</li>}
              </ul>
            </div>
          ),
          confirmLabel: t("Stop run", { context: "agent-eval-run" }),
          cancelLabel: t("Keep running", { context: "agent-eval-run" }),
          confirmVariant: "destructive",
        });
    if (confirmed) await onStop();
  };

  return (
    <>
      <Button type="button" variant="outline" size={size} className={className} disabled={isStopping || status === "STOPPING"} onClick={() => void ask()} data-slot="eval-stop-button">
        <CircleStop aria-hidden />
        {status === "STOPPING" ? t("Stopping", { context: "agent-eval-run-state" }) : isPreparing ? t("Cancel start", { context: "agent-eval-run" }) : t("Stop run", { context: "agent-eval-run" })}
      </Button>
      {dialog}
      <span className="sr-only" aria-live="polite">
        {isStopping ? t("Stopping", { context: "agent-eval-run-state" }) : ""}
      </span>
    </>
  );
};

