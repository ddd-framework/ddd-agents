import type { ConversationTraceNotableIssue } from "../../contract/conversation-trace";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { wordsOfOutcomeKey } from "./outcome-key-words";
import styles from "./trace-steps.module.scss";

// "Notable in this round" in the owner's own chat: the same rule-based issues the
// analysis view shows per round, as one quiet line under the round's steps. Read from the round's summary of the trace,
// which carries them from level STEPS on; at RESULT the summary has none and the line stays away. No model call.

/** The texts of the counted issues, asked with the plural category as context (`one` / `other`), like the trace's counts. */
const translateCounted = (count: number, one: string, other: string, replacements: Record<string, string | number>): string =>
  count === 1 ? translateText(one, replacements, "one") : translateText(other, replacements, "other");

/** The subject of an attempt group ("Logo"): its label, else the tool's text for its key, else the key in words. */
const describeIssueSubject = (issue: ConversationTraceNotableIssue): string | null => {
  if (issue.subjectLabel) return issue.subjectLabel;
  const key = issue.subjectKey ?? (issue.attemptKey ? (issue.attemptKey.split("@")[0] ?? "") : "");
  if (key === "") return null;
  const translated = translateText(key, undefined, "agent-outcome-subject");
  return translated !== key && translated.trim() !== "" ? translated : wordsOfOutcomeKey(key);
};

/** One notable issue in words ("3 attempts for Logo without a result", "A step held the round for 3:31 min"). */
export const describeTurnNotableIssue = (issue: ConversationTraceNotableIssue, formatDuration: (milliseconds: number) => string, formatNumber: (value: number) => string): string => {
  const count = Math.max(1, issue.count);
  const replacements = { count: formatNumber(count) };
  switch (issue.kind) {
    case "ATTEMPTS_WITHOUT_SUCCESS": {
      const subject = describeIssueSubject(issue);
      return subject === null
        ? translateCounted(count, "%count% attempt without a result", "%count% attempts without a result", replacements)
        : translateCounted(count, "%count% attempt for %subject% without a result", "%count% attempts for %subject% without a result", { ...replacements, subject });
    }
    case "OVER_DETACH_WINDOW":
      return translateText("A step held the round for %duration%", { duration: formatDuration(issue.valueMs ?? 0) });
    case "FILES_NOT_RELEASED":
      return translateCounted(count, "%count% file in the malware scan", "%count% files in the malware scan", replacements);
    case "STEP_FAILED":
    default:
      return translateCounted(count, "%count% step failed", "%count% steps failed", replacements);
  }
};

export interface TurnNotableLineProps {
  issues: readonly ConversationTraceNotableIssue[] | null | undefined;
  formatDuration: (milliseconds: number) => string;
  formatNumber: (value: number) => string;
}

/** The quiet line of a round's notable issues in the chat; nothing without any. */
export const TurnNotableLine = ({ issues, formatDuration, formatNumber }: TurnNotableLineProps) => {
  if (!issues || issues.length === 0) return null;
  return (
    <p className={styles.notableLine} data-testid="trace-turn-notable">
      <Icon name="warning" pixelSize={13} />
      <span>
        <span className={styles.notableLineLead}>{translateText("Notable in this round:")}</span>{" "}
        {issues.map((issue) => describeTurnNotableIssue(issue, formatDuration, formatNumber)).join(" · ")}
      </span>
    </p>
  );
};
