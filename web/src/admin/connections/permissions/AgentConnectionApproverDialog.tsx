import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { FormDialog, FormErrors } from "@mgamadeus/ddd-admin-ui/form";
import { type FormSubmitError, notify, toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { useEffect, useState } from "react";
import { useAgentConnectionsContext } from "../agent-connections-context";
import type { AgentConnectionApproverRule, AgentConnectionPermissionProfile } from "../agent-connections-types";
import { AGENT_CONNECTION_APPROVER_RULES, AGENT_CONNECTION_APPROVER_TEXT, isAgentConnectionApproverRule } from "./agent-connection-permissions-format";
import { usePermissionWords } from "./permission-parts";
import { usePermissionsApi } from "./use-permissions-api";

export interface AgentConnectionApproverDialogProps {
  /** The connection whose approver is chosen, `null` = closed. */
  profile: AgentConnectionPermissionProfile | null;
  onClose: () => void;
}

/**
 * "Who approves": the connection's owner or whoever asks the agent; the default follows the purpose (an
 * account for the agent and a team account: whoever asks; a personal one: its owner). A system connection has no owner:
 * only "whoever asks". `POST …/approver`.
 */
export const AgentConnectionApproverDialog = ({ profile, onClose }: AgentConnectionApproverDialogProps) => {
  const { t } = useTranslate();
  const { agentName, approverLabel } = usePermissionWords();
  const { writesAllowed } = useAgentConnectionsContext();
  const permissionsApi = usePermissionsApi();
  const current: AgentConnectionApproverRule = isAgentConnectionApproverRule(profile?.approverRule) ? profile.approverRule : "OWNER";
  const [chosen, setChosen] = useState<AgentConnectionApproverRule>(current);
  const [submitError, setSubmitError] = useState<FormSubmitError | null>(null);
  const [setApprover, setApproverState] = permissionsApi.useSetApproverMutation();
  const hasOwner = profile?.ownership !== "AGENT_OWNED";

  useEffect(() => {
    if (profile === null) return;
    setChosen(current);
    setSubmitError(null);
  }, [profile, current]);

  const handleSubmit = async () => {
    if (profile === null || !writesAllowed || chosen === current) return;
    setSubmitError(null);
    try {
      await setApprover({ connectionId: profile.agentConnectionId, approverRule: chosen }).unwrap();
      notify.success(t("Saved"));
      onClose();
    } catch (error) {
      const failure = toFormSubmitError(error, t("Who approves could not be saved", { context: "agent-connection-approver" }));
      setSubmitError(failure);
      notify.submitError(failure);
    }
  };

  return (
    <FormDialog
      open={profile !== null}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
      title={t("Who approves", { context: "agent-connection-permissions" })}
      description={profile?.label}
      submitLabel={t("Save")}
      pendingLabel={t("Saving…")}
      isPending={setApproverState.isLoading}
      isDirty={chosen !== current}
      submitDisabled={!writesAllowed || chosen === current}
      onSubmit={(event) => {
        event.preventDefault();
        event.stopPropagation();
        void handleSubmit();
      }}
      className="max-h-[90dvh] overflow-y-auto"
    >
      <div className="space-y-3">
        <FormErrors error={submitError} />
        <p className="text-sm text-muted-foreground">
          {t("A step another person asked %agentName% for, and that needs a yes: who gives it.", { context: "agent-connection-approver", replacements: { agentName } })}
        </p>
        <div role="radiogroup" aria-label={t("Who approves", { context: "agent-connection-permissions" })} className="grid gap-2">
          {AGENT_CONNECTION_APPROVER_RULES.map((rule) => {
            const isChosen = chosen === rule;
            const isDisabled = rule === "OWNER" && !hasOwner;
            return (
              <button
                key={rule}
                type="button"
                role="radio"
                aria-checked={isChosen}
                disabled={isDisabled}
                onClick={() => setChosen(rule)}
                className={cn("flex items-start gap-3 rounded-xl border p-3 text-left", isChosen ? "border-brand-emphasis bg-brand-light/40" : "hover:bg-muted/40", isDisabled && "opacity-50")}
                data-approver-rule={rule}
              >
                <span aria-hidden className={cn("mt-0.5 size-4 shrink-0 rounded-full border-2", isChosen ? "border-brand-emphasis bg-brand-emphasis shadow-[inset_0_0_0_3px_var(--card)]" : "border-input")} />
                <span className="grid gap-0.5">
                  <span className="font-semibold">{approverLabel(rule, profile)}</span>
                  <span className="text-sm text-muted-foreground">{t(AGENT_CONNECTION_APPROVER_TEXT[rule].text, { context: "agent-connection-approver", replacements: { agentName } })}</span>
                </span>
              </button>
            );
          })}
        </div>
        {profile?.purpose === "PERSONAL" && chosen === "ASKER" && (
          <StatusCallout
            size="compact"
            tone="warning"
            title={t("For a personal account the yes usually stays with its owner.", { context: "agent-connection-approver" })}
            description={t("“On its own” is never offered for a personal account in a space.", { context: "agent-connection-approver" })}
          />
        )}
        {profile?.isApproverRuleDefault === true && <p className="text-xs text-muted-foreground">{t("Now the default of the purpose.", { context: "agent-connection-approver" })}</p>}
      </div>
    </FormDialog>
  );
};
