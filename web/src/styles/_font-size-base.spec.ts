import * as fs from "node:fs";
import * as path from "node:path";
import { compile } from "sass";
import { describe, expect, test } from "vitest";
import { containsRemLength, convertRemToFontSizeBase } from "../../scripts/font-size-base.mjs";
import { AGENTS_FONT_SIZE_BASE_DEFAULT, AGENTS_FONT_SIZE_BASE_PROPERTY } from "./font-size-base";

/**
 * Every size of the package derives from `--agents-font-size-base` (default 16 px), never from the root's font size:
 * the build rewrites each `rem` of a declaration (`scripts/font-size-base.mjs`, run by `vite.config.mjs`). The spec
 * compiles every stylesheet of the package, applies the rewrite and holds that (1) no declaration keeps a `rem`,
 * (2) at the default base every declaration computes exactly what it computed in `rem` at a 16 px root (visual parity),
 * and (3) at a 14 px root the terminal's text stays 12 px.
 */

const sourceDir = path.resolve(__dirname, "..");
const packageDir = path.resolve(sourceDir, "..");

const convert = convertRemToFontSizeBase as (value: string) => string;
const hasRem = containsRemLength as (value: string) => boolean;

/** Every stylesheet that is not a partial. */
const readStylesheetPaths = (directory: string): string[] =>
  fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const entryPath = path.join(directory, entry.name);
    if (entry.isDirectory()) return readStylesheetPaths(entryPath);
    return entry.name.endsWith(".scss") && !entry.name.startsWith("_") ? [entryPath] : [];
  });

/** The declarations of compiled CSS (at-rule preludes are no declarations). */
const readDeclarations = (css: string): Array<{ property: string; value: string }> =>
  [...css.matchAll(/(?:^|[{;\s])(-{0,2}[A-Za-z][\w-]*)\s*:\s*([^;{}]+);/g)].map((match) => ({ property: match[1], value: match[2].trim() }));

const formatPixels = (pixels: number): string => `${Number(pixels.toFixed(6))}px`;

/** A value as the browser computes its lengths: a `rem` at the given root, a share of the base at the given base. */
const computeLengths = (value: string, rootPixels: number, basePixels: number): string =>
  value
    .replace(/calc\((-?)(\d*\.?\d+) \* var\(--agents-font-size-base, 16px\)\)/g, (_whole, sign: string, number: string) =>
      formatPixels(Number(`${sign}${number}`) * basePixels),
    )
    .replace(/(^|[^\w.-])(-?)(\d*\.?\d+)rem\b/g, (_whole, before: string, sign: string, number: string) => `${before}${formatPixels(Number(`${sign}${number}`) * rootPixels)}`);

const compiledStylesheets = readStylesheetPaths(sourceDir).map((stylesheetPath) => ({
  name: path.relative(sourceDir, stylesheetPath),
  css: compile(stylesheetPath, { loadPaths: [sourceDir, path.join(packageDir, "node_modules")], silenceDeprecations: ["import", "global-builtin"] }).css,
}));

describe("the font size base", () => {
  test("is declared with its default on the root", () => {
    const stylesheet = compiledStylesheets.find((compiled) => compiled.name === path.join("styles", "agents.scss"))!.css;
    expect(stylesheet).toContain(`${AGENTS_FONT_SIZE_BASE_PROPERTY}: ${AGENTS_FONT_SIZE_BASE_DEFAULT};`);
  });

  test("the build runs the rewrite over every stylesheet", () => {
    const viteConfig = fs.readFileSync(path.join(packageDir, "vite.config.mjs"), "utf-8");
    expect(viteConfig).toMatch(/postcss:\s*\{\s*plugins:\s*\[fontSizeBasePostcssPlugin\(\)\]/);
  });

  test("rewrites each rem length of a value, and only those", () => {
    expect(convert("0.75rem")).toBe("calc(0.75 * var(--agents-font-size-base, 16px))");
    expect(convert("0.5rem 1rem")).toBe("calc(0.5 * var(--agents-font-size-base, 16px)) calc(1 * var(--agents-font-size-base, 16px))");
    expect(convert("translateY(-.25rem)")).toBe("translateY(calc(-.25 * var(--agents-font-size-base, 16px)))");
    expect(convert("calc(100% - 2rem)")).toBe("calc(100% - calc(2 * var(--agents-font-size-base, 16px)))");
    expect(convert("12px 1.5em lorem")).toBe("12px 1.5em lorem");
  });

  test("leaves no rem in any declaration of the package's stylesheets", () => {
    const left: string[] = [];
    for (const { name, css } of compiledStylesheets) {
      for (const { property, value } of readDeclarations(css)) {
        if (hasRem(convert(value))) left.push(`${name}: ${property}: ${value}`);
      }
    }
    expect(left).toEqual([]);
  });

  test("computes at the default base what the rem computed at a 16 px root", () => {
    let comparedDeclarations = 0;
    const differences: string[] = [];
    for (const { name, css } of compiledStylesheets) {
      for (const { property, value } of readDeclarations(css)) {
        if (!hasRem(value)) continue;
        comparedDeclarations += 1;
        const before = computeLengths(value, 16, 16);
        const after = computeLengths(convert(value), 16, 16);
        if (before !== after) differences.push(`${name}: ${property}: ${before} ≠ ${after}`);
      }
    }
    expect(differences).toEqual([]);
    // the package writes hundreds of sizes in rem: the comparison saw them
    expect(comparedDeclarations).toBeGreaterThan(300);
  });

  test("keeps the terminal's text at 12 px under a 14 px root", () => {
    const traceFiles = compiledStylesheets.find((compiled) => compiled.name === path.join("chat", "trace", "trace-files.module.scss"))!.css;
    const terminalRule = traceFiles.match(/\.terminal \{([^}]*)\}/)![1];
    const fontSize = readDeclarations(`{${terminalRule}}`).find((declaration) => declaration.property === "font-size")!.value;
    expect(computeLengths(convert(fontSize), 14, 16)).toBe("12px");
    // before the base, a 14 px root shrank it
    expect(computeLengths(fontSize, 14, 16)).toBe("10.5px");
  });
});
