import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import type {
  ConversationToolCallOutcome,
  ConversationToolCallOutcomeCount,
  ConversationToolCallOutcomeIssue,
  ConversationToolCallOutcomeNote,
  ConversationToolCallOutcomeStatus,
  ConversationTraceNotableIssue,
  ConversationTurnOutcomeState,
} from "../../contract/conversation-trace";
import type { AgentInspectStep } from "./agent-inspect-types";
import { wordsOfOutcomeKey } from "../../chat/trace/outcome-key-words";

// The words of a tool call's outcome: the sentence of a step row is composed here from the typed
// facts the tool reported, never written by a model. The keys of an outcome (action, unit, reason, subject, note,
// order label, phase) ship with the tool's package and are translated by the host like every other text of the
// package; a key the host has no text for reads as its words ("web.pageSaved" → "Page saved"), a reason the package
// knows by its English words. Pure: the translation comes in as a function, so the sentences are covered by tests.

/** The options of a translation as the admin UI's `t` takes them. */
export interface OutcomeTranslateOptions {
  context?: string;
  replacements?: Record<string, string | number>;
  count?: number;
}

/** The admin UI's `t`: the text in the active language, the key itself when no translation exists. */
export type OutcomeTranslate = (text: string, options?: OutcomeTranslateOptions) => string;

export const AGENT_OUTCOME_ACTION_CONTEXT = "agent-outcome-action";
export const AGENT_OUTCOME_UNIT_CONTEXT = "agent-outcome-unit";
export const AGENT_OUTCOME_REASON_CONTEXT = "agent-outcome-reason";
export const AGENT_OUTCOME_SUBJECT_CONTEXT = "agent-outcome-subject";
export const AGENT_OUTCOME_NOTE_CONTEXT = "agent-outcome-note";
export const AGENT_OUTCOME_FACT_CONTEXT = "agent-outcome-fact";
export const AGENT_OUTCOME_PHASE_CONTEXT = "agent-outcome-phase";
export const AGENT_OUTCOME_STATUS_CONTEXT = "agent-outcome-status";
export const AGENT_TURN_OUTCOME_STATE_CONTEXT = "agent-round-outcome";
export const AGENT_NOTABLE_ISSUE_CONTEXT = "agent-notable-issue";

/** How a call ended as a chip; `DONE` gets none. */
export const AGENT_OUTCOME_STATUS: Readonly<Record<ConversationToolCallOutcomeStatus, { label: string; tone: "success" | "warning" | "danger" | "neutral" }>> = {
  DONE: { label: m("Done", { context: "agent-outcome-status" }), tone: "success" },
  PARTIAL: { label: m("Partly", { context: "agent-outcome-status" }), tone: "warning" },
  NOTHING: { label: m("No result", { context: "agent-outcome-status" }), tone: "warning" },
  FAILED: { label: m("Failed", { context: "agent-outcome-status" }), tone: "danger" },
  STOPPED: { label: m("Stopped", { context: "agent-outcome-status" }), tone: "neutral" },
};

/** How a round ended, as the badge of its summary. */
export const AGENT_TURN_OUTCOME_STATE: Readonly<Record<ConversationTurnOutcomeState, { label: string; tone: "success" | "warning" | "danger" | "neutral" | "info" }>> = {
  ANSWERED: { label: m("Answered", { context: "agent-round-outcome" }), tone: "success" },
  STOPPED: { label: m("Stopped", { context: "agent-round-outcome" }), tone: "neutral" },
  CANCELLED: { label: m("Cancelled", { context: "agent-round-outcome" }), tone: "neutral" },
  FAILED: { label: m("Error", { context: "agent-round-outcome" }), tone: "danger" },
  AWAITING_APPROVAL: { label: m("Waits for approval", { context: "agent-round-outcome" }), tone: "warning" },
  RUNNING: { label: m("Running", { context: "agent-round-outcome" }), tone: "info" },
};

/**
 * The reasons the package words itself when the tool's package brought no text for them: the codes most tools share.
 * A tool's own text for the code wins.
 */
