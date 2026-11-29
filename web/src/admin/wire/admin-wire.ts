/**
 * A set of the backend as it arrives: its elements under `elements` (an object set), or a plain list. Read it through
 * `wireElementsOf`.
 */
export type AdminWireSet<TElement> = { elements?: readonly TElement[] | null } | readonly TElement[];

/** The elements of a set in either wire form; empty for anything else. */
export const wireElementsOf = <TElement>(value: AdminWireSet<TElement> | null | undefined): TElement[] => {
  if (Array.isArray(value)) return [...(value as readonly TElement[])];
  if (value !== null && typeof value === "object") {
    const elements = (value as { elements?: readonly TElement[] | null }).elements;
    return Array.isArray(elements) ? [...elements] : [];
  }
  return [];
};

/** A finite number of a wire value (a number, or digits as text); `null` for everything else. */
export const wireNumberOf = (value: unknown): number | null => {
  if (typeof value === "number") return Number.isFinite(value) ? value : null;
  if (typeof value === "string" && value.trim() !== "") {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : null;
  }
  return null;
};

/** The change history a stored row carries. */
export interface AdminWireChangeHistory {
  createdTime?: string | null;
  modifiedTime?: string | null;
}

/** When a stored row was created: its change history's time, else its own `created`. */
export const wireCreatedTimeOf = (row: { changeHistory?: AdminWireChangeHistory | null; created?: string | null } | null | undefined): string | null =>
  row?.changeHistory?.createdTime ?? row?.created ?? null;
