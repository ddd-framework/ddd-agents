import { useEffect, useRef, type ReactNode } from "react";
import { classNames } from "../../provider/class-names";
import type { ComposerSuggestion, ComposerSuggestionGroup, ComposerSuggestionRenderState, SuggestionQuery } from "./composer-suggestions";
import styles from "./ConversationMessageInput.module.scss";

export interface ComposerSuggestionListProps {
  /** The id of the listbox (the input's `aria-controls`). */
  listboxId: string;
  /** Its accessible name. */
  label: string;
  groups: ComposerSuggestionGroup[];
  /** The position of the active entry in the order shown (across the groups). */
  activeIndex: number;
  query: SuggestionQuery;
  onActivate: (index: number) => void;
  onAccept: (suggestion: ComposerSuggestion) => void;
  renderSuggestion?: (suggestion: ComposerSuggestion, state: ComposerSuggestionRenderState) => ReactNode;
}

/** The id of the option at a position of the list (the input's `aria-activedescendant`). */
export const composerSuggestionOptionId = (listboxId: string, index: number): string => `${listboxId}-option-${index}`;

/**
 * The list of the composer's suggestions, above the input: a listbox whose options the input names as active
 * (`aria-activedescendant`; the focus stays in the text), grouped under the groups' names, scrolled so the active entry
 * stays in view. A click accepts an entry without taking the focus from the text.
 */
export const ComposerSuggestionList = (props: ComposerSuggestionListProps) => {
  const { listboxId, label, groups, activeIndex, query, onActivate, onAccept, renderSuggestion } = props;
  const listRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const activeOption = listRef.current?.ownerDocument.getElementById(composerSuggestionOptionId(listboxId, activeIndex));
    if (activeOption && typeof activeOption.scrollIntoView === "function") activeOption.scrollIntoView({ block: "nearest" });
  }, [listboxId, activeIndex]);

  let position = 0;
  return (
    <div ref={listRef} id={listboxId} role="listbox" aria-label={label} className={styles.suggestions} data-testid="composer-suggestions">
      {groups.map((group, groupIndex) => {
        const headId = `${listboxId}-group-${groupIndex}`;
        const options = group.suggestions.map((suggestion) => {
          const index = position;
          position += 1;
          const isActive = index === activeIndex;
          return (
            <div
              key={suggestion.id}
              id={composerSuggestionOptionId(listboxId, index)}
              role="option"
              aria-selected={isActive}
              className={classNames(styles.suggestion, isActive && styles.suggestionActive)}
              data-suggestion-id={suggestion.id}
              // the focus stays in the text: a press must not blur it
              onMouseDown={(event) => event.preventDefault()}
              onMouseEnter={() => onActivate(index)}
              onClick={() => onAccept(suggestion)}
            >
              {renderSuggestion ? (
                renderSuggestion(suggestion, { isActive, query })
              ) : (
                <>
                  <span className={styles.suggestionLabel}>{suggestion.label}</span>
                  {suggestion.detail ? <span className={styles.suggestionDetail}>{suggestion.detail}</span> : null}
                </>
              )}
            </div>
          );
        });
        if (group.name === null) {
          return (
            <div key={`group:${groupIndex}`} role="group">
              {options}
            </div>
          );
        }
        return (
          <div key={`group:${groupIndex}`} role="group" aria-labelledby={headId}>
            <div id={headId} role="presentation" className={styles.suggestionGroup}>
              {group.name}
            </div>
            {options}
          </div>
        );
      })}
    </div>
  );
};
