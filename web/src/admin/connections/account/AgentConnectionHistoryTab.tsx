import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { toFormSubmitError } from "@mgamadeus/ddd-admin-ui/logic";
import { Button, SegmentedControl } from "@mgamadeus/ddd-admin-ui/primitives";
import { useState } from "react";
import { wireCreatedTimeOf, wireElementsOf } from "../../wire/admin-wire";
import { AGENT_CONNECTION_OPERATION_CONTEXT, AGENT_CONNECTION_OUTCOME_CONTEXT, agentConnectionOperationLabelOf, agentConnectionOutcomeLabelOf } from "../agent-connection-format";
import { useAgentConnectionsContext } from "../agent-connections-context";
import { AgentConnectionRelativeTime } from "../connection-parts";
import { AgentConnectionPermissionHistory } from "../permissions/AgentConnectionPermissionHistory";
import { usePermissionWords } from "../permissions/permission-parts";
import { useAgentConnectionAccount } from "./account-context";


/** One page of the agent's steps (C6). */
const ACTIONS_PAGE_SIZE = 50;

/** "the agent's steps": what the agent did with the account, newest first, page by page (`GET connections/{id}/actions`). */
const AgentStepsList = () => {
  const { t } = useTranslate();
  const { api } = useAgentConnectionsContext();
  const { connection } = useAgentConnectionAccount();
  const { capabilityLabel } = usePermissionWords();
  const [pages, setPages] = useState(1);
  const useActions = api.useAgentConnectionActionsQuery;
  const fallback = api.useAgentConnectionQuery({ connectionId: connection.connectionId }, { skip: useActions !== undefined });
  const query = useActions !== undefined ? useActions({ connectionId: connection.connectionId, limit: pages * ACTIONS_PAGE_SIZE, offset: 0 }) : null;
  const actions = query !== null ? wireElementsOf(query.data?.actions) : wireElementsOf(fallback.currentData?.actions);
  const totalCount = query?.data?.totalCount ?? actions.length;
  if (query?.isError === true) return <p className="text-sm text-destructive">{toFormSubmitError(query.error, t("The steps could not be loaded", { context: "agent-connection-account" })).message}</p>;
  if (query?.isLoading === true || (query === null && fallback.isLoading)) return <p className="text-sm text-muted-foreground">{t("Loading …", { context: "agent-connection-account" })}</p>;
  if (actions.length === 0) return <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">{t("No steps with this account yet.", { context: "agent-connection-account" })}</p>;
  return (
    <div className="grid gap-3">
      <ul className="divide-y rounded-xl border" data-testid="agent-connection-steps">
        {actions.map((action, index) => (
          <li key={String(action.id ?? index)} className="grid gap-0.5 p-3 text-sm sm:grid-cols-[8rem_10rem_minmax(0,1fr)] sm:gap-3">
            <span className="text-xs text-muted-foreground">
              <AgentConnectionRelativeTime value={wireCreatedTimeOf(action)} fallback="—" />
            </span>
            <span className="font-medium" data-operation={action.operation ?? undefined}>
              {t(agentConnectionOperationLabelOf(action.operation), { context: AGENT_CONNECTION_OPERATION_CONTEXT })}
              {action.capability != null && <span className="block text-xs font-normal text-muted-foreground">{capabilityLabel(action.capability)}</span>}
            </span>
            <span className="min-w-0 break-words text-muted-foreground" title={action.outcomeText ?? undefined} data-outcome={action.outcome ?? undefined}>
              {action.target != null && action.target !== "" && <span className="block text-foreground">{action.target}</span>}
              {t(agentConnectionOutcomeLabelOf(action.outcome), { context: AGENT_CONNECTION_OUTCOME_CONTEXT })}
            </span>
          </li>
        ))}
      </ul>
      {actions.length < totalCount && (
        <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => setPages((current) => current + 1)} disabled={query?.isFetching === true}>
          {t("Show more", { context: "agent-connection-account" })}
        </Button>
      )}
    </div>
  );
};

/**
 * The tab "Verlauf": two segments, "Änderungen" (who changed what, with "Rückgängig" and "Warum?") and
 * "the agent's steps" (what the agent did with the account).
 */
export const AgentConnectionHistoryTab = () => {
  const { t } = useTranslate();
  const { agentName } = usePermissionWords();
  const { connection } = useAgentConnectionAccount();
  const [segment, setSegment] = useState<"changes" | "steps">("changes");
  return (
    <div className="grid gap-4 rounded-2xl border bg-card p-4 shadow-xs sm:p-5" data-testid="agent-connection-history-tab">
      <SegmentedControl
        aria-label={t("History", { context: "agent-connection-account" })}
        value={segment}
        onValueChange={(value) => setSegment(value === "steps" ? "steps" : "changes")}
        options={[
          { value: "changes", label: m("Changes", { context: "agent-connection-account" }), context: "agent-connection-account" },
          { value: "steps", label: t("%agentName%'s steps", { context: "agent-connection-account", replacements: { agentName } }), translate: false },
        ]}
        className="w-fit"
      />
      {segment === "changes" ? <AgentConnectionPermissionHistory connectionId={connection.connectionId} embedded /> : <AgentStepsList />}
    </div>
  );
};
