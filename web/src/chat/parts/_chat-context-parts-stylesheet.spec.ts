// @vitest-environment jsdom
import * as path from "node:path";
import { compile } from "sass";
import { describe, expect, it } from "vitest";

/**
 * The colours of the context bar as the cascade resolves them. jsdom applies no specificity in `getComputedStyle`, so
 * the spec compiles the module's stylesheet, keeps the rules that match an element (`Element.matches`) and declare a
 * background, and picks the winner by specificity, then by order — as a browser does for these plain selectors.
 */

const stylesheet = compile(path.resolve(__dirname, "chat-context-parts.module.scss")).css;

interface BackgroundRule {
  selector: string;
  value: string;
  specificity: [number, number, number];
  order: number;
}

/** Specificity of a plain selector (ids; classes, attributes, pseudo-classes; type selectors). */
const specificityOf = (selector: string): [number, number, number] => {
  const withoutAttributes = selector.replace(/\[[^\]]*\]/g, () => " .attr");
  const ids = (withoutAttributes.match(/#[\w-]+/g) ?? []).length;
  const classes = (withoutAttributes.match(/\.[\w-]+|:(?!:)[\w-]+/g) ?? []).length;
  const types = (withoutAttributes.replace(/[.#:][\w-]+/g, " ").match(/(^|[\s>+~])[a-z][\w-]*/gi) ?? []).length;
  return [ids, classes, types];
};

const backgroundRules: BackgroundRule[] = [];
let order = 0;
for (const match of stylesheet.matchAll(/([^{}@]+)\{([^{}]*)\}/g)) {
  const selectors = match[1]!.split(",").map((selector) => selector.trim()).filter((selector) => selector !== "");
  for (const declaration of match[2]!.matchAll(/(?:^|;)\s*(background(?:-color)?)\s*:\s*([^;]+)/g)) {
    for (const selector of selectors) {
      backgroundRules.push({ selector, value: declaration[2]!.trim(), specificity: specificityOf(selector), order: order++ });
    }
  }
}

const winningBackgroundOf = (element: Element): string | null => {
  const matching = backgroundRules.filter((rule) => {
    try {
      return element.matches(rule.selector);
    } catch {
      return false;
    }
  });
  matching.sort((first, second) => {
    for (let index = 0; index < 3; index++) {
      const difference = first.specificity[index]! - second.specificity[index]!;
      if (difference !== 0) return difference;
    }
    return first.order - second.order;
  });
  return matching[matching.length - 1]?.value ?? null;
};

const elementOf = (tagName: string, classNames: string[], family: string, step: number): Element => {
  const element = document.createElement(tagName);
  element.className = classNames.join(" ");
  element.setAttribute("data-family", family);
  element.setAttribute("data-step", String(step));
  return element;
};

describe("the colours of the chat's context breakdown", () => {
  it("compiles the rules the spec reads", () => {
    expect(backgroundRules.some((rule) => rule.selector === ".barPart" && rule.value === "none")).toBe(true);
  });

  it("gives every part of the bar its family colour, the first step of a family included", () => {
    for (const family of ["system", "skills", "toolSchemas", "user", "toolResults", "signals"]) {
      for (const step of [0, 1, 2]) {
        const background = winningBackgroundOf(elementOf("button", ["barPart", "fill"], family, step));
        expect(background, `${family} step ${step}`).toContain("var(--agents-context-fill)");
      }
    }
  });

  it("gives the swatches of the legend and the segment heads their family colour", () => {
    for (const step of [0, 1, 2]) {
      expect(winningBackgroundOf(elementOf("span", ["swatch", "fill"], "assistant", step))).toContain("var(--agents-context-fill)");
    }
  });
});
