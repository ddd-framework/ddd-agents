import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { notify, useConfirm, useWriteAccess } from "@mgamadeus/ddd-admin-ui/logic";
import { Button } from "@mgamadeus/ddd-admin-ui/primitives";
import { MessageSquareText, Trash2 } from "lucide-react";
import { type ComponentType, useMemo, useRef, useState } from "react";
import { useConversationWidgetContext } from "../renderer/ConversationWidgetCallbacksContext";
import { mayUseServerGuardedControls, type PayloadConversationWidgetProps } from "../renderer/conversation-widget-props";
import { useReportWidgetRenderStatus } from "../renderer/render-report/widget-render-report";
import type { AgentSchedulesApi } from "../admin/schedules/agent-schedules-api";
import { AgentScheduleOrderDraftPanel, type AgentScheduleOrderDraftPanelProps, type AgentScheduleOrderTexts } from "../admin/schedules/AgentScheduleOrderDraftPanel";

/** The wire name the backend writes (`ScheduleOrderApprovalConversationWidget::WIDGET_TYPE`). */
export const SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE = "ScheduleOrderApproval";

/** The fields of a `ScheduleOrderApproval` block: the task and the hash of the draft the tool stored. */
export interface ScheduleOrderApprovalPayload {
  scheduleId: number;
  draftHash: string;
}

/** The payload of a block, or null when it does not decode or names no schedule id above 0 or no hash. */
export const parseScheduleOrderApprovalPayload = (payload: string | undefined): ScheduleOrderApprovalPayload | null => {
  if (typeof payload !== "string") return null;
  let parsed: unknown;
  try {
    parsed = JSON.parse(payload);
  } catch {
    return null;
  }
  if (typeof parsed !== "object" || parsed === null || Array.isArray(parsed)) return null;
  const fields = parsed as Record<string, unknown>;
  const scheduleId = typeof fields.scheduleId === "number" ? fields.scheduleId : Number(fields.scheduleId);
  const draftHash = typeof fields.draftHash === "string" ? fields.draftHash.trim() : "";
  if (!Number.isInteger(scheduleId) || scheduleId <= 0 || draftHash === "") return null;
  return { scheduleId, draftHash };
};

/** What the chat widget of an approval needs from the host. */
export interface ScheduleOrderApprovalWidgetOptions extends AgentScheduleOrderTexts {
  /** `createAgentSchedulesApi(…)` of the host (where it mounts `AdminAgentSchedulesTrait`). */
  api: AgentSchedulesApi;
  /**
   * A hook answering the signed-in account's id (the host's session): a viewer who is not the task's owner reads who
   * approves instead of the button. Absent: the button shows for everyone and the server refuses anyone but the owner.
   */
  useViewerAccountId?: () => number | null;
  /**
   * A hook answering the words of the permissions for the block's task (`scheduleId`), for a host that reads them in a
   * component (its own list of mandates): called on every render of the widget; its answer wins over
   * `describePermission`. Absent: no hook is called.
   */
  useDescribePermission?: (scheduleId: number) => AgentScheduleOrderDraftPanelProps["describePermission"];
}

const useNoViewerAccountId = (): number | null => null;
const useNoDescribePermission = (): AgentScheduleOrderDraftPanelProps["describePermission"] => undefined;

/**
 * Builds the chat widget of `ScheduleOrderApproval` (written by the task tools after they stored a draft, never by the
 * model) on the host's api and words: the order from the stored rows (`AgentScheduleOrderDraftPanel`), approved with the
 * hash the block carries — a draft that changed since is announced and shown only on request. While the task waits:
 * "Change" puts a request into the composer (the owner says what to change; it is not sent), "Discard" deletes the task
 * after a confirmation. The buttons follow the stored task in an open chat, whatever the message's age
 * (`mayUseServerGuardedControls`): while it waits for its approval. Writes follow an `@mgamadeus/ddd-admin-ui` `WriteAccessProvider` above the chat.
 */
export const createScheduleOrderApprovalConversationWidget = (
  readOptions: () => ScheduleOrderApprovalWidgetOptions,
): ComponentType<PayloadConversationWidgetProps> => {
  const ScheduleOrderApprovalConversationWidget = (props: PayloadConversationWidgetProps) => {
    const { payload } = props;
    // the server's state decides (the stored draft waits for its approval; the approval sends the draft's hash), not
    // the age of the message
    const interactive = mayUseServerGuardedControls(props);
    const { t } = useTranslate();
    const parsedPayload = useMemo(() => parseScheduleOrderApprovalPayload(payload), [payload]);
    useReportWidgetRenderStatus(
      parsedPayload === null ? "failed" : "mounted",
      parsedPayload === null ? "INVALID_PROP" : undefined,
      parsedPayload === null ? "the block names no schedule or no draft hash" : undefined,
    );
    if (parsedPayload === null) {
      return <div className="text-sm text-muted-foreground">{t("This approval cannot be shown.")}</div>;
    }
    return <ScheduleOrderApprovalBody options={readOptions()} scheduleId={parsedPayload.scheduleId} draftHash={parsedPayload.draftHash} interactive={interactive} />;
  };
  return ScheduleOrderApprovalConversationWidget;
};