export const AGENT_OUTCOME_REASON_LABELS: Readonly<Record<string, string>> = {
  NOT_FOUND: m("not found", { context: "agent-outcome-reason" }),
  NOT_FETCHED: m("not fetched", { context: "agent-outcome-reason" }),
  NOT_SAVED: m("not saved", { context: "agent-outcome-reason" }),
  TIMEOUT: m("ran out of time", { context: "agent-outcome-reason" }),
  TIMED_OUT: m("ran out of time", { context: "agent-outcome-reason" }),
  FORBIDDEN: m("not allowed", { context: "agent-outcome-reason" }),
  NOT_ALLOWED: m("not allowed", { context: "agent-outcome-reason" }),
  TOO_LARGE: m("too large", { context: "agent-outcome-reason" }),
  BLOCKED: m("blocked", { context: "agent-outcome-reason" }),
  UNSUPPORTED: m("not supported", { context: "agent-outcome-reason" }),
  FAILED: m("failed", { context: "agent-outcome-reason" }),
  EMPTY: m("empty", { context: "agent-outcome-reason" }),
  PENDING_SCAN: m("in the malware scan", { context: "agent-outcome-reason" }),
  CONFLICT: m("in conflict with another change", { context: "agent-outcome-reason" }),
  REFUSED: m("refused", { context: "agent-outcome-reason" }),
};

/**
 * The English texts of the action keys the agent packages report (ddd-agents, ddd-clouddrive, ddd-agent-browser), so
 * the manifest lists them with a default and the host translates them like any other text. The target comes last, so a
 * call without one still reads ("Saved the page"). A tool's own text under its raw key wins; an unknown key reads as
 * its words.
 */
export const AGENT_OUTCOME_ACTION_TEXTS: Readonly<Record<string, string>> = {
  "files.copied": m("Copied files to %target%", { context: "agent-outcome-action" }),
  "files.saved": m("Saved %target%", { context: "agent-outcome-action" }),
  "files.moved": m("Moved %target%", { context: "agent-outcome-action" }),
  "files.renamed": m("Renamed %target%", { context: "agent-outcome-action" }),
  "files.described": m("Described %target%", { context: "agent-outcome-action" }),
  "files.trashed": m("Put in the trash %target%", { context: "agent-outcome-action" }),
  "files.restored": m("Restored from the trash %target%", { context: "agent-outcome-action" }),
  "files.folderCreated": m("Created the folder %target%", { context: "agent-outcome-action" }),
  "chat.posted": m("Posted in %target%", { context: "agent-outcome-action" }),
  "web.pageSaved": m("Saved the page %target%", { context: "agent-outcome-action" }),
  "web.siteSaved": m("Saved the site %target%", { context: "agent-outcome-action" }),
  "web.assetsListed": m("Listed the assets of %target%", { context: "agent-outcome-action" }),
  "web.assetsExported": m("Exported the assets of %target%", { context: "agent-outcome-action" }),
  "web.logoFound": m("Found the logo of %target%", { context: "agent-outcome-action" }),
  "web.filesSaved": m("Saved the files of %target%", { context: "agent-outcome-action" }),
  "web.assetsSaved": m("Saved the assets of %target%", { context: "agent-outcome-action" }),
  "web.snapshotSaved": m("Saved a snapshot of %target%", { context: "agent-outcome-action" }),
  "web.logoSaved": m("Saved the logo of %target%", { context: "agent-outcome-action" }),
  "web.logoCandidatesListed": m("Listed logo candidates of %target%", { context: "agent-outcome-action" }),
  "web.clickDownloadSaved": m("Saved the download of %target%", { context: "agent-outcome-action" }),
  "web.downloadChecked": m("Checked the download of %target%", { context: "agent-outcome-action" }),
  "web.saved": m("Saved %target%", { context: "agent-outcome-action" }),
  "sandbox.commandRan": m("Ran %target%", { context: "agent-outcome-action" }),
  "sandbox.jobStarted": m("Started the background command %target%", { context: "agent-outcome-action" }),
  "sandbox.jobChecked": m("Checked the background command %target%", { context: "agent-outcome-action" }),
  "sandbox.jobStopped": m("Stopped the background command %target%", { context: "agent-outcome-action" }),
  "sandbox.fileWritten": m("Wrote %target%", { context: "agent-outcome-action" }),
  "sandbox.fileEdited": m("Edited %target%", { context: "agent-outcome-action" }),
};

