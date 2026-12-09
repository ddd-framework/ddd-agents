import * as fs from "node:fs";
import * as path from "node:path";
import { compile } from "sass";
import { describe, expect, test } from "vitest";

/**
 * The design-language roles a host may set (`--agents-selected`, `--agents-control-*`, `--agents-focus-*`,
 * `--agents-card-radius`, `--agents-plan-running-row-*`, `--agents-chat-message-gap`, `--agents-own-message-radius`; web README › Stylesheet and theme, "Design-language roles"): every part that reads one keeps,
 * with the role unset, exactly the value it had before it read it. The spec compiles each stylesheet, replaces every
 * `var(--agents-<role>, <fallback>)` by its fallback — what the browser does while the role is unset — and compares each
 * declaration with the literal value of the package without the roles. The package itself never defines a role.
 */

const DESIGN_LANGUAGE_ROLES = [
  "selected",
  "selected-fg",
  "control-fill",
  "control-fill-hover",
  "control-shadow",
  "control-edge",
  "control-tint",
  "control-tint-hover",
  "focus-ring",
  "focus-outline",
  "card-radius",
  "plan-running-row-fill",
  "plan-running-row-edge",
  "plan-running-row-fg",
  "plan-running-row-radius",
  "chat-message-gap",
  "control-blur",
  "own-message-radius",
  "viewer-veil",
  "accent-on-dark",
  "file-viewer-layer",
  "composer-tiles-gap",
  "composer-tiles-padding",
  "gallery-tile-edge",
] as const;

const SOURCE_ROOT = path.resolve(__dirname, "..");

/** The compiled stylesheet with every role read replaced by its fallback, whitespace collapsed. */
const compileWithRolesUnset = (relativePath: string): string => {
  let css = compile(path.join(SOURCE_ROOT, relativePath)).css;
  let previous: string;
  do {
    previous = css;
    for (const role of DESIGN_LANGUAGE_ROLES) {
      const roleReadPattern = new RegExp(`var\\(\\s*--agents-${role}\\s*,`);
      let roleRead = roleReadPattern.exec(css);
      while (roleRead !== null) {
        let depth = 1;
        let index = roleRead.index + "var(".length;
        for (; index < css.length && depth > 0; index++) {
          if (css[index] === "(") depth++;
          else if (css[index] === ")") depth--;
        }
        const fallback = css.slice(roleRead.index + roleRead[0].length, index - 1).trim();
        css = css.slice(0, roleRead.index) + fallback + css.slice(index);
        roleRead = roleReadPattern.exec(css);
      }
    }
  } while (css !== previous);
  return css.replace(/\s+/g, " ");
};

/** The value of `property` in the rule whose selector list is exactly `selector` (the last such declaration). */
const readDeclaration = (css: string, selector: string, property: string): string | undefined => {
  const escapedSelector = selector.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
  const rules = [...css.matchAll(new RegExp(`(?:^|\\} ?)${escapedSelector} \\{([^{}]*)\\}`, "g"))];
  let value: string | undefined;
  for (const rule of rules) {
    for (const declaration of rule[1]!.split(";")) {
      const separator = declaration.indexOf(":");
      if (separator > 0 && declaration.slice(0, separator).trim() === property) {
        value = declaration.slice(separator + 1).trim();
      }
    }
  }
  return value;
};

const CARD_SHADOW =
  "var(--agents-card-shadow, 0 0.125rem 0.125rem color-mix(in srgb, var(--agents-shadow) 8%, transparent), 0 0.25rem 0.5rem color-mix(in srgb, var(--agents-shadow) 5%, transparent), 0 0.5rem 1.5rem color-mix(in srgb, var(--agents-shadow) 3%, transparent))";
const FOCUS_RING = "0 0 0 0.125rem var(--agents-bg-surface), 0 0 0 0.25rem var(--agents-fg-cta)";
const WIDGET_SCOPE = ":where([data-agents-widget-root], [data-surface-level])";
const OPT_IN_SCOPE = ":where([data-agents-design-language])";

