/** An identifier in words: the last part of a dotted key, camel case or upper snake case split (`web.pageSaved` → `Page saved`). */
export const wordsOfOutcomeKey = (key: string): string => {
  const lastPart = key.split(".").pop() ?? key;
  const words = /^[A-Z0-9_]+$/.test(lastPart) ? lastPart.toLowerCase().replace(/_+/g, " ") : lastPart.replace(/([a-z0-9])([A-Z])/g, "$1 $2").replace(/[_-]+/g, " ").toLowerCase();
  const trimmed = words.trim();
  return trimmed === "" ? key : `${trimmed[0].toUpperCase()}${trimmed.slice(1)}`;
};