/** The English plural texts of the units the agent packages count with. */
export const AGENT_OUTCOME_UNIT_TEXTS: Readonly<Record<string, string>> = {
  files: m("{count, plural, one {# file} other {# files}}", { context: "agent-outcome-unit" }),
  pages: m("{count, plural, one {# page} other {# pages}}", { context: "agent-outcome-unit" }),
  images: m("{count, plural, one {# image} other {# images}}", { context: "agent-outcome-unit" }),
  rides: m("{count, plural, one {# ride} other {# rides}}", { context: "agent-outcome-unit" }),
  folders: m("{count, plural, one {# folder} other {# folders}}", { context: "agent-outcome-unit" }),
  assets: m("{count, plural, one {# asset} other {# assets}}", { context: "agent-outcome-unit" }),
  candidates: m("{count, plural, one {# candidate} other {# candidates}}", { context: "agent-outcome-unit" }),
};

/** The English texts of the notes the agent packages report; a parameter the text does not name leaves the words. */
export const AGENT_OUTCOME_NOTE_TEXTS: Readonly<Record<string, string>> = {
  "web.redirected": m("Redirected to %target%", { context: "agent-outcome-note" }),
  "web.runsInBackground": m("Goes on in background job #%job%", { context: "agent-outcome-note" }),
  "sandbox.detached": m("Goes on as background job #%job%", { context: "agent-outcome-note" }),
};

/** The English labels of the order facts the agent packages report ("Exit code"). */
export const AGENT_OUTCOME_FACT_TEXTS: Readonly<Record<string, string>> = {
  "sandbox.exitCode": m("Exit code", { context: "agent-outcome-fact" }),
};

/** The English texts of the phases of a running call ("captures the page"). */
export const AGENT_OUTCOME_PHASE_TEXTS: Readonly<Record<string, string>> = {
  capture: m("captures the page", { context: "agent-outcome-phase" }),
  download: m("downloads the files", { context: "agent-outcome-phase" }),
};

/** A text with a placeholder left unreplaced: the parameters did not fit it. */
const hasOpenPlaceholder = (text: string): boolean => /%[A-Za-z][A-Za-z0-9_]*%/.test(text);

/** A sentence whose target was empty: no doubled blanks, no preposition or colon left dangling at its end. */
const tidyWithoutTarget = (text: string): string =>
  text
    .replace(/\s{2,}/g, " ")
    .trim()
    .replace(/\s+(of|to|in|from)$/i, "")
    .replace(/[:\s]+$/, "");

export { wordsOfOutcomeKey } from "../../chat/trace/outcome-key-words";

const lowerFirst = (text: string): string => (text === "" ? text : `${text[0].toLowerCase()}${text.slice(1)}`);

/** The translation of a key of a tool's package, or null when the host has no text for it (the translation is the key). */
export const translateOutcomeKey = (translate: OutcomeTranslate, key: string, options: OutcomeTranslateOptions): string | null => {
  const translated = translate(key, options);
  return translated === key || translated.trim() === "" ? null : translated;
};

/** What the call did, with its target: the tool's text for the action (`Seite %target% gespeichert`), else its words. */
export const describeOutcomeAction = (outcome: ConversationToolCallOutcome, translate: OutcomeTranslate): string => {
  const target = outcome.target?.label ?? "";
  const translated = translateOutcomeKey(translate, outcome.actionKey, { context: AGENT_OUTCOME_ACTION_CONTEXT, replacements: { target } });
  if (translated !== null) {
    // a text without the placeholder names no target; the target then follows it
    return target !== "" && !translated.includes(target) ? `${translated} ${target}` : translated.replace(/\s{2,}/g, " ").trim();
  }
  if (Object.hasOwn(AGENT_OUTCOME_ACTION_TEXTS, outcome.actionKey)) {
    return tidyWithoutTarget(translate(AGENT_OUTCOME_ACTION_TEXTS[outcome.actionKey], { context: AGENT_OUTCOME_ACTION_CONTEXT, replacements: { target } }));
  }
  const words = wordsOfOutcomeKey(outcome.actionKey);
  return target === "" ? words : `${words}: ${target}`;
};

/** A counted result ("2 Dateien"): the tool's plural text for the unit, else the number and the unit in words. */
export const describeOutcomeCount = (count: ConversationToolCallOutcomeCount, translate: OutcomeTranslate, formatNumber: (value: number) => string): string => {
  const translated = translateOutcomeKey(translate, count.unitKey, { context: AGENT_OUTCOME_UNIT_CONTEXT, count: count.value, replacements: { count: formatNumber(count.value) } });
  if (translated !== null) return /\d/.test(translated) ? translated : `${formatNumber(count.value)} ${translated}`;
  if (Object.hasOwn(AGENT_OUTCOME_UNIT_TEXTS, count.unitKey)) {
    return translate(AGENT_OUTCOME_UNIT_TEXTS[count.unitKey], { context: AGENT_OUTCOME_UNIT_CONTEXT, count: count.value, replacements: { count: formatNumber(count.value) } });
  }
  return `${formatNumber(count.value)} ${lowerFirst(wordsOfOutcomeKey(count.unitKey))}`;
};

