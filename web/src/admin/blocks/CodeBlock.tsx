import type { CodeHighlighterLoader } from "@mgamadeus/ddd-admin-ui/files";
import { CodeText } from "@mgamadeus/ddd-admin-ui/files";
import { m, useTranslate } from "@mgamadeus/ddd-admin-ui/i18n";
import { CopyButton } from "@mgamadeus/ddd-admin-ui/list";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { WrapText } from "lucide-react";
import { type ReactNode, useState } from "react";

export interface CodeBlockProps {
  /** The text, shown as it is in a monospaced face. */
  code: string;
  /** A language the host's highlighter knows (`json`, `php`); `null` / absent: plain. */
  language?: string | null;
  /** Loads the host's highlighter on the first block shown; without it the code stays plain. */
  loadCodeHighlighter?: CodeHighlighterLoader;
  /** Long lines wrap at first (default `true`); the wrap toggle switches to sideways scrolling. */
  defaultWrap?: boolean;
  /** The wrap toggle in the block's corner (default `true`). */
  showWrapToggle?: boolean;
  /** The copy button in the block's corner (default `true`). */
  showCopyButton?: boolean;
  /** Left of the block's buttons (a caption, a badge). */
  caption?: ReactNode;
  /** Height: `auto` grows with the text up to 24 rem and scrolls inside; `fill` takes the height it is given. */
  height?: "auto" | "fill";
  /** Accessible name of the code region. */
  "aria-label"?: string;
  className?: string;
}

/**
 * Text in a monospaced block with a wrap toggle and a copy button. The code is drawn as text nodes (plain at once,
 * coloured once the host's highlighter answered), never as HTML. Copy writes exactly `code`.
 */
export const CodeBlock = ({
  code,
  language = null,
  loadCodeHighlighter,
  defaultWrap = true,
  showWrapToggle = true,
  showCopyButton = true,
  caption,
  height = "auto",
  "aria-label": ariaLabel,
  className,
}: CodeBlockProps) => {
  const { t } = useTranslate();
  const [isWrapped, setIsWrapped] = useState(defaultWrap);
  const hasBar = showWrapToggle || showCopyButton || (caption !== undefined && caption !== null);
  return (
    <div
      data-slot="code-block"
      role="group"
      aria-label={ariaLabel}
      className={cn("flex min-w-0 flex-col overflow-hidden rounded-lg border bg-muted/40", height === "fill" && "min-h-0 flex-1", className)}
    >
      {hasBar && (
        <div className="flex items-center gap-1 border-b border-border px-2 py-1">
          <div className="min-w-0 flex-1 truncate text-xs text-muted-foreground">{caption}</div>
          {showWrapToggle && (
            <button
              type="button"
              aria-pressed={isWrapped}
              aria-label={t("Wrap long lines")}
              title={t("Wrap long lines")}
              onClick={() => setIsWrapped((current) => !current)}
              className={cn(
                "inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-tint hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring",
                isWrapped && "bg-tint-strong text-foreground",
              )}
            >
              <WrapText aria-hidden className="size-3.5" />
            </button>
          )}
          {showCopyButton && <CopyButton value={code} label={m("Copy")} />}
        </div>
      )}
      <CodeText
        code={code}
        language={language}
        loadCodeHighlighter={loadCodeHighlighter}
        layout={height === "fill" ? "canvas" : "drawer"}
        className={cn("rounded-none border-0 bg-transparent", height === "auto" && "max-h-[24rem]", isWrapped && "break-words whitespace-pre-wrap")}
      />
    </div>
  );
};