interface ScheduleOrderApprovalBodyProps {
  options: ScheduleOrderApprovalWidgetOptions;
  scheduleId: number;
  draftHash: string;
  interactive: boolean;
}

const ScheduleOrderApprovalBody = ({ options, scheduleId, draftHash, interactive }: ScheduleOrderApprovalBodyProps) => {
  const { api, useViewerAccountId = useNoViewerAccountId, useDescribePermission = useNoDescribePermission, ...texts } = options;
  const { t } = useTranslate();
  const confirm = useConfirm();
  const writeAccess = useWriteAccess();
  const viewerAccountId = useViewerAccountId();
  const describePermissionOfHook = useDescribePermission(scheduleId);
  const describePermission = describePermissionOfHook ?? texts.describePermission;
  const { prefillComposer } = useConversationWidgetContext();
  const draftQuery = api.useAgentScheduleOrderDraftQuery({ scheduleId });
  const [deleteSchedule, deleteState] = api.useDeleteAgentScheduleMutation();
  const [isDiscarded, setIsDiscarded] = useState(false);
  const isDiscardingRef = useRef(false);
  const isWaiting = draftQuery.data?.draft?.scheduleStatus === "PENDING_APPROVAL";
  // "Change" and "Discard" are the owner's, like "Approve": a viewer known to be someone else does not see them
  const ownerAccountId = draftQuery.data?.draft?.ownerAccountId ?? null;
  const isOwner = viewerAccountId === null || ownerAccountId === null || viewerAccountId === ownerAccountId;

  const discard = async () => {
    if (isDiscardingRef.current) return;
    isDiscardingRef.current = true;
    try {
      // decided on the stored state, not the cache: a task approved meanwhile (another tab) runs and is not discarded
      // here; the widget then shows it as it stands
      const refetchCall = draftQuery.refetch();
      const storedDraft = refetchCall ? (await refetchCall.unwrap()).draft : draftQuery.data?.draft;
      if (storedDraft?.scheduleStatus !== "PENDING_APPROVAL") return;
      const isConfirmed = await confirm({
        title: t("Discard this task?"),
        description: t("The task is deleted and does not run any more."),
        confirmLabel: t("Discard", { context: "agent-schedule-order" }),
        confirmVariant: "destructive",
      });
      if (!isConfirmed) return;
      await deleteSchedule({ scheduleId }).unwrap();
      setIsDiscarded(true);
      notify.success(t("Task discarded."));
    } catch (caught) {
      notify.error(normalizeDddError(caught, t("The task could not be deleted.")).message);
    } finally {
      isDiscardingRef.current = false;
    }
  };

  if (isDiscarded) {
    return (
      <div role="status" data-slot="schedule-order-approval-discarded" className="text-sm text-muted-foreground">
        {t("The task was discarded.")}
      </div>
    );
  }
  return (
    <div className="flex min-w-0 flex-col gap-2" data-slot="schedule-order-approval-widget">
      <AgentScheduleOrderDraftPanel
        api={api}
        scheduleId={scheduleId}
        shownDraftHash={draftHash}
        interactive={interactive}
        viewerAccountId={viewerAccountId}
        {...texts}
        describePermission={describePermission}
      />
      {interactive && isWaiting && isOwner && (
        <div className="flex flex-wrap gap-2">
          <Button
            type="button"
            size="sm"
            rounded="full"
            variant="outline"
            data-slot="schedule-order-approval-change"
            title={!writeAccess.allowed ? writeAccess.reason : undefined}
            disabled={!writeAccess.allowed}
            onClick={() => prefillComposer(`${t("Please change the task:")} `)}
          >
            <MessageSquareText aria-hidden />
            {t("Change", { context: "agent-schedule-order" })}
          </Button>
          <Button
            type="button"
            size="sm"
            rounded="full"
            variant="ghost"
            className="text-destructive"
            data-slot="schedule-order-approval-discard"
            title={!writeAccess.allowed ? writeAccess.reason : undefined}
            disabled={!writeAccess.allowed || deleteState.isLoading}
            onClick={() => void discard()}
          >
            <Trash2 aria-hidden />
            {t("Discard", { context: "agent-schedule-order" })}
          </Button>
        </div>
      )}
    </div>
  );
};
