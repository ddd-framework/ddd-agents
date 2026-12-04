import { normalizeDddError } from "@mgamadeus/ddd-web/contract";
import { getUiLocale, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { DateCell, StatusBadge } from "@mgamadeus/ddd-admin-ui/list";
import { notify, useConfirm } from "@mgamadeus/ddd-admin-ui/logic";
import { StatusCallout } from "@mgamadeus/ddd-admin-ui/page";
import {
  Button,
  Card,
  CardContent,
  cn,
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
  Input,
  Label,
  type PageLinkComponent,
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
  Skeleton,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
  Textarea,
} from "@mgamadeus/ddd-admin-ui/primitives";
import { CalendarClock, History, MoreHorizontal, Pause, Pencil, Play, Repeat, ShieldCheck, Trash2, Zap } from "lucide-react";
import { type ReactNode, useEffect, useId, useMemo, useState } from "react";
import { formatUsdAmount } from "../control-panel/control-panel-statistics";
import { AdminHrefLink } from "../shared/AdminHrefLink";
import { wireElementsOf } from "../wire/admin-wire";
import type { AgentSchedulesApi } from "./agent-schedules-api";
import { AGENT_RUN_STATE, AGENT_SCHEDULE_STATUS, AGENT_SCHEDULE_TITLE_MAX_LENGTH, type AgentScheduleEditValues, agentScheduleEditValuesOf, buildAgentScheduleUpdate } from "./agent-schedules-format";
import type { AgentScheduleListItem, AgentSchedulePlace, AgentSchedulesScope, AgentScheduleStatus } from "./agent-schedules-types";
import { AgentScheduleOrderDraftPanel, type AgentScheduleOrderTexts } from "./AgentScheduleOrderDraftPanel";

export interface AgentSchedulesPanelProps extends Pick<AgentScheduleOrderTexts, "describeRunPurpose" | "describePermission" | "agentName"> {
  /** `createAgentSchedulesApi(…)` of the host. */
  api: AgentSchedulesApi;
  /** Only the schedules of places of this kind (a kind the application names), and with `recordId` of this record. */
  placeKind?: string;
  recordId?: number;
  /**
   * Whose schedules: `own` (the signed-in account's, the default) or `all` (every account's, with an owner column).
   * The server refuses `all` for an account that may not see every account's schedules.
   */
  scope?: AgentSchedulesScope;
  /** The link of a schedule's owner in the host (scope `all`); `null` = no link. */
  buildAccountHref?: (accountId: number) => string | null;
  /** False: the actions that change a schedule are off. Default true. */
  writesAllowed?: boolean;
  linkComponent?: PageLinkComponent;
  /** The link of a run's conversation in the host's agent screens; `null` = no link. */
  buildConversationHref?: (conversationId: number) => string | null;
  /** The host's name of a place (its kind and record); default the place's own name, else its kind. Already translated. */
  describePlace?: (place: AgentSchedulePlace) => ReactNode;
  /**
   * The host's words for the cron expression of a recurring schedule ("Every day at 07:00"); null or absent = the
   * expression itself. Already translated. The expression stays readable as the tooltip.
   */
  describeCronSchedule?: (expression: string) => string | null;
  /** The schedule whose runs are open, when the host keeps it (the URL); with it pass `onSelectSchedule`. */
  selectedScheduleId?: number | null;
  onSelectSchedule?: (scheduleId: number | null) => void;
  /**
   * The signed-in account: in the approval dialog of a schedule waiting for approval, a viewer who is not its owner
   * reads who approves instead of the button (the server refuses anyone but the owner).
   */
  viewerAccountId?: number | null;
  /** The card's heading; default "Schedules". Already translated. */
  title?: ReactNode;
  className?: string;
}

interface CronScheduleTextProps {
  expression: string;
  describeCronSchedule?: (expression: string) => string | null;
}

/** A recurring schedule's timing: the host's words with the expression as the tooltip, else the expression. */
const CronScheduleText = ({ expression, describeCronSchedule }: CronScheduleTextProps) => {
  if (expression === "") return <span>–</span>;
  const words = describeCronSchedule?.(expression) ?? null;
  if (words === null || words === "") return <span className="font-mono text-xs">{expression}</span>;
  return (
    <span data-slot="agent-schedule-timing" title={expression}>
      {words}
    </span>
  );
};

/** How many runs the drawer lists (the route's most). */
const RUNS_LIMIT = 50;

interface ScheduleRunsDrawerProps extends Pick<AgentSchedulesPanelProps, "api" | "linkComponent" | "buildConversationHref"> {
  item: AgentScheduleListItem | null;
  onClose: () => void;
}

const ScheduleRunsDrawer = ({ api, item, onClose, linkComponent, buildConversationHref }: ScheduleRunsDrawerProps) => {
  const { t } = useTranslate();
  const locale = getUiLocale();
  const scheduleId = item?.schedule.id ?? null;
  const query = api.useAgentScheduleRunsQuery({ scheduleId: scheduleId ?? 0, limit: RUNS_LIMIT }, { skip: scheduleId === null });
  const runs = scheduleId === null || query.currentData?.runs == null ? null : wireElementsOf(query.currentData.runs);
  return (
    <Sheet
      open={item !== null}
      onOpenChange={(isOpen) => {
        if (!isOpen) onClose();
      }}
    >
      <SheetContent side="right" data-slot="agent-schedule-runs-drawer" className="flex w-full flex-col gap-0 overflow-y-auto p-0 sm:max-w-2xl">
        <SheetHeader className="border-b border-border px-6 py-4 pr-12">
          <SheetTitle className="text-lg break-words">{item?.label ?? ""}</SheetTitle>
          <SheetDescription>{t("The runs of this schedule, the newest first.")}</SheetDescription>
        </SheetHeader>
        <div className="min-w-0 px-6 py-5">
          {query.isError ? (
            <StatusCallout size="compact" tone="destructive" title={t("The runs could not be loaded.")} description={normalizeDddError(query.error, "").message} />
          ) : runs === null ? (
            <div className="space-y-2">
              <Skeleton className="h-14 w-full" />
              <Skeleton className="h-14 w-full" />
              <Skeleton className="h-14 w-full" />
            </div>
          ) : runs.length === 0 ? (
            <p className="py-6 text-center text-sm text-muted-foreground">{t("This schedule has not run yet.")}</p>
          ) : (
            <ul className="divide-y divide-border">
              {runs.map((run) => (
                <li key={run.conversationId} data-slot="agent-schedule-run" data-conversation={run.conversationId} className="space-y-1 py-3">
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <StatusBadge value={run.runState ?? null} map={AGENT_RUN_STATE} />
                    <DateCell value={run.created} className="text-sm" />
                    <span className="ml-auto text-sm tabular-nums">{formatUsdAmount(run.costInUSD ?? 0, locale)}</span>
                  </div>
                  <AdminHrefLink href={buildConversationHref?.(run.conversationId) ?? null} linkComponent={linkComponent} className="text-sm font-medium break-words">
                    {typeof run.title === "string" && run.title.trim() !== "" ? run.title : t("Conversation #%id%", { replacements: { id: String(run.conversationId) } })}
                  </AdminHrefLink>
                  {typeof run.outcome === "string" && run.outcome.trim() !== "" && <p className="line-clamp-3 text-sm text-muted-foreground">{run.outcome}</p>}
                </li>
              ))}
            </ul>
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
};

interface ScheduleApprovalDialogProps
  extends Pick<AgentSchedulesPanelProps, "api" | "writesAllowed" | "viewerAccountId" | "describeCronSchedule" | "describeRunPurpose" | "describePermission" | "agentName"> {
  item: AgentScheduleListItem | null;
  onClose: () => void;
}

/** The order of a schedule waiting for approval, in a dialog: read, approve exactly what is shown, or close. */
const ScheduleApprovalDialog = ({ api, item, onClose, writesAllowed, viewerAccountId, describeCronSchedule, describeRunPurpose, describePermission, agentName }: ScheduleApprovalDialogProps) => {
  const { t } = useTranslate();
  return (
    <Dialog
      open={item !== null}
      onOpenChange={(isOpen) => {
        if (!isOpen) onClose();
      }}
    >
      <DialogContent data-slot="agent-schedule-approval-dialog" className="max-h-[90dvh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle className="break-words">{item === null ? "" : (item.label ?? "").trim() !== "" ? item.label : `#${item.schedule.id}`}</DialogTitle>
          <DialogDescription>{t("The task runs only once its owner approves this order.")}</DialogDescription>
        </DialogHeader>
        {item !== null && (
          <AgentScheduleOrderDraftPanel
            api={api}
            scheduleId={item.schedule.id}
            writesAllowed={writesAllowed}
            viewerAccountId={viewerAccountId}
            describeCronSchedule={describeCronSchedule}
            describeRunPurpose={describeRunPurpose}
            describePermission={describePermission}
            agentName={agentName}
            onApproved={onClose}
          />
        )}
      </DialogContent>
    </Dialog>
  );
};

interface ScheduleEditDialogProps extends Pick<AgentSchedulesPanelProps, "api"> {
  item: AgentScheduleListItem | null;
  onClose: () => void;
}

const ScheduleEditDialog = ({ api, item, onClose }: ScheduleEditDialogProps) => {
  const { t } = useTranslate();
  const idPrefix = useId();
  const [updateSchedule, updateState] = api.useUpdateAgentScheduleMutation();
  const [initial, setInitial] = useState<AgentScheduleEditValues>({ title: "", task: "", cronSchedule: "", runAtLocalTime: "" });
  const [edited, setEdited] = useState<AgentScheduleEditValues>(initial);
  const [error, setError] = useState<string | null>(null);
  const scheduleId = item?.schedule.id ?? null;
  // the fields start from the schedule each time the dialog opens for one
  useEffect(() => {
    if (item === null) return;
    const values = agentScheduleEditValuesOf(item);
    setInitial(values);
    setEdited(values);
    setError(null);
    // (only when another schedule opens: a refetch of the same one must not reset what is being typed)
    // biome-ignore lint/correctness/useExhaustiveDependencies: keyed by the schedule id on purpose
  }, [scheduleId]);
  const isOneTime = item?.isOneTime === true;
  const update = scheduleId === null ? null : buildAgentScheduleUpdate(scheduleId, initial, edited, isOneTime);
  const isTaskEmpty = edited.task.trim() === "";
  const isTimingEmpty = isOneTime ? edited.runAtLocalTime === "" : edited.cronSchedule.trim() === "";
  const setField = (name: keyof AgentScheduleEditValues, value: string) => setEdited((current) => ({ ...current, [name]: value }));
  const save = async () => {
    if (update === null) return;
    setError(null);
    try {
      await updateSchedule(update).unwrap();
      notify.success(t("The schedule was changed."));
      onClose();
    } catch (caught) {
      setError(normalizeDddError(caught, t("The schedule could not be changed.")).message);
    }
  };
  return (
    <Dialog
      open={item !== null}
      onOpenChange={(isOpen) => {
        if (!isOpen && !updateState.isLoading) onClose();
      }}
    >
      <DialogContent data-slot="agent-schedule-edit-dialog" className="sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{t("Edit schedule")}</DialogTitle>
          <DialogDescription>{isOneTime ? t("A one-time task: its title, what it does and when it runs.") : t("A recurring schedule: its title, what it does and when it fires.")}</DialogDescription>
        </DialogHeader>
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void save();
          }}
        >
          <div className="space-y-1.5">
            <Label htmlFor={`${idPrefix}-title`}>{t("Title", { context: "agent-schedule" })}</Label>
            <Input id={`${idPrefix}-title`} name="title" value={edited.title} maxLength={AGENT_SCHEDULE_TITLE_MAX_LENGTH} onChange={(event) => setField("title", event.target.value)} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor={`${idPrefix}-task`}>{t("Task", { context: "agent-schedule" })}</Label>
            <Textarea id={`${idPrefix}-task`} name="task" rows={6} value={edited.task} aria-invalid={isTaskEmpty} onChange={(event) => setField("task", event.target.value)} />
          </div>
          {isOneTime ? (
            <div className="space-y-1.5">
              <Label htmlFor={`${idPrefix}-runAt`}>{t("Runs at")}</Label>
              <Input id={`${idPrefix}-runAt`} name="runAtLocalTime" type="datetime-local" value={edited.runAtLocalTime} onChange={(event) => setField("runAtLocalTime", event.target.value)} />
              <p className="text-xs text-muted-foreground">{t("In the time zone of the schedule: %timezone%.", { replacements: { timezone: item?.timezone ?? "UTC" } })}</p>
            </div>
          ) : (
            <div className="space-y-1.5">
              <Label htmlFor={`${idPrefix}-cron`}>{t("Cron expression")}</Label>
              <Input id={`${idPrefix}-cron`} name="cronSchedule" value={edited.cronSchedule} className="font-mono" spellCheck={false} onChange={(event) => setField("cronSchedule", event.target.value)} />
              <p className="text-xs text-muted-foreground">
                {t("Minute, hour, day of the month, month, weekday. In the time zone of the schedule: %timezone%.", { replacements: { timezone: item?.timezone ?? "UTC" } })}
              </p>
            </div>
          )}
          {error !== null && <StatusCallout size="compact" tone="destructive" title={error} />}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={updateState.isLoading} onClick={onClose}>
              {t("Cancel")}
            </Button>
            <Button type="submit" data-slot="agent-schedule-edit-save" disabled={update === null || isTaskEmpty || isTimingEmpty || updateState.isLoading}>
              {updateState.isLoading ? t("Saving…") : t("Save", { context: "agent-schedule" })}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
};

/**
 * The agent's schedules as a table: where a schedule lives, its label and task, its timing (cron expression or
 * one-time moment, with its time zone), its state, the last and the next run and how the newest run ended. A row's
 * menu opens the runs, edits the schedule, pauses or resumes it, runs it now or deletes it; each entry shows only when
 * the schedule allows it now, and a delete or a run asks first. A schedule waiting for approval (`PENDING_APPROVAL`)
 * offers "Review and approve": its order in a dialog (`AgentScheduleOrderDraftPanel`), approved with the hash of what
 * is shown.
 */
export const AgentSchedulesPanel = ({
  api,
  placeKind,
  recordId,
  scope = "own",
  buildAccountHref,
  writesAllowed = true,
  linkComponent,
  buildConversationHref,
  describePlace,
  describeCronSchedule,
  describeRunPurpose,
  describePermission,
  agentName,
  viewerAccountId,
  selectedScheduleId,
  onSelectSchedule,
  title,
  className,
}: AgentSchedulesPanelProps) => {
  const { t } = useTranslate();
  const confirm = useConfirm();
  const listsEveryAccount = scope === "all";
  const query = api.useAgentSchedulesQuery(listsEveryAccount ? { placeKind, recordId, scope: "all" } : { placeKind, recordId });
  const [pauseSchedule] = api.usePauseAgentScheduleMutation();
  const [resumeSchedule] = api.useResumeAgentScheduleMutation();
  const [runScheduleNow] = api.useRunAgentScheduleNowMutation();
  const [deleteSchedule] = api.useDeleteAgentScheduleMutation();
  const [ownRunsScheduleId, setOwnRunsScheduleId] = useState<number | null>(null);
  const [editScheduleId, setEditScheduleId] = useState<number | null>(null);
  const [approvalScheduleId, setApprovalScheduleId] = useState<number | null>(null);
  const [busyScheduleId, setBusyScheduleId] = useState<number | null>(null);
  const items = useMemo(() => (query.data?.items == null ? null : wireElementsOf(query.data.items)), [query.data]);
  const runsScheduleId = selectedScheduleId !== undefined ? selectedScheduleId : ownRunsScheduleId;
  const selectRuns = (scheduleId: number | null) => {
    setOwnRunsScheduleId(scheduleId);
    onSelectSchedule?.(scheduleId);
  };
  const itemOf = (scheduleId: number | null) => (scheduleId === null ? null : ((items ?? []).find((item) => item.schedule.id === scheduleId) ?? null));

  const runAction = async (item: AgentScheduleListItem, action: () => Promise<unknown>, successText: string, failureText: string) => {
    setBusyScheduleId(item.schedule.id);
    try {
      await action();
      notify.success(successText);
    } catch (caught) {
      notify.error(normalizeDddError(caught, failureText).message);
    } finally {
      setBusyScheduleId(null);
    }
  };
  const pause = (item: AgentScheduleListItem) => runAction(item, () => pauseSchedule({ scheduleId: item.schedule.id }).unwrap(), t("The schedule was paused."), t("The schedule could not be paused."));
  const resume = (item: AgentScheduleListItem) => runAction(item, () => resumeSchedule({ scheduleId: item.schedule.id }).unwrap(), t("The schedule was resumed."), t("The schedule could not be resumed."));
  const runNow = async (item: AgentScheduleListItem) => {
    const isConfirmed = await confirm({
      title: t("Run “%label%” now?", { replacements: { label: item.label ?? "" } }),
      description: t("A run starts at once, beside the schedule's own occurrences. It costs what a run costs."),
      confirmLabel: t("Run now"),
    });
    if (isConfirmed) await runAction(item, () => runScheduleNow({ scheduleId: item.schedule.id }).unwrap(), t("The run was started."), t("The run could not be started."));
  };
  const remove = async (item: AgentScheduleListItem) => {
    const isConfirmed = await confirm({
      title: t("Delete “%label%”?", { replacements: { label: item.label ?? "" } }),
      description: t("A schedule that never ran is removed. One that ran is archived and its runs stay readable."),
      confirmLabel: t("Delete", { context: "agent-schedule" }),
      confirmVariant: "destructive",
    });
    if (isConfirmed) await runAction(item, () => deleteSchedule({ scheduleId: item.schedule.id }).unwrap(), t("The schedule was deleted."), t("The schedule could not be deleted."));
  };

  const heading = (
    <div className="px-3 pb-2">
      <h3 className="text-base font-semibold">{title ?? t("Schedules", { context: "agent-schedule" })}</h3>
      <p className="text-sm text-muted-foreground">
        {listsEveryAccount ? t("What the agent runs by itself for every account: recurring schedules and one-time tasks.") : t("What the agent runs by itself: recurring schedules and one-time tasks.")}
      </p>
    </div>
  );
  if (query.isLoading) return <Skeleton className={cn("h-72 w-full rounded-2xl", className)} />;
  if (query.isError || items === null) {
    return <StatusCallout tone="destructive" title={t("The schedules could not be loaded.")} description={query.isError ? normalizeDddError(query.error, "").message : undefined} className={className} />;
  }

  return (
    <Card data-slot="agent-schedules-panel" className={cn("gap-0 py-0", className)}>
      <CardContent className="px-2 py-4">
        {heading}
        {items.length === 0 ? (
          <div className="flex flex-col items-center gap-2 px-3 py-10 text-center">
            <CalendarClock aria-hidden className="size-6 text-muted-foreground" />
            <p className="text-sm text-muted-foreground">{t("No schedule yet.")}</p>
          </div>
        ) : (
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Schedule", { context: "agent-schedule" })}</TableHead>
                {listsEveryAccount && <TableHead className="px-3 text-xs text-muted-foreground">{t("Owner", { context: "agent-schedule" })}</TableHead>}
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Place", { context: "agent-schedule" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Timing", { context: "agent-schedule" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("State", { context: "agent-schedule" })}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Last run")}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Next run")}</TableHead>
                <TableHead className="px-3 text-xs text-muted-foreground">{t("Outcome of the newest run")}</TableHead>
                <TableHead className="w-10 px-2">
                  <span className="sr-only">{t("Actions", { context: "agent-schedule" })}</span>
                </TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {items.map((item) => {
                const { schedule } = item;
                const place = item.place ?? {};
                const placeText = describePlace?.(place) ?? (typeof place.name === "string" && place.name !== "" ? place.name : place.kind === "ACCOUNT" || place.kind === undefined ? t("Account level", { context: "agent-schedule" }) : place.kind === "SPACE" ? t("Space #%id%", { replacements: { id: String(place.agentSpaceId ?? "") } }) : place.kind);
                const newestRun = item.newestRun ?? null;
                const isBusy = busyScheduleId === schedule.id;
                const hasWriteAction = item.canBeEdited === true || item.canBePaused === true || item.canBeResumed === true || item.canRunNow === true;
                return (
                  <TableRow key={schedule.id} data-slot="agent-schedule-row" data-schedule={schedule.id} className={cn("hover:bg-transparent", isBusy && "opacity-60")}>
                    <TableCell className="max-w-64 px-3 py-2.5 align-top whitespace-normal">
                      <button
                        type="button"
                        onClick={() => selectRuns(schedule.id)}
                        className="block max-w-full rounded-sm text-left text-sm font-semibold break-words outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        {item.label !== undefined && item.label !== "" ? item.label : `#${schedule.id}`}
                      </button>
                      {typeof schedule.task === "string" && schedule.task !== "" && schedule.task !== item.label && <p className="line-clamp-2 text-xs text-muted-foreground">{schedule.task}</p>}
                    </TableCell>
                    {listsEveryAccount && (
                      <TableCell data-slot="agent-schedule-owner" className="max-w-40 min-w-32 px-3 py-2.5 align-top text-sm whitespace-normal">
                        {typeof item.ownerAccountId === "number" ? (
                          <AdminHrefLink href={buildAccountHref?.(item.ownerAccountId) ?? null} linkComponent={linkComponent}>
                            {typeof item.ownerAccountLabel === "string" && item.ownerAccountLabel !== "" ? item.ownerAccountLabel : `#${item.ownerAccountId}`}
                          </AdminHrefLink>
                        ) : (
                          "–"
                        )}
                      </TableCell>
                    )}
                    <TableCell className="max-w-40 px-3 py-2.5 align-top text-sm whitespace-normal">{placeText}</TableCell>
                    <TableCell className="max-w-56 min-w-44 px-3 py-2.5 align-top whitespace-normal">
                      <span className="flex items-start gap-1.5 text-sm">
                        {item.isOneTime === true ? <Zap aria-hidden className="mt-0.5 size-3.5 shrink-0 text-muted-foreground" /> : <Repeat aria-hidden className="mt-0.5 size-3.5 shrink-0 text-muted-foreground" />}
                        {item.isOneTime === true ? (
                          <span>{t("Once", { context: "agent-schedule" })}</span>
                        ) : (
                          <CronScheduleText expression={schedule.schedule ?? ""} describeCronSchedule={describeCronSchedule} />
                        )}
                      </span>
                      <span className="text-xs text-muted-foreground">{item.timezone ?? "UTC"}</span>
                    </TableCell>
                    <TableCell className="px-3 py-2.5 align-top">
                      <StatusBadge value={(schedule.status ?? null) as AgentScheduleStatus | null} map={AGENT_SCHEDULE_STATUS} />
                      {schedule.status === "PENDING_APPROVAL" && (
                        <Button type="button" variant="outline" size="xs" rounded="full" className="mt-1.5 flex" data-slot="agent-schedule-review" onClick={() => setApprovalScheduleId(schedule.id)}>
                          <ShieldCheck aria-hidden />
                          {t("Review and approve")}
                        </Button>
                      )}
                      {(schedule.failureStreak ?? 0) > 0 && (
                        <p className="mt-1 text-xs text-destructive">{t("{count, plural, one {# failed run in a row} other {# failed runs in a row}}", { count: schedule.failureStreak ?? 0 })}</p>
                      )}
                    </TableCell>
                    <TableCell className="px-3 py-2.5 align-top">
                      <DateCell value={schedule.lastFiredAt} />
                    </TableCell>
                    <TableCell className="px-3 py-2.5 align-top">
                      <DateCell value={schedule.status === "ACTIVE" ? (schedule.nextRunAt ?? (item.isOneTime === true ? schedule.oneTimeAt : null)) : null} />
                    </TableCell>
                    <TableCell className="max-w-56 px-3 py-2.5 align-top whitespace-normal">
                      {newestRun === null ? (
                        <span className="text-sm text-muted-foreground">{t("has not run")}</span>
                      ) : (
                        <>
                          <span className="flex flex-wrap items-center gap-2">
                            <StatusBadge value={newestRun.runState ?? null} map={AGENT_RUN_STATE} />
                            <AdminHrefLink href={buildConversationHref?.(newestRun.conversationId) ?? null} linkComponent={linkComponent} className="font-mono text-xs">
                              #{newestRun.conversationId}
                            </AdminHrefLink>
                          </span>
                          {typeof newestRun.outcomeExcerpt === "string" && newestRun.outcomeExcerpt !== "" && <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">{newestRun.outcomeExcerpt}</p>}
                        </>
                      )}
                    </TableCell>
                    <TableCell className="px-2 py-2.5 align-top">
                      <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                          <Button type="button" variant="ghost" size="icon-sm" rounded="full" disabled={isBusy} aria-label={t("Actions of “%label%”", { replacements: { label: item.label ?? String(schedule.id) } })}>
                            <MoreHorizontal aria-hidden />
                          </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" data-slot="agent-schedule-menu">
                          <DropdownMenuItem onSelect={() => selectRuns(schedule.id)}>
                            <History aria-hidden />
                            {t("Runs", { context: "agent-schedule" })}
                          </DropdownMenuItem>
                          {schedule.status === "PENDING_APPROVAL" && (
                            <DropdownMenuItem onSelect={() => setApprovalScheduleId(schedule.id)}>
                              <ShieldCheck aria-hidden />
                              {t("Review and approve")}
                            </DropdownMenuItem>
                          )}
                          {hasWriteAction && <DropdownMenuSeparator />}
                          {item.canBeEdited === true && (
                            <DropdownMenuItem disabled={!writesAllowed} onSelect={() => setEditScheduleId(schedule.id)}>
                              <Pencil aria-hidden />
                              {t("Edit", { context: "agent-schedule" })}
                            </DropdownMenuItem>
                          )}
                          {item.canBePaused === true && (
                            <DropdownMenuItem disabled={!writesAllowed} onSelect={() => void pause(item)}>
                              <Pause aria-hidden />
                              {t("Pause", { context: "agent-schedule" })}
                            </DropdownMenuItem>
                          )}
                          {item.canBeResumed === true && (
                            <DropdownMenuItem disabled={!writesAllowed} onSelect={() => void resume(item)}>
                              <Play aria-hidden />
                              {t("Resume", { context: "agent-schedule" })}
                            </DropdownMenuItem>
                          )}
                          {item.canRunNow === true && (
                            <DropdownMenuItem disabled={!writesAllowed} onSelect={() => void runNow(item)}>
                              <Zap aria-hidden />
                              {t("Run now")}
                            </DropdownMenuItem>
                          )}
                          <DropdownMenuSeparator />
                          <DropdownMenuItem variant="destructive" disabled={!writesAllowed} onSelect={() => void remove(item)}>
                            <Trash2 aria-hidden />
                            {t("Delete", { context: "agent-schedule" })}
                          </DropdownMenuItem>
                        </DropdownMenuContent>
                      </DropdownMenu>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        )}
      </CardContent>
      <ScheduleRunsDrawer api={api} item={itemOf(runsScheduleId ?? null)} onClose={() => selectRuns(null)} linkComponent={linkComponent} buildConversationHref={buildConversationHref} />
      <ScheduleEditDialog api={api} item={itemOf(editScheduleId)} onClose={() => setEditScheduleId(null)} />
      <ScheduleApprovalDialog
        api={api}
        item={itemOf(approvalScheduleId)}
        onClose={() => setApprovalScheduleId(null)}
        writesAllowed={writesAllowed}
        viewerAccountId={viewerAccountId}
        describeCronSchedule={describeCronSchedule}
        describeRunPurpose={describeRunPurpose}
        describePermission={describePermission}
        agentName={agentName}
      />
    </Card>
  );
};
