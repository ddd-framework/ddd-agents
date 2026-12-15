import * as path from "node:path";
import { compile } from "sass";
import { describe, expect, test } from "vitest";

/**
 * The command line of the terminal block (`TerminalBlock`, its head) reads with a contrast of at least 4.5:1 (WCAG AA)
 * against the head's background in the light theme — with the package's colours, and with a host that lightens the
 * panel (the command takes the terminal's own text colour, `--agents-terminal-command` when the host sets it, never a
 * fixed white). The spec computes the contrast from the compiled stylesheets: the head's background is the terminal
 * text colour at 8 % over the panel.
 */

const sourceDir = path.resolve(__dirname, "../..");
const packageStylesheet = compile(path.join(sourceDir, "styles", "agents.scss")).css;
const terminalStylesheet = compile(path.join(sourceDir, "chat", "trace", "trace-files.module.scss")).css;

type Rgb = [number, number, number];

const parseHexColour = (hex: string): Rgb => {
  const digits = hex.replace("#", "");
  const full = digits.length === 3 ? [...digits].map((digit) => digit + digit).join("") : digits;
  return [0, 2, 4].map((offset) => parseInt(full.slice(offset, offset + 2), 16)) as Rgb;
};

/** The relative luminance of WCAG 2. */
const readLuminance = ([red, green, blue]: Rgb): number => {
  const channel = (value: number) => {
    const share = value / 255;
    return share <= 0.03928 ? share / 12.92 : ((share + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * channel(red) + 0.7152 * channel(green) + 0.0722 * channel(blue);
};

const readContrast = (first: Rgb, second: Rgb): number => {
  const [lighter, darker] = [readLuminance(first), readLuminance(second)].sort((a, b) => b - a);
  return (lighter + 0.05) / (darker + 0.05);
};

/** `color-mix(in srgb, top share%, transparent)` painted over `bottom`. */
const paintOver = (top: Rgb, share: number, bottom: Rgb): Rgb => top.map((value, index) => Math.round(value * share + bottom[index] * (1 - share))) as Rgb;

/** The light root block of the package stylesheet (its first `:root` rule). */
const lightRoot = packageStylesheet.match(/:root \{([^}]*)\}/)![1];
const readLightVariable = (name: string): string => lightRoot.match(new RegExp(`--agents-${name}: ([^;]+);`))![1].trim();

const terminalHeadRule = terminalStylesheet.match(/\.terminalHead \{([^}]*)\}/)![1];

/** The head's background and command colour for the given colours of the panel. */
const readCommandContrast = (colours: { terminalBg: string; terminalFg: string; terminalCommand?: string }): number => {
  const background = paintOver(parseHexColour(colours.terminalFg), 0.08, parseHexColour(colours.terminalBg));
  const command = parseHexColour(colours.terminalCommand ?? colours.terminalFg);
  return readContrast(command, background);
};

describe("the terminal's command line", () => {
  test("is drawn in the terminal's text colour over its 8 % tint", () => {
    expect(terminalHeadRule).toContain("background: color-mix(in srgb, var(--agents-terminal-fg) 8%, transparent);");
    expect(terminalHeadRule).toContain("color: var(--agents-terminal-command, var(--agents-terminal-fg));");
  });

  test("reads at 4.5:1 or more in the light theme's colours", () => {
    const contrast = readCommandContrast({ terminalBg: readLightVariable("terminal-bg"), terminalFg: readLightVariable("terminal-fg") });
    expect(contrast).toBeGreaterThanOrEqual(4.5);
  });

  test("stays readable when a host lightens the panel in its light theme", () => {
    // a light panel with dark text: the command follows the text colour (white on it read at about 1.1:1)
    expect(readCommandContrast({ terminalBg: "#f6f8fa", terminalFg: "#24292f" })).toBeGreaterThanOrEqual(4.5);
    expect(readContrast(parseHexColour("#ffffff"), paintOver(parseHexColour("#24292f"), 0.08, parseHexColour("#f6f8fa")))).toBeLessThan(4.5);
    // a host that names the command colour on purpose
    expect(readCommandContrast({ terminalBg: "#f6f8fa", terminalFg: "#24292f", terminalCommand: "#0b3d91" })).toBeGreaterThanOrEqual(4.5);
  });
});
