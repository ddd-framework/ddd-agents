import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { notify, useWriteAccess } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout, StatusCalloutAction } from "@mgamadeus/ddd-admin-ui/page";
import { Badge, Button, cn, Skeleton } from "@mgamadeus/ddd-admin-ui/primitives";
import { CheckCircle2, RefreshCw, ShieldCheck, UserRound } from "lucide-react";
import { useRef, useState } from "react";
import type { AgentSchedulesApi } from "./agent-schedules-api";
import { AGENT_SCHEDULE_STATUS, formatScheduleMoment, isShownScheduleDraftStale, readAgentScheduleApprovalOutcome } from "./agent-schedules-format";
import type { AgentScheduleOrderDraft, AgentScheduleOrderPermission, AgentScheduleOrderPermissionWords, AgentScheduleStatus } from "./agent-schedules-types";

/** The package's default run (`Schedule.Run`): a run purpose that is none or this one reads as the standard run. */
export const DEFAULT_SCHEDULE_RUN_PURPOSE = "Schedule.Run";

/** The host's words for the parts of an order; each absent or answering null keeps the package's words. Already translated. */
export interface AgentScheduleOrderTexts {
  /** The cron expression of a recurring task in words ("Every Monday at 08:00"); the expression stays the tooltip. */
  describeCronSchedule?: (expression: string) => string | null;
  /** How the runs work, by run purpose (none = `Schedule.Run`); default "Standard run", else the purpose's name. */
  describeRunPurpose?: (runPurpose: string | null) => string | null;
  /**
   * The words of one permission, given the whole permission as the server delivers it (action class, connection,
   * external-recipients flag, the server's English `description` with the limits). Null keeps the package's words: a
   * translated name per package action class (`AGENT_SCHEDULE_ORDER_ACTION_CLASSES`, else "Permission"), below it the
   * connection and the server's `description` unchanged (the limits are shown as the server words them until the draft
   * carries them as fields). A `label` replaces the name, a `detail` the server's description, a `connection` the
   * package's "Connection #N".
   */
  describePermission?: (permission: AgentScheduleOrderPermission) => AgentScheduleOrderPermissionWords | null;
  /** The name the owner knows the agent by ("%agentName% runs the task exactly as shown."); default "The agent". */
  agentName?: string;
}

export interface AgentScheduleOrderDraftPanelProps extends AgentScheduleOrderTexts {
  /** `createAgentSchedulesApi(…)` of the host. */
  api: AgentSchedulesApi;
  scheduleId: number;
  /**
   * The hash of the draft this view was opened for (the chat widget's): the draft is shown only while the stored one
   * still has it; a newer draft is announced and shown only after "Show the new draft". Absent: the first draft read.
   */
  shownDraftHash?: string | null;
  /** False: no button works (a widget of an old message). Default true. */
  interactive?: boolean;
  /** False: approving is off. Default true; an `@mgamadeus/ddd-admin-ui` `WriteAccessProvider` above narrows it too. */
  writesAllowed?: boolean;
  /**
   * The signed-in account: when set and not the schedule's owner, the panel says who approves instead of offering the
   * button (the server refuses anyone but the owner anyway).
   */
  viewerAccountId?: number | null;
  /** After the approval took effect. */
  onApproved?: () => void;
  className?: string;
}

/**
 * The order of a scheduled task as its owner approves it, read from the stored rows (`GET …/{scheduleId}/draft`): what
 * the task does, when it is done, when it runs and in which zone, how its runs work, where they report, and what they
 * may do without asking. "Approve" sends the hash of exactly the draft shown; a draft that changed meanwhile is refused
 * by the server (`DRAFT_CHANGED`) and the panel asks to look at the new one first — it never approves a draft the owner
 * did not see. A schedule without a waiting draft shows the order in force and when it was approved.
 */
/** One permission's name and, below it, its lines (plain text: the server's words are data). */
const PermissionWords = ({ words }: { words: { label: string; lines: string[] } }) => (
  <>
    <span className="break-words font-medium">{words.label}</span>
    {words.lines.map((line, lineIndex) => (
      <span key={lineIndex} className="break-words text-muted-foreground">
        {line}
      </span>
    ))}
  </>
);

