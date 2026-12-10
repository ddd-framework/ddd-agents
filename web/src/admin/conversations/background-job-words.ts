import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import type { ConversationToolCallOutcome } from "../../contract/conversation-trace";
import { describeToolInWords, type OutcomeTranslate } from "./outcome-words";

/** The translation context of the sentences of a background job by its kind. */
export const AGENT_BACKGROUND_JOB_KIND_CONTEXT = "agent-background-job-kind";

/**
 * The sentence of a job by its kind (`AgentBackgroundJob::$kind`), in the reader's language: the stored label is the
 * provider's English text for the agent and never shown. `%target%` is the target of the call that started the job,
 * `%tool%` its tool in words.
 */
export const AGENT_BACKGROUND_JOB_KIND_TEXTS: Readonly<Record<string, { withTarget: string; withoutTarget: string }>> = {
  "browser.download": {
    withTarget: m("Download of %target%", { context: "agent-background-job-kind" }),
    withoutTarget: m("Download of a web page", { context: "agent-background-job-kind" }),
  },
  "sandbox.exec": {
    withTarget: m("Command in the sandbox: %target%", { context: "agent-background-job-kind" }),
    withoutTarget: m("Command in the sandbox", { context: "agent-background-job-kind" }),
  },
  "tool.call": {
    withTarget: m("%tool% for %target%", { context: "agent-background-job-kind" }),
    withoutTarget: m("%tool% in the background", { context: "agent-background-job-kind" }),
  },
  timer: {
    withTarget: m("Wake-up: %target%", { context: "agent-background-job-kind" }),
    withoutTarget: m("Wake-up", { context: "agent-background-job-kind" }),
  },
};

const BACKGROUND_JOB_FALLBACK_TEXT = m("Background job", { context: "agent-background-jobs" });

/**
 * The kinds whose stored label is data, not a sentence: a command's text, the note of a wake-up. Without a call's
 * target the label stands as the target; the label of another kind is the provider's English text and never shown.
 */
const KINDS_WITH_DATA_LABEL: ReadonlySet<string> = new Set(["sandbox.exec", "timer"]);

/** What a job did, as far as the screen knows it: its kind, the tool that started it and that call's outcome. */
export interface BackgroundJobFacts {
  kind: string | null;
  toolName: string | null;
  /** The outcome of the call that started the job; its target names what the job worked on. */
  outcome?: ConversationToolCallOutcome | null;
  /** The stored label: the target of a kind whose label is data (a command, a wake-up's note). */
  label?: string | null;
}

/**
 * The sentence of a job in the reader's language ("Download of de.wikipedia.org"): by its kind, with the target of the
 * call that started it; a kind the screen does not know reads as its tool in words, else "Background job".
 */
export const describeBackgroundJob = (job: BackgroundJobFacts, translate: OutcomeTranslate): string => {
  const dataLabel = job.kind !== null && KINDS_WITH_DATA_LABEL.has(job.kind) ? job.label?.trim() || null : null;
  const target = job.outcome?.target?.label?.trim() || dataLabel;
  const toolWords = describeToolInWords(job.toolName, null);
  const texts = job.kind !== null && Object.hasOwn(AGENT_BACKGROUND_JOB_KIND_TEXTS, job.kind) ? AGENT_BACKGROUND_JOB_KIND_TEXTS[job.kind] : null;
  if (texts === null) {
    return toolWords ?? translate(BACKGROUND_JOB_FALLBACK_TEXT, { context: "agent-background-jobs" });
  }
  // a text that names the tool needs it: without one the text without target stands
  const needsTool = (text: string) => text.includes("%tool%");
  const text = target !== null && !(needsTool(texts.withTarget) && toolWords === null) ? texts.withTarget : texts.withoutTarget;
  if (needsTool(text) && toolWords === null) return translate(BACKGROUND_JOB_FALLBACK_TEXT, { context: "agent-background-jobs" });
  return translate(text, { context: AGENT_BACKGROUND_JOB_KIND_CONTEXT, replacements: { target: target ?? "", tool: toolWords ?? "" } });
};
