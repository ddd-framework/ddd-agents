import { type KeyboardEvent, type ReactElement, type ReactNode, useCallback, useEffect, useId, useRef, useState } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { AgentChatPartTooltipRenderer } from "./chat-part-tooltip";
import styles from "./chat-parts.module.scss";
import { useDismissableLayer } from "./use-dismissable-layer";

/** One space the agent can work in, as the host names it (e.g. the shared admin space and the personal space). */
export interface AgentSpaceChoice {
  /** The host's stable key of the space (`shared`, `personal`, …); `onChoose` answers it. */
  key: string;
  /** The space's name on the chip and in the list, shown as it comes ("Admin team"). */
  label: string;
  /** One line under the name in the list ("The space of all internal admins: everyone sees the conversation"). */
  description?: string;
  /** The space's icon on the chip and in the list; none draws no icon. */
  icon?: ReactNode;
}

/** Where the list opens: above the chip (the default, the composer sits at the window's bottom) or below it. */
export type AgentSpaceChipListSide = "above" | "below";

export interface AgentSpaceChipProps {
  /** The spaces on offer, in the list's order. */
  spaces: readonly AgentSpaceChoice[];
  /** The key of the space the conversation works in (or the next one starts in); null draws nothing (still loading). */
  chosenSpaceKey: string | null;
  /**
   * The owner's pick. Without it, or with fewer than two spaces, the chip names the space and opens nothing (standard:
   * the picker shows only when the account can choose between more than one space).
   */
  onChoose?: (spaceKey: string) => void;
  /**
   * The chip belongs to a conversation that exists: its pick acts on that conversation (the host moves it, or starts a
   * new one in the picked space), not on the next start. Changes the list's heading.
   */
  ofConversation?: boolean;
  /** A line under the list's heading, e.g. what a pick does to a running conversation; the host's text. */
  hint?: string;
  /** The one-line note after a switch (the host's text, e.g. "New conversation in the Admin team space …"); null hides it. */
  switchNote?: string | null;
  /** Smaller, without the padding around the chip (an input bar on every page). */
  isCompact?: boolean;
  /** Where the list opens; default `above`. */
  listSide?: AgentSpaceChipListSide;
  /** The host's tooltip around the trigger (label "Space: …"); default the native `title`. */
  renderTooltip?: AgentChatPartTooltipRenderer;
  className?: string;
  triggerClassName?: string;
  /** `data-testid` of the chip's box; the parts take `<testId>-trigger`, `-list`, `-option-<key>`, `-note`. Default `agent-space-chip`. */
  testId?: string;
}

/**
 * Where the agent works in a conversation: the chip with the conversation's agent space in the composer's top row
 * (chat-controls standard: the composer holds what goes with the next message). With `onChoose` and more than one
 * space it opens the list of the host's spaces (name, one line, icon, a check at the chosen one); before the first send
 * the pick sets the space the conversation starts in, for a conversation that exists (`ofConversation`) the host
 * decides what the pick does (move it, or start a new conversation) and says so in `switchNote`.
 *
 * Generic over the host's spaces: the package knows no space kind. A host with a shared admin space and a personal
 * space (e.g. "Admin team" / "Personal") passes those two; the start parameter and the switch stay the host's.
 */
