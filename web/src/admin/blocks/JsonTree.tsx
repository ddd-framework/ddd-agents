import { useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight } from "lucide-react";
import { useId, useState } from "react";
import { formatJsonScalar, JSON_TREE_WINDOW_SIZE, jsonChildCountOf, jsonChildEntriesOf, jsonValueKindOf, type JsonValueKind, windowJsonEntries } from "./json-tree";

export interface JsonTreeProps {
  /** The value to show: anything `JSON.parse` returns. */
  value: unknown;
  /** How many levels are open at first (0: only the root line; default 2). */
  defaultExpandDepth?: number;
  /** How many children of one object or array are drawn before "Show more" (default 100). */
  windowSize?: number;
  /** Accessible name of the tree. */
  "aria-label"?: string;
  className?: string;
}

const SCALAR_CLASS_NAMES: Readonly<Record<JsonValueKind, string>> = {
  string: "text-success",
  number: "text-warning",
  boolean: "text-primary-emphasis",
  null: "text-muted-foreground italic",
  object: "",
  array: "",
};

interface JsonTreeNodeProps {
  nodeKey: string | number | null;
  value: unknown;
  depth: number;
  defaultExpandDepth: number;
  windowSize: number;
}

const JsonTreeNode = ({ nodeKey, value, depth, defaultExpandDepth, windowSize }: JsonTreeNodeProps) => {
  const { t } = useTranslate();
  const kind = jsonValueKindOf(value);
  const isContainer = kind === "object" || kind === "array";
  const [isOpen, setIsOpen] = useState(depth < defaultExpandDepth);
  const [visibleCount, setVisibleCount] = useState(windowSize);
  const groupId = useId();
  const keyLabel =
    nodeKey === null ? null : (
      <span className={typeof nodeKey === "number" ? "text-muted-foreground" : "text-info"}>
        {typeof nodeKey === "number" ? nodeKey : JSON.stringify(nodeKey)}
        <span className="text-muted-foreground">: </span>
      </span>
    );

  if (!isContainer) {
    return (
      <li role="treeitem" aria-selected={false} className="flex min-w-0 gap-1 pl-5">
        <span className="min-w-0 break-words whitespace-pre-wrap">
          {keyLabel}
          <span className={SCALAR_CLASS_NAMES[kind]}>{formatJsonScalar(value)}</span>
        </span>
      </li>
    );
  }

  const childCount = jsonChildCountOf(value);
  const summary =
    kind === "array"
      ? t("{count, plural, one {# item} other {# items}}", { count: childCount })
      : t("{count, plural, one {# key} other {# keys}}", { count: childCount });
  const openBracket = kind === "array" ? "[" : "{";
  const closeBracket = kind === "array" ? "]" : "}";
  const entryWindow = isOpen ? windowJsonEntries(jsonChildEntriesOf(value), visibleCount) : null;

  return (
    <li role="treeitem" aria-selected={false} aria-expanded={childCount > 0 ? isOpen : undefined} className="min-w-0">
      <button
        type="button"
        disabled={childCount === 0}
        aria-expanded={childCount > 0 ? isOpen : undefined}
        aria-controls={isOpen ? groupId : undefined}
        onClick={() => setIsOpen((current) => !current)}
        className="flex max-w-full items-start gap-1 rounded-sm text-left outline-none hover:bg-tint focus-visible:ring-2 focus-visible:ring-ring disabled:hover:bg-transparent"
      >
        <ChevronRight aria-hidden className={cn("mt-0.5 size-3.5 shrink-0 text-muted-foreground transition-transform", isOpen && "rotate-90", childCount === 0 && "invisible")} />
        <span className="min-w-0 break-words">
          {keyLabel}
          <span className="text-muted-foreground">
            {openBracket}
            {(!isOpen || childCount === 0) && (
              <>
                {childCount > 0 && <span className="px-1">{summary}</span>}
                {closeBracket}
              </>
            )}
          </span>
        </span>
      </button>
      {entryWindow !== null && childCount > 0 && (
        <>
          <ul id={groupId} role="group" className="ml-[7px] border-l border-border pl-2">
            {entryWindow.visible.map((entry) => (
              <JsonTreeNode key={entry.key} nodeKey={entry.key} value={entry.value} depth={depth + 1} defaultExpandDepth={defaultExpandDepth} windowSize={windowSize} />
            ))}
            {entryWindow.hiddenCount > 0 && (
              <li role="none" className="pl-5">
                <button
                  type="button"
                  data-slot="json-tree-show-more"
                  onClick={() => setVisibleCount((current) => current + windowSize)}
                  className="rounded-sm text-primary-emphasis underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                >
                  {t("Show %count% more (%remaining% not shown)", {
                    replacements: { count: Math.min(windowSize, entryWindow.hiddenCount), remaining: entryWindow.hiddenCount },
                  })}
                </button>
              </li>
            )}
          </ul>
          <span className="pl-5 text-muted-foreground">{closeBracket}</span>
        </>
      )}
    </li>
  );
};

/**
 * A JSON value as a tree: objects and arrays open and close (the first `defaultExpandDepth` levels are open), a closed
 * one says how many keys or items it holds, scalars are coloured by kind. A container draws its children only while
 * open and at most `windowSize` of them at a time ("Show more" adds the next window), so a payload with thousands of
 * entries stays light. Strings are shown whole, wrapped. Nothing of the value is inserted as HTML.
 */
export const JsonTree = ({ value, defaultExpandDepth = 2, windowSize = JSON_TREE_WINDOW_SIZE, "aria-label": ariaLabel, className }: JsonTreeProps) => (
  <ul data-slot="json-tree" role="tree" aria-label={ariaLabel} className={cn("min-w-0 font-mono text-xs leading-relaxed", className)}>
    <JsonTreeNode nodeKey={null} value={value} depth={0} defaultExpandDepth={defaultExpandDepth} windowSize={Math.max(1, windowSize)} />
  </ul>
);
