/** A value as JSON carries it. */
export type JsonValue = string | number | boolean | null | JsonValue[] | { [key: string]: JsonValue };

export type JsonValueKind = "object" | "array" | "string" | "number" | "boolean" | "null";

/** How many children of one object or array a tree shows before it asks to show more. */
export const JSON_TREE_WINDOW_SIZE = 100;

/** The kind of a JSON value; anything JSON cannot carry (undefined, a function) reads as `null`. */
export const jsonValueKindOf = (value: unknown): JsonValueKind => {
  if (Array.isArray(value)) return "array";
  if (value === null || value === undefined) return "null";
  if (typeof value === "object") return "object";
  if (typeof value === "string") return "string";
  if (typeof value === "number") return "number";
  if (typeof value === "boolean") return "boolean";
  return "null";
};

/** True for an object or an array: a value with children. */
export const isJsonContainer = (value: unknown): value is JsonValue[] | { [key: string]: JsonValue } => {
  const kind = jsonValueKindOf(value);
  return kind === "object" || kind === "array";
};

/**
 * The object or array a text holds as JSON, or `undefined` when the text is anything else (prose, markdown, a JSON
 * scalar, broken JSON). Only a text that starts with `{` or `[` is parsed, so long prose costs nothing.
 */
export const parseJsonContainer = (text: string): JsonValue[] | { [key: string]: JsonValue } | undefined => {
  const trimmed = text.trim();
  const first = trimmed.charAt(0);
  const last = trimmed.charAt(trimmed.length - 1);
  if (!((first === "{" && last === "}") || (first === "[" && last === "]"))) return undefined;
  try {
    const parsed: unknown = JSON.parse(trimmed);
    return isJsonContainer(parsed) ? parsed : undefined;
  } catch {
    return undefined;
  }
};

/** One child of a container: its key (an array index as a number) and its value. */
export interface JsonChildEntry {
  key: string | number;
  value: unknown;
}

/** The children of an object (key order as given) or an array (by index); none for a scalar. */
export const jsonChildEntriesOf = (value: unknown): JsonChildEntry[] => {
  if (Array.isArray(value)) return value.map((item, index) => ({ key: index, value: item }));
  if (value !== null && typeof value === "object") return Object.entries(value as Record<string, unknown>).map(([key, item]) => ({ key, value: item }));
  return [];
};

/** How many children a container has; 0 for a scalar. */
export const jsonChildCountOf = (value: unknown): number => {
  if (Array.isArray(value)) return value.length;
  if (value !== null && typeof value === "object") return Object.keys(value as Record<string, unknown>).length;
  return 0;
};

/** The part of a list a window shows and how many entries wait behind it. */
export interface JsonEntryWindow<TEntry> {
  visible: TEntry[];
  hiddenCount: number;
}

/** The first `visibleCount` entries and the number left out (a count below 1 shows one entry). */
export const windowJsonEntries = <TEntry>(entries: readonly TEntry[], visibleCount: number): JsonEntryWindow<TEntry> => {
  const shownCount = Math.min(entries.length, Math.max(1, Math.floor(visibleCount)));
  return { visible: entries.slice(0, shownCount), hiddenCount: entries.length - shownCount };
};

/** A JSON value as indented text (two spaces), key order kept; a value JSON cannot carry gives `null`. */
export const formatJsonText = (value: unknown): string => JSON.stringify(value ?? null, null, 2) ?? "null";

/** A scalar as the tree writes it: a string in quotes with its escapes, the others as JSON. */
export const formatJsonScalar = (value: unknown): string => {
  const kind = jsonValueKindOf(value);
  if (kind === "null") return "null";
  return JSON.stringify(value) ?? "null";
};
