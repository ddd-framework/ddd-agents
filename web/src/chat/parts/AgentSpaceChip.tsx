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
  /** The space's icon on the chip and in the list; none draws no icon (and the chip always shows its name). */
  icon?: ReactNode;
  /**
   * The heading of the group the list shows the space under ("Shared", "Personal"); spaces of one group stand together
   * in the order of their first appearance. Without any group the list has no headings.
   */
  groupLabel?: string;
}

/** From this many spaces on the list has a search field (`isSearchable` absent). */
export const AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT = 7;

/** Where the list opens: above the chip (the default, the composer's bottom row) or below it. */
export type AgentSpaceChipListSide = "above" | "below";

/**
 * Below this width of the composer row the chip sits in, the chip shows its icon only (a phone, a floating window).
 * The row is the closest ancestor carrying `AGENTS_COMPOSER_ROW_ATTRIBUTE` (the composer's bottom row), else the
 * chip's parent.
 */
export const AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH = 480;

/**
 * The attribute that marks the composer's whole row (`ConversationMessageInput` sets it on its bottom action row and
 * on its root): the automatic icon-only mode of `AgentSpaceChip` measures the closest ancestor carrying it, never the
 * group of chips it sits in. A host with a composer of its own sets it on its toolbar.
 */
export const AGENTS_COMPOSER_ROW_ATTRIBUTE = "data-agents-composer-row";

/**
 * The composer row an element sits in: the closest ancestor of its parent carrying `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else
 * its parent; null for null or a detached element. The row whose width `useIsAgentComposerRowNarrow` measures; a host
 * anchors a layer (a sheet, a popover) of its own chip at it.
 */
export const findAgentComposerRowElement = (element: HTMLElement | null): HTMLElement | null => {
  if (element === null) return null;
  const parentElement = element.parentElement;
  return parentElement?.closest<HTMLElement>(`[${AGENTS_COMPOSER_ROW_ATTRIBUTE}]`) ?? parentElement;
};

/** The element whose width decides the automatic icon-only mode ({@link findAgentComposerRowElement}). */
const findAgentSpaceChipRowElement = findAgentComposerRowElement;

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
  /**
   * The chip shows the space's icon without its name (the name stays its accessible name, the tooltip and the list).
   * `true` always, `false` never; absent: automatic, while the composer row the chip sits in (the closest ancestor
   * with `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else its parent) is narrower than `iconOnlyBelowRowWidth`. A space without an
   * icon always shows its name.
   */
  isIconOnly?: boolean;
  /** The row width (px) below which the automatic mode shows the icon only; default `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` (480). */
  iconOnlyBelowRowWidth?: number;
  /**
   * In the automatic mode a narrow row (below `iconOnlyBelowRowWidth`) shows the icon AND the name cut with "…"
   * (`--agents-space-chip-narrow-label-max-width`, default 96 px) instead of the icon alone — for hosts whose spaces
   * look alike by icon (several team spaces). Default false: the icon only, as before. `isIconOnly` still wins.
   */
  truncatesLabelWhenNarrow?: boolean;
  /** Where the list opens; default `above`. */
  listSide?: AgentSpaceChipListSide;
  /**
   * The list has a search field. `true` always, `false` never; absent: from `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT`
   * spaces on, or when `onSearchTextChange` is given.
   */
  isSearchable?: boolean;
  /**
   * The search runs on the server (`useAgentSpaces().search`): the chip hands the typed text over and shows `spaces`
   * as they come. Absent: the chip filters `spaces` by name and line itself.
   */
  onSearchTextChange?: (searchText: string) => void;
  /** The host's tooltip around the trigger (label "Space: …"); default the native `title`. */
  renderTooltip?: AgentChatPartTooltipRenderer;
  className?: string;
  triggerClassName?: string;
  /** `data-testid` of the chip's box; the parts take `<testId>-trigger`, `-list`, `-option-<key>`. Default `agent-space-chip`. */
  testId?: string;
}

/**
 * Whether the row around `boxElement` (the closest marked composer row, else its parent) is narrower than
 * `belowWidth`; false while unmeasured, without `ResizeObserver` or while `isActive` is false.
 */
/**
 * Whether the composer row an element sits in (the closest ancestor with `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else its
 * parent) is narrower than `belowWidth` px, measured while `isActive` (false: always false). The measure
 * `AgentSpaceChip` uses for its icon-only mode; a host chip of its own takes its own threshold.
 */
