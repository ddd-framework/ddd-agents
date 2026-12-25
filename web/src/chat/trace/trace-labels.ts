import { translateText } from "../../provider/environment";
import { textKey } from "../../provider/text-key";
import { describeTraceEffort } from "./trace-format";

// The words of the trace values the server sends as machine values: decision sites, signals, wake conditions of a
// delegation, context segment types and background jobs. The server adds an English label to most of them; a host's
// translation layer only knows text keys that are written out in code, so every known value has its key here and the
// server's label is the fallback for a value this file does not know yet.

/**
 * A translate function of the caller's text store: the chat's `translateText`, or an admin screen's
 * `(text, replacements) => t(text, { replacements })`. Default of every function below: the chat's.
 */
export type TraceLabelTranslate = (text: string, replacements?: Record<string, string | number>) => string;

const translateWithChatTexts: TraceLabelTranslate = (text, replacements) => translateText(text, replacements);

const readLabel = (labels: Readonly<Record<string, string>>, value: string | null | undefined): string | null => {
  if (!value) return null;
  return Object.prototype.hasOwnProperty.call(labels, value) ? (labels[value] ?? null) : null;
};

const readText = (text: string | null | undefined): string | null => {
  const trimmedText = (text ?? "").trim();
  return trimmedText === "" ? null : trimmedText;
};

/** A machine value in words with a capital first letter: `SUB_AGENT_RUN_ENDED` and `subAgentRunEnded` read "Sub agent run ended". */
const readValueInWords = (value: string): string => {
  const words = value
    .replace(/([a-z0-9])([A-Z])/g, "$1 $2")
    .replace(/[_.-]+/g, " ")
    .trim()
    .toLowerCase();
  return words.charAt(0).toUpperCase() + words.slice(1);
};

/** The decision sites of the loop and the recorded event kinds that are told like a decision, by their stored id. */
export const TRACE_DECISION_SITE_LABELS: Readonly<Record<string, string>> = {
  replyLanguage: textKey("Reply language"),
  skillPreload: textKey("Skill preload"),
  planItemSkillPreload: textKey("Skills for a plan item"),
  reasoningEffort: textKey("Reasoning effort"),
  planDynamics: textKey("Working plan"),
  directWidget: textKey("Direct widget"),
  turnStartLine: textKey("Opening line"),
  turnClosing: textKey("Turn closing"),
  stallRecovery: textKey("Stall recovery"),
  ownerConsent: textKey("Owner consent"),
  ownerMessageInjection: textKey("Injection check of the message"),
  toolResultInjection: textKey("Injection check of a tool result"),
  eviction: textKey("Skill eviction"),
  forcedReDrive: textKey("Forced tool call"),
  delegationAdmission: textKey("Sub-agent admission"),
  doneCriterionRecheck: textKey("Done criteria re-check"),
  preloadOutcome: textKey("Preload outcome"),
  echoedToolCallText: textKey("Echoed tool call"),
};

/**
 * The name of a decision site (`decision.site`) in the reader's language: the key of a known site, else the server's
 * label (`decision.siteLabel`), else the id in words. Null for no site and no label.
 */
export const describeTraceDecisionSite = (
  site: string | null | undefined,
  fallbackLabel?: string | null,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  const key = readLabel(TRACE_DECISION_SITE_LABELS, site);
  if (key !== null) return translate(key);
  return readText(fallbackLabel) ?? (site ? readValueInWords(site) : null);
};

/**
 * The kind the server sends for a step's outcome that the owner's typed message confirmed: the signal shares the
 * click's source (`STEP_CONFIRMATION`), so the kind names it.
 */
export const TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE = "step confirmed by message";

/** The tags of a platform note (`[SIGNAL:<tag>]`), which the server sends as the kind of the signal. */
export const TRACE_SIGNAL_TAG_LABELS: Readonly<Record<string, string>> = {
  [TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE]: textKey("Step confirmed by the owner's message"),
  ui: textKey("Screen of the owner"),
  situation: textKey("Situation of the owner"),
  "client-context": textKey("Context of the client"),
  "tool-expected": textKey("Tool call expected"),
  "time-zone": textKey("Time zone"),
  plan: textKey("Task plan"),
  widget: textKey("Widget note"),
  skills: textKey("Loaded skills"),
  "reply-language": textKey("Reply language"),
  "answer-step": textKey("Answer step"),
  "standing-instructions": textKey("Standing instructions"),
  "owner-addressing": textKey("Form of address"),
  clock: textKey("Current time"),
  "plan-of-the-product": textKey("Product plan"),
  "tool-images": textKey("Images of a tool result"),
  "answer-content": textKey("Answer content"),
};

