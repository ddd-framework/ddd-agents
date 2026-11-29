import type { ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { formatTraceClock, readTraceMoment, useTraceFormat } from "./trace-format";
import { readTraceStateLabel, TraceStateIcon, useTraceNow } from "./trace-parts";
import type { TraceStepState } from "./trace-types";
import styles from "./trace-agents.module.scss";

export type BackgroundTaskType = "subAgent" | "schedule" | "command" | "call";

export interface BackgroundTask {
  key: string;
  type: BackgroundTaskType;
  /** What runs ("#2 Check the BARMER price list", a command, a schedule's name); data, never translated. */
  title: string;
  /** A quiet second line ("every Monday 08:00", a working directory). */
  detail?: string | null;
  state: TraceStepState;
  /** When the task started (a server date-time); a running task's clock ticks from it. */
  startedAt?: string | null;
  /** How long a finished task ran. */
  durationMs?: number | null;
  /** The badge's words when the host names the type itself. */
  typeLabel?: string | null;
  /** The conversation of a sub-agent, for a host that opens it. */
  childConversationId?: number | null;
}

export interface BackgroundTasksListProps {
  tasks: BackgroundTask[];
  /** The list's title. Default: "Background tasks". */
  title?: string | null;
  /** Opens a task (its conversation, its output); with it every row is a button. */
  onOpenTask?: (task: BackgroundTask) => void;
  /** Controls on the right of the head. */
  headerActions?: ReactNode;
  className?: string;
}

const TYPE_LABELS: Readonly<Record<BackgroundTaskType, () => string>> = {
  subAgent: () => translateText("Sub-agent"),
  // The noun; the bare key is the verb of a host's button.
  schedule: () => translateText("Schedule", undefined, "task-type"),
  command: () => translateText("Command"),
  call: () => translateText("Call"),
};

/**
 * What a conversation has running beside its turn: sub-agents, schedules, shell commands in the background and calls,
 * one row each with its state, its duration (a clock while it runs) and a badge for its type.
 */
export const BackgroundTasksList = (props: BackgroundTasksListProps) => {
  const { tasks, title, onOpenTask, headerActions, className } = props;
  const format = useTraceFormat();
  const runningCount = tasks.filter((task) => task.state === "running").length;
  const now = useTraceNow(runningCount > 0);

  const describeTime = (task: BackgroundTask): string => {
    const startedAt = readTraceMoment(task.startedAt);
    if (task.state === "running" && startedAt !== null) return formatTraceClock(now - startedAt);
    if (task.durationMs != null) return format.duration(task.durationMs);
    return readTraceStateLabel(task.state);
  };

  return (
    <div className={classNames(styles.tasks, className)} data-testid="trace-background-tasks">
      <div className={styles.tasksHead}>
        <span className={styles.tasksTitle}>{title || translateText("Background tasks")}</span>
        {runningCount > 0 ? <span className={styles.quiet}>{translateText("%count% running", { count: format.number(runningCount) })}</span> : null}
        {headerActions}
      </div>
      {tasks.length === 0 ? (
        <div className={styles.tasksEmpty}>{translateText("Nothing runs in the background.")}</div>
      ) : (
        <ul className={styles.tasksList}>
          {tasks.map((task) => {
            const content = (
              <>
                <span className={styles.taskState}>
                  <TraceStateIcon state={task.state} />
                </span>
                <span className={styles.taskTexts}>
                  <span className={styles.taskTitle} title={task.title}>
                    {task.title}
                  </span>
                  {task.detail ? (
                    <span className={styles.taskDetail} title={task.detail}>
                      {task.detail}
                    </span>
                  ) : null}
                </span>
                <span className={styles.weight}>{describeTime(task)}</span>
                <span className={styles.taskType}>{task.typeLabel || TYPE_LABELS[task.type]()}</span>
              </>
            );
            return (
              <li key={task.key} data-task-state={task.state} data-task-type={task.type}>
                {onOpenTask ? (
                  <button type="button" className={classNames(styles.task, styles.taskInteractive)} onClick={() => onOpenTask(task)}>
                    {content}
                  </button>
                ) : (
                  <div className={styles.task}>{content}</div>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
};