/** The subject of an issue ("Logo"): its label as stored, else the tool's text for its key, else its words. */
export const describeOutcomeSubject = (subjectKey: string | null, subjectLabel: string | null, translate: OutcomeTranslate): string | null => {
  if (subjectLabel) return subjectLabel;
  if (!subjectKey) return null;
  return translateOutcomeKey(translate, subjectKey, { context: AGENT_OUTCOME_SUBJECT_CONTEXT }) ?? wordsOfOutcomeKey(subjectKey);
};

/** A reason code in words ("nicht gefunden"): the tool's text, else the package's for a common code, else its words. */
export const describeOutcomeReason = (reasonCode: string, translate: OutcomeTranslate): string => {
  const translated = translateOutcomeKey(translate, reasonCode, { context: AGENT_OUTCOME_REASON_CONTEXT });
  if (translated !== null) return translated;
  if (Object.hasOwn(AGENT_OUTCOME_REASON_LABELS, reasonCode)) return translate(AGENT_OUTCOME_REASON_LABELS[reasonCode], { context: AGENT_OUTCOME_REASON_CONTEXT });
  return lowerFirst(wordsOfOutcomeKey(reasonCode));
};

/** An issue as a phrase ("Logo nicht gefunden"); a subject-less issue is its reason. */
export const describeOutcomeIssue = (issue: Pick<ConversationToolCallOutcomeIssue, "subjectKey" | "subjectLabel" | "reasonCode">, translate: OutcomeTranslate): string => {
  const subject = describeOutcomeSubject(issue.subjectKey, issue.subjectLabel, translate);
  const reason = describeOutcomeReason(issue.reasonCode, translate);
  return subject === null ? `${reason[0]?.toUpperCase() ?? ""}${reason.slice(1)}` : `${subject} ${reason}`;
};

/** A note as its line ("Weitergeleitet nach example.com/fi-fi"): the tool's text with the parameters, else its words. */
export const describeOutcomeNote = (note: ConversationToolCallOutcomeNote, translate: OutcomeTranslate): string => {
  const translated = translateOutcomeKey(translate, note.noteKey, { context: AGENT_OUTCOME_NOTE_CONTEXT, replacements: note.parameters });
  if (translated !== null) return translated;
  if (Object.hasOwn(AGENT_OUTCOME_NOTE_TEXTS, note.noteKey)) {
    const known = translate(AGENT_OUTCOME_NOTE_TEXTS[note.noteKey], { context: AGENT_OUTCOME_NOTE_CONTEXT, replacements: note.parameters });
    if (!hasOpenPlaceholder(known)) return known;
  }
  const values = Object.values(note.parameters).filter((value) => value !== "");
  const words = wordsOfOutcomeKey(note.noteKey);
  return values.length === 0 ? words : `${words}: ${values.join(", ")}`;
};

/** The label of a readable argument ("Adresse"). */
export const describeOutcomeFactLabel = (labelKey: string, translate: OutcomeTranslate): string =>
  translateOutcomeKey(translate, labelKey, { context: AGENT_OUTCOME_FACT_CONTEXT }) ??
  (Object.hasOwn(AGENT_OUTCOME_FACT_TEXTS, labelKey) ? translate(AGENT_OUTCOME_FACT_TEXTS[labelKey], { context: AGENT_OUTCOME_FACT_CONTEXT }) : wordsOfOutcomeKey(labelKey));

/** A phase in words ("erfasst die Seite"). */
export const describeOutcomePhase = (phaseKey: string, translate: OutcomeTranslate): string =>
  translateOutcomeKey(translate, phaseKey, { context: AGENT_OUTCOME_PHASE_CONTEXT }) ??
  (Object.hasOwn(AGENT_OUTCOME_PHASE_TEXTS, phaseKey) ? translate(AGENT_OUTCOME_PHASE_TEXTS[phaseKey], { context: AGENT_OUTCOME_PHASE_CONTEXT }) : lowerFirst(wordsOfOutcomeKey(phaseKey)));