export const useIsAgentComposerRowNarrow = (boxElement: HTMLElement | null, belowWidth: number, isActive = true): boolean => {
  const [isRowNarrow, setRowNarrow] = useState(false);
  useEffect(() => {
    const rowElement = findAgentSpaceChipRowElement(boxElement);
    if (!isActive || rowElement === null || typeof ResizeObserver === "undefined") {
      setRowNarrow(false);
      return undefined;
    }
    const measure = (width: number) => {
      // 0 = not laid out (hidden, detached): keep the name
      setRowNarrow(width > 0 && width < belowWidth);
    };
    measure(rowElement.getBoundingClientRect().width);
    const observer = new ResizeObserver((entries) => {
      const entry = entries[entries.length - 1];
      if (entry) measure(entry.contentRect.width);
    });
    observer.observe(rowElement);
    return () => observer.disconnect();
  }, [boxElement, belowWidth, isActive]);
  return isRowNarrow;
};

/**
 * Where the agent works in a conversation: the chip with the conversation's agent space in the composer's bottom row,
 * left, after the attach button (chat-controls standard: the composer holds what goes with the next message). With
 * `onChoose` and more than one space it opens the list of the host's spaces (name, one line, icon, a check at the
 * chosen one) above the chip; before the first send the pick sets the space the conversation starts in, for a
 * conversation that exists (`ofConversation`) the host decides what the pick does (move it, or start a new
 * conversation) and says so with `AgentSpaceSwitchNote` above the text field. In a narrow row it shows its icon only.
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
    isIconOnly,
    iconOnlyBelowRowWidth = AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH,
    truncatesLabelWhenNarrow = false,
    listSide = "above",
    isSearchable,
    onSearchTextChange,
    renderTooltip,
    className,
    triggerClassName,
    testId = "agent-space-chip",
  } = props;
  const [isOpen, setOpen] = useState(false);
  const [searchText, setSearchText] = useState("");
  const [boxElement, setBoxElement] = useState<HTMLDivElement | null>(null);
  const anchorRef = useRef<HTMLDivElement>(null);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const listRef = useRef<HTMLDivElement>(null);
  const listId = useId();
  const headingId = useId();
  const close = useCallback(() => setOpen(false), []);
  const changeSearchText = useCallback(
    (nextSearchText: string) => {
      setSearchText(nextSearchText);
      onSearchTextChange?.(nextSearchText);
    },
    [onSearchTextChange],
  );
  useDismissableLayer(anchorRef, isOpen, close);
  const isRowNarrow = useIsAgentComposerRowNarrow(boxElement, iconOnlyBelowRowWidth, isIconOnly === undefined);

  const showsSearch = isSearchable ?? (onSearchTextChange !== undefined || spaces.length >= AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT);

  // keyboard: the opened list takes the focus at its search field, else at the chosen space
  useEffect(() => {
    if (!isOpen) return;
    const searchField = listRef.current?.querySelector<HTMLInputElement>("input[type=search]");
    if (searchField) searchField.focus();
    else listRef.current?.querySelector<HTMLButtonElement>('button[aria-pressed="true"]')?.focus();
  }, [isOpen]);

  // a closed list forgets its search
  useEffect(() => {
    if (!isOpen && searchText !== "") changeSearchText("");
  }, [isOpen, searchText, changeSearchText]);

  const chosenSpace = chosenSpaceKey === null ? null : (spaces.find((space) => space.key === chosenSpaceKey) ?? null);
  if (chosenSpace === null) return null;
  const isPicker = onChoose !== undefined && (spaces.length > 1 || searchText !== "");
  const listedSpaces = groupAgentSpaceChoices(
    onSearchTextChange !== undefined ? spaces : filterAgentSpaceChoices(spaces, searchText),
  );
  const showsTruncatedLabel = isIconOnly === undefined && truncatesLabelWhenNarrow && isRowNarrow;
  const showsIconOnly = Boolean(chosenSpace.icon) && !showsTruncatedLabel && (isIconOnly ?? isRowNarrow);
  const triggerLabel = translateText("Space: %space%", { space: chosenSpace.label });
  const plainChipTooltip = showsIconOnly || showsTruncatedLabel ? triggerLabel : translateText("The agent works in this space for the whole conversation.");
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
      {chosenSpace.icon ? (
        <span className={styles.spaceChipIcon} aria-hidden="true">
          {chosenSpace.icon}
        </span>
      ) : null}
      <span
        className={showsIconOnly ? styles.visuallyHidden : classNames(styles.spaceChipLabel, showsTruncatedLabel && styles.spaceChipLabelTruncated)}
        data-label-truncated={showsTruncatedLabel || undefined}
      >
        {chosenSpace.label}
      </span>
    </>
  );

  const trigger: ReactElement = isPicker ? (
    <button
      ref={triggerRef}
      type="button"
      className={classNames(styles.spaceChip, styles.spaceChipButton, showsIconOnly && styles.spaceChipIconOnly, triggerClassName)}
      aria-label={triggerLabel}
      title={renderTooltip ? undefined : triggerLabel}
      aria-expanded={isOpen}
      aria-controls={isOpen ? listId : undefined}
      data-icon-only={showsIconOnly || undefined}
      data-testid={`${testId}-trigger`}
      onClick={() => setOpen((wasOpen) => !wasOpen)}
    >
      {chipContent}
      <Icon name="chevronDown" pixelSize={12} />
    </button>
  ) : (
    <span
      className={classNames(styles.spaceChip, showsIconOnly && styles.spaceChipIconOnly, triggerClassName)}
      title={renderTooltip ? undefined : plainChipTooltip}
      data-icon-only={showsIconOnly || undefined}
      data-testid={`${testId}-trigger`}
    >
      {chipContent}
    </span>
  );

  return (
    <div ref={setBoxElement} className={classNames(styles.spaceChipBox, className)} data-testid={testId}>
      <div ref={anchorRef} className={styles.anchor} onKeyDown={onAnchorKeyDown}>
        {renderTooltip ? renderTooltip(trigger, isPicker ? triggerLabel : plainChipTooltip) : trigger}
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
            {showsSearch ? (
              <input
                type="search"
                className={styles.spaceChipSearch}
                value={searchText}
                placeholder={translateText("Search spaces")}
                aria-label={translateText("Search spaces")}
                data-testid={`${testId}-search`}
                onChange={(event) => changeSearchText(event.target.value)}
              />
            ) : null}
            {listedSpaces.length === 0 ? (
              <p className={styles.quiet} data-testid={`${testId}-empty`}>
                {translateText("No space matches.")}
              </p>
            ) : null}
            {listedSpaces.map((group) => (
              <div key={group.groupLabel ?? ""} role="group" aria-label={group.groupLabel} data-testid={`${testId}-group`}>
                {group.groupLabel ? <p className={classNames(styles.quiet, styles.spaceChipGroupHeading)}>{group.groupLabel}</p> : null}
                <ul className={styles.paneBody} style={{ gap: 2, margin: 0, padding: 0, listStyle: "none" }}>
                  {group.spaces.map((space) => {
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
                          {space.icon ? (
                            <span className={styles.spaceChipOptionIcon} aria-hidden="true">
                              {space.icon}
                            </span>
                          ) : null}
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
            ))}
          </div>
        ) : null}
      </div>
    </div>
  );
};

/** The spaces whose name or line contains `searchText` (case-insensitive); all for an empty text. */
export const filterAgentSpaceChoices = (spaces: readonly AgentSpaceChoice[], searchText: string): AgentSpaceChoice[] => {
  const needle = searchText.trim().toLocaleLowerCase();
  if (needle === "") return [...spaces];
  return spaces.filter(
    (space) => space.label.toLocaleLowerCase().includes(needle) || (space.description ?? "").toLocaleLowerCase().includes(needle),
  );
};

