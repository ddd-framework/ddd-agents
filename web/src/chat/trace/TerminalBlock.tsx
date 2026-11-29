import { useState } from "react";
import { classNames } from "../../provider/class-names";
import { translateText } from "../../provider/environment";
import { describeShowMoreLines } from "./trace-counts";
import { useTraceFormat } from "./trace-format";
import type { TraceTerminal } from "./trace-types";
import styles from "./trace-files.module.scss";

export interface TerminalBlockProps extends TraceTerminal {
  /** The command still runs: the exit chip says so. */
  isRunning?: boolean;
  /** Lines of each output shown before "Show n more lines". Default 12, 8 in the narrow variant. */
  maxLines?: number;
  /** The narrow variant (a floating panel): no working directory in the head. */
  isNarrow?: boolean;
  className?: string;
}

/** The lines of an output without the empty line a trailing line break leaves. */
const splitOutputLines = (output: string | null | undefined): string[] => {
  if (!output) return [];
  const lines = output.replace(/\r\n/g, "\n").split("\n");
  if (lines[lines.length - 1] === "") lines.pop();
  return lines;
};

/**
 * A shell command of the agent as a terminal: the command after a `$` with its working directory, duration and exit
 * chip (green for 0, red otherwise), the output in monospaced text, the error output coloured, and "Show n more
 * lines" for an output longer than `maxLines`.
 */
export const TerminalBlock = (props: TerminalBlockProps) => {
  const {
    command,
    cwd,
    exitCode,
    durationMs,
    output,
    errorOutput,
    isTruncated = false,
    isBackground = false,
    timedOut = false,
    isRunning = false,
    isNarrow = false,
    maxLines = isNarrow ? 8 : 12,
    className,
  } = props;
  const format = useTraceFormat();
  const [isExpanded, setIsExpanded] = useState(false);
  const outputLines = splitOutputLines(output);
  const errorLines = splitOutputLines(errorOutput);
  const hiddenLineCount = Math.max(0, outputLines.length - maxLines) + Math.max(0, errorLines.length - maxLines);
  const shownOutputLines = isExpanded ? outputLines : outputLines.slice(0, maxLines);
  const shownErrorLines = isExpanded ? errorLines : errorLines.slice(0, maxLines);

  const exitChip = timedOut ? (
    <span className={classNames(styles.exit, styles.exitBad, styles.terminalSans)}>{translateText("timed out")}</span>
  ) : exitCode != null ? (
    <span className={classNames(styles.exit, exitCode === 0 ? styles.exitOk : styles.exitBad, styles.terminalSans)} data-testid="trace-terminal-exit">
      {translateText("exit %code%", { code: exitCode })}
    </span>
  ) : isRunning || isBackground ? (
    <span className={classNames(styles.exit, styles.exitRunning, styles.terminalSans)}>
      {isBackground ? translateText("in the background") : translateText("running")}
    </span>
  ) : null;

  return (
    <div className={classNames(styles.terminal, className)} data-testid="trace-terminal" data-narrow={isNarrow || undefined}>
      <div className={styles.terminalHead}>
        <span className={styles.prompt} aria-hidden>
          $
        </span>
        <span className={styles.command}>{command ?? ""}</span>
        <span className={styles.terminalMeta}>
          {!isNarrow && cwd ? (
            <span className={styles.cwd} title={cwd}>
              {cwd}
            </span>
          ) : null}
          {durationMs != null ? <span className={styles.terminalSans}>{format.duration(durationMs)}</span> : null}
          {exitChip}
        </span>
      </div>
      {shownOutputLines.length > 0 ? <pre className={styles.output}>{shownOutputLines.join("\n")}</pre> : null}
      {shownErrorLines.length > 0 ? (
        <pre className={classNames(styles.output, shownOutputLines.length > 0 && styles.outputError, styles.outputErrorColour)} data-testid="trace-terminal-error">
          {shownErrorLines.join("\n")}
        </pre>
      ) : null}
      {hiddenLineCount > 0 ? (
        <button type="button" className={classNames(styles.terminalMore, styles.terminalSans)} aria-expanded={isExpanded} onClick={() => setIsExpanded(!isExpanded)}>
          {isExpanded
            ? translateText("Show fewer lines")
            : describeShowMoreLines(hiddenLineCount, format)}
        </button>
      ) : null}
      {isTruncated ? (
        <div className={classNames(styles.terminalNote, styles.terminalSans)}>{translateText("The output was shortened when it was recorded.")}</div>
      ) : null}
    </div>
  );
};
