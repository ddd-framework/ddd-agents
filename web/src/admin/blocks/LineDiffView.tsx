import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { Fragment, useMemo, useState } from "react";
import { foldEqualLines, type LineDiff, type LineDiffRow } from "./line-diff";

export interface LineDiffViewProps {
  /** The diff to draw (`diffLines(before, after)`). */
  diff: LineDiff;
  /** Equal lines kept around every change (default 3); longer equal runs are folded and open on a click. */
  contextLineCount?: number;
  /** How many rows are drawn before "Show more" (default 1500). */
  maximumRows?: number;
  /** Accessible name of the diff ("Payload of call 4 against call 5"). */
  "aria-label": string;
  className?: string;
}

const ROW_CLASS_NAMES: Readonly<Record<LineDiffRow["kind"], string>> = {
  equal: "",
  removed: "bg-destructive/10",
  added: "bg-success/10",
};

const MARKS: Readonly<Record<LineDiffRow["kind"], string>> = { equal: " ", removed: "−", added: "+" };

const DiffRow = ({ diffRow }: { diffRow: LineDiffRow }) => (
  <tr data-diff-kind={diffRow.kind} className={ROW_CLASS_NAMES[diffRow.kind]}>
    <td className="w-px px-2 text-right text-muted-foreground tabular-nums select-none">{diffRow.beforeLineNumber ?? ""}</td>
    <td className="w-px px-2 text-right text-muted-foreground tabular-nums select-none">{diffRow.afterLineNumber ?? ""}</td>
    <td
      aria-hidden
      className={cn("w-px px-1 text-center select-none", diffRow.kind === "removed" && "text-destructive", diffRow.kind === "added" && "text-success")}
    >
      {MARKS[diffRow.kind]}
    </td>
    <td className="px-2 break-words whitespace-pre-wrap">
      {diffRow.kind !== "equal" && <span className="sr-only">{diffRow.kind === "removed" ? "− " : "+ "}</span>}
      {diffRow.text}
    </td>
  </tr>
);

/**
 * A line diff as a table: line number in the first text, line number in the second, the mark (`−` only in the first,
 * `+` only in the second) and the line. Equal lines far from a change are folded into one row that says how many they
 * are and opens on a click. Added and removed lines carry a tint and their mark, so the colour is not the only sign.
 */
export const LineDiffView = ({ diff, contextLineCount = 3, maximumRows = 1500, "aria-label": ariaLabel, className }: LineDiffViewProps) => {
  const { t } = useTranslate();
  const sections = useMemo(() => foldEqualLines(diff.rows, contextLineCount), [diff.rows, contextLineCount]);
  const [openSectionIndexes, setOpenSectionIndexes] = useState<ReadonlySet<number>>(new Set());
  const [rowLimit, setRowLimit] = useState(maximumRows);

  if (diff.rows.length === 0) {
    return <p className={cn("text-sm text-muted-foreground", className)}>{t("Both texts are empty.")}</p>;
  }

  let drawnRows = 0;
  let isCut = false;
  return (
    <div data-slot="line-diff" className={cn("min-w-0 overflow-x-auto rounded-lg border bg-muted/40", className)}>
      <table aria-label={ariaLabel} className="w-full border-collapse font-mono text-xs leading-relaxed">
        <tbody>
          {sections.map((section, sectionIndex) => {
            if (isCut) return null;
            const firstRow = section.rows[0];
            const sectionKey = `${section.kind}-${firstRow?.beforeLineNumber ?? "x"}-${firstRow?.afterLineNumber ?? "x"}`;
            if (section.kind === "folded" && !openSectionIndexes.has(sectionIndex)) {
              return (
                <tr key={sectionKey} data-diff-kind="folded">
                  <td colSpan={4} className="border-y border-border bg-card/60 px-2 py-0.5 text-center">
                    <button
                      type="button"
                      onClick={() => setOpenSectionIndexes((current) => new Set(current).add(sectionIndex))}
                      className="rounded-sm text-muted-foreground underline-offset-2 outline-none hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                    >
                      {t("{count, plural, one {# unchanged line} other {# unchanged lines}}", { count: section.rows.length })}
                    </button>
                  </td>
                </tr>
              );
            }
            const remaining = rowLimit - drawnRows;
            const shownRows = section.rows.length > remaining ? section.rows.slice(0, Math.max(0, remaining)) : section.rows;
            drawnRows += shownRows.length;
            if (shownRows.length < section.rows.length) isCut = true;
            return (
              <Fragment key={sectionKey}>
                {shownRows.map((diffRow) => (
                  <DiffRow key={`${diffRow.kind}-${diffRow.beforeLineNumber ?? "x"}-${diffRow.afterLineNumber ?? "x"}`} diffRow={diffRow} />
                ))}
              </Fragment>
            );
          })}
        </tbody>
      </table>
      {isCut && (
        <div className="border-t border-border px-2 py-1 text-center text-xs">
          <button
            type="button"
            onClick={() => setRowLimit((current) => current + maximumRows)}
            className="rounded-sm text-primary-emphasis underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
          >
            {t("Show more lines")}
          </button>
        </div>
      )}
    </div>
  );
};
