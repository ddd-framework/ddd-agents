import { createContext, useContext } from "react";

/**
 * Whether the widgets below render inside a read-only transcript (`ConversationTranscriptScope`): an admin who only
 * looks at a conversation (the inspection, the transcript of a chat connection). A widget shows its stored answer
 * there instead of its controls (who answered, when, where) and a quiet "view only" mark; reading stays (open a
 * picture, sort a table, download a file). False in every chat.
 */
export const ConversationTranscriptReadOnlyContext = createContext<boolean>(false);

/** True inside a read-only transcript. */
export const useIsReadOnlyTranscript = (): boolean => useContext(ConversationTranscriptReadOnlyContext);
