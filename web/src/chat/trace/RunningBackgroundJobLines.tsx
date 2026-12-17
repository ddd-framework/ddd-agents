import { useState } from "react";
import type { ConversationBackgroundJob, ConversationBackgroundJobStop } from "../../contract/conversation";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { formatTraceClock, readTraceMoment } from "./trace-format";
import { useTraceNow } from "./trace-parts";
import styles from "./trace-steps.module.scss";

export interface RunningBackgroundJobLinesProps {
  /** The jobs whose end is not reported yet, oldest first; nothing is rendered without one. */
  backgroundJobs: ConversationBackgroundJob[];
  /** Stops one job; without it no Stop button. The lines read again through `onStopped` once the call settled. */
  onStop?: (backgroundJobId: number) => Promise<ConversationBackgroundJobStop>;
  /** Called after every stop call, accepted or not: the chat reads the activity again at once. */
  onStopped?: () => void;
  /** The chat is the compact side panel. */
  isCompact?: boolean;
  className?: string;
}

/** What a job's line says after its label: the clock of its run, or the time until a wake-up rings. */
const describeJobTime = (backgroundJob: ConversationBackgroundJob, now: number): string | null => {
  const dueAt = readTraceMoment(backgroundJob.dueAt);
  if (dueAt !== null && dueAt > now) {
    return translateText("rings in %time%", { time: formatTraceClock(dueAt - now) });
  }
  const startedAt = readTraceMoment(backgroundJob.startedAt);
  return startedAt !== null ? formatTraceClock(now - startedAt) : null;
};

/**
 * The background jobs of the conversation that still run beside the turns (a command after the detach window, a
 * wake-up the agent set): one status line each, as the running turn's own line looks — a spinner, the job's label
 * and its clock (a wake-up: the time until it rings), the hint when the job waits for the host, the progress its work
 * reports (`liveNote` of a running job, e.g. a background copy's "12 of 45 files done …") below the label, and a Stop
 * for that job alone. A stopped job's end reaches the agent in its next turn; the turn's Stop stays the stop of everything.
 * The owner reads a job by its label (which carries the provider's own reference, e.g. a download's `dl-38`), never
 * by the row's number; the number stays only in `data-background-job-id` and in the trace's step facts.
 */
export const RunningBackgroundJobLines = (props: RunningBackgroundJobLinesProps) => {
  const { backgroundJobs, onStop, onStopped, isCompact = false, className } = props;
  const now = useTraceNow(backgroundJobs.length > 0);
  const [stoppingJobIds, setStoppingJobIds] = useState<readonly number[]>([]);
  if (backgroundJobs.length === 0) return null;

  const handleStop = async (backgroundJobId: number) => {
    if (!onStop) return;
    setStoppingJobIds((jobIds) => [...jobIds, backgroundJobId]);
    try {
      await onStop(backgroundJobId);
    } catch {
      // The stop was not accepted: the button is there again and the job runs on.
    } finally {
      setStoppingJobIds((jobIds) => jobIds.filter((jobId) => jobId !== backgroundJobId));
      onStopped?.();
    }
  };

  return (
    <div
      className={classNames(styles.turnTrace, isCompact && styles.turnTraceCompact, className)}
      role="group"
      aria-label={translateText("Background jobs")}
      data-testid="running-background-jobs"
    >
      {backgroundJobs.map((backgroundJob) => {
        const isWaitingForHost = backgroundJob.liveStatus === "WAITING_FOR_HOST";
        const isStopping = stoppingJobIds.includes(backgroundJob.id);
        const jobTime = describeJobTime(backgroundJob, now);
        const jobName = backgroundJob.label || translateText("Background job");
        // the progress a job's work reports on its line (a background copy: "12 of 45 files done …"); data, never translated
        const progressNote = !isWaitingForHost && backgroundJob.liveStatus === "RUNNING" ? (backgroundJob.liveNote ?? "").trim() : "";
        return (
          <div
            key={backgroundJob.id}
            className={styles.statusLine}
            data-testid="running-background-job"
            data-background-job-id={backgroundJob.id}
            data-live-status={backgroundJob.liveStatus ?? undefined}
          >
            <span className={classNames(styles.spinner, isWaitingForHost && styles.spinnerWaiting)} aria-hidden />
            {/* the label gives way on a narrow screen, the clock stays whole (otherwise at 390 px the clock was cut off
                behind the label); the separator before it is drawn by the style, so it never opens a line when it
                wraps below the label */}
            <span className={styles.jobStatusText} title={backgroundJob.label}>
              <span className={styles.jobStatusParts}>
                <span className={classNames(styles.statusWord, styles.jobLabel)}>{jobName}</span>
                {[isStopping ? translateText("Stopping…") : jobTime]
                  .filter((part): part is string => part !== null)
                  .map((part) => (
                    <span key={part === jobTime ? "time" : part} className={styles.jobMeta} data-testid="running-background-job-meta">
                      {part}
                    </span>
                  ))}
              </span>
              {progressNote !== "" ? (
                <span className={styles.jobProgress} title={progressNote} data-testid="running-background-job-progress">
                  {progressNote}
                </span>
              ) : null}
            </span>
            {isWaitingForHost ? (
              <span className={classNames(styles.badge, styles.badgeWarning)} title={backgroundJob.liveNote ?? undefined} data-testid="background-job-waiting-for-host">
                {translateText("waits for the host")}
              </span>
            ) : null}
            <span className={styles.metaGrow} />
            {onStop ? (
              <button
                type="button"
                className={styles.stopButton}
                disabled={isStopping}
                aria-label={translateText("Stop the background job %name%", { name: jobName })}
                onClick={() => void handleStop(backgroundJob.id)}
              >
                <span className={styles.stopSquare} aria-hidden />
                {translateText("Stop")}
              </button>
            ) : null}
          </div>
        );
      })}
    </div>
  );
};
