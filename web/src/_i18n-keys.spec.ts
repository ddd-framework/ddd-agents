import { execFileSync } from "node:child_process";
import * as fs from "node:fs";
import * as path from "node:path";
import { describe, expect, test } from "vitest";
import { DEFAULT_AGENTS_TEXTS } from "./provider/environment";
import englishPluralTexts from "./provider/english-plural-texts.json";
import translatorHints from "./provider/i18n-hints.json";

/**
 * `i18n-keys.json`, the manifest of the package's text keys: it is what the sources give (`pnpm i18n-keys` rewrites it),
 * and it lists the chat's own texts — the activity line, the composer, the empty and loading states, the error card.
 * The generator runs as its own process: esbuild, which it transforms the sources with, does not run under jsdom.
 */

const packageDir = path.resolve(__dirname, "..");
const generatorScript = path.join(packageDir, "scripts", "i18n-keys.mjs");
const committedManifestText = () => fs.readFileSync(path.join(packageDir, "src", "i18n-keys.json"), "utf-8");
const generateManifestText = (): string => execFileSync(process.execPath, [generatorScript], { cwd: packageDir, encoding: "utf-8", maxBuffer: 64 * 1024 * 1024 });

interface I18nKeyEntry {
  key: string;
  defaultText: string;
  defaultTextOther?: string;
  placeholders: string[];
  contexts: string[];
  usedIn: string[];
  hint?: string;
}

