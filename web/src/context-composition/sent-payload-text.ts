import { formatJsonText, parseJsonContainer } from "../admin/blocks/json-tree";

/** The payload as a value: an object as it is, a JSON text parsed, anything else unchanged. */
export const readSentPayloadValue = (payload: unknown): unknown => {
  if (typeof payload !== "string") return payload ?? null;
  return parseJsonContainer(payload) ?? payload;
};

/** The payload as indented JSON text (a text that is not JSON stays as it is): what Raw shows, Copy writes and the diff compares. */
export const formatSentPayloadText = (payload: unknown): string => {
  const value = readSentPayloadValue(payload);
  return typeof value === "string" ? value : formatJsonText(value);
};
