/**
 * The custom property every size of the package derives from (`src/styles/_variables.scss` declares it; the build
 * writes each size of the stylesheet as a share of it, `calc(0.75 * var(--agents-font-size-base, 16px))`, never in
 * `rem`). A host whose root font size is not 16 px keeps the package's sizes; a host that wants them larger or smaller
 * sets the property on purpose (`:root { --agents-font-size-base: 15px; }`).
 */
export const AGENTS_FONT_SIZE_BASE_PROPERTY = "--agents-font-size-base";

/** The default of `--agents-font-size-base`: at a 16 px root the package's sizes are what they were in `rem`. */
export const AGENTS_FONT_SIZE_BASE_DEFAULT = "16px";
