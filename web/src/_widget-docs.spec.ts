import * as fs from "node:fs";
import * as path from "node:path";
import { describe, expect, test } from "vitest";
import { registerFileSearchResultsWidget } from "./admin-chat-widgets/registerFileSearchResultsWidget";
import { registerScheduleOrderApprovalWidget } from "./admin-chat-widgets/registerScheduleOrderApprovalWidget";
import type { RegisterScheduleOrderApprovalWidgetOptions } from "./admin-chat-widgets/registerScheduleOrderApprovalWidget";
import { conversationWidgetRegistry } from "./renderer/conversationWidgetRegistry";

/**
 * Every widget the package registers ships its widget doc: a `.md` with frontmatter (`name` = the wire name,
 * `emitter`, `summary`, optional `canvas`, `status`, `featureFlag`) that `package.json` exports to its copy below
 * `dist/files/`. A host builds its widget index from the shipped docs and checks it against its registry: a doc that
 * stays in `src` (not exported) or a registered widget without one fails there. The opt-in widgets of
 * `admin/chat-widgets` count as registered here (their registration functions are called below).
 */

const packageDir = path.resolve(__dirname, "..");
const sourceDir = path.join(packageDir, "src");
const filesTargetPrefix = "./dist/files/";
const docFolders = ["widgets", "kit", "admin-chat-widgets"];
const emitters = ["agent", "frontend", "customer", "tool", "none"];

registerFileSearchResultsWidget();
registerScheduleOrderApprovalWidget({} as RegisterScheduleOrderApprovalWidgetOptions);

interface WidgetDoc {
  file: string;
  fields: Record<string, string>;
}

/** `key: value` lines between the first two `---` lines, or null when the file has no frontmatter. */
const readFrontmatter = (markdown: string): Record<string, string> | null => {
  const lines = markdown.split("\n");
  if (lines[0] !== "---") return null;
  const end = lines.indexOf("---", 1);
  if (end === -1) return null;
  const fields: Record<string, string> = {};
  for (const line of lines.slice(1, end)) {
    const match = /^([A-Za-z][A-Za-z0-9_]*):\s*(.*)$/.exec(line);
    if (match) fields[match[1]] = match[2].trim();
  }
  return fields;
};

const findMarkdownFilesBelow = (directory: string): string[] => {
  const markdownFiles: string[] = [];
  for (const directoryEntry of fs.readdirSync(directory, { withFileTypes: true })) {
    const entryPath = path.join(directory, directoryEntry.name);
    if (directoryEntry.isDirectory()) markdownFiles.push(...findMarkdownFilesBelow(entryPath));
    else if (directoryEntry.name.endsWith(".md")) markdownFiles.push(path.relative(sourceDir, entryPath).split(path.sep).join("/"));
  }
  return markdownFiles;
};

/** Every widget doc below the doc folders of `src` (a `.md` whose frontmatter names a widget). */
const sourceWidgetDocs: WidgetDoc[] = docFolders
  .flatMap((folder) => findMarkdownFilesBelow(path.join(sourceDir, folder)))
  .map((file) => ({ file, fields: readFrontmatter(fs.readFileSync(path.join(sourceDir, file), "utf-8")) }))
  .filter((doc): doc is WidgetDoc => doc.fields !== null && typeof doc.fields.name === "string" && doc.fields.name !== "");

const packageExports = JSON.parse(fs.readFileSync(path.join(packageDir, "package.json"), "utf-8")).exports as Record<string, unknown>;
const isExported = (file: string): boolean => packageExports[`./${file}`] === `${filesTargetPrefix}${file}`;
const shippedWidgetDocs = sourceWidgetDocs.filter((doc) => isExported(doc.file));
const registeredEntries = conversationWidgetRegistry.widgets;

describe("the widget docs of the package", () => {
  test("every widget doc below src is exported to its dist/files copy", () => {
    expect(sourceWidgetDocs.filter((doc) => !isExported(doc.file)).map((doc) => doc.file)).toEqual([]);
  });

  test("every registered widget ships exactly one doc under its wire name, and every doc names a registered widget", () => {
    const documentedNames = shippedWidgetDocs.map((doc) => doc.fields.name).sort();
    const registeredNames = registeredEntries.map((entry) => entry.name).sort();
    expect(documentedNames).toEqual(registeredNames);
  });

  test("every doc has a valid emitter, a summary, and a status when nothing emits it", () => {
    const offenders: string[] = [];
    for (const doc of shippedWidgetDocs) {
      if (!emitters.includes(doc.fields.emitter)) offenders.push(`${doc.file}: emitter "${doc.fields.emitter ?? ""}"`);
      if (!doc.fields.summary) offenders.push(`${doc.file}: no summary`);
      if (doc.fields.emitter === "none" && !doc.fields.status) offenders.push(`${doc.file}: emitter none without a status`);
    }
    expect(offenders).toEqual([]);
  });

  test("every doc states the registry's feature flag and canvases", () => {
    const offenders: string[] = [];
    for (const doc of shippedWidgetDocs) {
      const entry = registeredEntries.find((registeredEntry) => registeredEntry.name === doc.fields.name);
      if (entry === undefined) continue;
      if ((entry.featureFlag ?? "") !== (doc.fields.featureFlag ?? "")) {
        offenders.push(`${doc.file}: featureFlag "${doc.fields.featureFlag ?? ""}" vs registry "${entry.featureFlag ?? ""}"`);
      }
      const documentedCanvases = (doc.fields.canvas ?? "")
        .split(",")
        .map((canvasId) => canvasId.trim())
        .filter((canvasId) => canvasId !== "")
        .sort()
        .join(",");
      const registeredCanvases = [...(entry.opensCanvases ?? [])].sort().join(",");
      if (documentedCanvases !== registeredCanvases) {
        offenders.push(`${doc.file}: canvas "${documentedCanvases}" vs registry "${registeredCanvases}"`);
      }
    }
    expect(offenders).toEqual([]);
  });
});