/** The signal sources of the package, by their stored value. */
export const TRACE_SIGNAL_SOURCE_LABELS: Readonly<Record<string, string>> = {
  LOOP_NUDGE: textKey("Nudge of the loop"),
  INJECTION_REMOVED: textKey("Injection removed"),
  MID_TURN_OWNER_INBOUND: textKey("Message during the run"),
  KICKOFF_OWNER_INBOUND: textKey("Message at the start of the run"),
  MID_TURN_SIGNAL_REPLAY: textKey("Signal repeated after a model call"),
  MEMORY_CONFLICT: textKey("Memory conflict"),
  MEMORY_CLARIFY: textKey("Memory question"),
  FRONTEND_WIDGET_CLICK: textKey("Click in a widget"),
  FRONTEND_CHANNEL_CONNECTION: textKey("Chat window connected"),
  FRONTEND_NAVIGATION: textKey("Page change in the app"),
  OWNER_ACTION_CONFIRM: textKey("Confirmation of an action"),
  CONNECTION_APPROVAL: textKey("Approval of a connection"),
  STEP_CONFIRMATION: textKey("Click on a step"),
  OWNER_REPORT: textKey("Report to the owner"),
  SUPERVISOR_STEERING: textKey("Steering by the supervisor"),
  SUPERVISOR_CORRECTION: textKey("Correction by the supervisor"),
  PURPOSE_CONSEQUENCE: textKey("Consequence of the purpose"),
  FRONTEND_WIDGET_INVALID: textKey("Invalid widget"),
  FRONTEND_WIDGET_RENDER_REPORT: textKey("Render report of the widgets"),
  WIDGET_RENDER_REPORT_IN_TURN: textKey("Render report during the run"),
  WIDGET_JSON_REPAIR: textKey("Repair of a broken widget"),
  DASHBOARD_WIDGET_CONTEXT: textKey("Context of a dashboard widget"),
  PURPOSE_KICKOFF: textKey("Start of the purpose"),
  DELEGATIONS_SETTLED: textKey("Sub-agents finished"),
  BACKGROUND_WORK_FINISHED: textKey("Background work finished"),
  TURN_CONTINUATION: textKey("Run continued"),
  TASK_PLAN_OPEN_BOUNCE: textKey("Open plan items"),
  TASK_PLAN_OPEN_BOUNCE_DECISION: textKey("Decision on open plan items"),
  TURN_OBLIGATION_BOUNCE: textKey("Open obligation of the run"),
  PLAN_BOOKKEEPING: textKey("Plan bookkeeping"),
  OWNER_QUESTION_PICK: textKey("Answer picked by the owner"),
  OWNER_WIDGET_EDIT_APPLIED: textKey("Edit in a widget applied"),
  OWNER_CARD_EDIT_APPLIED: textKey("Edit in a widget applied"),
  PLATFORM_WIDGET_EMITTED: textKey("Widget of the platform"),
  CONTINUE_AFTER_PAUSE: textKey("Continued after a pause"),
  BUDGET_CLOSING: textKey("Budget almost used up"),
  COST_RESERVE: textKey("Spend limit almost reached"),
  OWNER_REPORT_FORCED_CALL: textKey("Forced report to the owner"),
  OWNER_REPORT_WITH_QUESTION: textKey("Report with a question"),
  TURN_STOPPED_BY_OWNER: textKey("Stopped by the owner"),
  REPEATED_TEXT_SUPPRESSED: textKey("Repeated text held back"),
  WIDGET_TREE_FINDINGS: textKey("Findings in a widget"),
  SUB_AGENT_RUN_ENDED: textKey("Sub-agent finished"),
  SUB_AGENT_RUN_ENDED_WITHOUT_RESUME: textKey("Sub-agent finished, read later"),
  ORCHESTRATOR_MESSAGE: textKey("Message of the main agent"),
  SUB_AGENT_RUN_ENDED_REPLAY: textKey("Sub-agent finished (repeated)"),
  SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY: textKey("Sub-agent finished, read later (repeated)"),
  BACKGROUND_JOB_ENDED: textKey("Background job finished"),
  BACKGROUND_JOB_ENDED_WITHOUT_RESUME: textKey("Background job finished, read later"),
  BACKGROUND_JOB_ENDED_REPLAY: textKey("Background job finished (repeated)"),
  BACKGROUND_JOB_ENDED_WITHOUT_RESUME_REPLAY: textKey("Background job finished, read later (repeated)"),
  PHONE_VOICEMAIL: textKey("Voicemail"),
  PHONE_CALL_STARTED: textKey("Call started"),
  PHONE_CALL_ENDED: textKey("Call ended"),
  PHONE_DELEGATION: textKey("Task from a call"),
  PHONE_CALL_UNANSWERED_FOLLOW_UP: textKey("Follow-up of an unanswered call"),
};

/** A source the server wrote in words ("sub agent run ended") back to its stored value (`SUB_AGENT_RUN_ENDED`). */
const readSignalSourceOfWords = (words: string): string => words.trim().replace(/[\s-]+/g, "_").toUpperCase();

/**
 * The name of a signal in the reader's language. `kind` is what the server sends as the kind of a SIGNAL step: the
 * tag of a platform note (`plan`, `client-context`), else the source in words; `source` is the stored source
 * (`SUB_AGENT_RUN_ENDED`). The tag names the signal when it is known, then the source, then the server's label, then
 * the kind as it came. Null when nothing names the signal. A row shows it after the word of the step ("Signal · …").
 */
