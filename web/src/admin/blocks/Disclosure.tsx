import { Collapsible, CollapsibleContent, CollapsibleTrigger } from "@mgamadeus/ddd-admin-ui/primitives";
import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import { ChevronRight } from "lucide-react";
import type { ReactNode } from "react";

export interface DisclosureProps {
  /** The line that opens and closes the content. */
  title: ReactNode;
  /** Right of the title, outside the click target's text (figures, a badge). */
  meta?: ReactNode;
  children: ReactNode;
  /** Uncontrolled: open at first. */
  defaultOpen?: boolean;
  /** Controlled state. */
  open?: boolean;
  onOpenChange?: (open: boolean) => void;
  /** `sm`: a line inside a list or a table cell. `md` (default): a section line. */
  size?: "sm" | "md";
  disabled?: boolean;
  className?: string;
  triggerClassName?: string;
  contentClassName?: string;
}

/**
 * A line that opens the content below it: a chevron that turns, the title, an optional right-aligned `meta`. The
 * content is mounted only while open, so a closed disclosure costs nothing. The trigger is one button
 * (`aria-expanded`, `aria-controls`); `meta` is part of it, so it holds no control of its own.
 */
export const Disclosure = ({
  title,
  meta,
  children,
  defaultOpen,
  open,
  onOpenChange,
  size = "md",
  disabled,
  className,
  triggerClassName,
  contentClassName,
}: DisclosureProps) => (
  <Collapsible data-slot="disclosure" defaultOpen={defaultOpen} open={open} onOpenChange={onOpenChange} disabled={disabled} className={cn("group/disclosure min-w-0", className)}>
    <CollapsibleTrigger
      className={cn(
        "flex w-full min-w-0 items-center gap-2 rounded-md text-left outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-default",
        size === "sm" ? "py-1 text-sm" : "py-1.5 text-sm font-medium",
        triggerClassName,
      )}
    >
      <ChevronRight
        aria-hidden
        className={cn("shrink-0 text-muted-foreground transition-transform group-data-[state=open]/disclosure:rotate-90", size === "sm" ? "size-3.5" : "size-4")}
      />
      <span className="min-w-0 flex-1">{title}</span>
      {meta !== undefined && meta !== null && <span className="shrink-0 text-muted-foreground">{meta}</span>}
    </CollapsibleTrigger>
    <CollapsibleContent className={contentClassName}>{children}</CollapsibleContent>
  </Collapsible>
);
