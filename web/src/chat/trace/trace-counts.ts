import { translateText } from "../../provider/environment";
import type { TraceFormat } from "./trace-format";

// The counted texts of the trace blocks ("1 step", "12 steps"). Each count has two English texts, the one for exactly
// one and the one for every other count, asked with the plural category as its context (`one` / `other`): the English
// default reads right as it is, and a translation gives each form its own text.

type CountFormat = Pick<TraceFormat, "number">;

/** "1 step" / "12 steps". */
export const describeStepCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% step", replacements, "one") : translateText("%count% steps", replacements, "other");
};

/** "1 file" / "3 files". */
export const describeFileCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% file", replacements, "one") : translateText("%count% files", replacements, "other");
};

/** "1 command" / "4 commands". */
export const describeCommandCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% command", replacements, "one") : translateText("%count% commands", replacements, "other");
};

/** "1 sub-agent" / "3 sub-agents". */
export const describeSubAgentCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% sub-agent", replacements, "one") : translateText("%count% sub-agents", replacements, "other");
};

/** "1 skill loaded" / "5 skills loaded". */
export const describeLoadedSkillCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% skill loaded", replacements, "one") : translateText("%count% skills loaded", replacements, "other");
};

/** "1 tool" / "6 tools". */
export const describeToolCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% tool", replacements, "one") : translateText("%count% tools", replacements, "other");
};

/** "1 message" / "14 messages". */
export const describeMessageCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% message", replacements, "one") : translateText("%count% messages", replacements, "other");
};

/** "… 1 more line" / "… 8 more lines" (under a shortened diff). */
export const describeHiddenLineCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("… %count% more line", replacements, "one") : translateText("… %count% more lines", replacements, "other");
};

/** "Show 1 more line" / "Show 8 more lines" (under a shortened output). */
export const describeShowMoreLines = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("Show %count% more line", replacements, "one") : translateText("Show %count% more lines", replacements, "other");
};

/** "1 model call" / "10 model calls": the model calls of a turn. */
export const describeModelCallCount = (count: number, format: CountFormat): string => {
  const replacements = { count: format.number(count) };
  return count === 1 ? translateText("%count% model call", replacements, "one") : translateText("%count% model calls", replacements, "other");
};

/** "1 check" / "4 checks": the checks of a background job. */
export const describeCheckCount = (count: number): string => {
  const replacements = { count };
  return count === 1 ? translateText("%count% check", replacements, "one") : translateText("%count% checks", replacements, "other");
};
