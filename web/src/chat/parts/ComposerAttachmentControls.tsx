import {
  type DragEvent,
  type HTMLAttributes,
  type ReactNode,
  useCallback,
  useMemo,
  useRef,
  useState,
} from "react";
import { classNames } from "../../provider/class-names";
import { Icon, Tooltip } from "../../provider/components";
import { translateText } from "../../provider/environment";
import type { PastedFiles } from "../ConversationMessageInput/pasted-files";
import { AgentSheet, AgentSheetRow } from "../phone/AgentSheet";
import { useAgentsPhoneLayout } from "../phone/phone-layout";
import styles from "./chat-parts.module.scss";
import { useDismissableLayer } from "./use-dismissable-layer";

/** An entry of the host in the attach menu ("Choose from files" opening its drive picker). */
export interface ComposerAttachMenuItem {
  /** Identifies the entry (its key and `data-attach-item`). */
  id: string;
  /** The label as shown: the host's own, already translated text. */
  label: string;
  icon?: ReactNode;
  onSelect: () => void;
  disabled?: boolean;
}

export interface ComposerAttachButtonProps {
  /** The files picked from the device. */
  onFiles: (files: File[]) => void;
  disabled?: boolean;
  /**
   * The host's own entries. With them the paperclip opens a small menu: "Upload from device" (the package's file input)
   * first, then these entries. Without them it opens the file input at once.
   */
  items?: readonly ComposerAttachMenuItem[];
  /** Replaces what the paperclip does (no file input, no menu): the host opens its own picker. */
  onClick?: () => void;
  /** The `accept` of the file input. Default: every type. */
  accept?: string;
  /** The icon of the button; default the package icon `upload`. */
  icon?: ReactNode;
  className?: string;
}

/**
 * The attach button of the composer: picks files from the device (`onFiles`), or opens a menu with the device upload
 * and the host's own entries (`items`), or does what the host's `onClick` says.
 */
export const ComposerAttachButton = (props: ComposerAttachButtonProps) => {
  const { onFiles, disabled = false, items, onClick, accept, icon, className } = props;
  const inputRef = useRef<HTMLInputElement>(null);
  const anchorRef = useRef<HTMLDivElement>(null);
  const [isMenuOpen, setMenuOpen] = useState(false);
  const closeMenu = useCallback(() => setMenuOpen(false), []);
  const hasMenu = onClick === undefined && items !== undefined && items.length > 0;
  // On a phone (`AgentsEnvironment.phoneLayout`) the menu is a bottom sheet with 46 px rows and the round X.
  const isPhoneLayout = useAgentsPhoneLayout();
  const isSheet = hasMenu && isPhoneLayout;
  // the sheet closes itself (veil, X, Escape); the small menu closes on a tap outside
  useDismissableLayer(anchorRef, isMenuOpen && !isSheet, closeMenu);
  const label = translateText("Attach files");
  const pickFromDevice = () => inputRef.current?.click();
  return (
    <div ref={anchorRef} className={classNames(styles.anchor, className)}>
      <input
        ref={inputRef}
        type="file"
        multiple
        accept={accept}
        className={styles.hiddenInput}
        data-testid="agent-composer-attach-input"
        onChange={(event) => {
          const pickedFiles = Array.from(event.target.files ?? []);
          event.target.value = "";
          if (pickedFiles.length > 0) onFiles(pickedFiles);
        }}
      />
      <Tooltip text={isMenuOpen || isPhoneLayout ? undefined : "Attach files"} placement="top">
        <button
          type="button"
          className={classNames(styles.trigger, styles.triggerRound)}
          aria-label={label}
          aria-haspopup={hasMenu ? (isSheet ? "dialog" : "menu") : undefined}
          aria-expanded={hasMenu ? isMenuOpen : undefined}
          disabled={disabled}
          data-testid="agent-composer-attach"
          onClick={() => {
            if (onClick) onClick();
            else if (hasMenu) setMenuOpen((open) => !open);
            else pickFromDevice();
          }}
        >
          {icon ?? <Icon name="upload" pixelSize={16} />}
        </button>
      </Tooltip>
      {isSheet ? (
        <AgentSheet isOpen={isMenuOpen} onClose={closeMenu} title={translateText("Attach")} kind="attach" initialFocus="first">
          <AgentSheetRow
            label={translateText("Upload from device")}
            icon={<Icon name="upload" pixelSize={18} />}
            hasArrow
            testId="agent-attach-sheet-device"
            onSelect={() => {
              // inside the tap: a browser opens a file picker only from a user gesture
              pickFromDevice();
              setMenuOpen(false);
            }}
          />
          {(items ?? []).map((item) => (
            <AgentSheetRow
              key={item.id}
              label={item.label}
              icon={item.icon}
              hasArrow
              disabled={item.disabled}
              testId={`agent-attach-sheet-${item.id}`}
              onSelect={() => {
                setMenuOpen(false);
                item.onSelect();
              }}
            />
          ))}
        </AgentSheet>
      ) : null}
      {hasMenu && !isSheet && isMenuOpen ? (
        <div className={classNames(styles.layer, styles.layerNarrow, styles.layerAbove)} role="menu" data-testid="agent-composer-attach-menu">
          <button
            type="button"
            role="menuitem"
            className={styles.option}
            data-attach-item="device"
            onClick={() => {
              setMenuOpen(false);
              pickFromDevice();
            }}
          >
            <span className={styles.optionMark}>
              <Icon name="upload" pixelSize={14} />
            </span>
            {translateText("Upload from device")}
          </button>
          {items.map((item) => (
            <button
              key={item.id}
              type="button"
              role="menuitem"
              className={styles.option}
              disabled={item.disabled}
              data-attach-item={item.id}
              onClick={() => {
                setMenuOpen(false);
                item.onSelect();
              }}
            >
              <span className={styles.optionMark}>{item.icon ?? null}</span>
              {item.label}
            </button>
          ))}
        </div>
      ) : null}
    </div>
  );
};

