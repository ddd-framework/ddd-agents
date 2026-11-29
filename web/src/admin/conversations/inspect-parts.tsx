import { cn } from "@mgamadeus/ddd-admin-ui/primitives";
import type { HTMLAttributes, ReactNode } from "react";

/** A small pulsing dot: a turn runs right now. `label` names it for screen readers and on hover. */
export const LiveDot = ({ label, className }: { label: string; className?: string }) => (
  <span className={cn("relative inline-flex size-2 shrink-0", className)} role="img" aria-label={label} title={label} data-slot="agent-live-dot">
    <span className="absolute inline-flex size-full animate-ping rounded-full bg-info opacity-60 motion-reduce:animate-none" />
    <span className="relative inline-flex size-2 rounded-full bg-info" />
  </span>
);

/** The attributes a host puts on the element around the chat's trace blocks (the scope of its theme mapping). */
export type AgentTraceFrameAttributes = Readonly<Record<`data-${string}`, string>>;

export interface AgentTraceFrameProps extends HTMLAttributes<HTMLDivElement> {
  frameAttributes?: AgentTraceFrameAttributes;
  children: ReactNode;
}

/**
 * The element around trace blocks of the chat side that are drawn outside the chat window. The blocks read the
 * package's `--agents-*` properties; a host that maps them to its theme below a selector of its own passes that
 * selector's attributes as `frameAttributes`.
 */
export const AgentTraceFrame = ({ frameAttributes, className, children, ...rest }: AgentTraceFrameProps) => (
  <div {...frameAttributes} {...rest} className={cn("min-w-0", className)} data-slot="agent-trace-frame">
    {children}
  </div>
);

/** A fact of a card: a small caption over its value and a muted line. */
export const InspectFactCard = ({
  caption,
  value,
  detail,
  tone,
  children,
  className,
}: {
  caption: ReactNode;
  value: ReactNode;
  detail?: ReactNode;
  tone?: "warning" | "danger";
  children?: ReactNode;
  className?: string;
}) => (
  <div
    data-slot="agent-inspect-fact"
    className={cn(
      "flex min-w-0 flex-col gap-0.5 rounded-2xl bg-card px-4 py-3 shadow-sm",
      tone === "warning" && "shadow-[inset_3px_0_0_var(--warning)]",
      tone === "danger" && "shadow-[inset_3px_0_0_var(--destructive)]",
      className,
    )}
  >
    <span className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">{caption}</span>
    <span className="truncate text-base font-bold">{value}</span>
    {detail ? (
      <span className="line-clamp-2 text-xs leading-5 text-muted-foreground" title={typeof detail === "string" ? detail : undefined}>
        {detail}
      </span>
    ) : null}
    {children}
  </div>
);

/** A thin meter: how much of a whole is used (0–100 and above; above 100 is full). */
export const InspectMeter = ({ percent, tone, label }: { percent: number; tone?: "warning" | "danger"; label: string }) => (
  <div className="h-1.5 overflow-hidden rounded-full bg-muted" role="img" aria-label={label} title={label}>
    <div
      className={cn("h-full rounded-full bg-brand-emphasis", tone === "warning" && "bg-warning", tone === "danger" && "bg-destructive")}
      style={{ width: `${Math.min(100, Math.max(0, percent))}%` }}
    />
  </div>
);

/** A quiet text button inside a row of actions. */
export const InspectActionButton = ({
  icon,
  children,
  onClick,
  disabled,
  title,
  testId,
}: {
  icon?: ReactNode;
  children: ReactNode;
  onClick: () => void;
  disabled?: boolean;
  title?: string;
  testId?: string;
}) => (
  <button
    type="button"
    onClick={onClick}
    disabled={disabled}
    title={title}
    data-testid={testId}
    className="inline-flex h-7 items-center gap-1.5 rounded-full bg-card px-2.5 text-xs font-semibold text-foreground shadow-[inset_0_0_0_1px_var(--input)] hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50 [&_svg]:size-3.5"
  >
    {icon}
    {children}
  </button>
);
