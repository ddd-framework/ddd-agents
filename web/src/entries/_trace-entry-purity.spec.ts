import * as fs from "node:fs";
import * as path from "node:path";
import { describe, expect, test } from "vitest";

/**
 * `@mgamadeus/ddd-agents/trace` is the slim entry of the trace blocks: what it loads at import (its static imports,
 * followed through the sources) registers no widget and pulls in no chart library. The widget registry and the widget
 * folders are not reached, `apexcharts` / `react-apexcharts` are imported by no reached file, and the kit's chart loads
 * ApexCharts only behind a dynamic `import()` (as KaTeX and Mermaid). `scripts/check-package.mjs` checks the same on the
 * built entry and its chunks.
 */

const sourceDir = path.resolve(__dirname, "..");

/** The static imports and re-exports of a source file; `import type`, `export type` and `import()` load nothing. */
const readStaticSpecifiers = (file: string): string[] => {
  const text = fs.readFileSync(file, "utf-8");
  const specifiers: string[] = [];
  for (const match of text.matchAll(/^\s*(?:import|export)\s+(type\s+)?(?:[^;'"]*?\sfrom\s+)?["']([^"'\n]+)["']/gm)) {
    if (match[1]) continue;
    specifiers.push(match[2]);
  }
  return specifiers;
};

const resolveSourceFile = (fromFile: string, specifier: string): string | null => {
  const base = path.resolve(path.dirname(fromFile), specifier);
  for (const candidate of [base, `${base}.ts`, `${base}.tsx`, path.join(base, "index.ts"), path.join(base, "index.tsx")]) {
    if (fs.existsSync(candidate) && fs.statSync(candidate).isFile()) return candidate;
  }
  return null;
};

/** Every source file the entry loads at import, and every package it imports, with the file that imports it. */
const readLoadedGraph = (entryFile: string) => {
  const loadedFiles = new Set<string>();
  const importedPackages = new Map<string, string>();
  const pendingFiles = [entryFile];
  while (pendingFiles.length > 0) {
    const file = pendingFiles.pop()!;
    if (loadedFiles.has(file)) continue;
    loadedFiles.add(file);
    if (!/\.tsx?$/.test(file)) continue;
    for (const specifier of readStaticSpecifiers(file)) {
      if (specifier.startsWith(".")) {
        const resolved = resolveSourceFile(file, specifier);
        if (resolved !== null) pendingFiles.push(resolved);
      } else if (!importedPackages.has(specifier)) {
        importedPackages.set(specifier, path.relative(sourceDir, file));
      }
    }
  }
  return { loadedFiles: [...loadedFiles].map((file) => path.relative(sourceDir, file)), importedPackages };
};

describe("the ./trace entry", () => {
  const { loadedFiles, importedPackages } = readLoadedGraph(path.join(sourceDir, "entries", "trace.ts"));

  test("reaches the trace blocks", () => {
    expect(loadedFiles).toContain(path.join("chat", "trace", "ToolStepGroup.tsx"));
    expect(loadedFiles).toContain(path.join("chat", "trace", "trace-step-renderers.tsx"));
  });

  test("loads no widget registration", () => {
    expect(loadedFiles.filter((file) => file.startsWith(`widgets${path.sep}`) || file.includes("conversationWidgetRegistry") || file.startsWith(`kit${path.sep}`))).toEqual([]);
    for (const file of loadedFiles.filter((loadedFile) => /\.tsx?$/.test(loadedFile))) {
      expect(fs.readFileSync(path.join(sourceDir, file), "utf-8"), file).not.toMatch(/\bregister(?:ConversationWidgets|CanvasBodies|CanvasKind)\s*\(/);
    }
  });

  test("imports no chart library", () => {
    expect([...importedPackages.keys()].filter((name) => /apexcharts/.test(name))).toEqual([]);
  });

  test("the kit loads ApexCharts only behind a dynamic import", () => {
    const { importedPackages: kitPackages } = readLoadedGraph(path.join(sourceDir, "entries", "kit.ts"));
    expect([...kitPackages.keys()].filter((name) => /apexcharts/.test(name))).toEqual([]);
    expect(fs.readFileSync(path.join(sourceDir, "kit", "components", "data", "apex-chart-component.tsx"), "utf-8")).toContain('import("react-apexcharts")');
  });
});
