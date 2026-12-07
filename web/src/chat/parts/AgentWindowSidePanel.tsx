import { type ReactNode, useEffect, useRef } from "react";
import { classNames } from "../../provider/class-names";
import { Icon } from "../../provider/components";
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
  className?: string;
  children: ReactNode;
}

/**
 * A panel inside the agent window, at the start of the chat: the history of conversations or the search in the
 * conversation, with a heading, a close button and a search field. Beside the chat it is a column; where the chat has
 * no room, a drawer over the chat with a dimmed scrim that closes it. It stays inside the window's box (no portal).
 */
export const AgentWindowSidePanel = (props: AgentWindowSidePanelProps) => {
  const { title, search, closeLabel, onClose, coversChat, closeIcon, searchIcon, className, children } = props;
  const inputRef = useRef<HTMLInputElement>(null);
  const focusRequest = search.focusRequest;
  // biome-ignore lint/correctness/useExhaustiveDependencies: a new request focuses the field again
  useEffect(() => {
    inputRef.current?.focus({ preventScroll: true });
  }, [focusRequest]);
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
            />
          </div>
        </div>
        <div className={styles.panelBody}>{children}</div>
      </section>
    </>
  );
};
