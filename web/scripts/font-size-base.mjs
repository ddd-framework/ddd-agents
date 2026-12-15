// Every size of the package's stylesheet as a share of `--agents-font-size-base` instead of `rem`. The SCSS sources
// write sizes in `rem` (the spacing scale `$x1: 0.5rem`, the trace's `px(12)`, the components' `0.875rem`); the build
// rewrites each `<n>rem` of a declaration's value to `calc(<n> * var(--agents-font-size-base, 16px))`, so a host whose
// root font size is 14 px no longer shrinks the package (a terminal line of 12 px stayed 12 px only at a 16 px root).
// At the default 16 px every computed size is what it was in `rem` at a 16 px root. At-rule preludes (`@media`,
// `@container`) keep their `rem`: a custom property cannot stand there.
//
// `vite.config.mjs` runs `fontSizeBasePostcssPlugin()` over every stylesheet; `scripts/check-package.mjs` fails a build
// whose `dist/styles.css` still has a `rem` in a declaration; `src/styles/_font-size-base.spec.ts` holds the parity.

export const FONT_SIZE_BASE_PROPERTY = "--agents-font-size-base";
export const FONT_SIZE_BASE_DEFAULT = "16px";

/** A number in `rem` that is not part of a longer word (`0.5rem`, `-1.25rem`, `.75rem`). */
const REM_VALUE_PATTERN = /(^|[^\w.-])(-?)(\d*\.?\d+)rem\b/g;

/** One declaration value with every `rem` length rewritten as a share of the base. */
export const convertRemToFontSizeBase = (value) =>
  value.replace(
    REM_VALUE_PATTERN,
    (_whole, before, sign, number) => `${before}calc(${sign}${number} * var(${FONT_SIZE_BASE_PROPERTY}, ${FONT_SIZE_BASE_DEFAULT}))`,
  );

/** Whether a declaration value still holds a `rem` length. */
export const containsRemLength = (value) => new RegExp(REM_VALUE_PATTERN.source).test(value);

/** The PostCSS plugin of the rewrite (a plain plugin object: Vite runs its own PostCSS). */
export const fontSizeBasePostcssPlugin = () => ({
  postcssPlugin: "agents-font-size-base",
  Declaration(declaration) {
    if (!declaration.value.includes("rem")) return;
    const converted = convertRemToFontSizeBase(declaration.value);
    if (converted !== declaration.value) declaration.value = converted;
  },
});
fontSizeBasePostcssPlugin.postcss = true;
