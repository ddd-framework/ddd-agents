import type { ConversationTraceNotableIssue } from "../../contract/conversation-trace";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { formatIcuPluralMessage } from "./icu-plural";
import { wordsOfOutcomeKey } from "./outcome-key-words";
import styles from "./trace-steps.module.scss";

// "Notable in this round" in the owner's own chat: the same rule-based issues the
// analysis view shows per round, as one quiet line under the round's steps. Read from the round's summary of the trace,
// which carries them from level STEPS on; at RESULT the summary has none and the line stays away. No model call.

/** The context of the notable-issue texts: the analysis view asks the same keys in it, so one translation serves both. */
export const NOTABLE_ISSUE_TEXT_CONTEXT = "agent-notable-issue";

/**
 * A counted issue text: the ICU plural key the analysis view translates (`{count, plural, one {…} other {…}}`), asked
 * in {@link NOTABLE_ISSUE_TEXT_CONTEXT} through the app's translate, then the branch for the count picked here.
 */
const translateCounted = (icuKey: string, count: number, formatNumber: (value: number) => string, locale: string | undefined, replacements: Record<string, string | number> = {}): string => {
  const formattedCount = formatNumber(count);
  return formatIcuPluralMessage(translateText(icuKey, { ...replacements, count: formattedCount }, NOTABLE_ISSUE_TEXT_CONTEXT), count, locale, formattedCount);
};

/** The subject of an attempt group ("Logo"): its label, else the tool's text for its key, else the key in words. */
const describeIssueSubject = (issue: ConversationTraceNotableIssue): string | null => {
  if (issue.subjectLabel) return issue.subjectLabel;
  const key = issue.subjectKey ?? (issue.attemptKey ? (issue.attemptKey.split("@")[0] ?? "") : "");
  if (key === "") return null;
  const translated = translateText(key, undefined, "agent-outcome-subject");
  return translated !== key && translated.trim() !== "" ? translated : wordsOfOutcomeKey(key);
};

/** One notable issue in words ("3 attempts for Logo without a result", "A step held the round for 3:31 min"). */
export const describeTurnNotableIssue = (
  issue: ConversationTraceNotableIssue,
  formatDuration: (milliseconds: number) => string,
  formatNumber: (value: number) => string,
  locale?: string,
): string => {
  const count = Math.max(1, issue.count);
  switch (issue.kind) {
    case "ATTEMPTS_WITHOUT_SUCCESS": {
      const subject = describeIssueSubject(issue);
      return subject === null
        ? translateCounted(textKey("{count, plural, one {# attempt without a result} other {# attempts without a result}}", "agent-notable-issue"), count, formatNumber, locale)
        : translateCounted(textKey("{count, plural, one {# attempt for %subject% without a result} other {# attempts for %subject% without a result}}", "agent-notable-issue"), count, formatNumber, locale, { subject });
    }
    case "OVER_DETACH_WINDOW":
      return translateText("A step held the round for %duration%", { duration: formatDuration(issue.valueMs ?? 0) }, NOTABLE_ISSUE_TEXT_CONTEXT);
    case "FILES_NOT_RELEASED":
      return translateCounted(textKey("{count, plural, one {# file in the malware scan} other {# files in the malware scan}}", "agent-notable-issue"), count, formatNumber, locale);
    case "STEP_FAILED":
    default:
      return translateCounted(textKey("{count, plural, one {# step failed} other {# steps failed}}", "agent-notable-issue"), count, formatNumber, locale);
  }
};

/**
 * The issues of a round as the line shows them: an issue the round lists twice (same kind, step and attempt) once, and
 * every failed step in ONE issue that counts the distinct steps ("2 steps failed", never "1 step failed · 1 step
 * failed"), at the place of the first.
 */
export const mergeTurnNotableIssues = (issues: readonly ConversationTraceNotableIssue[]): ConversationTraceNotableIssue[] => {
  const mergedIssues: ConversationTraceNotableIssue[] = [];
  const seenIssueKeys = new Set<string>();
  const failedStepIds = new Set<string>();
  let failedStepIssue: ConversationTraceNotableIssue | null = null;
  let failedStepsWithoutId = 0;
  for (const issue of issues) {
    if (issue.kind === "STEP_FAILED") {
      if (issue.stepId !== null && issue.stepId !== "") failedStepIds.add(issue.stepId);
      else failedStepsWithoutId += Math.max(1, issue.count);
      if (failedStepIssue === null) {
        failedStepIssue = { ...issue };
        mergedIssues.push(failedStepIssue);
      }
      continue;
    }
    const issueKey = [issue.kind, issue.turnNumber ?? "", issue.stepId ?? "", issue.attemptKey ?? ""].join("|");
    if (seenIssueKeys.has(issueKey)) continue;
    seenIssueKeys.add(issueKey);
    mergedIssues.push(issue);
  }
  if (failedStepIssue !== null) failedStepIssue.count = Math.max(1, failedStepIds.size + failedStepsWithoutId);
  return mergedIssues;
};

export interface TurnNotableLineProps {
  issues: readonly ConversationTraceNotableIssue[] | null | undefined;
  formatDuration: (milliseconds: number) => string;
  formatNumber: (value: number) => string;
  /** The locale whose plural rules pick a counted text's form (undefined: the runtime's). */
  locale?: string;
}

/** The quiet line of a round's notable issues in the chat; nothing without any. */
export const TurnNotableLine = ({ issues, formatDuration, formatNumber, locale }: TurnNotableLineProps) => {
  if (!issues || issues.length === 0) return null;
  return (
    <p className={styles.notableLine} data-testid="trace-turn-notable">
      <Icon name="warning" pixelSize={13} />
      <span>
        <span className={styles.notableLineLead}>{translateText("Notable in this round:")}</span>{" "}
        {mergeTurnNotableIssues(issues)
          .map((issue) => describeTurnNotableIssue(issue, formatDuration, formatNumber, locale))
          .join(" · ")}
      </span>
    </p>
  );
};
