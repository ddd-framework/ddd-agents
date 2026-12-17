import { useMemo } from "react";
import { useAgentsOwnerSettings } from "../../provider/AgentsProvider";
import { translateText } from "../../provider/environment";
import type { AgentsIconName } from "../../provider/components";
import type { TraceMountDescription, TraceDescribeMount, TraceStep, TraceStepState, TraceSubAgent } from "./trace-types";

// The words and figures of the trace blocks: durations, token counts, sizes, costs and the state of a step.

/**
 * A date-time of the server as a moment: the server writes UTC without a zone (`2026-11-28 15:31:02`), which a
 * browser would read as local time. A value that names its zone is read as it is. Null for no or an unreadable value.
 */
export const readTraceMoment = (value: string | null | undefined): number | null => {
  if (!value) return null;
  const hasZone = /(?:Z|[+-]\d{2}:?\d{2})$/.test(value);
  const moment = Date.parse(hasZone ? value : `${value.replace(" ", "T")}Z`);
  return Number.isFinite(moment) ? moment : null;
};

/** `m:ss` of a running clock (`0:42`, `12:05`). */
export const formatTraceClock = (elapsedMs: number): string => {
  const elapsedSeconds = Math.max(0, Math.floor(elapsedMs / 1000));
  return `${Math.floor(elapsedSeconds / 60)}:${String(elapsedSeconds % 60).padStart(2, "0")}`;
};

/** The formatters of one locale. */
export interface TraceFormat {
  /** A finished duration: `420 ms`, `4.0 s`, `16.8 s`, `38 s`, `2:05 min`. */
  duration: (durationMs: number) => string;
  /** A count in short form: `812`, `1.2K`, `219K`. */
  count: (value: number) => string;
  /** A whole number with the locale's grouping. */
  number: (value: number) => string;
  /** A file size: `812 B`, `2.1 KB`, `184 KB`, `3.4 MB`. */
  bytes: (sizeInBytes: number) => string;
  /** A cost in US dollars: `$0.022`, `$1.40`. */
  cost: (costInUsd: number) => string;
  /** A clock time of a moment (`15:42`). */
  time: (moment: number) => string;
  /** The locale of the formatters (undefined: the runtime's), e.g. for the plural form of a counted text. */
  locale?: string;
}