/** The longest number of counts a step's sentence names; the rest stands in its detail. */
const SENTENCE_MAX_COUNTS = 2;

/**
 * The sentence of a step: `<action>(<target>) · <count> <unit> · <subject> <reason>` — "Seite example.com
 * gespeichert · 2 Dateien · Logo nicht gefunden". The issues named are the warnings and errors (an info stays in the
 * detail), at most one, so the row stays one line.
 */
export const composeOutcomeSentence = (outcome: ConversationToolCallOutcome, translate: OutcomeTranslate, formatNumber: (value: number) => string): string => {
  const parts = [describeOutcomeAction(outcome, translate)];
  for (const count of outcome.counts.slice(0, SENTENCE_MAX_COUNTS)) parts.push(describeOutcomeCount(count, translate, formatNumber));
  const shownIssue = outcome.issues.find((issue) => issue.severity !== "INFO");
  if (shownIssue) parts.push(describeOutcomeIssue(shownIssue, translate));
  return parts.join(" · ");
};

/** The goal of an attempt group in words ("Logo"): the subject of the call's issue, else the key before its `@`. */
export const describeAttemptSubject = (outcome: ConversationToolCallOutcome | null | undefined, attemptKey: string | null, translate: OutcomeTranslate): string | null => {
  const issue = outcome?.issues.find((candidate) => candidate.subjectKey !== null || candidate.subjectLabel !== null) ?? null;
  const fromIssue = issue === null ? null : describeOutcomeSubject(issue.subjectKey, issue.subjectLabel, translate);
  if (fromIssue !== null) return fromIssue;
  const key = attemptKey ?? outcome?.attemptKey ?? null;
  if (key === null) return null;
  const what = key.split("@")[0] ?? key;
  return what === "" ? null : (translateOutcomeKey(translate, what, { context: AGENT_OUTCOME_SUBJECT_CONTEXT }) ?? wordsOfOutcomeKey(what));
};

/** A step with the facts of the rows it stands for: the identical calls in a row it folds ("2×"). */
export type AgentInspectStepWithRepeats = AgentInspectStep & {
  /** Identical calls in a row this row stands for, itself included; absent or 1 for a single call. */
  repeatCount?: number;
  /** The step ids of the folded calls after the first. */
  repeatedStepIds?: string[];
};

const repeatKeyOf = (step: AgentInspectStep): string | null => {
  if (step.kind !== "TOOL_CALL" || !step.outcome || !step.toolName) return null;
  if (step.backgroundJob || step.attemptNumber != null) return null;
  return [step.toolName, step.outcome.actionKey, step.outcome.target?.label ?? "", step.outcome.status, step.status ?? ""].join("\u0001");
};

/**
 * The rows of a turn with identical calls in a row folded into one (same tool, same action, same target, same end):
 * the first call stands for them with `repeatCount` and the summed duration. Never re-sorts; a call with an attempt
 * number or a job keeps its row. The focused step keeps its row too.
 */
export const foldRepeatedSteps = (steps: readonly AgentInspectStep[], focusStepId: string | null = null): AgentInspectStepWithRepeats[] => {
  const rows: AgentInspectStepWithRepeats[] = [];
  let previousKey: string | null = null;
  for (const step of steps) {
    const key = step.stepId === focusStepId ? null : repeatKeyOf(step);
    const previous = rows[rows.length - 1];
    if (key !== null && key === previousKey && previous !== undefined) {
      rows[rows.length - 1] = {
        ...previous,
        repeatCount: (previous.repeatCount ?? 1) + 1,
        repeatedStepIds: [...(previous.repeatedStepIds ?? []), step.stepId],
        durationMs: previous.durationMs === null && step.durationMs === null ? null : (previous.durationMs ?? 0) + (step.durationMs ?? 0),
      };
      continue;
    }
    rows.push(step);
    previousKey = key;
  }
  return rows;
};

/** The share of a wait: the time in the foreground against the detach window. */
export interface DetachWait {
  foregroundMs: number;
  detachWindowMs: number;
  /** The time over the window; 0 inside it. */
  overMs: number;
  /** The call held the turn longer than its window. */
  exceeds: boolean;
}

