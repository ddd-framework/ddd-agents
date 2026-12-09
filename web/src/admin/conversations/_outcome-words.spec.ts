import { describe, expect, it } from "vitest";
import type { ConversationToolCallOutcome } from "../../contract/conversation-trace";
import type { AgentInspectStep } from "./agent-inspect-types";
import {
  composeOutcomeSentence,
  describeNotableIssue,
  describeNotableIssueShort,
  describeOutcomeAction,
  describeOutcomeCount,
  describeOutcomeIssue,
  describeOutcomeFactLabel,
  describeOutcomeNote,
  describeOutcomePhase,
  foldRepeatedSteps,
  formatByteSize,
  type OutcomeTranslate,
  readDetachWait,
  wordsOfOutcomeKey,
} from "./outcome-words";

/** A host's German texts of the browser package's keys, by `<key>__<context>`; any other key reads as itself. */
const GERMAN: Readonly<Record<string, string>> = {
  "web.pageSaved__agent-outcome-action": "Seite %target% gespeichert",
  "files__agent-outcome-unit": "{count, plural, one {# Datei} other {# Dateien}}",
  "logo__agent-outcome-subject": "Logo",
  "NOT_FOUND__agent-outcome-reason": "nicht gefunden",
  "redirected__agent-outcome-note": "Weitergeleitet nach %to%",
};

/** The admin UI's translate in small: the text of the key, placeholders and a plural filled; the key without one. */
const createTranslate =
  (texts: Readonly<Record<string, string>>): OutcomeTranslate =>
  (text, options) => {
    const translated = texts[`${text}__${options?.context ?? ""}`] ?? text;
    const counted =
      options?.count !== undefined
        ? translated.replace(/\{count, plural, one \{([^}]*)\} other \{([^}]*)\}\}/, (_match, one: string, other: string) => (options.count === 1 ? one : other).replace("#", String(options.count)))
        : translated;
    return counted.replace(/%(\w+)%/g, (match, name: string) => String(options?.replacements?.[name] ?? match));
  };

const translateGerman = createTranslate(GERMAN);

/** No host texts: every key reads as itself (English placeholders filled, plurals chosen). */
const translateEnglish = createTranslate({});

const formatNumber = (value: number) => String(value);

const pageSaved: ConversationToolCallOutcome = {
  actionKey: "web.pageSaved",
  target: { label: "example.com", kind: "URL", reference: null },
  status: "PARTIAL",
  counts: [{ unitKey: "files", value: 2 }],
  issues: [{ subjectKey: "logo", subjectLabel: null, reasonCode: "NOT_FOUND", severity: "WARNING" }],
  notes: [{ noteKey: "redirected", parameters: { to: "example.com/fi-fi" } }],
  attemptKey: "logo@example.com",
  phases: [],
  order: [],
  fileReferences: [],
  omittedFileReferenceCount: 0,
};

