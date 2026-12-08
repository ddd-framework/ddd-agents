import * as path from "node:path";
import { compile } from "sass";
import { describe, expect, test } from "vitest";

/**
 * The file viewer's veil: a dark veil the page does not show through, whatever the host's neutral scale does (a host
 * that maps `--agents-neutral-900` to a lighter step of its own, or flips its scale in dark mode, keeps the veil dark):
 * 90 % of `--agents-neutral-950` (#081018 in light and dark), the role `--agents-viewer-veil` above it.
 */

const SOURCE_ROOT = path.resolve(__dirname, "../..");
const viewerCss = compile(path.join(SOURCE_ROOT, "widgets/FileViewer/FileViewer.module.scss")).css.replace(/\s+/g, " ");
const stylesheet = compile(path.join(SOURCE_ROOT, "styles/agents.scss")).css;

const VEIL = "var(--agents-viewer-veil, color-mix(in srgb, var(--agents-neutral-950, #081018) 90%, transparent))";

describe("the file viewer's veil", () => {
  test("is the role over 90 % of the darkest neutral", () => {
    expect(viewerCss).toMatch(new RegExp(`\\.viewer \\{[^}]*background: ${VEIL.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")};`));
    // every read of the veil (the background, full screen, the gap around the focus rings) is the same expression
    expect(viewerCss).not.toMatch(/var\(--agents-viewer-veil, (?!color-mix\(in srgb, var\(--agents-neutral-950, #081018\) 90%, transparent\)\))/);
  });

  test("rests on a darkest neutral the package defines the same for light and dark", () => {
    const definitions = [...stylesheet.matchAll(/--agents-neutral-950-rgb: ([^;]+);/g)].map((match) => match[1]!.replace(/\s+/g, ""));
    expect(definitions.length).toBeGreaterThanOrEqual(2);
    for (const definition of definitions) expect(definition).toBe("8,16,24");
    expect(stylesheet).toContain("--agents-neutral-950: rgb(var(--agents-neutral-950-rgb));");
  });
});
