import { type MouseEvent, type ReactNode, useCallback, useEffect, useRef, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import { describeTraceMount } from "./trace-format";
import type { TraceDescribeMount, TraceLinkComponent, TraceStepState } from "./trace-types";
import fileStyles from "./trace-files.module.scss";
import stepStyles from "./trace-steps.module.scss";

// The small parts several trace blocks share: the icon of a state, the chevron of a disclosure, the open state of a
// disclosure, a link that is the host's link, an anchor or a button, a path that keeps its file name, a mount chip and
// the copy to the clipboard.

const STATE_LABELS: Readonly<Record<TraceStepState, () => string>> = {
  running: () => translateText("Running"),
  done: () => translateText("Done"),
  failed: () => translateText("Failed"),
  waiting: () => translateText("Waiting"),
  // "Cancelled" alone is also a contract's state in host apps: the context keeps the two translations apart.
  cancelled: () => translateText("Cancelled", undefined, "step-state"),
};

/** The word of a state ("Running", "Done", …), for a label or a badge. */
export const readTraceStateLabel = (state: TraceStepState): string => STATE_LABELS[state]();

export interface TraceStateIconProps {
  state: TraceStepState;
  /** Edge length in px. Default 15. */
  size?: number;
}

/** The icon of a state: a spinner while running, a check, a cross, a clock; it names its state to assistive technology. */
export const TraceStateIcon = (props: TraceStateIconProps) => {
  const { state, size = 15 } = props;
  const label = readTraceStateLabel(state);
  if (state === "running") {
    return <span className={stepStyles.spinner} role="img" aria-label={label} data-trace-state={state} />;
  }
  const iconName = state === "done" ? "stepDone" : state === "waiting" ? "stepWaiting" : "stepFailed";
  const stateClassName =
    state === "done"
      ? stepStyles.stateDone
      : state === "failed"
        ? stepStyles.stateFailed
        : state === "waiting"
          ? stepStyles.stateWaiting
          : stepStyles.stateCancelled;
  return (
    <span role="img" aria-label={label} data-trace-state={state} className={classNames(stepStyles.rowIcon, stateClassName)} style={{ display: "inline-flex" }}>
      <Icon name={iconName} pixelSize={size} />
    </span>
  );
};

/** The chevron of a disclosure: right while closed, down while open. */
export const TraceChevron = (props: { isOpen: boolean; className?: string }) => (
  <Icon name={props.isOpen ? "chevronDown" : "chevronRight"} pixelSize={13} className={props.className ?? stepStyles.chevron} />
);

/**
 * The open state of a disclosure that a caller may control: `isOpen` wins when given, else the state starts at
 * `defaultOpen` and the block keeps it. `onOpenChange` hears every toggle.
 */
export const useTraceDisclosure = (
  isOpen: boolean | undefined,
  defaultOpen: boolean,
  onOpenChange: ((isOpen: boolean) => void) | undefined,
): [boolean, () => void] => {
  const [ownIsOpen, setOwnIsOpen] = useState(defaultOpen);
  const shownIsOpen = isOpen ?? ownIsOpen;
  const toggle = useCallback(() => {
    setOwnIsOpen(!shownIsOpen);
    onOpenChange?.(!shownIsOpen);
  }, [shownIsOpen, onOpenChange]);
  return [shownIsOpen, toggle];
};

export interface TraceLinkProps {
  /** Where the link leads; with it the link is the host's link component or an anchor. */
  href?: string | null;
  /** What a click does; without `href` the link is a button. */
  onClick?: (event: MouseEvent) => void;
  linkComponent?: TraceLinkComponent;
  className?: string;
  title?: string;
  children?: ReactNode;
}

/** A link of a trace block: the host's link for a route, a plain anchor without one, a button for a callback. */
export const TraceLink = (props: TraceLinkProps) => {
  const { href, onClick, linkComponent: LinkComponent, className = stepStyles.link, title, children } = props;
  if (href) {
    if (LinkComponent) {
      return (
        <LinkComponent href={href} className={className} title={title}>
          {children}
        </LinkComponent>
      );
    }
    return (
      <a href={href} className={className} title={title} onClick={onClick}>
        {children}
      </a>
    );
  }
  if (!onClick) return null;
  return (
    <button type="button" className={className} title={title} onClick={onClick}>
      {children}
    </button>
  );
};

export interface TracePathProps {
  path: string;
  /** Monospaced, as in a file list. */
  isMonospaced?: boolean;
  /** Struck through (a deleted file). */
  isRemoved?: boolean;
  className?: string;
}

/** A file path on one line that keeps its file name when it is too long: the folders give way first. */
export const TracePath = (props: TracePathProps) => {
  const { path, isMonospaced = false, isRemoved = false, className } = props;
  const lastSlash = path.replace(/\/+$/, "").lastIndexOf("/");
  const folders = lastSlash >= 0 ? path.slice(0, lastSlash + 1) : "";
  const name = lastSlash >= 0 ? path.slice(lastSlash + 1) : path;
  return (
    <span
      className={classNames(fileStyles.path, isMonospaced && fileStyles.pathMono, isRemoved && fileStyles.pathRemoved, className)}
      title={path}
    >
      {folders !== "" ? <span className={fileStyles.pathFolders}>{folders}</span> : null}
      <span className={fileStyles.pathName}>{name}</span>
    </span>
  );
};

export interface TraceMountChipProps {
  mountKind?: string | null;
  mountName?: string | null;
  driveSpaceId?: number | null;
  describeMount?: TraceDescribeMount;
}

/** The chip that names the mount of a file: the host's label and tint, else the mount's name. Nothing without a label. */
export const TraceMountChip = (props: TraceMountChipProps) => {
  const mount = describeTraceMount(props.describeMount, props.mountKind, props.mountName, props.driveSpaceId);
  if (mount === null) return null;
  const toneClassName =
    mount.tone === "own"
      ? fileStyles.mountOwn
      : mount.tone === "shared"
        ? fileStyles.mountShared
        : mount.tone === "external"
          ? fileStyles.mountExternal
          : undefined;
  return (
    <span className={classNames(fileStyles.mount, toneClassName)} title={mount.label}>
      <span className={fileStyles.mountLabel}>{mount.label}</span>
    </span>
  );
};

/** Writes text to the clipboard; false when the browser refuses (no permission, no secure context). */
export const copyTraceText = async (text: string): Promise<boolean> => {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    return false;
  }
};

