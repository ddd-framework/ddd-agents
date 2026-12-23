import { type ReactNode, useCallback, useEffect, useMemo, useState } from "react";
import type { AgentsConversationClient } from "../../client/AgentsConversationClient";
import { useOptionalAgentsConversationClient } from "../../client/AgentsConversationClientContext";
import type {
  AgentSpaceMoveTarget,
  ConversationAgentSpaceMove,
  ConversationAgentSpaceMovePreview,
  ConversationApplicationAgentSpaceMove,
  ListedAgentSpace,
  ListedAgentSpacesPage,
} from "../../contract/conversation";
import { Icon } from "../../provider/components";
import { isAgentsIconName } from "../../provider/components/icon-names";
import type { AgentSpaceChoice } from "./AgentSpaceChip";

/** The icon a listed space draws: its icon name when it is a package icon, else by kind (`business` shared, `user` personal). */
export const renderListedAgentSpaceIcon = (listedAgentSpace: ListedAgentSpace): ReactNode => {
  const iconName = isAgentsIconName(listedAgentSpace.icon) ? listedAgentSpace.icon : listedAgentSpace.kind === "PERSONAL" ? "user" : "business";
  return <Icon name={iconName} pixelSize={14} />;
};

/**
 * The chip's spaces from the server's list: key, label, group heading and icon. A record space (`RECORD`, reserved for a
 * later release) is left out — the chip offers no record space yet.
 */
export const mapListedAgentSpacesToChoices = (
  listedAgentSpaces: readonly ListedAgentSpace[],
  renderIcon: (listedAgentSpace: ListedAgentSpace) => ReactNode = renderListedAgentSpaceIcon,
): AgentSpaceChoice[] =>
  listedAgentSpaces
    .filter((listedAgentSpace) => listedAgentSpace.kind !== "RECORD")
    .map((listedAgentSpace) => ({
      key: listedAgentSpace.agentSpaceKey,
      label: listedAgentSpace.label,
      icon: renderIcon(listedAgentSpace),
      groupLabel: listedAgentSpace.groupLabel || undefined,
    }));

export interface UseAgentSpacesOptions {
  /** The conversation client; default the one of the chat around. */
  client?: AgentsConversationClient | null;
  /** The page size of a read; default 50 (the server's at most 200). */
  top?: number;
  /** The icon of a listed space; default `renderListedAgentSpaceIcon`. */
  renderIcon?: (listedAgentSpace: ListedAgentSpace) => ReactNode;
}

export interface UseAgentSpacesResult {
  /** The last page read; null before the first answer and without `listAgentSpaces`. */
  page: ListedAgentSpacesPage | null;
  /** The page's spaces for `AgentSpaceChip` (record spaces left out). */
  spaces: AgentSpaceChoice[];
  /** The key a start without a key works in; null = account level (or not read yet). */
  defaultSpaceKey: string | null;
  /** Whether the chip should show: the client has the routes and the server says the feature is available. */
  isAvailable: boolean;
  isLoading: boolean;
  /** The read failed; the chip stays hidden. */
  hasFailed: boolean;
  /** Reads again with a search text (`AgentSpaceChip`'s `onSearchTextChange`). */
  search: (searchText: string) => void;
  /** Reads the current search again (after a move or a start that created a space). */
  reload: () => void;
  /**
   * Moves a conversation into another space; undefined when the client cannot (`moveConversationToAgentSpace`). A move
   * from a personal into a shared space needs `confirmSharing` — ask the owner first.
   */
  moveConversation?: (conversationId: number, agentSpaceKey: string, confirmSharing?: boolean) => Promise<ConversationAgentSpaceMove>;
  /**
   * Moves a conversation of the personal or a shared space into one of the application's own spaces (by id); undefined
   * when the client cannot (`moveConversationToApplicationAgentSpace`). Always needs `confirmSharing` — ask first.
   */
  moveConversationToApplicationSpace?: (conversationId: number, agentSpaceId: number, confirmSharing?: boolean) => Promise<ConversationApplicationAgentSpaceMove>;
  /**
   * What a move would leave behind (files, connections, memories) and whether it needs `confirmSharing`; read-only.
   * Undefined when the client cannot (`previewConversationAgentSpaceMove`). Show it before asking the owner to confirm.
   */
  previewMove?: (conversationId: number, target: AgentSpaceMoveTarget) => Promise<ConversationAgentSpaceMovePreview>;
}

/**
 * The caller's anchored spaces for the space chip (`GET …/agentSpaces` through `listAgentSpaces`): grouped, searchable
 * on the server, with the default key. Without `listAgentSpaces`, with `isAvailable` false or after a failed read the
 * result says `isAvailable: false` and the host shows no chip.
 */
export const useAgentSpaces = (options: UseAgentSpacesOptions = {}): UseAgentSpacesResult => {
  const contextClient = useOptionalAgentsConversationClient();
  const client = options.client ?? contextClient;
  const top = options.top ?? 50;
  const renderIcon = options.renderIcon;
  const [page, setPage] = useState<ListedAgentSpacesPage | null>(null);
  const [searchText, setSearchText] = useState("");
  const [readCount, setReadCount] = useState(0);
  const [isLoading, setLoading] = useState(false);
  const [hasFailed, setFailed] = useState(false);
  const listAgentSpaces = client?.listAgentSpaces;

  useEffect(() => {
    if (!listAgentSpaces) return undefined;
    let isCurrent = true;
    setLoading(true);
    listAgentSpaces({ search: searchText || undefined, top })
      .then((readPage) => {
        if (!isCurrent) return;
        setPage(readPage);
        setFailed(false);
      })
      .catch(() => {
        if (isCurrent) setFailed(true);
      })
      .finally(() => {
        if (isCurrent) setLoading(false);
      });
    return () => {
      isCurrent = false;
    };
  }, [listAgentSpaces, searchText, top, readCount]);

  const search = useCallback((nextSearchText: string) => setSearchText(nextSearchText), []);
  const reload = useCallback(() => setReadCount((count) => count + 1), []);
  const spaces = useMemo(() => mapListedAgentSpacesToChoices(page?.agentSpaces ?? [], renderIcon), [page, renderIcon]);
  const moveConversationToAgentSpace = client?.moveConversationToAgentSpace;
  const moveConversation = useMemo(
    () =>
      moveConversationToAgentSpace
        ? async (conversationId: number, agentSpaceKey: string, confirmSharing = false) => {
            const move = await moveConversationToAgentSpace(conversationId, agentSpaceKey, { confirmSharing });
            reload();
            return move;
          }
        : undefined,
    [moveConversationToAgentSpace, reload],
  );
  const moveConversationToApplicationAgentSpace = client?.moveConversationToApplicationAgentSpace;
  const moveConversationToApplicationSpace = useMemo(
    () =>
      moveConversationToApplicationAgentSpace
        ? async (conversationId: number, agentSpaceId: number, confirmSharing = false) => {
            const move = await moveConversationToApplicationAgentSpace(conversationId, agentSpaceId, { confirmSharing });
            reload();
            return move;
          }
        : undefined,
    [moveConversationToApplicationAgentSpace, reload],
  );
  // a read only: the client's own method (bound by every package binding)
  const previewMove = client?.previewConversationAgentSpaceMove;

  return {
    page,
    spaces,
    defaultSpaceKey: page?.defaultAgentSpaceKey ?? null,
    isAvailable: listAgentSpaces !== undefined && !hasFailed && page?.isAvailable === true,
    isLoading,
    hasFailed,
    search,
    reload,
    moveConversation,
    moveConversationToApplicationSpace,
    previewMove,
  };
};