export const AgentScheduleOrderDraftPanel = ({
  api,
  scheduleId,
  shownDraftHash,
  interactive = true,
  writesAllowed = true,
  viewerAccountId,
  onApproved,
  describeCronSchedule,
  describeRunPurpose,
  describePermission,
  agentName,
  className,
}: AgentScheduleOrderDraftPanelProps) => {
  const { t } = useTranslate();
  const writeAccess = useWriteAccess();
  const locale = getUiLocale();
  const draftQuery = api.useAgentScheduleOrderDraftQuery({ scheduleId }, { refetchOnMountOrArgChange: true });
  const [approveDraft, approveState] = api.useApproveAgentScheduleMutation();
  // the hash of the draft the owner looks at: pinned on the first read (or the widget's), moved only by "Show the new draft"
  const [pinnedDraftHash, setPinnedDraftHash] = useState<string | null | undefined>(shownDraftHash ?? undefined);
  const [wasRefusedAsChanged, setWasRefusedAsChanged] = useState(false);
  const isApprovingRef = useRef(false);
  const storedDraft: AgentScheduleOrderDraft | null = draftQuery.data?.draft ?? null;
  const storedDraftHash = typeof storedDraft?.draftHash === "string" && storedDraft.draftHash !== "" ? storedDraft.draftHash : null;
  if (pinnedDraftHash === undefined && storedDraft !== null) setPinnedDraftHash(storedDraftHash);
  const isStale = isShownScheduleDraftStale(pinnedDraftHash, storedDraftHash);
  const shownAgentName = agentName ?? t("The agent", { context: "agent-schedule-order" });

  if (draftQuery.isLoading) return <Skeleton className={cn("h-40 w-full rounded-2xl", className)} />;
  if (draftQuery.isError && normalizeDddError(draftQuery.error, "").status === 404) {
    // a task deleted meanwhile (here or in another tab): nothing is broken
    return (
      <div role="status" data-slot="agent-schedule-order-gone" className={cn("text-sm text-muted-foreground", className)}>
        {t("This task no longer exists.")}
      </div>
    );
  }
  if (draftQuery.isError || storedDraft === null) {
    return (
      <StatusCallout
        size="compact"
        tone="destructive"
        className={className}
        title={t("The order of this task could not be loaded.")}
        description={draftQuery.isError ? normalizeDddError(draftQuery.error, "").message : undefined}
        actions={
          <StatusCalloutAction type="button" onClick={() => void draftQuery.refetch()}>
            {t("Try again", { context: "agent-schedule-order" })}
          </StatusCalloutAction>
        }
      />
    );
  }

  const timezone = typeof storedDraft.timezone === "string" && storedDraft.timezone !== "" ? storedDraft.timezone : "UTC";
  const status = (storedDraft.scheduleStatus ?? null) as AgentScheduleStatus | null;
  const isWaiting = status === "PENDING_APPROVAL";
  const isOwner = typeof viewerAccountId !== "number" || viewerAccountId === storedDraft.ownerAccountId;
  const canWrite = writesAllowed && writeAccess.allowed;
  const hashToApprove = typeof pinnedDraftHash === "string" && pinnedDraftHash !== "" ? pinnedDraftHash : null;
  const permissions = storedDraft.permissions ?? [];

  const approve = async () => {
    if (isApprovingRef.current || hashToApprove === null) return;
    isApprovingRef.current = true;
    try {
      const outcome = readAgentScheduleApprovalOutcome(await approveDraft({ scheduleId, draftHash: hashToApprove }).unwrap());
      if (outcome.kind === "approved") {
        setWasRefusedAsChanged(false);
        notify.success(t("Approved: the task runs as shown."));
        onApproved?.();
      } else if (outcome.kind === "draftChanged") {
        // the new draft is shown only on request: an approval never covers what the owner did not see
        setWasRefusedAsChanged(true);
        void draftQuery.refetch();
      } else {
        // the server's English refusal stays data: the owner reads the package's words for its reason
        notify.error(
          outcome.refusalReason === "NO_DRAFT"
            ? t("No draft of this task waits for an approval.")
            : outcome.refusalReason === "STATUS"
              ? t("The task cannot be approved in its current state.")
              : t("The task could not be approved."),
        );
      }
    } catch (caught) {
      notify.error(normalizeDddError(caught, t("The task could not be approved.")).message);
    } finally {
      isApprovingRef.current = false;
    }
  };

  const cron = typeof storedDraft.cron === "string" ? storedDraft.cron.trim() : "";
  const cronWords = cron === "" ? null : (describeCronSchedule?.(cron) ?? null);
  const timing =
    cron !== ""
      ? (cronWords ?? cron)
      : storedDraft.startsOnApproval === true
        ? t("Once, as soon as it is approved")
        : t("Once, %moment%", { replacements: { moment: formatScheduleMoment(storedDraft.oneTimeAt, timezone, locale) || "–" } });
  const runPurpose = typeof storedDraft.runPurpose === "string" && storedDraft.runPurpose.trim() !== "" ? storedDraft.runPurpose.trim() : null;
  const runMode =
    describeRunPurpose?.(runPurpose) ?? (runPurpose === null || runPurpose === DEFAULT_SCHEDULE_RUN_PURPOSE ? t("Standard run", { context: "agent-schedule-order" }) : runPurpose);
  const wordsOfPermission = (permission: AgentScheduleOrderPermission): { label: string; lines: string[] } => {
    const hostWords = describePermission?.(permission) ?? null;
    const connectionLine =
      hostWords?.connection !== undefined && hostWords.connection !== ""
        ? hostWords.connection
        : typeof permission.agentConnectionId === "number"
        ? t("Connection #%connection%", { context: "agent-schedule-permission", replacements: { connection: String(permission.agentConnectionId) } })
        : null;
    // The limits (recipients, folder, channels) are shown as the server words them until the draft carries them as
    // fields; the host's `detail` takes their place.
    const description = typeof permission.description === "string" && permission.description.trim() !== "" ? permission.description.trim() : null;
    const detail = hostWords?.detail !== undefined && hostWords.detail !== "" ? hostWords.detail : description;
    const packageLabel = (() => {
      switch (permission.actionClass) {
        case "CONNECTION_MAIL_SEND":
          return t("Send mail", { context: "agent-schedule-permission" });
        case "CONNECTION_FILE_WRITE":
          return t("Write files", { context: "agent-schedule-permission" });
        case "CONNECTION_CHAT_POST":
          return t("Post in chat channels", { context: "agent-schedule-permission" });
        case "SCHEDULED_ORDER":
          return t("Run the approved task", { context: "agent-schedule-permission" });
        default:
          return t("Permission", { context: "agent-schedule-permission" });
      }
    })();
    const label = hostWords !== null && hostWords.label !== "" ? hostWords.label : packageLabel;
    return { label, lines: [connectionLine, detail].filter((line): line is string => line !== null) };
  };
  const facts: { term: string; value: string; title?: string; isCode?: boolean }[] = [
    { term: t("Run mode", { context: "agent-schedule-order" }), value: runMode },
    { term: t("When", { context: "agent-schedule-order" }), value: timing, title: cronWords !== null ? cron : undefined, isCode: cron !== "" && cronWords === null },
    { term: t("Time zone", { context: "agent-schedule-order" }), value: timezone },
    {
      term: t("Report", { context: "agent-schedule-order" }),
      value: storedDraft.reportChannel === "EMAIL" ? t("By mail", { context: "agent-schedule-report" }) : t("In the chat", { context: "agent-schedule-report" }),
    },
  ];
  const approvedAt = formatScheduleMoment(storedDraft.activeOrderApprovedAt, timezone, locale);

  return (
    <section
      aria-label={t("Order of the task")}
      data-slot="agent-schedule-order-draft"
      data-schedule={scheduleId}
      className={cn("flex min-w-0 flex-col gap-4 rounded-2xl border p-4 break-words", isWaiting ? "border-warning bg-warning/5" : "bg-card", className)}
    >
      <div className="flex flex-wrap items-center gap-2">
        <ShieldCheck aria-hidden className="size-4 shrink-0 text-muted-foreground" />
        <div role="heading" aria-level={4} className="text-sm font-semibold">
          {t("Order of the task")}
        </div>
        {isWaiting ? (
          <StatusBadge value={status} map={AGENT_SCHEDULE_STATUS} />
        ) : approvedAt !== "" ? (
          <Badge variant="success">{t("Approved on %moment%", { replacements: { moment: approvedAt } })}</Badge>
        ) : null}
      </div>

      {isStale || wasRefusedAsChanged ? (
        <StatusCallout
          size="compact"
          tone="warning"
          icon={RefreshCw}
          title={t("The draft was changed, please look at it again.")}
          description={t("Only what you have seen can be approved.")}
          actions={
            isStale ? (
              <StatusCalloutAction
                type="button"
                data-slot="agent-schedule-order-show-new-draft"
                onClick={() => {
                  setWasRefusedAsChanged(false);
                  setPinnedDraftHash(storedDraftHash);
                }}
              >
                {t("Show the new draft")}
              </StatusCalloutAction>
            ) : undefined
          }
        />
      ) : null}

      {!isStale && (
        <>
          <div className="flex min-w-0 flex-col gap-1">
            {typeof storedDraft.title === "string" && storedDraft.title !== "" && <span className="text-sm font-medium">{storedDraft.title}</span>}
            <div className="rounded-xl bg-muted/60 p-3 text-sm whitespace-pre-line">{storedDraft.task ?? ""}</div>
          </div>
          {typeof storedDraft.doneCriteria === "string" && storedDraft.doneCriteria !== "" && (
            <div className="flex min-w-0 flex-col gap-1">
              <span className="text-xs text-muted-foreground">{t("Done when", { context: "agent-schedule-order" })}</span>
              <div className="text-sm whitespace-pre-line">{storedDraft.doneCriteria}</div>
            </div>
          )}
          <dl className="grid grid-cols-[minmax(0,auto)_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm">
            {facts.map((fact) => (
              <div key={fact.term} className="contents">
                <dt className="text-muted-foreground">{fact.term}</dt>
                <dd className={cn("min-w-0 break-words", fact.isCode === true && "font-mono text-xs")} title={fact.title}>
                  {fact.value}
                </dd>
              </div>
            ))}
          </dl>
          <div className="flex min-w-0 flex-col gap-1.5">
            <span className="text-sm font-medium">{t("What the runs may do without asking")}</span>
            {permissions.length === 0 ? (
              <div className="text-sm text-muted-foreground">{t("Nothing: the runs only report. Every step to the outside waits for you.")}</div>
            ) : (
              // `div` with list roles, not `ul`/`li`: inside the chat the message markdown's list rules would win over the layout
              <div role="list" className="flex flex-col gap-1.5" data-slot="agent-schedule-order-permissions">
                {permissions.map((permission, permissionIndex) => (
                  <div
                    role="listitem"
                    key={permission.mandateId ?? `permission-${permissionIndex}`}
                    className="flex min-w-0 flex-col gap-0.5 rounded-xl bg-muted/60 px-3 py-2 text-sm"
                  >
                    <PermissionWords words={wordsOfPermission(permission)} />
                    {permission.containsExternalRecipients === true && (
                      <span>
                        <Badge variant="warning">{t("External recipients")}</Badge>
                      </span>
                    )}
                  </div>
                ))}
              </div>
            )}
          </div>
        </>
      )}

      {storedDraftHash !== null &&
        !isStale &&
        (isOwner ? (
          <div className="flex flex-col gap-1.5">
            <Button
              type="button"
              rounded="full"
              className="self-start focus-visible:ring-2 focus-visible:ring-ring"
              data-slot="agent-schedule-order-approve"
              title={!canWrite ? writeAccess.reason : undefined}
              disabled={!interactive || !canWrite || approveState.isLoading || hashToApprove === null || storedDraft.isApprovable === false}
              onClick={() => void approve()}
            >
              <CheckCircle2 aria-hidden />
              {approveState.isLoading ? t("Approving…") : t("Approve", { context: "agent-schedule-order" })}
            </Button>
            <span className="text-xs text-muted-foreground">
              {t("%agentName% runs the task exactly as shown. Every later change asks you again.", { replacements: { agentName: shownAgentName } })}
            </span>
          </div>
        ) : (
          <div className="flex items-center gap-1.5 text-sm text-muted-foreground">
            <UserRound aria-hidden className="size-4 shrink-0" />
            {t("Only the owner of the task can approve it.")}
          </div>
        ))}
    </section>
  );
};