export const describeTraceSignal = (
  kind: string | null | undefined,
  source: string | null | undefined,
  fallbackLabel?: string | null,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  const key =
    readLabel(TRACE_SIGNAL_TAG_LABELS, kind) ??
    readLabel(TRACE_SIGNAL_SOURCE_LABELS, source) ??
    readLabel(TRACE_SIGNAL_SOURCE_LABELS, kind) ??
    (kind ? readLabel(TRACE_SIGNAL_SOURCE_LABELS, readSignalSourceOfWords(kind)) : null);
  if (key !== null) return translate(key);
  return readText(fallbackLabel) ?? readText(kind) ?? (source ? readValueInWords(source) : null);
};

/**
 * The source of a signal in the reader's language, for a "source" fact: the stored source, except a step's outcome the
 * owner's typed message confirmed (`kind` = {@link TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE}), which shares the
 * click's source but was no click. Null when nothing names it.
 */
export const describeTraceSignalSource = (
  source: string | null | undefined,
  kind?: string | null,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  if (kind === TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE) return describeTraceSignal(kind, source, null, translate);
  return describeTraceSignal(null, source, null, translate);
};

/** When a delegation wakes its conversation, by the stored condition, as a whole sentence. */
export const TRACE_WAKE_CONDITION_LABELS: Readonly<Record<string, string>> = {
  ALL: textKey("Continues when all sub-agents are done"),
  ANY: textKey("Continues as soon as one sub-agent is done"),
  QUORUM: textKey("Continues when enough sub-agents are done"),
  BACKGROUND: textKey("Runs in the background, the conversation does not wait"),
};

/**
 * When a delegation wakes its conversation (`ALL`, `ANY`, `QUORUM`, `BACKGROUND`), as a whole sentence in the reader's
 * language; a condition this file does not know reads as the server wrote it. Null for no condition.
 */
export const describeTraceWakeCondition = (value: string | null | undefined, translate: TraceLabelTranslate = translateWithChatTexts): string | null => {
  const condition = readText(value);
  if (condition === null) return null;
  const key = readLabel(TRACE_WAKE_CONDITION_LABELS, condition.toUpperCase());
  return key !== null ? translate(key) : translate(textKey("Continues on the condition %condition%"), { condition });
};

/** The fixed part of the label of every context segment type, by the stored type. */
export const TRACE_CONTEXT_SEGMENT_LABELS: Readonly<Record<string, string>> = {
  BASE_PROMPT: textKey("System prompt"),
  SUB_AGENT_DIRECTIVE: textKey("Sub-agent directive"),
  PURPOSE_DIRECTIVE: textKey("Directive of the conversation purpose"),
  CONVERSATION_SUBJECT: textKey("Record of this conversation"),
  SCHEDULED_RUN_DIRECTIVE: textKey("Directive of the scheduled run"),
  TIME_RULE: textKey("Time rule"),
  OWNER_PRESENCE: textKey("Who the agent is talking to"),
  MEMORY_DIRECTIVES: textKey("Standing instructions"),
  EPISODIC_HISTORY: textKey("Recent sessions"),
  DAY_CONTEXT: textKey("Context of the day"),
  LOCAL_SITUATION: textKey("Local situation"),
  PRODUCT_CAPABILITIES: textKey("Product plan and capabilities"),
  RESTRICTED_CAPABILITIES: textKey("Restricted for this user"),
  AI_BUDGET_AWARENESS: textKey("AI budget"),
  SKILL_CATALOG: textKey("Skill catalog"),
  LOADED_SKILLS: textKey("Loaded skills"),
  QUERY_OPTIONS_SYNTAX: textKey("Query syntax"),
  SHARED_PARAMS: textKey("Shared request parameters"),
  ALREADY_FETCHED_READS: textKey("Data already fetched"),
  TASK_PLAN: textKey("Task plan"),
  ANSWER_CONTRACT: textKey("Answer contract"),
  COMPACTION_SUMMARY: textKey("Compaction summary"),
  META_TOOL_SCHEMAS: textKey("Schemas of the meta tools"),
  TOOL_SCHEMAS: textKey("Schemas of the skill tools"),
  USER_MESSAGE: textKey("User message"),
  ASSISTANT_MESSAGE: textKey("Reply of the assistant"),
  TOOL_CALL: textKey("Tool call"),
  TOOL_RESULT: textKey("Tool result"),
  SIGNAL: textKey("Signal"),
  REPLY_LANGUAGE_CUE: textKey("Cue for the reply language"),
};

/**
 * The name of a context segment type in the reader's language: the key of a known type, else the server's label, else
 * the type as it came. The provenance a server label adds (the purpose, the skills, the compaction nodes) is not part
 * of it: a caller that shows it adds it beside the name. Null for no type and no label.
 */
export const describeTraceContextSegment = (
  type: string | null | undefined,
  fallbackLabel?: string | null,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  const key = readLabel(TRACE_CONTEXT_SEGMENT_LABELS, type);
  if (key !== null) return translate(key);
  return readText(fallbackLabel) ?? readText(type);
};