/** One heading of the space list and its spaces. */
export interface AgentSpaceChoiceGroup {
  groupLabel: string | undefined;
  spaces: AgentSpaceChoice[];
}

/** The spaces by `groupLabel`, the groups in the order of their first space; one group without a heading when none has one. */
export const groupAgentSpaceChoices = (spaces: readonly AgentSpaceChoice[]): AgentSpaceChoiceGroup[] => {
  const groups: AgentSpaceChoiceGroup[] = [];
  for (const space of spaces) {
    const group = groups.find((candidate) => candidate.groupLabel === space.groupLabel);
    if (group) group.spaces.push(space);
    else groups.push({ groupLabel: space.groupLabel, spaces: [space] });
  }
  return groups;
};

export interface AgentSpaceSwitchNoteProps {
  /** The host's one-line note after a space switch ("New conversation in the Admin team space …"); null draws nothing. */
  note: string | null;
  className?: string;
  /** `data-testid` of the line; default `agent-space-switch-note`. */
  testId?: string;
}

/**
 * The note after a space switch, above the composer's text field (the host passes it in `inputTopSlot`, beside the
 * attached files): the chat-controls standard keeps the chip in the bottom row, and the note under the chip would break
 * that row. Inside a `status` region, so a screen reader announces it.
 */
export const AgentSpaceSwitchNote = ({ note, className, testId = "agent-space-switch-note" }: AgentSpaceSwitchNoteProps) => (
  // the live region stays mounted (empty, no height) so the note that arrives later is announced
  <div role="status" data-testid={`${testId}-region`}>
    {note ? (
      <p className={classNames(styles.spaceSwitchNote, className)} data-testid={testId}>
        {note}
      </p>
    ) : null}
  </div>
);