/** Builds the formatters of a locale (undefined: the runtime's). */
export const createTraceFormat = (locale?: string | null, timeZone?: string | null): TraceFormat => {
  const localeOrDefault = locale ?? undefined;
  const oneDecimal = new Intl.NumberFormat(localeOrDefault, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const upToOneDecimal = new Intl.NumberFormat(localeOrDefault, { maximumFractionDigits: 1 });
  const whole = new Intl.NumberFormat(localeOrDefault, { maximumFractionDigits: 0 });
  const compact = new Intl.NumberFormat(localeOrDefault, { notation: "compact", maximumFractionDigits: 1 });
  const smallCost = new Intl.NumberFormat(localeOrDefault, { style: "currency", currency: "USD", minimumFractionDigits: 3, maximumFractionDigits: 3 });
  const largeCost = new Intl.NumberFormat(localeOrDefault, { style: "currency", currency: "USD", minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const clockTime = new Intl.DateTimeFormat(localeOrDefault, { hour: "2-digit", minute: "2-digit", timeZone: timeZone ?? undefined });
  return {
    duration: (durationMs) => {
      const safeDurationMs = Math.max(0, durationMs);
      if (safeDurationMs < 1000) return `${whole.format(Math.round(safeDurationMs))} ms`;
      if (safeDurationMs < 10_000) return `${oneDecimal.format(safeDurationMs / 1000)} s`;
      if (safeDurationMs < 60_000) return `${upToOneDecimal.format(safeDurationMs / 1000)} s`;
      return `${formatTraceClock(safeDurationMs)} min`;
    },
    count: (value) => (Math.abs(value) < 1000 ? whole.format(value) : compact.format(value)),
    number: (value) => whole.format(value),
    bytes: (sizeInBytes) => {
      if (sizeInBytes < 1024) return `${whole.format(sizeInBytes)} B`;
      const sizeInKilobytes = sizeInBytes / 1024;
      if (sizeInKilobytes < 10) return `${oneDecimal.format(sizeInKilobytes)} KB`;
      if (sizeInKilobytes < 1024) return `${whole.format(Math.round(sizeInKilobytes))} KB`;
      return `${oneDecimal.format(sizeInKilobytes / 1024)} MB`;
    },
    cost: (costInUsd) => (Math.abs(costInUsd) < 1 ? smallCost.format(costInUsd) : largeCost.format(costInUsd)),
    time: (moment) => clockTime.format(moment),
    locale: localeOrDefault,
  };
};

/** The formatters of the owner's locale (`AgentsEnvironment.useOwnerSettings`), else of the runtime's. */
export const useTraceFormat = (): TraceFormat => {
  const { locale, timeZone } = useAgentsOwnerSettings();
  return useMemo(() => createTraceFormat(locale, timeZone), [locale, timeZone]);
};

/**
 * A stored model name in words, as the server words its `modelLabel`: the provider prefix dropped and underscores as
 * spaces (`OPENAI.GPT6_LUNA` reads "GPT6 LUNA"). For the places where the server sends only the name; null for none.
 */
export const describeTraceModelName = (modelName: string | null | undefined): string | null => {
  if (!modelName) return null;
  const dotPosition = modelName.indexOf(".");
  const nameWithoutProvider = dotPosition !== -1 && dotPosition < modelName.length - 1 ? modelName.slice(dotPosition + 1) : modelName;
  const label = nameWithoutProvider.replace(/_/g, " ").trim();
  return label === "" ? null : label;
};

/**
 * A reasoning effort the server stores as a machine value (`low`, `medium`, …) in the reader's language; an effort the
 * package does not know stays as it is. Null for none.
 */
export const describeTraceEffort = (effort: string | null | undefined): string | null => {
  if (!effort) return null;
  switch (effort) {
    case "minimal":
      return translateText("Minimal", undefined, "agent-effort");
    case "low":
      return translateText("Low", undefined, "agent-effort");
    case "medium":
      return translateText("Medium", undefined, "agent-effort");
    case "high":
      return translateText("High", undefined, "agent-effort");
    case "xhigh":
      return translateText("Very high", undefined, "agent-effort");
    default:
      return effort;
  }
};

/** The first characters of a sha256, as a file block shows it (`9f2c…a41e`). */
export const formatShortSha256 = (sha256: string | null | undefined): string | null => {
  if (!sha256) return null;
  return sha256.length <= 12 ? sha256 : `${sha256.slice(0, 4)}…${sha256.slice(-4)}`;
};

const RUNNING_STATUSES = ["RUNNING", "CANCEL_REQUESTED"];
const DONE_STATUSES = ["COMPLETED", "DONE", "SUCCEEDED"];
const FAILED_STATUSES = ["FAILED", "ERROR", "TIMED_OUT"];
const WAITING_STATUSES = ["PENDING", "QUEUED", "WAITING"];

/** A stored status as a row's state; a status the blocks do not know reads as done. */
export const readTraceStateOfStatus = (status: string | null | undefined): TraceStepState => {
  const normalizedStatus = (status ?? "").toUpperCase();
  if (RUNNING_STATUSES.includes(normalizedStatus)) return "running";
  if (FAILED_STATUSES.includes(normalizedStatus)) return "failed";
  if (WAITING_STATUSES.includes(normalizedStatus)) return "waiting";
  if (normalizedStatus === "CANCELLED") return "cancelled";
  if (DONE_STATUSES.includes(normalizedStatus)) return "done";
  return "done";
};

/** Where a step stands: held for the owner's consent or click waits, an error step failed, else its status says. */
export const readTraceStepState = (
  step: Pick<TraceStep, "kind" | "status" | "isHeldForConsent" | "isAwaitingOwnerClick" | "isRefused" | "terminal">,
): TraceStepState => {
  if (step.isHeldForConsent || step.isAwaitingOwnerClick) return "waiting";
  if (step.kind === "ERROR") return "failed";
  // a call the loop refused by design (`REFUSED`, e.g. a wait while the turn answers its owner) is quiet, never red
  if (step.isRefused || (step.status ?? "").toUpperCase() === "REFUSED") return "cancelled";
  const state = readTraceStateOfStatus(step.status);
  // A command that ended with an exit code other than 0 failed, whatever the call's own status says.
  if (state === "done" && step.terminal && ((step.terminal.exitCode ?? 0) !== 0 || step.terminal.timedOut)) return "failed";
  return state;
};

/** Where a sub-agent stands: the status of its newest run. */
export const readTraceSubAgentState = (subAgent: Pick<TraceSubAgent, "status" | "runs">): TraceStepState => {
  const runs = subAgent.runs ?? [];
  return readTraceStateOfStatus(subAgent.status ?? runs[runs.length - 1]?.status ?? null);
};

/** The lead icon of a step's row. */
export const readTraceStepIcon = (step: TraceStep): AgentsIconName => {
  switch (step.kind) {
    case "THINKING":
      return "thinking";
    case "MODEL_CALL":
      return "model";
    case "SKILL_LOAD":
      return "skill";
    case "SUB_AGENT":
      return "subAgent";
    case "WIDGET":
      return "widget";
    case "COMPACTION":
      return "compaction";
    case "SIGNAL":
      return "signal";
    case "DECISION":
      return "decision";
    case "TASK_PLAN":
      return "steps";
    case "ERROR":
      return "stepError";
    default:
      break;
  }
  if (step.terminal) return "terminal";
  const firstFileChange = step.fileChanges?.[0];
  if (firstFileChange) return readTraceFileChangeIcon(firstFileChange.changeType ?? null);
  if (step.effect === "DELETE") return "fileDelete";
  if (step.effect === "WRITE") return "toolWrite";
  if (step.effect === "WORKSPACE") return "terminal";
  return "toolRead";
};

/** The icon of a file operation. */
export const readTraceFileChangeIcon = (changeType: string | null): AgentsIconName => {
  switch (changeType) {
    case "ADDED":
      return "fileAdd";
    case "DELETED":
      return "fileDelete";
    case "RENAMED":
      return "fileMove";
    case "DIRECTORY_CREATED":
      return "folderAdd";
    case "DOWNLOADED":
      return "fileAdd";
    default:
      return "fileEdit";
  }
};

/** The one-letter mark of a file operation in a file list (A, M, D, R, and + for a new folder). */
export const readTraceFileChangeLetter = (changeType: string | null | undefined): string => {
  switch (changeType) {
    case "ADDED":
      return "A";
    case "DELETED":
      return "D";
    case "RENAMED":
      return "R";
    case "DIRECTORY_CREATED":
      return "+";
    case "DOWNLOADED":
      return "↓";
    default:
      return "M";
  }
};

/** The word of a file operation. */
export const readTraceFileChangeWord = (changeType: string | null | undefined): string => {
  switch (changeType) {
    case "ADDED":
      return translateText("New file");
    case "DELETED":
      return translateText("Deleted");
    case "RENAMED":
      return translateText("Renamed");
    case "DIRECTORY_CREATED":
      return translateText("New folder");
    case "DOWNLOADED":
      return translateText("Downloaded");
    default:
      return translateText("Edited");
  }
};

const DEFAULT_MOUNT_TONES: Readonly<Record<string, TraceMountDescription["tone"]>> = {
  OWN_DRIVE: "own",
  SHARED_DRIVE: "shared",
  EXTERNAL_DRIVE: "external",
};

/** The label and tint of a mount: the host's description, else the mount's name with the tint of its kind. */
export const describeTraceMount = (
  describeMount: TraceDescribeMount | undefined,
  mountKind: string | null | undefined,
  mountName: string | null | undefined,
  driveSpaceId: number | null | undefined,
): TraceMountDescription | null => {
  const defaultTone = DEFAULT_MOUNT_TONES[mountKind ?? ""] ?? "neutral";
  const described = describeMount?.(mountKind ?? null, mountName ?? null, driveSpaceId ?? null);
  if (typeof described === "string") return described === "" ? null : { label: described, tone: defaultTone };
  if (described) return { label: described.label, tone: described.tone ?? defaultTone };
  if (describeMount) return null;
  const label = mountName ?? mountKind ?? null;
  return label ? { label, tone: defaultTone } : null;
};

/** The last segment of a path. */
export const readTraceFileName = (path: string): string => {
  const segments = path.split("/").filter((segment) => segment !== "");
  return segments[segments.length - 1] ?? path;
};

/** JSON text indented for reading; text that is not JSON stays as it is. */
export const prettyPrintTraceJson = (text: string): string => {
  const trimmedText = text.trim();
  if (trimmedText === "" || !/^[[{"]|^-?\d|^(?:true|false|null)$/.test(trimmedText)) return text;
  try {
    return JSON.stringify(JSON.parse(trimmedText), null, 2);
  } catch {
    return text;
  }
};

/** A server id in words: `skillPreload` reads "skill preload", `DECISION_MODEL` "decision model". */
export const readTraceIdInWords = (id: string): string =>
  id
    .replace(/([a-z0-9])([A-Z])/g, "$1 $2")
    .replace(/[_.]+/g, " ")
    .trim()
    .toLowerCase();

const SKILL_CAUSE_LABELS: Readonly<Record<string, () => string>> = {
  MODEL: () => translateText("asked for by the model", undefined, "skill-cause"),
  PRELOAD: () => translateText("loaded without a call", undefined, "skill-cause"),
  TOOL_CALL: () => translateText("loaded by a tool call", undefined, "skill-cause"),
  DECISION_MODEL: () => translateText("decision model", undefined, "skill-cause"),
  PLAN_ITEM: () => translateText("plan item", undefined, "skill-cause"),
  STRUCTURAL: () => translateText("conversation setup", undefined, "skill-cause"),
  ALWAYS_LOADED: () => translateText("always loaded", undefined, "skill-cause"),
};

/**
 * What loaded a skill, in words. The server names a cause in capitals (`DECISION_MODEL`) or in camel case
 * (`decisionModel`); a cause the blocks do not know reads as its id in words.
 */
export const describeTraceSkillCause = (cause: string | null | undefined): string | null => {
  if (!cause) return null;
  const key = cause.replace(/([a-z0-9])([A-Z])/g, "$1_$2").toUpperCase();
  return SKILL_CAUSE_LABELS[key]?.() ?? readTraceIdInWords(cause);
};

/**
 * The result of a sub-agent's run as text. A run that only executed one tool (a background tool job) stores the
 * tool's answer as it came — a JSON object with `content: [{ type: "text", text }]` — and its texts are what a reader
 * wants; every other result is returned as it is. Null for no result.
 */
export const readTraceRunResultText = (result: string | null | undefined): string | null => {
  if (result == null) return null;
  const trimmed = result.trim();
  if (trimmed === "") return null;
  if (!trimmed.startsWith("{") || !trimmed.endsWith("}")) return result;
  let parsed: unknown;
  try {
    parsed = JSON.parse(trimmed);
  } catch {
    // Not JSON after all (a text that starts with a brace): shown as it is.
    return result;
  }
  const content = (parsed as { content?: unknown } | null)?.content;
  if (!Array.isArray(content)) return result;
  const texts = content.flatMap((part) => {
    const text = (part as { type?: unknown; text?: unknown } | null)?.text;
    return (part as { type?: unknown } | null)?.type === "text" && typeof text === "string" && text !== "" ? [text] : [];
  });
  return texts.length > 0 ? texts.join("\n\n") : result;
};
