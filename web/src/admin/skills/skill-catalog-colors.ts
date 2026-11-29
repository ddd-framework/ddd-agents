import { seriesFillClassNameOf } from "../blocks/series-fill-classes";
import type { SkillToolTokenPartKind } from "./skill-catalog-tree";

/** The fill of a skill's instruction tokens (the hue of the skills family of the context composition). */
export const SKILL_INSTRUCTIONS_FILL_CLASS_NAME = seriesFillClassNameOf("series7");

/** The fill of tool-definition tokens (the neutral of the tool schemas of the context composition). */
export const SKILL_TOOL_DEFINITIONS_FILL_CLASS_NAME = seriesFillClassNameOf("neutral");

/**
 * The fill of a part of a tool's wire schema: one hue per kind of part; parameters and definitions, of which a tool
 * has many, take their hue's steps in turn (`positionInKind`, 0-based).
 */
export const skillToolTokenPartFillClassNameOf = (kind: SkillToolTokenPartKind, positionInKind = 0): string => {
  switch (kind) {
    case "description":
      return seriesFillClassNameOf("series1");
    case "parameter":
      return seriesFillClassNameOf("series7", positionInKind);
    case "definition":
      return seriesFillClassNameOf("series3", positionInKind);
    default:
      return seriesFillClassNameOf("neutral");
  }
};