/** The wait of a step of a background-job tool; null for a step without both figures. */
export const readDetachWait = (step: Pick<AgentInspectStep, "foregroundMs" | "detachWindowMs">): DetachWait | null => {
  const foregroundMs = step.foregroundMs ?? null;
  const detachWindowMs = step.detachWindowMs ?? null;
  if (foregroundMs === null || detachWindowMs === null || detachWindowMs <= 0) return null;
  const overMs = Math.max(0, foregroundMs - detachWindowMs);
  return { foregroundMs, detachWindowMs, overMs, exceeds: overMs > 0 };
};

/** The words of a notable issue ("3 Logo-Versuche ohne Ergebnis"), with the duration formatter for a wait. */
export const describeNotableIssue = (issue: ConversationTraceNotableIssue, translate: OutcomeTranslate, formatDuration: (milliseconds: number) => string): string => {
  switch (issue.kind) {
    case "ATTEMPTS_WITHOUT_SUCCESS": {
      const subject = describeAttemptSubject(null, issue.attemptKey, translate) ?? describeOutcomeSubject(issue.subjectKey, issue.subjectLabel, translate);
      return subject === null
        ? translate(m("{count, plural, one {# attempt without a result} other {# attempts without a result}}", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, count: issue.count })
        : translate(m("{count, plural, one {# attempt for %subject% without a result} other {# attempts for %subject% without a result}}", { context: "agent-notable-issue" }), {
            context: AGENT_NOTABLE_ISSUE_CONTEXT,
            count: issue.count,
            replacements: { subject },
          });
    }
    case "OVER_DETACH_WINDOW":
      return translate(m("A step held the round for %duration%", { context: "agent-notable-issue" }), {
        context: AGENT_NOTABLE_ISSUE_CONTEXT,
        replacements: { duration: formatDuration(issue.valueMs ?? 0) },
      });
    case "FILES_NOT_RELEASED":
      return translate(m("{count, plural, one {# file in the malware scan} other {# files in the malware scan}}", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, count: issue.count });
    case "STEP_FAILED":
    default:
      return translate(m("{count, plural, one {# step failed} other {# steps failed}}", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, count: Math.max(1, issue.count) });
  }
};

/** The sentence of an outcome-less step of a background-job tool: its tool name in words. */
export const describeToolInWords = (toolName: string | null, toolNameInWords: string | null): string | null =>
  toolNameInWords ?? (toolName === null ? null : wordsOfOutcomeKey(toolName));

/** The size of a file in a short form ("1,9 MB", "38 KB"). */
export const formatByteSize = (byteCount: number, locale: string | undefined): string => {
  const units = ["B", "KB", "MB", "GB"];
  let value = byteCount;
  let unitIndex = 0;
  while (value >= 1000 && unitIndex < units.length - 1) {
    value /= 1000;
    unitIndex += 1;
  }
  const digits = unitIndex === 0 || value >= 100 ? 0 : value >= 10 ? 0 : 1;
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(value)} ${units[unitIndex]}`;
};

/** A notable issue as a short chip of a round's summary ("3 attempts without Logo", "3:31 min waited", "50 in the scan"). */
export const describeNotableIssueShort = (issue: ConversationTraceNotableIssue, translate: OutcomeTranslate, formatDuration: (milliseconds: number) => string): string => {
  switch (issue.kind) {
    case "ATTEMPTS_WITHOUT_SUCCESS": {
      const subject = describeAttemptSubject(null, issue.attemptKey, translate) ?? describeOutcomeSubject(issue.subjectKey, issue.subjectLabel, translate);
      return subject === null
        ? translate(m("{count, plural, one {# attempt without a result} other {# attempts without a result}}", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, count: issue.count })
        : translate(m("{count, plural, one {# attempt without %subject%} other {# attempts without %subject%}}", { context: "agent-notable-issue" }), {
            context: AGENT_NOTABLE_ISSUE_CONTEXT,
            count: issue.count,
            replacements: { subject },
          });
    }
    case "OVER_DETACH_WINDOW":
      return translate(m("%duration% waited", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, replacements: { duration: formatDuration(issue.valueMs ?? 0) } });
    case "FILES_NOT_RELEASED":
      return translate(m("%count% in the scan", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, replacements: { count: issue.count } });
    case "STEP_FAILED":
    default:
      return translate(m("{count, plural, one {# step failed} other {# steps failed}}", { context: "agent-notable-issue" }), { context: AGENT_NOTABLE_ISSUE_CONTEXT, count: Math.max(1, issue.count) });
  }
};
