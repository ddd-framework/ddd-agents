import { type ReactNode, useEffect, useRef } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
import { AgentSheet } from "../phone/AgentSheet";
import { useAgentsPhoneLayout } from "../phone/phone-layout";
import styles from "./chat-parts.module.scss";

export interface AgentWindowSidePanelSearch {
  /** The host owns the query; the results are the panel's content. */
  query: string;
  onQueryChange: (query: string) => void;
  /** The field's placeholder and accessible name: the host's text. */
  placeholder: string;
  /** A change puts the cursor into the field again (⌘F while the panel is open); the field takes the focus on open too. */
  focusRequest?: number;
}

export interface AgentWindowSidePanelProps {
  /** The panel's heading: the host's text ("Conversations", "Search in the conversation"). */
  title: string;
  search: AgentWindowSidePanelSearch;
  /** The accessible name of the close button and the scrim: the host's text. */
  closeLabel: string;
  onClose: () => void;
  /** A drawer over the chat instead of a column beside it (a compact window, a box too narrow for both). */
  coversChat: boolean;
  /** The icons of the close button and the search field; default the package icons `close` and `search`. */
  closeIcon?: ReactNode;
  searchIcon?: ReactNode;
  /**
   * Beside the search field, at its end: the host's control of the list's filter (a filter button opening the history
   * kinds, a chip). Default none: the field takes the whole row.
   */
  searchAccessory?: ReactNode;
  className?: string;
  /**
   * What the panel holds, for the phone layout's sheet (`data-sheet`): `history` (default; the focus goes to the
   * sheet's title on open) or `search` (the focus goes to the field, the keyboard comes with it).
   */
  kind?: "history" | "search";
  /** The phone layout's sheet foot at the start (e.g. "New chat"); hidden while the keyboard is up. Wider windows ignore it. */
  foot?: ReactNode;
  /**
   * Open or closed, for the phone layout's sheet: a host that keeps the panel mounted and sets false lets the sheet slide
   * down before it goes. Default true (a host that unmounts the panel closes it at once).
   */
  isOpen?: boolean;
  children: ReactNode;
}

/**
 * A panel inside the agent window, at the start of the chat: the history of conversations or the search in the
 * conversation, with a heading, a close button and a search field. Beside the chat it is a column; where the chat has
 * no room, a drawer over the chat with a dimmed scrim that closes it. It stays inside the window's box (no portal).
 */
export const AgentWindowSidePanel = (props: AgentWindowSidePanelProps) => {
  const { title, search, closeLabel, onClose, coversChat, closeIcon, searchIcon, searchAccessory, className, children } = props;
  const { kind = "history", foot, isOpen = true } = props;
  const inputRef = useRef<HTMLInputElement>(null);
  const focusRequest = search.focusRequest;
  // On a phone (`AgentsEnvironment.phoneLayout`) the panel is a bottom sheet of the whole height.
  const isPhoneLayout = useAgentsPhoneLayout();
  const isFirstFocusRef = useRef(true);
  // biome-ignore lint/correctness/useExhaustiveDependencies: a new request focuses the field again
  useEffect(() => {
    const isFirstFocus = isFirstFocusRef.current;
    isFirstFocusRef.current = false;
    // the sheet places the first focus itself (the title, or the field of a search)
    if (isPhoneLayout && isFirstFocus) return;
    inputRef.current?.focus({ preventScroll: true });
  }, [focusRequest]);
  const searchInputField = (
    <div className={styles.searchField}>
      <span className={styles.searchIcon} aria-hidden>
        {searchIcon ?? <Icon name="search" pixelSize={16} />}
      </span>
      <input
        ref={inputRef}
        type="search"
        className={styles.searchInput}
        value={search.query}
        placeholder={search.placeholder}
        aria-label={search.placeholder}
        onChange={(event) => search.onQueryChange(event.target.value)}
        onKeyDown={(event) => {
          // "Return" on a phone leaves the field (the keyboard goes); the hits stay
          if (isPhoneLayout && event.key === "Enter") event.currentTarget.blur();
        }}
      />
    </div>
  );
  const searchField =
    searchAccessory !== undefined && searchAccessory !== null ? (
      <div className={styles.searchRow}>
        {searchInputField}
        <div className={styles.searchAccessory} data-testid="agent-window-side-panel-search-accessory">
          {searchAccessory}
        </div>
      </div>
    ) : (
      searchInputField
    );
  if (isPhoneLayout) {
    return (
      <AgentSheet
        isOpen={isOpen}
        onClose={onClose}
        title={title}
        kind={kind}
        isFullHeight
        header={searchField}
        foot={foot}
        closeLabel={closeLabel}
        initialFocus={kind === "search" ? inputRef : "title"}
        className={className}
      >
        <section aria-label={title} className={styles.panelSheetBody} data-testid="agent-window-side-panel">
          {children}
        </section>
      </AgentSheet>
    );
  }
  return (
    <>
      {coversChat ? (
        <button type="button" tabIndex={-1} aria-label={closeLabel} className={styles.scrim} data-testid="agent-window-side-panel-scrim" onClick={onClose} />
      ) : null}
      <section
        aria-label={title}
        className={classNames(styles.panel, coversChat && styles.panelCoversChat, className)}
        data-testid="agent-window-side-panel"
      >
        <div className={styles.panelHead}>
          <div className={styles.panelTitleRow}>
            <h2 className={styles.panelTitle}>{title}</h2>
            <button type="button" className={styles.panelClose} aria-label={closeLabel} onClick={onClose}>
              {closeIcon ?? <Icon name="close" pixelSize={16} />}
            </button>
          </div>
          {searchField}
        </div>
        <div className={styles.panelBody}>{children}</div>
      </section>
    </>
  );
};
