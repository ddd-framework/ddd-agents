import { translateText } from "../../provider/environment";
import { AgentSheet } from "../phone/AgentSheet";
import { AgentSidePaneBody, type AgentSidePaneBodyProps, AgentSidePaneTabs, type AgentSidePaneTabsProps } from "./AgentSidePane";
import styles from "./chat-parts.module.scss";

export interface AgentSidePaneSheetProps<TTab extends string = never>
  extends Omit<AgentSidePaneTabsProps<TTab>, "className">,
    Omit<AgentSidePaneBodyProps, "tab"> {
  /** Open or closed: the host's state (its "…" sheet's "Details" row sets it; the round X, the veil, a swipe and Escape clear it). */
  isOpen: boolean;
  onClose: () => void;
  /** The sheet's accessible name (its first line is the tab rail, the title is for screen readers); default "Details". */
  title?: string;
  /** The accessible name of the round X; default "Close". */
  closeLabel?: string;
  /** Renders the sheet into this element instead of in place (`AgentSheet.container`). */
  container?: Element | null;
  className?: string;
}

/**
 * The side pane as a bottom sheet of the whole height, for a phone: the tab rail first (it scrolls sideways; the host's
 * tabs with `extraTabs`, a view tab with its own X through `onClose`), then the selected tab's body, the round X at the
 * bottom. The host opens it from its own control (e.g. the "Details" row of its "…" sheet) and keeps `tab`; a choice of
 * tab keeps the sheet open. Takes the props of `AgentSidePaneTabs` and `AgentSidePaneBody` in one.
 */
export const AgentSidePaneSheet = <TTab extends string = never>(props: AgentSidePaneSheetProps<TTab>) => {
  const { isOpen, onClose, title, closeLabel, container, className, tabs, tab, onTabChange, counts, extraTabs, labels, ...bodyProps } = props;
  return (
    <AgentSheet
      isOpen={isOpen}
      onClose={onClose}
      title={title ?? translateText("Details")}
      isTitleHidden
      kind="details"
      isFullHeight
      closeLabel={closeLabel}
      container={container}
      className={className}
      header={
        <AgentSidePaneTabs
          tabs={tabs}
          tab={tab}
          onTabChange={onTabChange}
          counts={counts}
          extraTabs={extraTabs}
          labels={labels}
          className={styles.tabsRail}
        />
      }
    >
      <div className={styles.sidePaneSheetBody} data-testid="agent-side-pane-sheet-body">
        <AgentSidePaneBody {...bodyProps} tab={tab} />
      </div>
    </AgentSheet>
  );
};
