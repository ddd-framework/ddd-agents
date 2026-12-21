import { formatUiNumber, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { EmptyValue, Tag } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { TriangleAlert } from "lucide-react";
import { chronicleAreaLabelOf } from "./agent-chronicle-format";

/** The area of an entry: a quiet tag with the area's name. */
export const ChronicleAreaTag = ({ area, describeArea }: { area: string | null | undefined; describeArea?: (area: string) => string | null }) => {
  const { t } = useTranslate();
  if (!area) return <EmptyValue />;
  return <Tag size="sm">{chronicleAreaLabelOf(area, t, describeArea)}</Tag>;
};

const IMPORTANCE_LEVELS = [1, 2, 3, 4, 5] as const;

/** Colour of the filled dots: calm up to 3, warning at 4, danger at 5 (something broke or changed the business). */
const importanceColour = (importance: number): string => (importance >= 5 ? "bg-destructive" : importance >= 4 ? "bg-warning" : "bg-brand");

/** How important the period was (1 quiet … 5 something broke): five dots, the value as the accessible name. */
export const ChronicleImportance = ({ importance }: { importance: number | null | undefined }) => {
  const { t } = useTranslate();
  if (typeof importance !== "number") return <EmptyValue />;
  const label = t("Importance %value% of 5", { replacements: { value: String(importance) } });
  return (
    <span role="img" aria-label={label} title={label} className="inline-flex items-center gap-1">
      {IMPORTANCE_LEVELS.map((level) => (
        <span key={level} aria-hidden className={cn("size-2 rounded-full", level <= importance ? importanceColour(importance) : "bg-tint-strong")} />
      ))}
    </span>
  );
};

/** The number of things to keep an eye on; nothing to show without any. */
export const ChronicleAttentionCount = ({ count }: { count: number }) => {
  const { t } = useTranslate();
  if (count === 0) return <EmptyValue />;
  return (
    <span
      className="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-xs font-semibold text-warning tabular-nums"
      title={t("{count, plural, one {# item to keep an eye on} other {# items to keep an eye on}}", { count })}
    >
      <TriangleAlert className="size-3.5" aria-hidden />
      {formatUiNumber(count)}
    </span>
  );
};