export interface TraceCopyButtonProps {
  /** The text to copy. */
  text: string;
  /** What the button copies, for assistive technology ("Copy arguments"). */
  label: string;
}

/** A small copy button that says "Copied" for a moment after a copy. */
export const TraceCopyButton = (props: TraceCopyButtonProps) => {
  const { text, label } = props;
  const [isCopied, setIsCopied] = useState(false);
  const resetTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(
    () => () => {
      if (resetTimer.current !== null) clearTimeout(resetTimer.current);
    },
    [],
  );
  const handleCopy = async () => {
    if (!(await copyTraceText(text))) return;
    setIsCopied(true);
    if (resetTimer.current !== null) clearTimeout(resetTimer.current);
    resetTimer.current = setTimeout(() => setIsCopied(false), 1600);
  };
  return (
    <button type="button" className={stepStyles.copyButton} aria-label={label} title={label} onClick={() => void handleCopy()}>
      <Icon name={isCopied ? "stepDone" : "copy"} pixelSize={13} />
      <span aria-live="polite">{isCopied ? translateText("Copied") : translateText("Copy")}</span>
    </button>
  );
};

/** The current moment, ticking once a second while `isTicking` (a running clock); it stands still otherwise. */
export const useTraceNow = (isTicking: boolean): number => {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!isTicking) return undefined;
    setNow(Date.now());
    const interval = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(interval);
  }, [isTicking]);
  return now;
};