export const AgentSpaceChip = (props: AgentSpaceChipProps) => {
  const {
    spaces,
    chosenSpaceKey,
    onChoose,
    ofConversation = false,
    hint,
    switchNote = null,
    isCompact = false,
    listSide = "above",
    renderTooltip,
    className,
    triggerClassName,
    testId = "agent-space-chip",
  } = props;
  const [isOpen, setOpen] = useState(false);
  const anchorRef = useRef<HTMLDivElement>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const listRef = useRef<HTMLDivElement>(null);
  const listId = useId();
  const headingId = useId();
  const close = useCallback(() => setOpen(false), []);
  useDismissableLayer(anchorRef, isOpen, close);

  // keyboard: the opened list takes the focus at the chosen space
  useEffect(() => {
    if (!isOpen) return;
    listRef.current?.querySelector<HTMLButtonElement>('button[aria-pressed="true"]')?.focus();
  }, [isOpen]);

  const chosenSpace = chosenSpaceKey === null ? null : (spaces.find((space) => space.key === chosenSpaceKey) ?? null);
  if (chosenSpace === null) return null;
  const isPicker = onChoose !== undefined && spaces.length > 1;
  const triggerLabel = translateText("Space: %space%", { space: chosenSpace.label });
  // a pick or Escape gives the focus back to the chip (the layer itself closes through useDismissableLayer)
  const closeAndFocusTrigger = () => {
    setOpen(false);
    triggerRef.current?.focus();
  };
  const onAnchorKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    if (isOpen && event.key === "Escape") triggerRef.current?.focus();
  };

  const chipContent = (
    <>
      {chosenSpace.icon ? <span className={styles.spaceChipIcon}>{chosenSpace.icon}</span> : null}
      <span className={styles.spaceChipLabel}>{chosenSpace.label}</span>
    </>
  );

  const trigger: ReactElement = isPicker ? (
    <button
      ref={triggerRef}
      type="button"
      className={classNames(styles.spaceChip, styles.spaceChipButton, triggerClassName)}
      aria-label={triggerLabel}
      title={renderTooltip ? undefined : triggerLabel}
      aria-expanded={isOpen}
      aria-controls={isOpen ? listId : undefined}
      data-testid={`${testId}-trigger`}
      onClick={() => setOpen((wasOpen) => !wasOpen)}
    >
      {chipContent}
      <Icon name="chevronDown" pixelSize={12} />
    </button>
  ) : (
    <span
      className={classNames(styles.spaceChip, triggerClassName)}
      title={renderTooltip ? undefined : translateText("The agent works in this space for the whole conversation.")}
      data-testid={`${testId}-trigger`}
    >
      {chipContent}
    </span>
  );

  return (
    <div className={classNames(styles.spaceChipBox, isCompact && styles.spaceChipBoxCompact, className)} data-testid={testId}>
      <div ref={anchorRef} className={styles.anchor} onKeyDown={onAnchorKeyDown}>
        {renderTooltip ? renderTooltip(trigger, isPicker ? triggerLabel : translateText("The agent works in this space for the whole conversation.")) : trigger}
        {isPicker && isOpen ? (
          <div
            ref={listRef}
            id={listId}
            role="group"
            aria-labelledby={headingId}
            className={classNames(styles.layer, styles.layerStart, listSide === "above" && styles.layerAbove)}
            data-testid={`${testId}-list`}
          >
            <p id={headingId} className={styles.layerHeading}>
              {ofConversation ? translateText("Space of this conversation") : translateText("Space of the new conversation")}
            </p>
            {hint ? <p className={classNames(styles.quiet, styles.spaceChipHint)}>{hint}</p> : null}
            <ul className={styles.paneBody} style={{ gap: 2, margin: 0, padding: 0, listStyle: "none" }}>
              {spaces.map((space) => {
                const isChosen = space.key === chosenSpace.key;
                return (
                  <li key={space.key}>
                    <button
                      type="button"
                      className={classNames(styles.option, isChosen && styles.optionCurrent)}
                      aria-pressed={isChosen}
                      data-space-key={space.key}
                      data-testid={`${testId}-option-${space.key}`}
                      onClick={() => {
                        closeAndFocusTrigger();
                        if (!isChosen) onChoose(space.key);
                      }}
                    >
                      {space.icon ? <span className={styles.spaceChipOptionIcon}>{space.icon}</span> : null}
                      <span className={styles.optionBody}>
                        <span className={styles.optionHead}>
                          <span className={styles.optionName}>{space.label}</span>
                        </span>
                        {space.description ? <span className={styles.quiet}>{space.description}</span> : null}
                      </span>
                      <span className={classNames(styles.optionMark, !isChosen && styles.optionMarkHidden)}>
                        <Icon name="check" pixelSize={14} />
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          </div>
        ) : null}
      </div>
      {switchNote ? (
        <p className={styles.spaceChipNote} role="status" data-testid={`${testId}-note`}>
          {switchNote}
        </p>
      ) : null}
    </div>
  );
};
