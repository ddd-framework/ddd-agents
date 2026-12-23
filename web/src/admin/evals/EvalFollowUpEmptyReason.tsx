import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import type { AgentEvalFollowUpSelectionResponse } from "./agent-evals-types";

export interface EvalFollowUpEmptyReasonProps {
  /** The follow-up selection the server answered (`useEvalFollowUpSelectionQuery`). */
  response: AgentEvalFollowUpSelectionResponse | null | undefined;
  className?: string;
}

/**
 * The sentence why a follow-up ("Prepare rest run", "Prepare repeat") has nothing to prepare: the server's sentence
 * (`emptyReason`, translated by the host as a server message), else the package's own sentence of `emptyReasonCode`.
 */
export const EvalFollowUpEmptyReason = ({ response, className }: EvalFollowUpEmptyReasonProps) => {
  const { t } = useTranslate();
  const serverReason = typeof response?.emptyReason === "string" ? response.emptyReason.trim() : "";
  const reason =
    serverReason !== ""
      ? serverReason
      : response?.emptyReasonCode === "nothing_left"
        ? t("Nothing left to run: every case run of this run has run.")
        : response?.emptyReasonCode === "no_cases"
          ? t("Nothing to repeat: this run stored no case runs.")
          : t("Nothing to repeat: no case run of this run can be assigned to a suite.");
  return (
    <p data-slot="agent-eval-follow-up-empty" data-reason={response?.emptyReasonCode ?? ""} className={cn("text-sm text-muted-foreground", className)}>
      {reason}
    </p>
  );
};