describe("outcome words", () => {
  it("composes the step's sentence from the host's texts", () => {
    expect(composeOutcomeSentence(pageSaved, translateGerman, formatNumber)).toBe("Seite example.com gespeichert · 2 Dateien · Logo nicht gefunden");
  });

  it("falls back to the words of a key the host has no text for, and to the package's words of a common reason", () => {
    expect(composeOutcomeSentence({ ...pageSaved, actionKey: "web.pageTranslated" }, translateEnglish, formatNumber)).toBe("Page translated: example.com · 2 files · Logo not found");
    expect(wordsOfOutcomeKey("web.pageSaved")).toBe("Page saved");
    expect(wordsOfOutcomeKey("NOT_FETCHED")).toBe("Not fetched");
    expect(describeOutcomeIssue({ subjectKey: null, subjectLabel: null, reasonCode: "SOMETHING_ODD" }, translateEnglish)).toBe("Something odd");
  });

  it("gives the keys the agent packages report their English texts, with or without a target", () => {
    expect(composeOutcomeSentence(pageSaved, translateEnglish, formatNumber)).toBe("Saved the page example.com · 2 files · Logo not found");
    expect(describeOutcomeAction({ ...pageSaved, actionKey: "files.copied", target: null }, translateEnglish)).toBe("Copied files");
    expect(describeOutcomeAction({ ...pageSaved, actionKey: "web.assetsListed", target: null }, translateEnglish)).toBe("Listed the assets");
    expect(describeOutcomeAction({ ...pageSaved, actionKey: "chat.posted", target: { label: "#int-support", kind: "CHANNEL", reference: null } }, translateEnglish)).toBe("Posted in #int-support");
    expect(describeOutcomeCount({ unitKey: "images", value: 66 }, translateEnglish, formatNumber)).toBe("66 images");
    expect(describeOutcomeCount({ unitKey: "rides", value: 1 }, translateEnglish, formatNumber)).toBe("1 ride");
    expect(describeOutcomePhase("capture", translateEnglish)).toBe("captures the page");
    expect(describeOutcomeNote({ noteKey: "web.redirected", parameters: { target: "example.com/fi-fi" } }, translateEnglish)).toBe("Redirected to example.com/fi-fi");
    // a parameter the text does not name: the words and the values
    expect(describeOutcomeNote({ noteKey: "web.redirected", parameters: { to: "example.com/fi-fi" } }, translateEnglish)).toBe("Redirected: example.com/fi-fi");
    expect(describeOutcomeIssue({ subjectKey: null, subjectLabel: "a.pdf", reasonCode: "CONFLICT" }, translateEnglish)).toBe("a.pdf in conflict with another change");
    expect(describeOutcomeAction({ ...pageSaved, actionKey: "sandbox.commandRan", target: { label: "python build_report.py", kind: "COMMAND", reference: null } }, translateEnglish)).toBe("Ran python build_report.py");
    expect(describeOutcomeAction({ ...pageSaved, actionKey: "web.logoCandidatesListed" }, translateEnglish)).toBe("Listed logo candidates of example.com");
    expect(describeOutcomeCount({ unitKey: "candidates", value: 3 }, translateEnglish, formatNumber)).toBe("3 candidates");
    expect(describeOutcomeNote({ noteKey: "web.runsInBackground", parameters: { job: "7" } }, translateEnglish)).toBe("Goes on in background job #7");
    expect(describeOutcomeNote({ noteKey: "sandbox.detached", parameters: { job: "9" } }, translateEnglish)).toBe("Goes on as background job #9");
    expect(describeOutcomeFactLabel("sandbox.exitCode", translateEnglish)).toBe("Exit code");
  });

  it("names the target after a text without the placeholder and leaves an info out of the sentence", () => {
    const translate: OutcomeTranslate = (text, options) => (text === "chat.posted" ? "Im Kanal gepostet" : translateEnglish(text, options));
    const posted: ConversationToolCallOutcome = { ...pageSaved, actionKey: "chat.posted", target: { label: "#int-support", kind: "CHANNEL", reference: null }, counts: [], issues: [{ subjectKey: null, subjectLabel: "Thread", reasonCode: "EMPTY", severity: "INFO" }] };
    expect(describeOutcomeAction(posted, translate)).toBe("Im Kanal gepostet #int-support");
    expect(composeOutcomeSentence(posted, translate, formatNumber)).toBe("Im Kanal gepostet #int-support");
  });

  it("words counts, notes and a subject label as stored", () => {
    expect(describeOutcomeCount({ unitKey: "files", value: 1 }, translateGerman, formatNumber)).toBe("1 Datei");
    expect(describeOutcomeCount({ unitKey: "imageCount", value: 66 }, translateEnglish, formatNumber)).toBe("66 image count");
    expect(describeOutcomeNote(pageSaved.notes[0], translateGerman)).toBe("Weitergeleitet nach example.com/fi-fi");
    expect(describeOutcomeNote({ noteKey: "fetchedFrom", parameters: { country: "FI" } }, translateEnglish)).toBe("Fetched from: FI");
    expect(describeOutcomeIssue({ subjectKey: "logo", subjectLabel: "Firmenlogo", reasonCode: "NOT_FOUND" }, translateGerman)).toBe("Firmenlogo nicht gefunden");
  });

  it("folds identical calls in a row into one row with a count and the summed duration, never across others", () => {
    const readManifest = (stepId: string, durationMs: number) =>
      ({
        key: stepId,
        stepId,
        kind: "TOOL_CALL",
        toolName: "readDocument",
        status: "COMPLETED",
        durationMs,
        outcome: { ...pageSaved, actionKey: "files.documentRead", target: { label: "manifest.json", kind: "FILE", reference: null }, status: "DONE", issues: [] },
      }) as unknown as AgentInspectStep;
    const other = { ...readManifest("m3.call", 10), toolName: "browserNavigate" } as AgentInspectStep;
    const folded = foldRepeatedSteps([readManifest("m1.call", 172), readManifest("m2.call", 172), other, readManifest("m4.call", 5)]);
    expect(folded.map((step) => step.stepId)).toEqual(["m1.call", "m3.call", "m4.call"]);
    expect(folded[0]).toMatchObject({ repeatCount: 2, repeatedStepIds: ["m2.call"], durationMs: 344 });
    expect(folded[2].repeatCount).toBeUndefined();
    expect(foldRepeatedSteps([readManifest("m1.call", 1), readManifest("m2.call", 1)], "m2.call"), "the focused step keeps its row").toHaveLength(2);
  });

  it("reads the wait against the detach window", () => {
    expect(readDetachWait({ foregroundMs: 211_000, detachWindowMs: 30_000 })).toEqual({ foregroundMs: 211_000, detachWindowMs: 30_000, overMs: 181_000, exceeds: true });
    expect(readDetachWait({ foregroundMs: 13_000, detachWindowMs: 30_000 })?.exceeds).toBe(false);
    expect(readDetachWait({ foregroundMs: null, detachWindowMs: 30_000 })).toBeNull();
  });

  it("words the notable issues of a round, long for the head and short for the round", () => {
    const attempts = { kind: "ATTEMPTS_WITHOUT_SUCCESS", turnNumber: 1, stepId: "m9.call", toolName: null, attemptKey: "logo@example.com", subjectKey: null, subjectLabel: null, reasonCode: "NOT_FOUND", count: 3, limitMs: null, valueMs: null } as const;
    const duration = (milliseconds: number) => `${Math.round(milliseconds / 1000)} s`;
    expect(describeNotableIssue(attempts, translateEnglish, duration)).toBe("3 attempts for Logo without a result");
    expect(describeNotableIssueShort(attempts, translateEnglish, duration)).toBe("3 attempts without Logo");
    expect(describeNotableIssueShort({ ...attempts, kind: "OVER_DETACH_WINDOW", valueMs: 211_000 }, translateEnglish, duration)).toBe("211 s waited");
    expect(describeNotableIssueShort({ ...attempts, kind: "FILES_NOT_RELEASED", count: 50 }, translateEnglish, duration)).toBe("50 in the scan");
  });

  it("writes a size short", () => {
    expect(formatByteSize(38_000, "en")).toBe("38 KB");
    expect(formatByteSize(1_900_000, "de")).toBe("1,9 MB");
    expect(formatByteSize(512, "en")).toBe("512 B");
  });
});
