import { m } from "@mgamadeus/ddd-admin-ui/i18n";
import { describeTraceDecisionSite, describeTraceSignal, type TraceLabelTranslate } from "../../chat/trace/trace-labels";
import type { AgentInspectDecision, AgentInspectStep } from "./agent-inspect-types";

// The words of the steps the trace carries without a line of their own: side decisions and signals. Pure (the
// translation comes in as a function), so the lines are covered by tests.

export const AGENT_DECISION_STATUS_CONTEXT = "agent-decision-status";

/** How a side decision ended, in words (the keys are the server's statuses in lowercase). */
export const AGENT_DECISION_STATUS_LABELS: Readonly<Record<string, string>> = {
  decided: m("decided", { context: "agent-decision-status" }),
  applied: m("applied", { context: "agent-decision-status" }),
  shadow: m("recorded only", { context: "agent-decision-status" }),
  fallback: m("fallback", { context: "agent-decision-status" }),
  skipped: m("skipped", { context: "agent-decision-status" }),
};

export const AGENT_DECISION_ENGINE_CONTEXT = "agent-decision-engine";

/** What decided, in words; another engine shows the server's label, else its name. */
export const AGENT_DECISION_ENGINE_LABELS: Readonly<Record<string, string>> = {
  decisionModel: m("decision model", { context: "agent-decision-engine" }),
  rule: m("rule", { context: "agent-decision-engine" }),
  default: m("default, no answer", { context: "agent-decision-engine" }),
};

/** Translates a text key in a context (`useTranslate().t` bound to the context). */
export type TranslateInContext = (text: string, context: string) => string;

export type AgentDecisionStatusTone = "neutral" | "success" | "warning" | "info";

export interface AgentDecisionWords {
  /** The site in words ("Skill preload"): the server's label, else the site's id in words. */
  site: string | null;
  /** What decided ("decision model", "Jev", "rule · precondition"); null when the step does not say. */
  engine: string | null;
  /** The end in words ("applied"). */
  status: string | null;
  /** The tone of the end: a fallback is a warning, an applied decision a success. */
  statusTone: AgentDecisionStatusTone;
  summary: string | null;
}

/** An id in camel case as words (`skillPreload` → `Skill preload`); anything else stays as it is. */
export const wordsOfIdentifier = (identifier: string): string => {
  if (!/^[a-z][A-Za-z0-9]*$/.test(identifier)) return identifier;
  const words = identifier.replace(/([a-z0-9])([A-Z])/g, "$1 $2").toLowerCase();
  return `${words[0].toUpperCase()}${words.slice(1)}`;
};

const STATUS_TONES: Readonly<Record<string, AgentDecisionStatusTone>> = { applied: "success", fallback: "warning", shadow: "info" };

/** A label translation that leaves the key as it is (tests, a caller without a text store). */
const keepLabel: TraceLabelTranslate = (text) => text;

/**
 * The words of a side decision: where it was taken (the stable words of a known site, `translateLabel`; else the
 * server's label, else the id in words), what decided, how it ended and what came out.
 */
export const describeAgentDecision = (decision: AgentInspectDecision, translate: TranslateInContext, translateLabel: TraceLabelTranslate = keepLabel): AgentDecisionWords => {
  const statusKey = decision.status?.toLowerCase() ?? null;
  const status =
    statusKey !== null && Object.hasOwn(AGENT_DECISION_STATUS_LABELS, statusKey)
      ? translate(AGENT_DECISION_STATUS_LABELS[statusKey], AGENT_DECISION_STATUS_CONTEXT)
      : decision.status;
  const engine =
    decision.engineLabel ??
    (decision.engine !== null && Object.hasOwn(AGENT_DECISION_ENGINE_LABELS, decision.engine)
      ? translate(AGENT_DECISION_ENGINE_LABELS[decision.engine], AGENT_DECISION_ENGINE_CONTEXT)
      : decision.engine === null
        ? null
        : wordsOfIdentifier(decision.engine));
  return {
    site: describeTraceDecisionSite(decision.site, decision.siteLabel, translateLabel),
    engine,
    status,
    statusTone: statusKey !== null && Object.hasOwn(STATUS_TONES, statusKey) ? STATUS_TONES[statusKey] : "neutral",
    summary: decision.resultSummary ?? decision.skipReason ?? decision.fallbackReason,
  };
};

/** One line for the row of a side decision: `Skill preload · decision model · applied: preloaded Agent.Sandbox.Shell`. */
export const agentDecisionLine = (words: AgentDecisionWords): string | null => {
  const head = [words.site, words.engine, words.status].filter((part): part is string => part !== null && part !== "").join(" · ");
  if (head === "") return words.summary;
  return words.summary ? `${head}: ${words.summary}` : head;
};

/**
 * A JSON text set out over lines for reading. A text that is no whole JSON (a cut excerpt, a plain text) comes back
 * as it is: showing it unformatted is the right answer for it, so the parser's refusal is the signal, not a failure.
 */
export const formatJsonForReading = (text: string): string => {
  const trimmedText = text.trim();
  if (!trimmedText.startsWith("{") && !trimmedText.startsWith("[")) return text;
  try {
    return JSON.stringify(JSON.parse(trimmedText), null, 2);
  } catch {
    return text;
  }
};

/** The longest signal text a row shows. */
const SIGNAL_LINE_MAX_CHARS = 120;

/**
 * The step with the line of its row: a side decision by its words (site, what decided, end, result — more than the
 * server's own short line), a signal without a line by its name in words (`describeTraceSignal`: its tag, else its
 * source) and the start of its text. Every other step comes back as it is. `translateLabel` translates the stable
 * words of the trace values (`chat/trace/trace-labels.ts`).
 */
export const withInspectStepLine = (step: AgentInspectStep, translate: TranslateInContext, translateLabel: TraceLabelTranslate = keepLabel): AgentInspectStep => {
  if (step.kind === "DECISION" && step.decision !== null) {
    const line = agentDecisionLine(describeAgentDecision(step.decision, translate, translateLabel));
    return line === null || line === step.line ? step : { ...step, line };
  }
  if (step.line) return step;
  if (step.kind === "SIGNAL" && (step.signalSource || step.signalText)) {
    const text = (step.signalText ?? "").replace(/\s+/g, " ").trim();
    const shownText = text.length > SIGNAL_LINE_MAX_CHARS ? `${text.slice(0, SIGNAL_LINE_MAX_CHARS)}…` : text;
    const signalName = describeTraceSignal(step.signal?.tag ?? step.signal?.kind ?? null, step.signalSource, null, translateLabel);
    return { ...step, line: [signalName, shownText].filter((part) => part !== null && part !== "").join(": ") };
  }
  return step;
};
