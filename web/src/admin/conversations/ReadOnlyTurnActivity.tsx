import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { Tag } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Check, Loader2, X } from "lucide-react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { type ActivityElement, visibleActivityElements } from "../../chat/controller/merge-activity-elements";
import { useConversationActivity } from "../../chat/controller/use-conversation-activity";
import { formatTraceClock, readTraceMoment } from "../../chat/trace/trace-format";
import { useTraceNow } from "../../chat/trace/trace-parts";
import type { ConversationBackgroundJob } from "../../contract/conversation";
import { describeBackgroundJob } from "./background-job-words";
import { LiveDot } from "./inspect-parts";

export interface ReadOnlyTurnActivityProps {
  /** The read-only client of the view: its `getConversationActivity` reads the reader's own route (no narrator call). */
  client: AgentsConversationClient;
  conversationId: number;
  /** The run status as the view knows it: `running` while a turn runs, `idle` / `failed` once it ended. */
  runStatus: string | null;
  /** Grows with every change signal the view acts on: each step asks for the lines again (throttled). */
  signalVersion: number;
  /** The agent's name in the head line ("Nova is working"). */
  agentName: string;
  /** When the running turn started (server time): the clock of the head line counts from it. */
  startedAt?: string | null;
  className?: string;
}

const StateIcon = ({ state }: { state: ActivityElement["state"] }) =>
  state === "finished" ? (
    <Check className="size-3.5 shrink-0 text-success" aria-hidden />
  ) : state === "failed" ? (
    <X className="size-3.5 shrink-0 text-destructive" aria-hidden />
  ) : (
    <Loader2 className="size-3.5 shrink-0 animate-spin text-info motion-reduce:animate-none" aria-hidden />
  );

const BackgroundJobLine = ({ backgroundJob, now }: { backgroundJob: ConversationBackgroundJob; now: number }) => {
  const { t } = useTranslate();
  const startedAt = readTraceMoment(backgroundJob.startedAt);
  const dueAt = readTraceMoment(backgroundJob.dueAt);
  const time =
    dueAt !== null && dueAt > now
      ? t("rings in %time%", { context: "agent-read-only-activity", replacements: { time: formatTraceClock(dueAt - now) } })
      : startedAt !== null
        ? t("running for %time%", { context: "agent-read-only-activity", replacements: { time: formatTraceClock(now - startedAt) } })
        : null;
  return (
    <li className="flex min-w-0 items-start gap-2" data-testid="agent-read-only-activity-job">
      <Loader2 className="mt-0.5 size-3.5 shrink-0 animate-spin text-info motion-reduce:animate-none" aria-hidden />
      <span className="min-w-0 flex-1 break-words">
        {/* the job by its kind in the reader's language, never by its number; the stored label is the provider's text */}
        <span className="font-semibold" title={backgroundJob.label || undefined}>
          {describeBackgroundJob({ kind: backgroundJob.kind, toolName: null, label: backgroundJob.label }, (text, options) => t(text, options))}
        </span>
        <span className="text-muted-foreground">
          {time !== null ? ` · ${time}` : ""}
          {backgroundJob.liveStatus === "WAITING_FOR_HOST" ? ` · ${t("waits for the host", { context: "agent-read-only-activity" })}` : ""}
        </span>
        {backgroundJob.liveNote ? <span className="block text-xs text-muted-foreground">{backgroundJob.liveNote}</span> : null}
      </span>
      <Tag size="sm">{t("Job", { context: "agent-read-only-activity" })}</Tag>
    </li>
  );
};

const ActivityBody = ({ conversationId, runStatus, signalVersion, agentName, startedAt, className }: Omit<ReadOnlyTurnActivityProps, "client">) => {
  const { t } = useTranslate();
  const { elements, running, runningBackgroundJobs } = useConversationActivity({ conversationId, runStatus, signalVersion, enabled: conversationId > 0 });
  const isRunning = running || runStatus === "running";
  const now = useTraceNow(isRunning || runningBackgroundJobs.length > 0);
  /*
   * What one step line says: the sentence the owner's chat told (in the owner's language), else a localized frame
   * around the tool's name in words ("Tool: find worlds"); the package has no localized label per tool, and the tool's
   * name is data, never a sentence of the interface.
   */
  const describeActivityElement = (element: ActivityElement): string | null => {
    if (element.line) return element.line;
    if (element.kind === "turnStart") return null;
    if (element.kind === "delegation") {
      return t("{count, plural, one {# helper started} other {# helpers started}}", { context: "agent-read-only-activity", count: element.childCount ?? 1 });
    }
    return element.stepName ? t("Tool: %name%", { context: "agent-read-only-activity", replacements: { name: element.stepName } }) : null;
  };
  const lines = visibleActivityElements(elements)
    .map((element) => ({ element, text: describeActivityElement(element) }))
    .filter((line): line is { element: ActivityElement; text: string } => line.text !== null);
  if (!isRunning && runningBackgroundJobs.length === 0) return null;
  const started = readTraceMoment(startedAt);
  return (
    <div className={cn("flex flex-col gap-2 rounded-lg border border-dashed px-3 py-2.5 text-sm", className)} aria-live="polite" data-testid="agent-read-only-activity">
      {isRunning ? (
        <p className="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
          <LiveDot label={t("A turn runs right now")} />
          <span className="font-semibold">{t("%agentName% is working", { context: "agent-read-only-activity", replacements: { agentName } })}</span>
          {started !== null ? (
            <span className="text-muted-foreground tabular-nums">
              · {t("running for %time%", { context: "agent-read-only-activity", replacements: { time: formatTraceClock(now - started) } })}
            </span>
          ) : null}
        </p>
      ) : null}
      {lines.length > 0 || runningBackgroundJobs.length > 0 ? (
        <ul className="flex flex-col gap-1.5">
          {lines.map(({ element, text }) => (
            <li key={element.toolCallMessageId} className={cn("flex min-w-0 items-start gap-2", element.state === "finished" && "text-muted-foreground")} data-state={element.state ?? undefined}>
              <span className="mt-0.5">
                <StateIcon state={element.state} />
              </span>
              <span className="min-w-0 flex-1 break-words">
                {text}
                {element.state === "running" || element.state === "queued" ? " …" : ""}
              </span>
            </li>
          ))}
          {runningBackgroundJobs.map((backgroundJob) => (
            <BackgroundJobLine key={backgroundJob.id} backgroundJob={backgroundJob} now={now} />
          ))}
        </ul>
      ) : null}
    </div>
  );
};

/**
 * What a running turn is doing, for a reader who only looks (the inspection, the transcript of a chat connection):
 * "Nova is working · running for 0:42", the turn's step lines as they come (the sentence the owner's chat told, else
 * the step in words — the read never asks the narrator, so looking costs no model call) and the background jobs whose
 * end is not reported yet, each with its clock. No Stop: the reader only looks. Nothing renders while no turn runs and
 * no job is open.
 */
export const ReadOnlyTurnActivity = ({ client, ...props }: ReadOnlyTurnActivityProps) => (
  <AgentsConversationClientProvider client={client}>
    <ActivityBody {...props} />
  </AgentsConversationClientProvider>
);