/** Every `selector | property` the stylesheet declares outside the opt-in scope, in source order. */
const listDeclarationsOutsideOptIn = (css: string): string[] => {
  const declarations: string[] = [];
  const flatCss = css.replace(/\/\*[\s\S]*?\*\//g, "").replace(/\s+/g, " ");
  for (const rule of flatCss.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    const selector = rule[1]!.trim();
    if (selector.startsWith(OPT_IN_SCOPE)) continue;
    for (const declaration of rule[2]!.split(";")) {
      const separator = declaration.indexOf(":");
      if (separator > 0) declarations.push(`${selector} | ${declaration.slice(0, separator).trim()}`);
    }
  }
  return declarations;
};

/** Specificity [ids, classes, elements] of one compound-selector chain; `:where()` counts nothing, `:has()` / `:not()`
 *  / `:is()` their most specific argument. Enough for the package's own selectors. */
const computeSpecificity = (selector: string): [number, number, number] => {
  const total: [number, number, number] = [0, 0, 0];
  let rest = selector;
  for (;;) {
    const functional = /:(where|has|not|is)\(/.exec(rest);
    if (functional === null) break;
    let depth = 1;
    let index = functional.index + functional[0].length;
    for (; index < rest.length && depth > 0; index++) {
      if (rest[index] === "(") depth++;
      else if (rest[index] === ")") depth--;
    }
    const argument = rest.slice(functional.index + functional[0].length, index - 1);
    if (functional[1] !== "where") {
      const argumentSpecificities = argument.split(",").map((part) => computeSpecificity(part.trim()));
      argumentSpecificities.sort((left, right) => right[0] - left[0] || right[1] - left[1] || right[2] - left[2]);
      const strongest = argumentSpecificities[0]!;
      total[0] += strongest[0];
      total[1] += strongest[1];
      total[2] += strongest[2];
    }
    rest = rest.slice(0, functional.index) + " " + rest.slice(index);
  }
  total[0] += (rest.match(/#[\w-]+/g) ?? []).length;
  total[1] += (rest.match(/\.[\w-]+|\[[^\]]*\]|:(?!:)[\w-]+/g) ?? []).length;
  total[2] += (rest.match(/(?:^|[\s>+~])[a-z][\w-]*/gi) ?? []).length + (rest.match(/::[\w-]+/g) ?? []).length;
  return total;
};

/** `calc(<a>rem - <b>rem)` evaluated to `<a-b>rem` (the margin of a turn trace, written against the message gap). */
const evaluateRemDifferences = (value: string): string =>
  value.replace(/calc\(\s*([\d.]+)rem\s*-\s*([\d.]+)rem\s*\)/g, (_match, minuend: string, subtrahend: string) => {
    const difference = Math.round((Number(minuend) - Number(subtrahend)) * 10000) / 10000;
    return `${difference}rem`;
  });

/** The `selector | property` pairs of one rule outside the opt-in scope (the rule's selector list exactly). */
const listRuleProperties = (css: string, selector: string): string[] =>
  listDeclarationsOutsideOptIn(css)
    .filter((declaration) => declaration.startsWith(`${selector} | `))
    .map((declaration) => declaration.slice(selector.length + 3));

const compareSpecificity = (left: [number, number, number], right: [number, number, number]): number =>
  left[0] - right[0] || left[1] - right[1] || left[2] - right[2];

/** The `selector | property` pairs of v0.32.0, before the roles (compiled from the tag). */
const QUICK_REPLIES_DECLARATIONS_BEFORE_ROLES = [
  ".wrap | display", ".wrap | flex-wrap", ".wrap | justify-content", ".wrap | gap", ".wrap | padding-top",
  ".wrap[data-stacked] | flex-direction", ".wrap[data-stacked] > * | width",
  ".pill | display", ".pill | align-items", ".pill | justify-content", ".pill | border", ".pill | border-radius",
  ".pill | padding", ".pill | background", ".pill | cursor", ".pill:hover:not(:disabled) | border-color",
  ".pill:focus-visible | outline", ".pill:focus-visible | outline-offset", ".pill:disabled | cursor",
  ".pill:disabled | opacity", ".pillChosen | border-color", ".pillChosen | background", ".pillChosen:disabled | opacity",
  ".pillChosen .pillLabel | color", ".pillLabel | color",
];
const MULTI_CHOICE_DECLARATIONS_BEFORE_ROLES = [
  ".wrap | display", ".wrap | flex-direction", ".wrap | gap", ".heading | display", ".heading | flex-direction",
  ".heading | gap", ".options | display", ".options | flex-direction", ".options | gap",
  ".option | border-radius", ".option | box-shadow", ".option | background",
  ".optionSelected | background", ".optionSelected | box-shadow",
  ".optionControl | display", ".optionControl | align-items", ".optionControl | gap", ".optionControl | padding",
  ".optionControl | cursor", ".optionControl | box-sizing", ".optionControl:focus-visible | outline",
  ".optionControl:focus-visible | outline-offset", ".optionControl:focus-visible | border-radius",
  ".optionBody | display", ".optionBody | flex-direction", ".optionBody | gap", ".optionBody | flex",
  ".optionBody | min-width", ".optionLabel | color", ".optionLabelSelected | color",
  ".footer | display", ".footer | align-items", ".footer | gap", ".footer | margin-top", ".footer | flex-wrap",
];

describe("the design-language roles, unset", () => {
  test("are never defined by the package, so an unset role falls back", () => {
    const stylesheet = compile(path.join(SOURCE_ROOT, "styles/agents.scss")).css;
    for (const role of DESIGN_LANGUAGE_ROLES) {
      expect(stylesheet, role).not.toMatch(new RegExp(`--agents-${role}\\s*:`));
    }
  });

  test("leave the own message of the agent chat as it was", () => {
    const css = compileWithRolesUnset("chat/ConversationMessage/ConversationMessageUser/ConversationMessageUser.module.scss");
    expect(readDeclaration(css, ".darkBubble", "background-color")).toBe("var(--agents-chat-user-bubble-background)");
    expect(readDeclaration(css, ".darkBubble", "border-radius")).toBe("1.25rem");
    expect(readDeclaration(css, ".darkBubble", "border")).toBeUndefined();
    const component = fs.readFileSync(
      path.join(SOURCE_ROOT, "chat/ConversationMessage/ConversationMessageUser/ConversationMessageUser.tsx"),
      "utf8",
    );
    expect(component).toContain('"var(--agents-selected-fg, var(--agents-chat-user-bubble-text))"');
  });

  test("leave the answer pills as they were", () => {
    const css = compileWithRolesUnset("widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget.module.scss");
    expect(readDeclaration(css, ".pill", "border")).toBe("1px solid var(--agents-brd-gl)");
    expect(readDeclaration(css, ".pill", "background")).toBe("var(--agents-bg-surface)");
    expect(readDeclaration(css, ".pill:hover:not(:disabled)", "border-color")).toBe("var(--agents-fg-cta)");
    expect(readDeclaration(css, ".pill:focus-visible", "outline")).toBe("2px solid var(--agents-fg-cta)");
    expect(readDeclaration(css, ".pill:focus-visible", "outline-offset")).toBe("2px");
    expect(readDeclaration(css, ".pillChosen", "border-color")).toBe("var(--agents-fg-cta)");
    expect(readDeclaration(css, ".pillChosen", "background")).toBe("var(--agents-fg-cta)");
    expect(readDeclaration(css, ".pillChosen .pillLabel", "color")).toBe("var(--agents-bg-surface)");
  });

  test("leave the multi-choice option tiles as they were", () => {
    const css = compileWithRolesUnset("widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget.module.scss");
    const selectedRing = "inset 0 0 0 0.0625rem var(--agents-fg-cta)";
    expect(readDeclaration(css, ".option", "background")).toBe("var(--agents-bg-surface)");
    expect(readDeclaration(css, ".option", "box-shadow")).toBe(CARD_SHADOW);
    expect(readDeclaration(css, ".option", "border-radius")).toBe("1rem");
    expect(readDeclaration(css, ".optionSelected", "background")).toBe(
      "color-mix(in srgb, var(--agents-fg-cta) 8%, var(--agents-bg-surface))",
    );
    expect(readDeclaration(css, ".optionSelected", "box-shadow")).toBe(`${selectedRing}, ${CARD_SHADOW}`);
    expect(
      readDeclaration(css, `${OPT_IN_SCOPE} .option:where(:has(.optionControl:focus-visible))`, "box-shadow"),
    ).toBe(CARD_SHADOW);
    expect(
      readDeclaration(css, `${OPT_IN_SCOPE} .optionSelected:where(:has(.optionControl:focus-visible))`, "box-shadow"),
    ).toBe(`${selectedRing}, ${CARD_SHADOW}`);
    expect(readDeclaration(css, ".optionControl:focus-visible", "outline")).toBe("0.125rem solid var(--agents-fg-cta)");
    expect(readDeclaration(css, ".optionLabelSelected", "color")).toBe("var(--agents-fg-cta)");
  });

  test("add no declaration to the answer pills and option tiles outside the opt-in", () => {
    const quickReplies = compile(
      path.join(SOURCE_ROOT, "widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget.module.scss"),
    ).css;
    const multiChoice = compile(
      path.join(SOURCE_ROOT, "widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget.module.scss"),
    ).css;
    // a host's own `button` / `button:focus-visible` shadow or hover fill keeps reaching a pill without the opt-in
    expect(listDeclarationsOutsideOptIn(quickReplies)).toEqual(QUICK_REPLIES_DECLARATIONS_BEFORE_ROLES);
    expect(listDeclarationsOutsideOptIn(multiChoice)).toEqual(MULTI_CHOICE_DECLARATIONS_BEFORE_ROLES);
  });

  test("give the focus rules no more specificity than the rules they follow", () => {
    expect(computeSpecificity(".option:has(.optionControl:focus-visible)")).toEqual([0, 3, 0]);
    expect(computeSpecificity(".pill:hover:not(:disabled)")).toEqual([0, 3, 0]);
    const followed: ReadonlyArray<readonly [string, string, string]> = [
      ["widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget.module.scss", ".option:where(:has(.optionControl:focus-visible))", ".option"],
      ["widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget.module.scss", ".optionSelected:where(:has(.optionControl:focus-visible))", ".optionSelected"],
      ["widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget.module.scss", ".pill:focus-visible", ".pill:focus-visible"],
      ["widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget.module.scss", ".pill", ".pill"],
    ];
    for (const [file, newRule, oldRule] of followed) {
      const css = compile(path.join(SOURCE_ROOT, file)).css.replace(/\s+/g, " ");
      const scopedSelector = `${OPT_IN_SCOPE} ${newRule}`;
      expect(css, scopedSelector).toContain(`${scopedSelector} {`);
      expect(compareSpecificity(computeSpecificity(scopedSelector), computeSpecificity(oldRule)), scopedSelector).toBeLessThanOrEqual(0);
    }
    // no `:has()` outside a `:where()` in the touched stylesheets
    for (const file of [
      "widgets/MultiChoiceConversationWidget/MultiChoiceConversationWidget.module.scss",
      "widgets/QuickRepliesConversationWidget/QuickRepliesConversationWidget.module.scss",
      "styles/agents.scss",
    ]) {
      const css = compile(path.join(SOURCE_ROOT, file)).css;
      expect(css.replace(/:where\(:has\(/g, ""), file).not.toContain(":has(");
    }
  });

  test("leave the radius of the top-level widget frames at the card radius", () => {
    const frames: ReadonlyArray<readonly [string, string]> = [
      ["widgets/_shared/modern/WidgetSurface.module.scss", ".elevated"],
      ["kit/components/rich/RichNodeFrame.module.scss", ".tile"],
      ["widgets/EntityMentionConversationWidget/EntityMentionWidgetBody/EntityMentionWidgetBody.module.scss", ".card"],
      ["widgets/CanvasLauncherWidget/CanvasLauncherWidget.module.scss", ".cardSurface"],
      ["widgets/CanvasLauncherWidget/CanvasLauncherWidget.module.scss", ".richCard"],
    ];
    for (const [file, selector] of frames) {
      const css = compileWithRolesUnset(file);
      expect(readDeclaration(css, selector, "border-radius"), `${file} ${selector}`).toBe("1rem");
      expect(readDeclaration(css, selector, "box-shadow"), `${file} ${selector}`).toBe(CARD_SHADOW);
    }
  });

  test("leave the controls inside a widget as they are outside", () => {
    const css = compileWithRolesUnset("styles/agents.scss");
    const restated: ReadonlyArray<readonly [string, string]> = [
      [".agents-button:focus-visible", "box-shadow"],
      [".agents-button--default", "background"],
      [".agents-button--default", "box-shadow"],
      [".agents-button--default:hover:not(:disabled)", "background"],
      [".agents-button--muted", "background"],
      [".agents-button--muted:hover:not(:disabled)", "background"],
      [".agents-tabs", "background"],
      [".agents-tabs__tab:focus-visible", "box-shadow"],
      [".agents-tabs__tab--selected", "background"],
      [".agents-tabs__tab--selected", "color"],
    ];
    for (const [selector, property] of restated) {
      const outside = readDeclaration(css, selector, property);
      expect(outside, `${selector} ${property}`).toBeDefined();
      expect(readDeclaration(css, `${WIDGET_SCOPE} ${selector}`, property), `${selector} ${property}`).toBe(outside);
    }
    expect(readDeclaration(css, `${WIDGET_SCOPE} .agents-button:focus-visible`, "box-shadow")).toBe(FOCUS_RING);
    const fields = [".agents-text-input input", ".agents-text-area textarea", ".agents-select", ".agents-date-input"];
    const fieldSelector = (state: string): string => fields.map((field) => `${WIDGET_SCOPE} ${field}${state}`).join(", ");
    expect(readDeclaration(css, fieldSelector(""), "background")).toBe("var(--agents-bg-surface)");
    expect(readDeclaration(css, fieldSelector(""), "border-color")).toBe("var(--agents-brd-gl)");
    expect(readDeclaration(css, fieldSelector(":focus"), "box-shadow")).toBe(
      "0 0 0 0.1875rem color-mix(in srgb, var(--agents-fg-cta) 18%, transparent)",
    );
  });

  test("keep the button modifiers after the widget restatement, so they still win by order", () => {
    const css = compile(path.join(SOURCE_ROOT, "styles/agents.scss")).css;
    const restatement = css.indexOf(`${WIDGET_SCOPE} .agents-button--muted {`);
    expect(restatement).toBeGreaterThan(0);
    for (const modifier of ["pressed", "on-dark", "blurred", "inverted"]) {
      expect(css.indexOf(`.agents-button--${modifier} {`), modifier).toBeGreaterThan(restatement);
    }
  });
  test("leave the running row of the work plan as it was", () => {
    const file = "chat/trace/task-plan.module.scss";
    const css = compileWithRolesUnset(file);
    expect(readDeclaration(css, ".rowRunning", "background")).toBe("color-mix(in srgb, var(--agents-fg-cta) 10%, transparent)");
    expect(readDeclaration(css, ".rowRunning", "box-shadow")).toBe(
      "inset 0 0 0 1px color-mix(in srgb, var(--agents-fg-cta) 35%, transparent)",
    );
    // the opt-in restates the row's own corner and the inherited text colour
    expect(readDeclaration(css, ".row", "border-radius")).toBe("0.75rem");
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .rowRunning`, "border-radius")).toBe("0.75rem");
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .rowRunning`, "color")).toBe("currentcolor");
    // the marks keep their own role
    expect(readDeclaration(css, ".markRunning", "box-shadow")).toBe("inset 0 0 0 2px var(--agents-plan-running, var(--agents-fg-cta))");
    expect(listRuleProperties(compile(path.join(SOURCE_ROOT, file)).css, ".rowRunning")).toEqual(["background", "box-shadow"]);
  });

  test("leave the gaps of the message list and of a turn's trace as they were", () => {
    const list = compileWithRolesUnset("chat/Conversation.module.scss");
    expect(readDeclaration(list, ".chatMessages", "--chat-messages-gap")).toBe("1.5rem");
    expect(readDeclaration(list, ".chatMessages", "gap")).toBe("var(--chat-messages-gap)");
    const trace = compileWithRolesUnset("chat/trace/trace-steps.module.scss");
    expect(readDeclaration(trace, ".turnTrace", "gap")).toBe("0.5rem");
    expect(readDeclaration(trace, ".turnTraceCompact", "gap")).toBe("0.375rem");
    // v0.33.0: `margin: 0.375rem 0` and `0.25rem 0`; written against the gap, the margin drops to 0 once a host sets it
    expect(evaluateRemDifferences(readDeclaration(trace, ".turnTrace", "margin")!)).toBe("0.375rem 0");
    expect(evaluateRemDifferences(readDeclaration(trace, ".turnTraceCompact", "margin")!)).toBe("0.25rem 0");
    const rawTrace = compile(path.join(SOURCE_ROOT, "chat/trace/trace-steps.module.scss")).css.replace(/\s+/g, " ");
    expect(readDeclaration(rawTrace, ".turnTrace", "margin")).toBe(
      "calc(var(--agents-chat-message-gap, 1.875rem) - var(--agents-chat-message-gap, 1.5rem)) 0",
    );
    expect(listRuleProperties(rawTrace, ".turnTrace")).toEqual(["display", "flex-direction", "gap", "min-width", "margin"]);
    expect(listRuleProperties(rawTrace, ".turnTraceCompact")).toEqual(["gap", "margin"]);
  });

  test("leave the level switch's track as it was, and give it the control look only below the opt-in", () => {
    const file = "chat/trace/trace-steps.module.scss";
    const css = compileWithRolesUnset(file);
    const track = "var(--agents-view-modes-track, color-mix(in srgb, var(--agents-fg) 6%, transparent))";
    expect(readDeclaration(css, ".viewModes", "background")).toBe(track);
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .viewModes`, "background")).toBe(track);
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .viewModes`, "box-shadow")).toBe("none");
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .viewModes`, "backdrop-filter")).toBe("none");
    expect(readDeclaration(css, `${OPT_IN_SCOPE} .viewModes`, "-webkit-backdrop-filter")).toBe("none");
    expect(listRuleProperties(compile(path.join(SOURCE_ROOT, file)).css, ".viewModes")).toEqual([
      "display", "gap", "height", "padding", "border-radius", "box-sizing", "background",
    ]);
  });

  test("leave the room of the composer's tiles as it was", () => {
    const file = "widgets/AttachedFilesConversationWidget/AttachedFilesGallery.module.scss";
    const raw = compile(path.join(SOURCE_ROOT, file)).css.replace(/\s+/g, " ");
    expect(readDeclaration(raw, ".composerTiles", "gap")).toBe("var(--agents-composer-tiles-gap, 10px)");
    expect(readDeclaration(raw, ".composerTiles", "padding")).toBe("var(--agents-composer-tiles-padding, 0.5rem 0.5rem 0)");
    const css = compileWithRolesUnset(file);
    expect(readDeclaration(css, ".composerTiles", "gap")).toBe("10px");
    expect(readDeclaration(css, ".composerTiles", "padding")).toBe("0.5rem 0.5rem 0");
  });

  test("leave the edge of the gallery tiles as it was", () => {
    const file = "widgets/ImageGalleryConversationWidget/ImageGalleryConversationWidget.module.scss";
    const raw = compile(path.join(SOURCE_ROOT, file)).css.replace(/\s+/g, " ");
    expect(readDeclaration(raw, ".tile", "border")).toBe("1px solid var(--agents-gallery-tile-edge, var(--agents-brd-gl))");
    const css = compileWithRolesUnset(file);
    expect(readDeclaration(css, ".tile", "border")).toBe("1px solid var(--agents-brd-gl)");
    // the selected tile keeps its CTA edge and ring
    expect(readDeclaration(css, ".tileSelected", "border-color")).toBe("var(--agents-fg-cta)");
    expect(readDeclaration(css, ".tileSelected", "box-shadow")).toBe("0 0 0 2px var(--agents-fg-cta)");
  });

  test("leave the corner of the own message as it was", () => {
    const file = "chat/ConversationMessage/ConversationMessageUser/ConversationMessageUser.module.scss";
    const raw = compile(path.join(SOURCE_ROOT, file)).css.replace(/\s+/g, " ");
    expect(readDeclaration(raw, ".darkBubble", "border-radius")).toBe("var(--agents-own-message-radius, 1.25rem)");
    expect(readDeclaration(compileWithRolesUnset(file), ".darkBubble", "border-radius")).toBe("1.25rem");
    expect(listRuleProperties(raw, ".darkBubble")).toEqual(["background-color", "padding", "border-radius"]);
  });

  test("give the opt-in rules of the plan row and the level switch no more specificity than the rules they follow", () => {
    const followed: ReadonlyArray<readonly [string, string]> = [
      ["chat/trace/task-plan.module.scss", ".rowRunning"],
      ["chat/trace/trace-steps.module.scss", ".viewModes"],
    ];
    for (const [file, rule] of followed) {
      const css = compile(path.join(SOURCE_ROOT, file)).css.replace(/\s+/g, " ");
      const scopedSelector = `${OPT_IN_SCOPE} ${rule}`;
      expect(css, scopedSelector).toContain(`${scopedSelector} {`);
      expect(css.indexOf(`${scopedSelector} {`), scopedSelector).toBeGreaterThan(css.indexOf(`} ${rule} {`));
      expect(compareSpecificity(computeSpecificity(scopedSelector), computeSpecificity(rule)), scopedSelector).toBe(0);
    }
  });
});