export interface ComposerDropHintProps {
  /** The agent's name ("Drop files to give them to …"); without it a neutral line. */
  agentName?: string | null;
  className?: string;
}

/** The layer over the chat while files are dragged over it (`useComposerFileDrop().isDragging`). */
export const ComposerDropHint = ({ agentName, className }: ComposerDropHintProps) => (
  <div className={classNames(styles.dropHint, className)} data-testid="agent-composer-drop-hint">
    {agentName ? translateText("Drop files to give them to %agentName%", { agentName }) : translateText("Drop files here")}
  </div>
);

/** Whether a drag carries files (not text or a link dragged out of the page). */
const isFileDrag = (event: DragEvent<HTMLElement>): boolean => Array.from(event.dataTransfer?.types ?? []).includes("Files");

/**
 * The drop hands over at least one folder (a directory entry), not only files. Ask it inside the drop handler: the
 * drop's items are gone once the handler returned.
 */
export const dropCarriesFolder = (dataTransfer: Pick<DataTransfer, "items"> | null | undefined): boolean =>
  Array.from(dataTransfer?.items ?? []).some(
    (item) => item.kind === "file" && typeof item.webkitGetAsEntry === "function" && item.webkitGetAsEntry()?.isDirectory === true,
  );

/**
 * Files pasted into the composer (`AgentChat`'s `onInputFilesPasted`) go to `onFiles` like dropped or picked ones. A
 * pasted folder arrives by its name only (a browser hands over no folder content on a paste): `onFolderPasted` hears
 * the names. A paste while `isEnabled` is false is ignored.
 */
export const useComposerFilePaste = (
  onFiles: (files: File[]) => void,
  isEnabled: boolean,
  onFolderPasted?: (folderNames: string[]) => void,
) =>
  useCallback(
    (pasted: PastedFiles) => {
      if (!isEnabled) return;
      if (pasted.files.length > 0) onFiles(pasted.files);
      if (pasted.unreadableNames.length > 0) onFolderPasted?.(pasted.unreadableNames);
    },
    [isEnabled, onFiles, onFolderPasted],
  );

/**
 * The drop zone of the chat area (spread `chatAreaProps` onto it, `AgentChat`'s `chatAreaProps`): files dropped
 * anywhere on the chat go to `onFiles`; `isDragging` shows the hint. A drop that carries a folder goes to
 * `onDroppedFolder` with its `DataTransfer` (read it inside the call: the items are gone after the handler); without
 * that callback its files go to `onFiles` as the browser hands them over. A drop while `isEnabled` is false is ignored.
 */
export const useComposerFileDrop = (
  onFiles: (files: File[]) => void,
  isEnabled: boolean,
  onDroppedFolder?: (dataTransfer: DataTransfer) => void,
) => {
  const [isDragging, setDragging] = useState(false);
  const dragDepth = useRef(0);
  const reset = useCallback(() => {
    dragDepth.current = 0;
    setDragging(false);
  }, []);
  const chatAreaProps = useMemo<Omit<HTMLAttributes<HTMLElement>, "className" | "ref">>(
    () => ({
      onDragEnter: (event: DragEvent<HTMLElement>) => {
        if (!isEnabled || !isFileDrag(event)) return;
        event.preventDefault();
        dragDepth.current += 1;
        setDragging(true);
      },
      onDragOver: (event: DragEvent<HTMLElement>) => {
        if (!isEnabled || !isFileDrag(event)) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = "copy";
      },
      onDragLeave: (event: DragEvent<HTMLElement>) => {
        if (!isEnabled || !isFileDrag(event)) return;
        dragDepth.current = Math.max(0, dragDepth.current - 1);
        if (dragDepth.current === 0) setDragging(false);
      },
      onDrop: (event: DragEvent<HTMLElement>) => {
        if (!isEnabled || !isFileDrag(event)) return;
        event.preventDefault();
        reset();
        if (onDroppedFolder && dropCarriesFolder(event.dataTransfer)) {
          onDroppedFolder(event.dataTransfer);
          return;
        }
        const droppedFiles = Array.from(event.dataTransfer.files ?? []);
        if (droppedFiles.length > 0) onFiles(droppedFiles);
      },
    }),
    [isEnabled, onFiles, onDroppedFolder, reset],
  );
  return { isDragging, chatAreaProps };
};