/** The start of the label the server gives a background job that runs one tool, before the tool's name. */
const BACKGROUND_TOOL_JOB_PREFIX = /^\s*Background job:\s*run tool\s*/i;

/** The start of the label of every other background job, before the operation's name. */
const BACKGROUND_JOB_PREFIX = /^\s*Background job:\s*/i;

/**
 * The label of a background job in the reader's language. `toolName` is the tool the job runs, or the label the server
 * wrote for the job ("Background job: run tool Common.Worlds.list"): the tool's name is read out of it. A job without
 * a tool reads "Background job". For a job of another operation the server's label names it ("Background job:
 * rebuildIndex"): the operation's name follows the translated words.
 */
export const describeTraceBackgroundJob = (toolName: string | null | undefined, translate: TraceLabelTranslate = translateWithChatTexts): string => {
  const text = readText(toolName);
  if (text === null) return translate(textKey("Background job"));
  if (BACKGROUND_TOOL_JOB_PREFIX.test(text)) {
    const name = text.replace(BACKGROUND_TOOL_JOB_PREFIX, "").trim();
    return name === "" ? translate(textKey("Background job")) : translate(textKey("Background job: runs the tool %toolName%"), { toolName: name });
  }
  if (BACKGROUND_JOB_PREFIX.test(text)) {
    const operation = text.replace(BACKGROUND_JOB_PREFIX, "").trim();
    return operation === "" ? translate(textKey("Background job")) : translate(textKey("Background job: %operation%"), { operation });
  }
  return translate(textKey("Background job: runs the tool %toolName%"), { toolName: text });
};

/** True for a label the server wrote for a background job ("Background job: …"). */
export const isTraceBackgroundJobLabel = (label: string | null | undefined): boolean => BACKGROUND_JOB_PREFIX.test(label ?? "");

// ── Server-made notes and decision summaries ──────────────────────────────────────────────────────────────────────
// The server writes some notes for the model only (a SIGNAL row's text) and sums a decision up in an English line
// (`decision.resultSummary`). Their formats are fixed by the package's PHP; the readers below know them and give the
// reader's words. A text in any other form stays as the server wrote it (the caller's fallback).

/** The heads of the note that hands the owner's messages of a running turn to the model, before the quoted rows. */
const OWNER_INBOUND_HEADS: readonly { head: RegExp; key: string }[] = [
  { head: /^\s*While you were working, the owner sent:\s*/, key: textKey("Sent during the run: %message%") },
  { head: /^\s*While your opener was being delivered, the owner sent:\s*/, key: textKey("Sent while the opening line was delivered: %message%") },
  { head: /^\s*The owner typed before your opener was delivered:\s*/, key: textKey("Sent before the opening line was delivered: %message%") },
];

/** Where the instruction to the model starts after the quoted rows of an owner-inbound note. */
const OWNER_INBOUND_INSTRUCTION = / — (?:take it into account now|the greeting is delivered|compose ONE message)/;

/** One quoted row of an owner-inbound note: `(message 12) "text"`. */
const OWNER_INBOUND_ROW = /^\(message \d+\) "([\s\S]*)"$/;

/**
 * The owner's own words of an owner-inbound note: the quoted rows without their message numbers, joined by " · ";
 * null for a text in another form.
 */