describe("i18n-keys.json", () => {
  test("is fresh: the committed manifest is what the sources give", () => {
    expect(committedManifestText()).toBe(generateManifestText());
  });

  test("a literal key's context is a literal too: a context in a constant is invisible to a host's text export", () => {
    const sourceFiles = (fs.readdirSync(path.join(packageDir, "src"), { recursive: true }) as string[])
      .filter((file) => /\.tsx?$/.test(file) && !/(^|\/)_[^/]*\.(spec|test)\.tsx?$/.test(file))
      .map((file) => path.join("src", file));
    const callsWithConstantContext = sourceFiles.flatMap((file) =>
      fs
        .readFileSync(path.join(packageDir, file), "utf-8")
        .split("\n")
        .flatMap((line, index) => (/\bt\("(?:[^"\\]|\\.)+", \{[^}(]*?\bcontext: [A-Za-z_$][\w$]*\s*[,}]/.test(line) ? [`${file}:${index + 1}`] : [])),
    );
    expect(callsWithConstantContext).toEqual([]);
  });

  test("every key can be stored as a host's translation key: at most 255 characters, no markup", () => {
    const { keys } = JSON.parse(committedManifestText()) as { keys: I18nKeyEntry[] };
    const unstorableKeys = keys.filter((entry) => [...entry.key].length > 255 || /<[A-Za-z!/][^<>]*>/.test(entry.key)).map((entry) => entry.key);
    expect(unstorableKeys).toEqual([]);
  });

  test("lists the chat's texts with their English default, placeholders, contexts and files", () => {
    const { keys } = JSON.parse(committedManifestText()) as { keys: I18nKeyEntry[] };
    const entryOf = (key: string) => keys.find((entry) => entry.key === key);

    expect(entryOf("Working on it…")?.usedIn).toContain("src/chat/AgentChatActivityIndicator/AgentChatActivityIndicator.tsx");
    expect(entryOf("Ask anything")?.usedIn).toContain("src/chat/ConversationMessageInput/ConversationMessageInput.tsx");
    expect(entryOf("Loading older messages…")).toBeDefined();
    expect(entryOf("Network error")?.usedIn).toContain("src/chat/ConversationErrorWidget/ConversationErrorWidget.tsx");
    expect(entryOf("You declined a voice chat with %agentName%")).toMatchObject({
      defaultText: "You declined a voice chat with %agentName%",
      placeholders: ["agentName"],
    });
    expect(entryOf("%count% place")?.contexts).toEqual(["one", "other"]);
    // asked with a context in one place and without one in another: the use without is the empty context, first
    expect(entryOf("Background job")?.contexts).toEqual(["", "agent-background-jobs"]);
    expect(entryOf("timed out")?.contexts).toEqual(["", "background-job-state"]);
    expect(entryOf("Declined")?.contexts).toEqual(["", "agent-voice-call-end-reason"]);
    // a marker in a table another file translates without a context (the connection widgets) is a use without one,
    // although the admin screens ask the same text with a context
    expect(entryOf("Calendar")?.contexts).toEqual(["", "agent-connection-capability", "agent-connection-read-boundary"]);
    expect(entryOf("Read only")?.contexts).toEqual(["", "agent-connection-account", "agent-connection-drive"]);
    expect(entryOf("Connected")?.contexts).toEqual(["", "agent-connection-operation", "agent-connection-status"]);
    // a marker a translate call of the same file reaches takes that call's contexts only
    expect(entryOf("Confirm %count% selection")?.contexts).toEqual(["one", "other"]);
    // asked only without a context, or only with contexts: no empty context
    expect(entryOf("Background tasks")?.contexts).toEqual([]);
    expect(entryOf("No background jobs")?.contexts).toEqual(["agent-background-jobs"]);
    // A text the package shows as it is (a model's words, a number) is no key.
    expect(keys.every((entry) => /\p{L}/u.test(entry.key))).toBe(true);
  });

  test("gives a counted key its English plural: in the manifest and in the package's default texts", () => {
    const { keys } = JSON.parse(committedManifestText()) as { keys: I18nKeyEntry[] };
    const entryOf = (key: string) => keys.find((entry) => entry.key === key);

    expect(entryOf("%count% contact")).toMatchObject({ defaultText: "%count% contact", defaultTextOther: "%count% contacts" });
    expect(entryOf("and %count% more person")?.defaultTextOther).toBe("and %count% more people");
    // a key that is its own plural keeps it; a key never counted has none
    expect(entryOf("%count% files")?.defaultTextOther).toBe("%count% files");
    expect(entryOf("Ask anything")?.defaultTextOther).toBeUndefined();
    // every key asked in "one" and "other" has a plural, and every plural a key
    for (const entry of keys.filter((candidate) => candidate.contexts.includes("one") && candidate.contexts.includes("other"))) {
      expect(Object.hasOwn(englishPluralTexts, entry.key), entry.key).toBe(true);
    }
    for (const key of Object.keys(englishPluralTexts)) expect(entryOf(key), key).toBeDefined();

    expect(DEFAULT_AGENTS_TEXTS.translate("%count% contact", { count: 1 }, "one")).toBe("1 contact");
    expect(DEFAULT_AGENTS_TEXTS.translate("%count% contact", { count: 3 }, "other")).toBe("3 contacts");
    expect(DEFAULT_AGENTS_TEXTS.translate("%count% files", { count: 3 }, "other")).toBe("3 files");
    expect(DEFAULT_AGENTS_TEXTS.translate("Ask anything")).toBe("Ask anything");
  });

  test("carries the translator hints of the new texts, each naming a key", () => {
    const { keys } = JSON.parse(committedManifestText()) as { keys: I18nKeyEntry[] };
    const entryOf = (key: string) => keys.find((entry) => entry.key === key);

    for (const key of ["1 file shown here was removed, or you may not open it."]) {
      expect(entryOf(key)?.hint, key).toMatch(/\w/);
    }
    // a key without a note in the hints file has none in the manifest
    const keyWithoutHint = keys.find((entry) => !Object.hasOwn(translatorHints, entry.key));
    expect(keyWithoutHint, "a key without a hint").toBeDefined();
    expect(keyWithoutHint?.hint).toBeUndefined();
    for (const [key, hint] of Object.entries(translatorHints)) expect(entryOf(key)?.hint, key).toBe(hint);
  });

  test("gives every key a translator hint, except the old keys of the list, which only shrinks", () => {
    const { keys } = JSON.parse(committedManifestText()) as { keys: I18nKeyEntry[] };
    const entryOf = (key: string) => keys.find((entry) => entry.key === key);
    const keysAllowedWithoutHint = JSON.parse(fs.readFileSync(path.join(packageDir, "scripts", "i18n-keys-without-hint.json"), "utf-8")) as string[];
    const allowedKeys = new Set<string>(keysAllowedWithoutHint);
    expect(keys.filter((entry) => !entry.hint && !allowedKeys.has(entry.key)).map((entry) => entry.key)).toEqual([]);
    // the list holds only keys that still lack a hint
    for (const key of keysAllowedWithoutHint) expect(entryOf(key)?.hint, key).toBeUndefined();
    // the texts of the file search card carry their hints
    for (const key of ["%count% hits", "Search again", "Search for ", "Page %number%", "Use %count% in my next message"]) {
      expect(entryOf(key)?.hint, key).toMatch(/file search|search hit|passage/);
    }
    // the generator itself refuses a new key without a hint (the freshness test above runs it)
    expect(fs.readFileSync(generatorScript, "utf-8")).toContain("has no translator hint");
  });
});