const readOwnerInboundNote = (text: string, translate: TraceLabelTranslate): string | null => {
  for (const { head, key } of OWNER_INBOUND_HEADS) {
    if (!head.test(text)) continue;
    const afterHead = text.replace(head, "");
    const instructionStart = afterHead.search(OWNER_INBOUND_INSTRUCTION);
    const rowsText = (instructionStart === -1 ? afterHead : afterHead.slice(0, instructionStart)).trim();
    const message = rowsText
      .split(/ · (?=\(message \d+\) ")/)
      .map((row) => OWNER_INBOUND_ROW.exec(row.trim())?.[1] ?? row.trim())
      .filter((row) => row !== "")
      .join(" · ");
    return message === "" ? null : translate(key, { message });
  }
  return null;
};

/** The words of a sub-agent's run end, by the status the model reads (`COMPLETED`, `NOT RUN`, …). */
const SUB_AGENT_RUN_END_KEYS: Readonly<Record<string, string>> = {
  COMPLETED: textKey("Sub-agent %name% is done (run %run%)."),
  FAILED: textKey("Sub-agent %name% failed (run %run%)."),
  CANCELLED: textKey("Sub-agent %name% was cancelled (run %run%)."),
  "ENDED WITHOUT A RECORDED RESULT": textKey("Sub-agent %name% ended without a result (run %run%)."),
};

/** The same without the run's facts: a failure the server names with its reason instead. */
const SUB_AGENT_END_KEYS_WITHOUT_RUN: Readonly<Record<string, string>> = {
  FAILED: textKey("Sub-agent %name% failed."),
  CANCELLED: textKey("Sub-agent %name% was cancelled."),
  "NOT RUN": textKey("Sub-agent %name% did not run."),
  "ENDED WITHOUT A RECORDED RESULT": textKey("Sub-agent %name% ended without a result."),
};

/** `Sub-agent #4 «Count» COMPLETED (run 1, 3 s).` and its variants (`DelegationRunEndNotification::buildRunEndText()`). */
const SUB_AGENT_RUN_END = /^\s*Sub-agent ((?:#\d+ )?«.*») (COMPLETED|FAILED|CANCELLED|NOT RUN|ENDED WITHOUT A RECORDED RESULT)(?: \(run (\d+)(?:, [^)]*)?\)\.)?/;

/** `Sub-agent #4 «Count» ended. No result.` (a run end without a recorded run). */
const SUB_AGENT_ENDED = /^\s*Sub-agent ((?:#\d+ )?«.*») ended\. No result\./;

/** The first line of a sub-agent's run-end note in words; null for a text in another form. */
const readSubAgentRunEndNote = (firstLine: string, translate: TraceLabelTranslate): string | null => {
  const ended = SUB_AGENT_ENDED.exec(firstLine);
  if (ended !== null) return translate(textKey("Sub-agent %name% ended."), { name: ended[1] });
  const runEnd = SUB_AGENT_RUN_END.exec(firstLine);
  if (runEnd === null) return null;
  const [, name, status, runNumber] = runEnd;
  const key = runNumber !== undefined ? SUB_AGENT_RUN_END_KEYS[status] : SUB_AGENT_END_KEYS_WITHOUT_RUN[status];
  if (key === undefined) return null;
  return runNumber !== undefined ? translate(key, { name, run: runNumber }) : translate(key, { name });
};

/**
 * The note of a SIGNAL step in the reader's words, for the notes whose form the package writes: the owner's messages
 * handed to a running turn (the owner's own words follow), a sub-agent's run end, and the end of a background job or a
 * wake-up that rang. Null for every other note: the caller shows the server's first line.
 */
export const describeTraceSignalText = (
  text: string | null | undefined,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  const note = readText(text);
  if (note === null) return null;
  const ownerInbound = readOwnerInboundNote(note, translate);
  if (ownerInbound !== null) return ownerInbound;
  const firstLine = note.split("\n")[0] ?? "";
  return readSubAgentRunEndNote(firstLine, translate) ?? readBackgroundJobEndNote(firstLine, translate);
};

/** `Background job #12 «` — the start of a job's name in the head of its end note; the label may hold « and ». */
const BACKGROUND_JOB_HEAD_START = /^\s*Background job #\d+ «/;

/** `» ` — the end of a job's name: the last one of the head (a label may hold the same characters). */
const BACKGROUND_JOB_NAME_END = "» ";

/**
 * The end phrases of a background job's end note (`AgentBackgroundJobEndNotification::buildEndPhrase()`), each with
 * its key; the groups after the name fill `%duration%` or `%seconds%`. Each is read up to the end of the head (with the
 * optional starter after it, {@see BACKGROUND_JOB_STARTED_BY}): text of a label after the phrase never counts.
 */
const BACKGROUND_JOB_END_PHRASES: readonly { phrase: string; key: string; value?: "duration" | "seconds" }[] = [
  { phrase: "SUCCEEDED \\(ran ([^)]+)\\)\\.", key: textKey("Background job %name% finished (ran %duration%)."), value: "duration" },
  { phrase: "FAILED \\(ran ([^)]+)\\)\\.", key: textKey("Background job %name% failed (ran %duration%)."), value: "duration" },
  { phrase: "TIMED OUT after its limit of (\\d+) s and was stopped\\.", key: textKey("Background job %name% reached its time limit of %seconds% s and was stopped."), value: "seconds" },
  { phrase: "was LOST\\b.*?: its result is not available; what it changed before may persist\\.", key: textKey("Background job %name% was lost: its result is not available.") },
  { phrase: "was stopped by the owner after (.+?)\\.", key: textKey("Background job %name% was stopped by the owner after %duration%."), value: "duration" },
  { phrase: "was cancelled after (.+?)\\.", key: textKey("Background job %name% was cancelled after %duration%."), value: "duration" },
];

/** ` Started by sub-agent #3 «Build».` or ` Started by a sub-agent.` — the optional end of a job's head, after its end phrase. */
const BACKGROUND_JOB_STARTED_BY = "(?: Started by (?:sub-agent (.+)|a sub-agent)\\.)?";

/** Each end phrase read from the name's end to the end of the head: `[phrase groups…, sub-agent name, has starter]`. */
const BACKGROUND_JOB_END_PATTERNS = BACKGROUND_JOB_END_PHRASES.map(({ phrase, key, value }) => ({
  pattern: new RegExp(`^${phrase}(${BACKGROUND_JOB_STARTED_BY})$`),
  key,
  value,
}));

/** `Wake-up #14 (set 10 min ago): <note>` and `Wake-up #14 (set earlier): <note>` (a wake-up that rang). */
const WAKE_UP_RANG = /^\s*Wake-up #(\d+) \(set (?:(.+?) ago|earlier)\): ([\s\S]*)$/;

/** ` Started by sub-agent #3 «Build».` or ` Started by a sub-agent.` at the end of a wake-up's head. */
const STARTED_BY_SUB_AGENT = / Started by (?:sub-agent (.+)|a sub-agent)\.$/;

/** The starter of a job or wake-up in the reader's words, with its leading space; "" for none. */
const describeStartedBy = (hasStarter: boolean, subAgentName: string | undefined, translate: TraceLabelTranslate): string =>
  !hasStarter
    ? ""
    : ` ${subAgentName !== undefined ? translate(textKey("Started by sub-agent %name%."), { name: subAgentName }) : translate(textKey("Started by a sub-agent."))}`;

/**
 * The head line of a background job's end note (`AgentBackgroundJobEndNotification::buildHeadLine()`) in the reader's
 * words: the job's name (`#12 «label»`) and its end, or the wake-up that rang with its note; the sub-agent that started
 * it, when one did. A job's head is read from its end: the name runs to the LAST `» `, and what follows must be one
 * known end phrase (and the optional starter) up to the end of the line, so a label that holds `» SUCCEEDED (ran 1 s). `
 * never stands in for the real end. Null for a text in another form (it reads as the server wrote it).
 */
const readBackgroundJobEndNote = (firstLine: string, translate: TraceLabelTranslate): string | null => {
  const jobHeadStart = BACKGROUND_JOB_HEAD_START.exec(firstLine);
  if (jobHeadStart !== null) {
    const nameEnd = firstLine.lastIndexOf(BACKGROUND_JOB_NAME_END);
    if (nameEnd < jobHeadStart[0].length) return null;
    const name = firstLine.slice(firstLine.indexOf("#", jobHeadStart.index), nameEnd + 1);
    const endPhrase = firstLine.slice(nameEnd + BACKGROUND_JOB_NAME_END.length);
    for (const { pattern, key, value } of BACKGROUND_JOB_END_PATTERNS) {
      const match = pattern.exec(endPhrase);
      if (match === null) continue;
      const valueGroups = value !== undefined ? 1 : 0;
      const replacements: Record<string, string> = { name };
      if (value !== undefined) replacements[value] = match[1] ?? "";
      const starter = match[1 + valueGroups] ?? "";
      return translate(key, replacements) + describeStartedBy(starter !== "", match[2 + valueGroups], translate);
    }
    return null;
  }
  const startedBy = STARTED_BY_SUB_AGENT.exec(firstLine);
  const head = startedBy !== null ? firstLine.slice(0, startedBy.index) : firstLine;
  const wakeUp = WAKE_UP_RANG.exec(head);
  if (wakeUp === null) return null;
  const [, number, setAgo, note] = wakeUp;
  const words =
    setAgo !== undefined
      ? translate(textKey("Wake-up #%number% rang (set %duration% ago): %note%"), { number, duration: setAgo, note: note.trim() })
      : translate(textKey("Wake-up #%number% rang: %note%"), { number, note: note.trim() });
  return words + describeStartedBy(startedBy !== null, startedBy?.[1], translate);
};

/**
 * The line of a tool step whose call left its work running in the background and whose end is not reported yet: the
 * narrated line was written from the call's answer and reads as if the work were done ("The command ran in the
 * workspace …"). A command (a step with a terminal block) reads "The command runs in the background as job #12.",
 * any other call "Runs in the background as job #12.". Null without a job, once the job has ended or its end is
 * reported: then the step's own line holds again.
 */
export const describeTraceDetachedCallLine = (
  backgroundJob: { id: number; state?: string | null; reportedAt?: string | null; reportKind?: string | null } | null | undefined,
  isCommand: boolean,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  if (!backgroundJob || readText(backgroundJob.reportedAt) !== null || readText(backgroundJob.reportKind) !== null) return null;
  // ended, its end not yet reported: it no longer runs, the step's own line holds
  if (readText(backgroundJob.state) !== null && backgroundJob.state !== "RUNNING") return null;
  return isCommand
    ? translate(textKey("The command runs in the background as job #%number%."), { number: backgroundJob.id })
    : translate(textKey("Runs in the background as job #%number%."), { number: backgroundJob.id });
};

/** Skill or tool names in a summary: up to the next ` · ` or ` (`, with the server's `+2 more`. */
const NAMES = "(.+?)";

/** The reasoning efforts of a summary (`effort medium → high`), in the reader's words where the package knows them. */
const readEffortWords = (effort: string): string => describeTraceEffort(effort) ?? effort;

/** What the server adds to a list of names it cut (`Admin.Finder, Agent.Sandbox.Shell +2 more`). */
const readNames = (names: string, translate: TraceLabelTranslate): string =>
  names.replace(/ \+(\d+) more$/, (_match, count: string) => ` ${translate(textKey("+%count% more"), { count })}`);

/** Where a reply language came from (`AgentTraceDecision::REPLY_LANGUAGE_SOURCE_WORDS`), by the server's words. */
const REPLY_LANGUAGE_SOURCE_KEYS: Readonly<Record<string, string>> = {
  "asked for by the owner": textKey("asked for by the owner"),
  "written by the owner": textKey("written by the owner"),
  "kept from earlier": textKey("kept from earlier"),
  "a standing directive": textKey("a standing directive"),
  configured: textKey("configured"),
};

interface DecisionSummaryRule {
  /** The head of the summary, anchored at its start; what follows it (a probability, a reason) is the tail. */
  pattern: RegExp;
  key: string;
  /** The replacements of the key from the head's groups. */
  values?: (match: RegExpExecArray, translate: TraceLabelTranslate) => Record<string, string>;
}

/**
 * The summaries the package writes (`AgentTraceDecision::buildResultSummary()` and `…OfRecordedEvent()`), most
 * specific first. Skill, tool, widget and language names stay as they came.
 */
const DECISION_SUMMARY_RULES: readonly DecisionSummaryRule[] = [
  { pattern: /^admitted (\d+) of (\d+) sub-agents?/, key: textKey("Sub-agents admitted: %admitted% of %requested%"), values: (match) => ({ admitted: match[1], requested: match[2] }) },
  { pattern: new RegExp(`^preloaded ${NAMES} for the next plan item`), key: textKey("Preloaded for the next plan item: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: new RegExp(`^would preload ${NAMES} for the next plan item`), key: textKey("Would preload for the next plan item: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: new RegExp(`^preloaded ${NAMES}(?= · | \\(|$)`), key: textKey("Preloaded: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: new RegExp(`^would preload ${NAMES}(?= · | \\(|$)`), key: textKey("Would preload: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: /^pick (\S+) not admitted/, key: textKey("Picked %skill%, not admitted"), values: (match) => ({ skill: match[1] }) },
  { pattern: /^no preload/, key: textKey("No preload") },
  { pattern: /^not admitted: (.+)$/, key: textKey("Not admitted: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: /^nothing loaded of (.+)$/, key: textKey("Nothing loaded of: %skills%"), values: (match, translate) => ({ skills: readNames(match[1], translate) }) },
  { pattern: /^nothing to load/, key: textKey("Nothing to load") },
  { pattern: /^effort (\w+) → (\w+)/, key: textKey("Effort %from% → %to%"), values: (match) => ({ from: readEffortWords(match[1]), to: readEffortWords(match[2]) }) },
  { pattern: /^effort (\w+)/, key: textKey("Effort %effort%"), values: (match) => ({ effort: readEffortWords(match[1]) }) },
  { pattern: /^finished plan with (\d+) items retired/, key: textKey("Finished plan with %count% items retired"), values: (match) => ({ count: match[1] }) },
  { pattern: /^finished plan retired/, key: textKey("Finished plan retired") },
  { pattern: /^would retire the finished plan with (\d+) items/, key: textKey("Would retire the finished plan with %count% items"), values: (match) => ({ count: match[1] }) },
  { pattern: /^would retire the finished plan/, key: textKey("Would retire the finished plan") },
  { pattern: /^finished plan with (\d+) items reopened/, key: textKey("Finished plan with %count% items reopened"), values: (match) => ({ count: match[1] }) },
  { pattern: /^finished plan reopened/, key: textKey("Finished plan reopened") },
  { pattern: /^plan first/, key: textKey("Plan first") },
  { pattern: /^no plan needed/, key: textKey("No plan needed") },
  { pattern: /^plan optional/, key: textKey("Plan optional") },
  { pattern: /^widget (\S+) announced/, key: textKey("Widget %type% announced"), values: (match) => ({ type: match[1] }) },
  { pattern: /^widget (\S+) not announced/, key: textKey("Widget %type% not announced"), values: (match) => ({ type: match[1] }) },
  { pattern: /^no widget/, key: textKey("No widget") },
  { pattern: /^opening line shown/, key: textKey("Opening line shown") },
  { pattern: /^would show an opening line/, key: textKey("Would show an opening line") },
  { pattern: /^no opening line/, key: textKey("No opening line") },
  { pattern: /^answer bounced/, key: textKey("Answer sent back") },
  { pattern: /^would bounce the answer/, key: textKey("Would send the answer back") },
  { pattern: /^answer accepted/, key: textKey("Answer accepted") },
  { pattern: /^applied: (.+)$/, key: textKey("Applied: %move%"), values: (match) => ({ move: match[1] }) },
  { pattern: /^would apply: (.+)$/, key: textKey("Would apply: %move%"), values: (match) => ({ move: match[1] }) },
  { pattern: /^chose (.+) \(not applied\)$/, key: textKey("Chose %move%, not applied"), values: (match) => ({ move: match[1] }) },
  { pattern: /^(.+) \(by rule, not asked\)$/, key: textKey("%move%, by rule, not asked"), values: (match) => ({ move: match[1] }) },
  { pattern: /^no move/, key: textKey("No move") },
  { pattern: /^consent given by mandate #(\d+)/, key: textKey("Consent given by mandate #%mandateId%"), values: (match) => ({ mandateId: match[1] }) },
  { pattern: /^consent given/, key: textKey("Consent given") },
  { pattern: /^consent refused/, key: textKey("Consent refused") },
  { pattern: /^message filtered/, key: textKey("Message filtered") },
  { pattern: /^would filter the message/, key: textKey("Would filter the message") },
  { pattern: /^message passed/, key: textKey("Message passed") },
  { pattern: /^evicted (\S+)/, key: textKey("Evicted: %subject%"), values: (match) => ({ subject: match[1] }) },
  { pattern: /^forced a tool call \((\d+) calls?\)/, key: textKey("Forced a tool call (%count% calls)"), values: (match) => ({ count: match[1] }) },
  { pattern: /^forced a tool call/, key: textKey("Forced a tool call") },
  { pattern: /^forced call produced no tool call/, key: textKey("The forced call produced no tool call") },
  {
    pattern: /^re-checked (\d+) criteri(?:on|a) after (\S+), (\d+) resolved/,
    key: textKey("Re-checked %count% done criteria after %tool%, %resolved% resolved"),
    values: (match) => ({ count: match[1], tool: match[2], resolved: match[3] }),
  },
  {
    pattern: /^re-checked (\d+) criteri(?:on|a) at the turn start, (\d+) resolved/,
    key: textKey("Re-checked %count% done criteria at the start of the turn, %resolved% resolved"),
    values: (match) => ({ count: match[1], resolved: match[2] }),
  },
  { pattern: /^no answer \(([^)]*)\)$/, key: textKey("No answer (%reason%)"), values: (match) => ({ reason: match[1] }) },
  {
    pattern: /^kept (\S+) · resolved (\S+) \(([^)]+)\)$/,
    key: textKey("Kept %configured%, resolved %language% (%source%)"),
    values: (match, translate) => ({ configured: match[1], language: match[2], source: readReplyLanguageSource(match[3], translate) }),
  },
  {
    pattern: /^([a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?) \(([^)]+)\)$/,
    key: textKey("%language% (%source%)"),
    values: (match, translate) => ({ language: match[1], source: readReplyLanguageSource(match[2], translate) }),
  },
];

/** Where a reply language came from, in the reader's words; the server's words for a source this file does not know. */
const readReplyLanguageSource = (words: string, translate: TraceLabelTranslate): string => {
  const key = readLabel(REPLY_LANGUAGE_SOURCE_KEYS, words);
  return key !== null ? translate(key) : words;
};

/** The additions after the head of a summary that are words, not values; a probability and a reason id stay. */
const DECISION_SUMMARY_TAILS: readonly { pattern: RegExp; render: (match: RegExpExecArray, translate: TraceLabelTranslate) => string }[] = [
  { pattern: / \(lock [^)]*\)/, render: () => "" },
  { pattern: / · pass (\d+) under (\S+)/, render: (match, translate) => ` · ${translate(textKey("round %pass% under %skill%"), { pass: match[1], skill: match[2] })}` },
  { pattern: / · pass (\d+)/, render: (match, translate) => ` · ${translate(textKey("round %pass%"), { pass: match[1] })}` },
  { pattern: / \(not told to the model\)/, render: (_match, translate) => ` (${translate(textKey("not told to the model"))})` },
  { pattern: / \(kept, no answer\)/, render: (_match, translate) => ` (${translate(textKey("kept, no answer"))})` },
  { pattern: / \(not applied\)/, render: (_match, translate) => ` (${translate(textKey("not applied"))})` },
  { pattern: / \(not asked: ([^)]+)\)/, render: (match, translate) => ` (${translate(textKey("not asked: %reason%"), { reason: match[1] })})` },
  { pattern: / \(not asked\)/, render: (_match, translate) => ` (${translate(textKey("not asked"))})` },
];

const readSummaryTail = (tail: string, translate: TraceLabelTranslate): string =>
  DECISION_SUMMARY_TAILS.reduce((text, { pattern, render }) => {
    const match = pattern.exec(text);
    return match === null ? text : text.slice(0, match.index) + render(match, translate) + text.slice(match.index + match[0].length);
  }, tail);

/**
 * A decision's summary (`decision.resultSummary`) in the reader's words, for every form the package writes: the head
 * through its key, what follows it (` · P 0.95`, ` · pass 2 under …`, ` (not told to the model)`) with its words
 * translated and its values (probabilities, reason ids) as they came. Skill, tool, widget and language names stay as
 * the server wrote them. Null for a summary in another form: the caller shows it as it came.
 */
export const describeTraceDecisionSummary = (
  summary: string | null | undefined,
  translate: TraceLabelTranslate = translateWithChatTexts,
): string | null => {
  const text = readText(summary);
  if (text === null) return null;
  for (const rule of DECISION_SUMMARY_RULES) {
    const match = rule.pattern.exec(text);
    if (match === null) continue;
    const tail = text.slice(match[0].length);
    if (tail !== "" && !tail.startsWith(" · ") && !tail.startsWith(" (")) continue;
    const head = rule.values ? translate(rule.key, rule.values(match, translate)) : translate(rule.key);
    return head + readSummaryTail(tail, translate);
  }
  return null;
};
